<?php
/**
 * Charades: one player at a time gets a secret prompt on their phone and acts it out in the room.
 * Everyone else races to type what it is. The TV shows the clock, the guesses and who got it.
 *
 * Phases: lobby -> ready (the next actor reads their prompt, 10 seconds) -> show (acting and guessing)
 * -> srev (the answer) -> ready (next actor) ... -> board (scores) -> ready (next round) ... -> end.
 *
 * Points: a right guess scores 300 plus up to 600 for speed, and earns the actor 200. Unlike Scribble
 * Squad, an actor nobody guesses loses nothing.
 *
 * Who acts: everyone, once a round (8 actors a round in big rooms, whoever has acted least goes first).
 * Players can choose to only guess. In streamer mode it's the other way round: viewers aren't in the
 * room to be seen, so only players who choose to act do.
 *
 * Per-player extras in the players table's `data` JSON: act (1 or 0 once they have chosen), and totals
 * right (guesses), acted (turns) and fans (right guesses while they acted).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Charades extends GC_Game {

	const READY_MS  = 10000;
	const SREV_MS   = 6500;
	const BOARD_MS  = 7000;
	const ROUND_SET = array( 1, 2, 3, 4, 5 );
	const SECS_SET  = array( 45, 60, 90 );
	const PER_ROUND = 8;  // Big rooms: at most this many actors a round.
	const SWAPS     = 2;  // Times an actor can ask for a different prompt, each turn.
	const ACTOR_PTS = 200;
	const FEED_MAX  = 30;

	/** Little words that don't matter in a guess ("walk dog" is "walking the dog"). */
	const SMALL = array( 'a', 'an', 'the', 'some', 'your', 'my', 'his', 'her', 'their', 'our', 'someone', 'somebody', 'is', 'are', 'to', 'of', 'in', 'on', 'at', 'with', 'for', 'and', 'from', 'into' );

	public function slug() {
		return 'charades';
	}

	public function name() {
		return 'Charades';
	}

	public function tagline() {
		return 'Act out your secret prompt. No talking!';
	}

	public function blurb() {
		return 'One player acts out a secret prompt from their phone, no talking allowed. Everyone else races to type what it is.';
	}

	public function tags() {
		return array( 'Best with 4 to 10 players', 'About 15 min' );
	}

	public function client_config() {
		$cats = array();
		foreach ( GC_Charades_Prompts::cats() as $id => $name ) {
			$cats[] = array( 'id' => $id, 'name' => $name );
		}
		return array(
			'rounds' => self::ROUND_SET,
			'secs'   => self::SECS_SET,
			'cats'   => $cats,
		);
	}

	public function join_alive( $s ) {
		return true; // Late arrivals guess straight away and act from the next round.
	}

	public function stats_mode( $s ) {
		return 'points';
	}

	// ------------------------------------------------------------------ create

	public function new_state( $params ) {
		$s   = array(
			'phase'  => 'lobby',
			'round'  => 0,
			'rounds' => 2,
			'secs'   => 60,
			'only'   => array(), // Categories in play; empty = all.
			'used'   => array(),
			't0'     => GC_Room::now_ms(),
			't1'     => 0,
		);
		$res = self::apply_settings( $s, (array) $params );
		return is_wp_error( $res ) ? $res : $s;
	}

	private static function apply_settings( &$s, $args ) {
		if ( isset( $args['rounds'] ) && in_array( (int) $args['rounds'], self::ROUND_SET, true ) ) {
			$s['rounds'] = (int) $args['rounds'];
		}
		if ( isset( $args['secs'] ) && in_array( (int) $args['secs'], self::SECS_SET, true ) ) {
			$s['secs'] = (int) $args['secs'];
		}
		if ( isset( $args['cats'] ) && is_array( $args['cats'] ) ) {
			$all  = array_keys( GC_Charades_Prompts::cats() );
			$pick = array_values( array_intersect( $all, array_map( 'sanitize_key', $args['cats'] ) ) );
			if ( ! $pick ) {
				return new WP_Error( 'nocats', 'Keep at least one category on.', array( 'status' => 400 ) );
			}
			$s['only'] = count( $pick ) === count( $all ) ? array() : $pick;
		}
		return true;
	}

	// ------------------------------------------------------------------ guesses

	/** A guess or an answer as the words that matter, each cut down to its stem. */
	public static function words( $t ) {
		$t   = remove_accents( mb_strtolower( (string) $t ) );
		$t   = preg_replace( "/['\x{2019}]/u", '', str_replace( '&', ' and ', $t ) );
		$all = preg_split( '/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY );
		$big = array_values( array_diff( $all, self::SMALL ) );
		return array_map( array( __CLASS__, 'stem' ), $big ? $big : $all );
	}

	/** "brushing", "brushes" and "brush" all come out the same. Only used to compare, so odd stems are fine. */
	private static function stem( $w ) {
		if ( strlen( $w ) > 3 && 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) ) {
			$w = substr( $w, 0, -1 );
		}
		if ( preg_match( '/^(.*[aeiouy].*)ing$/', $w, $m ) && strlen( $m[1] ) >= 2 ) {
			$w = $m[1];
		}
		$w = preg_replace( '/(?<=..)e$/', '', $w );
		$w = preg_replace( '/([^aeiou])\1$/', '$1', $w );
		return preg_replace( '/y$/', 'i', $w );
	}

	/**
	 * 'right', 'close' or 'wrong'. Every word that matters must be there, in any order, small spelling
	 * slips allowed; one or two extra words are fine when the answer is more than one word. Words are
	 * compared one at a time, so "washing a cat" is never right for "washing a car".
	 */
	public static function judge( $guess, $answers ) {
		$g = self::words( $guess );
		if ( ! $g ) {
			return 'wrong';
		}
		$close = false;
		foreach ( $answers as $answer ) {
			$a = self::words( $answer );
			if ( ! $a ) {
				continue;
			}
			if ( implode( '', $a ) === implode( '', $g ) ) {
				return 'right'; // "toothbrush" and "tooth brush".
			}
			$left = $g;
			$hit  = 0;
			foreach ( $a as $w ) {
				foreach ( $left as $i => $x ) {
					if ( $x === $w || 'right' === GC_Scribble::judge( $x, array( $w ) ) ) {
						unset( $left[ $i ] );
						$hit++;
						break;
					}
				}
			}
			if ( count( $a ) === $hit && count( $left ) <= ( $hit > 1 ? 2 : 0 ) ) {
				return 'right';
			}
			if ( $hit && $hit * 2 >= count( $a ) ) {
				$close = true;
			} elseif ( 1 === count( $a ) && 'wrong' !== GC_Scribble::judge( $guess, array( $answer ) ) ) {
				$close = true;
			}
		}
		return $close ? 'close' : 'wrong';
	}

	// ------------------------------------------------------------------ helpers

	private static function data( $row ) {
		$d = json_decode( (string) ( $row['data'] ?? '' ), true );
		return is_array( $d ) ? $d : array();
	}

	private static function set_data( $id, $d ) {
		global $wpdb;
		$wpdb->update( GC_DB::players(), array( 'data' => wp_json_encode( $d ) ), array( 'id' => (int) $id ) ); // phpcs:ignore
	}

	/** Add to one of a player's running totals. */
	private static function bump( $id, $key ) {
		global $wpdb;
		$p = GC_DB::players();
		$d = self::data( array( 'data' => $wpdb->get_var( $wpdb->prepare( "SELECT data FROM $p WHERE id = %d", (int) $id ) ) ) ); // phpcs:ignore
		$d[ $key ] = (int) ( $d[ $key ] ?? 0 ) + 1;
		self::set_data( $id, $d );
	}

	/** Does this player take turns acting? Yes unless they opted out; in streamer mode, only if they opted in. */
	private static function acts( $room, $row ) {
		$d = self::data( $row );
		return isset( $d['act'] ) ? (bool) $d['act'] : ! GC_Room::stream( $room )['on'];
	}

	/** Run $fn on a fresh, locked copy of the room and save it when it returns true. Returns $fn's result. */
	private static function locked( $room, $fn ) {
		if ( ! GC_Room::lock( $room['id'] ) ) {
			return new WP_Error( 'busy', 'Try that again.', array( 'status' => 409 ) );
		}
		$fresh = GC_Room::load( $room['code'] );
		$res   = $fresh ? $fn( $fresh ) : new WP_Error( 'gone', 'This room has closed.', array( 'status' => 404 ) );
		if ( $fresh && true === $res ) {
			GC_Room::save( $fresh, false );
		}
		GC_Room::unlock( $room['id'] );
		return $res;
	}

	// ------------------------------------------------------------------ game flow

	public function due( $s, $now ) {
		return in_array( $s['phase'], array( 'ready', 'show', 'srev', 'board' ), true ) && $now >= (int) $s['t1'];
	}

	public function step( &$room ) {
		switch ( $room['s']['phase'] ) {
			case 'ready':
				$this->to_show( $room );
				break;
			case 'show':
				$this->to_srev( $room );
				break;
			case 'srev':
				$this->next_turn( $room );
				break;
			case 'board':
				$this->next_round( $room );
				break;
		}
	}

	/** Two people at least, and someone willing to act. */
	public function can_start( $room, $rows ) {
		if ( count( $rows ) < 2 ) {
			return new WP_Error( 'few', 'Charades needs at least 2 players: one to act, one to guess.', array( 'status' => 409 ) );
		}
		foreach ( $rows as $row ) {
			if ( self::acts( $room, $row ) ) {
				return true;
			}
		}
		return new WP_Error( 'noactor', 'Nobody is set to act yet. Someone needs to pick "I\'ll act" on their phone.', array( 'status' => 409 ) );
	}

	/** Scores back to zero for a new game. What players chose about acting stays. */
	private static function reset_players( $room ) {
		global $wpdb;
		$p    = GC_DB::players();
		$rows = GC_Room::players( $room );
		$wpdb->query( $wpdb->prepare( "UPDATE $p SET alive = 1, ans_round = 0, ans = 0, ans_ms = 0, ko_round = 0, best = 0, score = 0, gain = 0, data = NULL WHERE room_id = %d", (int) $room['id'] ) ); // phpcs:ignore
		foreach ( $rows as $row ) {
			$d = self::data( $row );
			if ( isset( $d['act'] ) ) {
				self::set_data( $row['id'], array( 'act' => (int) $d['act'] ) );
			}
		}
	}

	private function start( &$room ) {
		if ( 'lobby' !== $room['s']['phase'] && 'end' !== $room['s']['phase'] ) {
			return new WP_Error( 'started', 'The game already started.', array( 'status' => 409 ) );
		}
		$rows = GC_Room::players( $room );
		if ( ! $rows ) {
			return new WP_Error( 'empty', 'Nobody has joined yet.', array( 'status' => 409 ) );
		}
		$can = $this->can_start( $room, $rows );
		if ( is_wp_error( $can ) ) {
			return $can;
		}
		self::reset_players( $room );
		$s             = &$room['s'];
		$s['played']   = (int) ( $s['played'] ?? 0 ) + 1;
		$s['starters'] = count( $rows );
		$s['round']    = 0;
		$s['turn']     = 0;
		$s['over']     = false;
		$s['stopped']  = false;
		$s['winners']  = array();
		GC_DB::match_start(
			$room,
			$s,
			array(
				'players'    => count( $rows ),
				'rounds_set' => (int) $s['rounds'],
				'secs'       => (int) $s['secs'],
				'mode'       => 'points',
			)
		);
		$this->next_round( $room );
		GC_Room::save( $room );
		return true;
	}

	/** New round: line up the actors, whoever has acted least first. */
	private function next_round( &$room ) {
		$s    = &$room['s'];
		$rows = array();
		foreach ( GC_Room::players( $room ) as $row ) {
			if ( self::acts( $room, $row ) ) {
				$rows[] = array( (int) $row['id'], (int) ( self::data( $row )['acted'] ?? 0 ) );
			}
		}
		if ( ! $rows ) {
			$this->to_end( $room, false );
			return;
		}
		shuffle( $rows );
		usort(
			$rows,
			function ( $a, $b ) {
				return $a[1] <=> $b[1];
			}
		);
		$s['round'] = (int) $s['round'] + 1;
		$s['order'] = array_column( array_slice( $rows, 0, self::PER_ROUND ), 0 );
		$s['k']     = -1;
		$this->next_turn( $room );
	}

	/** The next actor still in the room gets a prompt. After the last one: scores, or the end. */
	private function next_turn( &$room ) {
		global $wpdb;
		$s     = &$room['s'];
		$names = array();
		$away  = array();
		foreach ( GC_Room::players( $room ) as $row ) {
			if ( self::acts( $room, $row ) ) {
				$names[ (int) $row['id'] ] = (string) $row['name'];
				if ( GC_Room::away( $row ) ) {
					$away[ (int) $row['id'] ] = true;
				}
			}
		}
		// Someone whose phone is asleep can't see their prompt: they go after everyone else this round.
		if ( $away ) {
			$rest = array_slice( $s['order'], (int) $s['k'] + 1 );
			$late = array_filter( $rest, function ( $id ) use ( $away ) { return isset( $away[ (int) $id ] ); } );
			array_splice( $s['order'], (int) $s['k'] + 1, count( $rest ), array_merge( array_diff( $rest, $late ), $late ) );
		}
		for ( $k = (int) $s['k'] + 1; $k < count( $s['order'] ); $k++ ) {
			if ( isset( $names[ $s['order'][ $k ] ] ) ) {
				break;
			}
		}
		$now = GC_Room::now_ms();
		if ( $k >= count( $s['order'] ) ) {
			if ( (int) $s['round'] >= (int) $s['rounds'] ) {
				$this->to_end( $room, false );
				return;
			}
			$s['phase'] = 'board';
			$s['t0']    = $now;
			$s['t1']    = $now + self::BOARD_MS;
			return;
		}
		$s['k']     = $k;
		$s['turn']  = (int) ( $s['turn'] ?? 0 ) + 1;
		$s['actor'] = array( 'id' => (int) $s['order'][ $k ], 'n' => $names[ $s['order'][ $k ] ] );
		$s['swaps'] = self::SWAPS;
		$s['feed']  = array();
		$s['got']   = array();
		$s['phase'] = 'ready';
		$s['t0']    = $now;
		$s['t1']    = $now + self::READY_MS;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . GC_DB::players() . ' SET gain = 0 WHERE room_id = %d', (int) $room['id'] ) ); // phpcs:ignore
		self::deal( $room );
	}

	/**
	 * Pick a prompt: a random category (not the last one), then a prompt this group hasn't had. Prompts are
	 * remembered per host network for 30 days, so a new room doesn't bring them back. When a small set of
	 * categories runs out, the ones seen longest ago come back first.
	 */
	private static function deal( &$room ) {
		$s    = &$room['s'];
		$only = array_flip( (array) $s['only'] );
		$bank = array();
		foreach ( GC_Charades_Prompts::load() as $b ) {
			if ( ! $only || isset( $only[ $b[0] ] ) ) {
				$bank[] = $b;
			}
		}
		if ( ! $bank ) {
			$bank = array( array( 'animal', 'a cat', array() ), array( 'animal', 'a monkey', array() ), array( 'action', 'brushing your teeth', array() ) );
		}
		$key  = empty( $room['ip_hash'] ) ? '' : 'gc_cha_used_' . $room['ip_hash'];
		$seen = $key ? get_transient( $key ) : false;
		$seen = array_merge( is_array( $seen ) ? $seen : array(), (array) $s['used'] );
		$when = array_flip( $seen ); // Prompt => how lately it came up.
		$free = array();
		foreach ( $bank as $b ) {
			if ( ! isset( $when[ mb_strtolower( $b[1] ) ] ) ) {
				$free[ $b[0] ][] = $b;
			}
		}
		if ( $free ) {
			$cats = array_keys( $free );
			if ( count( $cats ) > 1 ) {
				$cats = array_values( array_diff( $cats, array( $s['word'][0] ?? '' ) ) );
			}
			$list = $free[ $cats[ random_int( 0, count( $cats ) - 1 ) ] ];
		} else {
			usort(
				$bank,
				function ( $a, $b ) use ( $when ) {
					return $when[ mb_strtolower( $a[1] ) ] <=> $when[ mb_strtolower( $b[1] ) ];
				}
			);
			$list = array_slice( $bank, 0, max( 1, (int) floor( count( $bank ) / 4 ) ) );
		}
		$s['word']   = $list[ random_int( 0, count( $list ) - 1 ) ];
		$w           = mb_strtolower( $s['word'][1] );
		$s['used'][] = $w;
		$s['used']   = array_slice( $s['used'], -300 );
		if ( $key ) {
			$seen[] = $w;
			$seen   = array_reverse( array_values( array_unique( array_reverse( $seen ) ) ) );
			set_transient( $key, array_slice( $seen, -2000 ), 30 * DAY_IN_SECONDS );
		}
	}

	private function to_show( &$room ) {
		$s   = &$room['s'];
		$in  = array_map( 'intval', wp_list_pluck( GC_Room::players( $room ), 'id' ) );
		$now = GC_Room::now_ms();
		if ( ! in_array( (int) $s['actor']['id'], $in, true ) ) {
			$this->next_turn( $room ); // They left before their turn.
			return;
		}
		self::bump( $s['actor']['id'], 'acted' );
		$s['phase'] = 'show';
		$s['t0']    = $now;
		$s['t1']    = $now + (int) $s['secs'] * 1000;
	}

	private function to_srev( &$room ) {
		$s          = &$room['s'];
		if ( $s['got'] || GC_Room::now_ms() - (int) $s['t0'] >= (int) $s['secs'] * 500 ) { // Not when the host skipped it.
			$cats = GC_Charades_Prompts::cats();
			GC_Health::prompt( 'charades', $s['word'][1], $cats[ $s['word'][0] ] ?? $s['word'][0], count( (array) $s['got'] ), count( GC_Room::players( $room ) ) - 1 );
		}
		$s['phase'] = 'srev';
		$s['t0']    = GC_Room::now_ms();
		$s['t1']    = $s['t0'] + self::SREV_MS;
	}

	private function to_end( &$room, $stopped ) {
		$s            = &$room['s'];
		$s['phase']   = 'end';
		$s['over']    = true;
		$s['stopped'] = (bool) $stopped;
		$s['t0']      = GC_Room::now_ms();
		$s['t1']      = 0;
		$s['winners'] = GC_Scribble::leaders( (int) $room['id'] );
		$this->close_match( $room, $stopped ? 2 : 1 );
	}

	public function standings( $room ) {
		$rows = GC_Room::players( $room );
		usort(
			$rows,
			function ( $a, $b ) {
				return (int) $b['score'] <=> (int) $a['score'];
			}
		);
		$win = array_flip( array_map( 'mb_strtolower', (array) ( $room['s']['winners'] ?? array() ) ) );
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = self::standing_row( $r, (int) $r['score'], (string) (int) $r['score'], $win );
		}
		return $out;
	}

	// ------------------------------------------------------------------ player actions

	public function player_action( &$room, $me, $type, $params ) {
		$id   = (int) $me['id'];
		$turn = (int) ( $params['turn'] ?? 0 );
		if ( 'role' === $type ) {
			$act = filter_var( $params['act'] ?? true, FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;
			$res = self::locked(
				$room,
				function ( &$fresh ) use ( $id, $act ) {
					foreach ( GC_Room::players( $fresh ) as $row ) {
						if ( (int) $row['id'] === $id ) {
							$d        = self::data( $row );
							$d['act'] = $act;
							self::set_data( $id, $d );
						}
					}
					return true;
				}
			);
			return $res;
		}
		if ( 'go' === $type || 'swap' === $type ) {
			return self::locked(
				$room,
				function ( &$fresh ) use ( $id, $turn, $type ) {
					$s = &$fresh['s'];
					if ( 'ready' !== $s['phase'] || (int) $s['turn'] !== $turn || (int) $s['actor']['id'] !== $id ) {
						return new WP_Error( 'closed', 'Your turn already started.', array( 'status' => 409 ) );
					}
					if ( 'go' === $type ) {
						$this->to_show( $fresh );
						return true;
					}
					if ( (int) $s['swaps'] < 1 ) {
						return new WP_Error( 'noswap', 'No swaps left. Act it out!', array( 'status' => 409 ) );
					}
					$s['swaps'] = (int) $s['swaps'] - 1;
					self::deal( $fresh );
					$s['t0'] = GC_Room::now_ms();
					$s['t1'] = $s['t0'] + self::READY_MS;
					return true;
				}
			);
		}
		if ( 'guess' === $type ) {
			return $this->guess( $room, $me, $turn, (string) ( $params['text'] ?? '' ) );
		}
		return parent::player_action( $room, $me, $type, $params );
	}

	/**
	 * A guess. Right: points now, and the room sees "Ben got it!". Close: only the guesser hears "So close!".
	 * Wrong: it goes in the feed on the TV. Runs under the room lock, since it changes the room's state.
	 */
	/** Has everyone who can still guess got it? Phones that went quiet don't count. */
	private static function all_got( $room ) {
		$done = array_merge( array( (int) $room['s']['actor']['id'] ), array_map( 'intval', wp_list_pluck( (array) $room['s']['got'], 'id' ) ) );
		foreach ( GC_Room::players( $room ) as $row ) {
			if ( ! in_array( (int) $row['id'], $done, true ) && ! GC_Room::away( $row ) ) {
				return false;
			}
		}
		return true;
	}

	/** The actor left: on to the next turn, or to the answer if they were acting. Or the last one guessing left. */
	public function player_gone( $room ) {
		self::locked(
			$room,
			function ( &$fresh ) {
				$s     = &$fresh['s'];
				$actor = false;
				if ( ! in_array( $s['phase'], array( 'ready', 'show' ), true ) ) {
					return true;
				}
				foreach ( GC_Room::players( $fresh ) as $row ) {
					$actor = $actor || (int) $row['id'] === (int) $s['actor']['id'];
				}
				if ( 'ready' === $s['phase'] && ! $actor ) {
					$this->next_turn( $fresh );
				} elseif ( 'show' === $s['phase'] && ( ! $actor || ( $s['got'] && self::all_got( $fresh ) ) ) ) {
					$this->to_srev( $fresh );
				}
				return true;
			}
		);
	}

	private function guess( $room, $me, $turn, $raw ) {
		$text = mb_substr( GC_Chat::clean( mb_substr( $raw, 0, 60 ) ), 0, 40 );
		if ( '' === trim( $text ) ) {
			return new WP_Error( 'blocked', 'Try a different guess.', array( 'status' => 400 ) );
		}
		$id = (int) $me['id'];
		return self::locked(
			$room,
			function ( &$fresh ) use ( $id, $me, $turn, $text ) {
				global $wpdb;
				$s   = &$fresh['s'];
				$now = GC_Room::now_ms();
				if ( 'show' !== $s['phase'] || (int) $s['turn'] !== $turn || $now > (int) $s['t1'] ) {
					return new WP_Error( 'closed', 'Too late for that one.', array( 'status' => 409 ) );
				}
				$actor = (int) $s['actor']['id'];
				if ( $actor === $id ) {
					return new WP_Error( 'yours', 'You\'re acting! Let them guess.', array( 'status' => 409 ) );
				}
				$got = array_map( 'intval', wp_list_pluck( (array) $s['got'], 'id' ) );
				if ( in_array( $id, $got, true ) ) {
					return new WP_Error( 'got', 'You already got it!', array( 'status' => 409 ) );
				}
				$verdict = self::judge( $text, array_merge( array( $s['word'][1] ), (array) $s['word'][2] ) );
				if ( 'close' === $verdict ) {
					return new WP_Error( 'close', 'So close! Keep trying.', array( 'status' => 400 ) );
				}
				if ( 'right' === $verdict ) {
					$left = max( 0, (int) $s['t1'] - $now );
					$pts  = 300 + (int) round( 600 * $left / max( 1, (int) $s['t1'] - (int) $s['t0'] ) );
					$p    = GC_DB::players();
					$wpdb->query( $wpdb->prepare( "UPDATE $p SET score = score + %d, gain = gain + %d WHERE id = %d", $pts, $pts, $id ) ); // phpcs:ignore
					$wpdb->query( $wpdb->prepare( "UPDATE $p SET score = score + %d, gain = gain + %d WHERE id = %d AND room_id = %d", self::ACTOR_PTS, self::ACTOR_PTS, $actor, (int) $fresh['id'] ) ); // phpcs:ignore
					self::bump( $id, 'right' );
					self::bump( $actor, 'fans' );
					$got[]       = $id;
					$s['got'][]  = array( 'id' => $id, 'n' => (string) $me['name'], 'p' => $pts );
					$s['feed'][] = array( 'n' => (string) $me['name'], 'ok' => 1 );
					if ( self::all_got( $fresh ) ) {
						$s['t1'] = $now; // Everyone has it.
					}
				} else {
					$s['feed'][] = array( 'n' => (string) $me['name'], 't' => $text );
				}
				$s['feed'] = array_slice( (array) $s['feed'], -self::FEED_MAX );
				return true;
			}
		);
	}

	// ------------------------------------------------------------------ host actions

	public function host_action( &$room, $action, $args ) {
		$s = &$room['s'];
		switch ( $action ) {
			case 'start':
				return $this->start( $room );
			case 'settings':
				if ( 'lobby' !== $s['phase'] && 'end' !== $s['phase'] ) {
					return new WP_Error( 'playing', 'Change settings between games.', array( 'status' => 409 ) );
				}
				$res = self::apply_settings( $s, (array) $args );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				GC_Room::save( $room );
				return true;
			case 'next':
				// Before a turn: skip this actor. Otherwise cut the acting, the answer or the scores short.
				$phase = $s['phase'];
				$turn  = (int) ( $s['turn'] ?? 0 );
				$res   = self::locked(
					$room,
					function ( &$fresh ) use ( $phase, $turn ) {
						if ( $fresh['s']['phase'] === $phase && (int) ( $fresh['s']['turn'] ?? 0 ) === $turn ) {
							if ( 'ready' === $phase ) {
								$this->next_turn( $fresh );
							} elseif ( in_array( $phase, array( 'show', 'srev', 'board' ), true ) ) {
								$this->step( $fresh );
							}
						}
						return true;
					}
				);
				$room  = GC_Room::load( $room['code'] ) ?: $room;
				return $res;
			case 'end':
				if ( 'lobby' === $s['phase'] || 'end' === $s['phase'] ) {
					return true;
				}
				$this->to_end( $room, true );
				GC_Room::save( $room );
				return true;
			case 'again':
				self::reset_players( $room );
				$s['phase']   = 'lobby';
				$s['round']   = 0;
				$s['over']    = false;
				$s['stopped'] = false;
				$s['winners'] = array();
				$s['got']     = array();
				$s['feed']    = array();
				$s['t0']      = GC_Room::now_ms();
				$s['t1']      = 0;
				GC_Room::save( $room );
				return true;
		}
		return parent::host_action( $room, $action, $args );
	}

	// ------------------------------------------------------------------ view

	public function view( $room, $rows, $me, $host ) {
		$s     = $room['s'];
		$phase = $s['phase'];
		$turn  = in_array( $phase, array( 'ready', 'show', 'srev' ), true );
		$actor = $turn ? (int) $s['actor']['id'] : 0;
		$got   = array();
		foreach ( $turn ? (array) $s['got'] : array() as $g ) {
			$got[ (int) $g['id'] ] = $g;
		}
		$list   = array();
		$names  = array();
		$in     = 0;
		$actors = 0;
		$best   = array( 'star' => array( 0, '' ), 'eye' => array( 0, '' ) );
		foreach ( $rows as $row ) {
			$id   = (int) $row['id'];
			$d    = self::data( $row );
			$done = 'show' === $phase && ( isset( $got[ $id ] ) || $actor === $id );
			$acts = self::acts( $room, $row );
			$in     += $done ? 1 : 0;
			$actors += $acts ? 1 : 0;
			if ( $acts ) {
				$names[ $id ] = (string) $row['name'];
			}
			$item = array(
				'name'  => (string) $row['name'],
				'in'    => $done,
				'score' => (int) $row['score'],
				'gain'  => (int) $row['gain'],
			);
			if ( $host ) {
				$item['id'] = $id;
			}
			if ( ! empty( $row['uid'] ) ) {
				$item['a'] = 1; // Signed in: shown with a check mark.
			}
			$list[] = $item;
			foreach ( 'end' === $phase ? array( 'star' => 'fans', 'eye' => 'right' ) : array() as $k => $f ) {
				if ( (int) ( $d[ $f ] ?? 0 ) > $best[ $k ][0] ) {
					$best[ $k ] = array( (int) $d[ $f ], (string) $row['name'] );
				}
			}
		}
		$out = array(
			'phase'   => $phase,
			'round'   => (int) $s['round'],
			'rounds'  => (int) $s['rounds'],
			'secs'    => (int) $s['secs'],
			'only'    => array_values( (array) $s['only'] ),
			't0'      => (int) $s['t0'],
			't1'      => (int) $s['t1'],
			'grace'   => 0,
			'played'  => (int) ( $s['played'] ?? 0 ),
			'players' => $list,
			'alive'   => count( $list ),
			'locked'  => $in,
			'actors'  => $actors,
			'owned'   => ! empty( $room['owner_id'] ),
			'mode'    => 'points',
		);
		if ( $turn ) {
			$out['cur'] = array(
				'k'     => (int) $s['k'],
				'n'     => count( (array) $s['order'] ),
				'turn'  => (int) $s['turn'],
				'actor' => $s['actor']['n'],
				'got'   => array_values( array_map( function ( $g ) { return array( 'n' => $g['n'], 'p' => (int) $g['p'] ); }, (array) $s['got'] ) ),
			);
			if ( 'ready' !== $phase ) {
				$hint               = 'srev' === $phase || GC_Room::now_ms() >= (int) $s['t0'] + ( (int) $s['t1'] - (int) $s['t0'] ) / 2;
				$out['cur']['cat']  = GC_Charades_Prompts::cats()[ $s['word'][0] ] ?? '';
				$out['cur']['mask'] = GC_Scribble::mask( $s['word'][1], $hint ); // First letters show halfway through.
				$out['feed']        = array_values( array_slice( (array) $s['feed'], -12 ) );
			}
			if ( 'srev' === $phase ) {
				$out['cur']['word'] = $s['word'][1];
				$out['cur']['next'] = '';
				foreach ( array_slice( (array) $s['order'], (int) $s['k'] + 1 ) as $id ) {
					if ( isset( $names[ (int) $id ] ) ) {
						$out['cur']['next'] = $names[ (int) $id ];
						break;
					}
				}
			}
		}
		if ( 'end' === $phase ) {
			$out['winners'] = (array) ( $s['winners'] ?? array() );
			$out['stopped'] = ! empty( $s['stopped'] );
			$out['awards']  = array();
			foreach ( $best as $k => $b ) {
				if ( $b[0] ) {
					$out['awards'][] = array( 'k' => $k, 'name' => $b[1], 'n' => $b[0] );
				}
			}
		}
		if ( $me ) {
			$id   = (int) $me['id'];
			$d    = self::data( $me );
			$mine = array(
				'name'  => (string) $me['name'],
				'score' => (int) $me['score'],
				'gain'  => (int) $me['gain'],
				'right' => (int) ( $d['right'] ?? 0 ),
				'acted' => (int) ( $d['acted'] ?? 0 ),
				'act'   => self::acts( $room, $me ),
			);
			if ( $turn ) {
				$mine['actor'] = $actor === $id;
				$mine['got']   = isset( $got[ $id ] ) ? (int) $got[ $id ]['p'] : 0;
				if ( $mine['actor'] ) {
					$out['cur']['cat'] = GC_Charades_Prompts::cats()[ $s['word'][0] ] ?? '';
					$mine['swaps']     = (int) $s['swaps'];
				}
				if ( $mine['actor'] || $mine['got'] ) {
					$out['cur']['word'] = $s['word'][1];
				}
			}
			$out['me'] = $mine;
		}
		return $out;
	}
}
