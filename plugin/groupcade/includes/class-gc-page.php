<?php
/**
 * Pages:
 *   /<game>/ and /<game>/CODE   A game's page (home, join, host and player views). Trivia: /trivia/.
 *   /tv/ and /tv/CODE           The big screen for any game. Shows the room's game.
 *   /stream/CODE, /stream/KEY   Streamer overlay for OBS (see GC_Stream).
 *   /host/                      "Pick a game": the page the home page's Host buttons open.
 *   /join/CODE, /join/?code=    Short link that sends you to the room's game page (the home page's
 *                               join box uses it). An unknown code goes to the default game's page,
 *                               which says the room wasn't found.
 *   /wp-json/groupcade/v1/app   The same page, as a fallback when the pretty URLs are blocked.
 * Each page is one self-contained HTML file from the game (games/<slug>/assets/app.html) with the
 * logo, QR library and config inlined.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Page {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
		add_shortcode( 'groupcade_games', array( __CLASS__, 'shortcode' ) );
	}

	public static function rewrite() {
		add_rewrite_rule( '^tv/?$', 'index.php?gc_page=tv', 'top' );
		add_rewrite_rule( '^tv/([A-Za-z0-9]{4,6})/?$', 'index.php?gc_page=tv&gc_code=$matches[1]', 'top' );
		add_rewrite_rule( '^stream/([A-Za-z0-9]{4,6})/?$', 'index.php?gc_page=stream&gc_code=$matches[1]', 'top' );
		add_rewrite_rule( '^stream/([a-f0-9]{20})/?$', 'index.php?gc_page=stream&gc_code=$matches[1]', 'top' );
		add_rewrite_rule( '^host/?$', 'index.php?gc_page=host', 'top' );
		add_rewrite_rule( '^join/?$', 'index.php?gc_page=join', 'top' );
		add_rewrite_rule( '^join/([A-Za-z0-9]{4,6})/?$', 'index.php?gc_page=join&gc_code=$matches[1]', 'top' );
		GC_Legal::rewrite();
		foreach ( GC_Games::all() as $slug => $g ) {
			$path = preg_quote( trim( $g->path(), '/' ), '#' );
			add_rewrite_rule( '^' . $path . '/?$', 'index.php?gc_page=game&gc_game=' . $slug, 'top' );
			add_rewrite_rule( '^' . $path . '/([A-Za-z0-9]{4,6})/?$', 'index.php?gc_page=game&gc_game=' . $slug . '&gc_code=$matches[1]', 'top' );
		}
	}

	public static function vars( $v ) {
		$v[] = 'gc_page';
		$v[] = 'gc_game';
		$v[] = 'gc_code';
		return $v;
	}

	public static function maybe_render() {
		$page = (string) get_query_var( 'gc_page' );
		if ( '' === $page || 'account' === $page || 'legal' === $page ) {
			return; // The account page is GC_Account_Page's, the Privacy, Terms and Support pages GC_Legal's.
		}
		if ( 'host' === $page ) {
			if ( function_exists( 'batcache_cancel' ) ) {
				batcache_cancel();
			}
			status_header( 200 );
			header( 'Content-Type: text/html; charset=utf-8' );
			echo GC_Home::host_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- our own template
			exit;
		}
		if ( 'stream' === $page ) {
			$raw = strtolower( (string) get_query_var( 'gc_code' ) );
			$key = GC_Stream::valid_key( $raw ) ? $raw : '';
			$code = $key ? GC_Stream::room_for_key( $key ) : GC_Room::norm_code( $raw );
			self::output( self::game_for( '', $code ), $code, true, false, true, $key );
		}
		$code = GC_Room::norm_code( (string) get_query_var( 'gc_code' ) );
		if ( 'join' === $page ) {
			if ( '' === $code && isset( $_GET['code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$code = GC_Room::norm_code( sanitize_text_field( wp_unslash( $_GET['code'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			}
			$room = GC_Room::valid_code( $code ) ? GC_Room::load( $code ) : null;
			$game = $room ? GC_Room::game( $room ) : GC_Games::get( GC_Games::default_slug() );
			wp_safe_redirect( home_url( '/' . $game->path() . '/' . ( GC_Room::valid_code( $code ) ? $code . '/' : '' ) ), 302 );
			exit;
		}
		if ( 'tv' === $page ) {
			self::output( self::game_for( '', $code ), $code, true );
		}
		self::output( self::game_for( (string) get_query_var( 'gc_game' ), $code ), $code );
	}

	public static function rest_app( WP_REST_Request $req ) {
		// ?tv=1 = TV view, ?cast=1 = Chromecast receiver (register this URL as the Cast app's receiver).
		$code = GC_Room::norm_code( (string) $req->get_param( 'code' ) );
		self::output( self::game_for( (string) $req->get_param( 'game' ), $code ), $code, (bool) $req->get_param( 'tv' ), (bool) $req->get_param( 'cast' ) );
	}

	/** The room's game when there is a live room with that code, else the named game, else the default. */
	private static function game_for( $slug, $code ) {
		if ( GC_Room::valid_code( $code ) ) {
			$room = GC_Room::load( $code );
			if ( $room ) {
				return GC_Room::game( $room );
			}
		}
		$g = GC_Games::get( $slug );
		return $g ? $g : GC_Games::get( GC_Games::default_slug() );
	}

	/** The sound kit (assets/sfx.html with assets/sfx-engine.js inside it). All sounds are made in the browser. */
	public static function sfx() {
		$file = GC_DIR . 'assets/sfx.html';
		$eng  = GC_DIR . 'assets/sfx-engine.js';
		if ( ! file_exists( $file ) || ! file_exists( $eng ) ) {
			return '';
		}
		return str_replace( '{{SFXENGINE}}', (string) file_get_contents( $eng ), (string) file_get_contents( $file ) ); // phpcs:ignore
	}

	public static function logo() {
		return (string) file_get_contents( GC_DIR . 'assets/groupcade-logo.svg' ); // phpcs:ignore
	}

	/** Brand art for the TV screen: light wordmark for navy, and the TV mascot on its own. */
	private static function art( $file ) {
		$path = GC_DIR . 'assets/brand/' . $file;
		return file_exists( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore
	}

	public static function html( GC_Game $game, $code = '', $tv = false, $cast = false, $stream = false, $key = '' ) {
		$tpl = (string) file_get_contents( $game->client_file() ); // phpcs:ignore
		$qr  = (string) file_get_contents( GC_DIR . 'assets/qrcode.js' ); // phpcs:ignore
		$cfg = array_merge(
			array(
				'api'      => esc_url_raw( rest_url( GC_Rest::NS ) ),
				'game'     => $game->slug(),
				'gameName' => $game->name(),
				'party'    => esc_url_raw( home_url( '/' . $game->path() . '/' ) ),
				'site'     => esc_url_raw( home_url( '/' ) ),
				'tvLink'   => esc_url_raw( home_url( '/tv/' ) ),
				'tvHelp'   => GC_Legal::page_id( 'tv-help' ) ? esc_url_raw( GC_Legal::url( 'tv-help' ) ) : '',
				'code'     => GC_Room::norm_code( $code ),
				'ver'      => GC_VERSION,
				'tv'       => (bool) $tv,
				'stream'   => (bool) $stream,
				'cast'     => (bool) $cast,
				'castApp'  => preg_replace( '/[^A-Za-z0-9]/', '', (string) get_option( 'gc_cast_app', '' ) ),
				'maxPlayers' => $game->max_players(),
				'iosApp'   => esc_url_raw( GC_Home::store_url( 'ios' ) ),
				'pickLink' => count( GC_Games::all() ) > 1 ? esc_url_raw( home_url( '/host/' ) ) : '',
			),
			$game->client_config()
		);
		if ( ! $tv && ! $cast ) {
			// Dark mode, for phones and the host's screen only: TV, Chromecast and OBS pages are navy already.
			// Right after the page's own <style>, so a dark page never flashes cream first.
			$at = stripos( $tpl, '</head>' );
			if ( false !== $at ) {
				$tpl = substr_replace( $tpl, file_get_contents( GC_DIR . 'assets/dark.html' ), $at, 0 ); // phpcs:ignore
			}
			$extra = self::share_tags( $game, $code ) . GC_Analytics::snippet( $game->slug() );
			if ( '' !== $extra ) {
				$at = stripos( $tpl, '</head>' );
				if ( false !== $at ) {
					$tpl = substr_replace( $tpl, $extra . "\n", $at, 0 );
				}
			}
		}
		$at = stripos( $tpl, '<meta charset="utf-8">' );
		if ( false !== $at ) {
			$notes = strtr(
				(string) file_get_contents( GC_DIR . 'assets/health.html' ), // phpcs:ignore
				array(
					'{{API}}'  => wp_json_encode( $cfg['api'] ),
					'{{GAME}}' => wp_json_encode( $cfg['game'] ),
					'{{VER}}'  => wp_json_encode( GC_VERSION ),
				)
			);
			$tpl = substr_replace( $tpl, $notes, $at + 22, 0 );
		}
		// Sounds (timer, reveals, fanfares) on the TV, the OBS overlay and the host's screen.
		$at = strripos( $tpl, '</body>' );
		if ( false !== $at ) {
			$tpl = substr_replace( $tpl, self::sfx() . "\n" . file_get_contents( GC_DIR . 'assets/countdown.html' ) . "\n", $at, 0 ); // phpcs:ignore
		}
		if ( ! $tv && ! $cast ) {
			$at = strripos( $tpl, '</body>' );
			if ( false !== $at ) {
				$tpl = substr_replace( $tpl, file_get_contents( GC_DIR . 'assets/leave.html' ) . "\n", $at, 0 ); // phpcs:ignore
			}
		}
		if ( ! $cast ) {
			// Streamer overlay bits on the overlay, and the Stream panel on the host's screen.
			$at = strripos( $tpl, '</body>' );
			if ( false !== $at ) {
				$tpl = substr_replace( $tpl, GC_Stream::snippet( $stream, $key ) . "\n", $at, 0 );
			}
		}
		return strtr(
			$tpl,
			array(
				'{{LOGO}}'   => self::logo(),
				'{{LOGOTV}}' => self::art( 'groupcade-horizontal-dark.svg' ),
				'{{MASCOT}}' => self::art( 'groupcade-tv.svg' ),
				'{{QRLIB}}'  => $qr,
				'{{CONFIG}}' => wp_json_encode( $cfg ),
			)
		);
	}

	/**
	 * Link-preview tags for a game page. A room link (groupcade.com/trivia/ABC234, which /join/ and
	 * the QR code open) reads as an invite with its room code.
	 */
	private static function share_tags( GC_Game $game, $code ) {
		$code = GC_Room::valid_code( $code ) ? GC_Room::norm_code( $code ) : '';
		$url  = home_url( '/' . $game->path() . '/' . ( '' !== $code ? $code . '/' : '' ) );
		if ( '' !== $code ) {
			/* translators: %s: game name */
			$title = sprintf( 'Join my %s game on Groupcade', $game->name() );
			$desc  = sprintf( 'Room code %s. Tap to join on your phone. Nothing to download.', $code );
		} else {
			$title = $game->name() . ' · Groupcade';
			$desc  = trim( (string) $game->tagline() );
			$desc  = '' !== $desc ? $desc . ' Party games for the whole group. Nothing to download.' : '';
		}
		return GC_Home::share_tags( $title, $desc, $url );
	}

	private static function output( $game, $code, $tv = false, $cast = false, $stream = false, $key = '' ) {
		if ( ! $game ) {
			return;
		}
		if ( function_exists( 'batcache_cancel' ) ) {
			batcache_cancel();
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store, max-age=0' );
		header( 'X-Robots-Tag: noindex' );
		echo self::html( $game, $code, $tv, $cast, $stream, $key ); // phpcs:ignore WordPress.Security.EscapeOutput -- our own template
		exit;
	}

	/** [groupcade_games]: a simple list of games with links, for the home page. */
	public static function shortcode() {
		$h = '<ul class="groupcade-games">';
		foreach ( GC_Games::listing() as $g ) {
			$h .= '<li><a href="' . esc_url( $g['url'] ) . '"><strong>' . esc_html( $g['name'] ) . '</strong></a>' . ( $g['tagline'] ? ' · ' . esc_html( $g['tagline'] ) : '' ) . '</li>';
		}
		$h .= '</ul><p>Showing a game on a TV? Open <a href="' . esc_url( home_url( '/tv/' ) ) . '">' . esc_html( preg_replace( '#^https?://#', '', home_url( '/tv/' ) ) ) . '</a> on the TV and type the room code.</p>';
		return $h;
	}
}
