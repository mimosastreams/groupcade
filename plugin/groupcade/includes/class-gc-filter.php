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
}
