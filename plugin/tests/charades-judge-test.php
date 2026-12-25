<?php
// Which Charades guesses count. Run: php plugin/tests/charades-judge-test.php /path/to/wordpress
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
require rtrim( $argv[1] ?? '/tmp/site', '/' ) . '/wp-load.php';
$bank = array(); foreach ( GC_Charades_Prompts::load() as $b ) { $bank[ $b[1] ] = array_merge( array( $b[1] ), $b[2] ); }
$bad = 0;
$t = array(
	array( 'brushing your teeth', 'brush teeth', 'right' ), array( 'brushing your teeth', 'Brushing his teeth!', 'right' ), array( 'brushing your teeth', 'brushing teath', 'right' ),
	array( 'brushing your teeth', 'brushing your hair', 'close' ), array( 'walking the dog', 'dog walking', 'right' ), array( 'walking the dog', 'walking a big dog', 'right' ), array( 'walking the dog', 'walking the cat', 'close' ),
	array( 'washing the car', 'washing a cat', 'close' ), array( 'riding a bike', 'ride bike', 'right' ), array( 'riding a bike', 'riding a horse', 'close' ), array( 'running a marathon', 'run a marathon', 'right' ),
	array( 'monkey', 'monkeys', 'right' ), array( 'monkey', 'gorilla', 'wrong' ), array( 'cat', 'car', 'wrong' ), array( 'cat', 'bat', 'wrong' ), array( 'horse', 'house', 'close' ), array( 'elephant', 'elefant', 'right' ),
	array( 'king', 'king', 'right' ), array( 'king', 'k', 'wrong' ), array( 'bull', 'ball', 'close' ), array( 'butterfly', 'fly', 'close' ), array( 'fly', 'butterfly', 'close' ),
	array( 'The Lion King', 'lion king', 'right' ), array( 'Up', 'up', 'right' ), array( 'Up', 'the up movie', 'close' ), array( 'Spider-Man', 'spiderman', 'right' ), array( 'Spider-Man', 'spider man', 'right' ), array( "Santa's sleigh", 'santas sleigh', 'right' ),
	array( 'surfing', 'surf', 'right' ), array( 'surfing', 'skating', 'wrong' ), array( 'E.T.', 'et', 'right' ), array( 'chess', 'chest', 'close' ), array( 'tennis', 'table tennis', 'close' ), array( 'photographer', 'fotographer', 'right' ),
	array( 'brushing your teeth', '!!!', 'wrong' ), array( 'brushing your teeth', 'the', 'wrong' ), array( 'baker', 'bakery', 'right' ), array( 'crying', 'cry', 'right' ),
	array( 'hiding', 'hide', 'right' ), array( 'hiding', 'hiding under a table', 'close' ), array( 'bear', 'polar bear', 'right' ), array( 'a dancing robot', 'robot dancing', 'right' ), array( 'laughing', 'laugh', 'right' ), array( 'guitar', 'playing guitar', 'right' ), array( 'eating pizza', 'eat pizza', 'right' ), array( 'crab', 'lobster', 'right' ),
);
foreach ( $t as $x ) { $v = GC_Charades::judge( $x[1], $bank[ $x[0] ] ?? array( $x[0] ) ); if ( $v !== $x[2] ) { $bad++; echo "FAIL {$x[0]} <- {$x[1]}: $v, want {$x[2]}\n"; } }
foreach ( $bank as $w => $all ) { foreach ( $all as $a ) { if ( 'right' !== GC_Charades::judge( $a, $all ) || GC_Filter::blocked( $a ) || mb_strlen( $a ) > 40 && $a !== $w ) { $bad++; echo "FAIL own answer $w <- $a\n"; } } }
$lens = array_filter( array_keys( $bank ), function ( $w ) { return mb_strlen( $w ) > 40; } );
echo count( $bank ), ' prompts, ', count( $lens ), " over 40 letters\n", $bad ? "$bad FAILED\n" : "all ok\n"; exit( $bad ? 1 : 0 );
