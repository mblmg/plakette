<?php
/**
 * Test: images without alt attribute (a11y_img_alt) – detection, decorative vs. text, delivery, media library, undo.
 * Like schreiauf.de: a Breakdance header logo (SVG) and a loop banner (sized upload) without any alt.
 *
 * Run: cd wordpress && wp eval-file ../plakette/tests/img-alt.php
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

$before_map = Plakette_Modules::get( 'img_alts' );

// A real upload with sizes, alt empty in the media library.
$up   = wp_upload_dir();
$path = $up['path'] . '/plk-test-banner-' . wp_generate_password( 4, false, false ) . '.png';
$im   = imagecreatetruecolor( 1200, 675 );
imagefill( $im, 0, 0, imagecolorallocate( $im, 200, 40, 40 ) );
imagepng( $im, $path );
$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'IMG_2024', 'post_status' => 'inherit' ), $path );
wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $path ) );
$full  = wp_get_attachment_url( $att );
$sized = wp_get_attachment_image_url( $att, 'medium' );
$ok( $sized !== $full, 'Testbild hat eine Zwischengröße' );

// Keys: all sizes of an image share one key; host and query do not matter.
$ok( Plakette_Img_Alt::key( $sized ) === Plakette_Img_Alt::key( $full ), 'Schlüssel gleich für Original und Zwischengröße' );
$ok( Plakette_Img_Alt::key( 'https://example.org/wp-content/uploads/a-1024x576.png?ver=2' ) === '/wp-content/uploads/a.png', 'Schlüssel ohne Host, Größe, Query' );
$ok( '' === Plakette_Img_Alt::key( 'data:image/gif;base64,AAA' ), 'data:-Adressen ohne Schlüssel' );
$ok( Plakette_Img_Alt::attachment( $sized ) === $att, 'Mediathek-Eintrag aus Zwischengröße gefunden' );

$logo = home_url( '/wp-content/uploads/Schrei-Auf-Logo-sw.svg' );
$html = '<html><body><header><img class="bde-image2" src="' . $logo . '" loading="lazy"></header>'
	. '<main><img src="' . $sized . '" width="300"><img src="' . $full . '" alt="Schon beschriftet">'
	. '<img src="' . $full . '" alt=""><img src="/x.png" aria-hidden="true"><img src="/y.png" role="presentation">'
	. '<img src="data:image/gif;base64,AAA" data-src="' . $sized . '"></main>'
	. '<script>var s = \'<img src="' . $logo . '">\';</script></body></html>';

$missing = Plakette_Img_Alt::missing( $html );
$keys    = array_unique( array_column( $missing, 'key' ) );
$ok( 2 === count( $keys ), 'Gefunden: Logo + Banner (alt="" und aria-hidden/role=presentation zählen nicht) – ' . implode( ', ', $keys ) );

// Proposal for the logo: site name.
$ok( 0 === strpos( Plakette_Check_A11y_Img_Alt::suggest( 0, $logo ), 'Logo ' ), 'Vorschlag fürs Logo: „' . Plakette_Check_A11y_Img_Alt::suggest( 0, $logo ) . '“' );

// Fix: logo with text, banner decorative.
$check = new Plakette_Check_A11y_Img_Alt();
$undo  = array();
$msg   = $check->fix(
	array(
		'items' => array(
			array( 'id' => Plakette_Img_Alt::key( $logo ), 'value' => 'Logo Schrei auf', 'decorative' => false ),
			array( 'id' => Plakette_Img_Alt::key( $sized ), 'value' => 'egal', 'decorative' => true ),
		),
	),
	$undo
);
$ok( is_string( $msg ), 'Fix läuft: ' . ( is_wp_error( $msg ) ? $msg->get_error_message() : $msg ) );
$map = Plakette_Modules::get( 'img_alts' );
$ok( isset( $map[ Plakette_Img_Alt::key( $logo ) ] ) && 'Logo Schrei auf' === $map[ Plakette_Img_Alt::key( $logo ) ], 'Logo-Text gespeichert' );
$ok( array_key_exists( Plakette_Img_Alt::key( $sized ), $map ) && '' === $map[ Plakette_Img_Alt::key( $sized ) ], 'Banner als Schmuck gespeichert' );
$ok( '' === (string) get_post_meta( $att, '_wp_attachment_image_alt', true ), 'Schmuckbild: Mediathek-alt bleibt leer' );

$out = Plakette_Img_Alt::apply( $html );
$ok( false !== strpos( $out, 'alt="Logo Schrei auf"' ), 'Auslieferung: Logo bekommt alt-Text' );
$ok( 1 === preg_match( '#<img alt="" src="' . preg_quote( $sized, '#' ) . '" width="300">#', $out ), 'Auslieferung: Banner bekommt alt=""' );
$ok( false !== strpos( $out, 'alt="Schon beschriftet"' ) && 1 === substr_count( $out, 'alt="Schon beschriftet"' ), 'Vorhandenes alt bleibt unverändert' );
$ok( false !== strpos( $out, '<img alt="" src="data:image/gif;base64,AAA" data-src=' ), 'Lazy-Load-Platzhalter: data-src zählt' );
$ok( false !== strpos( $out, 'var s = \'<img src="' . $logo . '">\'' ), 'Code in <script> unverändert' );
$ok( ! Plakette_Img_Alt::missing( $out ), 'Danach fehlt kein alt mehr' );

// Text for an image from the media library: also stored there (if empty).
$undo2 = array();
$check->fix( array( 'items' => array( array( 'id' => Plakette_Img_Alt::key( $full ), 'value' => 'Plakat „Reich mir die Lyra“' ) ) ), $undo2 );
$ok( 'Plakat „Reich mir die Lyra“' === get_post_meta( $att, '_wp_attachment_image_alt', true ), 'Text landet in der Mediathek' );
$ok( 'Plakat „Reich mir die Lyra“' === Plakette_Img_Alt::lookup( $sized ), 'Text überschreibt die Schmuck-Wahl' );

// Empty request → error, nothing stored.
$undo3 = array();
$err   = $check->fix( array( 'items' => array( array( 'id' => '/wp-content/uploads/z.png', 'value' => '' ) ) ), $undo3 );
$ok( is_wp_error( $err ) && ! $undo3, 'Leere Auswahl → Fehlermeldung, keine Änderung' );

// Undo in reverse order.
Plakette_Log::apply_ops( $undo2 );
Plakette_Log::apply_ops( $undo );
$ok( Plakette_Modules::get( 'img_alts' ) === $before_map, 'Rückgängig: Modul wie vorher' );
$ok( '' === (string) get_post_meta( $att, '_wp_attachment_image_alt', true ), 'Rückgängig: Mediathek-alt wieder leer' );

// content_alt: a decorative choice hides the image there as well.
$post = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'PLK alt test', 'post_content' => '<!-- wp:html --><img src="' . $sized . '"><!-- /wp:html -->' ) );
$ok( Plakette_Check_Alt_Text::item_src( 'p:' . $post . ':0' ) === $sized, 'content_alt: Bildadresse aus Item-ID' );
$ca   = new Plakette_Check_Alt_Text();
$undo4 = array();
$msg4 = $ca->fix( array( 'items' => array( array( 'id' => 'p:' . $post . ':0', 'value' => '', 'decorative' => true ) ) ), $undo4 );
$ok( null !== Plakette_Img_Alt::lookup( $sized ) && '' === Plakette_Img_Alt::lookup( $sized ), 'content_alt: Schmuck gespeichert (' . $msg4 . ')' );
$ok( false === strpos( get_post_field( 'post_content', $post ), 'alt=' ), 'content_alt: Inhalt unverändert' );
Plakette_Log::apply_ops( $undo4 );
$ok( Plakette_Modules::get( 'img_alts' ) === $before_map, 'content_alt: Rückgängig' );

wp_delete_post( $post, true );
wp_delete_attachment( $att, true );
echo $fail ? "\n$fail Fehler\n" : "\nAlles ok\n";
