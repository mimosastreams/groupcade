<?php
/**
 * Plugin Name: Groupcade
 * Plugin URI:  https://groupcade.com/
 * Description: Party games for the big screen. A host makes a room and gets a code, link and QR; players join on their phones and play there, and the TV shows the big screen. Games: Trivia (/trivia/), Phony Baloney (/baloney/), Scribble Squad (/scribble/) and Charades (/charades/). TV view: /tv/. Also serves the site's home page.
 * Version:     1.23.0
 * Author:      Groupcade
 * Requires PHP: 7.4
 * Text Domain: groupcade
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GC_VERSION', '1.23.0' );
define( 'GC_DB_VERSION', '12' ); // Bump to re-run dbDelta and re-flush rewrite rules.
define( 'GC_DIR', plugin_dir_path( __FILE__ ) );
define( 'GC_FILE', __FILE__ );

// Core: rooms, players, chat, limits, REST, pages. Nothing here knows the rules of a game.
require_once GC_DIR . 'includes/class-gc-game.php';
require_once GC_DIR . 'includes/class-gc-games.php';
require_once GC_DIR . 'includes/class-gc-db.php';
require_once GC_DIR . 'includes/class-gc-filter.php';
require_once GC_DIR . 'includes/class-gc-limits.php';
require_once GC_DIR . 'includes/class-gc-room.php';
require_once GC_DIR . 'includes/class-gc-health.php';
require_once GC_DIR . 'includes/class-gc-chat.php';
require_once GC_DIR . 'includes/class-gc-rest.php';
require_once GC_DIR . 'includes/class-gc-fast.php';
require_once GC_DIR . 'includes/class-gc-jwt.php';
require_once GC_DIR . 'includes/class-gc-accounts.php';
require_once GC_DIR . 'includes/class-gc-auth.php';
require_once GC_DIR . 'includes/class-gc-mail.php';
require_once GC_DIR . 'includes/class-gc-packs.php';
require_once GC_DIR . 'includes/class-gc-results.php';
require_once GC_DIR . 'includes/class-gc-account-rest.php';
require_once GC_DIR . 'includes/class-gc-account-page.php';
require_once GC_DIR . 'includes/class-gc-page.php';
require_once GC_DIR . 'includes/class-gc-stream.php';
require_once GC_DIR . 'includes/class-gc-home.php';
require_once GC_DIR . 'includes/class-gc-home-fields.php';
require_once GC_DIR . 'includes/class-gc-legal.php';
require_once GC_DIR . 'includes/class-gc-analytics.php';

// Games. Each game lives in games/<slug>/ and registers itself. See docs/ADDING-A-GAME.md.
require_once GC_DIR . 'games/trivia/trivia.php';
require_once GC_DIR . 'games/baloney/baloney.php';
require_once GC_DIR . 'games/scribble/scribble.php';
require_once GC_DIR . 'games/charades/charades.php'; // After Scribble Squad: it uses its spelling checks.

// Phones' room checks: answer them now, before the theme and the rest of WordPress load.
GC_Fast::maybe_serve();

register_activation_hook( __FILE__, array( 'GC_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GC_DB', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'GC_Fast', 'remove_loader' ) );
add_action(
	'init',
	function () {
		// Refresh the mu-plugin loader once per plugin version (plugin updates skip the activation hook).
		if ( get_option( 'gc_fast_loader' ) !== GC_VERSION ) {
			GC_Fast::install_loader();
			update_option( 'gc_fast_loader', GC_VERSION, false );
		}
	}
);

add_action( 'init', array( 'GC_DB', 'maybe_upgrade' ), 20 ); // After rewrite rules are registered.
add_action( 'init', array( 'GC_Accounts', 'wp_bridge' ), 30 ); // WordPress sign-in counts as a Groupcade sign-in.
add_action( 'rest_api_init', array( 'GC_Rest', 'routes' ) );
add_action( 'rest_api_init', array( 'GC_Account_Rest', 'routes' ) );
add_action( 'rest_api_init', array( 'GC_Stream', 'routes' ) );
add_action( 'rest_api_init', array( 'GC_Health', 'routes' ) );
add_action( 'gc_cleanup', array( 'GC_DB', 'cleanup' ) );
GC_Page::init();
GC_Account_Page::init();
GC_Home::init();
GC_Home_Fields::init();
GC_Legal::init();

if ( is_admin() ) {
	require_once GC_DIR . 'includes/class-gc-admin.php';
	GC_Admin::init();
}

// Don't show the site's usernames to visitors: the REST user list and author pages (?author=1).
add_filter(
	'rest_endpoints',
	function ( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}
);
add_action(
	'template_redirect',
	function () {
		if ( is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	},
	0
);
add_filter(
	'wp_sitemaps_add_provider',
	function ( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	},
	10,
	2
);
