<?php
/**
 * The site's home page (groupcade.com/), design C "Sticker Book".
 * Shown in place of the theme's front page while Groupcade > Settings > "Use the Groupcade home
 * page" is on. The layout is assets/home.html; every word and picture on it comes from fields on
 * the Pages > Home page (Advanced Custom Fields, registered in GC_Home_Fields). Empty fields fall
 * back to the defaults below; an empty optional card or step is left out.
 *
 * Text fields are plain text. Two shortcuts work in any of them: {site} and {tv} become the
 * site's short address (groupcade.com) and TV address (groupcade.com/tv). In the headline,
 * *stars* around words mark the highlighted part.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Home {

	/** The Groupcade iPhone app (App ID 6839890398), live on the App Store from 2026-12-02. */
	const APP_STORE_URL = 'https://apps.apple.com/app/groupcade/id6839890398';
	const PLAY_STORE_URL = 'https://play.google.com/store/apps/details?id=com.groupcade.app';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	public static function enabled() {
		return '1' === (string) get_option( 'gc_home', '1' );
	}

	/**
	 * Every editable field: key => array( section, label, type, default, help ).
	 * Types: text, textarea, url, image (attachment id; 0 = the built-in picture).
	 */
	public static function fields() {
		$f = array(
			// Page.
			'meta_title'       => array( 'Page and search', 'Browser tab title', 'text', 'Groupcade · Party games for the whole group', '' ),
			'meta_description' => array( 'Page and search', 'Search and link-preview description', 'textarea', 'Party games for the whole group. Start a game in your web browser and everyone plays on their own phone. Put it on the TV if you like. Nothing to download.', 'Shown by Google and when someone shares the link.' ),
			'share_image'      => array( 'Page and search', 'Link-preview image', 'image', 0, 'Shown when a groupcade.com link is shared (iMessage, Facebook, X, Slack), on every page and game invite. Use 1200×630 and keep words away from the edges. Its Alt Text is read aloud by screen readers. Leave empty for the built-in one.' ),

			// Top bar.
			'nav_games'        => array( 'Top bar', 'Games link', 'text', 'Games', '' ),
			'nav_how'          => array( 'Top bar', 'How it works link', 'text', 'How it works', '' ),
			'nav_host'         => array( 'Top bar', 'Host button', 'text', 'Host a game', 'Opens the Pick a game page (/host/).' ),

			// Hero.
			'hero_title'       => array( 'Top of the page', 'Headline', 'text', 'Everybody plays. *Nobody* waits.', 'Put *stars* around the words to highlight in yellow.' ),
			'hero_text'        => array( 'Top of the page', 'Intro', 'textarea', 'Start a game in your web browser, and everyone plays on their own phone. Put it on the TV for the big-screen fun, or skip the TV. Nothing to download, no sign-up.', '' ),
			'join_placeholder' => array( 'Top of the page', 'Room code box hint', 'text', 'Room code', '' ),
			'join_button'      => array( 'Top of the page', 'Join button', 'text', 'Join', '' ),
			'host_prompt'      => array( 'Top of the page', 'Line under the join box', 'text', 'Hosting?', '' ),
			'host_prompt_link' => array( 'Top of the page', 'Link in that line', 'text', 'Start a game in your browser. No app needed.', 'Opens the Pick a game page (/host/).' ),
			'hero_image'       => array( 'Top of the page', 'Main picture', 'image', 0, 'Leave empty for the TV and phone friends.' ),
		);
		$cards = array(
			1 => array( 'Nothing to download', 'The host and players just use a web browser.' ),
			2 => array( 'TV is optional', 'Any TV works, or just play on your phones.' ),
		);
		foreach ( $cards as $i => $c ) {
			$f[ "hero_card{$i}_title" ] = array( 'Top of the page', "Sticker card $i title", 'text', $c[0], 1 === $i ? 'The small tilted cards under the picture. Leave a title empty to hide that card.' : '' );
			$f[ "hero_card{$i}_text" ]  = array( 'Top of the page', "Sticker card $i text", 'text', $c[1], '' );
		}

		// Games.
		$f['games_title']  = array( 'Games', 'Heading', 'text', 'Pick a game', '' );
		$f['play_badge']   = array( 'Games', 'Badge on playable games', 'text', 'Play now', '' );
		$f['play_button']  = array( 'Games', 'Button on playable games', 'text', 'Host {game}', '{game} becomes the game\'s name.' );
		foreach ( GC_Games::all() as $g ) {
			$f[ 'game_' . $g->slug() . '_text' ] = array( 'Games', $g->name() . ' card text', 'textarea', $g->blurb(), '' );
		}
		$f['soon_badge'] = array( 'Games', 'Badge on coming-soon cards', 'text', 'Coming soon', '' );
		$soon            = array(
			1 => array( '', '' ), // Phony Baloney and Scribble Squad are live now; add the next teaser here.
			2 => array( '', '' ),
			3 => array( '', '' ),
		);
		foreach ( $soon as $i => $s ) {
			$f[ "soon{$i}_title" ] = array( 'Games', "Coming-soon card $i title", 'text', $s[0], 1 === $i ? 'Leave a title empty to hide that card.' : '' );
			$f[ "soon{$i}_text" ]  = array( 'Games', "Coming-soon card $i text", 'text', $s[1], '' );
		}

		// Pick a game page (groupcade.com/host/), opened by the Host buttons.
		$f['pick_title']     = array( 'Pick a game page', 'Heading', 'text', 'Pick a game', 'The page the Host buttons open. Every game card has its own Host button.' );
		$f['pick_text']      = array( 'Pick a game page', 'Intro', 'text', 'Choose what to play. You\'ll make a room next, and everyone joins on their own phone.', '' );
		$f['pick_join']      = array( 'Pick a game page', 'Line under the games', 'text', 'Joining someone else\'s game?', '' );
		$f['pick_join_link'] = array( 'Pick a game page', 'Link in that line', 'text', 'Type their code on the home page.', '' );
		$f['pick_app']       = array( 'Pick a game page', 'Line next to the app badges', 'text', 'Want the app? It\'s optional, and sends the game to your TV with AirPlay or Chromecast.', 'Shown with the App Store and Google Play badges. Leave empty to hide the badges on this page.' );

		// How it works.
		$f['how_title'] = array( 'How it works', 'Heading', 'text', 'How it works', '' );
		$f['how_video_show']   = array( 'How it works', 'Show the video', 'true_false', 1, 'The full-width video above the steps. It plays muted when someone scrolls to it; the sound button turns on the music.' );
		$f['how_video']        = array( 'How it works', 'Video file', 'file', 0, 'An MP4 from the Media Library. Leave empty for the built-in how it works video.' );
		$f['how_video_poster'] = array( 'How it works', 'Video cover picture', 'image', 0, 'Shown before the video plays. Leave empty for the built-in one.' );
		$steps          = array(
			1 => array( 'Step 1', 'Start a game', 'Go to {site} on any phone, tablet or laptop and pick a game. No app or account needed.' ),
			2 => array( 'Step 2', 'Add a TV if you like', 'Open {tv} in the TV\'s web browser, use AirPlay or Chromecast, or plug in a laptop. No TV? Just play on your phones.' ),
			3 => array( 'Step 3', 'Everyone joins', 'Players go to {site} on their phone and type the 6-character code, or scan the QR code on the TV.' ),
		);
		foreach ( $steps as $i => $s ) {
			$f[ "step{$i}_label" ] = array( 'How it works', "Step $i small label", 'text', $s[0], 1 === $i ? 'Leave a step\'s title empty to hide it.' : '' );
			$f[ "step{$i}_title" ] = array( 'How it works', "Step $i title", 'text', $s[1], '' );
			$f[ "step{$i}_text" ]  = array( 'How it works', "Step $i text", 'textarea', $s[2], '' );
		}

		// Host.
		$f['host_title']  = array( 'Host section', 'Heading', 'text', 'Ready to play?', '' );
		$f['host_text']   = array( 'Host section', 'Text', 'textarea', 'Start a game in your browser right now. No app, no account. Want an app anyway? The iPhone and Android app is optional. It sends the big game screen to your TV with AirPlay or Chromecast while your phone stays your controller.', '' );
		$f['host_button'] = array( 'Host section', 'Browser button', 'text', 'Start a game in your browser', 'Opens the Pick a game page (/host/).' );
		$f['app_ios_url']     = array( 'Host section', 'App Store link', 'url', self::APP_STORE_URL, 'Shows Apple\'s "Download on the App Store" badge. Empty goes back to the Groupcade app\'s link.' );
		$f['app_android_url'] = array( 'Host section', 'Google Play link', 'url', self::PLAY_STORE_URL, 'Shows Google\'s "Get it on Google Play" badge. Empty goes back to the Groupcade app\'s link.' );
		$f['host_android']    = array( 'Host section', 'Google Play button (while there is no link)', 'text', 'Google Play', '' );
		$f['host_soon']       = array( 'Host section', 'Word added when an app has no link yet', 'text', 'coming soon', '' );
		$f['host_image']  = array( 'Host section', 'Picture', 'image', 0, 'Leave empty for the full logo.' );

		// Footer.
		$f['footer_tv']   = array( 'Footer', 'TV screen link', 'text', 'Open the TV screen', '' );
		$f['footer_note'] = array( 'Footer', 'Copyright line', 'text', '© {year} Groupcade', '{year} becomes this year.' );

		return $f;
	}

	/** Cards and steps that can be hidden by emptying them. */
	public static function optional( $key ) {
		return (bool) preg_match( '/^(hero_card|soon|step)\d_/', $key );
	}

	/**
	 * The saved value. A field never saved gets its default. An emptied field gets its default
	 * too, except optional cards and steps, where empty means "hide it".
	 */
	public static function get( $key ) {
		static $fields = null, $page = null;
		if ( null === $fields ) {
			$fields = self::fields();
			$page   = GC_Home_Fields::page_id();
		}
		$def  = isset( $fields[ $key ] ) ? $fields[ $key ][3] : '';
		$meta = GC_Home_Fields::meta( $key );
		if ( ! $page || ! metadata_exists( 'post', $page, $meta ) ) {
			return $def;
		}
		$v = get_post_meta( $page, $meta, true );
		if ( ( '' === $v || null === $v || false === $v ) && ! self::optional( $key ) ) {
			return $def;
		}
		return $v;
	}

	public static function maybe_render() {
		if ( ! self::enabled() || ! is_front_page() || is_paged() || '' !== (string) get_query_var( 'gc_page' ) ) {
			return;
		}
		// Previews, searches and feeds keep WordPress's own handling.
		if ( is_search() || is_feed() || is_preview() || isset( $_GET['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput -- our own template, values escaped below
		exit;
	}

	private static function short( $url ) {
		return untrailingslashit( preg_replace( '#^https?://(www\.)?#', '', $url ) );
	}

	/** Escaped text with {site}, {tv}, {year} filled in. */
	private static function t( $key, $extra = array() ) {
		$v = esc_html( (string) self::get( $key ) );
		return strtr(
			$v,
			array_merge(
				array(
					'{site}' => esc_html( self::short( home_url( '/' ) ) ),
					'{tv}'   => esc_html( self::short( home_url( '/tv/' ) ) ),
					'{year}' => esc_html( gmdate( 'Y' ) ),
				),
				$extra
			)
		);
	}

	/** Alt text for the built-in link-preview image. */
	const SHARE_ALT = 'Groupcade: party games for the whole group. Everyone plays on their own phone, no app needed.';

	/**
	 * The link-preview (Open Graph) image: array( url, width, height, alt ). The picture chosen on
	 * Pages > Home ("Link-preview image"), else the built-in one. The built-in URL carries the plugin
	 * version, so Facebook, iMessage and the rest fetch it again after an update.
	 */
	public static function share_image() {
		$id = (int) self::get( 'share_image' );
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
				return array( $src[0], (int) $src[1], (int) $src[2], '' !== $alt ? $alt : self::SHARE_ALT );
			}
		}
		return array( add_query_arg( 'v', GC_VERSION, plugins_url( 'assets/brand/og-image-1200x630.png', GC_FILE ) ), 1200, 630, self::SHARE_ALT );
	}

	/**
	 * Link-preview tags for a page that isn't built from home.html (the game pages).
	 *
	 * @param string $title Plain text.
	 * @param string $desc  Plain text. Empty uses the home page's description.
	 * @param string $url   The page's address.
	 */
	public static function share_tags( $title, $desc, $url ) {
		$img  = self::share_image();
		$desc = '' !== $desc ? $desc : (string) self::get( 'meta_description' );
		$tags = array(
			array( 'property', 'og:site_name', 'Groupcade' ),
			array( 'property', 'og:type', 'website' ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:description', $desc ),
			array( 'property', 'og:url', $url ),
			array( 'property', 'og:image', $img[0] ),
			array( 'property', 'og:image:width', (string) $img[1] ),
			array( 'property', 'og:image:height', (string) $img[2] ),
			array( 'property', 'og:image:alt', $img[3] ),
			array( 'name', 'description', $desc ),
			array( 'name', 'twitter:card', 'summary_large_image' ),
			array( 'name', 'twitter:title', $title ),
			array( 'name', 'twitter:description', $desc ),
			array( 'name', 'twitter:image', $img[0] ),
			array( 'name', 'twitter:image:alt', $img[3] ),
		);
		$h = '';
		foreach ( $tags as $t ) {
			$h .= '<meta ' . $t[0] . '="' . esc_attr( $t[1] ) . '" content="' . ( 'og:url' === $t[1] || 'og:image' === $t[1] || 'twitter:image' === $t[1] ? esc_url( $t[2] ) : esc_attr( $t[2] ) ) . '">' . "\n";
		}
		return $h;
	}

	/** Attachment URL, or the plugin's built-in picture. */
	private static function img( $key, $fallback ) {
		$id = (int) self::get( $key );
		if ( $id ) {
			$u = wp_get_attachment_image_url( $id, 'full' );
			if ( $u ) {
				return $u;
			}
		}
		return plugins_url( 'assets/brand/' . $fallback, GC_FILE );
	}

	private static function alt( $key, $fallback ) {
		$id = (int) self::get( $key );
		if ( $id ) {
			return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}
		return $fallback;
	}

	public static function html() {
		return strtr( self::template(), self::map() );
	}

	/** The home page's layout from assets/home.html. */
	private static function template() {
		return (string) file_get_contents( GC_DIR . 'assets/home.html' ); // phpcs:ignore
	}

	/** The host's address: the "Pick a game" page, where every game has its own Host button. */
	public static function host_url() {
		return home_url( '/host/' );
	}

	/**
	 * groupcade.com/host/: the "Pick a game" page that the Host buttons open. Same look, top bar and
	 * footer as the home page, with the game cards (each with its "Host <game>" button) in between.
	 */
	public static function host_html() {
		$main = '<main><section class="games pickpage"><div class="wrap">'
			. '<h1>' . self::t( 'pick_title' ) . '</h1><p class="pickintro">' . self::t( 'pick_text' ) . '</p>'
			. '<div class="shelf">' . self::shelf() . '</div>'
			. ( '' === trim( (string) self::get( 'pick_app' ) ) ? ''
				: '<div class="pickapps"><p>' . self::t( 'pick_app' ) . '</p><div class="apps">' . self::apps( false ) . '</div></div>' )
			. '<p class="pickjoin">' . self::t( 'pick_join' ) . ' <a href="' . esc_url( home_url( '/' ) ) . '">' . self::t( 'pick_join_link' ) . '</a></p>'
			. '</div></section>'
			// "Host a stream game now" (My Account) opens /host/?stream=1: carry that to the game page,
			// where the room starts in streamer mode (assets/stream.html).
			. '<script>(function(){if(!/[?&]stream=1(&|$)/.test(location.search))return;'
			. 'var h=document.querySelector(".pickpage h1");if(h)h.textContent="Pick a game to stream";'
			. 'document.querySelectorAll(".shelf a[href]").forEach(function(a){if(a.host===location.host&&a.href.indexOf("stream=1")<0)a.href+=(a.href.indexOf("?")<0?"?":"&")+"stream=1";});})();</script>'
			// "Switch game" on a host's end screen opens /host/?switch=CODE: carry it to the game page,
			// which switches that room to the picked game instead of making a new room.
			. '<script>(function(){var m=/[?&]switch=([A-Za-z0-9]{6})(&|$)/.exec(location.search);if(!m)return;var c=m[1].toUpperCase();'
			. 'var h=document.querySelector(".pickpage h1");if(h)h.textContent="Pick the next game";'
			. 'var p=document.querySelector(".pickpage .pickintro");if(p)p.textContent="Everyone in room "+c+" stays in with the same code.";'
			. 'document.querySelectorAll(".pickpage .pickapps,.pickpage .pickjoin").forEach(function(e){e.style.display="none";});'
			. 'document.querySelectorAll(".shelf a[href]").forEach(function(a){if(a.host===location.host)a.href+=(a.href.indexOf("?")<0?"?":"&")+"switch="+c;});})();</script>';
		return self::shell_html( (string) self::get( 'pick_title' ), $main, '', self::host_url(), true );
	}

	/**
	 * Another page in the home page's look: its top bar and footer around $main (which starts with
	 * <main> and leaves it open; the footer closes it). Used by /host/ and the Privacy, Terms and
	 * Support pages.
	 *
	 * @param string $title Plain text; " · Groupcade" is added.
	 * @param string $main  HTML.
	 * @param string $desc  Plain text for search and link previews. Empty keeps the home page's.
	 * @param string $url   The page's address.
	 * @param bool   $host  Mark the Host button as the current page.
	 */
	public static function shell_html( $title, $main, $desc = '', $url = '', $host = false ) {
		$tpl  = self::template();
		$head = strstr( $tpl, '<main>', true );
		$foot = strstr( $tpl, '</main>' );
		if ( false === $head || false === $foot ) {
			return self::html();
		}
		$head = str_replace( '<title>{{META_TITLE}}</title>', '<title>{{PAGE_TITLE}}</title>', $head );
		$head = str_replace( 'content="{{META_TITLE}}"', 'content="{{PAGE_TITLE}}"', $head );
		// Top bar links point at the home page's sections.
		$head = preg_replace( '/href="#(games|how)"/', 'href="{{SITE}}#$1"', $head );
		if ( $host ) {
			$head = str_replace( 'class="cta" href="{{HOST_URL}}"', 'class="cta" href="{{HOST_URL}}" aria-current="page"', $head );
		}
		$map                   = self::map();
		$map['{{PAGE_TITLE}}'] = esc_html( $title ) . ' · Groupcade';
		$map['{{PAGE_URL}}']   = esc_url( $url ? $url : home_url( '/' ) );
		if ( '' !== $desc ) {
			$map['{{META_DESC}}'] = esc_attr( $desc );
		}
		// $main is already-built HTML: put it in after the placeholders are filled, so nothing in it
		// that looks like {{THIS}} gets replaced.
		return strtr( $head, $map ) . $main . strtr( $foot, $map );
	}

	private static function map() {
		$site = home_url( '/' );
		$tv   = home_url( '/tv/' );
		$host = self::host_url();

		// Headline: *word* -> highlight.
		$title = self::t( 'hero_title' );
		$title = preg_replace( '/\*([^*]+)\*/', '<mark>$1</mark>', $title );

		$share = self::share_image();

		$map = array(
			'{{META_TITLE}}'   => self::t( 'meta_title' ),
			'{{META_DESC}}'    => esc_attr( self::get( 'meta_description' ) ),
			'{{SHARE_IMG}}'    => esc_url( $share[0] ),
			'{{SHARE_W}}'      => (string) (int) $share[1],
			'{{SHARE_H}}'      => (string) (int) $share[2],
			'{{SHARE_ALT}}'    => esc_attr( $share[3] ),
			'{{FAVICON}}'      => esc_url( plugins_url( 'assets/brand/favicon.svg', GC_FILE ) ),
			'{{FAVICON_PNG}}'  => esc_url( plugins_url( 'assets/brand/favicon-48.png', GC_FILE ) ),
			'{{TOUCH_ICON}}'   => esc_url( plugins_url( 'assets/brand/apple-touch-icon-180.png', GC_FILE ) ),
			'{{LOGO_H}}'       => esc_url( plugins_url( 'assets/brand/groupcade-horizontal.svg', GC_FILE ) ),
			'{{LOGO_H_DARK}}'  => esc_url( plugins_url( 'assets/brand/groupcade-horizontal-dark.svg', GC_FILE ) ),
			'{{SITE}}'         => esc_url( $site ),
			'{{TV_URL}}'       => esc_url( $tv ),
			'{{HOST_URL}}'     => esc_url( $host ),
			'{{ACCOUNT_URL}}'  => esc_url( home_url( '/account/' ) ),
			'{{JOIN_ACTION}}'  => esc_url( home_url( '/join/' ) ),
			'{{NAV_GAMES}}'    => self::t( 'nav_games' ),
			'{{NAV_HOW}}'      => self::t( 'nav_how' ),
			'{{NAV_HOST}}'     => self::t( 'nav_host' ),
			'{{HERO_TITLE}}'   => $title,
			'{{HERO_TEXT}}'    => self::t( 'hero_text' ),
			'{{JOIN_HINT}}'    => esc_attr( self::get( 'join_placeholder' ) ),
			'{{JOIN_BUTTON}}'  => self::t( 'join_button' ),
			'{{HOST_PROMPT}}'  => self::t( 'host_prompt' ),
			'{{HOST_PROMPT_LINK}}' => self::t( 'host_prompt_link' ),
			'{{HERO_IMG}}'     => esc_url( self::img( 'hero_image', 'groupcade-mascots.svg' ) ),
			'{{HERO_ALT}}'     => esc_attr( self::alt( 'hero_image', 'The Groupcade TV and three phone friends cheering' ) ),
			'{{HERO_CARDS}}'   => self::hero_cards(),
			'{{GAMES_TITLE}}'  => self::t( 'games_title' ),
			'{{GAMES}}'        => self::shelf(),
			'{{HOW_TITLE}}'    => self::t( 'how_title' ),
			'{{HOW_VIDEO}}'    => self::how_video(),
			'{{STEPS}}'        => self::steps(),
			'{{HOST_TITLE}}'   => self::t( 'host_title' ),
			'{{HOST_TEXT}}'    => self::t( 'host_text' ),
			'{{HOST_BUTTON}}'  => self::t( 'host_button' ),
			'{{HOST_IMG}}'     => esc_url( self::img( 'host_image', 'groupcade-logo.svg' ) ),
			'{{APPS}}'         => self::apps(),
			'{{FOOTER_TV}}'    => self::t( 'footer_tv' ),
			'{{FOOTER_NOTE}}'  => self::t( 'footer_note' ),
			'{{FOOTER_LINKS}}' => GC_Legal::footer_links(),
			'{{PAGE_URL}}'     => esc_url( $site ),
			'{{HEAD_EXTRA}}'   => GC_Analytics::snippet(),
		);
		return $map;
	}

	private static function hero_cards() {
		$h = '';
		foreach ( array( 1 => 'sun', 2 => 'mint' ) as $i => $cls ) {
			if ( '' === trim( (string) self::get( "hero_card{$i}_title" ) ) ) {
				continue;
			}
			$h .= '<div class="sticker small ' . $cls . '"><p class="st">' . self::t( "hero_card{$i}_title" ) . '</p><p>' . self::t( "hero_card{$i}_text" ) . '</p></div>';
		}
		return $h;
	}

	private static function shelf() {
		$h = '';
		foreach ( GC_Games::all() as $g ) {
			$name = esc_html( $g->name() );
			$url  = esc_url( home_url( '/' . $g->path() . '/' ) );
			$h   .= '<article class="game live">'
				. '<span class="badge green">' . self::t( 'play_badge' ) . '</span>'
				. '<h3><a href="' . $url . '">' . $name . '</a></h3>'
				. '<p>' . self::t( 'game_' . $g->slug() . '_text' ) . '</p>'
				. '<a class="btn indigo" href="' . $url . '">' . self::t( 'play_button', array( '{game}' => $name ) ) . '</a>'
				. '</article>';
		}
		foreach ( array( 1 => 'coral', 2 => 'sun', 3 => 'mint' ) as $i => $cls ) {
			if ( '' === trim( (string) self::get( "soon{$i}_title" ) ) ) {
				continue;
			}
			$h .= '<article class="game ' . $cls . '">'
				. '<span class="badge">' . self::t( 'soon_badge' ) . '</span>'
				. '<h3>' . self::t( "soon{$i}_title" ) . '</h3>'
				. '<p>' . self::t( "soon{$i}_text" ) . '</p>'
				. '</article>';
		}
		return $h;
	}

	/** The full-width how it works video, or nothing when it's switched off. */
	private static function how_video() {
		if ( ! (int) self::get( 'how_video_show' ) ) {
			return '';
		}
		$src = '';
		$id  = (int) self::get( 'how_video' );
		if ( $id ) {
			$src = (string) wp_get_attachment_url( $id );
		}
		if ( '' === $src ) {
			$src = plugins_url( 'assets/video/groupcade-how-it-works.mp4', GC_FILE );
		}
		$poster = (int) self::get( 'how_video_poster' ) ? self::img( 'how_video_poster', '' ) : plugins_url( 'assets/video/groupcade-how-it-works-poster.jpg', GC_FILE );
		return '<div class="howvideo"><video src="' . esc_url( $src ) . '" poster="' . esc_url( $poster ) . '" controls muted loop playsinline preload="metadata" aria-label="' . esc_attr( self::get( 'how_title' ) ) . ' video"></video></div>';
	}

	private static function steps() {
		$h = '';
		foreach ( array( 1 => 'coral', 2 => 'sun', 3 => 'mint' ) as $i => $cls ) {
			if ( '' === trim( (string) self::get( "step{$i}_title" ) ) ) {
				continue;
			}
			$h .= '<div class="step ' . $cls . '"><p class="label">' . self::t( "step{$i}_label" ) . '</p><h3>' . self::t( "step{$i}_title" ) . '</h3><p>' . self::t( "step{$i}_text" ) . '</p></div>';
		}
		return $h;
	}

	/**
	 * A store link: the Home page field, else the link saved at Groupcade > Settings before 1.10.0,
	 * else the field's default.
	 */
	public static function store_url( $store ) {
		$key   = 'ios' === $store ? 'app_ios_url' : 'app_android_url';
		$page  = GC_Home_Fields::page_id();
		$saved = $page ? trim( (string) get_post_meta( $page, GC_Home_Fields::meta( $key ), true ) ) : '';
		if ( '' === $saved ) {
			$saved = trim( (string) get_option( 'ios' === $store ? 'gc_app_ios' : 'gc_app_android', '' ) );
		}
		if ( '' === $saved ) {
			$saved = (string) self::fields()[ $key ][3];
		}
		return $saved;
	}

	/**
	 * The app store buttons. The App Store gets Apple's official badge artwork, unchanged
	 * (assets/brand/app-store-badge.svg, from developer.apple.com), and Google Play gets Google's
	 * (assets/brand/google-play-badge.png, from play.google.com/intl/en_us/badges). A store with no
	 * link shows a plain "coming soon" button.
	 *
	 * @param bool $soon Show the "coming soon" button for a store with no link.
	 */
	private static function apps( $soon = true ) {
		$h   = '';
		$ios = self::store_url( 'ios' );
		if ( '' !== $ios ) {
			$h .= '<a class="store-badge" href="' . esc_url( $ios ) . '">'
				. '<img src="' . esc_url( plugins_url( 'assets/brand/app-store-badge.svg', GC_FILE ) ) . '" alt="Download on the App Store" width="144" height="48">'
				. '</a>';
		}
		$android = self::store_url( 'android' );
		if ( '' !== $android ) {
			$h .= '<a class="store-badge play" href="' . esc_url( $android ) . '">'
				. '<img src="' . esc_url( plugins_url( 'assets/brand/google-play-badge.png', GC_FILE ) ) . '" alt="Get it on Google Play" width="184" height="71">'
				. '</a>';
		} elseif ( $soon ) {
			$h .= '<span class="btn white off">' . self::t( 'host_android' ) . ' <small>' . self::t( 'host_soon' ) . '</small></span>';
		}
		return $h;
	}
}
