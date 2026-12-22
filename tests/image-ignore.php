<?php
/**
 * Test: ignoring all reported images at once – one request, no new measurement (shared hosting), same result as a full run.
 * Run: cd wordpress && wp eval-file ../plakette/tests/image-ignore.php
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 1 ) );
require_once ABSPATH . 'wp-admin/includes/image.php';
$saved  = array();
foreach ( array( Plakette_Auditor::OPTION, Plakette_Check::IGNORED, Plakette_Settings::OPTION ) as $o ) {
	$saved[ $o ] = get_option( $o );
}
delete_option( Plakette_Check::IGNORED );
Plakette_Settings::save( 'performance', array( 'image_max' => '1920' ) );
$http = 0;
add_filter( 'pre_http_request', function ( $r ) use ( &$http ) {
	++$http;
	return $r;
} );
$call = function ( array $body ) use ( &$http ) {
	$q = new WP_REST_Request( 'POST', '/' . Plakette_Rest::NS . '/ignore' );
	$q->set_body_params( $body + array( 'check' => 'speed_images' ) );
	$http = 0;
	$t    = microtime( true );
	$d    = rest_do_request( $q )->get_data();
	$c    = current( array_filter( $d['report']['checks'] ?? array(), fn( $x ) => 'speed_images' === $x['id'] ) );
	return array( $c, $http, round( microtime( true ) - $t, 2 ), $d['message'] ?? '' );
};
$up  = wp_upload_dir();
$ids = array();
$img = '';
for ( $i = 1; $i <= 12; $i++ ) {
	$f     = $up['path'] . '/plk-ign-' . $i . '-' . wp_generate_password( 4, false ) . '.jpg';
	$small = imagecreatetruecolor( 300, 200 );
	mt_srand( $i );
	for ( $n = 0; $n < 60000; $n++ ) {
		imagesetpixel( $small, $n % 300, intdiv( $n, 300 ), imagecolorallocate( $small, mt_rand( 0, 90 ), $i * 15, mt_rand( 90, 160 ) ) );
	}
	imagejpeg( imagescale( $small, 2400, 1600 ), $f, 92 );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'plk ign', 'post_status' => 'inherit' ), $f );
	wp_update_attachment_metadata( $id, array( 'width' => 2400, 'height' => 1600, 'file' => _wp_relative_upload_path( $f ), 'sizes' => array() ) );
	$ids[] = $id;
	$img  .= '<img src="' . wp_get_attachment_url( $id ) . '" alt="x">';
}
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'plk ign', 'post_content' => $img ) );
Plakette_Image_Usage::flush();
try {
	Plakette_Auditor::run();
	list( $r ) = Plakette_Auditor::refresh_related( 'speed_images', array() );
	$c    = current( array_filter( $r['checks'], fn( $x ) => 'speed_images' === $x['id'] ) );
	$pick = fn( $c ) => array_map( fn( $it ) => array( 'id' => $it['id'], 'label' => $it['label'] ), $c['items'] );
	$ok( count( $c['items'] ) >= 12, count( $c['items'] ) . ' Bilder beanstandet (' . $c['status'] . ')' );
	$list = $pick( $c );

	list( $one, $h, $t ) = $call( array( 'item' => $list[0]['id'], 'label' => $list[0]['label'], 'on' => true ) );
	$ok( count( $one['items'] ) === count( $list ) - 1 && 0 === $h, "ein Bild ignoriert: $h Abrufe, $t s" );
	$full = Plakette_Auditor::evaluate( Plakette_Auditor::get( 'speed_images' ), new Plakette_Context() );
	$same = fn( $a, $b ) => array( $a['status'], $a['detail'], $a['notes'] ?? array(), array_column( $a['items'] ?? array(), 'id' ) ) === array( $b['status'], $b['detail'], $b['notes'] ?? array(), array_column( $b['items'] ?? array(), 'id' ) );
	$ok( $same( $one, $full ), 'Ergebnis wie bei vollständiger Prüfung' );

	list( $all, $h, $t, $msg ) = $call( array( 'items' => $pick( $one ), 'on' => true ) );
	$ok( empty( $all['items'] ) && 0 === $h && count( $all['ignored'] ) === count( $list ), "alle auf einmal ignoriert: $h Abrufe, $t s · $msg" );
	if ( $all['hints'] ) {
		list( $all, $h ) = $call( array( 'items' => $all['hints'], 'on' => true ) );
	}
	$ok( 'pass' === $all['status'], 'danach in Ordnung' );
	$ok( $same( $all, Plakette_Auditor::evaluate( Plakette_Auditor::get( 'speed_images' ), new Plakette_Context() ) ), 'bleibt auch nach vollständiger Prüfung so' );

	list( $back, $h, $t ) = $call( array( 'items' => $all['ignored'], 'on' => false ) );
	$ok( count( $back['items'] ) === count( $list ) && ! $back['ignored'], "alle wieder aufgenommen: $h Abrufe, $t s" );
	$bad = $call( array( 'items' => array( 'x', array( 'id' => array( 1 ) ) ), 'on' => true ) );
	$ok( '' !== $bad[3] && ! get_option( Plakette_Check::IGNORED ), 'unsinnige Eingaben ändern nichts' );
} finally {
	wp_delete_post( $page, true );
	foreach ( $ids as $id ) {
		wp_delete_attachment( $id, true );
	}
	foreach ( $saved as $o => $v ) {
		false === $v ? delete_option( $o ) : update_option( $o, $v, false );
	}
	Plakette_Settings::flush_cache();
	Plakette_Image_Usage::flush();
}
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
