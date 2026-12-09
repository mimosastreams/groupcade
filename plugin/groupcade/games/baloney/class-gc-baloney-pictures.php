<?php
/**
 * Built-in pictures for Phony Baloney prompts (Who's That? photos and Movie Plot posters).
 *
 * - data/pictures.txt lists a Wikimedia Commons file for a prompt (by category and big title), and a
 *   credit line when the license needs one. Every file there is public domain or freely licensed.
 * - A background job downloads a few at a time into the media library and sets each one as its
 *   prompt's picture, unless the prompt already has one (a picture set in the admin always wins).
 *   Each line is done once, so a picture removed in the admin stays removed.
 * - The credit is saved as the picture's caption (Media Library), and games show it under the picture.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GC_Baloney_Pictures {

	const HOOK  = 'gc_baloney_pictures';
	const STATE = 'gc_baloney_pics';
	const BATCH = 6;
	const TRIES = 3;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'gc_cleanup', array( __CLASS__, 'run' ) );
		add_action( 'admin_init', array( __CLASS__, 'kick' ) );
	}

	/** The lines of data/pictures.txt: key => [ cat, title, file, credit ]. */
	public static function lines() {
		$lines = @file( __DIR__ . '/data/pictures.txt', FILE_IGNORE_NEW_LINES ); // phpcs:ignore
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			$f = array_map( 'trim', explode( '|', $line ) );
			if ( count( $f ) < 3 || '' === $f[1] || '' === $f[2] ) {
				continue;
			}
			$out[ $f[0] . '|' . $f[1] . '|' . $f[2] ] = array( $f[0], $f[1], $f[2], isset( $f[3] ) ? $f[3] : '' );
		}
		return $out;
	}

	/** Lines not finished yet. */
	public static function pending() {
		$state = (array) get_option( self::STATE, array() );
		$out   = array();
		foreach ( self::lines() as $key => $row ) {
			$s = isset( $state[ $key ] ) ? $state[ $key ] : 0;
			if ( 'done' !== $s && 'gone' !== $s && (int) $s < self::TRIES ) {
				$out[ $key ] = $row;
			}
		}
		return $out;
	}

	/** Schedule the job soon if there is work and it isn't already scheduled. */
	public static function kick() {
		if ( 'done' !== get_option( GC_Baloney_Prompts::IMPORT ) || wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		if ( get_option( 'gc_baloney_pics_file' ) === md5_file( __DIR__ . '/data/pictures.txt' ) && ! self::pending() ) {
			return;
		}
		wp_schedule_single_event( time() + 5, self::HOOK );
	}

	/** Do one batch, then schedule the next one if more are left. */
	public static function run() {
		if ( 'done' !== get_option( GC_Baloney_Prompts::IMPORT ) ) {
			return;
		}
		$held = (int) get_option( 'gc_baloney_pics_lock', 0 );
		if ( $held && $held > time() - 300 ) {
			return;
		}
		delete_option( 'gc_baloney_pics_lock' );
		if ( ! add_option( 'gc_baloney_pics_lock', time(), '', 'no' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$state = (array) get_option( self::STATE, array() );
		$todo  = self::pending();
		$start = time();
		$n     = 0;
		foreach ( $todo as $key => $row ) {
			if ( $n >= self::BATCH || time() - $start > 40 ) {
				break;
			}
			$got = self::one( $row );
			if ( 'later' === $got ) {
				continue;
			}
			++$n;
			$state[ $key ] = true === $got ? 'done' : ( 'gone' === $got ? 'gone' : 1 + ( isset( $state[ $key ] ) ? (int) $state[ $key ] : 0 ) );
			update_option( self::STATE, $state, false );
		}
		delete_option( 'gc_baloney_pics_lock' );
		if ( self::pending() && $n > 0 ) {
			wp_schedule_single_event( time() + 20, self::HOOK );
		} else {
			update_option( 'gc_baloney_pics_file', md5_file( __DIR__ . '/data/pictures.txt' ), false );
		}
		GC_Baloney_Prompts::flush();
	}

	/**
	 * Picture for one line. Returns true when it is done (or the prompt already had a picture), 'gone'
	 * when no prompt has that title any more, 'later' when its prompt isn't imported yet, false on a
	 * failed download.
	 */
	private static function one( $row ) {
		list( $cat, $title, $file, $credit ) = $row;
		$ids = get_posts(
			array(
				'post_type'   => GC_Baloney_Prompts::TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore
					array( 'key' => 'gc_cat', 'value' => $cat ),
					array( 'key' => 'gc_title', 'value' => $title ),
				),
			)
		);
		if ( ! $ids ) {
			$line = self::file_has( $cat, $title );
			return $line ? 'later' : 'gone';
		}
		$ids = array_values( array_filter( $ids, function ( $id ) {
			return ! has_post_thumbnail( $id );
		} ) );
		if ( ! $ids ) {
			return true;
		}
		$att = self::attachment( $file, $title, $credit, $ids[0] );
		if ( ! $att ) {
			return false;
		}
		foreach ( $ids as $id ) {
			set_post_thumbnail( $id, $att );
		}
		return true;
	}

	/** Whether this prompt is in data/prompts.txt but not imported yet (so it will be soon). */
	private static function file_has( $cat, $title ) {
		$after = (int) get_option( GC_Baloney_Prompts::IMPORT_LINE, GC_Baloney_Prompts::FIRST_FILE_LINES );
		foreach ( GC_Baloney_Prompts::from_file() as $neg => $p ) {
			if ( -$neg > $after && $p['cat'] === $cat && $p['title'] === $title ) {
				return true;
			}
		}
		return false;
	}

	/** The media library item for a Commons file, downloading it the first time. */
	private static function attachment( $file, $title, $credit, $parent ) {
		$have = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_gc_commons', 'meta_value' => $file ) ); // phpcs:ignore
		if ( $have ) {
			return (int) $have[0];
		}
		$url = self::thumb_url( $file );
		if ( ! $url ) {
			return 0;
		}
		add_filter( 'http_request_args', array( __CLASS__, 'agent' ), 10, 2 );
		$tmp = download_url( $url, 60 );
		remove_filter( 'http_request_args', array( __CLASS__, 'agent' ), 10 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		$ext  = strtolower( pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$name = sanitize_title( $title ) . '.' . ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true ) ? $ext : 'jpg' );
		$id   = media_handle_sideload(
			array( 'name' => $name, 'tmp_name' => $tmp ),
			$parent,
			$title,
			array(
				'post_excerpt' => $credit,
				'post_content' => 'From Wikimedia Commons: https://commons.wikimedia.org/wiki/File:' . str_replace( ' ', '_', $file ),
			)
		);
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp ); // phpcs:ignore
			return 0;
		}
		update_post_meta( $id, '_gc_commons', $file );
		update_post_meta( $id, '_wp_attachment_image_alt', $title );
		return (int) $id;
	}

	/** A copy about 960 px wide (or the original when smaller), from the Commons API. */
	private static function thumb_url( $file ) {
		$api = add_query_arg(
			array(
				'action'     => 'query',
				'format'     => 'json',
				'prop'       => 'imageinfo',
				'iiprop'     => 'url',
				'iiurlwidth' => 960,
				'titles'     => 'File:' . $file,
			),
			'https://commons.wikimedia.org/w/api.php'
		);
		add_filter( 'http_request_args', array( __CLASS__, 'agent' ), 10, 2 );
		$r = wp_remote_get( $api, array( 'timeout' => 20 ) );
		remove_filter( 'http_request_args', array( __CLASS__, 'agent' ), 10 );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			return '';
		}
		$j = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['query']['pages'] ) ) {
			return '';
		}
		$page = reset( $j['query']['pages'] );
		if ( empty( $page['imageinfo'][0] ) ) {
			return '';
		}
		$ii  = $page['imageinfo'][0];
		$url = ! empty( $ii['thumburl'] ) ? $ii['thumburl'] : ( isset( $ii['url'] ) ? $ii['url'] : '' );
		return $url ? strtok( $url, '?' ) : '';
	}

	/** Wikimedia asks automated clients to name themselves. */
	public static function agent( $args, $url ) {
		if ( false !== strpos( (string) $url, 'wikimedia.org' ) ) {
			$args['user-agent'] = 'GroupcadeBot/' . ( defined( 'GC_VERSION' ) ? GC_VERSION : '1' ) . ' (' . home_url( '/' ) . ') WordPress';
		}
		return $args;
	}
}
