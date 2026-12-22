<?php
/**
 * Test: background images from stylesheets (Plakette_Css_Images, admin.js › cssImages()).
 *   wp eval-file ../plakette/tests/css-images.php          server part, the browser's report is given
 *   wp eval-file ../plakette/tests/css-images.php setup    creates the test page for tests/css-images.mjs
 *   wp eval-file ../plakette/tests/css-images.php result   prints the findings and cleans up
 */
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
$step = $args[0] ?? 'all';
$dir  = wp_get_upload_dir()['basedir'] . '/plk-css-test';
$url  = wp_get_upload_dir()['baseurl'] . '/plk-css-test';
$keep = array( Plakette_Css_Images::OPTION, 'plakette_measure', Plakette_Auditor::OPTION );
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
$setup = function () use ( $dir, $url, $keep ) {
	global $wpdb;
	wp_mkdir_p( $dir . '/img' );
	mt_srand( 3 );
	$im = imagecreatetruecolor( 800, 640 );
	for ( $y = 0; $y < 640; $y += 2 ) {
		for ( $x = 0; $x < 800; $x += 2 ) {
			imagefilledrectangle( $im, $x, $y, $x + 1, $y + 1, mt_rand( 0, 0xFFFFFF ) );
		}
	}
	foreach ( array( 'datei', 'block', 'import', 'davor', 'spaet', 'beides', 'ohne-treffer', 'ueberschrieben', 'desktop', 'versteckt' ) as $n ) {
		imagejpeg( $im, "$dir/img/plkcss-$n.jpg", 85 );
	}
	file_put_contents( "$dir/import.css", '.t-import{background-image:url(img/plkcss-import.jpg)}' );
	file_put_contents(
		"$dir/a.css",
		'@import "import.css"; .t{height:120px} /* url(img/kommentar.jpg) */
		.t-datei{background:#eee url("img/plkcss-datei.jpg") center/cover}
		.t-davor::before{content:"";display:block;height:50px;background-image:url(img/plkcss-davor.jpg)}
		.t-spaet.da{background-image:url(img/plkcss-spaet.jpg)}
		.t-beides{background-image:url(img/plkcss-beides.jpg)}
		.gibt-es-nicht{background-image:url(img/plkcss-ohne-treffer.jpg)}
		.t-ueber{background-image:url(img/plkcss-ueberschrieben.jpg)} .t.t-ueber{background-image:none}
		@media (min-width:900px){.t-desktop{background-image:url(img/plkcss-desktop.jpg)}}
		.t-weg{display:none} .t-weg div{background-image:url(img/plkcss-versteckt.jpg)}'
	);
	$html = '<link rel="stylesheet" href="' . $url . '/a.css?v=1"><style>.t-block{background-image:url(' . $url . '/img/plkcss-block.jpg)}</style>'
		. '<div class="t t-datei"></div><div class="t t-block"></div><div class="t t-import"></div><div class="t t-davor"></div><div class="t t-ueber"></div><div class="t t-desktop"></div><div class="t-weg"><div>x</div></div>'
		. '<div class="t t-beides" style="background-image:url(' . $url . '/img/plkcss-beides.jpg)"></div><div style="height:3000px"></div><div class="t t-spaet"></div>'
		. '<script>new IntersectionObserver(function(e){e.forEach(function(x){if(x.isIntersecting){x.target.classList.add("da")}})}).observe(document.querySelector(".t-spaet"))</script>';
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'plk css test', 'post_content' => 'x' ) );
	$wpdb->update( $wpdb->posts, array( 'post_content' => $html, 'post_modified' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), array( 'ID' => $id ) );
	clean_post_cache( $id );
	update_option( 'plk_css_test', array( 'id' => $id, 'old' => array_map( fn( $o ) => get_option( $o, null ), array_combine( $keep, $keep ) ) ), false );
	delete_option( Plakette_Css_Images::OPTION );
	Plakette_Page_Cache::purge_all();
	return $id;
};
$clean = function () use ( $dir ) {
	$t = get_option( 'plk_css_test' );
	foreach ( $t['old'] as $o => $v ) {
		null === $v ? delete_option( $o ) : update_option( $o, $v, false );
	}
	wp_delete_post( $t['id'], true );
	Plakette_Log::rrmdir( $dir );
	delete_option( 'plk_css_test' );
	Plakette_Page_Cache::purge_all();
};
$found = function () {
	$r    = Plakette_Auditor::get( 'speed_images' )->run( new Plakette_Context() );
	$hits = array();
	foreach ( array_column( $r['hints'] ?? array(), 'text' ) as $t ) {
		if ( preg_match( '/^plkcss-([a-z-]+)\.jpg \([^)]+\) auf \S*plk-css-test\S*: Das Bild wird als Hintergrund geladen/', $t, $m ) ) {
			$hits[] = $m[1];
		}
	}
	sort( $hits );
	preg_match( '/CSS-Dateien deiner Seiten steh[^:]+: ([^.]*plkcss.*?)\. Ob/', implode( "\n", $r['base_notes'] ), $n );
	return array( $hits, $n[1] ?? '' );
};

if ( 'setup' === $step ) {
	echo get_permalink( $setup() ) . "\n";
	return;
}
if ( 'result' === $step ) {
	list( $hits, $note ) = $found();
	echo 'Befunde: ' . implode( ' ', $hits ) . "\nHinweis: " . ( $note ? $note : '-' ) . "\n";
	$clean();
	return;
}
$page = get_permalink( $setup() );
$css  = "$dir/a.css";
list( $hits, $note ) = $found();
$ok( array( 'beides' ) === $hits && str_contains( $note, 'plkcss-' ), "ohne Messung: nur der Inline-Hintergrund ist ein Befund, der Rest ein Hinweis ($note)" );
$img = fn( $n ) => "$url/img/plkcss-$n.jpg";
Plakette_Css_Images::save( array( array( 'page' => $page, 'images' => array( $img( 'datei' ), $img( 'beides' ), $img( 'import' ), 'http://127.0.0.1:22/x.jpg', 'file:///etc/passwd', array( 'x' ), "$url/a.woff2" ) ), array( 'page' => 'https://fremd.example/', 'images' => array( $img( 'block' ) ) ), 'kaputt' ) );
$data = get_option( Plakette_Css_Images::OPTION );
$ok( array( $page ) === array_keys( $data['pages'] ) && 3 === count( $data['pages'][ $page ]['images'] ), 'gespeichert werden nur eigene Seiten und zulässige Bildadressen' );
list( $hits, $note ) = $found();
$ok( array( 'beides', 'datei', 'import' ) === $hits && '' === $note, 'mit Messung: ' . implode( ' ', $hits ) . ', jedes Bild einmal, kein Hinweis' );
file_put_contents( $css, str_replace( 'plkcss-datei', 'plkcss-neu', file_get_contents( $css ) ) );
copy( "$dir/img/plkcss-datei.jpg", "$dir/img/plkcss-neu.jpg" );
list( $hits, $note ) = $found();
$ok( array( 'beides', 'import' ) === $hits && str_contains( $note, 'plkcss-neu.jpg' ), "Bild im CSS ausgetauscht: alter Befund weg, Hinweis auf neue Messung ($note)" );
$clean();
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
