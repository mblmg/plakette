<?php
/**
 * Test: security headers reach pages that a page cache serves before WordPress starts (rules in .htaccess).
 * Needs a real Apache + PHP and an active foreign page cache (e.g. WP-Optimize) – Playground and WP-CLI have no .htaccess.
 * Run inside the web server as an administrator, e.g. from an mu-plugin on `init`:  include '…/tests/header-rules.php';
 * Changes .htaccess and the module sec_headers, puts both back at the end.
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
$get   = function ( $path, $args = array() ) {
	Plakette_Security::request( home_url( $path ), $args );
	return Plakette_Security::request( home_url( $path ), $args );
};
$check = new Plakette_Check_Sec_Headers();
$file  = Plakette_Env::htaccess_path();
$first = file_get_contents( $file );
Plakette_Env::write_htaccess_block( Plakette_Security::HEADERS_MARKER, array() ); // start without our rules
$orig  = file_get_contents( $file );
$old   = Plakette_Modules::get( 'sec_headers' );
$post  = wp_insert_post( array( 'post_title' => 'Header-Test', 'post_status' => 'publish', 'post_content' => 'x' ) );
$embed = wp_make_link_relative( get_post_embed_url( $post ) );
$all   = array( 'x-content-type-options', 'x-frame-options', 'referrer-policy', 'permissions-policy' );
if ( 0 === strpos( home_url(), 'https://' ) ) {
	$all[] = 'strict-transport-security';
}
$has   = fn( $res ) => ! array_diff( $all, array_keys( $res['headers'] ) );
$once  = fn( $res ) => ! array_filter( $all, fn( $h ) => 'permissions-policy' !== $h && false !== strpos( $res['headers'][ $h ] ?? '', ',' ) );
$undo_all = fn( $ops ) => Plakette_Log::apply_ops( $ops );

// Site as reported: PHP sends the headers, the cache answers first.
delete_transient( Plakette_Security::HEADERS_FAILED );
$list = Plakette_Check_Sec_Headers::missing( new Plakette_Context() );
$list['Permissions-Policy'] = Plakette_Check_Sec_Headers::permissions_policy( array( 'https://www.google.com' ) ); // with quotes
Plakette_Modules::set( 'sec_headers', $list );
Plakette_Page_Cache::purge_all();
$r = $check->run( new Plakette_Context() );
$ok( 'warn' === $r['status'] && ! isset( $r['kind'] ) && ! empty( $r['fix_label'] ), 'Ausgangslage: Header kommen nicht an, Knopf wird angeboten: ' . ( $r['fix_label'] ?? $r['detail'] ) );

$undo = array();
$m    = $check->fix( array(), $undo );
$ok( is_string( $m ), 'Fix: ' . ( is_wp_error( $m ) ? $m->get_error_message() : $m ) );
echo '     Regelart: ' . Plakette_Security::header_rules_style() . "\n";
$home = $get( '/' );
$ok( $has( $home ) && $once( $home ), 'Startseite aus dem Cache (' . ( $home['headers']['wpo-cache-status'] ?? 'kein WP-Optimize' ) . '): alle Header, je einmal' );
$miss = Plakette_Security::request( home_url( '/?x=' . wp_rand() ) );
$ok( $has( $miss ) && $once( $miss ), 'Seite direkt von WordPress: alle Header, je einmal' );
$r = $check->run( new Plakette_Context() );
$ok( 'pass' === $r['status'], 'neue Prüfung: ' . $r['detail'] );
$e = $get( $embed );
$ok( 200 === $e['status'] && empty( $e['headers']['x-frame-options'] ), "Einbettung $embed bleibt einbettbar" );
$css = Plakette_Security::request( includes_url( 'css/dashicons.min.css' ) );
$ok( empty( $css['headers']['permissions-policy'] ), 'CSS-Dateien bleiben unberührt' );
$forged = Plakette_Security::request( home_url( '/?' . Plakette_Security::HEADERS_TEST . '=falsch&x=' . wp_rand() ) );
$ok( $has( $forged ), 'falsches Test-Kennwort schaltet nichts ab' );

$undo_all( $undo );
$ok( '' === Plakette_Security::header_rules_style() && Plakette_Modules::get( 'sec_headers' ) === $list, 'Rückgängig: Regel weg, Modul wie vorher' );

// A server that rejects the rules (here: a broken rule) must be left exactly as before.
file_put_contents( $file, $orig );
$bad = Plakette_Security::write_header_rules( array( 'X-Test' => 'ok', 'X-Kommt-Nie' => '' ) );
$ok( false === $bad && file_get_contents( $file ) === $orig, 'nicht angenommene Regel: .htaccess unverändert zurück' );
$r = $check->run( new Plakette_Context() );
$ok( 'letter' === ( $r['kind'] ?? '' ) && false !== strpos( $r['letter'], 'X-Frame-Options: SAMEORIGIN' ), 'danach: fertige Nachricht an den Hoster' );
$plain = Plakette_Security::header_rules( $list, 'plain' );
Plakette_Env::write_htaccess_block( Plakette_Security::HEADERS_MARKER, $plain );
$home = $get( '/' );
$ok( 200 === $home['status'] && $has( $home ), 'einfache Regelart (LiteSpeed) ist gültig und wirkt' );

file_put_contents( $file, $orig );
$ok( is_array( Plakette_Security::write_header_rules( $list ) ), 'Regeln direkt geschrieben' );
$home = $get( '/' );
$ok( ( $home['headers']['permissions-policy'] ?? '' ) === $list['Permissions-Policy'], 'Anführungszeichen kommen unverändert an: ' . ( $home['headers']['permissions-policy'] ?? 'fehlt' ) );

delete_transient( Plakette_Security::HEADERS_FAILED );
file_put_contents( $file, $first );
Plakette_Modules::set( 'sec_headers', $old );
wp_delete_post( $post, true );
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
