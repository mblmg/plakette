<?php
/**
 * Test: an undo that cannot delete a file says so, stays open and can be repeated – without replaying the other steps.
 * Run: cd wordpress && wp eval-file ../plakette/tests/undo-files.php   (cleans up after itself; not as root)
 */
$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fail += $cond ? 0 : 1;
};
global $wpdb;
$dir = WP_CONTENT_DIR . '/plk-undo-test';
$run = 'plkundotest' . wp_rand( 1000, 9999 );
$row = fn() => current( array_filter( Plakette_Log::runs( 5 ), fn( $r ) => $r['run_id'] === $run ) );
wp_mkdir_p( $dir . '/sub' );
file_put_contents( $dir . '/a.php', 'x' );
file_put_contents( $dir . '/sub/b.php', 'x' );
update_option( 'plk_undo_test', 'neu', false );
Plakette_Log::add( $run, 'test', 'Test', array( array( 'option', 'plk_undo_test', true, 'alt' ), array( 'file_delete', $dir . '/a.php' ), array( 'file_delete', $dir . '/sub' ), array( 'file_delete', $dir . '/gibtsnicht' ) ) );
chmod( $dir, 0555 );
$r = Plakette_Log::undo_run( $run );
$ok( is_wp_error( $r ) && str_contains( $r->get_error_message(), 'plk-undo-test/a.php' ), 'gesperrte Datei wird gemeldet: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'ok' ) );
$ok( 'alt' === get_option( 'plk_undo_test' ), 'die übrigen Schritte sind ausgeführt' );
$ok( ! $row()['undone'] && $row()['undoable'], 'Eintrag bleibt offen' );
update_option( 'plk_undo_test', 'später geändert', false );
chmod( $dir, 0755 );
$ok( true === Plakette_Log::undo_run( $run ), 'zweiter Versuch klappt' );
$ok( ! file_exists( $dir . '/a.php' ) && ! is_dir( $dir . '/sub' ), 'Datei und Ordner sind weg' );
$ok( 'später geändert' === get_option( 'plk_undo_test' ), 'spätere Änderung bleibt erhalten' );
$ok( $row()['undone'] && is_wp_error( Plakette_Log::undo_run( $run ) ), 'Eintrag ist abgeschlossen' );
$wpdb->delete( Plakette_Log::table(), array( 'run_id' => $run ) );
delete_option( 'plk_undo_test' );
Plakette_Log::rrmdir( $dir );
echo $fail ? "\n$fail FEHLER\n" : "\nalles ok\n";
