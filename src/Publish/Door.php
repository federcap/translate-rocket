<?php
/**
 * «Publish when translated», with a countdown: a page that opens at a set time, in every language together.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Publish;

use TranslateRocket\Exclusions;
use TranslateRocket\Frontend\Countdown;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * 24/12/2026. The page is NOT published and then hidden: until its hour it stays the draft it was, so WordPress itself
 * keeps it out of the REST answers, the feeds, the search, the sitemaps and every list, and other plugins with it. At
 * its future address, where WordPress would say «not found», the visitor gets a page made here from three things only:
 * the title, the owner's sentence, the count. Nothing of the content is read while making it, so nothing can escape.
 *
 * The door goes up only when every translation is ready. The opening is decided by the server: every request that
 * reaches WordPress looks at one small autoloaded option and, the hour having come, publishes the page before anything
 * else is done — WP-Cron does the same if it wakes up first, and Wait::publish() lets only one of them do it.
 */
class Door {

	/** Autoloaded: post => array( at, next, path, slug, type ). Empty on nearly every site. */
	const OPTION = 'trrocket_openings';

	/** @var int The post whose door is being shown. */
	private static $post = 0;

	/**
	 * Hooks (from Wait::register).
	 */
	public static function register(): void {
		add_action( 'wp_loaded', array( __CLASS__, 'tick' ), 1 );
		add_action( 'wp', array( __CLASS__, 'knock' ), 1 );
	}

	/**
	 * The doors that are up.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Is the door of a post up?
	 *
	 * @param int $post_id Post.
	 */
	public static function up( int $post_id ): bool {
		return isset( self::all()[ $post_id ] );
	}

	/**
	 * Was a door asked for?
	 *
	 * @param array<string,mixed> $record Wait::record().
	 */
	public static function wanted( array $record ): bool {
		return ! empty( $record['door'] ) && (int) $record['not_before'] > 0;
	}

	/**
	 * What a waiting page says besides its own text: read, and translated, with it.
	 *
	 * @param array<string,mixed>|null $record Wait::record().
	 */
	public static function words( ?array $record ): string {
		return $record && self::wanted( $record ) ? trim( (string) $record['door_text'] ) : '';
	}

	/**
	 * A page shows its date: the one of the opening is written on the draft beforehand, so it is translated in time.
	 *
	 * @param \WP_Post            $post   Post.
	 * @param array<string,mixed> $record Wait::record().
	 * @return bool Changed: the page must be read again.
	 */
	public static function dated( \WP_Post $post, array $record ): bool {
		if ( ! self::wanted( $record ) || $record['not_before'] <= time() || ! Wait::undated( $post, $record ) ) {
			return false;
		}
		$date = (string) wp_date( 'Y-m-d H:i:s', (int) $record['not_before'] );
		if ( substr( $date, 0, 10 ) === substr( (string) $post->post_date, 0, 10 ) ) {
			return false;
		}
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_date' => $date ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB -- the date alone, as WordPress does at every save of a draft
		clean_post_cache( $post->ID );
		return true;
	}

	/**
	 * Everything is translated and the hour is still to come: the door goes up (or is put right, if the address or the
	 * hour changed).
	 *
	 * @param int                 $post_id Post.
	 * @param array<string,mixed> $record  Wait::record().
	 */
	public static function raise( int $post_id, array $record ): void {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! $post || ! self::wanted( $record ) ) {
			return;
		}
		// The address is fixed now: it is the one people will share.
		$slug = wp_unique_post_slug( '' !== (string) $post->post_name ? $post->post_name : sanitize_title( $post->post_title, (string) $post_id ), $post_id, 'publish', $post->post_type, (int) $post->post_parent );
		if ( $slug !== $post->post_name ) {
			$wpdb->update( $wpdb->posts, array( 'post_name' => $slug ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB
			clean_post_cache( $post_id );
		}
		$all = self::all();
		$row = array(
			'at'   => (int) $record['not_before'],
			'next' => (int) $record['not_before'],
			'path' => Wait::final_path( $post_id ),
			'slug' => $slug,
			'type' => $post->post_type,
		);
		if ( ( $all[ $post_id ] ?? array() ) !== $row ) {
			$all[ $post_id ] = $row;
			update_option( self::OPTION, $all, true );
		}
	}

	/**
	 * The wait is over, one way or another.
	 *
	 * @param int $post_id Post.
	 */
	public static function remove( int $post_id ): void {
		$all = self::all();
		if ( isset( $all[ $post_id ] ) ) {
			unset( $all[ $post_id ] );
			update_option( self::OPTION, $all, true );
		}
	}

	/**
	 * Every request that reaches WordPress: has the hour of a page come? Before the page is looked for, so the visitor who
	 * asks for it gets it, whole, at that very request.
	 */
	public static function tick(): void {
		$all = self::all();
		if ( ! $all || Reader::active() || wp_doing_cron() || wp_installing() ) { // WP-Cron has its own way: Worker
			return;
		}
		foreach ( $all as $id => $row ) {
			if ( (int) ( $row['next'] ?? 0 ) > time() ) {
				continue;
			}
			$record = Wait::record( (int) $id );
			$post   = get_post( (int) $id );
			if ( ! $record || ! $post || ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
				self::remove( (int) $id );
				continue;
			}
			$hold = Worker::hold( $record, $post );
			if ( '' === $hold && $record['not_before'] <= time() && Worker::is_ready( $post, $record ) ) {
				Wait::publish( (int) $id, 'complete' ); // false when another request is doing it: the visitor's page asks again
				continue;
			}
			// Not yet: its text was changed at the last minute, or a person must decide. Looked at again soon, not by everybody.
			$all[ $id ]['next'] = max( time() + ( '' === $hold ? 15 : MINUTE_IN_SECONDS ), (int) $record['not_before'] );
			update_option( self::OPTION, $all, true );
			Worker::schedule( time() );
		}
	}

	/**
	 * WordPress has looked for the page. Not found, and it is the address of a door: the door answers.
	 */
	public static function knock(): void {
		if ( is_admin() || is_feed() || is_embed() || is_trackback() || is_robots() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$all = self::all();
		if ( ! $all ) {
			return;
		}
		$look = isset( $_GET['trr_door'] ) ? (int) $_GET['trr_door'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- shows an editor what every visitor sees
		if ( $look && isset( $all[ $look ] ) && current_user_can( 'edit_post', $look ) ) {
			self::$post = $look;
		} elseif ( is_404() ) {
			foreach ( $all as $id => $row ) {
				if ( self::asked_for( (int) $id, (array) $row ) ) {
					self::$post = (int) $id;
					break;
				}
			}
		}
		$record = self::$post ? Wait::record( self::$post ) : null;
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		if ( ! $record || $record['paused'] || ( ! $router->is_default( $lang ) && Exclusions::is_excluded( self::$post, $lang ) ) ) {
			self::$post = 0;
			return;
		}
		self::answer();
	}

	/**
	 * Is this address the one the page will have?
	 *
	 * @param int                 $id  Post.
	 * @param array<string,mixed> $row Its door.
	 */
	private static function asked_for( int $id, array $row ): bool {
		if ( $id === (int) get_query_var( 'p' ) || $id === (int) get_query_var( 'page_id' ) ) {
			return true;
		}
		$path = trim( (string) ( $row['path'] ?? '' ), '/' );
		if ( '' === $path ) {
			return false; // plain permalinks: only by number
		}
		if ( strtolower( trim( Plugin::instance()->router()->current_clean_path(), '/' ) ) === strtolower( $path ) ) {
			return true;
		}
		// By a translated address: the Router has already asked WordPress for the page's own name.
		$page = trim( (string) get_query_var( 'pagename' ), '/' );
		if ( 'page' === $row['type'] ) {
			return '' !== $page && $page === $path;
		}
		$type = get_query_var( 'post_type' );
		return get_query_var( 'name' ) === $row['slug'] && ( $row['type'] === $type || ( 'post' === $row['type'] && ! $type ) );
	}

	/**
	 * This request answers with the door.
	 */
	private static function answer(): void {
		global $wp_query;
		// Whatever WordPress found (nothing, or — for an editor looking — the draft itself) is put away: no theme, no SEO
		// plugin and no add-on can take anything from it.
		$wp_query->init();
		$wp_query->posts          = array();
		$wp_query->queried_object = null;
		$GLOBALS['post']          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		status_header( 200 );
		// Kept by nobody: at the hour the same address must answer with the page.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Accel-Expires: 0' );
		header( 'X-Robots-Tag: noindex', true );
		do_action( 'litespeed_control_set_nocache', 'TranslateRocket: a page that opens at a set time' );

		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		add_filter( 'template_include', array( __CLASS__, 'template' ), PHP_INT_MAX );
		$title = array( __CLASS__, 'title' );
		add_filter( 'pre_get_document_title', $title, PHP_INT_MAX );
		add_filter( 'wp_title', $title, PHP_INT_MAX );
		add_filter(
			'body_class',
			static function ( $classes ) {
				return array_merge( array_diff( (array) $classes, array( 'error404' ) ), array( 'trrocket-door-page' ) );
			}
		);
		add_action( 'wp_enqueue_scripts', array( Countdown::class, 'enqueue' ) );
	}

	/**
	 * Title of the browser's tab.
	 */
	public static function title(): string {
		/** This filter is documented in wp-includes/general-template.php */
		$sep = apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress' own
		return wptexturize( self::name() . ' ' . $sep . ' ' . wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
	}

	/**
	 * Title of the page, as it is written. Not through «the_title»: add-ons put prices and stars there.
	 */
	private static function name(): string {
		$post = get_post( self::$post );
		return $post ? wp_strip_all_tags( (string) $post->post_title ) : '';
	}

	/**
	 * Our template, whatever the theme or a builder had chosen.
	 */
	public static function template(): string {
		return TRROCKET_PATH . 'templates/opening.php';
	}

	/**
	 * What the visitor reads. The Engine translates it with the rest of the page: title and sentence were read, and
	 * translated, together with the page's own text.
	 */
	public static function content(): string {
		$record = Wait::record( self::$post );
		if ( ! $record ) {
			return '';
		}
		$html  = '<main id="main" class="trrocket-door"><h1 class="trrocket-door-title">' . esc_html( self::name() ) . '</h1>'
			. Countdown::render(
				array(
					'date'  => (string) wp_date( 'Y-m-d H:i:s', (int) $record['not_before'] ),
					'text'  => (string) $record['door_text'],
					'style' => (string) $record['door_style'],
					'size'  => 'l',
				),
				time()
			) . '</main>';
		/**
		 * The page shown until a page opens.
		 *
		 * @param string $html    HTML.
		 * @param int    $post_id The page that will open.
		 */
		return (string) apply_filters( 'trrocket_opening_page', $html, self::$post );
	}

	/**
	 * Address of the door for the editor's «see what visitors see».
	 *
	 * @param int $post_id Post.
	 */
	public static function look_url( int $post_id ): string {
		return add_query_arg( 'trr_door', $post_id, self::address( $post_id ) );
	}

	/**
	 * Is this request answering with a door? Its texts belong to the page that waits: they are not filed again.
	 */
	public static function shown(): bool {
		return self::$post > 0;
	}

	/**
	 * The public address the page will have.
	 *
	 * @param int $post_id Post.
	 */
	public static function address( int $post_id ): string {
		$path = (string) ( self::all()[ $post_id ]['path'] ?? '' );
		return '' === trim( $path, '/' ) ? add_query_arg( 'p', $post_id, home_url( '/' ) ) : rtrim( (string) get_option( 'home' ), '/' ) . $path;
	}
}
