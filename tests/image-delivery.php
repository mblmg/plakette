<?php
/**
 * Test: what visitors load is recognised correctly – inline CSS backgrounds, outdated files after a conversion, the
 * phone size for sizes="auto" and names that belong to the size (report of 2026-12-22, i-make.media).
 * Run: cd wordpress && wp eval-file ../plakette/tests/image-delivery.php   (cleans up after itself)
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
$css = fn( $html ) => array_column( array_filter( Plakette_Image_Delivery::images( $html, 'https://x.de/a/' ), fn( $r ) => 'css' === $r['via'] ), 'fallback' );
$b   = 'https://x.de/b.jpg';
$ok( $css( '<div class="z" style="background-image: url(https://x.de/b.jpg"><p>x</p>' ) === array( $b ), 'Hintergrund ohne schließende Klammer (Breakdance)' );
$ok( $css( '<div style="color:red;background:#fff url(&quot;/b.jpg&quot;) no-repeat">' ) === array( $b ), 'background-Kurzform mit HTML-Entities' );
$ok( $css( "<div style='background-image:url(\"/b.jpg\"),url(/c.png)'>" ) === array( $b, 'https://x.de/c.png' ), 'mehrere Ebenen' );
$ok( ! $css( '<div style="background:url(data:image/png;base64,AAAA)"><div style="background:url(/b.jpg);background:none"><div style="display:none;background:url(/b.jpg)"><p title="background:url(/b.jpg)"><script>x=\'<div style="background:url(/b.jpg)">\'</script>' ), 'data:, überschrieben, ausgeblendet, anderes Attribut, Skript: kein Treffer' );
$ok( 2 === count( Plakette_Image_Delivery::images( '<div style="background-image:url(/b.jpg)"><img src="/b.jpg">', 'https://x.de/' ) ), 'als Bild und als Hintergrund: zwei Downloads' );

$c    = array_map( fn( $w ) => array( 'url' => (string) $w, 'w' => (float) $w, 'x' => null ), array( 300, 768, 1024, 1536, 1678 ) );
$pick = fn( $sizes, $width ) => Plakette_Image_Delivery::pick( $c, $sizes, 412, 2.6, $width );
$ok( '1024' === $pick( 'auto', 1678 ) && '1024' === $pick( 'auto, (max-width: 1678px) 100vw, 1678px', 1678 ), 'sizes=auto am Handy: 1024er' );
$ok( '1536' === $pick( '100vw', 1678 ), 'sizes=100vw bleibt genau: 1536er' );
$ok( '768' === $pick( 'auto', 200 ), 'sizes=auto, kleines Bild: Breite aus dem Attribut' );

// Real files on a page.
require_once ABSPATH . 'wp-admin/includes/image.php';
$up    = wp_upload_dir();
$tag   = strtolower( wp_generate_password( 5, false, false ) );
$noise = function ( $w, $h, $step ) {
	$im = imagecreatetruecolor( $w, $h );
	mt_srand( 5 );
	for ( $y = 0; $y < $h; $y += $step ) {
		for ( $x = 0; $x < $w; $x += $step ) {
			imagefilledrectangle( $im, $x, $y, $x + $step, $y + $step, mt_rand( 0, 0xFFFFFF ) );
		}
	}
	return $im;
};
$add = function ( $im, $name ) use ( $up ) {
	$f = $up['path'] . '/' . $name;
	imagejpeg( $im, $f, 80 );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => $name, 'post_status' => 'inherit' ), $f );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $f ) );
	return array( $id, $f, $up['url'] . '/' . $name );
};
list( $big, $big_f, $big_u )    = $add( $noise( 2200, 1700, 6 ), "plk-dlv-gross-$tag.jpg" );
list( $mid, $mid_f, $mid_u )    = $add( $noise( 800, 640, 3 ), "plk-dlv-mittel-$tag.jpg" );
list( $conv, $conv_f )          = $add( $noise( 1600, 1230, 5 ), "plk-dlv-neu-$tag.jpg" );
$old = $up['path'] . "/plk-dlv-neu-$tag-1536x1230.png";
imagepng( $noise( 600, 480, 1 ), $old );
$old_u  = $up['url'] . '/' . basename( $old );
$lone   = $up['path'] . "/plk-dlv-fremd-$tag-1536x1230.png";
copy( $old, $lone );
$small  = wp_get_attachment_image_url( $big, 'medium' );
$srcset = fn( $u ) => '<img src="' . $u . '" srcset="' . $small . ' 300w" sizes="300px" width="300" alt="x">';
echo '     Testbilder: ' . implode( ', ', array_map( fn( $f ) => basename( $f ) . ' ' . size_format( filesize( $f ) ), array( $big_f, $mid_f, $conv_f, $old ) ) ) . "\n";
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "plk delivery $tag", 'post_content' => 'x' ) );
$run  = function ( $html ) use ( $page ) {
	global $wpdb; // unfiltered: wp_kses would repair the missing bracket
	$wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_modified' => current_time( 'mysql' ) ), array( 'ID' => $page ) );
	clean_post_cache( $page );
	delete_transient( Plakette_Image_Usage::CACHE );
	Plakette_Page_Cache::purge_all();
	$r     = Plakette_Auditor::get( 'speed_images' )->run( new Plakette_Context() );
	$items = array();
	foreach ( (array) ( $r['items'] ?? array() ) as $it ) {
		$items[ $it['id'] ] = $it['sub'];
	}
	return array( $items, implode( "\n", array_filter( array_column( $r['hints'] ?? array(), 'text' ), fn( $t ) => str_contains( $t, 'plk-dlv' ) ) ), $r );
};

list( $items, $hints, $r0 ) = $run( $srcset( $big_u ) );
$ok( ! isset( $items[ "att:$big" ] ) && '' === $hints, 'nur kleine Fassung als Bild: kein Befund' );
list( $items, $hints, $r1 ) = $run( $srcset( $big_u ) . '<div style="background-image: url(' . $big_u . '">x</div>' );
$ok( str_contains( $items[ "att:$big" ] ?? '', 'als Hintergrundbild geladen' ), 'großes Original als Hintergrund: ' . ( $items[ "att:$big" ] ?? 'kein Befund' ) );
$covered = fn( $r ) => (int) ( preg_match( '/(\d+) große?s? Original/', implode( ' ', (array) ( $r['base_notes'] ?? array() ) ), $m ) ? $m[1] : 0 );
$ok( $covered( $r1 ) === $covered( $r0 ) - 1, 'zählt nicht mehr als „wird nicht ausgeliefert“' );
list( $items, $hints ) = $run( '<img src="' . wp_get_attachment_image_url( $mid, 'medium' ) . '" alt="x"><div style="background-image: url(' . $mid_u . ')">x</div>' );
$ok( ! isset( $items[ "att:$mid" ] ) && str_contains( $hints, 'Das Original wird als Hintergrund geladen' ) && str_contains( $hints, 'zusätzlich zum normalen Bild' ), "Original über 250 KB: $hints" );
list( $items, $hints ) = $run( '<img src="' . $old_u . '" alt="x"><img src="' . str_replace( 'neu', 'fremd', $old_u ) . '" alt="x">' );
$lines = explode( "\n", $hints );
$ok( str_contains( $lines[0], 'veraltete Fassung' ) && str_contains( $lines[0], "plk-dlv-neu-$tag.jpg (Nr. $conv)" ) && str_contains( $lines[0], basename( $old ) ), 'umgewandelt: ' . $lines[0] );
$ok( ! isset( $items[ "att:$conv" ] ), 'Bild der Mediathek wird dafür nicht zum Verkleinern angeboten' );
$ok( str_contains( $lines[1] ?? '', 'nicht aus der Mediathek' ) && str_contains( $lines[1], basename( $lone ) ), 'wirklich fremd, Name der geladenen Datei: ' . ( $lines[1] ?? '-' ) );
list( $dup, $dup_f ) = $add( $noise( 60, 60, 5 ), "plk-dlv-neu-$tag.jpeg" );
$other = $up['url'] . "/plk-dlv-neu-$tag.png";
$ok( 0 === Plakette_Image_Delivery::converted_id( $other ), 'zwei mögliche Bilder: keine Behauptung' );

wp_delete_post( $page, true );
foreach ( array( $big, $mid, $conv, $dup ) as $id ) {
	wp_delete_attachment( $id, true );
}
foreach ( array( $old, $lone ) as $f ) {
	wp_delete_file( $f );
}
delete_transient( Plakette_Image_Usage::CACHE );
Plakette_Page_Cache::purge_all();
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
