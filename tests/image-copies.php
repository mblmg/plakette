<?php
/**
 * Test: big images with stale WebP/AVIF copies of an optimiser (CompressX layout) – the case of artundweise.space:
 *  - a copy that is bigger/older than the file is reported as delivered (not "liegt daneben, wird nicht ausgeliefert"),
 *  - the fix shrinks the file in steps (never below 1920 px), drops bigger sizes from the srcset and renews the copies,
 *  - a file that cannot be shrunk any more still gets its stale copies renewed (no endless finding),
 *  - an image that is only used on a draft page is not counted,
 *  - undo restores file, metadata and the old copies byte for byte.
 *
 * Run: cd wordpress && wp eval-file ../plakette/tests/image-copies.php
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
$noisy = function ( $w, $h, $seed, $noise = 24 ) {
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
$attach = function ( $path, $mime ) {
	$id = wp_insert_attachment( array( 'post_mime_type' => $mime, 'post_title' => 'plk copies', 'post_status' => 'inherit' ), $path );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
	return $id;
};
$mirror = fn( $p ) => str_replace( WP_CONTENT_DIR . '/', WP_CONTENT_DIR . '/compressx-nextgen/', $p );
$check  = Plakette_Auditor::get( 'speed_images' );
$items  = function () use ( $check ) {
	$ctx = new Plakette_Context();
	$r   = $check->run( $ctx );
	$out = array();
	foreach ( (array) ( $r['items'] ?? array() ) as $it ) {
		$out[ $it['id'] ] = $it;
	}
	return $out;
};

// 1. A heavy JPEG photo 1500×2000, used on a published page; CompressX made a big AVIF + WebP of it long ago.
$jpg = $up['path'] . '/plk-copies-' . $tag . '.jpg';
imagejpeg( $noisy( 1800, 2400, 3, 10 ), $jpg, 95 );
$id1   = $attach( $jpg, 'image/jpeg' );
$avif1 = $mirror( $jpg ) . '.avif';
$webp1 = $mirror( $jpg ) . '.webp';
wp_mkdir_p( dirname( $avif1 ) );
file_put_contents( $avif1, str_repeat( "A", (int) ( filesize( $jpg ) * 1.3 ) ) );
file_put_contents( $webp1, str_repeat( 'W', 200000 ) );
touch( $avif1, time() - 86400 * 200 );
touch( $webp1, time() - 86400 * 200 );
touch( $jpg, time() - 86400 * 100 );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'PLK Kopien', 'post_content' => '<img src="' . wp_get_attachment_url( $id1 ) . '">' ) );

// 2. A WebP upload that cannot be shrunk any more; CompressX keeps a same-name WebP and an AVIF that are bigger.
$wpath = $up['path'] . '/plk-copies-' . $tag . '.webp';
// Saved the way the fix saves it (WordPress image editor, quality 82): a second pass gains nothing.
$tmpp  = $up['path'] . '/plk-copies-src-' . $tag . '.png';
imagepng( $noisy( 960, 1280, 5, 40 ), $tmpp );
$ed = wp_get_image_editor( $tmpp );
$ed->set_quality( 82 );
$ed->save( $wpath, 'image/webp' );
wp_delete_file( $tmpp );
for ( $i = 0; $i < 6; $i++ ) { // re-encode until another pass gains less than 10 % (like an image Plakette already shrank)
	clearstatcache();
	$prev = filesize( $wpath );
	$ed   = wp_get_image_editor( $wpath );
	$ed->set_quality( 82 );
	$ed->save( $wpath . '.t.webp', 'image/webp' );
	rename( $wpath . '.t.webp', $wpath );
	clearstatcache();
	if ( filesize( $wpath ) > $prev * 0.92 ) {
		break;
	}
}
$id2   = $attach( $wpath, 'image/webp' );
$same2 = $mirror( $wpath );
$avif2 = $mirror( $wpath ) . '.avif';
file_put_contents( $same2, str_repeat( 'S', filesize( $wpath ) + 400000 ) );
file_put_contents( $avif2, str_repeat( 'V', filesize( $wpath ) + 500000 ) );
// Used in a synced pattern (published, but no page of its own): delivery unknown, judged by the files.
$block = wp_insert_post( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'PLK Muster', 'post_content' => '<img src="' . wp_get_attachment_url( $id2 ) . '">' ) );

// 3. A heavy JPEG only used on a draft page: nobody downloads it.
$dpath = $up['path'] . '/plk-copies-draft-' . $tag . '.jpg';
imagejpeg( $noisy( 1500, 2000, 9 ), $dpath, 95 );
$id3   = $attach( $dpath, 'image/jpeg' );
$draft = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'PLK Entwurf', 'post_content' => '<img src="' . wp_get_attachment_url( $id3 ) . '">' ) );
Plakette_Image_Usage::flush();

echo 'JPEG: ' . size_format( filesize( $jpg ) ) . ', WebP: ' . size_format( filesize( $wpath ) ) . "\n";

$copies = Plakette_Image_Delivery::modern_copies( $wpath );
$ok( isset( $copies[ $same2 ], $copies[ $avif2 ] ), 'CompressX-Kopie gleichen Namens (bild.webp) wird gefunden' );
$ok( Plakette_Image_Delivery::modern_copy_bytes( $jpg ) === filesize( $avif1 ), 'ausgelieferte Kopie = AVIF (nicht die kleinste)' );
$ok( ! Plakette_Image_Usage::is_used( $id3, $dpath ), 'Bild nur im Entwurf gilt als unbenutzt' );

$before = $items();
$ok( ! isset( $before[ 'att:' . $id3 ] ), 'Entwurfs-Bild wird nicht beanstandet' );
$sub2 = $before[ 'att:' . $id2 ]['sub'] ?? '';
echo '  ' . $sub2 . "\n";
$ok( isset( $before[ 'att:' . $id2 ] ) && str_contains( $sub2, 'AVIF-Kopie von CompressX' ) && str_contains( $sub2, 'größer als das Bild' ) && str_contains( $sub2, 'trotzdem' ), 'WebP mit großer Kopie: Kopie als Grund benannt' );
$sub1 = $before[ 'att:' . $id1 ]['sub'] ?? '';
echo '  ' . $sub1 . "\n";
// This test server has no CompressX rewrite: visitors get the JPEG itself – the report must say so.
$ok( isset( $before[ 'att:' . $id1 ] ) && str_contains( $sub1, 'nicht ausgeliefert' ), 'JPEG beanstandet, Kopie hier nicht ausgeliefert' );

$orig1  = md5_file( $jpg );
$orig2  = md5_file( $wpath );
$oavif  = md5_file( $avif1 );
$osame  = md5_file( $same2 );
$meta1  = wp_get_attachment_metadata( $id1 );
$undo   = array();
$msg    = $check->fix( array( 'items' => array( array( 'id' => 'att:' . $id1 ), array( 'id' => 'att:' . $id2 ) ) ), $undo );
echo 'Meldung: ' . ( is_wp_error( $msg ) ? 'FEHLER ' . $msg->get_error_message() : $msg ) . "\n";
$ok( is_string( $msg ), 'Fix ohne Fehler' );
clearstatcache();
$m1 = wp_get_attachment_metadata( $id1 );
$ok( filesize( $jpg ) <= Plakette_Check_Large_Images::MAX_BYTES || max( $m1['width'], $m1['height'] ) === Plakette_Check_Large_Images::MIN_SIDE, 'JPEG verkleinert (' . $m1['width'] . '×' . $m1['height'] . ', ' . size_format( filesize( $jpg ) ) . ')' );
$ok( max( $m1['width'], $m1['height'] ) >= Plakette_Check_Large_Images::MIN_SIDE, 'nie unter 1920 px' );
$bigger = array_filter( (array) $m1['sizes'], fn( $s ) => $s['width'] > $m1['width'] || $s['height'] > $m1['height'] );
$ok( ! $bigger, 'keine Bildgröße größer als das Original mehr im srcset' );
$ok( ! is_file( $avif1 ) || filesize( $avif1 ) < filesize( $jpg ), 'JPEG: alte AVIF-Kopie erneuert oder entfernt' );
$ok( ! is_file( $webp1 ) || ( filesize( $webp1 ) < filesize( $jpg ) && filemtime( $webp1 ) >= filemtime( $jpg ) ), 'JPEG: alte WebP-Kopie erneuert' );
$ok( md5_file( $wpath ) === $orig2, 'WebP-Datei selbst unverändert (nicht kleiner zu bekommen)' );
$ok( str_contains( (string) $msg, 'Kopien erneuert' ), 'Meldung nennt die erneuerte Kopie' );
$ok( ( ! is_file( $same2 ) || filesize( $same2 ) < filesize( $wpath ) ) && ( ! is_file( $avif2 ) || filesize( $avif2 ) < filesize( $wpath ) ), 'WebP: zu große Kopien erneuert oder entfernt' );

$after = $items();
$ok( ! isset( $after[ 'att:' . $id2 ] ), 'nach dem Fix: WebP nicht mehr beanstandet' );
$ok( ! isset( $after[ 'att:' . $id1 ] ), 'nach dem Fix: JPEG nicht mehr beanstandet' );

// Undo.
$err = Plakette_Log::apply_ops( $undo );
clearstatcache();
$ok( ! $err, 'Rückgängig ohne Fehler' . ( $err ? ': ' . implode( ' ', $err ) : '' ) );
$ok( md5_file( $jpg ) === $orig1 && wp_get_attachment_metadata( $id1 ) == $meta1, 'JPEG und Metadaten zurück' );
$ok( is_file( $avif1 ) && md5_file( $avif1 ) === $oavif && is_file( $same2 ) && md5_file( $same2 ) === $osame, 'alte Kopien zurück' );

// Clean up.
foreach ( array( $id1, $id2, $id3 ) as $id ) {
	wp_delete_attachment( $id, true );
}
foreach ( array( $avif1, $webp1, $same2, $avif2 ) as $f ) {
	if ( is_file( $f ) ) {
		wp_delete_file( $f );
	}
}
wp_delete_post( $page, true );
wp_delete_post( $draft, true );
wp_delete_post( $block, true );
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
