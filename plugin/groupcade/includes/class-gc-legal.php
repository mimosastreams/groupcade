<?php
/**
 * The Privacy, Terms, Support and TV help pages: groupcade.com/privacy/, /terms/, /support/ and /tv-help/.
 *
 * Their words are ordinary WordPress pages (Pages > Privacy Policy, Terms of Service, Support, Put Groupcade on your TV), so
 * they're edited in the block editor; the plugin shows them in the home page's look. The first run
 * fills them from assets/legal/*.html (the Privacy page only while it still holds WordPress's
 * sample text). Two settings in Groupcade > Settings fill the shortcodes in them:
 *   [gc_contact_email]  the contact email, as a mailto link (default hello@<site domain>)
 *   [gc_legal_name]     who runs Groupcade (default "Mimosa Streams LLC")
 *   [gc_tv_video setup="1"]  the TV help video for that setup, from assets/video/tv/
 *   [gc_if_analytics]…[/gc_if_analytics]  shown only while a Google Analytics ID is saved.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Legal {

	/** Bump to run install() again (it never overwrites a page someone has edited). */
	const VERSION = '3';

	/**
	 * The built-in Privacy text before 1.15.0 (player sign-in), as plain words. A live Privacy page
	 * that still says exactly this gets the new text; one somebody edited is left alone.
	 */
	const PRIVACY_V1 = 'a0a451901148d8be38ef8603576c3566';

	/** The built-in Support text before 1.23.0 (the TV help link), the same way. */
	const SUPPORT_V1 = 'ee71daee9f26574b4a3d8b873fbbf34b';

	/** slug => array( title, option holding the page ID ). */
	public static function pages() {
		return array(
			'privacy' => array( 'Privacy Policy', 'wp_page_for_privacy_policy' ),
			'terms'   => array( 'Terms of Service', 'gc_page_terms' ),
			'support' => array( 'Support', 'gc_page_support' ),
			'tv-help' => array( 'Put Groupcade on your TV', 'gc_page_tv_help' ),
		);
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 30 );
		add_filter( 'query_vars', array( __CLASS__, 'vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'old_address' ), 1 );
		add_filter( 'privacy_policy_url', array( __CLASS__, 'privacy_url' ) );
		add_shortcode( 'gc_contact_email', array( __CLASS__, 'email_link' ) );
		add_shortcode( 'gc_legal_name', array( __CLASS__, 'legal_name' ) );
		add_shortcode( 'gc_tv_video', array( __CLASS__, 'tv_video' ) );
		add_shortcode( 'gc_if_analytics', array( __CLASS__, 'if_analytics' ) );
	}

	/** Called from GC_Page::rewrite(), so the rules are there whenever the plugin flushes them. */
	public static function rewrite() {
		foreach ( array_keys( self::pages() ) as $slug ) {
			add_rewrite_rule( '^' . $slug . '/?$', 'index.php?gc_page=legal&gc_legal=' . $slug, 'top' );
		}
	}

	public static function vars( $v ) {
		$v[] = 'gc_legal';
		return $v;
	}

	public static function url( $slug ) {
		return home_url( '/' . $slug . '/' );
	}

	public static function privacy_url( $url ) {
		return self::page_id( 'privacy' ) ? self::url( 'privacy' ) : $url;
	}

	public static function contact_email() {
		$e = sanitize_email( (string) get_option( 'gc_contact_email', '' ) );
		if ( '' === $e ) {
			$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$e    = 'hello@' . preg_replace( '/^www\./', '', $host );
		}
		return $e;
	}

	public static function email_link() {
		$e = self::contact_email();
		return '<a href="mailto:' . esc_attr( $e ) . '">' . esc_html( $e ) . '</a>';
	}

	public static function legal_name() {
		$n = trim( (string) get_option( 'gc_legal_name', '' ) );
		return esc_html( '' === $n ? 'Mimosa Streams LLC' : $n );
	}

	public static function if_analytics( $atts, $content = '' ) {
		return '' !== GC_Analytics::id() ? do_shortcode( (string) $content ) : '';
	}

	/** [gc_tv_video setup="1"]: that setup's video. Nothing loads but its cover picture until someone plays it. */
	public static function tv_video( $atts ) {
		$n = (int) ( is_array( $atts ) && isset( $atts['setup'] ) ? $atts['setup'] : 0 );
		$f = 'assets/video/tv/setup-' . $n;
		if ( $n < 1 || ! file_exists( GC_DIR . $f . '.mp4' ) ) {
			return '';
		}
		$v = '?v=' . GC_VERSION;
		return '<div class="tvvid"><video src="' . esc_url( plugins_url( $f . '.mp4', GC_FILE ) . $v ) . '" poster="' . esc_url( plugins_url( $f . '.jpg', GC_FILE ) . $v )
			. '" width="720" height="1280" controls playsinline preload="none" aria-label="' . esc_attr( 'Video for Setup ' . $n . '. The steps are written out next to it.' ) . '"></video></div>';
	}

	/** The published page's ID, or 0. */
	public static function page_id( $slug ) {
		$pages = self::pages();
		if ( ! isset( $pages[ $slug ] ) ) {
			return 0;
		}
		$id = (int) get_option( $pages[ $slug ][1], 0 );
		return ( $id && 'publish' === get_post_status( $id ) && 'page' === get_post_type( $id ) ) ? $id : 0;
	}

	/** The built-in text for a page. */
	public static function default_text( $slug ) {
		$f = GC_DIR . 'assets/legal/' . $slug . '.html';
		return file_exists( $f ) ? trim( (string) file_get_contents( $f ) ) : ''; // phpcs:ignore
	}

	public static function maybe_install() {
		if ( get_option( 'gc_legal_version' ) === self::VERSION ) {
			return;
		}
		self::install();
		self::trash_samples();
		self::update_text( 'privacy', self::PRIVACY_V1 );
		self::update_text( 'support', self::SUPPORT_V1 );
		update_option( 'gc_legal_version', self::VERSION, false );
	}

	/**
	 * Make sure the pages exist and are published. A missing page is made from the built-in
	 * text; the Privacy page also gets it while it's empty or still WordPress's sample policy.
	 */
	public static function install() {
		foreach ( self::pages() as $slug => $p ) {
			$id = (int) get_option( $p[1], 0 );
			if ( $id && ( 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) ) {
				$id = 0;
			}
			if ( ! $id ) {
				$found = get_page_by_path( 'privacy' === $slug ? 'privacy-policy' : $slug );
				$id    = ( $found && 'trash' !== $found->post_status ) ? (int) $found->ID : 0;
			}
			$text = self::default_text( $slug );
			if ( ! $id ) {
				$id = (int) wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => $p[0],
						'post_name'    => 'privacy' === $slug ? 'privacy-policy' : $slug,
						'post_content' => $text,
					)
				);
			} else {
				$post = get_post( $id );
				$upd  = array( 'ID' => $id );
				if ( 'privacy' === $slug && self::is_sample( (string) $post->post_content ) ) {
					$upd['post_content'] = $text;
					$upd['post_title']   = $p[0];
				}
				if ( 'publish' !== $post->post_status ) {
					$upd['post_status'] = 'publish';
				}
				if ( count( $upd ) > 1 ) {
					wp_update_post( $upd );
				}
			}
			if ( $id ) {
				update_option( $p[1], $id );
			}
		}
	}

	/**
	 * Move WordPress's untouched "Sample Page" and "Hello world!" to the trash, so they leave the
	 * sitemap. Only while they still hold WordPress's own text; they can be restored from the trash.
	 */
	public static function trash_samples() {
		foreach ( array( array( 'sample-page', 'page' ), array( 'hello-world', 'post' ) ) as $s ) {
			$p = get_page_by_path( $s[0], OBJECT, $s[1] );
			if ( ! $p || 'publish' !== $p->post_status ) {
				continue;
			}
			$c = (string) $p->post_content;
			if ( false !== strpos( $c, 'This is an example page' ) || false !== strpos( $c, 'Welcome to WordPress. This is your first post' ) ) {
				wp_trash_post( $p->ID );
			}
		}
	}

	/** Plain words of a page, for comparing texts whatever the markup or spacing. */
	public static function words( $html ) {
		return md5( trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) ) );
	}

	/** Bring a page up to the current built-in text, if it still says exactly the old one ($old, from words()). */
	public static function update_text( $slug, $old ) {
		$id = self::page_id( $slug );
		if ( ! $id ) {
			return;
		}
		$post = get_post( $id );
		if ( $post && $old === self::words( $post->post_content ) ) {
			wp_update_post( array( 'ID' => $id, 'post_content' => self::default_text( $slug ) ) );
		}
	}

	/** True for an empty page or WordPress's own sample privacy policy. */
	public static function is_sample( $content ) {
		$c = trim( wp_strip_all_tags( $content ) );
		return '' === $c || false !== strpos( $content, 'Suggested text:' ) || false !== strpos( $content, 'Our website address is:' );
	}

	public static function maybe_render() {
		if ( 'legal' !== (string) get_query_var( 'gc_page' ) ) {
			return;
		}
		$slug = (string) get_query_var( 'gc_legal' );
		$id   = self::page_id( $slug );
		if ( ! $id ) {
			return; // No page: WordPress shows its own 404.
		}
		$post = get_post( $id );
		setup_postdata( $GLOBALS['post'] = $post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$body = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_reset_postdata();
		$title = get_the_title( $post );
		$main  = '<main><section class="legal' . ( 'tv-help' === $slug ? ' tvhelp' : '' ) . '"><div class="wrap">'
			. '<h1>' . esc_html( $title ) . '</h1>'
			. ( in_array( $slug, array( 'support', 'tv-help' ), true ) ? '' : '<p class="updated">Last updated ' . esc_html( get_the_modified_date( 'F j, Y', $post ) ) . '</p>' )
			. '<div class="prose">' . $body . '</div>'
			. '</div></section>';
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo GC_Home::shell_html( $title, $main, wp_trim_words( wp_strip_all_tags( $body ), 28, '…' ), self::url( $slug ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- our own template
		exit;
	}

	/** The WordPress page's own address (e.g. /privacy-policy/) goes to the short one. */
	public static function old_address() {
		if ( ! is_page() || is_preview() ) {
			return;
		}
		$q = (int) get_queried_object_id();
		foreach ( array_keys( self::pages() ) as $slug ) {
			if ( $q && self::page_id( $slug ) === $q ) {
				wp_safe_redirect( self::url( $slug ), 301 );
				exit;
			}
		}
	}

	/** Footer links for the home, Pick a game and legal pages. */
	public static function footer_links() {
		$h = '';
		foreach ( array( 'tv-help' => 'TV help', 'privacy' => 'Privacy', 'terms' => 'Terms', 'support' => 'Support' ) as $slug => $label ) {
			if ( self::page_id( $slug ) ) {
				$h .= '<a href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		return $h;
	}
}
