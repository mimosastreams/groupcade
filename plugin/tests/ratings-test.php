<?php
// Question ratings from real answers. LOCAL TEST SITES ONLY (it changes question levels and totals).
// Run: php plugin/tests/ratings-test.php /path/to/wordpress
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
require rtrim( $argv[1] ?? '/tmp/site', '/' ) . '/wp-load.php';
global $wpdb;
$bad = 0;
$ok  = function ( $c, $m ) use ( &$bad ) { echo ( $c ? 'ok' : 'FAIL' ), "  $m\n"; $bad += $c ? 0 : 1; };
$R   = 'GC_Trivia_Ratings';
foreach ( array(
	array( 'easy', 15, 15, 5, 'medium' ), array( 'easy', 9, 21, 5, 'hard' ), array( 'easy', 58, 42, 5, '' ), array( 'easy', 57, 43, 5, 'medium' ), array( 'easy', 100, 0, 5, '' ),
	array( 'medium', 50, 50, 5, '' ), array( 'medium', 66, 34, 5, '' ), array( 'medium', 67, 33, 5, 'easy' ), array( 'medium', 36, 64, 5, '' ), array( 'medium', 35, 65, 5, 'hard' ),
	array( 'hard', 44, 56, 5, '' ), array( 'hard', 45, 55, 5, 'medium' ), array( 'hard', 80, 20, 5, 'easy' ), array( 'hard', 0, 30, 5, '' ),
	array( 'easy', 0, 29, 9, '' ), array( 'easy', 0, 200, 2, '' ),
) as $x ) {
	$got = $R::suggest( $x[0], $x[1], $x[2], $x[3] );
	$ok( $got === $x[4], "$x[0] with $x[1] right, $x[2] wrong, $x[3] games -> " . ( $x[4] ?: 'no change' ) . ( $got === $x[4] ? '' : " (got '$got')" ) );
}
$wpdb->query( 'DELETE FROM ' . $R::table() );
$ids = array_keys( array_filter( GC_Trivia_Bank::all(), function ( $q ) { return 'easy' === $q[0]; } ) );
list( $a, $b ) = $ids;
$state = function ( $id ) { return array( 'qid' => $id, 'right' => 2, 'qt' => array_slice( GC_Trivia_Bank::get( $id ), 2 ) ); };
for ( $i = 0; $i < 4; $i++ ) { $R::record( $state( $a ), array( 3, 4, 2, 1 ), 12 ); $R::record( $state( $b ), array( 3, 4, 2, 1 ), 10 ); }
$R::record( $state( $a ), array( 0, 0, 0, 0 ), 12 );
$R::record( array( 'qid' => -5 ) + $state( $a ), array( 1, 0, 0, 0 ), 1 );
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $R::table() . ' WHERE qid = %d', $a ), ARRAY_A );
$ok( array( 4, 8, 32, 8 ) === array_map( 'intval', array( $row['asked'], $row['n_right'], $row['n_wrong'], $row['n_none'] ) ), 'totals add up; empty rooms are skipped' );
$ok( 2 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $R::table() ), 'pack questions are not counted' );
$ok( 2 === count( $R::suggestions() ) && '20% of 40' === $R::short( $a ), 'both questions are suggested' );

$mail = array();
add_filter( 'pre_wp_mail', function ( $x, $m ) use ( &$mail ) { $mail[] = $m; return true; }, 99, 2 );
$R::monthly();
$ok( 1 === count( $mail ) && '2 trivia questions look wrongly rated' === $mail[0]['subject'] && get_option( 'admin_email' ) === $mail[0]['to'], 'the monthly check emails the admin' );
$next = wp_next_scheduled( $R::CRON );
$ok( $next && '1 09:00' === wp_date( 'j H:i', $next ), 'next check is on the 1st at 9:00' );

// Approve one and keep the other, through the real form handler.
add_filter( 'wp_redirect', function ( $u ) { throw new Exception( $u ); } );
$post = function ( $fields ) use ( $R ) {
	$_POST = $fields; $_REQUEST = $fields + array( '_wpnonce' => wp_create_nonce( 'gc_ratings' ) );
	try { $R::save(); } catch ( Exception $e ) { return $e->getMessage(); }
};
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ids', 'number' => 1 ) )[0] );
$ok( str_contains( $post( array( 'pick' => array( $a => 'medium' ), 'change' => 1 ) ), 'changed=0' ), 'an out of date suggestion is not applied' );
$ok( str_contains( $post( array( 'pick' => array( $a => 'hard' ), 'change' => 1 ) ), 'changed=1' ) && 'hard' === GC_Trivia_Bank::get( $a )[0], 'approving changes the level the game uses' );
$ok( str_contains( $post( array( 'pick' => array( $b => 'hard' ), 'keep' => 1 ) ), 'kept=1' ) && 'easy' === GC_Trivia_Bank::get( $b )[0] && ! $R::suggestions(), 'a kept question is not suggested again' );
$R::monthly();
$ok( 1 === count( $mail ), 'no email when nothing is waiting' );

// New words: the old totals no longer count.
update_post_meta( $a, 'gc_wrong1', 'Something else entirely' ); GC_Trivia_Questions::flush();
$R::record( $state( $a ), array( 0, 0, 1, 0 ), 1 );
$ok( 2 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $R::table() . ' WHERE qid = %d', $a ) ), 'a reworded question starts again' );
update_post_meta( $a, 'gc_level', 'easy' ); GC_Trivia_Questions::flush();
echo $bad ? "$bad problems\n" : "all ok\n";
exit( $bad ? 1 : 0 );
