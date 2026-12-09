<?php
/**
 * What players can't type: slurs and hate speech. Swearing is fine (Dylan, 2026-12-01).
 *
 * Used for player names, chat, Phony Baloney fakes and Scribble Squad guesses. Text that hits the
 * list is refused (the player is asked for something else); nothing is starred out.
 *
 * Two lists, checked after folding case, accents and look-alike digits (n1gg3r -> nigger):
 * - ANYWHERE: long enough that they never turn up inside a normal word, so they match even run
 *   together or spaced out ("n i g g e r"), and with letters stretched ("niiigger").
 * - WORDS: short ones that sit inside ordinary words (spic/spice, chink/chinks of light,
 *   gook/googol), so they only match as a whole word, plus s / es / ed / ing.
 * Words with an everyday meaning too (Niger, Van Dyke, Maine coon, Hitler as a trivia answer) are
 * left out on purpose; the host can still remove a player.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Filter {

	const ANYWHERE = array(
		'nigger', 'nigga', 'niggah', 'niggaz', 'faggot', 'fagot', 'faggit', 'kyke', 'wetback', 'raghead',
		'towelhead', 'sandnigger', 'porchmonkey', 'junglebunny', 'jigaboo', 'chingchong', 'zipperhead',
		'shemale', 'trannie', 'heilhitler', 'siegheil', 'whitepower', 'gasthejews', 'killalljews',
		'killyourself',
	);

	const WORDS = array(
		'kike', 'chink', 'spic', 'spick', 'gook', 'beaner', 'paki', 'tranny', 'fag', 'dyke', 'coon',
		'retard', 'retarded', 'kys', 'kkk', '1488', 'wop', 'gyppo', 'golliwog', 'pickaninny', 'darkie',
		'negroid', 'chinaman', 'jap', 'japs',
	);

	/** Words in WORDS that also have a common innocent use, so they only count on their own. */
	const ALONE_OK = array( 'dyke', 'coon', 'jap' );

	/** True when the text has a slur or hate phrase in it. */
	public static function blocked( $text ) {
		$t = self::fold( (string) $text );
		if ( '' === $t ) {
			return false;
		}
		// Letters only, so spaced-out or dotted spellings are caught.
		$flat = preg_replace( '/[^a-z]/', '', $t );
		$flat = str_replace( array( 'snigger', 'niggard' ), '', $flat ); // Real words that contain one.
		foreach ( self::ANYWHERE as $w ) {
			if ( preg_match( self::stretchy( $w ), $flat ) ) {
				return true;
			}
		}
		// Whole words.
		$plain = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text ) : strtolower( (string) $text );
		$words = preg_split( '/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY );
		$solo  = 1 === count( $words );
		$words = array_unique( array_merge( $words, preg_split( '/[^a-z0-9]+/', $plain, -1, PREG_SPLIT_NO_EMPTY ) ) ); // Keeps 1488 as digits.
		foreach ( $words as $word ) {
			$one = preg_replace( '/(.)\1+/', '$1', $word ); // spiiic -> spic
			foreach ( self::WORDS as $w ) {
				$re = '(s|es|ed|ing|z)?$/';
				if ( preg_match( '/^' . preg_quote( $w, '/' ) . $re, $word ) || preg_match( '/^' . preg_quote( preg_replace( '/(.)\1+/', '$1', $w ), '/' ) . $re, $one ) ) {
					if ( in_array( $w, self::ALONE_OK, true ) && ! $solo ) {
						continue; // "Van Dyke", "Maine coon": fine in a phrase, refused as a whole name.
					}
					return true;
				}
			}
		}
		return false;
	}

	/** Lowercase, no accents, look-alike digits and symbols turned into letters. */
	private static function fold( $s ) {
		$s = wp_strip_all_tags( $s );
		if ( function_exists( 'remove_accents' ) ) {
			$s = remove_accents( $s );
		}
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s ) : strtolower( $s );
		return strtr( $s, array( '0' => 'o', '1' => 'i', '!' => 'i', '|' => 'i', '3' => 'e', '4' => 'a', '@' => 'a', '5' => 's', '$' => 's', '7' => 't', '9' => 'g', '6' => 'g' ) );
	}

	/** n+i+g+g+e+r+ : each letter may repeat. */
	private static function stretchy( $w ) {
		$out = '';
		foreach ( str_split( $w ) as $c ) {
			$out .= preg_quote( $c, '/' ) . '+';
		}
		return '/' . $out . '/';
	}

	// ------------------------------------------------------------------ Stream-safe

	/**
	 * Swears starred out on the streamer overlay when Stream-safe is on (Dylan, 2026-12-09, on by
	 * default). Phones still show what was typed; this only keeps a stream clear of platform flags.
	 * Stems match the start of a word (fuck -> fucking, fucker); EXACT words only on their own.
	 * Words with an everyday meaning (dick, ass, cock, hell, damn) are left alone so trivia answers
	 * like Moby Dick stay readable.
	 */
	const SWEAR_STEMS = array(
		'fuck', 'fuk', 'fck', 'motherfuck', 'shit', 'bullshit', 'bitch', 'cunt', 'asshole', 'arsehole',
		'bastard', 'whore', 'slut', 'twat', 'wank', 'cocksuck', 'dickhead', 'jackass', 'dumbass',
		'pussies', 'blowjob', 'handjob', 'dildo', 'jizz', 'cum', 'porn', 'piss', 'boner', 'titties',
		'tits', 'nutsack', 'ballsack', 'douche', 'skank', 'milf', 'horny', 'clit', 'penis', 'vagina',
		'anal', 'orgasm', 'hentai', 'nude', 'nudes', 'boobs', 'boobies', 'sex',
	);

	/** Stems that are also the start of normal words (cumin, piston, analyst, sexton...). Whole word only. */
	const SWEAR_EXACT = array( 'cum', 'cums', 'piss', 'pissed', 'pissing', 'anal', 'sex', 'sexy', 'tits', 'nude', 'nudes', 'horny', 'clit', 'porn', 'porno', 'pussy' );

	/** Text with swears starred: "fucking" -> "f******". */
	public static function star( $text ) {
		$text = (string) $text;
		if ( '' === $text || ! preg_match( '/\p{L}/u', $text ) ) {
			return $text;
		}
		return preg_replace_callback(
			'/[\p{L}\p{N}@$!]+/u',
			function ( $m ) {
				$w = $m[0];
				$f = preg_replace( '/[^a-z]/', '', self::fold( $w ) );
				if ( strlen( $f ) < 3 ) {
					return $w;
				}
				$f1  = preg_replace( '/(.)\1+/', '$1', $f ); // fuuuck -> fuck
				$hit = in_array( $f, self::SWEAR_EXACT, true );
				if ( ! $hit ) {
					foreach ( self::SWEAR_STEMS as $s ) {
						if ( in_array( $s, self::SWEAR_EXACT, true ) ) {
							continue;
						}
						if ( 0 === strpos( $f, $s ) || 0 === strpos( $f1, $s ) ) {
							$hit = true;
							break;
						}
					}
				}
				if ( ! $hit ) {
					return $w;
				}
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $w ) : strlen( $w );
				$one = function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 1 ) : substr( $w, 0, 1 );
				return $one . str_repeat( '*', max( 1, $len - 1 ) );
			},
			$text
		);
	}

	/** Keys in a room view that hold ids, links or drawings, never words someone typed. */
	const STAR_SKIP = array( 'code', 'game', 'h', 'img', 'image', 'src', 'url', 'pic', 'art', 'look', 'phase', 'd', 'pts', 'strokes' );

	/** Star every string in a room view (names, fakes, guesses, chat). */
	public static function star_view( $v ) {
		if ( is_string( $v ) ) {
			return self::star( $v );
		}
		if ( ! is_array( $v ) ) {
			return $v;
		}
		foreach ( $v as $k => $x ) {
			if ( is_string( $k ) && in_array( $k, self::STAR_SKIP, true ) ) {
				continue;
			}
			$v[ $k ] = self::star_view( $x );
		}
		return $v;
	}
}
