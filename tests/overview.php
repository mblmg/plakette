<?php
/**
 * Test: tab „Aktive Funktionen“ (Plakette_Overview) and the button „Cache leeren“.
 * Restores modules, protocol entries and the cache folder afterwards.
 *
 * Run: cd wordpress && wp eval-file ../plakette/tests/overview.php
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
global $wpdb;
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 1 ) );
$before = Plakette_Modules::all();
$row    = function ( $id ) {
	foreach ( Plakette_Overview::state()['items'] as $i ) {
		if ( $i['id'] === $id ) {
			return $i;
		}
	}
	return null;
};

// 1. Every module key in the source has an entry, every entry points to an existing check / settings section.
$src = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( PLAKETTE_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	$src .= file_get_contents( $f );
}
preg_match_all( "/(?:set_module|Plakette_Modules::(?:set|on|get)|self::on|protected \\\$module\s*=)\s*\(?\s*'([a-z0-9_]+)'/", $src, $m );
$cat  = Plakette_Overview::catalogue();
$keys = explode( '|', implode( '|', array_keys( $cat ) ) );
$miss = array_diff( array_unique( $m[1] ), $keys, array( 'mein_key', 'their_key' ) );
$ok( ! $miss, 'every module is in the catalogue' . ( $miss ? ' – missing: ' . implode( ', ', $miss ) : ' (' . count( $keys ) . ')' ) );
$bad = array();
foreach ( $cat as $k => $c ) {
	if ( ( $c[3] && ! Plakette_Auditor::get( $c[3] ) ) || ( $c[4] && ! isset( Plakette_Settings::sections()[ $c[4] ] ) ) || ! isset( Plakette_Auditor::areas()[ $c[0] ] ) ) {
		$bad[] = $k;
	}
}
$ok( ! $bad, 'checks, settings and areas exist ' . implode( ', ', $bad ) );

// 2. Switched on by a fix: shown with date and undo; the undo switches it off again.
Plakette_Modules::set( 'no_emoji', null );
$ok( null === $row( 'no_emoji' ), 'not shown while off' );
$undo = array();
Plakette_Log::set_module( 'no_emoji', true, $undo );
Plakette_Log::add( 'plktestoverview', 'speed_emoji', 'Test', $undo );
$r = $row( 'no_emoji' );
$ok( $r && 'on' === $r['state'] && 'plktestoverview' === ( $r['run'] ?? '' ) && ! empty( $r['since'] ), 'shown with date and undo' );
Plakette_Log::undo_run( 'plktestoverview' );
$ok( null === $row( 'no_emoji' ), 'gone after the undo' );

// 3. Changed twice: undoing the newest entry would not switch it off – no button, date of the first entry.
foreach ( array( array( 'a' ), array( 'a', 'b' ) ) as $i => $v ) {
	$undo = array();
	if ( ! $i ) {
		Plakette_Modules::set( 'sec_headers', null );
	}
	Plakette_Log::set_module( 'sec_headers', $v, $undo );
	Plakette_Log::add( 'plktestoverview' . $i, 'security_headers', 'Test', $undo );
}
$r = $row( 'sec_headers' );
$ok( $r && empty( $r['run'] ) && ! empty( $r['since'] ), 'changed twice: no misleading undo button' );

// 4. Honest state: the cache flag alone is not a working cache.
$real = Plakette_Page_Cache::enabled();
Plakette_Modules::set( 'page_cache', true );
$r = $row( 'page_cache' );
$ok( Plakette_Page_Cache::enabled() ? 'on' === $r['state'] : 'broken' === $r['state'] && '' !== $r['note'], 'page cache without its drop-in is reported as broken' );
Plakette_Modules::set( 'unknown_future', true );
$ok( null !== $row( 'unknown_future' ), 'an unknown module is still listed' );

// 5. Cache: counted, emptied over REST, only for administrators.
$dir = Plakette_Page_Cache::cache_dir() . '/https/plk-test.example/seite';
wp_mkdir_p( $dir );
file_put_contents( $dir . '/index.html', str_repeat( 'x', 500 ) );
touch( $dir . '/index.html', time() - 60 );
$s = Plakette_Page_Cache::stats();
$ok( $s['pages'] >= 1 && $s['bytes'] >= 500 && $s['oldest'] <= time() - 60, 'cached pages are counted' );
$admin = get_current_user_id();
wp_set_current_user( 0 );
$res = rest_do_request( new WP_REST_Request( 'POST', '/plakette/v1/purge' ) );
$ok( 401 === $res->get_status() && is_file( $dir . '/index.html' ), 'visitors cannot empty the cache' );
wp_set_current_user( $admin );
$others = 0;
add_action( 'cache_enabler_clear_complete_cache', function () use ( &$others ) { ++$others; } );
$res = rest_do_request( new WP_REST_Request( 'POST', '/plakette/v1/purge' ) );
clearstatcache();
$ok( 200 === $res->get_status() && ! is_file( $dir . '/index.html' ) && 1 === $others, 'button empties our cache and tells cache plugins' );
$ok( isset( $res->get_data()['active']['cache'], $res->get_data()['message'] ), 'answer carries the new state' );

$t = microtime( true );
Plakette_Overview::state();
$ok( microtime( true ) - $t < 0.5, sprintf( 'fast enough: %d ms', ( microtime( true ) - $t ) * 1000 ) );

update_option( Plakette_Modules::OPTION, $before, true );
$wpdb->query( 'DELETE FROM ' . Plakette_Log::table() . " WHERE run_id LIKE 'plktestoverview%'" );
echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
