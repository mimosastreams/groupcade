<?php
/**
 * Rooms: codes, the host token, players joining, storage and locking. Game rules live in the
 * room's GC_Game. The game moves forward lazily: every request (host screen, TV or phone poll)
 * calls tick(), which steps any phase whose time is up. No cron or websocket needed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Room {

	/**
	 * Room code characters: consonants and digits, with no vowels (so codes never spell words)
	 * and none of 0, O, 1, I or L, which are easy to mix up on a TV.
	 */
	const LETTERS = 'BCDFGHJKMNPQRSTVWXZ23456789';

	const CODE_LEN = 6;

	/** Rooms made before 1.9.0 have 4-letter codes; they still load until they expire. */
	const OLD_LEN = 4;

	public static function now_ms() {
		return (int) floor( microtime( true ) * 1000 );
	}

	public static function hash( $token ) {
		return hash_hmac( 'sha256', (string) $token, wp_salt( 'nonce' ) );
	}

	public static function token() {
		return bin2hex( random_bytes( 16 ) );
	}

	public static function norm_code( $code ) {
		return substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $code ) ), 0, self::CODE_LEN );
	}

	/** True for a code of the right length (a new 6-character one, or an old 4-letter one). */
	public static function valid_code( $code ) {
		$n = strlen( (string) $code );
		return self::CODE_LEN === $n || self::OLD_LEN === $n;
	}

	/** @return GC_Game|null */
	public static function game( $room ) {
		return GC_Games::get( $room['game'] );
	}

	// ------------------------------------------------------------------ storage

	public static function load( $code ) {
		global $wpdb;
		$code = self::norm_code( $code );
		if ( ! self::valid_code( $code ) ) {
			return null;
		}
		$t   = GC_DB::rooms();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE code = %s", $code ), ARRAY_A ); // phpcs:ignore
		if ( ! $row || (int) $row['updated'] < time() - GC_DB::IDLE_SECONDS ) {
			return null;
		}
		if ( ! GC_Games::get( $row['game'] ) ) {
			return null; // The game was removed from the site.
		}
		$row['s'] = json_decode( $row['state'], true );
		if ( ! is_array( $row['s'] ) ) {
			return null;
		}
		return $row;
	}

	public static function save( &$room, $touch = true ) {
		global $wpdb;
		$data = array(
			'state' => wp_json_encode( $room['s'] ),
			'ver'   => (int) $room['ver'] + 1,
		);
		if ( $touch ) {
			$data['updated'] = time();
		}
		$wpdb->update( GC_DB::rooms(), $data, array( 'id' => (int) $room['id'] ) ); // phpcs:ignore
		$room['ver'] = $data['ver'];
		if ( $touch ) {
			$room['updated'] = $data['updated'];
		}
	}

	/** Keep the room alive while people are playing, without writing on every poll. */
	public static function touch( $room ) {
		global $wpdb;
		if ( time() - (int) $room['updated'] > 60 ) {
			$wpdb->update( GC_DB::rooms(), array( 'updated' => time() ), array( 'id' => (int) $room['id'] ) ); // phpcs:ignore
		}
	}

	/**
	 * Per-room mutex. MySQL GET_LOCK on the real site; an option row as a fallback for databases
	 * without it (the SQLite driver used for local testing).
	 */
	public static function lock( $id ) {
		global $wpdb;
		$name = 'gc_room_' . (int) $id;
		$wpdb->suppress_errors( true );
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $name ) ); // phpcs:ignore
		$wpdb->suppress_errors( false );
		if ( null !== $got && '' === $wpdb->last_error ) {
			return (int) $got;
		}
		for ( $i = 0; $i < 30; $i++ ) {
			if ( add_option( '_' . $name . '_lock', time(), '', false ) ) {
				return 1;
			}
			if ( (int) get_option( '_' . $name . '_lock' ) < time() - 5 ) {
				delete_option( '_' . $name . '_lock' ); // Stale.
				continue;
			}
			usleep( 100000 );
		}
		return 0;
	}

	public static function unlock( $id ) {
		global $wpdb;
		$name = 'gc_room_' . (int) $id;
		$wpdb->suppress_errors( true );
		$rel = $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore
		$wpdb->suppress_errors( false );
		if ( null === $rel ) {
			delete_option( '_' . $name . '_lock' );
		}
	}

	// ------------------------------------------------------------------ create / join

	/**
	 * @return array|WP_Error code, host (token), game
	 */
	public static function create( $slug, $params, $owner = 0 ) {
		global $wpdb;
		$game = GC_Games::get( $slug ? $slug : GC_Games::default_slug() );
		if ( ! $game ) {
			return new WP_Error( 'nogame', 'That game is not available.', array( 'status' => 400 ) );
		}
		$t      = GC_DB::rooms();
		$active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE updated >= %d", time() - GC_Limits::ACTIVE_WINDOW ) ); // phpcs:ignore
		if ( $active >= GC_Limits::ACTIVE_ROOMS_MAX ) {
			GC_DB::cleanup();
			return new WP_Error( 'busy', 'Lots of games are running right now. Try again in a few minutes.', array( 'status' => 503 ) );
		}
		$params           = (array) $params;
		$params['_owner'] = (int) $owner; // The signed-in host (0 for a guest), so a game can use their packs.
		$s                = $game->new_state( $params );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$s['phase'] = 'lobby';
		$s['t0']    = self::now_ms();
		$s['t1']    = 0;
		$s['played'] = 0; // Games played in this room.
		$host       = self::token();
		for ( $i = 0; $i < 25; $i++ ) {
			$code = '';
			for ( $j = 0; $j < self::CODE_LEN; $j++ ) {
				$code .= self::LETTERS[ random_int( 0, strlen( self::LETTERS ) - 1 ) ];
			}
			// A stale room may still hold the code; drop it if it expired.
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE code = %s AND updated < %d", $code, time() - GC_DB::IDLE_SECONDS ) ); // phpcs:ignore
			$wpdb->suppress_errors( true );
			$ok = $wpdb->insert( // phpcs:ignore
				$t,
				array(
					'code'      => $code,
					'game'      => $game->slug(),
					'host_hash' => self::hash( $host ),
					'owner_id'  => (int) $owner,
					'ip_hash'   => GC_Limits::ip_hash(),
					'ver'       => 1,
					'state'     => wp_json_encode( $s ),
					'created'   => time(),
					'updated'   => time(),
				)
			);
			$wpdb->suppress_errors( false );
			if ( $ok ) {
				$rid = (int) $wpdb->insert_id;
				$wpdb->insert( GC_DB::room_log(), array( 'game' => $game->slug(), 'room_code' => $code, 'ip_hash' => GC_Limits::ip_hash(), 'created' => time() ) ); // phpcs:ignore
				$lid = (int) $wpdb->insert_id;
				if ( $lid ) {
					$s['lid'] = $lid;
					$wpdb->update( $t, array( 'state' => wp_json_encode( $s ) ), array( 'id' => $rid ) ); // phpcs:ignore
				}
				return array(
					'code' => $code,
					'host' => $host,
					'game' => $game->slug(),
				);
			}
		}
		return new WP_Error( 'nocode', 'Could not make a room code. Try again.', array( 'status' => 500 ) );
	}

	public static function player_by_token( $room, $token ) {
		global $wpdb;
		if ( ! $token ) {
			return null;
		}
		$p = GC_DB::players();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $p WHERE room_id = %d AND tok_hash = %s", (int) $room['id'], self::hash( $token ) ), ARRAY_A ); // phpcs:ignore
	}

	public static function is_host( $room, $host ) {
		return $host && hash_equals( (string) $room['host_hash'], self::hash( $host ) );
	}

	public static function players( $room ) {
		global $wpdb;
		$p = GC_DB::players();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $p WHERE room_id = %d ORDER BY id", (int) $room['id'] ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * @param int $uid A signed-in player's account (0 = a guest). Their name is their username, so
	 *                 a guest holding that name in this room is renamed instead of them.
	 */
	public static function join( $room, $name, $uid = 0 ) {
		global $wpdb;
		$game  = self::game( $room );
		$p     = GC_DB::players();
		$uid   = (int) $uid;
		if ( $uid ) {
			// The same account again (another phone, or the browser lost its token): move the
			// player to this phone instead of adding a second one.
			$mine = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $p WHERE room_id = %d AND uid = %d", (int) $room['id'], $uid ), ARRAY_A ); // phpcs:ignore
			if ( $mine ) {
				$token = self::token();
				$wpdb->update( $p, array( 'tok_hash' => self::hash( $token ) ), array( 'id' => (int) $mine['id'] ) ); // phpcs:ignore
				self::touch( $room );
				return array(
					'token' => $token,
					'name'  => $mine['name'],
					'late'  => ! (int) $mine['alive'],
					'acct'  => true,
				);
			}
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $p WHERE room_id = %d", (int) $room['id'] ) ); // phpcs:ignore
		$max   = self::max_players( $room );
		if ( $count >= $max ) {
			return new WP_Error( 'full', 'This room is full (' . $max . ' players).', array( 'status' => 409 ) );
		}
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT name FROM $p WHERE room_id = %d", (int) $room['id'] ) ); // phpcs:ignore
		$lower = array_map( 'mb_strtolower', $names );
		if ( $uid ) {
			// A guest typed this username: they become "name 2", the account keeps its name.
			$guest = $wpdb->get_row( $wpdb->prepare( "SELECT id, name FROM $p WHERE room_id = %d AND uid = 0 AND LOWER(name) = %s", (int) $room['id'], mb_strtolower( $name ) ), ARRAY_A ); // phpcs:ignore
			if ( $guest ) {
				$new = self::free_name( $guest['name'], $lower );
				$wpdb->update( $p, array( 'name' => $new ), array( 'id' => (int) $guest['id'] ) ); // phpcs:ignore
				$lower[] = mb_strtolower( $new );
			}
		} else {
			$name = self::free_name( $name, $lower );
		}
		$token = self::token();
		$alive = $game->join_alive( $room['s'] ) ? 1 : 0; // Joining mid-game: watch this one, play the next.
		$wpdb->insert( // phpcs:ignore
			$p,
			array(
				'room_id'  => (int) $room['id'],
				'tok_hash' => self::hash( $token ),
				'name'     => $name,
				'alive'    => $alive,
				'uid'      => $uid,
				'joined'   => time(),
			)
		);
		self::touch( $room );
		if ( ! empty( $room['s']['lid'] ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . GC_DB::room_log() . ' SET joins = joins + 1 WHERE id = %d', (int) $room['s']['lid'] ) ); // phpcs:ignore
		}
		return array(
			'token' => $token,
			'name'  => $name,
			'late'  => ! $alive,
			'acct'  => (bool) $uid,
		);
	}

	/** $name, or "$name 2", "$name 3"... so it isn't one of $lower (lowercase names in the room). */
	private static function free_name( $name, $lower ) {
		$base = $name;
		$n    = 2;
		while ( in_array( mb_strtolower( $name ), $lower, true ) ) {
			$name = mb_substr( $base, 0, 13 ) . ' ' . $n;
			$n++;
		}
		return $name;
	}

	/**
	 * A guest player signed in on the end screen: they play the rest of the room as their
	 * account, under their username, and the game that just ended is saved for them.
	 *
	 * @return array|WP_Error name, saved (whether the last game was saved).
	 */
	public static function attach_account( $room, $me, $uid ) {
		global $wpdb;
		$p     = GC_DB::players();
		$uname = GC_Accounts::username( $uid );
		if ( '' === $uname ) {
			return new WP_Error( 'username', 'Pick a username on your account page first.', array( 'status' => 409 ) );
		}
		if ( (int) $me['uid'] === (int) $uid ) {
			return array( 'name' => $me['name'], 'saved' => false );
		}
		$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $p WHERE room_id = %d AND uid = %d", (int) $room['id'], (int) $uid ) ); // phpcs:ignore
		if ( $other ) {
			return new WP_Error( 'twice', 'You\'re already in this room on another phone.', array( 'status' => 409 ) );
		}
		$saved = GC_Results::claim_last( $room, $me, $uid ); // Before the rename: winners are matched by name.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT name FROM $p WHERE room_id = %d AND id <> %d", (int) $room['id'], (int) $me['id'] ) ); // phpcs:ignore
		$lower = array_map( 'mb_strtolower', $names );
		$guest = $wpdb->get_row( $wpdb->prepare( "SELECT id, name FROM $p WHERE room_id = %d AND uid = 0 AND id <> %d AND LOWER(name) = %s", (int) $room['id'], (int) $me['id'], mb_strtolower( $uname ) ), ARRAY_A ); // phpcs:ignore
		if ( $guest ) {
			$wpdb->update( $p, array( 'name' => self::free_name( $guest['name'], $lower ) ), array( 'id' => (int) $guest['id'] ) ); // phpcs:ignore
		}
		$wpdb->update( $p, array( 'uid' => (int) $uid, 'name' => $uname ), array( 'id' => (int) $me['id'] ) ); // phpcs:ignore
		$fresh = self::load( $room['code'] );
		if ( $fresh ) {
			self::save( $fresh ); // So everyone's screen picks up the new name.
		}
		return array( 'name' => $uname, 'saved' => (bool) $saved );
	}

	// ------------------------------------------------------------------ streamer mode

	/**
	 * Streamer mode settings for a room: on (the host turned it on), look ('full' = the TV screen,
	 * 'clear' = transparent, for laying over gameplay in OBS) and safe (stars out swears on the
	 * stream overlay only; on by default, Dylan 2026-12-09).
	 */
	public static function stream( $room ) {
		$st = isset( $room['s']['stream'] ) && is_array( $room['s']['stream'] ) ? $room['s']['stream'] : array();
		return array(
			'on'   => ! empty( $st['on'] ),
			'look' => ( isset( $st['look'] ) && 'clear' === $st['look'] ) ? 'clear' : 'full',
			'safe' => ! isset( $st['safe'] ) || ! empty( $st['safe'] ),
			'fresh' => ! empty( $st['fresh'] ), // New code and an empty room for each game, to cycle players.
			// Overlay leaderboard of signed-in players between games: stream, month, all or off.
			'lb'    => ( isset( $st['lb'] ) && in_array( $st['lb'], array( 'stream', 'month', 'all', 'off' ), true ) ) ? $st['lb'] : 'stream',
		);
	}

	/** Players allowed in: 200 while streamer mode is on, else the game's own limit (50). */
	public static function max_players( $room ) {
		$game = self::game( $room );
		$max  = $game ? (int) $game->max_players() : GC_Limits::PLAYERS_MAX;
		$st   = self::stream( $room );
		return $st['on'] ? max( $max, GC_Limits::STREAM_PLAYERS_MAX ) : $max;
	}

	/** Host changed streamer settings. Locked, so a phase step can't overwrite it. */
	public static function set_stream( &$room, $args ) {
		if ( ! self::lock( $room['id'] ) ) {
			return new WP_Error( 'busy', 'Try that again.', array( 'status' => 409 ) );
		}
		$fresh = self::load( $room['code'] );
		if ( $fresh ) {
			$room = $fresh;
		}
		$st = self::stream( $room );
		if ( isset( $args['on'] ) ) {
			$st['on'] = (bool) filter_var( $args['on'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( isset( $args['look'] ) ) {
			$st['look'] = 'clear' === $args['look'] ? 'clear' : 'full';
		}
		if ( isset( $args['fresh'] ) ) {
			$st['fresh'] = (bool) filter_var( $args['fresh'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( isset( $args['safe'] ) ) {
			$st['safe'] = (bool) filter_var( $args['safe'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( isset( $args['lb'] ) && in_array( $args['lb'], array( 'stream', 'month', 'all', 'off' ), true ) ) {
			$st['lb'] = $args['lb'];
		}
		$room['s']['stream'] = $st;
		$room['s']['lb']     = GC_Results::board_for_room( $room ); // Worked out here and at each game's end, never on a poll.
		self::save( $room );
		self::unlock( $room['id'] );
		return true;
	}

	/**
	 * Streamer mode with "fresh" on: when the host starts the next game, the room gets a new code
	 * and everyone is taken out, so people who missed the last game (because it was full) get a
	 * fair shot. Old phones are told to get the new code from the stream. (Dylan, 2026-12-09)
	 */
	public static function clear_players( &$room ) {
		global $wpdb;
		if ( ! self::lock( $room['id'] ) ) {
			return;
		}
		$fresh = self::load( $room['code'] );
		if ( $fresh ) {
			$room = $fresh;
		}
		$wpdb->delete( GC_DB::players(), array( 'room_id' => (int) $room['id'] ) ); // phpcs:ignore
		$room['s']['cleared'] = self::now_ms();
		self::save( $room );
		$old = $room['code'];
		$new = self::recode( $room );
		if ( $new ) {
			set_transient( 'gc_moved_' . $old, $new, 2 * HOUR_IN_SECONDS );
		}
		self::unlock( $room['id'] );
	}

	/** Give a room a new code. Returns it, or '' when none could be made (the room keeps its code). */
	private static function recode( &$room ) {
		global $wpdb;
		$t = GC_DB::rooms();
		for ( $i = 0; $i < 25; $i++ ) {
			$code = '';
			for ( $j = 0; $j < self::CODE_LEN; $j++ ) {
				$code .= self::LETTERS[ random_int( 0, strlen( self::LETTERS ) - 1 ) ];
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE code = %s AND updated < %d", $code, time() - GC_DB::IDLE_SECONDS ) ); // phpcs:ignore
			$wpdb->suppress_errors( true );
			$ok = $wpdb->update( $t, array( 'code' => $code ), array( 'id' => (int) $room['id'] ) ); // phpcs:ignore
			$wpdb->suppress_errors( false );
			if ( $ok ) {
				$room['code'] = $code;
				return $code;
			}
		}
		return '';
	}

	/**
	 * The host left this room for a new one ("New room" on the end screen, in the app or on the
	 * site). Every phone still in the old room sees the new code with a one-tap Join button, and a
	 * TV showing the old room follows by itself. Only the old room's host can do this.
	 * (Dylan, 2026-12-12: players found it hard to get into the next room.)
	 */
	public static function link_next( $old_code, $host_tok, $new_code, $game ) {
		$room = self::load( $old_code );
		if ( ! $room || ! self::is_host( $room, (string) $host_tok ) || $room['code'] === $new_code ) {
			return false;
		}
		if ( ! self::lock( $room['id'] ) ) {
			return false;
		}
		$id   = $room['id'];
		$room = self::load( $room['code'] );
		if ( $room ) {
			$room['s']['next'] = array(
				'code' => (string) $new_code,
				'game' => (string) $game,
			);
			self::save( $room );
		}
		self::unlock( $id );
		return (bool) $room;
	}

	/**
	 * Host switches the room to another game (or the same game with new settings) between games.
	 * Everyone stays in with the same code; each phone sees the new game and loads its page.
	 * (Dylan, 2026-12-12: changing the game shouldn't need a new room.)
	 *
	 * @param array $params The new game's settings, as for create.
	 * @return true|WP_Error
	 */
	public static function switch_game( &$room, $slug, $params ) {
		global $wpdb;
		$game = GC_Games::get( (string) $slug );
		if ( ! $game ) {
			return new WP_Error( 'nogame', 'That game is not available.', array( 'status' => 400 ) );
		}
		if ( ! in_array( $room['s']['phase'] ?? '', array( 'lobby', 'end' ), true ) ) {
			return new WP_Error( 'playing', 'Switch games between games.', array( 'status' => 409 ) );
		}
		$params           = (array) $params;
		$params['_owner'] = (int) $room['owner_id'];
		$s                = $game->new_state( $params );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		if ( ! self::lock( $room['id'] ) ) {
			return new WP_Error( 'busy', 'Try that again.', array( 'status' => 409 ) );
		}
		$fresh = self::load( $room['code'] );
		if ( $fresh ) {
			$room = $fresh;
		}
		// Room-wide things carry over: streamer settings, the overlay leaderboard, games played.
		foreach ( array( 'stream', 'lb', 'played' ) as $k ) {
			if ( isset( $room['s'][ $k ] ) ) {
				$s[ $k ] = $room['s'][ $k ];
			}
		}
		$s['phase'] = 'lobby';
		$s['t0']    = self::now_ms();
		$s['t1']    = 0;
		$wpdb->insert( GC_DB::room_log(), array( 'game' => $game->slug(), 'room_code' => $room['code'], 'ip_hash' => GC_Limits::ip_hash(), 'created' => time() ) ); // phpcs:ignore
		if ( $wpdb->insert_id ) {
			$s['lid'] = (int) $wpdb->insert_id;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . GC_DB::players() . ' SET alive = 1, ans_round = 0, ans = 0, ans_ms = 0, ko_round = 0, best = 0, score = 0, gain = 0, data = NULL WHERE room_id = %d', (int) $room['id'] ) ); // phpcs:ignore
		$wpdb->update( GC_DB::rooms(), array( 'game' => $game->slug() ), array( 'id' => (int) $room['id'] ) ); // phpcs:ignore
		$room['game'] = $game->slug();
		$room['s']    = $s;
		self::save( $room );
		self::unlock( $room['id'] );
		return true;
	}

	/** The code a streamer's room moved to, for the overlay and for players' phones. */
	public static function moved_to( $code ) {
		$code = self::norm_code( $code );
		return self::valid_code( $code ) ? (string) get_transient( 'gc_moved_' . $code ) : '';
	}

	/** Host renames a player (a name that shouldn't be on stream). */
	public static function rename( &$room, $player_id, $name ) {
		global $wpdb;
		$name = GC_Limits::name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'name', 'Pick a different name.', array( 'status' => 400 ) );
		}
		// A signed-in player the host renames plays the rest of this room as a guest (not saved).
		$wpdb->update( GC_DB::players(), array( 'name' => $name, 'uid' => 0 ), array( 'id' => (int) $player_id, 'room_id' => (int) $room['id'] ) ); // phpcs:ignore
		self::save( $room );
		return true;
	}

	public static function kick( &$room, $player_id ) {
		global $wpdb;
		$wpdb->delete( GC_DB::players(), array( 'id' => (int) $player_id, 'room_id' => (int) $room['id'] ) ); // phpcs:ignore
		self::save( $room );
		return true;
	}

	public static function leave( $room, $me ) {
		global $wpdb;
		$wpdb->delete( GC_DB::players(), array( 'id' => (int) $me['id'] ) ); // phpcs:ignore
	}

	// ------------------------------------------------------------------ game flow

	/** Advance any phase whose time is up. Returns the fresh room. */
	public static function tick( $room ) {
		$game = self::game( $room );
		if ( ! $game->due( $room['s'], self::now_ms() ) ) {
			return $room;
		}
		if ( ! self::lock( $room['id'] ) ) {
			return $room;
		}
		$fresh = self::load( $room['code'] );
		if ( $fresh ) {
			$room = $fresh;
			for ( $i = 0; $i < 6 && $game->due( $room['s'], self::now_ms() ); $i++ ) {
				$game->step( $room );
				self::save( $room, false );
			}
		}
		self::unlock( $room['id'] );
		return $room;
	}

	/** The JSON a phone, the host or the TV gets. */
	public static function view( $room, $me = null, $host = false ) {
		$game = self::game( $room );
		$out  = $game->view( $room, self::players( $room ), $me, $host );
		return array_merge(
			array(
				'code' => $room['code'],
				'game' => $room['game'],
				'ver'  => (int) $room['ver'],
				'now'  => self::now_ms(),
				'host' => (bool) $host,
				'max'  => self::max_players( $room ),
				'stream' => self::stream( $room ),
				'lb'     => isset( $room['s']['lb'] ) && self::stream( $room )['on'] ? $room['s']['lb'] : null,
				'acct'   => $me && ! empty( $me['uid'] ), // The caller plays signed in (their games are saved).
				'next'   => isset( $room['s']['next'] ) ? $room['s']['next'] : null, // The host's new room, see link_next().
			),
			$out
		);
	}
}
