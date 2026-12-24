<?php
/**
 * Page caches that name their file when the page is finished, and the translated addresses.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Integrations;

use TranslateRocket\Plugin;

/**
 * 8/12/2026 (compatibility research: ConveyThis 271.7 fixed «with SiteGround Speed Optimizer, the original page could
 * be served in a translated language»; reproduced on the bench with SiteGround Speed Optimizer 7.8.6, collaudo
 * siteground-filecache). Its file cache names the file it writes after $_SERVER['REQUEST_URI'] read when the page is
 * finished (Parser::run → File_Cacher::process → get_current_url, at `shutdown`). TranslateRocket strips the language
 * from that address much earlier so WordPress serves the page: the Italian page of /it/rooftop/ was stored as the
 * copy of /rooftop/, and every visitor of the original page got it in Italian. Its reader, in advanced-cache.php,
 * looks the file up by the address the visitor asked for. Here the address with the language is put back once our
 * own page buffer is closed (Engine::close_buffer, `shutdown` 0) and before WordPress closes SiteGround's (`shutdown` 1).
 *
 * 24/12/2026: SpeedyCache (free, 1.4.4) reads the address in the same moment, and /our-rooms/ answered in Arabic to
 * everybody. No longer for one cache only: whichever closes its buffer after ours finds the visitor's own address.
 */
class PageCacheAddress {

	/**
	 * Hooks: front end only.
	 */
	public static function boot(): void {
		if ( is_admin() ) {
			return;
		}
		// WordPress empties every buffer at `shutdown` 1 (wp_ob_end_flush_all), SiteGround's included: the address has
		// to be back at `shutdown` 0, after Engine::close_buffer (added there at `template_redirect` 1), so it is added
		// after it.
		add_action( 'template_redirect', array( __CLASS__, 'after_engine' ), PHP_INT_MAX );
	}

	/**
	 * Booked once the engine has booked its own close.
	 */
	public static function after_engine(): void {
		add_action( 'shutdown', array( __CLASS__, 'address_back' ), 0 );
	}

	/**
	 * The address as the visitor sent it, for the moment a page cache names its file.
	 */
	public static function address_back(): void {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || \TranslateRocket\Router::is_frontend_ajax() ) {
			return;
		}
		$router = Plugin::instance()->router();
		if ( $router->current_language() === $router->default_language() ) {
			return;
		}
		$original = $router->original_request_uri();
		if ( '' !== $original && $original !== $_SERVER['REQUEST_URI'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared, then the visitor's own address is put back.
			$_SERVER['REQUEST_URI'] = $original;
		}
	}
}
