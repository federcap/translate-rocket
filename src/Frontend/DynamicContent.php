<?php
/**
 * Dynamic (JavaScript-injected) content translator.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Plugin;
use TranslateRocket\Strings;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The page engine only sees the HTML the server renders. Content that JavaScript
 * injects *after* load — cookie/consent banners (Complianz, CookieYes, Borlabs…),
 * popups (Popup Maker, OptinMonster…), AJAX-loaded results ("load more", live
 * search, product filters) — never passes through it and stays in the source
 * language.
 *
 * This ships a tiny client-side observer that watches for injected text and asks
 * the server to translate it, reusing the site's EXISTING translations only
 * (a map lookup — never an AI call). Translations are cached per tab so a
 * re-opened popup swaps instantly. Loaded only on a translated page.
 */
class DynamicContent {

	/**
	 * Max strings accepted per AJAX request (matches the JS batch cap).
	 */
	private const MAX_ITEMS = 200;

	/**
	 * Hook into the front end.
	 */
	public function boot(): void {
		// The AJAX handler must be registered on admin-ajax requests too, so wire it
		// up regardless of context; the enqueue side only runs on the front end.
		add_action( 'wp_ajax_trrocket_dyn', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_trrocket_dyn', array( $this, 'ajax' ) );
		// Administrators only: text added by JavaScript after the page loaded.
		add_action( 'wp_ajax_trrocket_dyn_collect', array( $this, 'ajax_collect' ) );
		// Visitors who are not logged in: text a script wrote that no administrator has seen (1.8.69).
		add_action( 'wp_ajax_trrocket_dyn_miss', array( $this, 'ajax_miss' ) );
		add_action( 'wp_ajax_nopriv_trrocket_dyn_miss', array( $this, 'ajax_miss' ) );

		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_collector' ), 5 );
		add_action( 'wp_head', array( $this, 'guest_collector' ), 3 );
	}

	/**
	 * Enqueue the observer only on a secondary-language page that actually has
	 * translations to serve.
	 */
	public function maybe_enqueue(): void {
		// Shares the "translate interface / JS-inserted strings" switch with the
		// WooCommerce and Forms glue.
		if ( empty( Settings::get()['translate_interface'] ) ) {
			return;
		}
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		if ( $router->is_default( $lang ) ) {
			return;
		}
		// Nothing translated for this language yet: don't chatter with the server.
		// The visual editor still needs it, to make injected text clickable.
		$editing = VisualEditor::is_editing();
		if ( ! $editing && ! Strings::has_translations( $lang ) ) {
			return;
		}

		$handle = 'trrocket-dynamic';
		wp_register_script(
			$handle,
			TRROCKET_URL . 'assets/js/dynamic.js',
			array(),
			Plugin::asset_ver( 'assets/js/dynamic.js' ),
			true
		);
		wp_localize_script(
			$handle,
			'trrocketDyn',
			array(
				'ajax' => admin_url( 'admin-ajax.php' ),
				'lang' => $lang,
				'edit' => $editing,
				'pre'  => (object) $this->preload( $lang ),
				// 29/12/2026: the excluded selectors count for what the page loads later too.
				'sel'  => array_values( array_unique( array_merge( \TranslateRocket\NoTranslate::selectors(), \TranslateRocket\NoTranslate::factory_selectors() ) ) ),
			)
		);
		wp_enqueue_script( $handle );
	}

	/**
	 * Most strings one visitor's page view may report.
	 */
	private const MISS_ITEMS = 40;

	/**
	 * Most candidates kept while they wait for a second visitor.
	 */
	private const MISS_CANDIDATES = 400;

	/**
	 * Longest text a visitor's page view may report (a sentence, not a document).
	 */
	private const MISS_LENGTH = 300;

	/**
	 * Where the candidates wait (an option, not a transient: an object cache may drop those early).
	 */
	private const MISS_OPTION = 'trrocket_dyn_miss';

	/**
	 * Whether text seen only by visitors may be filed (1.8.69).
	 */
	private static function miss_enabled(): bool {
		$settings = Settings::get();
		$on       = ! empty( $settings['translate_interface'] ) && ( ! array_key_exists( 'collect_from_visitors', $settings ) || ! empty( $settings['collect_from_visitors'] ) );
		/**
		 * Filters whether text that JavaScript writes for visitors, and that no administrator has
		 * seen, is filed among the sentences to translate.
		 *
		 * @param bool $on Whether it is on.
		 */
		return (bool) apply_filters( 'trrocket_visitor_collect', $on );
	}

	/**
	 * The collector for visitors: a few lines in the head that, for one page view in four,
	 * load the same collector an administrator gets, in its «guest» mode.
	 *
	 * The collector above only runs for an administrator. Text that a script writes only for
	 * a guest, only after a click, or on a page no administrator opened, was never filed: on
	 * /it/ it stayed in the source language for good (4/12/2026). Here the visitor's own
	 * browser reports it — from the page in the SITE's language only: on a translated page a
	 * script may write text that is already in the visitor's language (WordPress' own language
	 * packs, an answer translated on its way out), and that would be filed as source text.
	 * Never for someone who is logged in, never on the cart, the checkout or the account (what
	 * is written there is about a person), never on an excluded path.
	 *
	 * Printed by hand, not enqueued: a page view that is not drawn loads nothing at all, and
	 * a tab that was told «nothing new» stays quiet until it is closed (sessionStorage:
	 * nothing is left on the visitor's device).
	 */
	public function guest_collector(): void {
		if ( ! self::miss_enabled() || is_user_logged_in() || Engine::$collect_injected || GuestScan::active() ) {
			return;
		}
		$router = Plugin::instance()->router();
		if ( ! $router->is_default( $router->current_language() ) || empty( $router->secondary_languages() ) ) {
			return;
		}
		if ( \TranslateRocket\NoTranslate::path_excluded( $router->current_clean_path() ) || is_feed() || is_preview() || is_customize_preview() || is_404() || is_search() ) {
			return;
		}
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			return;
		}
		/**
		 * Filters how many page views in a hundred look for text added by JavaScript.
		 *
		 * @param int $rate 0–100.
		 */
		$rate = min( 100, max( 0, (int) apply_filters( 'trrocket_visitor_collect_rate', 25 ) ) );
		if ( $rate < 1 ) {
			return;
		}
		$page = $router->current_page_key();
		$cfg  = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'page'  => $page,
			'sig'   => wp_hash( 'trrocket_dyn_miss|' . $page ),
			'title' => function_exists( 'wp_get_document_title' ) ? wp_strip_all_tags( wp_get_document_title() ) : '',
			'tools' => array(),
			'exact' => array(),
			'sel'   => array_values( array_unique( array_merge( \TranslateRocket\NoTranslate::selectors(), \TranslateRocket\NoTranslate::factory_selectors() ) ) ),
			'guest' => array(
				'max' => self::MISS_ITEMS,
				'len' => self::MISS_LENGTH,
			),
		);
		$src  = add_query_arg( 'ver', Plugin::asset_ver( 'assets/js/dynamic-collect.js' ), TRROCKET_URL . 'assets/js/dynamic-collect.js' );
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- deliberately not enqueued: loaded by the browser for one page view in four only (see the docblock).
		echo '<script id="trrocket-dyn-guest">(function(){try{if(Math.random()*100>=' . (int) $rate . '||sessionStorage.getItem("trr_dq")){return;}}catch(e){return;}window.trrocketDynCollect=' . wp_json_encode( $cfg ) . ';var s=document.createElement("script");s.async=true;s.src=' . wp_json_encode( esc_url_raw( $src ) ) . ';document.head.appendChild(s);})();</script>' . "\n";
	}

	/**
	 * A short, salted mark for «the same visitor today». Not stored beyond the candidates
	 * below, changes every day, and cannot be turned back into an address.
	 */
	private static function visitor_mark(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return substr( wp_hash( 'trrocket_dyn_miss_v|' . $ip . '|' . gmdate( 'Y-m-d' ) ), 0, 8 );
	}

	/**
	 * AJAX: text a script wrote on a page in the site's language, seen by a visitor.
	 *
	 * Open to everyone, so it is built to be boring to abuse and safe for the people who visit:
	 * - nothing is translated here and no engine is called: the text is only filed, and waits
	 *   with the other sentences of the page;
	 * - a text is filed only when TWO different visitors reported the same one: what is written
	 *   for one person (a name, an order) never gets there;
	 * - nothing with a digit, an «@» or an address; short sentences only; the site's exclusions apply;
	 * - never from someone who is logged in;
	 * - a ceiling per page view, per day and on the candidates that wait.
	 */
	public function ajax_miss(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- open to visitors of fully cached pages, where a nonce would be stale; the page key is signed, nothing is translated and every item is checked below.
		if ( ! self::miss_enabled() || is_user_logged_in() ) {
			wp_send_json_error( null, 403 );
		}
		$page = isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '';
		$sig  = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
		$name = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		// A page key or a title longer than any real one is not kept: the title is copied on every candidate.
		if ( strlen( $page ) > 2000 ) {
			wp_send_json_error( null, 400 );
		}
		$name = mb_substr( $name, 0, 191 );
		$raw  = isset( $_POST['items'] ) ? json_decode( (string) wp_unslash( $_POST['items'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- decoded and checked item by item below.
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$router = Plugin::instance()->router();
		if ( empty( $router->secondary_languages() ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( '' === $page || ! hash_equals( wp_hash( 'trrocket_dyn_miss|' . $page ), $sig ) || ! is_array( $raw ) ) {
			wp_send_json_error( null, 400 );
		}

		$items = array();
		foreach ( array_slice( $raw, 0, self::MISS_ITEMS ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $row[0] ) || ! is_string( $row[0] ) ) {
				continue;
			}
			$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $row[0] ) ) );
			$attr = isset( $row[1] ) && is_string( $row[1] ) ? $row[1] : '';
			if ( '' !== $attr && ! in_array( $attr, self::ATTRS, true ) ) {
				continue;
			}
			if ( ! self::miss_text_ok( $text ) ) {
				continue;
			}
			$items[ md5( $attr . '|' . $text ) ] = array( $text, $attr );
		}
		// What is already among the sentences is not news (and this browser may rest for a day).
		$items = empty( $items ) ? array() : self::miss_unknown( $items );
		if ( empty( $items ) ) {
			wp_send_json_success(
				array(
					'filed' => 0,
					'quiet' => true,
				)
			);
		}

		$today = gmdate( 'Y-m-d' );
		$state = get_option( self::MISS_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$cands = isset( $state['c'] ) && is_array( $state['c'] ) ? $state['c'] : array();
		$filed = ( isset( $state['day'] ) && $today === $state['day'] ) ? (int) ( $state['filed'] ?? 0 ) : 0;
		// A candidate nobody else reported within a week was written for one person, or made up.
		$old = gmdate( 'Y-m-d', time() - WEEK_IN_SECONDS );
		foreach ( $cands as $k => $c ) {
			if ( ! is_array( $c ) || ( $c['d'] ?? '' ) < $old ) {
				unset( $cands[ $k ] );
			}
		}
		/**
		 * Filters how many texts reported by visitors may be filed in one day.
		 *
		 * @param int $max Texts a day.
		 */
		$max  = max( 0, (int) apply_filters( 'trrocket_visitor_collect_daily', 100 ) );
		$mark = self::visitor_mark();
		$go   = array();
		$mine = 0;
		foreach ( $cands as $c ) {
			if ( in_array( $mark, (array) ( $c['v'] ?? array() ), true ) ) {
				++$mine;
			}
		}
		foreach ( $items as $k => $it ) {
			if ( isset( $cands[ $k ] ) ) {
				$marks = (array) ( $cands[ $k ]['v'] ?? array() );
				if ( in_array( $mark, $marks, true ) ) {
					continue;
				}
				if ( $filed >= $max ) {
					continue;
				}
				$go[ (string) ( $cands[ $k ]['p'] ?? $page ) ][] = array(
					'original' => $it[0],
					'type'     => '' === $it[1] ? 'text' : 'attribute',
					'context'  => '' === $it[1] ? null : $it[1],
					'title'    => (string) ( $cands[ $k ]['n'] ?? $name ),
				);
				unset( $cands[ $k ] );
				++$filed;
				continue;
			}
			// One visitor cannot fill the waiting list, and a full list does not push out what waits in it.
			if ( $mine >= self::MISS_ITEMS || count( $cands ) >= self::MISS_CANDIDATES ) {
				continue;
			}
			++$mine;
			$cands[ $k ] = array(
				'v' => array( $mark ),
				'p' => $page,
				'n' => $name,
				'd' => $today,
			);
		}
		update_option(
			self::MISS_OPTION,
			array(
				'day'   => $today,
				'filed' => $filed,
				'c'     => $cands,
			),
			false
		);

		$count     = 0;
		$secondary = $router->secondary_languages();
		foreach ( $go as $where => $rows ) {
			$title = (string) $rows[0]['title'];
			foreach ( $rows as $i => $r ) {
				unset( $rows[ $i ]['title'] );
			}
			Strings::remember_batch( $rows, $secondary, (string) $where, $title );
			$count += count( $rows );
		}
		wp_send_json_success( array( 'filed' => $count ) );
	}

	/**
	 * The reported texts that are not among the site's sentences yet.
	 *
	 * @param array<string,array{0:string,1:string}> $items Key => text, attribute.
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function miss_unknown( array $items ): array {
		global $wpdb;
		$by_hash = array();
		foreach ( $items as $k => $it ) {
			$by_hash[ Strings::hash( $it[0], '' === $it[1] ? 'text' : 'attribute', '' === $it[1] ? '' : $it[1] ) ] = $k;
		}
		$table = \TranslateRocket\Database::strings_table();
		$marks = implode( ',', array_fill( 0, count( $by_hash ), '%s' ) );
		// phpcs:ignore WordPress.DB -- one %s per hash for IN(); the table name is the plugin's own.
		$known = (array) $wpdb->get_col( $wpdb->prepare( "SELECT string_hash FROM {$table} WHERE string_hash IN ({$marks})", array_map( 'strval', array_keys( $by_hash ) ) ) );
		foreach ( $known as $h ) {
			unset( $items[ $by_hash[ $h ] ] );
		}
		return $items;
	}

	/**
	 * Whether a text reported by a visitor may wait for a second report.
	 *
	 * @param string $text The text, tags stripped, spaces collapsed.
	 */
	private static function miss_text_ok( string $text ): bool {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		if ( $len < 2 || $len > self::MISS_LENGTH || ! preg_match( '/\p{L}/u', $text ) ) {
			return false;
		}
		// A number makes a text about one moment or one person («3 items», «Order 1042»); an «@» or an address is one.
		if ( preg_match( '/\d|@|:\/\/|www\./u', $text ) ) {
			return false;
		}
		return ! Engine::is_noise( $text ) && ! \TranslateRocket\NoTranslate::text_excluded( $text );
	}

	/**
	 * Translations handed to the observer with the page, so text that a script is SURE
	 * to write swaps in the same instant instead of after a round trip to admin-ajax.
	 *
	 * WooCommerce's checkout rewrites the address labels and placeholders from its own
	 * English JSON (address-i18n.js) when the page loads and every time the customer
	 * changes country: with a lookup per change a Polish checkout showed «ZIP Code» for
	 * about a second each time, and «Town / City» for 1.5–2 s after load (measured in
	 * collaudo-cassa-etichette, 28/9/2026). Only strings that already have a translation
	 * are sent; a cache hit is applied inside the mutation callback, before paint.
	 *
	 * @param string $lang Current secondary language.
	 * @return array<string,string> Original => translation.
	 */
	private function preload( string $lang ): array {
		$texts = array();
		if ( function_exists( 'WC' ) && wp_script_is( 'wc-address-i18n', 'enqueued' ) ) {
			$countries = WC()->countries;
			$sets      = array( $countries->get_default_address_fields() );
			foreach ( (array) $countries->get_country_locale() as $fields ) {
				$sets[] = (array) $fields;
			}
			foreach ( $sets as $fields ) {
				foreach ( (array) $fields as $field ) {
					foreach ( array( 'label', 'placeholder' ) as $key ) {
						if ( ! empty( $field[ $key ] ) && is_string( $field[ $key ] ) ) {
							$texts[ wp_strip_all_tags( $field[ $key ] ) ] = true;
						}
					}
				}
			}
			// address-i18n.js also writes these two after a label.
			$texts[ __( 'required', 'woocommerce' ) ] = true; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own string, read as it prints it.
			$texts[ __( 'optional', 'woocommerce' ) ] = true; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}
		/**
		 * Filters the source strings whose translations ship with the page for the
		 * JavaScript observer (strings a script will certainly write on this page).
		 *
		 * @param string[] $texts Source strings.
		 * @param string   $lang  Current language.
		 */
		$texts = (array) apply_filters( 'trrocket_dynamic_preload', array_keys( $texts ), $lang );
		if ( empty( $texts ) ) {
			return array();
		}
		return Strings::translate_texts( array_slice( $texts, 0, 1000 ), $lang );
	}

	/**
	 * Attributes worth collecting from injected markup (the same the lookup handles).
	 */
	private const ATTRS = array( 'alt', 'title', 'placeholder', 'aria-label' );

	/**
	 * Most strings one administrator page view may file this way.
	 */
	private const MAX_COLLECT = 300;

	/**
	 * The collector: on a source-language page an administrator is reading, watch for
	 * text that JavaScript adds after load (cookie and consent banners, pop-ups, AJAX
	 * results) and file it with the page, like the engine files server-rendered text.
	 * Without it those texts never reach the translation screens, so the lookup below
	 * has nothing to return and the banner stays in the source language.
	 */
	public function maybe_enqueue_collector(): void {
		if ( ! Engine::$collect_injected ) {
			return;
		}
		$router = Plugin::instance()->router();
		$qid    = ( function_exists( 'is_singular' ) && is_singular() ) ? (int) get_queried_object_id() : 0;
		$page   = $qid > 0 ? $router->canonical_path( $qid ) : $router->current_clean_path();
		$title  = function_exists( 'wp_get_document_title' ) ? wp_strip_all_tags( wp_get_document_title() ) : '';

		$handle = 'trrocket-dynamic-collect';
		// In the head: the observer must be listening before other plugins inject
		// their banners on DOMContentLoaded.
		wp_register_script( $handle, TRROCKET_URL . 'assets/js/dynamic-collect.js', array(), Plugin::asset_ver( 'assets/js/dynamic-collect.js' ), false );
		wp_localize_script(
			$handle,
			'trrocketDynCollect',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'trrocket_dyn_collect' ),
				'page'  => $page,
				'sig'   => wp_hash( 'trrocket_dyn_collect|' . $page ),
				'title' => $title,
				'tools' => array_values( \TranslateRocket\NoTranslate::tool_prefixes() ),
				'exact' => \TranslateRocket\NoTranslate::EXACT_CLASSES,
				// 22/10/2026 (translaterocket.com: the text of SupportCandy tickets, loaded by JavaScript for the
				// administrator, ended up among the strings): the «Exclude selectors» count here too.
				'sel'   => array_values( array_unique( array_merge( \TranslateRocket\NoTranslate::selectors(), \TranslateRocket\NoTranslate::factory_selectors() ) ) ),
			)
		);
		wp_enqueue_script( $handle );
	}

	/**
	 * AJAX: file text added by JavaScript on a page an administrator viewed.
	 */
	public function ajax_collect(): void {
		check_ajax_referer( 'trrocket_dyn_collect', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$page = isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '';
		$sig  = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
		// The page key comes back from the browser: it must be the one we handed out.
		if ( '' === $page || ! hash_equals( wp_hash( 'trrocket_dyn_collect|' . $page ), $sig ) ) {
			wp_send_json_error( null, 400 );
		}
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$raw   = isset( $_POST['items'] ) ? json_decode( (string) wp_unslash( $_POST['items'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- decoded and checked item by item below.
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( null, 400 );
		}

		$items = array();
		$seen  = array();
		foreach ( array_slice( $raw, 0, self::MAX_COLLECT ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $row[0] ) || ! is_string( $row[0] ) ) {
				continue;
			}
			$text = trim( wp_strip_all_tags( $row[0] ) );
			$attr = isset( $row[1] ) && is_string( $row[1] ) ? $row[1] : '';
			if ( '' === $text || strlen( $text ) > 2000 || ! preg_match( '/\p{L}/u', $text ) ) {
				continue;
			}
			if ( Engine::is_noise( $text ) || \TranslateRocket\NoTranslate::text_excluded( $text ) ) {
				continue;
			}
			if ( '' !== $attr && ! in_array( $attr, self::ATTRS, true ) ) {
				continue;
			}
			$key = $attr . '|' . $text;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$items[]      = '' === $attr
				? array(
					'original' => $text,
					'type'     => 'text',
					'context'  => null,
				)
				: array(
					'original' => $text,
					'type'     => 'attribute',
					'context'  => $attr,
				);
		}

		$secondary = Plugin::instance()->router()->secondary_languages();
		if ( ! empty( $items ) && ! empty( $secondary ) ) {
			Strings::remember_batch( $items, $secondary, $page, $title );
		}
		wp_send_json_success( array( 'filed' => count( $items ) ) );
	}

	/**
	 * AJAX: return this site's existing translations for the requested strings.
	 *
	 * Safe to expose without a nonce: it only ever returns translations that are
	 * already public elsewhere on the site (a map lookup for a valid target
	 * language) and never triggers a translation/AI call. No nonce also keeps it
	 * compatible with fully page-cached anonymous requests.
	 */
	public function ajax(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- deliberately nonce-less read-only endpoint (see the docblock above): it only returns translations already public on the site, never writes, and must work on fully page-cached anonymous requests where a nonce would be stale.
		$lang  = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$items = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each item sanitized below.
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$router = Plugin::instance()->router();
		if ( '' === $lang || ! is_array( $items ) || $router->is_default( $lang )
			|| ! in_array( $lang, $router->secondary_languages(), true )
			|| ! in_array( $lang, $router->public_languages(), true ) ) { // offline: only whoever may preview
			wp_send_json_error();
		}

		// The request already carries the exact strings to translate — the ideal
		// shape for a batch lookup, no full map needed in any mode.
		$texts = array();
		$n     = 0;
		foreach ( $items as $item ) {
			if ( ++$n > self::MAX_ITEMS ) {
				break;
			}
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$texts[] = trim( $item );
			}
		}
		wp_send_json_success( Strings::translate_texts( $texts, $lang ) );
	}
}
