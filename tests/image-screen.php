<?php
/**
 * Test: a big library JPEG whose WebP copy visitors get is already screen sized (paradise-hair.de, 2026-12-21:
 * 1280 × 1280 photo, JPEG 384 KB, WebP copy 304 KB – even at quality 80 still 295 KB).
 *  - it is not a defect any more (note "kein Mangel", no item),
 *  - a similar photo at 2400 px long side still is one (the fix can shrink it),
 *  - findings that arrive with at most 500 KB are a note (warn), not a serious defect (fail).
 *
 * Run: cd wordpress && wp eval-file ../plakette/tests/image-screen.php
 */

$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 1 ) );
require_once ABSPATH . 'wp-admin/includes/image.php';

$up    = wp_upload_dir();
$tag   = strtolower( wp_generate_password( 4, false, false ) );
$noisy = function ( $w, $h, $seed, $noise = 40 ) {
	$im = imagecreatetruecolor( $w, $h );
	mt_srand( $seed );
	for ( $y = 0; $y < $h; $y += 2 ) {
		for ( $x = 0; $x < $w; $x += 2 ) {
			$n = mt_rand( 0, $noise );
			$c = imagecolorallocate( $im, ( (int) ( $x / 7 ) + $n ) % 256, ( (int) ( $y / 5 ) + $n ) % 256, 120 + ( $n % 60 ) );
			imagefilledrectangle( $im, $x, $y, $x + 1, $y + 1, $c );
		}
	}
	return $im;
};
// JPEG > 350 KB with a WebP copy between 250 and 500 KB (quality searched, the copy must stay smaller than the JPEG).
$make = function ( $w, $h, $name ) use ( $up, $noisy ) {
	$jpg = $up['path'] . '/' . $name . '.jpg';
	$im  = $noisy( $w, $h, 7 );
	imagejpeg( $im, $jpg, 92 );
	foreach ( array( 30, 40, 50, 60, 70, 80, 90 ) as $q ) {
		imagewebp( $im, $jpg . '.webp', $q );
		clearstatcache();
		if ( filesize( $jpg . '.webp' ) > 260000 ) {
			break;
		}
	}
	touch( $jpg . '.webp', time() + 5 );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'plk screen', 'post_status' => 'inherit' ), $jpg );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $jpg ) );
	return array( $id, $jpg );
};
$pic = function ( $jpg ) use ( $up ) {
	$url = str_replace( $up['basedir'], $up['baseurl'], $jpg );
	return '<picture><source type="image/webp" srcset="' . esc_url( $url . '.webp' ) . '"><img src="' . esc_url( $url ) . '" width="1200" height="1200" alt="x"></picture>';
};

list( $id1, $jpg1 ) = $make( 1440, 1920, 'plk-screen-' . $tag );
list( $id2, $jpg2 ) = $make( 1800, 2400, 'plk-screen-big-' . $tag );
$sizes = sprintf( 'JPEG %s / WebP %s, JPEG %s / WebP %s', size_format( filesize( $jpg1 ) ), size_format( filesize( $jpg1 . '.webp' ) ), size_format( filesize( $jpg2 ) ), size_format( filesize( $jpg2 . '.webp' ) ) );
$ok( filesize( $jpg1 ) > 350000 && filesize( $jpg1 . '.webp' ) > 250000 && filesize( $jpg1 . '.webp' ) < filesize( $jpg1 ), 'Testbilder: ' . $sizes );

$page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'plk screen ' . $tag,
		'post_content' => $pic( $jpg1 ) . $pic( $jpg2 ),
	)
);
Plakette_Page_Cache::purge_all();

$r     = Plakette_Auditor::get( 'speed_images' )->run( new Plakette_Context() );
$items = array();
foreach ( (array) ( $r['items'] ?? array() ) as $it ) {
	$items[ $it['id'] ] = $it;
}
$notes = implode( ' | ', (array) ( $r['notes'] ?? array() ) );
$ok( ! isset( $items[ 'att:' . $id1 ] ), '1440 × 1920 mit WebP-Kopie, Full-HD-Größe: kein Mangel' );
$ok( str_contains( $notes, wp_basename( $jpg1 ) ) && str_contains( $notes, 'kein Mangel' ), 'Hinweis nennt das Bild' );
$ok( isset( $items[ 'att:' . $id2 ] ), '2400 px lang mit gleich schwerer Kopie: weiter beanstandet (Fix kann verkleinern)' );
$big_only = array_diff( array_keys( $items ), array( 'att:' . $id2 ) );
if ( ! $big_only ) {
	$ok( 'warn' === $r['status'], 'unter 500 KB ausgeliefert: Hinweis statt erheblicher Mangel (Status ' . $r['status'] . ')' );
} else {
	echo "--   Status nicht geprüft: andere Bilder der Testseite werden auch beanstandet\n";
}

// A JPEG that stays heavy at Full HD size and has no WebP copy: one click must settle it (WebP), never below 1920 px.
$jpg3 = $up['path'] . '/plk-screen-one-' . $tag . '.jpg';
imagejpeg( $noisy( 1800, 2400, 11, 10 ), $jpg3, 95 );
$id3  = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'plk screen', 'post_status' => 'inherit' ), $jpg3 );
wp_update_attachment_metadata( $id3, wp_generate_attachment_metadata( $id3, $jpg3 ) );
foreach ( Plakette_Image_Delivery::modern_copies( $jpg3 ) as $c => $b ) {
	wp_delete_file( $c );
}
$md5 = md5_file( $jpg3 );
wp_update_post( array( 'ID' => $page, 'post_content' => '<img src="' . wp_get_attachment_url( $id3 ) . '" alt="x">' ) );
Plakette_Image_Usage::flush();
Plakette_Page_Cache::purge_all();
$ids  = fn() => wp_list_pluck( (array) ( Plakette_Auditor::get( 'speed_images' )->run( new Plakette_Context() )['items'] ?? array() ), 'id' );
$ok( in_array( 'att:' . $id3, $ids(), true ), 'schweres JPEG 1800 × 2400 beanstandet' );
$undo = array();
$msg  = Plakette_Auditor::get( 'speed_images' )->fix( array( 'items' => array( array( 'id' => 'att:' . $id3 ) ) ), $undo );
echo '  ' . ( is_wp_error( $msg ) ? $msg->get_error_message() : $msg ) . "\n";
clearstatcache();
$m3 = wp_get_attachment_metadata( $id3 );
$ok( 1920 === max( $m3['width'], $m3['height'] ), 'auf 1920 px verkleinert (' . $m3['width'] . ' × ' . $m3['height'] . ', ' . wp_basename( get_attached_file( $id3 ) ) . ', ' . size_format( filesize( get_attached_file( $id3 ) ) ) . ')' );
Plakette_Image_Usage::flush();
$ok( ! in_array( 'att:' . $id3, $ids(), true ), 'nach einem Klick erledigt' );
// Two contexts one after the other must never share the analysis (PHP reuses the object id of a freed context).
$see = fn() => implode( ' ', array_column( Plakette_Image_Delivery::for_context( new Plakette_Context() ), 'fallback' ) );
$see();
wp_update_post( array( 'ID' => $page, 'post_content' => $pic( $jpg1 ) ) );
Plakette_Page_Cache::purge_all();
$ok( str_contains( $see(), wp_basename( $jpg1 ) ), 'Neuprüfung sieht den neuen Stand der Seite, nicht den alten' );
$err = Plakette_Log::apply_ops( $undo );
clearstatcache();
$ok( ! $err && get_attached_file( $id3 ) === $jpg3 && md5_file( $jpg3 ) === $md5, 'Rückgängig: Original zurück' );
wp_delete_attachment( $id3, true );

// Clean up.
wp_delete_post( $page, true );
foreach ( array( $id1, $id2 ) as $id ) {
	wp_delete_attachment( $id, true );
}
foreach ( array( $jpg1, $jpg2 ) as $f ) {
	foreach ( array( $f, $f . '.webp' ) as $x ) {
		if ( is_file( $x ) ) {
			wp_delete_file( $x );
		}
	}
}
Plakette_Page_Cache::purge_all();
echo $fail ? "\n$fail Fehler\n" : "\nalles ok\n";
