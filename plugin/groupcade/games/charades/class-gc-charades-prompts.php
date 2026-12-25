<?php
/**
 * Charades prompts, edited under Groupcade > Charades prompts: one list, one prompt a line, written
 * "category: prompt", with other answers that also count after a | (separated by ;). Saved in the option
 * gc_charades_prompts. Until someone saves the page, games use the built-in list in data/prompts.txt.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Charades_Prompts {

	const OPT  = 'gc_charades_prompts';
	const PAGE = 'gc-charades-prompts';

	/** Category id => the name players see. */
	public static function cats() {
		return array(
			'action'  => 'Everyday things',
			'animal'  => 'Animals',
			'job'     => 'Jobs',
			'sport'   => 'Sports and games',
			'object'  => 'Objects',
			'who'     => 'Characters',
			'movie'   => 'Movies and shows',
			'holiday' => 'Holidays',
			'silly'   => 'Silly scenes',
		);
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_gc_charades_prompts', array( __CLASS__, 'save' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=gc_question', 'Charades prompts', 'Charades prompts', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/** The list as text, the way the admin page shows it. */
	public static function text() {
		$t = get_option( self::OPT );
		if ( is_string( $t ) && '' !== trim( $t ) ) {
			return $t;
		}
		$lines = (array) @file( __DIR__ . '/data/prompts.txt', FILE_IGNORE_NEW_LINES ); // phpcs:ignore
		return implode( "\n", array_filter( $lines, function ( $l ) {
			return '' !== trim( $l ) && '#' !== substr( ltrim( $l ), 0, 1 );
		} ) );
	}

	/** @return array of [ category id, prompt, [ other answers ] ]. Lines with an unknown category are left out. */
	public static function load() {
		$out  = array();
		$seen = array();
		$cats = self::cats();
		foreach ( preg_split( '/\r\n|\r|\n/', self::text() ) as $line ) {
			if ( ! preg_match( '/^\s*([a-z]+)\s*:\s*([^|]+)(?:\|(.*))?$/i', $line, $m ) ) {
				continue;
			}
			$cat = strtolower( $m[1] );
			$w   = mb_substr( sanitize_text_field( $m[2] ), 0, 60 );
			$k   = mb_strtolower( $w );
			if ( '' === $w || ! isset( $cats[ $cat ] ) || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = 1;
			$acc        = isset( $m[3] ) ? array_values( array_filter( array_map( 'trim', explode( ';', sanitize_text_field( $m[3] ) ) ), 'strlen' ) ) : array();
			$out[]      = array( $cat, $w, array_slice( $acc, 0, 10 ) );
		}
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$n    = count( self::load() );
		$cats = array();
		foreach ( self::cats() as $id => $name ) {
			$cats[] = '<code>' . esc_html( $id ) . '</code> (' . esc_html( $name ) . ')';
		}
		echo '<div class="wrap"><h1>Charades prompts</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
		}
		echo '<p>What Charades players act out. One prompt a line, starting with its category. To let other answers count as right guesses, add them after a <code>|</code>, separated by <code>;</code>. For example: <code>action: brushing your teeth | cleaning your teeth;toothbrush</code></p>';
		echo '<p>Categories: ' . implode( ', ', $cats ) . '. Lines without one of these are skipped.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>Guesses ignore capital letters, punctuation, word order, plurals, "-ing" and little words like "a", "the" and "your", so <code>brushing your teeth</code> also matches "brush teeth". Small spelling slips count too.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gc_charades_prompts' );
		echo '<input type="hidden" name="action" value="gc_charades_prompts">';
		echo '<textarea name="prompts" rows="28" class="large-text code" spellcheck="false">' . esc_textarea( self::text() ) . '</textarea>';
		echo '<p class="description">' . (int) $n . ' prompts. Clear the box and save to go back to the built-in list.</p>';
		submit_button( 'Save prompts' );
		echo '</form></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'gc_charades_prompts' );
		$t = isset( $_POST['prompts'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompts'] ) ) : '';
		update_option( self::OPT, $t, false );
		wp_safe_redirect( admin_url( 'edit.php?post_type=gc_question&page=' . self::PAGE . '&saved=1' ) );
		exit;
	}
}
