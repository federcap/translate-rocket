<?php
/**
 * Applies the «Find and replace» rules to the pages.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\BuilderMode;
use TranslateRocket\NoTranslate;
use TranslateRocket\Cache;
use TranslateRocket\PageRules;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026. The buffer is outside the engine's: the engine reads, files and stores the sentences as if no rule existed,
 * and the page it stores is the one without rules. The page that leaves the site is the same for every visitor, so any
 * page cache can keep it.
 */
final class RulesOnPage {

	const PARAM = 'trr-rule';
	const NONCE = 'trrocket_rule_preview';

	/** @var int Level of our buffer. */
	private $level = 0;

	/** @var string[] The words of the line at the bottom, in the language of the administrator and not of the page. */
	private $words = array();

	/** @var array<string,mixed>|null The rule an administrator is looking at, perhaps still off. */
	private $draft = null;

	/**
	 * With no rule on, nothing is attached: this is all it costs.
	 */
	public function boot(): void {
		if ( ! PageRules::any() && ! isset( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in draft()
			return;
		}
		// Attached late, to be the last at priority 0: what other parts of the plugin add to the finished page (the
		// underlined words) is added after the rules, on the words the visitor will read.
		add_action( 'template_redirect', array( $this, 'attach' ), -1 );
	}

	public function attach(): void {
		add_action( 'template_redirect', array( $this, 'start' ), 0 );
	}

	/**
	 * A page a visitor reads. Not the cart and the checkout: forms, drawn again by scripts at every change.
	 */
	private function wanted(): bool {
		if ( is_admin() || is_feed() || is_robots() || is_embed() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( BuilderMode::active() || BuilderMode::template_view() || VisualEditor::is_editing() ) {
			return false;
		}
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			return false;
		}
		return ! NoTranslate::path_excluded( Plugin::instance()->router()->current_clean_path() );
	}

	/**
	 * The rule of «See it on a page», only for an administrator who comes from that button.
	 */
	private function draft(): ?array {
		$id = isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		if ( '' === $id || ! isset( $_GET['trr-key'] ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['trr-key'] ) ), self::NONCE . $id ) ) {
			return null;
		}
		return PageRules::all()[ $id ] ?? null;
	}

	/**
	 * The address of «See it on a page»: the first page of the rule, or a page of the site that has its words.
	 */
	public static function preview_url( array $r ): string {
		$router = Plugin::instance()->router();
		$all    = $router->secondary_languages();
		$lang   = $r['langs'] ? $r['langs'][0] : ( $all ? (string) reset( $all ) : $router->default_language() );
		$path   = '';
		foreach ( $r['pages'] as $p ) {
			if ( false === strpos( $p, '*' ) ) {
				$path = $p;
				break;
			}
		}
		if ( '' === $path ) {
			$langs = $r['langs'] ? $r['langs'] : array_merge( $all, array( $router->default_language() ) );
			foreach ( array_slice( $langs, 0, 12 ) as $l ) {
				$path = PageRules::a_page( $r, (string) $l, $router->default_language() ); // trr-ciclo-ok: one row per language, until one has it, when a person clicks
				if ( '' !== $path ) {
					$lang = (string) $l;
					break;
				}
			}
			$path = '' === $path ? '/' : $path;
		}
		$url = $router->language_base( $lang ) . $router->translated_link_path( $path, $lang );
		return add_query_arg( array( self::PARAM => $r['id'], 'trr-key' => wp_create_nonce( self::NONCE . $r['id'] ) ), $url );
	}

	public function start(): void {
		$this->draft = $this->draft();
		if ( ! $this->draft && ! PageRules::any() ) {
			return;
		}
		/**
		 * Whether the «Find and replace» rules work on this page.
		 *
		 * @param bool $on True on the pages a visitor reads.
		 */
		if ( ! apply_filters( 'trrocket_page_rules', $this->wanted() ) ) {
			return;
		}
		if ( $this->draft ) {
			nocache_headers();
			$other       = switch_to_locale( get_user_locale() );
			$this->words = array( __( 'Preview of a rule: only you see it.', 'translate-rocket' ), __( 'Changes on this page', 'translate-rocket' ) );
			if ( $other ) {
				restore_previous_locale();
			}
			defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the name every cache plugin reads
		}
		ob_start( array( $this, 'process' ) );
		$this->level = ob_get_level();
		add_action( 'shutdown', array( $this, 'close' ), 0 );
	}

	/**
	 * Close our buffer at the end of the page, after the ones opened inside it.
	 */
	public function close(): void {
		$level       = $this->level;
		$this->level = 0;
		while ( $level > 0 && ob_get_level() >= $level ) {
			if ( ! ob_end_flush() ) {
				break;
			}
		}
	}

	/**
	 * The finished page with the rules applied. Whatever goes wrong, the page goes out as it was.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public function process( $html ) {
		$html = (string) $html;
		try {
			if ( ! self::is_page( $html ) ) {
				return $html;
			}
			$router = Plugin::instance()->router();
			$lang   = $router->current_language();
			$paths  = array_unique( array( $router->current_page_key(), $router->current_clean_path() ) );
			$rules  = PageRules::all( false, true );
			$draft  = '';
			if ( $this->draft ) {
				$draft           = (string) $this->draft['id'];
				$rules[ $draft ] = $this->draft;
			}
			// «Translate without changing addresses» lays the texts of two versions of the page one over the other: a tag
			// that only one of them has would lose the words after it. There, only the rules without tags.
			$flat = '' !== InPlace::view_language() || InPlace::covers( $router->current_clean_path() );
			// Our page cache keeps the page without the rules: the page with them is kept next to it, so a visit does not
			// look for the words again. A rule that changes empties the cache.
			$key = '' === $draft && Engine::$kept ? 'rules|' . ( $flat ? 1 : 0 ) . '|' . implode( '|', $paths ) . '|' . md5( $html ) : '';
			$had = '' !== $key ? Cache::get( $key, $lang ) : false;
			if ( false !== $had ) {
				return $had;
			}
			$done = PageRules::run(
				$html,
				$lang,
				PageRules::for_page( $rules, $lang, $paths, $flat ),
				'' === $draft ? null : static function ( string $put, string $id ) use ( $draft ): string {
					return $id === $draft ? '<span style="outline:2px dashed #4f46e5;outline-offset:2px">' . $put . '</span>' : $put;
				}
			);
			if ( '' !== $key ) {
				Cache::set( $key, $lang, $done['html'] );
			}
			return '' === $draft ? $done['html'] : $this->with_bar( $done['html'], (int) ( $done['n'][ $draft ] ?? 0 ) );
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	/**
	 * A whole HTML page: not a JSON answer, a file or an AMP page.
	 */
	private static function is_page( string $html ): bool {
		if ( false === stripos( $html, '<body' ) || ! preg_match( '~<html\b([^>]*)>~i', substr( $html, 0, 5000 ), $m ) || preg_match( '~\s(?:amp|⚡)(?:[\s=]|$)~u', $m[1] ) ) {
			return false;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'html' ) ) {
				return false;
			}
		}
		return (bool) preg_match( '//u', $html );
	}

	/**
	 * The line at the bottom of a preview.
	 */
	private function with_bar( string $html, int $n ): string {
		$bar = '<div id="trr-rule-bar" dir="auto" data-no-translation role="status" style="position:fixed;left:0;right:0;bottom:0;z-index:999999;background:#1d2327;color:#fff;font:15px/1.5 sans-serif;padding:12px 16px;text-align:center">'
			. esc_html( $this->words[0] ) . ' <strong>' . esc_html( $this->words[1] . ': ' . number_format_i18n( $n ) ) . '</strong></div>';
		$end = strripos( $html, '</body' );
		return false === $end ? $html . $bar : substr( $html, 0, $end ) . $bar . substr( $html, $end );
	}
}
