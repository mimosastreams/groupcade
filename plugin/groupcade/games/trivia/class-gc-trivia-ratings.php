<?php
/**
 * How hard each trivia question really is, from real answers (plugin 1.19.0, Dylan 2027-01-01).
 *
 * After every question the game adds to that question's totals: how many players got it right, got
 * it wrong, or didn't answer. Only totals are kept, with nothing about who answered. Questions from
 * a host's own pack are not counted.
 *
 * Groupcade > Question ratings lists the questions whose level doesn't match those totals. Nothing
 * changes until an admin approves it there. On the 1st of each month the site emails the admin
 * address if anything is waiting.
 *
 * - The percentage is right / (right + wrong). No answer is kept apart, because it is often a phone
 *   that was put down.
 * - A question needs MIN_ANSWERS answers from at least MIN_GAMES askings, so one big stream room
 *   can't decide a level by itself.
 * - Easy is EASY_FROM % or more, Hard is under HARD_UNDER %, Medium is between. A question has to be
 *   MARGIN points outside its own level before it is listed, so borderline ones don't flip back and
 *   forth.
 * - Totals belong to the wording (`sig`): change a question's words or answers and it starts again.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Trivia_Ratings {

	const PAGE        = 'gc-ratings';
	const CRON        = 'gc_trivia_ratings';
	const MIN_ANSWERS = 30;
	const MIN_GAMES   = 3;
	const EASY_FROM   = 62;
	const HARD_UNDER  = 40;
	const MARGIN      = 5;
	const SHOW        = 50; // Most suggestions on the page at once.

	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule' ), 40 );
		add_action( self::CRON, array( __CLASS__, 'monthly' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 11 );
		add_action( 'admin_post_gc_ratings', array( __CLASS__, 'save' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'gc_question_stats';
	}

	public static function install( $c ) {
		$t = self::table();
		dbDelta(
			"CREATE TABLE $t (
			qid bigint(20) unsigned NOT NULL,
			sig int(10) unsigned NOT NULL,
			asked int(10) unsigned NOT NULL DEFAULT 0,
			n_right int(10) unsigned NOT NULL DEFAULT 0,
			n_wrong int(10) unsigned NOT NULL DEFAULT 0,
			n_none int(10) unsigned NOT NULL DEFAULT 0,
			keep_from varchar(8) NOT NULL DEFAULT '',
			PRIMARY KEY  (qid,sig)
			) $c;"
		);
	}

	/* ---------- Counting ---------- */

	/** A number for a question's wording. Capitals and punctuation don't matter. */
	private static function sig( $words ) {
		return crc32( implode( '|', array_map( array( 'GC_Trivia_Bank', 'norm' ), $words ) ) );
	}

	/**
	 * Add one asking of the room's question to its totals.
	 *
	 * @param array $s      Room state.
	 * @param int[] $counts Players who picked each of the 4 shown answers.
	 * @param int   $total  Players who could answer.
	 */
	public static function record( $s, $counts, $total ) {
		global $wpdb;
		$qid      = (int) ( $s['qid'] ?? 0 );
		$answered = array_sum( $counts );
		// Pack questions have negative ids. Nobody answering means an abandoned room.
		if ( $qid <= 0 || ! $answered || empty( $s['qt'] ) || ! GC_Trivia_Questions::imported() ) {
			return;
		}
		$t     = self::table();
		$right = (int) $counts[ (int) $s['right'] ];
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare(
				"INSERT INTO $t (qid, sig, asked, n_right, n_wrong, n_none) VALUES (%d, %d, 1, %d, %d, %d)
				ON DUPLICATE KEY UPDATE asked = asked + 1, n_right = n_right + VALUES(n_right), n_wrong = n_wrong + VALUES(n_wrong), n_none = n_none + VALUES(n_none)", // phpcs:ignore
				$qid,
				self::sig( $s['qt'] ),
				$right,
				$answered - $right,
				max( 0, $total - $answered )
			)
		);
	}

	/* ---------- Checking ---------- */

	/** The level a question should move to, or '' when its level fits (or there isn't enough to go on). */
	public static function suggest( $level, $right, $wrong, $asked ) {
		$n = $right + $wrong;
		if ( $n < self::MIN_ANSWERS || $asked < self::MIN_GAMES ) {
			return '';
		}
		$pct = 100 * $right / $n;
		$low = array( 'easy' => self::EASY_FROM, 'medium' => self::HARD_UNDER, 'hard' => 0 );
		$top = array( 'easy' => 100, 'medium' => self::EASY_FROM, 'hard' => self::HARD_UNDER );
		if ( ! isset( $low[ $level ] ) || ( $pct > $low[ $level ] - self::MARGIN && $pct < $top[ $level ] + self::MARGIN ) ) {
			return '';
		}
		return $pct >= self::EASY_FROM ? 'easy' : ( $pct < self::HARD_UNDER ? 'hard' : 'medium' );
	}

	/** @return array id => [asked, n_right, n_wrong, n_none, keep_from] for questions as they are worded now. */
	private static function totals() {
		global $wpdb;
		$bank = GC_Trivia_Questions::imported() ? GC_Trivia_Bank::all() : array();
		$out  = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::table(), ARRAY_A ) as $r ) { // phpcs:ignore
			$id = (int) $r['qid'];
			if ( isset( $bank[ $id ] ) && self::sig( array_slice( $bank[ $id ], 2 ) ) === (int) $r['sig'] ) {
				$out[ $id ] = $r;
			}
		}
		return $out;
	}

	/** Suggested changes, furthest off first. */
	public static function suggestions( $totals = null ) {
		$out = array();
		foreach ( null === $totals ? self::totals() : $totals as $id => $r ) {
			$q  = GC_Trivia_Bank::get( $id );
			$to = self::suggest( $q[0], (int) $r['n_right'], (int) $r['n_wrong'], (int) $r['asked'] );
			if ( '' === $to || $r['keep_from'] === $q[0] ) {
				continue; // Fits, or an admin chose to keep this level.
			}
			$pct    = 100 * $r['n_right'] / ( $r['n_right'] + $r['n_wrong'] );
			$middle = array( 'easy' => 75, 'medium' => 50, 'hard' => 30 );
			$out[]  = array(
				'id'    => $id,
				'q'     => $q,
				'to'    => $to,
				'pct'   => (int) round( $pct ),
				'n'     => $r['n_right'] + $r['n_wrong'],
				'none'  => (int) $r['n_none'],
				'games' => (int) $r['asked'],
				'off'   => abs( $pct - $middle[ $q[0] ] ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['off'] <=> $a['off'];
			}
		);
		return $out;
	}

	/* ---------- Once a month ---------- */

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( ( new DateTime( 'first day of next month 09:00', wp_timezone() ) )->getTimestamp(), self::CRON );
		}
	}

	/** Email the site's admin address when there are changes to look at. */
	public static function monthly() {
		$n = count( self::suggestions() );
		if ( ! $n ) {
			return;
		}
		$url     = self::url();
		$what    = 1 === $n ? '1 trivia question looks' : number_format_i18n( $n ) . ' trivia questions look';
		$subject = $what . ' wrongly rated';
		$text    = "$what too easy or too hard for the level it has now, going by players' real answers.\n\nNothing changes until you approve it:\n$url\n";
		$font    = "font-family:'Nunito',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1B1F3B;text-align:center";
		$rows    = '<tr><td style="padding:8px 32px 0;' . $font . ';font-size:24px;line-height:31px;font-weight:800">' . esc_html( $subject ) . '</td></tr>'
			. '<tr><td style="padding:10px 32px 20px;' . $font . ';font-size:16px;line-height:24px">This comes from players&#8217; real answers. Nothing changes until you approve it.</td></tr>'
			. '<tr><td style="padding:0 32px 30px;' . $font . ';font-size:17px"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#FFC93C;border:3px solid #1B1F3B;border-radius:14px;padding:12px 24px;color:#1B1F3B;font-weight:800;text-decoration:none">See the list</a></td></tr>';
		GC_Mail::send( get_option( 'admin_email' ), $subject, GC_Mail::wrap( $subject, 'Nothing changes until you approve it.', $rows ), $text, 'Groupcade <' . GC_Auth::from_address() . '>' );
	}

	/* ---------- Admin page ---------- */

	public static function url() {
		return admin_url( 'edit.php?post_type=' . GC_Trivia_Questions::TYPE . '&page=' . self::PAGE );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . GC_Trivia_Questions::TYPE, 'Question ratings', 'Question ratings', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/** "72% of 45" for the Questions list, or a dash. */
	public static function short( $id ) {
		static $all = null;
		if ( null === $all ) {
			$all = self::totals();
		}
		$n = isset( $all[ $id ] ) ? $all[ $id ]['n_right'] + $all[ $id ]['n_wrong'] : 0;
		return $n ? round( 100 * $all[ $id ]['n_right'] / $n ) . '% of ' . number_format_i18n( $n ) : '–';
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You can\'t change question ratings.' );
		}
		check_admin_referer( 'gc_ratings' );
		global $wpdb;
		$keep = isset( $_POST['keep'] );
		$pick = isset( $_POST['pick'] ) ? array_map( 'sanitize_key', wp_unslash( (array) $_POST['pick'] ) ) : array();
		$n    = 0;
		foreach ( self::suggestions() as $x ) {
			// The level on the page must still be the one suggested now.
			if ( ! isset( $pick[ $x['id'] ] ) || $pick[ $x['id'] ] !== $x['to'] ) {
				continue;
			}
			if ( $keep ) {
				$wpdb->update( self::table(), array( 'keep_from' => $x['q'][0] ), array( 'qid' => $x['id'], 'sig' => self::sig( array_slice( $x['q'], 2 ) ) ) ); // phpcs:ignore
			} else {
				update_post_meta( $x['id'], 'gc_level', $x['to'] );
			}
			$n++;
		}
		if ( $n && ! $keep ) {
			GC_Trivia_Questions::flush(); // Changing only a level doesn't clear the cache by itself.
		}
		wp_safe_redirect( add_query_arg( $keep ? 'kept' : 'changed', $n, self::url() ) );
		exit;
	}

	public static function page() {
		$totals = self::totals();
		$list   = self::suggestions( $totals );
		$levels = GC_Trivia_Questions::LEVELS;
		$ready  = 0;
		foreach ( $totals as $r ) {
			$ready += ( $r['n_right'] + $r['n_wrong'] >= self::MIN_ANSWERS && $r['asked'] >= self::MIN_GAMES ) ? 1 : 0;
		}
		echo '<div class="wrap"><h1>Question ratings</h1>';
		foreach ( array( 'changed' => 'Levels changed: ', 'kept' => 'Levels kept as they are: ' ) as $k => $label ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				echo '<div class="notice notice-success"><p>' . esc_html( $label . (int) $_GET[ $k ] ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		echo '<p style="max-width:800px">These questions are easier or harder than their level says, going by how many players really got them right. Nothing changes until you approve it here. You get an email on the 1st of the month if there is anything to look at.</p>';
		echo '<p style="max-width:800px">Easy is ' . (int) self::EASY_FROM . '% right or more, Medium is ' . (int) self::HARD_UNDER . '% to ' . (int) ( self::EASY_FROM - 1 ) . '%, and Hard is under ' . (int) self::HARD_UNDER . '%. A question is checked once it has ' . (int) self::MIN_ANSWERS . ' answers from at least ' . (int) self::MIN_GAMES . ' games, and listed when it is clearly outside its level.</p>';
		echo '<p><strong>' . esc_html( number_format_i18n( $ready ) . ' of ' . number_format_i18n( count( GC_Trivia_Bank::all() ) ) ) . '</strong> questions have enough answers so far.</p>';
		if ( ! $list ) {
			echo '<p>No changes to suggest right now.</p></div>';
			return;
		}
		if ( count( $list ) > self::SHOW ) {
			echo '<p>Showing the ' . (int) self::SHOW . ' furthest off, out of ' . esc_html( number_format_i18n( count( $list ) ) ) . '.</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="gc_ratings">';
		wp_nonce_field( 'gc_ratings' );
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Select all"></td><th>Question</th><th>Right answer</th><th>Got it right</th><th>Answers</th><th>No answer</th><th>Games</th><th>Level now</th><th>Change to</th></tr></thead><tbody>';
		foreach ( array_slice( $list, 0, self::SHOW ) as $x ) {
			echo '<tr><th class="check-column"><input type="checkbox" name="pick[' . (int) $x['id'] . ']" value="' . esc_attr( $x['to'] ) . '" aria-label="' . esc_attr( $x['q'][2] ) . '"></th>'
				. '<td><a href="' . esc_url( get_edit_post_link( $x['id'], 'url' ) ) . '">' . esc_html( $x['q'][2] ) . '</a><br><span class="description">' . esc_html( $x['q'][1] ) . '</span></td>'
				. '<td>' . esc_html( $x['q'][3] ) . '</td><td>' . (int) $x['pct'] . '%</td><td>' . esc_html( number_format_i18n( $x['n'] ) ) . '</td><td>' . esc_html( number_format_i18n( $x['none'] ) ) . '</td><td>' . esc_html( number_format_i18n( $x['games'] ) ) . '</td>'
				. '<td>' . esc_html( $levels[ $x['q'][0] ] ) . '</td><td><strong>' . esc_html( $levels[ $x['to'] ] ) . '</strong></td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary" name="change" value="1">Change the ticked ones</button> <button class="button" name="keep" value="1">Keep the ticked ones as they are</button></p>';
		echo '<p class="description">A question you keep isn\'t suggested again unless its words or its level change.</p></form></div>';
	}
}
