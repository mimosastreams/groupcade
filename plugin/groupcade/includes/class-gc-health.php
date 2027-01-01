<?php
/**
 * Anonymous notes that make problems and dull spots easy to find (Groupcade > Analytics):
 *  - where rooms are made (website or app, kind of device), whether a TV showed them and how long the
 *    first player took to join (columns in the room log);
 *  - people who joined late or left mid-game, and the step where a host ended a game (columns in matches);
 *  - how often each prompt is guessed, like the Trivia question ratings (gc_prompts);
 *  - script errors on people's screens (gc_errors).
 * Nothing here says who someone is: no names, no room codes, no addresses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Health {

	const ERRORS_KEEP = 60; // Days.
	const ERRORS_MAX  = 500; // Different errors kept, so nobody can fill the table.

	public static function errors() {
		global $wpdb;
		return $wpdb->prefix . 'gc_errors';
	}

	public static function prompts() {
		global $wpdb;
		return $wpdb->prefix . 'gc_prompts';
	}

	public static function install( $c ) {
		$e = self::errors();
		$p = self::prompts();
		dbDelta(
			"CREATE TABLE $e (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sig char(32) NOT NULL,
			game varchar(32) NOT NULL DEFAULT '',
			screen varchar(10) NOT NULL DEFAULT '',
			phase varchar(10) NOT NULL DEFAULT '',
			device varchar(10) NOT NULL DEFAULT '',
			ver varchar(16) NOT NULL DEFAULT '',
			msg varchar(250) NOT NULL DEFAULT '',
			n int(10) unsigned NOT NULL DEFAULT 1,
			first_at int(10) unsigned NOT NULL DEFAULT 0,
			last_at int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY sig (sig),
			KEY last_at (last_at)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE $p (
			sig char(32) NOT NULL,
			game varchar(32) NOT NULL DEFAULT '',
			cat varchar(40) NOT NULL DEFAULT '',
			prompt varchar(190) NOT NULL DEFAULT '',
			shown int(10) unsigned NOT NULL DEFAULT 0,
			tries int(10) unsigned NOT NULL DEFAULT 0,
			got int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (sig),
			KEY game (game)
			) $c;"
		);
	}

	public static function routes() {
		register_rest_route(
			GC_Rest::NS,
			'/note',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'note' ),
				'permission_callback' => array( 'GC_Rest', 'post_ok' ),
			)
		);
	}

	/** What made the request: src (web or app) and device (iphone, android or computer). */
	public static function device() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore
		if ( preg_match( '/iPhone|iPad|iPod|CFNetwork|Darwin/', $ua ) ) {
			$d = 'iphone';
		} elseif ( preg_match( '/Android|okhttp/i', $ua ) ) {
			$d = 'android';
		} else {
			$d = 'computer';
		}
		return array(
			'src'    => 0 === strpos( $ua, 'Mozilla' ) ? 'web' : 'app',
			'device' => $d,
		);
	}

	/** POST /note: k=tv (a TV is showing room `code`) or k=err (msg, game, screen, phase). Always says ok. */
	public static function note( WP_REST_Request $req ) {
		global $wpdb;
		$ok = new WP_REST_Response( array( 'ok' => true ), 200 );
		if ( ! GC_Limits::hit( 'note', 60, 600 ) ) {
			return $ok;
		}
		$kind = (string) $req->get_param( 'k' );
		if ( 'tv' === $kind ) {
			$room = GC_Room::load( (string) $req->get_param( 'code' ) );
			if ( $room && ! empty( $room['s']['lid'] ) ) {
				$wpdb->update( GC_DB::room_log(), array( 'tv' => 1 ), array( 'id' => (int) $room['s']['lid'] ) ); // phpcs:ignore
			}
			return $ok;
		}
		if ( 'err' !== $kind ) {
			return $ok;
		}
		$short = function ( $name, $max ) use ( $req ) {
			return substr( preg_replace( '/[^a-z0-9._-]/i', '', (string) $req->get_param( $name ) ), 0, $max );
		};
		$msg = wp_strip_all_tags( (string) $req->get_param( 'msg' ) );
		$msg = preg_replace( '#https?://\S+#', '(link)', $msg );
		$msg = preg_replace( '/"[^"]*"|“[^”]*”/u', '"…"', $msg ); // Quoted text could be something a person typed.
		$msg = trim( mb_substr( (string) preg_replace( '/\s+/u', ' ', (string) $msg ), 0, 200 ) );
		if ( '' === $msg ) {
			return $ok;
		}
		$t    = self::errors();
		$row  = array(
			'game'   => $short( 'game', 32 ),
			'screen' => $short( 'screen', 10 ),
			'phase'  => $short( 'phase', 10 ),
			'device' => self::device()['device'],
			'ver'    => $short( 'ver', 16 ),
			'msg'    => $msg,
		);
		$sig  = md5( implode( '|', $row ) );
		$seen = $wpdb->query( $wpdb->prepare( "UPDATE $t SET n = n + 1, last_at = %d WHERE sig = %s", time(), $sig ) ); // phpcs:ignore
		if ( ! $seen && (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) < self::ERRORS_MAX ) { // phpcs:ignore
			$wpdb->suppress_errors( true );
			$wpdb->insert( $t, $row + array( 'sig' => $sig, 'n' => 1, 'first_at' => time(), 'last_at' => time() ) ); // phpcs:ignore
			$wpdb->suppress_errors( false );
		}
		return $ok;
	}

	/** A prompt was played: $got of $tries people found the answer. */
	public static function prompt( $game, $prompt, $cat, $got, $tries ) {
		global $wpdb;
		$prompt = trim( mb_substr( (string) $prompt, 0, 190 ) );
		if ( '' === $prompt || $tries < 1 ) {
			return;
		}
		$t = self::prompts();
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare(
				"INSERT INTO $t (sig, game, cat, prompt, shown, tries, got) VALUES (%s, %s, %s, %s, 1, %d, %d)
				ON DUPLICATE KEY UPDATE shown = shown + 1, tries = tries + VALUES(tries), got = got + VALUES(got)", // phpcs:ignore
				md5( $game . '|' . mb_strtolower( $prompt ) ),
				$game,
				mb_substr( (string) $cat, 0, 40 ),
				$prompt,
				(int) $tries,
				min( (int) $got, (int) $tries )
			)
		);
	}

	/** Count one more late join ('late') or someone leaving ('quits') on the game being played. */
	public static function match_count( $room, $col ) {
		global $wpdb;
		if ( ! empty( $room['s']['gid'] ) && in_array( $col, array( 'late', 'quits' ), true ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . GC_DB::matches() . " SET $col = $col + 1 WHERE id = %d", (int) $room['s']['gid'] ) ); // phpcs:ignore
		}
	}

	/** Hourly: old errors go, and games everyone walked away from get the round and step they stopped at. */
	public static function cleanup( $room_ids ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::errors() . ' WHERE last_at < %d', time() - self::ERRORS_KEEP * DAY_IN_SECONDS ) ); // phpcs:ignore
		if ( ! $room_ids ) {
			return;
		}
		$in   = implode( ',', array_map( 'intval', $room_ids ) );
		$rows = (array) $wpdb->get_col( 'SELECT state FROM ' . GC_DB::rooms() . " WHERE id IN ($in)" ); // phpcs:ignore
		foreach ( $rows as $json ) {
			$s = json_decode( (string) $json, true );
			if ( ! empty( $s['gid'] ) && ! in_array( $s['phase'], array( 'lobby', 'end' ), true ) ) {
				$wpdb->update( // phpcs:ignore
					GC_DB::matches(),
					array( 'rounds_played' => (int) ( $s['round'] ?? 0 ), 'end_phase' => substr( (string) $s['phase'], 0, 10 ) ),
					array( 'id' => (int) $s['gid'], 'status' => 0 )
				);
			}
		}
	}

	// ------------------------------------------------------------------ Groupcade > Analytics

	private static function pct( $n, $of ) {
		return $of ? round( 100 * $n / $of ) . '%' : '–';
	}

	private static function table( $head, $rows, $none ) {
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . implode( '</th><th>', array_map( 'esc_html', $head ) ) . '</th></tr></thead><tbody>'; // phpcs:ignore
		if ( ! $rows ) {
			echo '<tr><td colspan="' . count( $head ) . '">' . esc_html( $none ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . implode( '</td><td>', array_map( 'esc_html', array_map( 'strval', $r ) ) ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table>';
	}

	private static function game_name( $slug ) {
		$g = GC_Games::get( $slug );
		return $g ? $g->name() : $slug;
	}

	public static function report() {
		global $wpdb;
		$m    = GC_DB::matches();
		$l    = GC_DB::room_log();
		$from = time() - 30 * DAY_IN_SECONDS;

		echo '<h2>By game, last 30 days</h2>';
		$rows = array();
		foreach ( GC_Games::all() as $g ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) rooms, SUM(joins = 0) no_join, SUM(joins = 1) one, SUM(games > 1) again FROM $l WHERE game = %s AND created >= %d", $g->slug(), $from ), ARRAY_A ); // phpcs:ignore
			$q = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, AVG(players) p, AVG(CASE WHEN status = 1 THEN ended - started END) secs, SUM(status = 1) done, SUM(status = 2) stopped, SUM(status = 0) dropped, SUM(late) late, SUM(quits) quits FROM $m WHERE game = %s AND started >= %d", $g->slug(), $from ), ARRAY_A ); // phpcs:ignore
			$rows[] = array(
				$g->name(),
				(int) $r['rooms'],
				(int) $r['no_join'] . ' (' . self::pct( $r['no_join'], $r['rooms'] ) . ')',
				(int) $r['one'],
				(int) $r['again'],
				(int) $q['n'],
				$q['n'] ? number_format( (float) $q['p'], 1 ) : '–',
				$q['secs'] ? round( $q['secs'] / 60, 1 ) . ' min' : '–',
				self::pct( $q['done'], $q['n'] ),
				(int) $q['stopped'],
				(int) $q['dropped'],
				(int) $q['late'],
				(int) $q['quits'],
			);
		}
		self::table( array( 'Game', 'Rooms made', 'Nobody joined', 'One joined', 'Played 2+ games', 'Games', 'Players each', 'Full game', 'Finished', 'Host ended it', 'Walked away', 'Joined late', 'Left mid-game' ), $rows, '' );

		echo '<h2>Where rooms come from, last 30 days</h2>';
		$rows = array();
		$names = array( 'web' => 'Website', 'app' => 'App', 'iphone' => 'iPhone or iPad', 'android' => 'Android', 'computer' => 'Computer' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT src, device, COUNT(*) rooms, SUM(joins = 0) no_join, SUM(games > 0) used, SUM(tv) tv, AVG(CASE WHEN first_join > 0 THEN first_join END) wait FROM $l WHERE created >= %d AND src <> '' GROUP BY src, device ORDER BY rooms DESC", $from ), ARRAY_A ) as $r ) { // phpcs:ignore
			$rows[] = array(
				( $names[ $r['src'] ] ?? $r['src'] ) . ', ' . ( $names[ $r['device'] ] ?? $r['device'] ),
				(int) $r['rooms'],
				(int) $r['no_join'] . ' (' . self::pct( $r['no_join'], $r['rooms'] ) . ')',
				(int) $r['used'],
				self::pct( $r['tv'], $r['rooms'] ),
				$r['wait'] ? round( $r['wait'] ) . ' s' : '–',
			);
		}
		self::table( array( 'Host', 'Rooms made', 'Nobody joined', 'Played a game', 'Had a TV screen', 'First player in after' ), $rows, 'Counted from version 1.22.0 on. Nothing yet.' );

		echo '<h2>Where games stop early, last 30 days</h2>';
		$rows = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT game, end_phase, status, COUNT(*) n, AVG(rounds_played) r FROM $m WHERE started >= %d AND end_phase <> '' GROUP BY game, end_phase, status ORDER BY n DESC LIMIT 20", $from ), ARRAY_A ) as $r ) { // phpcs:ignore
			$rows[] = array( self::game_name( $r['game'] ), 2 === (int) $r['status'] ? 'Host ended it' : 'Everyone walked away', self::phase_name( $r['end_phase'] ), number_format( (float) $r['r'], 1 ), (int) $r['n'] );
		}
		self::table( array( 'Game', 'How', 'During', 'Round (avg)', 'Times' ), $rows, 'Counted from version 1.22.0 on. Nothing yet.' );

		echo '<h2>Prompts</h2><p class="description">How many people found the answer, for prompts at least 8 people have tried. Very low ones may be unfair or unclear; very high ones may be too easy. Trivia has its own page, Question ratings.</p>';
		$t = self::prompts();
		foreach ( array( 'baloney', 'scribble', 'charades' ) as $slug ) {
			foreach ( array( 'ASC' => 'hardest', 'DESC' => 'easiest' ) as $dir => $word ) {
				$rows = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE game = %s AND tries >= 8 ORDER BY 1.0 * got / tries $dir, tries DESC LIMIT 10", $slug ), ARRAY_A ) as $r ) { // phpcs:ignore
					$rows[] = array( $r['prompt'], $r['cat'], self::pct( $r['got'], $r['tries'] ), (int) $r['tries'], (int) $r['shown'] );
				}
				echo '<h3>' . esc_html( self::game_name( $slug ) . ', ' . $word ) . '</h3>';
				self::table( array( 'Prompt', 'Category', 'Got it', 'People', 'Times played' ), $rows, 'Not enough answers yet.' );
			}
		}

		echo '<h2>Errors on people\'s screens</h2><p class="description">Script errors the game pages ran into, newest first. Kept for ' . (int) self::ERRORS_KEEP . ' days. An empty list is good news.</p>';
		$rows = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::errors() . ' ORDER BY last_at DESC LIMIT 30', ARRAY_A ) as $r ) { // phpcs:ignore
			$rows[] = array( wp_date( 'M j, g:i a', (int) $r['last_at'] ), self::game_name( $r['game'] ), $r['screen'] . ( $r['phase'] ? ', ' . $r['phase'] : '' ), $names[ $r['device'] ] ?? $r['device'], $r['ver'], $r['msg'], (int) $r['n'] );
		}
		self::table( array( 'Last seen', 'Game', 'Screen', 'Device', 'Version', 'Error', 'Times' ), $rows, 'None.' );
	}

	private static function phase_name( $p ) {
		$n = array( 'cat' => 'category', 'q' => 'question', 'rev' => 'reveal', 'write' => 'writing', 'vote' => 'voting', 'board' => 'scores', 'draw' => 'drawing', 'show' => 'guessing', 'srev' => 'answer', 'best' => 'Best in show vote', 'ready' => 'getting ready' );
		return $n[ $p ] ?? $p;
	}
}
