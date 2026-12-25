<?php
/**
 * Abuse limits: per-IP rate limits (transients) and a name filter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Limits {

	/**
	 * The status for "slow down" errors. Not 429: the host (Pressable) swaps the body of a 429 for its own
	 * page, so people saw "Error 429" instead of our message.
	 */
	const SLOW = 400;

	const ROOMS_PER_HOUR   = 40;  // New rooms per IP per hour. A game night makes a room for every new game (Dylan hit 10, 2026-12-24).
	const JOINS_PER_10MIN  = 80;  // Joins per IP per 10 min (a whole party can share one Wi-Fi IP).
	const ACTIVE_ROOMS_MAX = 300; // Rooms in use at once, site wide (touched in the last ACTIVE_WINDOW).
	const ACTIVE_WINDOW    = 900; // Seconds. A room nobody has touched for 15 min doesn't count, though it stays open for 2 h.
	const PLAYERS_MAX      = 50;  // Players per room.
	const STREAM_PLAYERS_MAX = 200; // Players per room in streamer mode (Dylan, 2026-12-09). No audience: 201st is told it's full.

	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
		if ( ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$parts = explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ); // phpcs:ignore
			$cand  = trim( $parts[0] );
			if ( filter_var( $cand, FILTER_VALIDATE_IP ) ) {
				$ip = $cand;
			}
		}
		return $ip;
	}

	public static function ip_hash() {
		return substr( hash_hmac( 'sha256', self::ip(), wp_salt( 'auth' ) ), 0, 16 );
	}

	/**
	 * Count one hit; false when over the limit. The window starts at the first hit and isn't restarted by
	 * later ones, so a steady pace under the limit never adds up to a block.
	 */
	public static function hit( $kind, $max, $window ) {
		$key = 'gc_rate_' . $kind . '_' . self::ip_hash();
		$now = time();
		$w   = get_transient( $key ); // [ hits, when the window ends ].
		if ( ! is_array( $w ) || (int) $w[1] <= $now ) {
			$w = array( 0, $now + $window );
		}
		if ( (int) $w[0] >= $max ) {
			return false;
		}
		set_transient( $key, array( (int) $w[0] + 1, (int) $w[1] ), max( 1, (int) $w[1] - $now ) );
		return true;
	}

	/** Clean a display name. Returns '' when it is empty or blocked. */
	public static function name( $raw ) {
		$n = wp_strip_all_tags( (string) $raw );
		$n = preg_replace( '/[^\p{L}\p{N}\p{M}\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF} _\.\'\-!?]/u', '', $n );
		$n = trim( preg_replace( '/\s+/u', ' ', (string) $n ) );
		if ( function_exists( 'mb_substr' ) ) {
			$n = mb_substr( $n, 0, 16 );
		} else {
			$n = substr( $n, 0, 16 );
		}
		$n = trim( $n );
		if ( '' === $n ) {
			return '';
		}
		if ( GC_Filter::blocked( $n ) ) {
			return '';
		}
		return $n;
	}
}
