<?php
/**
 * Test: switch „keine neuen Standard-Themes“ (security_auto_updates) – line in wp-config.php, state in the same request, undo.
 * Run: cd wordpress && wp eval-file ../plakette/tests/theme-switch.php   (puts wp-config.php back)
 */
$fail  = 0;
$ok    = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
$path  = Plakette_Env::wpconfig_path();
$orig  = file_get_contents( $path );
$check = Plakette_Auditor::get( 'security_auto_updates' );
$name  = 'CORE_UPGRADE_SKIP_NEW_BUNDLED';
$new   = fn() => 'an' === trim( (string) shell_exec( 'wp eval ' . escapeshellarg( "echo defined('$name') && $name ? 'an' : 'aus';" ) ) );
$r     = $check->run( new Plakette_Context() );
$ok( false === $r['switch']['on'] && empty( $r['switch']['blocked'] ), 'aus, Knopf wird angeboten (Status ' . $r['status'] . ')' );
$undo  = array();
$m     = $check->fix( array( 'value' => $r['switch']['value'] ), $undo );
$ok( is_string( $m ) && 1 === count( $undo ), 'Fix: ' . ( is_wp_error( $m ) ? $m->get_error_message() : $m ) );
$ok( $new(), 'WordPress kennt die Einstellung beim nächsten Start' );
$after = $check->run( new Plakette_Context() );
$ok( true === $after['switch']['on'] && $after['status'] === $r['status'], 'Nachprüfung im selben Aufruf: an, Befund unverändert' );
$none  = array();
$ok( is_wp_error( $check->fix( array( 'value' => 'skip_themes' ), $none ) ) && 1 === substr_count( file_get_contents( $path ), $name ), 'zweiter Klick trägt nichts doppelt ein' );
$ok( ! Plakette_Log::apply_ops( $undo ) && file_get_contents( $path ) === $orig, 'Rückgängig: wp-config.php wie vorher' );
$ok( ! $check->run( new Plakette_Context() )['switch']['on'] && ! $new(), 'danach wieder aus' );
if ( file_get_contents( $path ) !== $orig ) {
	file_put_contents( $path, $orig );
}
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
