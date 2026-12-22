<?php
/**
 * Test: WordPress set to English, content German – the language verdict must not depend on which page was saved last.
 * Run: cd wordpress && wp eval-file ../plakette/tests/site-lang.php   (creates no posts)
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
switch_to_locale( 'en_US' );
$de   = str_repeat( 'Wir backen die Torte für dich und liefern sie auch nach Hause. Der Teig ist mit Butter und das Obst kommt aus der Region. ', 4 );
$en   = str_repeat( 'We bake the cake for you and deliver it to your home. The dough is made with butter and the fruit is from our region. ', 4 );
$ctx  = function ( array $posts, $html = '' ) {
	return new class( $posts, $html ) extends Plakette_Context {
		public function __construct( private array $list, private string $page ) {}
		public function posts() {
			return array_map( fn( $p ) => new WP_Post( (object) ( $p + array( 'ID' => 0, 'post_type' => 'page', 'post_title' => '', 'post_name' => 'x', 'post_status' => 'publish', 'filter' => 'raw' ) ) ), $this->list );
		}
		public function home_ok() {
			return '' !== $this->page;
		}
		public function all_html() {
			return array( 0 => $this->page );
		}
	};
};
$want = fn( ...$a ) => Plakette_Check_A11y_Lang::expected( $ctx( ...$a ) );
if ( Plakette_Modules::get( 'a11y_lang' ) || 'en-US' !== get_bloginfo( 'language' ) ) {
	echo "FAIL Voraussetzung: Modul a11y_lang aus, Sprache en-US\n";
	return;
}
$g = array( 'post_content' => $de );
$e = array( 'post_content' => $en );
$ok( 'de-DE' === $want( array( $g, $g ) ), 'deutscher Inhalt → de-DE' );
$ok( 'de-DE' === $want( array( $g ), "<html><body>$en$en$en</body></html>" ), 'englische Beispielseite in der Stichprobe ändert nichts' );
$ok( 'de-DE' === $want( array( $g, array( 'post_name' => 'hello-world' ) + $e, array( 'post_name' => 'sample-page' ) + $e ) ), 'Beispieltexte von WordPress zählen nicht' );
$ok( 'en-US' === $want( array( $e, $e ) ), 'englischer Inhalt → en-US' );
$ok( 'en-US' === $want( array( $e, $e, $g ) ), 'überwiegend englisch → en-US' );
$ok( 'de-DE' === $want( array( array( 'post_content' => '' ) ), "<html><body>$de</body></html>" ), 'Page-Builder ohne Beitragsinhalt → aus dem HTML' );
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
