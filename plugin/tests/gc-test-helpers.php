<?php
/**
 * Test helpers for plugin/tests/accounts-smoke.mjs. LOCAL TEST SITES ONLY: copy into
 * wp-content/mu-plugins/ of a throwaway site. Never put this on groupcade.com.
 *
 * - Mail always "sends", and the last sign-in code is kept so the test can read it.
 * - Apple and Google keys come from wp-content/gc-test-jwks.json (the test writes it), and the
 *   test client IDs are set.
 * - GET /wp-json/gctest/v1/code?email=... returns the last code sent to that address.
 * - POST /wp-json/gctest/v1/sleep {code, name} makes a player's phone look asleep, and GET /gctest/v1/stats
 *   {code} returns the room's stats rows, prompts and errors (robust.mjs).
 * - POST /wp-json/gctest/v1/score {code, name, score} sets a player's score (player-stats-smoke.mjs).
 */

add_filter( 'pre_wp_mail', '__return_true' );
add_action( 'gc_email_code', function ( $email, $code ) {
	update_option( 'gctest_code_' . md5( $email ), $code, false );
}, 10, 2 );
add_filter( 'gc_jwks', function ( $keys ) {
	$f = WP_CONTENT_DIR . '/gc-test-jwks.json';
	return file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : $keys;
} );
foreach ( array( 'gc_google_web' => 'test-web.apps.googleusercontent.com', 'gc_google_ios' => 'test-ios.apps.googleusercontent.com', 'gc_apple_services' => 'com.groupcade.web' ) as $k => $v ) {
	add_filter( 'pre_option_' . $k, function () use ( $v ) {
		return $v;
	} );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'gctest/v1', '/code', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $r ) {
			return array( 'code' => get_option( 'gctest_code_' . md5( strtolower( (string) $r['email'] ) ) ) );
		},
	) );
	register_rest_route( 'gctest/v1', '/score', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $r ) {
			global $wpdb;
			$room = GC_Room::load( (string) $r['code'] );
			return array( 'ok' => (bool) $wpdb->update( GC_DB::players(), array( 'score' => (int) $r['score'] ), array( 'room_id' => (int) $room['id'], 'name' => (string) $r['name'] ) ) ); // phpcs:ignore
		},
	) );
	register_rest_route( 'gctest/v1', '/sleep', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $r ) {
			global $wpdb;
			$room = GC_Room::load( (string) $r['code'] );
			return array( 'ok' => (bool) $wpdb->update( GC_DB::players(), array( 'seen' => time() - 300 ), array( 'room_id' => (int) $room['id'], 'name' => (string) $r['name'] ) ) ); // phpcs:ignore
		},
	) );
	register_rest_route( 'gctest/v1', '/stats', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $r ) {
			global $wpdb;
			$c = (string) $r['code'];
			return array(
				'room'    => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GC_DB::room_log() . ' WHERE room_code = %s', $c ) ), // phpcs:ignore
				'match'   => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GC_DB::matches() . ' WHERE room_code = %s ORDER BY id DESC', $c ) ), // phpcs:ignore
				'prompts' => $wpdb->get_results( 'SELECT * FROM ' . GC_Health::prompts() ), // phpcs:ignore
				'errors'  => $wpdb->get_results( 'SELECT * FROM ' . GC_Health::errors() ), // phpcs:ignore
			);
		},
	) );
} );
