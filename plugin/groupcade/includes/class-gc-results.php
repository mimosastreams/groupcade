<?php
/**
 * Saved results for players who sign in when they join (plugin 1.15.0, Dylan 2026-12-10).
 *
 * Guests type any name and are never tracked. A player who joins signed in plays under their
 * username, and each game they finish adds one row here: who, whose room, which game, whether it
 * was a stream room, their place, score and how many played. Rows are written once, when a game
 * ends, in one insert for the whole room (200 players in a stream room is still one query). The
 * room checks that phones make every second never read this table or the accounts.
 *
 * What it feeds:
 *   - Your stats on My Account (every room the player played in).
 *   - A streamer's "Your stream players" table on My Account, counting only games in that
 *     streamer's own rooms with streamer mode on (Dylan, 2026-12-10).
 *   - The optional top 5 on the OBS overlay, worked out when a game ends and kept in the room.
 *
 * "This stream" = the games since the streamer's first stream game after 4 hours without one.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Results {

	const GAP      = 14400; // 4 hours without a stream game starts a new "this stream".
	const META_NEW = 'gc_stream_since'; // When the streamer's current stream started (its first game).
	const META_END = 'gc_stream_last';  // When their last stream game ended.
	const PERIODS  = array( 'stream', 'month', 'all' );

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'gc_results';
	}

	public static function install( $c ) {
		$t = self::table();
		dbDelta(
			"CREATE TABLE $t (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			match_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL,
			host_id bigint(20) unsigned NOT NULL DEFAULT 0,
			stream tinyint(1) unsigned NOT NULL DEFAULT 0,
			game varchar(32) NOT NULL DEFAULT '',
			place smallint(5) unsigned NOT NULL DEFAULT 0,
			players smallint(5) unsigned NOT NULL DEFAULT 0,
			score int(10) unsigned NOT NULL DEFAULT 0,
			won tinyint(1) unsigned NOT NULL DEFAULT 0,
			ended int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY match_user (match_id,user_id),
			KEY user_ended (user_id,ended),
			KEY host_stream (host_id,stream,ended)
			) $c;"
		);
	}

	// ------------------------------------------------------------------ writing

	/**
	 * Places with ties: players with the same result share a place. $st is a game's standings(),
	 * best first, with 'k' (a sort key that is equal for a tie).
	 *
	 * @return array Same rows with 'place' added.
	 */
	public static function places( $st ) {
		$out  = array();
		$prev = null;
		$pl   = 0;
		foreach ( array_values( (array) $st ) as $i => $r ) {
			$k = isset( $r['k'] ) ? $r['k'] : $r['s'];
			if ( null === $prev || $k !== $prev ) {
				$pl = $i + 1;
			}
			$prev       = $k;
			$r['place'] = $pl;
			$out[]      = $r;
		}
		return $out;
	}

	/** True when a room counts toward its host's stream leaderboard. */
	public static function is_stream( $room ) {
		$st = GC_Room::stream( $room );
		return $st['on'] && ! empty( $room['owner_id'] );
	}

	/**
	 * A game ended: save a row for every signed-in player who was in it from the start, and, in a
	 * stream room, refresh the overlay's top 5 (kept in $room['s']['lb'] by the caller's save).
	 *
	 * @param array $room      Room row, state in $room['s'] (by reference: 'lb' is set here).
	 * @param array $st        The game's standings(), all players, best first.
	 * @param int   $rounds    Rounds played. A game ended before any round finished isn't saved.
	 */
	public static function record( &$room, $st, $rounds ) {
		global $wpdb;
		$s      = $room['s'];
		$stream = self::is_stream( $room );
		$host   = (int) ( $room['owner_id'] ?? 0 );
		if ( $stream ) {
			self::stream_tick( $host, (int) ( $s['gt'] ?? time() ) );
		}
		if ( empty( $s['gid'] ) || $rounds < 1 || ! $st ) {
			return;
		}
		$rows  = self::places( $st );
		$n     = count( $rows );
		$vals  = array();
		$now   = time();
		$last  = (int) ( $s['gp'] ?? 0 );
		foreach ( $rows as $r ) {
			if ( empty( $r['u'] ) || ( $last && (int) $r['p'] > $last ) ) {
				continue; // A guest, or joined after the game started (watched this one).
			}
			$vals[] = $wpdb->prepare( '(%d,%d,%d,%d,%s,%d,%d,%d,%d,%d)', (int) $s['gid'], (int) $r['u'], $host, $stream ? 1 : 0, (string) $room['game'], (int) $r['place'], $n, max( 0, (int) $r['s'] ), ! empty( $r['w'] ) ? 1 : 0, $now );
		}
		if ( $vals ) {
			$wpdb->query( 'INSERT IGNORE INTO ' . self::table() . ' (match_id,user_id,host_id,stream,game,place,players,score,won,ended) VALUES ' . implode( ',', $vals ) ); // phpcs:ignore
		}
		if ( $stream ) {
			$room['s']['lb'] = self::board_for_room( $room );
		}
	}

	/** Keep track of when the streamer's current stream started (see GAP). */
	private static function stream_tick( $host, $started ) {
		$last = (int) get_user_meta( $host, self::META_END, true );
		if ( ! $last || time() - $last > self::GAP ) {
			update_user_meta( $host, self::META_NEW, min( $started, time() ) );
		}
		update_user_meta( $host, self::META_END, time() );
	}

	/**
	 * A guest player signed in on the end screen: save the game that just ended for them too, the
	 * same way a guest host's game is saved when they sign in afterwards.
	 */
	public static function claim_last( $room, $player, $uid ) {
		global $wpdb;
		$s = $room['s'];
		if ( 'end' !== ( $s['phase'] ?? '' ) || empty( $s['gid'] ) || (int) ( $s['round'] ?? 0 ) < 1 ) {
			return false;
		}
		if ( ! empty( $s['gp'] ) && (int) $player['id'] > (int) $s['gp'] ) {
			return false;
		}
		$st = GC_Room::game( $room )->standings( $room );
		foreach ( self::places( $st ) as $r ) {
			if ( (int) ( $r['p'] ?? 0 ) === (int) $player['id'] ) {
				$ended = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ended FROM ' . GC_DB::matches() . ' WHERE id = %d', (int) $s['gid'] ) ); // phpcs:ignore
				return (bool) $wpdb->query( // phpcs:ignore
					$wpdb->prepare(
						'INSERT IGNORE INTO ' . self::table() . ' (match_id,user_id,host_id,stream,game,place,players,score,won,ended) VALUES (%d,%d,%d,%d,%s,%d,%d,%d,%d,%d)', // phpcs:ignore
						(int) $s['gid'],
						(int) $uid,
						(int) ( $room['owner_id'] ?? 0 ),
						self::is_stream( $room ) ? 1 : 0,
						(string) $room['game'],
						(int) $r['place'],
						count( $st ),
						max( 0, (int) $r['s'] ),
						! empty( $r['w'] ) ? 1 : 0,
						$ended ? $ended : time()
					)
				);
			}
		}
		return false;
	}

	// ------------------------------------------------------------------ reading

	/** Start time for a period, in the site's time zone ('stream' = the streamer's current stream). */
	public static function since( $period, $host = 0 ) {
		if ( 'month' === $period ) {
			$d = new DateTime( 'first day of this month 00:00', wp_timezone() );
			return $d->getTimestamp();
		}
		if ( 'stream' === $period ) {
			$last = (int) get_user_meta( (int) $host, self::META_END, true );
			if ( ! $last || time() - $last > self::GAP ) {
				return time() + 1; // No stream going: "this stream" is empty until the next game.
			}
			return (int) get_user_meta( (int) $host, self::META_NEW, true );
		}
		return 0;
	}

	/**
	 * A streamer's players, best first: wins, then top-3 finishes, then games.
	 *
	 * @return array [ [ user, name, games, wins, top3, best, last ], ... ]
	 */
	public static function board( $host, $period = 'all', $game = '', $limit = 200 ) {
		global $wpdb;
		$t     = self::table();
		$since = self::since( $period, $host );
		$where = $wpdb->prepare( 'host_id = %d AND stream = 1 AND ended >= %d', (int) $host, $since );
		if ( '' !== $game ) {
			$where .= $wpdb->prepare( ' AND game = %s', $game );
		}
		$rows = (array) $wpdb->get_results( "SELECT user_id, COUNT(*) AS games, SUM(won) AS wins, SUM(place <= 3) AS top3, MIN(place) AS best, MAX(ended) AS last FROM $t WHERE $where GROUP BY user_id ORDER BY wins DESC, top3 DESC, games DESC, last DESC LIMIT " . (int) $limit, ARRAY_A ); // phpcs:ignore
		return self::named( $rows );
	}

	/** Add usernames, dropping deleted accounts. */
	private static function named( $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			$name = GC_Accounts::username( (int) $r['user_id'] );
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'name'  => $name,
				'games' => (int) $r['games'],
				'wins'  => (int) $r['wins'],
				'top3'  => (int) $r['top3'],
				'best'  => (int) $r['best'],
				'last'  => (int) $r['last'],
			);
		}
		return $out;
	}

	/** The overlay's top 5 for a stream room, or null when it's off. Worked out once per game. */
	public static function board_for_room( $room ) {
		$st = GC_Room::stream( $room );
		if ( ! self::is_stream( $room ) || 'off' === $st['lb'] ) {
			return null;
		}
		$top = array_slice( self::board( (int) $room['owner_id'], $st['lb'], '', 5 ), 0, 5 );
		return array(
			'period' => $st['lb'],
			'top'    => array_map(
				function ( $r ) {
					return array( 'name' => $r['name'], 'wins' => $r['wins'], 'games' => $r['games'] );
				},
				$top
			),
		);
	}

	/** Your stats: totals overall and per game, and the streamers you've played with. */
	public static function mine( $uid ) {
		global $wpdb;
		$t     = self::table();
		$uid   = (int) $uid;
		$games = (array) $wpdb->get_results( $wpdb->prepare( "SELECT game, COUNT(*) AS games, SUM(won) AS wins, SUM(place <= 3) AS top3, MIN(place) AS best, MAX(ended) AS last FROM $t WHERE user_id = %d GROUP BY game ORDER BY games DESC", $uid ), ARRAY_A ); // phpcs:ignore
		$all   = array( 'games' => 0, 'wins' => 0, 'top3' => 0 );
		$list  = array();
		foreach ( $games as $g ) {
			$gm     = GC_Games::get( $g['game'] );
			$list[] = array(
				'game'  => (string) $g['game'],
				'title' => $gm ? $gm->name() : ucfirst( (string) $g['game'] ),
				'games' => (int) $g['games'],
				'wins'  => (int) $g['wins'],
				'top3'  => (int) $g['top3'],
				'best'  => (int) $g['best'],
				'last'  => (int) $g['last'],
			);
			foreach ( array( 'games', 'wins', 'top3' ) as $k ) {
				$all[ $k ] += (int) $g[ $k ];
			}
		}
		$hosts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT host_id, COUNT(*) AS games, SUM(won) AS wins, MAX(ended) AS last FROM $t WHERE user_id = %d AND stream = 1 AND host_id > 0 GROUP BY host_id ORDER BY last DESC LIMIT 20", $uid ), ARRAY_A ); // phpcs:ignore
		$streams = array();
		foreach ( $hosts as $h ) {
			$name = GC_Accounts::username( (int) $h['host_id'] );
			if ( '' !== $name ) {
				$streams[] = array( 'name' => $name, 'games' => (int) $h['games'], 'wins' => (int) $h['wins'], 'last' => (int) $h['last'] );
			}
		}
		return array(
			'all'     => $all,
			'games'   => $list,
			'streams' => $streams,
		);
	}

	/** A player cleared their stats, or deleted their account. */
	public static function clear( $uid ) {
		global $wpdb;
		return (int) $wpdb->delete( self::table(), array( 'user_id' => (int) $uid ) ); // phpcs:ignore
	}

	/** A host deleted their account: their players keep their own stats, without the host. */
	public static function forget_host( $uid ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'host_id' => 0, 'stream' => 0 ), array( 'host_id' => (int) $uid ) ); // phpcs:ignore
	}
}
