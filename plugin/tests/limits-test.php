<?php
// Run: php plugin/tests/limits-test.php plugin/groupcade/includes/class-gc-limits.php
namespace {
	define( 'ABSPATH', '/' );
	$GLOBALS['now'] = 1000000; $GLOBALS['tr'] = array();
	$_SERVER['REMOTE_ADDR'] = '8.8.8.8';
	function wp_salt() { return 'x'; }
	function get_transient( $k ) { $t = $GLOBALS['tr'][ $k ] ?? null; return $t && $t[1] > $GLOBALS['now'] ? $t[0] : false; }
	function set_transient( $k, $v, $ttl ) { $GLOBALS['tr'][ $k ] = array( $v, $GLOBALS['now'] + $ttl ); }
	// The class calls time(); swap in the pretend clock.
	eval( '?>' . preg_replace( '/\btime\(\)/', '$GLOBALS["now"]', file_get_contents( $argv[1] ) ) );
	$bad = 0;
	$ok  = function ( $c, $m ) use ( &$bad ) { echo ( $c ? 'ok' : 'FAIL' ), "  $m\n"; $bad += $c ? 0 : 1; };
	// A long game night: a room every 5 minutes for 8 hours.
	$all = true;
	for ( $i = 0; $i < 96; $i++ ) { $all = GC_Limits::hit( 'room', GC_Limits::ROOMS_PER_HOUR, 3600 ) && $all; $GLOBALS['now'] += 300; }
	$ok( $all, 'a room every 5 minutes for 8 hours is never blocked' );
	$GLOBALS['now'] += 3600;
	$n = 0; while ( $n < 500 && GC_Limits::hit( 'room', GC_Limits::ROOMS_PER_HOUR, 3600 ) ) { $n++; }
	$ok( GC_Limits::ROOMS_PER_HOUR === $n, "a burst is stopped at the limit ($n)" );
	$GLOBALS['now'] += 3599; $ok( ! GC_Limits::hit( 'room', GC_Limits::ROOMS_PER_HOUR, 3600 ), 'still blocked just before the hour is up' );
	$GLOBALS['now'] += 1; $ok( GC_Limits::hit( 'room', GC_Limits::ROOMS_PER_HOUR, 3600 ), 'free again after an hour, even after trying while blocked' );
	echo $bad ? "$bad problems\n" : "all ok\n"; exit( $bad ? 1 : 0 );
}
