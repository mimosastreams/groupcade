<?php
/**
 * The home page's words and pictures live on the real WordPress page set as the front page
 * (Pages > Home), edited with Advanced Custom Fields. The field group is registered here in
 * code, built from GC_Home::fields(), so it ships with the plugin and nothing needs importing
 * in ACF. Each field is stored as post meta "gc_<key>" on that page, so the home page still
 * renders (with the saved values) even while ACF is turned off.
 *
 * Before 1.3.0 these values were one option, gc_home_content, edited at Settings > Groupcade
 * home. migrate() copies them onto the page once and keeps the old option as a backup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Home_Fields {

	const GROUP  = 'group_gc_home';
	const PREFIX = 'gc_';

	public static function init() {
		add_action( 'acf/init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'migrate' ), 30 );
		add_action( 'init', array( __CLASS__, 'update_copy' ), 31 );
		add_filter( 'use_block_editor_for_post', array( __CLASS__, 'classic_editor' ), 20, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state' ), 10, 2 );
		add_action( 'edit_form_after_title', array( __CLASS__, 'editor_note' ) );
		add_action( 'admin_notices', array( __CLASS__, 'acf_notice' ) );
	}

	/** Meta key for a field. */
	public static function meta( $key ) {
		return self::PREFIX . $key;
	}

	public static function field_key( $key ) {
		return 'field_gc_home_' . $key;
	}

	/**
	 * The page whose fields run the home page: the front page from Settings > Reading, or else a
	 * published page at /home/. 0 when there is neither.
	 */
	public static function page_id() {
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$id = (int) get_option( 'page_on_front' );
			if ( $id && get_post( $id ) ) {
				return $id;
			}
		}
		$p = get_page_by_path( 'home' );
		return $p ? (int) $p->ID : 0;
	}

	/**
	 * Make sure a Home page exists and is the front page. Uses the current front page, or a page
	 * at /home/, or makes one. Returns its id.
	 */
	public static function ensure_page() {
		$id = self::page_id();
		if ( ! $id ) {
			$id = (int) wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'Home',
					'post_name'   => 'home',
				)
			);
		}
		if ( $id && ( 'page' !== get_option( 'show_on_front' ) || (int) get_option( 'page_on_front' ) !== $id ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $id );
		}
		return $id;
	}

	/**
	 * Old built-in wording => new wording (1.7.0: "no app needed"; 1.7.1: "TV is optional"). A saved field that still
	 * holds the old built-in wording gets the new one; anything Dylan wrote himself is left alone.
	 */
	public static function copy_updates() {
		return array(
			'meta_description' => array( 'Party games the whole family plays together. Put the game on your TV, and everyone plays from their own phone. No downloads for players.', 'Party games for the whole family. Start a game in your web browser, put it on the TV, and everyone plays on their own phone. Nothing to download.' ),
			'hero_text'        => array( 'Put Groupcade on the TV, grab your phones and play together. Made for living rooms full of kids, grown-ups and grandparents.', 'Start a game right here in your web browser and put it on the TV. Everyone plays on their own phone. Nothing to download, no sign-up.' ),
			'host_prompt_link' => array( 'Start in your browser or get the app' ),
			'hero_card1_title' => array( 'No app for players' ),
			'hero_card1_text'  => array( 'Just the phone\'s browser.' ),
			'hero_card2_title' => array( 'Any TV works' ),
			'hero_card2_text'  => array( 'AirPlay, Chromecast, browser or HDMI.', 'AirPlay, Chromecast, a TV browser or HDMI.' ),
			'step1_title'      => array( 'Host starts a game' ),
			'step1_text'       => array( 'At {site} on any laptop, tablet or phone, or in the iPhone or Android app.' ),
			'step2_title'      => array( 'It goes on the TV', 'Put it on the TV' ),
			'step2_text'       => array( 'AirPlay, Chromecast, the TV\'s browser at {tv}, or a laptop with HDMI.', 'Open {tv} in the TV\'s web browser, use AirPlay or Chromecast, or plug in a laptop with HDMI.' ),
			'step3_title'      => array( 'Phones join in' ),
			'step3_text'       => array( 'Type the 6-character code at {site} or scan the QR code on the TV.' ),
			'host_title'       => array( 'Ready to host?' ),
			'host_text'        => array( 'Start right now in your browser, or get the app for iPhone or Android. Whatever screen you have, Groupcade can play on it.' ),
			'host_button'      => array( 'Host in your browser' ),
			'game_trivia_text' => array( '13 categories and questions that get harder as you go. Last one standing wins, or play for points.' ),
			'pick_app'         => array( 'Want the app? It\'s optional, and sends the game to your TV with AirPlay.' ),
			'game_baloney_text' => array( 'Weird words, strange laws, odd facts and real people. Everyone writes a believable fake, then the room hunts for the truth.' ),
		);
	}

	/** Swap old built-in wording saved on the Home page for the new defaults, once. */
	public static function update_copy() {
		if ( get_option( 'gc_home_copy_v' ) === '5' ) {
			return;
		}
		$id = self::page_id();
		if ( ! $id ) {
			return;
		}
		$fields = GC_Home::fields();
		foreach ( self::copy_updates() as $key => $olds ) {
			$meta = self::meta( $key );
			if ( ! isset( $fields[ $key ] ) || ! metadata_exists( 'post', $id, $meta ) ) {
				continue; // Never saved: the new default shows already.
			}
			if ( in_array( (string) get_post_meta( $id, $meta, true ), $olds, true ) ) {
				update_post_meta( $id, $meta, wp_slash( (string) $fields[ $key ][3] ) );
			}
		}
		// 1.12.1 (Dylan): "for the whole family" became "for the whole group" in every saved field.
		foreach ( array_keys( $fields ) as $key ) {
			$meta = self::meta( $key );
			$v    = (string) get_post_meta( $id, $meta, true );
			if ( '' !== $v && false !== stripos( $v, 'the whole family' ) ) {
				update_post_meta( $id, $meta, wp_slash( str_ireplace( 'the whole family', 'the whole group', $v ) ) );
			}
		}
		update_option( 'gc_home_copy_v', '5' );
	}

	/** One-time move from the old option to the Home page. */
	public static function migrate() {
		if ( get_option( 'gc_home_fields_v' ) === '1' ) {
			return;
		}
		$id = self::ensure_page();
		if ( ! $id ) {
			return; // Try again next load.
		}
		$old    = get_option( 'gc_home_content', null );
		$fields = GC_Home::fields();
		if ( is_array( $old ) ) {
			foreach ( $old as $key => $v ) {
				if ( ! isset( $fields[ $key ] ) || metadata_exists( 'post', $id, self::meta( $key ) ) ) {
					continue;
				}
				update_post_meta( $id, self::meta( $key ), wp_slash( $v ) );
				update_post_meta( $id, '_' . self::meta( $key ), self::field_key( $key ) ); // ACF's pointer to the field.
			}
			update_option( 'gc_home_content_backup', $old, false );
			delete_option( 'gc_home_content' );
		}
		update_option( 'gc_home_fields_v', '1' );
	}

	/** Register the field group with ACF: one tab per section. */
	public static function register() {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		$list = array(
			array(
				'key'       => 'field_gc_home_intro',
				'label'     => '',
				'name'      => '',
				'type'      => 'message',
				'message'   => 'Everything on the home page comes from these fields. Type {site} or {tv} in any field to show the site\'s address or the TV address. An empty field goes back to the built-in text, except a card or step title, where empty hides that card. The App Store and Google Play links are on the Host section tab. The on/off switch is at Groupcade > Settings.',
				'new_lines' => '',
			),
		);
		$tab = null;
		foreach ( GC_Home::fields() as $key => $f ) {
			if ( $f[0] !== $tab ) {
				$tab    = $f[0];
				$list[] = array(
					'key'       => 'field_gc_home_tab_' . sanitize_title( $tab ),
					'label'     => $tab,
					'name'      => '',
					'type'      => 'tab',
					'placement' => 'top',
				);
			}
			$field = array(
				'key'          => self::field_key( $key ),
				'label'        => $f[1],
				'name'         => self::meta( $key ),
				'type'         => $f[2],
				'instructions' => $f[4],
				'required'     => 0,
			);
			if ( 'file' === $f[2] ) {
				$field['return_format'] = 'id';
				$field['library']       = 'all';
				$field['mime_types']    = 'mp4,webm,mov';
			} elseif ( 'true_false' === $f[2] ) {
				$field['default_value'] = (int) $f[3];
				$field['ui']            = 1;
			} elseif ( 'image' === $f[2] ) {
				$field['return_format'] = 'id';
				$field['preview_size']  = 'medium';
				$field['library']       = 'all';
			} else {
				$field['default_value'] = (string) $f[3];
				$field['placeholder']   = (string) $f[3];
				if ( 'url' === $f[2] ) {
					unset( $field['default_value'] ); // Empty means "use the built-in link", like other fields.
				}
				if ( 'textarea' === $f[2] ) {
					$field['rows']      = 3;
					$field['new_lines'] = '';
				}
			}
			$list[] = $field;
		}

		$location = array( array( array( 'param' => 'page_type', 'operator' => '==', 'value' => 'front_page' ) ) );
		$id       = self::page_id();
		if ( $id && (int) get_option( 'page_on_front' ) !== $id ) {
			$location[] = array( array( 'param' => 'page', 'operator' => '==', 'value' => (string) $id ) );
		}

		acf_add_local_field_group(
			array(
				'key'                   => self::GROUP,
				'title'                 => 'Groupcade home page',
				'fields'                => $list,
				'location'              => $location,
				'menu_order'            => 0,
				'position'              => 'acf_after_title',
				'style'                 => 'seamless',
				'label_placement'       => 'left',
				'instruction_placement' => 'field',
				'hide_on_screen'        => array( 'the_content', 'excerpt', 'discussion', 'comments', 'featured_image', 'format', 'send-trackbacks', 'categories', 'tags' ),
				'active'                => true,
			)
		);
	}

	private static function is_home_page( $post ) {
		$post = get_post( $post );
		return $post && 'page' === $post->post_type && (int) $post->ID === self::page_id();
	}

	/** The page's own content isn't shown on the site, so edit it in the classic screen with only the fields. */
	public static function classic_editor( $use, $post ) {
		return self::is_home_page( $post ) ? false : $use;
	}

	public static function post_state( $states, $post ) {
		if ( self::is_home_page( $post ) && GC_Home::enabled() ) {
			$states['gc_home'] = 'Groupcade home page';
		}
		return $states;
	}

	public static function editor_note( $post ) {
		if ( ! self::is_home_page( $post ) ) {
			return;
		}
		echo '<div class="notice notice-info inline" style="margin:12px 0"><p>';
		if ( GC_Home::enabled() ) {
			echo 'This page is the Groupcade home page at <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank">' . esc_html( home_url( '/' ) ) . '</a>. Edit its words and pictures below, then press Update.';
		} else {
			echo 'The Groupcade home page is turned off at Groupcade &gt; Settings, so your theme shows this page instead.';
		}
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			echo ' <strong>Turn on Advanced Custom Fields to see the home page fields.</strong>';
		}
		echo '</p></div>';
	}

	public static function acf_notice() {
		if ( function_exists( 'acf_add_local_field_group' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $s || ! in_array( $s->id, array( 'dashboard', 'plugins', 'page', 'edit-page' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>Groupcade: the home page text and pictures are edited on Pages &gt; Home with Advanced Custom Fields. Install and activate ACF (or ACF Pro) to edit them. The home page keeps showing the saved text meanwhile.</p></div>';
	}
}
