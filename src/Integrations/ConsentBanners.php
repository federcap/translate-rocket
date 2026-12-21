<?php
/**
 * Cookie banners in the language of the page (1.8.8, 16/10/2026).
 *
 * iubenda, Cookiebot and Usercentrics have their banner and their policies in every language
 * already, written by lawyers: TranslateRocket only tells them which language the page is in,
 * and never sends that legal text to a translation engine.
 *
 * - iubenda, classic snippet (the one its WordPress plugin writes, `"lang":"it"` fixed): the
 *   language becomes the page's; with «iubenda policy per language» filled in, the policy ID
 *   and the policy links too. The new multilingual snippet (`csLangConfiguration`) already
 *   follows <html lang>, which the engine sets: left exactly as it is.
 * - Cookiebot: `data-culture` on its script and on the cookie declaration.
 * - Usercentrics: `data-language` on its loader.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Integrations;

use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Consent banners follow the page language.
 */
class ConsentBanners {

	/**
	 * Hooks for the banners that read the site address themselves (1.8.18).
	 */
	public static function boot(): void {
		add_filter( 'cmplz_cookie_path', array( __CLASS__, 'complianz_cookie_path' ), 5 );
		add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'complianz_document_before' ), 10, 2 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'complianz_document_after' ), 10, 2 );
		add_filter( 'pre_render_block', array( __CLASS__, 'complianz_block_before' ), 99, 2 );
		add_filter( 'render_block', array( __CLASS__, 'complianz_block_after' ), 1, 2 );
	}

	/**
	 * 22/10/2026 (compatibility pass: Complianz 7.5.6, 1M sites): Complianz builds its cookie path from home_url(),
	 * which carries our language prefix on translated pages — consent was stored for /it/ only, and the banner came
	 * back at every change of language. It already uses «/» for Polylang, WPML and TranslatePress; for us it gets the
	 * site's own path (a sub-folder install keeps its folder). Priority 5: the owner's own filter still has the last word.
	 *
	 * @param mixed $path Path Complianz computed.
	 */
	public static function complianz_cookie_path( $path ) {
		if ( '/' === $path ) {
			return $path;
		}
		$home = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );
		return '' === trim( $home, '/' ) ? '/' : trailingslashit( '/' . trim( $home, '/' ) );
	}

	/**
	 * 21/12/2026 (a customer's Polish cookie policy, Complianz 7.5): Complianz keeps its list of services per language, and
	 * has none for a language it was never scanned in, so the translated cookie policy came out without its services. In that
	 * case only, the document is written in the site's language, and translated with the rest of the page.
	 *
	 * @param mixed  $out Output that would replace the shortcode (untouched).
	 * @param string $tag Shortcode name.
	 */
	public static function complianz_document_before( $out, $tag ) {
		if ( false === $out && in_array( $tag, self::COMPLIANZ_TAGS, true ) ) {
			self::complianz_open();
		}
		return $out;
	}

	/**
	 * Back to the language of the page as soon as the document is written.
	 *
	 * @param mixed  $out Shortcode output (untouched).
	 * @param string $tag Shortcode name.
	 */
	public static function complianz_document_after( $out, $tag ) {
		if ( in_array( $tag, self::COMPLIANZ_TAGS, true ) ) {
			self::complianz_close();
		}
		return $out;
	}

	/**
	 * The same for the Complianz block, which does not go through the shortcode.
	 *
	 * @param mixed $pre   Output that would replace the block (untouched).
	 * @param mixed $block Parsed block.
	 */
	public static function complianz_block_before( $pre, $block ) {
		if ( null === $pre && is_array( $block ) && 'complianz/document' === ( $block['blockName'] ?? '' ) ) {
			self::complianz_open();
		}
		return $pre;
	}

	/**
	 * After the Complianz block.
	 *
	 * @param mixed $out   Block output (untouched).
	 * @param mixed $block Parsed block.
	 */
	public static function complianz_block_after( $out, $block ) {
		if ( is_array( $block ) && 'complianz/document' === ( $block['blockName'] ?? '' ) ) {
			self::complianz_close();
		}
		return $out;
	}

	/**
	 * Shortcodes that write Complianz's list of services.
	 */
	const COMPLIANZ_TAGS = array( 'cmplz-document', 'cmplz-cookies' );

	/**
	 * Documents being written, one inside the other: the language of the page comes back after the outer one.
	 *
	 * @var int
	 */
	private static $complianz_depth = 0;

	private static function complianz_open(): void {
		if ( 1 === ++self::$complianz_depth && self::complianz_lacks_language() ) {
			add_filter( 'locale', array( __CLASS__, 'site_locale' ), 99 );
		}
	}

	private static function complianz_close(): void {
		self::$complianz_depth = max( 0, self::$complianz_depth - 1 );
		if ( 0 === self::$complianz_depth ) {
			remove_filter( 'locale', array( __CLASS__, 'site_locale' ), 99 );
		}
	}

	/**
	 * The language WordPress is set to, whatever the page is being written in.
	 */
	public static function site_locale(): string {
		$l = (string) get_option( 'WPLANG' );
		return '' !== $l ? $l : 'en_US';
	}

	/**
	 * Has Complianz services for the site's language and none for the language of this page?
	 */
	private static function complianz_lacks_language(): bool {
		static $lacks = array();
		$lang = trrocket_current_language();
		if ( ! defined( 'cmplz_version' ) && ! defined( 'CMPLZ_VERSION' ) && ! class_exists( 'COMPLIANZ', false ) ) {
			return false;
		}
		if ( '' === $lang || trrocket_default_language() === $lang ) {
			return false;
		}
		if ( ! isset( $lacks[ $lang ] ) ) {
			global $wpdb;
			$page = substr( $lang, 0, 2 );
			$site = substr( self::site_locale(), 0, 2 );
			$old  = $wpdb->suppress_errors( true ); // the table may not be there yet
			$has  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT language FROM {$wpdb->prefix}cmplz_cookies WHERE language IN (%s,%s)", $page, $site ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->suppress_errors( $old );
			$lacks[ $lang ] = in_array( $site, $has, true ) && ! in_array( $page, $has, true );
		}
		return $lacks[ $lang ];
	}

	/**
	 * Our codes that iubenda writes differently.
	 */
	const IUBENDA = array( 'pt-br' => 'pt-BR', 'zh' => 'zh-CN', 'zh-tw' => 'zh-TW', 'es-mx' => 'es', 'fr-ca' => 'fr', 'de-ch' => 'de', 'no' => 'nb' );

	/**
	 * The translated page, with the banners told its language.
	 *
	 * @param string $html Finished HTML of a page in a secondary language.
	 * @param string $lang Its language (our code).
	 */
	public static function adapt( string $html, string $lang ): string {
		/**
		 * Whether the cookie banners (iubenda, Cookiebot, Usercentrics) follow the page language.
		 *
		 * @param bool   $on   Default true.
		 * @param string $lang Language of the page.
		 */
		if ( '' === $lang || ! apply_filters( 'trrocket_consent_banner_language', true, $lang ) ) {
			return $html;
		}
		if ( false !== strpos( $html, '_iub' ) ) {
			$html = self::iubenda( $html, $lang );
		}
		if ( false !== stripos( $html, 'cookiebot' ) || false !== stripos( $html, 'CookieDeclaration' ) ) {
			$html = self::attribute( $html, '/<script\b[^>]*\bid=["\'](?:Cookiebot|CookieDeclaration)["\'][^>]*>/i', 'data-culture', strtoupper( substr( $lang, 0, 2 ) ) );
		}
		if ( false !== strpos( $html, 'usercentrics-cmp' ) ) {
			$html = self::attribute( $html, '/<script\b[^>]*\bid=["\']usercentrics-cmp["\'][^>]*>/i', 'data-language', strtolower( substr( $lang, 0, 2 ) ) );
		}
		return $html;
	}

	/**
	 * iubenda's language code for one of ours.
	 */
	public static function iubenda_lang( string $lang ): string {
		$lang = strtolower( $lang );
		return self::IUBENDA[ $lang ] ?? substr( $lang, 0, 2 );
	}

	/**
	 * The policy ID for each language the owner wrote in the settings («en=12345678»).
	 *
	 * @return array<string,string>
	 */
	public static function policies(): array {
		$out = array();
		foreach ( (array) ( Settings::get()['iubenda_policies'] ?? array() ) as $l => $id ) {
			$id = preg_replace( '/\D/', '', (string) $id );
			if ( '' !== $id ) {
				$out[ strtolower( (string) $l ) ] = $id;
			}
		}
		return $out;
	}

	/**
	 * Clean the «language=ID» lines sent by the settings form.
	 *
	 * @param mixed $text Posted text.
	 * @return array<string,string>
	 */
	public static function clean_policies( $text ): array {
		$out = array();
		foreach ( preg_split( '/[\r\n,;]+/', is_string( $text ) ? $text : '' ) as $riga ) {
			if ( preg_match( '/^\s*([a-z]{2,3}(?:-[a-z]{2,4})?)\s*[=:]\s*(\d{4,})\s*$/i', (string) $riga, $m ) ) {
				$out[ strtolower( $m[1] ) ] = $m[2];
			}
		}
		return $out;
	}

	/**
	 * iubenda: the classic snippet's language, and the policy ID with its links when known.
	 */
	private static function iubenda( string $html, string $lang ): string {
		$pos = strpos( $html, '_iub.csConfiguration' );
		if ( false === $pos ) {
			return $html;
		}
		// The new multilingual snippet chooses by <html lang> on its own.
		if ( false !== strpos( $html, 'csLangConfiguration' ) ) {
			return $html;
		}
		$fine = stripos( $html, '</script>', $pos );
		if ( false === $fine ) {
			return $html;
		}
		$conf     = substr( $html, $pos, $fine - $pos );
		$nuova    = preg_replace( '/(["\']?lang["\']?\s*:\s*)(["\'])[A-Za-z_-]{2,8}\2/', '${1}${2}' . self::iubenda_lang( $lang ) . '${2}', $conf, 1 );
		$politica = self::policies()[ strtolower( $lang ) ] ?? '';
		$vecchia  = '';
		if ( '' !== $politica && preg_match( '/["\']?cookiePolicyId["\']?\s*:\s*["\']?(\d+)/', (string) $nuova, $m ) ) {
			$vecchia = $m[1];
			$nuova   = preg_replace( '/(["\']?cookiePolicyId["\']?\s*:\s*["\']?)\d+/', '${1}' . $politica, (string) $nuova, 1 );
		}
		if ( ! is_string( $nuova ) || $nuova === $conf ) {
			return $html;
		}
		$html = substr( $html, 0, $pos ) . $nuova . substr( $html, $fine );
		// The links to the policy (privacy-policy/<id>, privacy-policy/<id>/cookie-policy) to the language's own.
		if ( '' !== $vecchia && $vecchia !== $politica ) {
			$html = preg_replace( '#(iubenda\.com/(?:[a-z-]+/)?privacy-policy/)' . preg_quote( $vecchia, '#' ) . '\b#', '${1}' . $politica, $html );
		}
		return (string) $html;
	}

	/**
	 * Set (or replace) an attribute on the opening tags matched by $pattern.
	 */
	private static function attribute( string $html, string $pattern, string $name, string $value ): string {
		$out = preg_replace_callback(
			$pattern,
			static function ( $m ) use ( $name, $value ) {
				$tag = $m[0];
				$re  = '/\s' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])[^"\']*\1/i';
				if ( preg_match( $re, $tag ) ) {
					return (string) preg_replace( $re, ' ' . $name . '="' . esc_attr( $value ) . '"', $tag, 1 );
				}
				return substr( $tag, 0, -1 ) . ' ' . $name . '="' . esc_attr( $value ) . '">';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}
}
