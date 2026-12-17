<?php
/**
 * «Translate without changing addresses»: the language is changed on the page, by a script.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * 17/12/2026 (Federico: «uno snippet JavaScript autoinstallante con il selettore lingua… che cambia la lingua via
 * JavaScript», a fallback, also for one page only). Some sites cannot serve /it/…: a server rule or a firewall
 * answers those addresses itself, or the permalinks are plain. Until now the plugin was simply «not working» there.
 *
 * How it works:
 *  - the visitor stays on the address of the page; the switcher does not leave it;
 *  - the script asks this site for the same address with ?trr-view=xx. That request goes through the usual
 *    translation of the page (same sentences, same engines, same memory: a sentence already translated is never
 *    translated again), and the script copies the texts onto the page the visitor is looking at;
 *  - the choice is remembered in the visitor's browser only (localStorage): no cookie, nothing on the server;
 *  - ?trr-view=xx is never an address for search engines: noindex, and the canonical stays the page's own.
 *
 * Two ways to use it (setting «inplace»):
 *  - 'site':  every page. The languages have no address, so search engines index the original language only.
 *             The screen says so.
 *  - 'pages': only the pages listed. The rest of the site keeps its /it/ addresses; /it/listed-page/ sends the
 *             visitor to /listed-page/ with the language already chosen. For a page the usual translation breaks.
 *
 * Off by default.
 */
final class InPlace {

	const PARAM  = 'trr-view';
	const HANDLE = 'trrocket-in-place';

	/** @var string|null */
	private static $view = null;

	/**
	 * The setting, cleaned.
	 *
	 * @return array{mode:string,pages:string[]}
	 */
	public static function settings(): array {
		$s    = Settings::get();
		$i    = isset( $s['inplace'] ) && is_array( $s['inplace'] ) ? $s['inplace'] : array();
		$mode = isset( $i['mode'] ) && in_array( $i['mode'], array( 'site', 'pages' ), true ) ? $i['mode'] : 'off';
		$out  = array();
		foreach ( (array) ( $i['pages'] ?? array() ) as $p ) {
			$p = self::norm( (string) $p );
			if ( '' !== $p ) {
				$out[ $p ] = true;
			}
		}
		if ( 'pages' === $mode && empty( $out ) ) {
			$mode = 'off';
		}
		return array(
			'mode'  => $mode,
			'pages' => array_keys( $out ),
		);
	}

	public static function mode(): string {
		return self::settings()['mode'];
	}

	/** A path as it is compared: lower case, one slash at each end, no query. */
	public static function norm( string $path ): string {
		$path = trim( (string) preg_replace( '/[?#].*$/', '', trim( $path ) ) );
		if ( '' === $path ) {
			return '';
		}
		if ( preg_match( '#^https?://[^/]+(/.*)?$#i', $path, $m ) ) {
			$path = isset( $m[1] ) ? $m[1] : '/';
		}
		$path = '/' . trim( rawurldecode( $path ), '/' ) . '/';
		$path = '//' === $path ? '/' : $path;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
	}

	/** Is this path (no language prefix, relative to the site) translated on the page? */
	public static function covers( string $path ): bool {
		$s = self::settings();
		if ( 'site' === $s['mode'] ) {
			return true;
		}
		return 'pages' === $s['mode'] && in_array( self::norm( $path ), $s['pages'], true );
	}

	/**
	 * The language a script asked this page in (?trr-view=xx), or ''. Read by the router before anything else,
	 * so it cannot use the router.
	 */
	public static function view_language(): string {
		if ( null !== self::$view ) {
			return self::$view;
		}
		self::$view = '';
		if ( is_admin() || empty( $_GET[ self::PARAM ] ) || 'off' === self::mode() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public, read-only choice of language.
			return '';
		}
		$lang = strtolower( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$s    = Settings::get();
		$on   = array_diff(
			array_map( 'strtolower', (array) ( $s['target_languages'] ?? array() ) ),
			array_map( 'strtolower', (array) ( $s['offline_languages'] ?? array() ) )
		);
		if ( preg_match( '/^[a-z]{2}(?:-[a-z]{2})?$/', $lang ) && in_array( $lang, $on, true ) ) {
			self::$view = $lang;
		}
		return self::$view;
	}

	public function boot(): void {
		if ( is_admin() || 'off' === self::mode() ) {
			return;
		}
		if ( '' !== self::view_language() ) {
			// The answer to the script: never an address of its own.
			add_action( 'send_headers', array( $this, 'view_headers' ) );
			add_action( 'wp_head', array( $this, 'view_mark' ), 1 );
			add_filter( 'wp_robots', array( $this, 'view_robots' ), 999 );
			return;
		}
		add_action( 'template_redirect', array( $this, 'send_to_plain_address' ), 0 );
		add_action( 'wp_head', array( $this, 'early' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 30 );
	}

	public function view_headers(): void {
		if ( headers_sent() ) {
			return;
		}
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'X-TRR-View: ' . self::view_language(), true );
	}

	/** The script checks this mark: a cache that ignores the query would hand it the original page. */
	public function view_mark(): void {
		echo '<meta name="trr-view" content="' . esc_attr( self::view_language() ) . '" />' . "\n";
	}

	/**
	 * @param array<string,mixed> $robots Directives.
	 * @return array<string,mixed>
	 */
	public function view_robots( $robots ) {
		$robots            = is_array( $robots ) ? $robots : array();
		$robots['noindex'] = true;
		unset( $robots['index'] );
		return $robots;
	}

	/**
	 * «Only these pages»: /it/listed-page/ is the plain address with the language already chosen.
	 */
	public function send_to_plain_address(): void {
		if ( 'pages' !== self::mode() ) {
			return;
		}
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		if ( $router->is_default( $lang ) || ! self::covers( $router->current_clean_path() ) ) {
			return;
		}
		if ( ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) || is_preview() || is_404() ) {
			return;
		}
		$url = $router->url_for_language( $router->default_language() );
		nocache_headers();
		// «a redirect keeps the language of the address it started from»: not this one, it leaves it on purpose
		remove_filter( 'wp_redirect', array( $router, 'keep_language_on_redirect' ), 0 );
		wp_safe_redirect( $url . '#' . self::PARAM . '=' . rawurlencode( $lang ), 302, 'TranslateRocket' );
		exit;
	}

	/** Does the page being shown take the script? */
	private function here(): bool {
		$router = Plugin::instance()->router();
		if ( ! $router->is_default( $router->current_language() ) ) {
			return false; // a page with its own address is translated on the server
		}
		if ( is_feed() || is_preview() || is_customize_preview() || Preview::hidden() ) {
			return false;
		}
		return self::covers( $router->current_clean_path() ) && ! empty( $router->public_languages() );
	}

	/**
	 * Before the page is painted: a visitor who already chose a language does not see the original flash by.
	 * The page comes back by itself after 3 seconds whatever happens.
	 */
	public function early(): void {
		if ( ! $this->here() ) {
			return;
		}
		$site = 'site' === self::mode() ? '1' : '0';
		echo '<script id="trr-in-place-early">( function () { try { var m = /#' . esc_js( self::PARAM ) . '=([a-z-]{2,5})/.exec( location.hash ), l = m ? m[1] : null; if ( ! l && ' . $site . ' ) { l = localStorage.getItem( "trrInPlaceLang" ); } if ( ! l ) { try { l = sessionStorage.getItem( "trrInPlace:" + location.pathname ); } catch ( e ) {} } if ( l ) { var d = document.documentElement; d.className += " trr-in-place-wait"; window.trrInPlaceWait = setTimeout( function () { d.className = d.className.replace( " trr-in-place-wait", "" ); }, 3000 ); } } catch ( e ) {} } )();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, the only variables are a constant and a digit.
		echo '<style id="trr-in-place-css">html.trr-in-place-wait body{opacity:0 !important}html.trr-in-place-busy .trrocket-switcher,html.trr-in-place-busy .trrocket-dd-toggle{opacity:.55;pointer-events:none}</style>' . "\n";
	}

	public function assets(): void {
		if ( ! $this->here() ) {
			return;
		}
		$router = Plugin::instance()->router();
		$def    = $router->default_language();
		$langs  = array();
		foreach ( $router->public_languages() as $code ) {
			if ( $router->is_default( $code ) ) {
				continue;
			}
			$langs[ $code ] = array(
				'url'   => $router->url_for_language( $code ),
				'home'  => $router->home_for_language( $code ),
				'label' => Languages::label( $code ),
				'dir'   => Languages::is_rtl( $code ) ? 'rtl' : 'ltr',
			);
		}
		if ( empty( $langs ) ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, TRROCKET_URL . 'assets/js/in-place.js', array(), Plugin::asset_ver( 'assets/js/in-place.js' ), true );
		wp_localize_script(
			self::HANDLE,
			'TRRocketInPlace',
			array(
				'param' => self::PARAM,
				'mode'  => self::mode(),
				'def'   => $def,
				'self'  => $router->url_for_language( $def ),
				'home'  => $router->home_for_language( $def ),
				'langs' => $langs,
			)
		);
	}
}
