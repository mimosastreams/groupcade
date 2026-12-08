<?php
/**
 * Google Analytics 4 on the website, so ads can be measured.
 *
 * Off until a Measurement ID (G-XXXXXXX) is saved in Groupcade > Settings. It loads on the home,
 * Pick a game, Privacy/Terms/Support and game pages in a normal browser, and never on the TV
 * screen, the Chromecast receiver or inside the Groupcade apps (so the apps' privacy labels stay
 * as they are). Google's advertising features (Google signals, ad personalization) are off.
 *
 * Events, besides page views:
 *   host_game  a room was made on the website (param: game)
 *   join_game  a player joined a room (param: game)
 * Mark them as Key events in GA (Admin > Data display > Events) to use them as ad conversions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Analytics {

	/** The saved Measurement ID, or ''. */
	public static function id() {
		$id = strtoupper( trim( (string) get_option( 'gc_ga4', '' ) ) );
		return preg_match( '/^G-[A-Z0-9]{4,16}$/', $id ) ? $id : '';
	}

	public static function sanitize( $v ) {
		$v = strtoupper( trim( (string) $v ) );
		return preg_match( '/^G-[A-Z0-9]{4,16}$/', $v ) ? $v : '';
	}

	/**
	 * The <script> tags for a page's <head>, or '' while there is no ID.
	 *
	 * @param string $game The game's slug on a game page, for the events.
	 */
	public static function snippet( $game = '' ) {
		$id = self::id();
		if ( '' === $id ) {
			return '';
		}
		$cfg = wp_json_encode(
			array(
				'id'   => $id,
				'game' => (string) $game,
			)
		);
		return '<script>(function(c){'
			// Not inside the apps (the WebView sets GROUPCADE_APP), and not on the TV or Cast screens.
			. 'if(window.GROUPCADE_APP||window.ReactNativeWebView||/[?&](tv|cast)=1/.test(location.search)||/^\/tv(\/|$)/.test(location.pathname))return;'
			. 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}window.gtag=gtag;'
			. 'gtag("js",new Date());gtag("config",c.id,{allow_google_signals:false,allow_ad_personalization_signals:false});'
			. 'var s=document.createElement("script");s.async=true;s.src="https://www.googletagmanager.com/gtag/js?id="+encodeURIComponent(c.id);document.head.appendChild(s);'
			// Count games made and players joined from the game pages' own API calls.
			. 'if(c.game&&window.fetch){var f=window.fetch;window.fetch=function(u,o){var p=f.apply(this,arguments);try{'
			. 'var m=String(o&&o.method||"GET").toUpperCase(),url=String(u&&u.url||u),ev="";'
			. 'if(m==="POST"&&/\/groupcade\/v1\/rooms\/?(\?|$)/.test(url))ev="host_game";'
			. 'else if(m==="POST"&&/\/groupcade\/v1\/rooms\/[A-Za-z0-9]+\/join\/?(\?|$)/.test(url))ev="join_game";'
			. 'if(ev)p.then(function(r){if(r&&r.ok)gtag("event",ev,{game:c.game});},function(){});'
			. '}catch(e){}return p;};}'
			. '})(' . $cfg . ');</script>';
	}
}
