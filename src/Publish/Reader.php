<?php
/**
 * «Publish when translated»: reading the unpublished page as a visitor will see it.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Publish;

use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * The site asks itself for the page, with no cookies, through an address that carries a random key made for that one
 * request: stored hashed, valid two minutes, burnt at the first use. In that request only, the post counts as
 * published. Nothing of the page travels: the answer is one line that says how it went, so no cache, log or proxy ever
 * holds the unpublished text, and whoever found the address would get that same line. No post, cache entry or option is
 * changed to make the page visible.
 */
class Reader {

	const PARAM = 'trr_wait_read';
	const LIFE  = 120;

	/** @var int Post read by this request (0 = an ordinary request). */
	private static $post = 0;

	/** @var bool The sentences of the previous reading were taken away. */
	private static $cleared = false;

	/** @var bool Sentences were stored. */
	private static $stored = false;

	/** @var bool The page itself was drawn (not a «coming soon» page in its place). */
	private static $seen = false;

	/** @var array{sig:string,mod:string,day:string,door:string} What the post was when the reading began. */
	private static $as_it_was = array(
		'sig'  => '',
		'mod'  => '',
		'day'  => '',
		'door' => '',
	);

	/**
	 * Is this request a reading?
	 */
	public static function active(): bool {
		return self::$post > 0;
	}

	/**
	 * A one-use address that reads a post.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function url( \WP_Post $post ): string {
		$key = wp_generate_password( 32, false );
		update_post_meta( $post->ID, Wait::KEY, hash( 'sha256', $key ) . ':' . ( time() + self::LIFE ) );
		$args = 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array( 'p' => $post->ID );
		if ( ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
			$args['post_type'] = $post->post_type;
		}
		$args[ self::PARAM ] = $post->ID . '.' . $key;
		return add_query_arg( $args, rtrim( (string) get_option( 'home' ), '/' ) . '/' );
	}

	/**
	 * Read a post now, from the server.
	 *
	 * @param \WP_Post $post Post.
	 * @return string '' when it was read, otherwise what happened.
	 */
	public static function read( \WP_Post $post ): string {
		$before = (array) get_post_meta( $post->ID, Wait::READ, true );
		$args   = array(
			'timeout'     => 45,
			'redirection' => 0,
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // the site calling itself, as WordPress does for its cron
			'cookies'     => array(),
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
			'user-agent'  => 'TranslateRocket guest scan',
		);
		if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) { // a staging site behind a password, as WordPress' own Site Health does
			$args['headers']['Authorization'] = 'Basic ' . base64_encode( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) . ':' . wp_unslash( $_SERVER['PHP_AUTH_PW'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.PHP.DiscouragedPHPFunctions
		}
		$r = wp_remote_get( self::url( $post ), $args );
		wp_cache_delete( $post->ID, 'post_meta' );
		$after = (array) get_post_meta( $post->ID, Wait::READ, true );
		if ( ! empty( $after['id'] ) && ( $before['id'] ?? '' ) !== $after['id'] ) {
			return '';
		}
		if ( is_wp_error( $r ) ) {
			return $r->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$said = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( is_array( $said ) && isset( $said['trr_wait'] ) ) {
			return 'unseen' === $said['trr_wait']
				? __( 'your site showed another page in its place (a «coming soon» or maintenance page?)', 'translate-rocket' )
				/* translators: %d: HTTP status code. */
				: sprintf( __( 'no text was found on it (HTTP %d)', 'translate-rocket' ), $code );
		}
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'your server answered HTTP %d', 'translate-rocket' ), $code );
	}

	/**
	 * Early in every request: is this a reading, with a key that is still good?
	 */
	public static function boot(): void {
		if ( empty( $_GET[ self::PARAM ] ) || is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification -- the value is itself a one-use secret.
			return;
		}
		$given = explode( '.', sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ), 2 ); // phpcs:ignore WordPress.Security.NonceVerification
		$id    = (int) $given[0];
		if ( $id <= 0 || empty( $given[1] ) || ! self::burn( $id, $given[1] ) ) {
			return;
		}
		self::$post = $id;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		ob_start( array( __CLASS__, 'answer' ) );
		// A visitor, whoever asks (the editor's own browser may have to, when the server cannot call itself).
		add_filter( 'determine_current_user', '__return_zero', PHP_INT_MAX );
		// In this process, and only for this post, «published». The post object is left alone: it could end up in a
		// persistent object cache.
		add_filter(
			'get_post_status',
			static function ( $status, $post = null ) use ( $id ) {
				return $post instanceof \WP_Post && $id === (int) $post->ID ? 'publish' : $status;
			},
			PHP_INT_MAX,
			2
		);
		add_filter(
			'woocommerce_product_get_status', // «Add to cart» is drawn only for a published product
			static function ( $status, $product = null ) use ( $id ) {
				return is_object( $product ) && method_exists( $product, 'get_id' ) && $id === (int) $product->get_id() ? 'publish' : $status;
			},
			PHP_INT_MAX,
			2
		);
		add_filter( 'redirect_canonical', '__return_false', PHP_INT_MAX );
		// A page behind a password: its text must be translated too, and so must the form that asks for it.
		add_filter(
			'post_password_required',
			static function ( $required, $post = null ) use ( $id ) {
				return $post instanceof \WP_Post && $id === (int) $post->ID ? false : $required;
			},
			PHP_INT_MAX,
			2
		);
		add_action(
			'wp_footer',
			static function () use ( $id ) {
				$post = get_post( $id );
				if ( $post && '' !== (string) $post->post_password ) {
					echo get_the_password_form( $post ); // phpcs:ignore WordPress.Security.EscapeOutput -- WordPress' own form
				}
				// What the countdown says before the page opens: its sentence, and the title even where the theme hides it.
				$record = $post ? Wait::record( $id ) : null;
				if ( $record && Door::wanted( $record ) ) {
					echo '<h1>' . esc_html( wp_strip_all_tags( (string) $post->post_title ) ) . '</h1><p>' . esc_html( Door::words( $record ) ) . '</p>';
				}
			}
		);
		add_action( 'template_redirect', array( __CLASS__, 'begin' ), PHP_INT_MIN );
		add_filter( 'template_include', array( __CLASS__, 'template' ), PHP_INT_MAX );
		add_filter( 'the_content', array( __CLASS__, 'drawn' ), PHP_INT_MAX );
		add_action(
			'loop_start',
			static function ( $query ) {
				self::$seen = self::$seen || ( $query instanceof \WP_Query && $query->is_main_query() );
			}
		);
	}

	/**
	 * Check the key and burn it, in one go: two requests with the same key cannot both pass.
	 *
	 * @param int    $id  Post.
	 * @param string $key Key given.
	 */
	private static function burn( int $id, string $key ): bool {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $id, Wait::KEY ) ); // phpcs:ignore WordPress.DB -- never from the cache
		if ( ! $row ) {
			return false;
		}
		$p = explode( ':', (string) $row->meta_value );
		if ( ! hash_equals( $p[0], hash( 'sha256', $key ) ) || (int) ( $p[1] ?? 0 ) < time() ) {
			return false;
		}
		$ok = 1 === (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_id = %d", $row->meta_id ) ); // phpcs:ignore WordPress.DB
		wp_cache_delete( $id, 'post_meta' );
		return $ok;
	}

	/**
	 * The page is about to be drawn: note what the post is now.
	 */
	public static function begin(): void {
		if ( is_user_logged_in() ) {
			wp_set_current_user( 0 ); // another plugin had asked who is here before our filter was in place
		}
		$post = get_post( self::$post );
		if ( ! $post || get_queried_object_id() !== self::$post ) {
			return;
		}
		self::$as_it_was = Wait::snapshot( $post );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		// Unpublished text is nobody else's: add-ons that act on freshly read pages (search index, sharing) are not told.
		remove_all_actions( 'trrocket_page_collected' );
	}

	/**
	 * The theme's template is about to run (a maintenance page is a file of its plugin, or never gets here).
	 *
	 * @param string $file Template.
	 */
	public static function template( $file ) {
		if ( '' !== (string) $file && 0 !== strpos( wp_normalize_path( (string) $file ), wp_normalize_path( WP_PLUGIN_DIR ) ) ) {
			self::$seen = true;
		}
		return $file;
	}

	/**
	 * The page's own content was drawn.
	 *
	 * @param mixed $text Text.
	 */
	public static function drawn( $text ) {
		if ( self::$post === (int) get_the_ID() ) {
			self::$seen = true;
		}
		return $text;
	}

	/**
	 * Where this page's sentences are filed (called by Strings::remember_batch while reading).
	 *
	 * @param string $url        Address the engine would use.
	 * @param string $title      Title.
	 * @param bool   $whole_page The whole page has just been read.
	 * @return array{0:string,1:string}
	 */
	public static function file_under( string $url, string $title, bool $whole_page ): array {
		if ( '' === $url || '[' === $url[0] ) {
			return array( $url, $title );
		}
		$key = Ready::key( self::$post );
		if ( ! self::$cleared ) {
			// What was there before is what the page said before: a sentence taken out of the original must not be waited for.
			self::$cleared = true;
			Strings::forget_page( Strings::url_hash( $key ) );
		}
		self::$stored = self::$stored || $whole_page;
		/* translators: %s: title of a page. */
		return array( $key, sprintf( __( '%s (waiting to be published)', 'translate-rocket' ), wp_strip_all_tags( (string) get_the_title( self::$post ) ) ) );
	}

	/**
	 * The only thing this request ever sends back.
	 *
	 * @param string $html  The page, dropped.
	 * @param int    $phase Output phase.
	 */
	public static function answer( $html, $phase = 0 ): string {
		unset( $html );
		if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
			return '';
		}
		$said = ! self::$seen ? 'unseen' : ( self::$stored ? 'read' : 'empty' );
		if ( 'read' === $said && '' !== self::$as_it_was['sig'] ) {
			update_post_meta( self::$post, Wait::READ, self::$as_it_was + array( 'at' => time(), 'id' => wp_generate_password( 12, false ) ) );
		}
		return (string) wp_json_encode( array( 'trr_wait' => $said ) );
	}
}
