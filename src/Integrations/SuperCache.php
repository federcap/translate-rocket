<?php
/**
 * WP Super Cache: the translated pages of a post leave its cache with it.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * 12/12/2026 (WP Super Cache 3.1.6 and 3.1.7, read on wordpress.org): when a post is saved WP Super Cache clears that
 * post's page and the site's home page, and nothing under /it/, /de/… — so a visitor of a translated page or of a
 * translated home page could get the old copy until the cache expired. 3.1.6 added WPML support and the filter
 * `wpsc_post_change_home_urls` «so other multilingual plugins can do the same»: we give it the home page (and the posts
 * page) of every language, and on `edit_post` we clear the translated addresses of the post itself with its own
 * `wpsc_delete_url_cache()`. Older versions without the filter get the home pages cleared the same way.
 * Nothing runs unless WP Super Cache is active.
 */
class SuperCache {

	/**
	 * Hook in. Cheap: both callbacks return at once without WP Super Cache.
	 */
	public static function boot(): void {
		add_filter( 'wpsc_post_change_home_urls', array( __CLASS__, 'homes' ), 10, 3 );
		add_action( 'edit_post', array( __CLASS__, 'post' ), 5 ); // WP Super Cache works on edit_post at 0
	}

	/**
	 * The home page and the posts page of every language.
	 *
	 * @param mixed $urls           Absolute URLs WP Super Cache will clear.
	 * @param int   $post_id        The post that changed.
	 * @param int   $page_for_posts The posts page, or 0.
	 * @return mixed
	 */
	public static function homes( $urls, $post_id = 0, $page_for_posts = 0 ) {
		if ( ! is_array( $urls ) ) {
			return $urls;
		}
		$rocket = new WpRocket();
		$home   = trailingslashit( (string) get_option( 'home' ) );
		$out    = $urls;
		foreach ( $urls as $url ) {
			$url = (string) $url;
			$id  = $url === $home ? 0 : (int) $page_for_posts;
			$out = array_merge( $out, self::translated( $rocket, $url, $id ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A post was saved: its translated addresses are cleared too.
	 *
	 * @param int $post_id The post.
	 */
	public static function post( $post_id ): void {
		if ( ! function_exists( 'wpsc_delete_url_cache' ) || wp_is_post_revision( (int) $post_id ) || wp_is_post_autosave( (int) $post_id ) ) {
			return;
		}
		$post = get_post( (int) $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return;
		}
		$rocket = new WpRocket();
		$urls   = self::translated( $rocket, (string) get_permalink( $post ), (int) $post->ID );
		if ( ! function_exists( 'wpsc_post_change_home_urls' ) ) { // before 3.1.6: no filter, the home pages from here
			$urls = array_merge( $urls, self::translated( $rocket, trailingslashit( (string) get_option( 'home' ) ), 0 ) );
		}
		foreach ( array_unique( $urls ) as $url ) {
			wpsc_delete_url_cache( trailingslashit( $url ) );
		}
	}

	/**
	 * The other-language addresses of one URL (the URL itself left out).
	 *
	 * @param WpRocket $rocket  Knows the languages and the translated slugs.
	 * @param string   $url     Default-language URL.
	 * @param int      $post_id Post it belongs to, 0 for a home page.
	 * @return string[]
	 */
	private static function translated( WpRocket $rocket, string $url, int $post_id ): array {
		if ( '' === $url ) {
			return array();
		}
		$post = $post_id ? get_post( $post_id ) : null;
		$all  = $rocket->purge_urls( array( $url ), $post );
		return is_array( $all ) ? array_values( array_diff( $all, array( $url ) ) ) : array();
	}
}
