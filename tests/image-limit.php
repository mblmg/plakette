<?php
/**
 * Test: the owner decides how big images may be (Plakette_Image_Limit, performance.image_max) – e.g. media artists
 * who show their work full screen on 4K.
 * Run: cd wordpress && wp eval-file ../plakette/tests/image-limit.php
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 1 ) );
require_once ABSPATH . 'wp-admin/includes/image.php';
$before = get_option( Plakette_Settings::OPTION );
$limit  = function ( $v ) {
	Plakette_Settings::save( 'performance', array( 'image_max' => $v ) );
};
$up  = wp_upload_dir();
$tag = strtolower( wp_generate_password( 4, false, false ) );
$make = function ( $name, $w, $h ) use ( $up, $tag ) {
	$small = imagecreatetruecolor( intdiv( $w, 8 ), intdiv( $h, 8 ) );
	mt_srand( 5 );
	for ( $y = 0; $y < imagesy( $small ); $y++ ) {
		for ( $x = 0; $x < imagesx( $small ); $x++ ) {
			$n = mt_rand( 0, 50 );
			imagesetpixel( $small, $x, $y, imagecolorallocate( $small, ( $x + $n ) % 256, ( $y + $n ) % 256, 100 + $n ) );
		}
	}
	$im   = imagescale( $small, $w, $h );
	$file = $up['path'] . "/plk-limit-$name-$tag.jpg";
	imagejpeg( $im, $file, 95 );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'plk limit', 'post_status' => 'inherit' ), $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return $id;
};
$long = fn( $id ) => max( array_slice( getimagesize( get_attached_file( $id ) ), 0, 2 ) );
$safe = fn( $id ) => 'safe' === Plakette_Auditor::get( $id )->risk;

try {
	$limit( '1920' );
	$ok( ! $safe( 'speed_images' ), 'Verkleinern ist keine sichere Korrektur' );
	$ok( $safe( 'speed_webp' ), 'Standard: WebP-Kopien bleiben sichere Korrektur' );
	$ok( 2560 === apply_filters( 'big_image_size_threshold', 2560, array( 1, 1 ), '', 0 ), 'Standard: WordPress-Grenze unverändert' );
	$limit( '3840' );
	$ok( ! $safe( 'speed_webp' ) && ! $safe( 'speed_images' ), '3840 px: auch WebP-Kopien nicht mehr automatisch' );
	$a = $make( 'a', 3600, 2024 );
	$ok( 3600 === $long( $a ), 'neuer Upload mit 3600 px bleibt 3600 px (' . wp_basename( get_attached_file( $a ) ) . ')' );
	$md5  = md5_file( get_attached_file( $a ) );
	$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'plk limit', 'post_content' => '<img src="' . wp_get_attachment_url( $a ) . '" alt="x">' ) );
	Plakette_Image_Usage::flush();
	Plakette_Page_Cache::purge_all();
	$run = function () {
		return Plakette_Auditor::evaluate( Plakette_Auditor::get( 'speed_images' ), new Plakette_Context() );
	};
	foreach ( array( '1920' => '1920 Pixel', '3840' => '3840 Pixel', 'none' => 'Auflösung bleibt' ) as $v => $text ) {
		$limit( (string) $v );
		$r = $run();
		$ok( str_contains( $r['fix_does'], $text ) && (string) $v === $r['choice']['value'] && in_array( 'set:performance', $r['reads'], true ), "Prüfpunkt erklärt und zeigt Grenze $v (" . $r['status'] . ')' );
	}
	$ok( md5_file( get_attached_file( $a ) ) === $md5, 'Grenze ändern verändert kein Bild' );
	foreach ( array( '3840' => 3600, '2560' => 2560, '1920' => 1920, 'none' => 3600 ) as $v => $want ) {
		$limit( (string) $v );
		$undo = array();
		$msg  = Plakette_Auditor::get( 'speed_images' )->fix( array( 'items' => array( array( 'id' => 'att:' . $a ) ) ), $undo );
		clearstatcache();
		$got = $long( $a );
		$ok( ! is_wp_error( $msg ) && $want === $got, "Verkleinern bei $v → $got px, " . size_format( filesize( get_attached_file( $a ) ) ) . ' · ' . ( is_wp_error( $msg ) ? $msg->get_error_message() : $msg ) );
		Plakette_Log::apply_ops( $undo );
		clearstatcache();
		$ok( md5_file( get_attached_file( $a ) ) === $md5, "Rückgängig ($v)" );
	}
	$limit( '3840' );
	$undo = array();
	$res  = Plakette_Image_Replace::to_webp( $a, Plakette_Image_Limit::side(), $undo );
	$ok( is_array( $res ) && 3600 === $long( $a ) && ! str_contains( get_attached_file( $a ), '-scaled' ), 'Ersatz durch WebP behält 3600 px' );
	Plakette_Log::apply_ops( $undo );
} finally {
	false === $before ? delete_option( Plakette_Settings::OPTION ) : update_option( Plakette_Settings::OPTION, $before, false );
	Plakette_Settings::flush_cache();
	empty( $page ) || wp_delete_post( $page, true );
	empty( $a ) || wp_delete_attachment( $a, true );
	Plakette_Image_Usage::flush();
}
$ok( get_option( Plakette_Settings::OPTION ) == $before, 'Einstellungen wiederhergestellt' );
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
