<?php
/**
 * «301 Redirects» by WebFactory (eps-301-redirects) on a translated site.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Integrations;

use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (compatibility pass, reproduced with 2.85). It compares the address as the visitor wrote it with
 * home_url() + the rule, and on /de/ home_url() already carries /de:
 *
 * - a rule written with the language — «de/alt → /de/neu/» — looked for /de/de/alt and never matched;
 * - a rule that leads to the same page in a language — «contact → /de/contact/» — also matched /de/contact/ and sent it
 *   to itself for ever.
 *
 * Rules without a language work on every language (the Router keeps /de/ on their target). The plugin has no filter: the
 * address it is about to compare, its own global $original_request_uri, is the only thing touched.
 */
class EpsRedirects {

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'prepare' ), 0 ); // The plugin redirects at init 1.
	}

	public static function prepare(): void {
		global $original_request_uri;
		if ( is_admin() || ! is_string( $original_request_uri ) || ! is_callable( array( 'EPS_Redirects', 'get_redirects' ) ) ) {
			return;
		}
		$router = Plugin::instance()->router();
		$lang   = (string) $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || $router->has_own_domain( $lang ) || ! in_array( $lang, $router->secondary_languages(), true ) ) {
			return;
		}
		$home  = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$mine  = self::plain( $original_request_uri );
		$rules = \EPS_Redirects::get_redirects( true );
		foreach ( is_array( $rules ) ? $rules : array() as $rule ) {
			$from = self::plain( $home . '/' . ltrim( html_entity_decode( (string) ( $rule->url_from ?? '' ) ), '/' ) );
			if ( 0 === strpos( $from . '/', $home . '/' . $lang . '/' ) ) {
				if ( $from === $mine ) {
					// What the plugin will build for this rule; its target leaves as the owner wrote it.
					$original_request_uri = $home . '/' . $lang . substr( $from, strlen( $home ) );
					$router->note_redirect();
					return;
				}
				continue;
			}
			if ( $mine === $home . '/' . $lang . substr( $from, strlen( $home ) ) ) {
				$to = (string) ( $rule->url_to ?? '' );
				$to = is_numeric( $to ) ? (string) get_permalink( (int) $to ) : html_entity_decode( $to );
				$to = $router->keep_language_on_redirect( $to );
				if ( false === $router->stop_redirect_to_itself( $to ) ) {
					$original_request_uri = ''; // Already there: no rule matches, the page is shown.
				}
				return;
			}
		}
	}

	/**
	 * An address as the plugin compares it: decoded, lower case, no slash at the end.
	 */
	private static function plain( string $url ): string {
		return strtolower( rtrim( trim( urldecode( $url ) ), '/' ) );
	}
}
