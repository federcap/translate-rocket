<?php
/**
 * The address inside a QR code, and where it leads.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Qr;

use TranslateRocket\Copies;
use TranslateRocket\Database;
use TranslateRocket\Exclusions;
use TranslateRocket\Frontend\InPlace;
use TranslateRocket\Frontend\Preview;
use TranslateRocket\NoTranslate;
use TranslateRocket\Plugin;
use TranslateRocket\Settings;
use TranslateRocket\Strings;
use TranslateRocket\UrlBases;

defined( 'ABSPATH' ) || exit;

/**
 * A printed code is read for years, so what is printed never names what can change (24/12/2026):
 *
 *   https://site.com/?p=12&trr-qr=auto   the page 12, in the language of the phone
 *   https://site.com/?p=12&trr-qr=de     the page 12, in German
 *
 * «?p=12» is WordPress' own short address: a new title, slug or translation changes nothing, it works with every
 * permalink setting and without any server rule, no page cache takes it for the home page, and with TranslateRocket
 * switched off WordPress still opens the page, in the original language.
 *
 * The answer is a temporary redirect, different for each phone: never cached, never indexed. It is built from the
 * number of the page only, so it cannot be bent towards another site.
 */
final class Link {

	const PARAM = 'trr-qr';
	const AUTO  = 'auto';

	/**
	 * Codes of browsers and phones that are another code here.
	 */
	const ALIASES = array(
		'iw'    => 'he',
		'in'    => 'id',
		'mo'    => 'ro',
		'nb'    => 'no',
		'nn'    => 'no',
		'fil'   => 'tl',
		'zh-hk' => 'zh-tw',
		'zh-mo' => 'zh-tw',
	);

	/**
	 * Hook into the front end. Before the preview (-1), the visibility rules (0) and WordPress' own ?p= redirect (10).
	 */
	public static function boot(): void {
		if ( ! is_admin() ) {
			add_action( 'template_redirect', array( __CLASS__, 'go' ), -10 );
		}
	}

	/**
	 * The address to put in a code.
	 *
	 * @param int    $post_id Post.
	 * @param string $lang    «auto» or a language code.
	 */
	public static function url( int $post_id, string $lang = self::AUTO ): string {
		return rtrim( (string) get_option( 'home' ), '/' ) . '/?p=' . $post_id . '&' . self::PARAM . '=' . rawurlencode( self::clean( $lang ) );
	}

	/** «auto», or a language of this site; anything else is «auto». */
	public static function clean( string $lang ): string {
		$lang = strtolower( trim( $lang ) );
		return in_array( $lang, Plugin::instance()->router()->active_languages(), true ) ? $lang : self::AUTO;
	}

	/** Can anybody open this page? */
	public static function is_open( int $post_id ): bool {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return false;
		}
		if ( function_exists( 'is_post_publicly_viewable' ) ) {
			return is_post_publicly_viewable( $post );
		}
		return 'publish' === get_post_status( $post ) && is_post_type_viewable( $post->post_type );
	}

	/**
	 * A code was read.
	 */
	public static function go(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public link: it only chooses which page of the site to open.
		if ( ! isset( $_GET[ self::PARAM ], $_GET['p'] ) || ! is_string( $_GET[ self::PARAM ] ) || ! is_string( $_GET['p'] ) ) {
			return;
		}
		$lang = strtolower( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) );
		$id   = absint( $_GET['p'] );
		// phpcs:enable
		$router = Plugin::instance()->router();
		if ( ! $router->is_default( $router->current_language() ) ) {
			return; // /de/?p=12: not one of our codes, WordPress opens it in German by itself
		}
		self::headers();
		if ( ! self::is_open( $id ) ) {
			return; // a draft, a private or a deleted page: WordPress answers as it always does
		}
		$fixed = self::AUTO !== $lang;
		$asked = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';
		$langs = self::languages( $id );
		$to    = $fixed ? ( in_array( $lang, $langs, true ) ? $lang : $langs[0] ) : self::pick( $asked, $langs );
		$url   = self::page( $id, $to );
		if ( '' === $url ) {
			return;
		}
		if ( InPlace::covers( self::path( $id ) ) ) {
			// The languages of this page have no address: the script of the page reads the language from here.
			$url .= $fixed || ! $router->is_default( $to ) ? '#' . InPlace::PARAM . '=' . rawurlencode( $to ) : '';
		} elseif ( $fixed && ! empty( Settings::get()['auto_redirect'] ) ) {
			$url .= '#' . self::PARAM; // «one language» stays that one: the first-visit redirect leaves it alone
		}
		wp_redirect( $url, 302, 'TranslateRocket' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the permalink of a page of this site, from its number; a language may live on a domain of its own.
		exit;
	}

	/**
	 * Nobody keeps this answer: not the browser, not a page cache, not a CDN, not a search engine.
	 */
	private static function headers(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'TranslateRocket: QR code, one answer for each phone' );
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Surrogate-Control: no-store' );
		header( 'Vary: Accept-Language', false );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	/**
	 * The languages this page can really be opened in, the original first: online, not kept out by a rule, and with at
	 * least something of the page translated.
	 *
	 * @return string[]
	 */
	public static function languages( int $post_id ): array {
		$router = Plugin::instance()->router();
		$out    = array( $router->default_language() );
		if ( Preview::hidden() || Preview::enabled() || NoTranslate::path_excluded( self::path( $post_id ) ) ) {
			return $out;
		}
		$try = array();
		foreach ( array_diff( $router->secondary_languages(), $router->offline_languages() ) as $lang ) {
			if ( ! Exclusions::is_excluded( $post_id, $lang ) ) {
				$try[] = $lang;
			}
		}
		$ready = $try ? self::translated( $post_id ) : array();
		foreach ( $try as $lang ) {
			if ( null === $ready || isset( $ready[ $lang ] ) || Copies::is_active( $post_id, $lang ) ) {
				$out[] = $lang;
			}
		}
		/**
		 * The languages a QR code may open a page in, the original first.
		 *
		 * @param string[] $out     Language codes.
		 * @param int      $post_id Post.
		 */
		$f = array_values( array_intersect( (array) apply_filters( 'trrocket_qr_languages', $out, $post_id ), $router->active_languages() ) );
		return array_values( array_unique( array_merge( array( $out[0] ), $f ) ) );
	}

	/**
	 * Languages with at least one sentence of this page translated. Sentences found on other pages too (menu, footer)
	 * do not count, unless the page has no others. Null: the page has not been read yet, nothing is known.
	 *
	 * @return array<string,bool>|null
	 */
	private static function translated( int $post_id ): ?array {
		global $wpdb;
		$oc   = Database::occurrences_table();
		$tt   = Database::translations_table();
		$st   = Database::strings_table();
		$hash = Strings::url_hash( self::path( $post_id ) );
		$all  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT o.string_id FROM {$oc} o INNER JOIN {$st} s ON s.id = o.string_id WHERE o.url_hash = %s AND s.type <> 'image'", $hash ) ) ); // phpcs:ignore WordPress.DB
		if ( ! $all ) {
			return null;
		}
		$in  = implode( ',', $all ); // integers only
		$own = array_map( 'intval', (array) $wpdb->get_col( "SELECT string_id FROM {$oc} WHERE string_id IN ({$in}) GROUP BY string_id HAVING COUNT(DISTINCT url_hash) = 1" ) ); // phpcs:ignore WordPress.DB
		$in  = $own ? implode( ',', $own ) : $in;
		$out = array();
		foreach ( (array) $wpdb->get_col( "SELECT DISTINCT language FROM {$tt} WHERE string_id IN ({$in}) AND status > 0 AND translation IS NOT NULL AND translation <> ''" ) as $l ) { // phpcs:ignore WordPress.DB
			$out[ (string) $l ] = true;
		}
		return $out;
	}

	/**
	 * The best of these languages for a phone, or the first one (the original) when it knows none of them.
	 *
	 * @param string   $header What the phone asks for (Accept-Language).
	 * @param string[] $langs  Languages there are, the original first.
	 */
	public static function pick( string $header, array $langs ): string {
		$want = array();
		foreach ( explode( ',', substr( $header, 0, 1000 ) ) as $i => $part ) {
			if ( ! preg_match( '/^\s*([a-z]{1,8}(?:-[a-z0-9]{1,8})*)\s*(?:;\s*q\s*=\s*([01](?:\.\d{0,3})?))?\s*$/i', $part, $m ) ) {
				continue;
			}
			$q = isset( $m[2] ) ? (float) $m[2] : 1.0;
			if ( $q > 0 ) {
				$want[] = array( -$q, $i, strtolower( $m[1] ) );
			}
		}
		sort( $want ); // the most wanted first; the same weight, in the order of the phone
		foreach ( $want as $w ) {
			$tag  = $w[2];
			$bits = explode( '-', $tag );
			if ( 'zh' === $bits[0] && in_array( 'hant', $bits, true ) ) {
				$tag = 'zh-tw';
			}
			$tag   = self::ALIASES[ $tag ] ?? $tag;
			$base  = explode( '-', $tag )[0];
			$base  = self::ALIASES[ $base ] ?? $base;
			$short = isset( $bits[1] ) && 4 === strlen( $bits[1] ) && isset( $bits[2] ) ? $base . '-' . $bits[2] : $tag; // sr-latn-rs, zh-hans-cn
			foreach ( array( $tag, $short, $base ) as $t ) {
				if ( in_array( $t, $langs, true ) ) {
					return $t;
				}
			}
			foreach ( $langs as $l ) {
				if ( 0 === strpos( $l, $base . '-' ) ) {
					return $l; // a phone in Portuguese, a site in Brazilian Portuguese
				}
			}
		}
		return (string) reset( $langs );
	}

	/** The path of the page in the original language, relative to the site: the name its sentences are filed under. */
	public static function path( int $post_id ): string {
		return Plugin::instance()->router()->canonical_path( $post_id );
	}

	/**
	 * The address of a page in a language, as it is today.
	 */
	public static function page( int $post_id, string $lang ): string {
		$router = Plugin::instance()->router();
		$url    = (string) get_permalink( $post_id );
		$home   = rtrim( (string) get_option( 'home' ), '/' );
		if ( '' === $url || $router->is_default( $lang ) || 0 !== strpos( $url, $home ) || InPlace::covers( self::path( $post_id ) ) ) {
			return $url;
		}
		$bits = explode( '?', substr( $url, strlen( $home ) ), 2 );
		$path = UrlBases::to_translated( $router->swap_hierarchy( '/' . ltrim( $bits[0], '/' ), $post_id, $lang ), $lang );
		return $router->language_base( $lang ) . $path . ( isset( $bits[1] ) ? '?' . $bits[1] : '' );
	}
}
