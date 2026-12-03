<?php
/**
 * The «Redirection» plugin (John Godley) on a translated site (1.8.65).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Integrations;

use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * 3/12/2026 (a Premium customer: «is TranslateRocket compatible with the Redirection plugin?»; reproduced on a test
 * site with Redirection 5.10). Redirection reads the address after the language was taken off it for WordPress, so:
 *
 * - a rule written with the language — «/it/vecchia/ → /it/stanze/» — never matched (it saw «/vecchia/»);
 * - a rule that leads to the same page in a language — «/contact/ → /it/contact/» — also matched /it/contact/ and sent
 *   it to itself for ever.
 *
 * Rules without a language keep working as before on every language (/old/ → /new/ also sends /it/old/ to /it/new/).
 * Only Redirection's documented filters are used; its table is read to know whether a rule names the language.
 */
class RedirectionPlugin {

	/** Languages named in at least one enabled rule: kept a few minutes, forgotten when a rule is saved or deleted. */
	const KNOWN = 'trrocket_redirection_langs';

	/** @var bool The rule that matched was written with the language of this request. */
	private static $with_language = false;

	public static function boot(): void {
		add_filter( 'redirection_url_source', array( __CLASS__, 'source' ), 20 );
		add_filter( 'redirection_url_target', array( __CLASS__, 'target' ), 20 );
		add_action( 'redirection_redirect_updated', array( __CLASS__, 'forget' ) );
		add_action( 'redirection_redirect_deleted', array( __CLASS__, 'forget' ) );
	}

	public static function forget(): void {
		delete_transient( self::KNOWN );
	}

	/**
	 * The language of this request when it is a secondary one living under a prefix (/it/…), else ''.
	 */
	private static function language(): string {
		$router = Plugin::instance()->router();
		$lang   = (string) $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || $router->has_own_domain( $lang ) || ! in_array( $lang, $router->secondary_languages(), true ) ) {
			return '';
		}
		return $lang;
	}

	/**
	 * The rules that name a language, read from Redirection's table (no error shown if it is not there).
	 *
	 * @param string $lang Language code.
	 * @return array<int,object> Rows with url and regex.
	 */
	private static function rules_naming( string $lang ): array {
		global $wpdb;
		$known = get_transient( self::KNOWN );
		$table = $wpdb->prefix . 'redirection_items';
		$like  = '%/' . $wpdb->esc_like( $lang ) . '/%';
		$show  = $wpdb->suppress_errors( true );
		if ( ! is_array( $known ) ) {
			$known = array();
			foreach ( Plugin::instance()->router()->secondary_languages() as $l ) {
				$n = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = 'enabled' AND url LIKE %s", '%/' . $wpdb->esc_like( (string) $l ) . '/%' ) ); // phpcs:ignore WordPress.DB
				if ( (int) $n > 0 ) {
					$known[] = (string) $l;
				}
			}
			set_transient( self::KNOWN, $known, 5 * MINUTE_IN_SECONDS );
		}
		$rows = array();
		if ( in_array( $lang, $known, true ) ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, regex FROM {$table} WHERE status = 'enabled' AND url LIKE %s LIMIT 500", $like ) ); // phpcs:ignore WordPress.DB
		}
		$wpdb->suppress_errors( $show );
		return $rows;
	}

	/**
	 * Before Redirection looks for a rule: the address as the visitor wrote it, when a rule names its language.
	 *
	 * @param mixed $url The address Redirection is about to match (without the language).
	 * @return mixed
	 */
	public static function source( $url ) {
		self::$with_language = false;
		$lang                = is_string( $url ) ? self::language() : '';
		if ( '' === $lang ) {
			return $url;
		}
		$full = (string) Plugin::instance()->router()->original_request_uri();
		$path = (string) wp_parse_url( 'https://host.invalid/' . ltrim( $full, '/' ), PHP_URL_PATH );
		$mine = strtolower( rawurldecode( untrailingslashit( $path ) ) );
		foreach ( self::rules_naming( $lang ) as $r ) {
			$rule = (string) ( $r->url ?? '' );
			if ( ! empty( $r->regex ) ) {
				$hit = 1 === @preg_match( '@' . str_replace( '@', '\\@', $rule ) . '@i', $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a rule typed by the owner
			} else {
				$hit = strtolower( rawurldecode( untrailingslashit( (string) preg_replace( '/[?#].*$/', '', $rule ) ) ) ) === $mine;
			}
			if ( $hit ) {
				self::$with_language = true;
				return $full;
			}
		}
		return $url;
	}

	/**
	 * After a rule matched. Written with the language: its target is used as typed (no language added in front).
	 * Written without: a target that is the very page being served stops the redirect (false: the page is shown).
	 *
	 * @param mixed $target Target of the rule.
	 * @return mixed
	 */
	public static function target( $target ) {
		if ( ! is_string( $target ) || '' === $target || '' === self::language() ) {
			return $target;
		}
		$router = Plugin::instance()->router();
		if ( self::$with_language ) {
			remove_filter( 'wp_redirect', array( $router, 'keep_language_on_redirect' ), 0 );
			return $target;
		}
		$to = $router->keep_language_on_redirect( $target );
		return false === $router->stop_redirect_to_itself( $to ) ? false : $target;
	}
}
