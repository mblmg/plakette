<?php
/**
 * Test: transparent images keep their transparency – whatever the server's image library does.
 *  - Plakette_Image_Alpha judges real files of both libraries (GD and Imagick, PNG/WebP/AVIF),
 *  - an encoder that drops the transparency (here Imagick → AVIF, plus a simulated one) never produces a copy,
 *  - copies made by an older version without transparency are not delivered and are removed at the next conversion,
 *  - "Bilder verkleinern" leaves the image alone rather than losing its background; an empty WebP file is refused.
 *
 * Run: cd wordpress && wp eval-file ../plakette/tests/image-alpha.php
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 1 ) );
require_once ABSPATH . 'wp-admin/includes/image.php';
foreach ( array( '', '-gd', '-imagick' ) as $f ) {
	require_once ABSPATH . WPINC . '/class-wp-image-editor' . $f . '.php';
}
$up   = wp_upload_dir();
$base = $up['path'] . '/plk-alpha-' . strtolower( wp_generate_password( 5, false, false ) );
$all  = array();
$draw = function ( $file, $transparent, $palette = false, $w = 2400, $h = 1600 ) use ( &$all ) {
	$im = imagecreatetruecolor( $w, $h );
	imagealphablending( $im, false );
	imagesavealpha( $im, true );
	imagefill( $im, 0, 0, imagecolorallocatealpha( $im, 250, 250, 250, $transparent ? 127 : 0 ) );
	mt_srand( 5 );
	for ( $y = 400; $y < 1200; $y += 4 ) {
		for ( $x = 600; $x < 1800; $x += 4 ) {
			imagefilledrectangle( $im, $x, $y, $x + 3, $y + 3, imagecolorallocatealpha( $im, mt_rand( 0, 255 ), mt_rand( 0, 255 ), $x % 256, 0 ) );
		}
	}
	if ( $palette ) {
		imagetruecolortopalette( $im, false, 200 );
		if ( $transparent ) {
			imagecolortransparent( $im, imagecolorat( $im, 2, 2 ) );
		}
	}
	imagepng( $im, $file );
	$all[] = $file;
	return $file;
};
$clear   = $draw( $base . '-clear.png', true );
$palette = $draw( $base . '-palette.png', true, true );
$opaque  = $draw( $base . '-opaque.png', false );
$oppal   = $draw( $base . '-oppal.png', false, true );
$A       = 'Plakette_Image_Alpha';
$ok( $A::has_channel( $clear ) && $A::has_channel( $palette ) && ! $A::has_channel( $oppal ), 'reads the alpha channel of PNG files' );

// A JPEG as "result": every transparency is gone.
$jpg = $base . '-flat.jpg';
imagejpeg( imagecreatetruecolor( 100, 67 ), $jpg );
$all[] = $jpg;
$ok( ! $A::kept( $clear, $jpg ) && ! $A::kept( $palette, $jpg ), 'transparent → JPEG is recognised as a loss' );
$ok( $A::kept( $opaque, $jpg ) && $A::kept( $oppal, $jpg ), 'an opaque PNG may lose its unused channel' );
$ok( ! $A::kept( $clear, $opaque, true ), 'a file with a channel but without the transparency is a loss (pixels)' );

// Both libraries, all formats – compared with GD, which decodes all three formats (independent of our header check).
$seen = 0;
foreach ( array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' ) as $class ) {
	foreach ( array( 'png', 'webp', 'avif' ) as $ext ) {
		if ( ! $class::test() || ! $class::supports_mime_type( 'image/' . $ext ) ) {
			echo "     $class writes no $ext here\n";
			continue;
		}
		$e = new $class( $clear );
		$e->load();
		$e->resize( 1200, 1200 );
		$s     = $e->save( $base . "-$class.$ext", 'image/' . $ext );
		$all[] = $s['path'];
		$im    = imagecreatefromstring( file_get_contents( $s['path'] ) );
		$truth = imagecolorsforindex( $im, imagecolorat( $im, 3, 3 ) )['alpha'] > 120;
		$ok( $truth === $A::kept( $clear, $s['path'], 'avif' !== $ext ), "$class → $ext: judged right (" . ( $truth ? 'kept' : 'LOST by the server' ) . ')' );
		++$seen;
	}
}
$ok( $seen > 2, 'formats tested: ' . $seen );

// An encoder without transparency: Plakette keeps no such copy.
class Plk_Flat_Editor extends WP_Image_Editor_GD {
	public static $on = true;
	protected function _save( $image, $filename = null, $mime_type = null ) {
		if ( self::$on ) {
			$flat = imagecreatetruecolor( imagesx( $image ), imagesy( $image ) );
			imagecopy( $flat, $image, 0, 0, 0, 0, imagesx( $image ), imagesy( $image ) );
			imagesavealpha( $flat, false );
			for ( $i = 0; $i < 1; $i++ ) {
				imagejpeg( $flat, $filename . '.tmp.jpg' );
				$flat = imagecreatefromjpeg( $filename . '.tmp.jpg' );
				unlink( $filename . '.tmp.jpg' );
			}
			$image = $flat;
		}
		return parent::_save( $image, $filename, $mime_type );
	}
}
$flat = fn() => array( 'Plk_Flat_Editor' );
add_filter( 'wp_image_editors', $flat );
$r = Plakette_Modern_Images::convert_file( $clear );
$ok( ! $r['created'] && ! is_file( $clear . '.webp' ) && ! is_file( $clear . '.avif' ), 'flattening encoder: no copy of the transparent PNG' );

$att = function ( $file ) {
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'plk alpha', 'post_status' => 'inherit' ), $file );
	list( $w, $h ) = getimagesize( $file );
	wp_update_attachment_metadata( $id, array( 'width' => $w, 'height' => $h, 'file' => _wp_relative_upload_path( $file ), 'sizes' => array() ) );
	return $id;
};
$id    = $att( $clear );
$md5   = md5_file( $clear );
$undo  = array();
$check = Plakette_Auditor::get( 'speed_images' );
$res   = $check->fix( array( 'items' => array( array( 'id' => 'att:' . $id ) ) ), $undo );
$ok( is_wp_error( $res ) && md5_file( $clear ) === $md5 && get_attached_file( $id ) === $clear, 'flattening encoder: "Bilder verkleinern" does not touch the image: ' . ( is_wp_error( $res ) ? $res->get_error_message() : $res ) );
remove_filter( 'wp_image_editors', $flat );

// A copy an older version made without transparency.
Plk_Flat_Editor::$on = false;
$im = imagecreatetruecolor( 200, 133 );
imagewebp( $im, $clear . '.webp' );
touch( $clear . '.webp', time() + 5 );
$url = wp_get_attachment_url( $id );
$ok( '' === Plakette_Modern_Images::copy_url( $url, 'webp' ), 'an old copy without transparency is not delivered' );
$r = Plakette_Modern_Images::convert_file( $clear );
$ok( ! is_file( $clear . '.webp' ) || $A::has_channel( $clear . '.webp' ), 'and is replaced at the next conversion' );
$ok( ! is_file( $clear . '.avif' ) || $A::has_channel( $clear . '.avif' ), 'AVIF copy only with transparency' );
echo '     copies now: ' . implode( ', ', array_map( 'basename', array_keys( $r['created'] ) ) ) . "\n";

// The real fix with the real library.
$undo = array();
$res  = $check->fix( array( 'items' => array( array( 'id' => 'att:' . $id ) ) ), $undo );
$now  = get_attached_file( $id );
echo '     ' . ( is_wp_error( $res ) ? $res->get_error_message() : $res ) . "\n";
$ok( $A::kept( $now, $now, true ) && $A::has_channel( $now ), 'real library: image after the fix still transparent (' . wp_basename( $now ) . ')' );
Plakette_Log::apply_ops( $undo );
clearstatcache();
$ok( get_attached_file( $id ) === $clear && md5_file( $clear ) === $md5, 'undo restores the original byte for byte' );

// GD writes an empty WebP from a palette PNG.
$gd = fn() => array( 'WP_Image_Editor_GD' );
add_filter( 'wp_image_editors', $gd );
$id2  = $att( $oppal );
$undo = array();
$r    = @Plakette_Image_Replace::to_webp( $id2, 9999, $undo );
$file = get_attached_file( $id2 );
$ok( filesize( $file ) > 0 && ( is_wp_error( $r ) || getimagesize( $file ) ), 'palette PNG with GD: never replaced by an empty file' );
Plakette_Log::apply_ops( $undo );
remove_filter( 'wp_image_editors', $gd );

wp_delete_attachment( $id, true );
wp_delete_attachment( $id2, true );
foreach ( glob( $base . '*' ) as $f ) {
	unlink( $f );
}
echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
