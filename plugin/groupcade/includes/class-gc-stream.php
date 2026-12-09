<?php
/**
 * Streamer mode: an OBS browser source that shows the room like the TV screen, so a streamer's
 * chat can join from their phones.
 *
 *   /stream/CODE   The overlay for one room (the same screen as /tv/CODE, plus a join corner).
 *   /stream/KEY    A signed-in host's permanent overlay link (KEY = 20 hex characters). It shows
 *                  whatever game that host is running now, and a "starting soon" card in between,
 *                  so the OBS source never has to change.
 *
 * GET  /stream/KEY       { code } of that host's newest live room, or code '' (the overlay asks every few seconds).
 * GET  /me/stream        { url } the signed-in host's permanent link (made on first ask).
 * POST /me/stream/reset  New key, for a link that leaked. The old link stops working.
 *
 * Room settings (on, look, safe) live in the room state; see GC_Room::stream().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Stream {

	const META = 'gc_stream_key';

	public static function routes() {
		$ns = GC_Rest::NS;
		register_rest_route( $ns, '/stream/(?P<key>[a-f0-9]{20})', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'current' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( $ns, '/me/stream', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'mine' ), 'permission_callback' => array( 'GC_Account_Rest', 'signed_in' ) ) );
		register_rest_route( $ns, '/me/stream/reset', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'reset' ), 'permission_callback' => array( 'GC_Account_Rest', 'signed_in_post' ) ) );
	}

	public static function valid_key( $key ) {
		return (bool) preg_match( '/^[a-f0-9]{20}$/', (string) $key );
	}

	/** The host's key, made the first time it's asked for. */
	public static function key_for( $uid, $fresh = false ) {
		$key = (string) get_user_meta( (int) $uid, self::META, true );
		if ( $fresh || ! self::valid_key( $key ) ) {
			$key = bin2hex( random_bytes( 10 ) );
			update_user_meta( (int) $uid, self::META, $key );
		}
		return $key;
	}

	public static function url_for_key( $key ) {
		return home_url( '/stream/' . $key . '/' );
	}

	public static function user_for_key( $key ) {
		if ( ! self::valid_key( $key ) ) {
			return 0;
		}
		$ids = get_users(
			array(
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'     => 'ID',
				'number'     => 1,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/** Code of the newest room this host has open and in use, or ''. */
	public static function room_for_user( $uid ) {
		global $wpdb;
		if ( ! $uid ) {
			return '';
		}
		$t = GC_DB::rooms();
		$code = $wpdb->get_var( $wpdb->prepare( "SELECT code FROM $t WHERE owner_id = %d AND updated >= %d ORDER BY created DESC, id DESC LIMIT 1", (int) $uid, time() - GC_Limits::ACTIVE_WINDOW ) ); // phpcs:ignore
		return $code ? (string) $code : '';
	}

	public static function room_for_key( $key ) {
		return self::room_for_user( self::user_for_key( $key ) );
	}

	private static function reply( $data ) {
		if ( function_exists( 'batcache_cancel' ) ) {
			batcache_cancel();
		}
		$r = new WP_REST_Response( $data, 200 );
		$r->header( 'Cache-Control', 'no-store, max-age=0' );
		return $r;
	}

	public static function current( WP_REST_Request $req ) {
		$uid = self::user_for_key( (string) $req['key'] );
		if ( ! $uid ) {
			return new WP_Error( 'nokey', 'This stream link was turned off. Copy the new one from the Stream panel.', array( 'status' => 404 ) );
		}
		return self::reply( array( 'code' => self::room_for_user( $uid ) ) );
	}

	public static function mine() {
		return self::reply( array( 'url' => self::url_for_key( self::key_for( GC_Accounts::current_id() ) ) ) );
	}

	public static function reset() {
		return self::reply( array( 'url' => self::url_for_key( self::key_for( GC_Accounts::current_id(), true ) ) ) );
	}

	/** The shared overlay and Stream-panel code, added to every game page. */
	public static function snippet( $overlay, $key = '' ) {
		$file = GC_DIR . 'assets/stream.html';
		if ( ! file_exists( $file ) ) {
			return '';
		}
		$cfg = array(
			'overlay' => (bool) $overlay,
			'key'     => self::valid_key( $key ) ? $key : '',
			'api'     => esc_url_raw( rest_url( GC_Rest::NS ) ),
			'join'    => esc_url_raw( home_url( '/join/' ) ),
			'stream'  => esc_url_raw( home_url( '/stream/' ) ),
			'account' => esc_url_raw( home_url( '/account/' ) ),
			'maxStream' => GC_Limits::STREAM_PLAYERS_MAX,
		);
		return strtr( (string) file_get_contents( $file ), array( '{{STREAMCFG}}' => wp_json_encode( $cfg ) ) ); // phpcs:ignore
	}
}
