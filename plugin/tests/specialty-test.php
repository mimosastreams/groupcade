<?php
// Specialty categories stay out of "all" and are only used when the host picks them.
// Run: php plugin/tests/specialty-test.php
define( 'ABSPATH', '/' );
define( 'GC_DIR', __DIR__ . '/../groupcade/' );
function get_option( $k, $d = false ) { return $d; }
function update_option() {}
class GC_Trivia_Questions { public static function imported() { return false; } }
require GC_DIR . 'games/trivia/class-gc-trivia-bank.php';
$bad = 0;
function ok( $v, $n ) { global $bad; echo ( $v ? 'ok   ' : 'FAIL ' ) . "$n\n"; $bad += $v ? 0 : 1; }
$sp = GC_Trivia_Bank::specials(); sort( $sp );
$reg = GC_Trivia_Bank::categories();
ok( array( 'Christmas Movies', 'Video Games' ) === $sp, 'specialty: Christmas Movies and Video Games' );
ok( $reg && ! array_intersect( $reg, $sp ), 'regular list has no specialty category' );
ok( array() === GC_Trivia_Bank::only_from( $reg ), 'every regular category means "all"' );
ok( array( 'Video Games' ) === GC_Trivia_Bank::only_from( array( 'Video Games' ) ), 'a host can pick Video Games alone' );
ok( count( $reg ) + 1 === count( GC_Trivia_Bank::only_from( array_merge( $reg, array( 'Video Games' ) ) ) ), 'all plus Video Games keeps Video Games' );
$cat = function ( $ctx ) { return GC_Trivia_Bank::get( GC_Trivia_Bank::pick( 'easy', $ctx ) )[1]; };
$seen = array();
for ( $i = 0; $i < 60; $i++ ) { $seen[ $cat( array() ) ] = 1; }
ok( ! array_intersect( array_keys( $seen ), $sp ), 'default games never ask a specialty question' );
ok( 'Video Games' === $cat( array( 'allowed' => array( 'Video Games' ) ) ), 'picked Video Games get asked' );
exit( $bad ? 1 : 0 );
