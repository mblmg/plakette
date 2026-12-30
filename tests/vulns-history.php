<?php
/**
 * Findings that go away: correction by the database, cross-check with the CVE record, updates, hiccups, e-mails, report in step.
 * Run in a real WordPress: wp eval-file tests/vulns-history.php   (all HTTP answers and e-mails are faked, options are restored)
 */
defined( 'ABSPATH' ) || exit;
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
$names  = array( 'plakette_vulns', 'plakette_vulns_feed', 'plakette_vulns_mailed', 'plakette_vulns_history', 'plakette_report' );
$backup = array_combine( $names, array_map( 'get_option', $names ) );
$dir    = WP_PLUGIN_DIR . '/plk-ninja';
$fail   = 0;
$n      = 0;
$t      = function ( $name, $ok ) use ( &$fail, &$n ) {
	++$n;
	if ( ! $ok ) {
		++$fail;
		echo "FAIL  $name\n";
	}
};
$install = function ( $version ) use ( $dir ) {
	wp_mkdir_p( $dir );
	file_put_contents( $dir . '/plk-ninja.php', "<?php\n/**\n * Plugin Name: Plk Ninja\n * Version: $version\n */\n" );
	wp_clean_plugins_cache( false );
};
$entry = fn( $max, $unfixed ) => array(
	'uuid'     => md5( $max . $unfixed ), // a corrected entry gets a new id
	'operator' => array( 'min_version' => null, 'min_operator' => null, 'max_version' => $max, 'max_operator' => $max ? 'lt' : null, 'unfixed' => $unfixed ),
	'source'   => array( array( 'id' => 'CVE-2026-154834', 'description' => 'Test hole in Plk Ninja for everyone.' ) ),
	'impact'   => array( 'cvss3' => array( 'score' => '5.3' ) ),
);
$db    = array();
$cve   = null;
$down  = false;
$asked = 0;
$mails = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$db, &$cve, &$down, &$asked ) {
	$json = fn( $body, $code = 200 ) => array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	if ( 0 === strpos( $url, Plakette_Vulns::CVE_API ) ) {
		++$asked;
		return $cve ? $json( $cve ) : $json( array(), 404 );
	}
	if ( 0 === strpos( $url, Plakette_Vulns::API ) ) {
		return $down ? new WP_Error( 'down', 'aus' ) : $json( array( 'error' => 0, 'data' => array( 'vulnerability' => strpos( $url, '/plk-ninja/' ) ? $db : array() ) ) );
	}
	return new WP_Error( 'blocked', 'kein Netz im Test' );
}, 5, 3 );
add_filter( 'pre_wp_mail', function ( $x, $m ) use ( &$mails ) {
	$mails[] = $m;
	return true;
}, 10, 2 );
$scan = function () {
	sleep( 1 );
	$since = time();
	do {
		$s = Plakette_Vulns::refresh( 30, 80, $since );
	} while ( $s['left'] && ! $s['error'] );
	return $s;
};
$key  = 'plugin:plk-ninja/plk-ninja.php';
$last = fn() => array_values( array_filter( Plakette_Vulns::history(), fn( $e ) => $e['key'] === $key ) );

try {
	foreach ( array_slice( $names, 0, 4 ) as $o ) {
		delete_option( $o );
	}
	$install( '3.16.4' );

	// 1. The database says "no fix, all versions", the CVE record cannot be read: alarm + one e-mail.
	$db = array( $entry( null, '1' ) );
	$s  = $scan();
	$t( 'alarm', isset( $s['found'][ $key ] ) );
	$t( 'one e-mail', 1 === count( $mails ) && str_contains( $mails[0]['message'], '#luecken' ) && str_contains( $mails[0]['message'], 'noch korrigiert' ) );
	$scan();
	$t( 'no second e-mail', 1 === count( $mails ) );

	// 2. The report follows, and an unchanged state costs nothing.
	update_option( 'plakette_report', array( 'time' => time(), 'checks' => array( array( 'id' => 'security_vulnerabilities', 'status' => 'pass', 'area' => 'security', 'weight' => 10 ) ), 'scores' => array() ), false );
	$r = Plakette_Vulns::sync( true );
	$t( 'report shows the hole', 'fail' === ( $r['checks'][0]['status'] ?? '' ) );
	$t( 'sync only when needed', null === Plakette_Vulns::sync( true ) );

	// 3. Database not reachable / suddenly empty: the finding stays.
	$down = true;
	$s    = $scan();
	$t( 'error keeps finding', isset( $s['found'][ $key ] ) && $s['error'] );
	$down = false;
	$db   = array();
	$s    = $scan();
	$t( 'one empty answer keeps finding', isset( $s['found'][ $key ] ) && 1 === count( $mails ) );

	// 4. The database corrects the entry: gone, with reason, all-clear e-mail, report in step.
	$db = array( $entry( '3.15.7', '0' ) );
	$s  = $scan();
	$t( 'corrected: gone', ! isset( $s['found'][ $key ] ) );
	$t( 'corrected: reason + version', array( 'corrected', '3.15.7' ) === array( $last()[0]['reason'], $last()[0]['fixed'] ) );
	$t( 'all-clear e-mail', 2 === count( $mails ) && str_contains( $mails[1]['subject'], 'Entwarnung' ) && str_contains( $mails[1]['message'], '3.15.7' ) );
	$t( 'report clean again', 'pass' === ( Plakette_Vulns::sync( true )['checks'][0]['status'] ?? '' ) );
	$t( 'tab shows it', 'Plk Ninja 3.16.4' === ( Plakette_Vulns::ui()['history'][0]['name'] ?? '' ) );

	// 5. Same false alarm, but the CVE record names the fixed version: no alarm, no e-mail, visible as contradictory.
	delete_option( 'plakette_vulns_history' );
	$db  = array( $entry( null, '1' ) );
	$cve = array( 'cveMetadata' => array( 'state' => 'PUBLISHED' ), 'containers' => array( 'cna' => array( 'affected' => array( array( 'defaultStatus' => 'unaffected', 'versions' => array( array( 'version' => '0', 'status' => 'affected', 'lessThan' => '3.15.7' ) ) ) ) ) ) );
	$s   = $scan();
	$t( 'cross-check: no alarm', ! isset( $s['found'][ $key ] ) && isset( $s['doubt'][ $key ] ) );
	$t( 'cross-check: no e-mail', 2 === count( $mails ) );
	$r = Plakette_Vulns::sync( true );
	$t( 'cross-check: report explains', 'pass' === $r['checks'][0]['status'] && str_contains( implode( ' ', $r['checks'][0]['notes'] ), '3.15.7' ) );

	// 6. Really vulnerable version: alarm in spite of the record; an update ends it without an all-clear e-mail.
	$install( '3.15.0' );
	$s = $scan();
	$t( 'older version: alarm', isset( $s['found'][ $key ] ) && 3 === count( $mails ) );
	$install( '3.16.4' );
	Plakette_Vulns::soon();
	$t( 'update ends it', 'updated' === $last()[0]['reason'] && 3 === count( $mails ) );
	$t( 'report follows the update', null !== Plakette_Vulns::sync( true ) || 'pass' === get_option( 'plakette_report' )['checks'][0]['status'] );
	$t( 'few CVE requests', $asked > 0 && $asked < 10 );

	// 7. REST scan (as the button does it).
	$since = 0;
	do {
		$res   = rest_do_request( ( function () use ( $since ) { $q = new WP_REST_Request( 'POST', '/plakette/v1/vulns-scan' ); $q->set_param( 'since', $since ); return $q; } )() );
		$data  = $res->get_data();
		$since = $data['scan']['since'] ?? 0;
	} while ( ! empty( $data['scan']['left'] ) );
	$t( 'REST scan', 200 === $res->get_status() && isset( $data['vulns']['list'], $data['report'] ) && 0 === $data['vulns']['pending'] );
	wp_set_current_user( 0 );
	$t( 'REST needs an administrator', in_array( rest_do_request( new WP_REST_Request( 'POST', '/plakette/v1/vulns-scan' ) )->get_status(), array( 401, 403 ), true ) );
} finally {
	wp_delete_file( $dir . '/plk-ninja.php' );
	rmdir( $dir );
	wp_clean_plugins_cache( false );
	foreach ( $backup as $o => $v ) {
		false === $v ? delete_option( $o ) : update_option( $o, $v, false );
	}
}
echo $fail ? "FAILED: $fail of $n\n" : "OK: all $n history tests passed\n";
