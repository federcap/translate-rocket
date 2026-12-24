<?php
/**
 * One corrected sentence, a few pages: only their copies go, not the whole site's cache (24/12/2026).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Clears the cached copies of single translated pages.
 */
final class CachePages {

	/** Above so many pages (a menu, a footer) clearing everything is quicker. */
	const MANY = 30;

	/**
	 * The translated pages a sentence is on.
	 *
	 * @param int    $string_id Sentence.
	 * @param string $lang      Language.
	 * @return array<string,string>|null Address => language; null when they are too many or not known: everything goes.
	 */
	public static function of_string( int $string_id, string $lang ): ?array {
		global $wpdb;
		$s = Database::strings_table();
		$o = Database::occurrences_table();
		// The same words can be filed twice (a text and a label): the pages of both show them.
		$paths = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT o.url FROM {$s} me INNER JOIN {$s} st ON st.text_hash = me.text_hash INNER JOIN {$o} o ON o.string_id = st.id WHERE me.id = %d LIMIT %d", $string_id, self::MANY + 1 ) ); // phpcs:ignore WordPress.DB
		if ( ! $paths || count( $paths ) > self::MANY ) {
			return null;
		}
		$router = Plugin::instance()->router();
		$out    = array();
		foreach ( $paths as $p ) {
			$p = (string) $p;
			if ( '' === $p || '/' !== $p[0] ) {
				continue; // the e-mails, the word explanations: no page of their own
			}
			if ( mb_strlen( $p ) >= 191 ) {
				return null; // an address cut to fit the table
			}
			$out[ $router->language_base( $lang ) . $router->translated_link_path( $p, $lang ) ] = $lang;
			if ( Frontend\InPlace::covers( $p ) ) {
				$out[ add_query_arg( Frontend\InPlace::PARAM, $lang, $router->language_base( $router->default_language() ) . $p ) ] = $lang;
			}
		}
		return $out ? $out : null;
	}

	/**
	 * Clear these pages in our cache and in the site's own.
	 *
	 * @param array<string,string> $pages Address => language.
	 * @return bool False when a cache of this site can only be emptied whole: nothing was done, the caller does that.
	 */
	public static function clear( array $pages ): bool {
		if ( ! $pages || self::only_whole() ) {
			return false;
		}
		foreach ( $pages as $url => $lang ) {
			Cache::forget( self::own_key( $url, $lang ), $lang );
		}
		$urls = array_keys( $pages );
		/**
		 * Fires when only some translated pages must be cleared from the caches of the site.
		 *
		 * @param string[] $urls Addresses.
		 */
		do_action( 'trrocket_flush_pages', $urls );
		if ( ! apply_filters( 'trrocket_purge_external_caches', true ) ) {
			return true;
		}
		foreach ( $urls as $url ) {
			do_action( 'litespeed_purge_url', $url );
			do_action( 'cache_enabler_clear_page_cache_by_url', $url );
			foreach ( array( 'w3tc_flush_url', 'wpsc_delete_url_cache', 'sg_cachepress_purge_cache' ) as $fn ) {
				if ( function_exists( $fn ) ) {
					$fn( $url );
				}
			}
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}
		return true;
	}

	/**
	 * The address under which our cache keeps a page: Engine::request_uri(), after the router took the language away.
	 */
	private static function own_key( string $url, string $lang ): string {
		$base = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$path = '/' . ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$path  = (string) preg_replace( '#^/' . preg_quote( $lang, '#' ) . '(?=/|$)#i', '', $path );
		$path  = UrlBases::to_original( '' === $path ? '/' : $path, $lang );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return strtolower( rawurldecode( $base . $path ) ) . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Is there a cache here that we only know how to empty whole? The ones Cache::purge_external() empties and that are
	 * not in clear(), somebody's own purge on our action, and any page cache (WP_CACHE) we do not recognise.
	 */
	private static function only_whole(): bool {
		$whole = defined( 'BREEZE_VERSION' ) || class_exists( 'WpFastestCache' ) || defined( 'WPHB_VERSION' ) || defined( 'JETPACK_BOOST_VERSION' )
			|| class_exists( '\FlyingPress\Purge' ) || class_exists( 'WpeCommon' ) || isset( $GLOBALS['kinsta_cache'] ) || class_exists( 'VarnishPurger' )
			|| function_exists( 'nitropack_sdk_invalidate' ) || isset( $GLOBALS['cloudflareHooks'] ) || function_exists( 'wpo_cache_flush' )
			|| has_action( 'rt_nginx_helper_purge_all' ) || class_exists( '\ArubaSPA\HiSpeedCache\Purger\WpPurger' )
			|| function_exists( 'themify_cache_loaded' ) || class_exists( '\TFCache' ) || has_action( 'trrocket_purge_remote_caches' );
		if ( ! $whole && defined( 'WP_CACHE' ) && WP_CACHE ) {
			$whole = ! ( function_exists( 'rocket_clean_files' ) || defined( 'LSCWP_V' ) || function_exists( 'w3tc_flush_url' )
				|| function_exists( 'wpsc_delete_url_cache' ) || function_exists( 'sg_cachepress_purge_cache' ) || defined( 'CACHE_ENABLER_VERSION' ) );
		}
		if ( ! $whole ) {
			$n = 0;
			foreach ( isset( $GLOBALS['wp_filter']['trrocket_flush_caches'] ) ? $GLOBALS['wp_filter']['trrocket_flush_caches']->callbacks : array() as $list ) {
				$n += count( $list );
			}
			$whole = $n > ( false !== has_action( 'trrocket_flush_caches', array( CacheWarmup::class, 'schedule' ) ) ? 1 : 0 );
		}
		/**
		 * Whether a single corrected sentence empties the whole page cache (true), or only its pages.
		 *
		 * @param bool $whole True when a cache is there that cannot be cleared page by page.
		 */
		return (bool) apply_filters( 'trrocket_flush_whole', $whole );
	}
}
