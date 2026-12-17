<?php
/**
 * Chat with visitors, in one foreign language (1.8.80, 10/12/2026, Federico: «sì, fai l'assaggio della chat»).
 *
 * A small chat at the bottom of the pages. The owner chooses ONE foreign language: whoever writes in it is
 * translated for the owner, and the owner's answers are translated back for them. Messages in other languages
 * arrive as they were written. Every message is translated once, when it is sent, by the engines the site already
 * uses (the AI screen), and kept in both languages. It is not a live-operator chat: the visitor leaves a message,
 * the owner is told by e-mail and answers from the admin screen or from the phone (a private link, no login), and
 * the visitor finds the answer on the site (and by e-mail, if they left one).
 *
 * A complete feature on its own, nothing locked. TranslateRocket Premium has its own chat in every language: when it
 * is active it says so with the filter «trrocket_chat_by_premium» and this one steps aside (no second bubble).
 * Built from the Premium chat (1.15.0), with its own tables, REST routes and browser memory.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Admin\Admin;
use TranslateRocket\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * One-language chat.
 */
final class Chat {

	const OPT    = 'trrocket_chat';
	const DB_OPT = 'trrocket_chat_db';
	const DB_VER = 1;
	const CRON   = 'trrocket_chat_daily';
	const USED   = 'trrocket_chat_used_today';
	const DEL    = 'trrocket_chat_delete';
	const STATE  = 'trrocket_chat_state';
	const SAVE   = 'trrocket_chat_save';
	const NS     = 'translaterocket/v1';
	const SLUG   = 'translate-rocket-chat';
	const MAX    = 1000; // letters in a message
	const PHRASE = 'trrocket_chat_phrases';

	/* ------------------------------------------------------------- start */

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'admin_post_' . self::DEL, array( self::class, 'delete' ) );
		add_action( 'admin_post_' . self::STATE, array( self::class, 'state' ) );
		add_action( 'admin_post_' . self::SAVE, array( self::class, 'save' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ), 11 );
		add_action( self::CRON, array( self::class, 'daily' ) );
		// The daily clean-up, again if it was lost (two requests saving the cron list at once can drop it).
		add_action(
			'init',
			static function () {
				if ( (int) get_option( self::DB_OPT ) >= self::DB_VER && ! wp_next_scheduled( self::CRON ) ) {
					wp_schedule_event( time() + 1200, 'daily', self::CRON );
				}
			}
		);
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_shortcode( 'translaterocket_chat', array( self::class, 'shortcode' ) );
		add_action( 'wp_footer', array( self::class, 'bubble' ), 5 ); // before the footer scripts are printed
		add_action( 'send_headers', array( self::class, 'private_headers' ) );
		// What visitors and the owner write is never taken as text of the site to translate.
		add_filter(
			'trrocket_factory_exclude_selectors',
			static function ( $list ) {
				$list   = (array) $list;
				$list[] = '.trrc-log';
				return $list;
			}
		);
	}

	/** Premium answers in every language: then this chat does nothing on the site. */
	public static function by_premium(): bool {
		return (bool) apply_filters( 'trrocket_chat_by_premium', false );
	}

	/** On, and the tables are there (made the first time it is turned on). */
	private static function working(): bool {
		return self::settings()['on'] && ! self::by_premium() && (int) get_option( self::DB_OPT ) >= self::DB_VER;
	}

	public static function chats(): string {
		global $wpdb;
		return $wpdb->prefix . 'trrocket_chats';
	}

	public static function msgs(): string {
		global $wpdb;
		return $wpdb->prefix . 'trrocket_chat_msgs';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$a = self::chats();
		$b = self::msgs();
		// seen_v / seen_a: the last message each side has read (unread counts without another table).
		dbDelta(
			"CREATE TABLE {$a} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			token CHAR(32) NOT NULL,
			agent_token CHAR(32) NOT NULL,
			name VARCHAR(100) NOT NULL DEFAULT '',
			email VARCHAR(190) NOT NULL DEFAULT '',
			lang VARCHAR(12) NOT NULL DEFAULT '',
			agent_lang VARCHAR(12) NOT NULL DEFAULT '',
			page VARCHAR(191) NOT NULL DEFAULT '',
			status TINYINT NOT NULL DEFAULT 0,
			seen_v BIGINT UNSIGNED NOT NULL DEFAULT 0,
			seen_a BIGINT UNSIGNED NOT NULL DEFAULT 0,
			last_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			last_from VARCHAR(8) NOT NULL DEFAULT '',
			created DATETIME NOT NULL,
			updated DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY agent_token (agent_token),
			KEY updated (updated),
			KEY email (email)
		) {$c};"
		);
		// body: as written. shown: as the other side reads it ('' when it was not translated).
		dbDelta(
			"CREATE TABLE {$b} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			chat_id BIGINT UNSIGNED NOT NULL,
			sender VARCHAR(8) NOT NULL,
			body TEXT NOT NULL,
			shown TEXT NOT NULL,
			lang_from VARCHAR(12) NOT NULL DEFAULT '',
			lang_to VARCHAR(12) NOT NULL DEFAULT '',
			created DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY chat_id (chat_id)
		) {$c};"
		);
		update_option( self::DB_OPT, self::DB_VER, false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 1200, 'daily', self::CRON );
		}
	}

	/* ------------------------------------------------------------- languages and engines */

	/** The language the site is written in. */
	private static function site_language(): string {
		$l = function_exists( 'trrocket_default_language' ) ? strtolower( (string) trrocket_default_language() ) : '';
		return '' !== $l ? $l : strtolower( substr( (string) get_locale(), 0, 2 ) );
	}

	/**
	 * The languages of the site, the source first.
	 *
	 * @return string[]
	 */
	private static function site_languages(): array {
		$s = Settings::get();
		$l = array_merge( array( (string) ( $s['source_language'] ?? '' ) ), (array) ( $s['target_languages'] ?? array() ) );
		$l = array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'strval', $l ) ) ) ) );
		return $l ? $l : array( self::site_language() );
	}

	private static function language_name( string $code ): string {
		$l = (string) Languages::label( $code );
		return '' !== $l ? $l : strtoupper( $code );
	}

	/** The language of the page being read. */
	private static function page_language(): string {
		$l = function_exists( 'trrocket_current_language' ) ? strtolower( (string) trrocket_current_language() ) : '';
		return '' !== $l ? $l : self::site_language();
	}

	/** Whether the free chat translates between these two languages: the owner's and the one foreign language. */
	private static function translated_pair( string $from, string $to ): bool {
		$s = self::settings();
		if ( '' === $s['foreign'] || $from === $to ) {
			return false;
		}
		$pair = array( $s['lang'], $s['foreign'] );
		return in_array( $from, $pair, true ) && in_array( $to, $pair, true );
	}

	/**
	 * One text translated by the engines of the site ('' when none can).
	 */
	private static function translate( string $text, string $from, string $to ): string {
		if ( $from === $to || '' === trim( $text ) ) {
			return '';
		}
		// 1.8.83 (10/12/2026, security review): anyone can write in the chat, so what it translates counts in the
		// daily cap of the AI screen and has a cap of its own. Past either, messages arrive as they were written.
		$n = mb_strlen( $text );
		if ( AiUsage::over_limit() || ! Registry::ordered() || ! self::lock( 'trrocket_chat_used' ) ) {
			return '';
		}
		// Reserved before the engine is called (and kept if it fails): two messages at the same moment cannot both fit in what is left.
		$fits = self::used_today() + $n <= self::day_cap();
		if ( $fits ) {
			update_option( self::USED, array( 'day' => gmdate( 'Ymd' ), 'chars' => self::used_today() + $n ), false );
		}
		self::unlock( 'trrocket_chat_used' );
		if ( ! $fits ) {
			return '';
		}
		foreach ( Registry::ordered() as $p ) {
			try {
				$r = $p->translate( array( esc_html( $text ) ), $from, $to );
			} catch ( \Throwable $e ) {
				continue;
			}
			if ( $r->success && isset( $r->translations[0] ) && '' !== trim( (string) $r->translations[0] ) ) {
				AiUsage::add( $n );
				return html_entity_decode( wp_strip_all_tags( (string) $r->translations[0] ), ENT_QUOTES, 'UTF-8' );
			}
		}
		return '';
	}

	/** Letters the chat may have translated in one day (UTC). An option, not a transient: a cache purge must not reset it. */
	private static function day_cap(): int {
		return max( 0, (int) apply_filters( 'trrocket_chat_daily_chars', 60000 ) );
	}

	private static function used_today(): int {
		$v = get_option( self::USED, array() );
		return ( is_array( $v ) && ( $v['day'] ?? '' ) === gmdate( 'Ymd' ) ) ? (int) ( $v['chars'] ?? 0 ) : 0;
	}

	/* ------------------------------------------------------------- settings */

	/**
	 * @return array{on:bool,where:string,mail:string,notify:bool,lang:string,foreign:string,hello:string,days:int,email:bool,color:string,side:string}
	 */
	public static function settings(): array {
		$s       = (array) get_option( self::OPT, array() );
		$all     = self::site_languages();
		$lang    = strtolower( (string) ( $s['lang'] ?? '' ) );
		$lang    = '' !== $lang && in_array( $lang, $all, true ) ? $lang : self::site_language();
		$foreign = strtolower( (string) ( $s['foreign'] ?? '' ) );
		if ( '' === $foreign || ! in_array( $foreign, $all, true ) || $foreign === $lang ) {
			// The first language of the site that is not the owner's.
			$foreign = (string) ( array_values( array_diff( $all, array( $lang ) ) )[0] ?? '' );
		}
		return array(
			'on'      => ! empty( $s['on'] ),
			'where'   => 'shortcode' === ( $s['where'] ?? '' ) ? 'shortcode' : 'all',
			'mail'    => is_email( (string) ( $s['mail'] ?? '' ) ) ? (string) $s['mail'] : (string) get_option( 'admin_email' ),
			'notify'  => ! isset( $s['notify'] ) || ! empty( $s['notify'] ),
			'lang'    => $lang,
			'foreign' => $foreign,
			'hello'   => '' !== trim( (string) ( $s['hello'] ?? '' ) ) ? (string) $s['hello'] : 'Write to us: we read every message and answer here.',
			'days'    => max( 7, min( 730, (int) ( $s['days'] ?? 90 ) ) ),
			'email'   => ! isset( $s['email'] ) || ! empty( $s['email'] ),
			'color'   => preg_match( '/^#[0-9a-f]{6}$/i', (string) ( $s['color'] ?? '' ) ) ? strtolower( (string) $s['color'] ) : '#4f46e5',
			'side'    => 'left' === ( $s['side'] ?? '' ) ? 'left' : 'right',
		);
	}

	/** «Save» on the Chat screen. */
	public static function save(): void {
		check_admin_referer( self::SAVE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'translate-rocket' ) );
		}
		$p = wp_unslash( $_POST );
		update_option(
			self::OPT,
			array(
				'on'      => ! empty( $p['chat_on'] ),
				'where'   => 'shortcode' === ( $p['chat_where'] ?? '' ) ? 'shortcode' : 'all',
				'mail'    => sanitize_email( (string) ( $p['chat_mail'] ?? '' ) ),
				'notify'  => ! empty( $p['chat_notify'] ),
				'lang'    => sanitize_key( (string) ( $p['chat_lang'] ?? '' ) ),
				'foreign' => sanitize_key( (string) ( $p['chat_foreign'] ?? '' ) ),
				'hello'   => mb_substr( sanitize_text_field( (string) ( $p['chat_hello'] ?? '' ) ), 0, 200 ),
				'days'    => (int) ( $p['chat_days'] ?? 90 ),
				'email'   => ! empty( $p['chat_email'] ),
				'color'   => sanitize_text_field( (string) ( $p['chat_color'] ?? '' ) ),
				'side'    => sanitize_key( (string) ( $p['chat_side'] ?? '' ) ),
			),
			false
		);
		if ( ! empty( $p['chat_on'] ) && (int) get_option( self::DB_OPT ) < self::DB_VER ) {
			self::install();
		}
		wp_safe_redirect( add_query_arg( 'saved', 1, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * What is written over the owner's colour, and the colour of the links: always readable (4.5 to 1).
	 *
	 * @return array{0:string,1:string} Text over the colour, links.
	 */
	private static function readable( string $hex ): array {
		$l = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c  = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
			$l += $w * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		$on = 1.05 / ( $l + 0.05 ) >= 4.5 ? '#ffffff' : '#0f172a';
		return array( $on, 1.05 / ( $l + 0.05 ) >= 4.5 ? $hex : '#0f172a' );
	}

	private static function svg(): string {
		return '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/></svg>';
	}

	/* ------------------------------------------------------------- the visitor's side */

	/** The private link of the owner, from the address ('' when there is none). */
	private static function agent_param(): string {
		$a = isset( $_GET['trrf_a'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['trrf_a'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 32 === strlen( (string) $a ) ? (string) $a : '';
	}

	/**
	 * 1.8.83 (security review): a page opened with a private link (the owner's, or the visitor's from the e-mail)
	 * is not kept by caches, not indexed, and its address is not sent to other sites as the referrer.
	 */
	public static function private_headers(): void {
		if ( '' === self::agent_param() && ! ( isset( $_GET['trrf'] ) && is_string( $_GET['trrf'] ) && 32 === strlen( $_GET['trrf'] ) && ctype_alnum( $_GET['trrf'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- only its shape is looked at
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	/** The bubble at the bottom of every page. */
	public static function bubble(): void {
		if ( is_admin() || is_feed() || self::by_premium() || ! empty( $GLOBALS['trrocket_chat_printed'] ) || (int) get_option( self::DB_OPT ) < self::DB_VER ) {
			return;
		}
		$s     = self::settings();
		$agent = self::agent_param();
		// The owner's private link opens the conversation even where the bubble is off.
		if ( '' === $agent && ( ! $s['on'] || 'all' !== $s['where'] ) ) {
			return;
		}
		echo self::markup( false, '' !== $agent ? 'agent' : 'visitor', $agent ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in markup()
	}

	/** [translaterocket_chat]: the chat inside a page. */
	public static function shortcode(): string {
		if ( ! self::working() || ! empty( $GLOBALS['trrocket_chat_printed'] ) ) {
			return '';
		}
		return self::markup( true, 'visitor', '' );
	}

	/** Style and script of the chat. */
	private static function assets(): void {
		wp_enqueue_style( 'trrocket-chat', TRROCKET_URL . 'assets/css/chat.css', array(), Plugin::asset_ver( 'assets/css/chat.css' ) );
		wp_enqueue_script( 'trrocket-chat', TRROCKET_URL . 'assets/js/chat.js', array(), Plugin::asset_ver( 'assets/js/chat.js' ), true );
	}

	/**
	 * The chat box. Its words are in the page, so that TranslateRocket translates them like the rest of the page
	 * and the owner can correct them in Translations.
	 */
	public static function markup( bool $inline, string $role, string $token, int $chat = 0 ): string {
		$GLOBALS['trrocket_chat_printed'] = true;
		$s    = self::settings();
		self::assets();
		$page = self::page_language();
		$cfg  = array(
			'rest'   => esc_url_raw( rest_url( self::NS . '/chat/' ) ),
			'role'   => $role,
			'token'  => $token,
			'inline' => $inline,
			'lang'   => $page,
			'source' => self::site_language(),
			'max'    => self::MAX,
		);
		$r     = self::readable( $s['color'] );
		$class = 'visitor' === $role && ! $inline ? ' trrc-s-pill trrc-side-' . $s['side'] . ' trrc-w-card' : '';
		$style = 'visitor' === $role ? '--trrc:' . $s['color'] . ';--trrc-on:' . $r[0] . ';--trrc-link:' . $r[1] : '';
		$h     = '<div class="trrc' . ( $inline ? ' trrc-inline' : '' ) . ( 'agent' === $role ? ' trrc-agent' : '' ) . esc_attr( $class ) . '"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . ' data-trrc="' . esc_attr( (string) wp_json_encode( $cfg ) ) . '"' . ( $chat ? ' data-chat="' . (int) $chat . '"' : '' ) . '>';
		if ( ! $inline ) {
			$h .= '<button type="button" class="trrc-open" aria-expanded="false" aria-controls="trrc-box">' . self::svg() . '<span class="trrc-open-t">' . esc_html__( 'Chat', 'translate-rocket' ) . '</span><span class="trrc-badge" hidden></span></button>';
		}
		$h .= '<section class="trrc-box" id="trrc-box"' . ( $inline ? '' : ' hidden' ) . ' aria-label="' . esc_attr__( 'Chat', 'translate-rocket' ) . '">';
		if ( ! $inline ) {
			$h .= '<header class="trrc-head"><strong>' . esc_html__( 'Chat with us', 'translate-rocket' ) . '</strong><button type="button" class="trrc-x" aria-label="' . esc_attr__( 'Close the chat', 'translate-rocket' ) . '">&times;</button></header>';
		}
		if ( 'visitor' === $role ) {
			$h .= '<p class="trrc-hello">' . esc_html( $s['hello'] ) . '</p>';
		}
		$h .= '<div class="trrc-log notranslate" translate="no" aria-live="polite" tabindex="0"></div>';
		if ( 'visitor' === $role ) {
			$h .= '<form class="trrc-start" novalidate>';
			$h .= '<label class="trrc-f"><span>' . esc_html__( 'Your name', 'translate-rocket' ) . '</span><input type="text" name="name" maxlength="100" autocomplete="name" required></label>';
			if ( $s['email'] ) {
				$h .= '<label class="trrc-f"><span>' . esc_html__( 'Your e-mail (optional: to be told when we answer)', 'translate-rocket' ) . '</span><input type="email" name="email" maxlength="190" autocomplete="email"></label>';
			}
			$h .= '<label class="trrc-f"><span>' . esc_html__( 'You write in', 'translate-rocket' ) . '</span><select name="lang" class="notranslate" translate="no">';
			foreach ( self::site_languages() as $l ) {
				$h .= '<option value="' . esc_attr( $l ) . '"' . selected( $l, $page, false ) . '>' . esc_html( self::language_name( $l ) ) . '</option>';
			}
			$h .= '</select></label>';
			$h .= '<label class="trrc-f"><span>' . esc_html__( 'Your message', 'translate-rocket' ) . '</span><textarea name="message" rows="3" maxlength="' . (int) self::MAX . '" required></textarea></label>';
			$h .= '<label class="trrc-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>';
			$pp = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
			$h .= '<p class="trrc-small">' . esc_html__( 'Your message may be translated automatically and is kept so that we can answer you.', 'translate-rocket' ) . ( $pp ? ' <a href="' . esc_url( $pp ) . '">' . esc_html__( 'Privacy', 'translate-rocket' ) . '</a>' : '' ) . '</p>';
			$h .= '<button type="submit" class="trrc-send">' . esc_html__( 'Send', 'translate-rocket' ) . '</button></form>';
		}
		$id = 'trrc-text' . ( $chat ? '-' . (int) $chat : '' );
		$h .= '<form class="trrc-reply" hidden><label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html__( 'Your message', 'translate-rocket' ) . '</label><textarea id="' . esc_attr( $id ) . '" name="text" rows="2" maxlength="' . (int) self::MAX . '" placeholder="' . esc_attr__( 'Write here…', 'translate-rocket' ) . '" required></textarea><button type="submit" class="trrc-send">' . esc_html__( 'Send', 'translate-rocket' ) . '</button></form>';
		$h .= '<p class="trrc-note" role="status"></p>';
		if ( 'visitor' === $role ) {
			$h .= '<p class="trrc-again" hidden><button type="button" class="trrc-new">' . esc_html__( 'Start a new conversation', 'translate-rocket' ) . '</button></p>';
		}
		// Words the script shows: here, in the page, to be translated with it.
		$words = array(
			'sending'  => __( 'Sending…', 'translate-rocket' ),
			'failed'   => __( 'The message did not go through. Try again.', 'translate-rocket' ),
			'slow'     => __( 'Too many messages in a short time: wait a moment.', 'translate-rocket' ),
			'needs'    => __( 'Write your name and your message.', 'translate-rocket' ),
			'sent'     => __( 'Sent. We answer here as soon as we can: you can come back to this page later.', 'translate-rocket' ),
			'closed'   => __( 'This conversation is closed.', 'translate-rocket' ),
			'original' => __( 'Show the original', 'translate-rocket' ),
			'transl'   => __( 'Show the translation', 'translate-rocket' ),
			'asis'     => __( 'not translated', 'translate-rocket' ),
			'gone'     => __( 'This conversation is no longer here.', 'translate-rocket' ),
		);
		$h .= '<span class="trrc-words" hidden>';
		foreach ( $words as $k => $w ) {
			$h .= '<span data-w="' . esc_attr( $k ) . '">' . esc_html( $w ) . '</span>';
		}
		$h .= '</span></section></div>';
		return $h;
	}

	/* ------------------------------------------------------------- the three requests */

	public static function routes(): void {
		foreach ( array( 'start', 'list', 'send' ) as $r ) {
			register_rest_route(
				self::NS,
				'/chat/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'rest_' . $r ),
					'permission_callback' => '__return_true', // anyone may write; each conversation is reached only with its own 32-letter key
				)
			);
		}
	}

	/** So many times in so many seconds, and no more. */
	private static function limited( string $key, int $max, int $window ): bool {
		$key = 'trrocket_chat_' . md5( $key );
		// 1.8.83 (security review): read and written under a lock, or requests sent at the same moment all read the
		// same count and pass together. Without the lock (a busy database) the answer is «wait».
		if ( ! self::lock( $key ) ) {
			return true;
		}
		$n    = (int) get_transient( $key );
		$full = $n >= $max;
		if ( ! $full ) {
			set_transient( $key, $n + 1, $window );
		}
		self::unlock( $key );
		return $full;
	}

	/** A lock of the database with this name, waited for at most three seconds. */
	private static function lock( string $name ): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$got   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', substr( $wpdb->prefix . $name, 0, 64 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $quiet );
		// «0» is a lock someone else still holds. A database without locks (SQLite) answers nothing or something of its
		// own: there the count goes on as before.
		return '0' !== (string) $got;
	}

	private static function unlock( string $name ): void {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', substr( $wpdb->prefix . $name, 0, 64 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $quiet );
	}

	private static function fail( string $code, int $status ): \WP_Error {
		return new \WP_Error( 'trrc_' . $code, $code, array( 'status' => $status ) );
	}

	/** A language code a browser or a form may send. */
	private static function clean_lang( string $l ): string {
		$l = strtolower( str_replace( '_', '-', trim( $l ) ) );
		return preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $l ) ? $l : '';
	}

	/**
	 * A visitor starts a conversation.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public static function rest_start( $r ) {
		nocache_headers();
		if ( ! self::working() ) {
			return self::fail( 'off', 403 );
		}
		$s = self::settings();
		if ( '' !== trim( (string) $r->get_param( 'website' ) ) ) {
			return array( 'token' => '' ); // a robot filled the hidden field: it is told nothing
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( self::limited( 'start-ip-' . $ip, 5, HOUR_IN_SECONDS ) || self::limited( 'start-all-' . gmdate( 'YmdHi' ), 30, 120 ) ) {
			return self::fail( 'slow', 429 );
		}
		$name = mb_substr( sanitize_text_field( (string) $r->get_param( 'name' ) ), 0, 100 );
		$text = mb_substr( trim( sanitize_textarea_field( (string) $r->get_param( 'message' ) ) ), 0, self::MAX );
		if ( '' === $name || '' === $text ) {
			return self::fail( 'needs', 400 );
		}
		$lang = self::clean_lang( (string) $r->get_param( 'lang' ) );
		if ( '' === $lang ) {
			$lang = self::site_language();
		}
		$email = $s['email'] ? sanitize_email( (string) $r->get_param( 'email' ) ) : '';
		$email = is_email( $email ) ? $email : '';
		$page  = esc_url_raw( (string) $r->get_param( 'page' ) );
		if ( '' === $page || wp_parse_url( $page, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$page = home_url( '/' );
		}
		$page = mb_substr( remove_query_arg( array( 'trrf', 'trrf_a' ), $page ), 0, 191 );
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$tok = wp_generate_password( 32, false );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::chats(),
			array(
				'token'       => $tok,
				'agent_token' => wp_generate_password( 32, false ),
				'name'        => $name,
				'email'       => $email,
				'lang'        => $lang,
				'agent_lang'  => $s['lang'],
				'page'        => $page,
				'created'     => $now,
				'updated'     => $now,
			)
		);
		if ( ! $ok ) {
			return self::fail( 'failed', 500 );
		}
		$chat = self::chat( (int) $wpdb->insert_id );
		$id   = self::add( $chat, 'visitor', $text );
		self::tell_owner( self::chat( (int) $chat->id ), $id );
		return array( 'token' => $tok );
	}

	/**
	 * The messages after one already seen.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public static function rest_list( $r ) {
		nocache_headers();
		$role = '';
		$chat = self::find( $r, $role );
		if ( ! $chat ) {
			return self::fail( 'gone', 404 );
		}
		global $wpdb;
		$after = max( 0, (int) $r->get_param( 'after' ) );
		$t     = self::msgs();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE chat_id = %d AND id > %d ORDER BY id ASC LIMIT 300", $chat->id, $after ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out   = array();
		$max   = $after;
		foreach ( $rows as $m ) {
			$max   = max( $max, (int) $m->id );
			$out[] = self::shape( $m, $role );
		}
		$col = 'agent' === $role ? 'seen_a' : 'seen_v';
		// «peek» is the closed bubble asking whether there is something new: that is not reading.
		if ( ! $r->get_param( 'peek' ) && $max > (int) $chat->$col ) {
			$wpdb->update( self::chats(), array( $col => $max ), array( 'id' => $chat->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'status'   => (int) $chat->status,
			'unread'   => max( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE chat_id = %d AND id > %d AND sender <> %s", $chat->id, (int) $chat->$col, $role ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			'messages' => $out,
		);
	}

	/**
	 * A message from either side.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public static function rest_send( $r ) {
		nocache_headers();
		$role = '';
		$chat = self::find( $r, $role );
		if ( ! $chat ) {
			return self::fail( 'gone', 404 );
		}
		if ( self::by_premium() ) {
			return self::fail( 'off', 403 );
		}
		// 1.8.83: turned off, the chat takes no more messages from visitors; the owner can still answer the open conversations.
		if ( 'visitor' === $role && ! self::settings()['on'] ) {
			return self::fail( 'off', 403 );
		}
		if ( 0 !== (int) $chat->status ) {
			return self::fail( 'closed', 410 );
		}
		// 1.8.83: a visitor writes less often than the owner may answer, and one address cannot spread over many conversations.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( self::limited( 'msg-' . $chat->id . '-' . $role, 'visitor' === $role ? 15 : 30, 10 * MINUTE_IN_SECONDS )
			|| ( 'visitor' === $role && self::limited( 'msg-ip-' . $ip, 30, 10 * MINUTE_IN_SECONDS ) ) ) {
			return self::fail( 'slow', 429 );
		}
		$text = mb_substr( trim( sanitize_textarea_field( (string) $r->get_param( 'text' ) ) ), 0, self::MAX );
		if ( '' === $text ) {
			return self::fail( 'needs', 400 );
		}
		$id = self::add( $chat, $role, $text );
		if ( 'visitor' === $role ) {
			self::tell_owner( self::chat( (int) $chat->id ), $id );
		} else {
			self::tell_visitor( $chat, $id );
		}
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::msgs() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		return array( 'message' => self::shape( $m, $role ) );
	}

	/**
	 * The conversation a request speaks of, and who is speaking.
	 *
	 * @param \WP_REST_Request $r    Request.
	 * @param string           $role Filled: visitor or agent.
	 * @return object|null
	 */
	private static function find( $r, string &$role ) {
		if ( (int) get_option( self::DB_OPT ) < self::DB_VER ) {
			return null;
		}
		global $wpdb;
		$t = self::chats();
		$a = preg_replace( '/[^A-Za-z0-9]/', '', (string) $r->get_param( 'a' ) );
		if ( 32 === strlen( (string) $a ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE agent_token = %s", $a ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( $row ) {
				$role = 'agent';
				return $row;
			}
			return null;
		}
		$v = preg_replace( '/[^A-Za-z0-9]/', '', (string) $r->get_param( 't' ) );
		if ( 32 === strlen( (string) $v ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $v ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( $row ) {
				$role = 'visitor';
				return $row;
			}
		}
		return null;
	}

	/** @return object|null */
	public static function chat( int $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::chats() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A message is kept, translated for the other side when it is in the chat's foreign language.
	 *
	 * @param object $chat Conversation.
	 */
	private static function add( $chat, string $role, string $text ): int {
		global $wpdb;
		$from  = 'visitor' === $role ? (string) $chat->lang : (string) $chat->agent_lang;
		$to    = 'visitor' === $role ? (string) $chat->agent_lang : (string) $chat->lang;
		$shown = self::translated_pair( $from, $to ) ? self::translate( $text, $from, $to ) : '';
		$now   = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::msgs(),
			array(
				'chat_id'   => (int) $chat->id,
				'sender'    => $role,
				'body'      => $text,
				'shown'     => $shown,
				'lang_from' => $from,
				'lang_to'   => $to,
				'created'   => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::chats(),
			array(
				'updated'                               => $now,
				'last_id'                               => $id,
				'last_from'                             => $role,
				'agent' === $role ? 'seen_a' : 'seen_v' => $id,
			),
			array( 'id' => (int) $chat->id )
		);
		return $id;
	}

	/**
	 * A message as one side reads it.
	 *
	 * @param object $m Row.
	 * @return array<string,mixed>
	 */
	private static function shape( $m, string $role ): array {
		$mine  = $m->sender === $role;
		$same  = (string) $m->lang_from === (string) $m->lang_to;
		$shown = (string) $m->shown;
		return array(
			'id'    => (int) $m->id,
			'mine'  => $mine,
			// What I wrote is shown as I wrote it; what the other wrote, as translated for me.
			'text'  => $mine || '' === $shown ? (string) $m->body : $shown,
			// The other face of the same message: the original of what I read, the translation of what I wrote.
			'other' => $mine ? $shown : ( '' === $shown ? '' : (string) $m->body ),
			'asis'  => ! $same && '' === $shown,
			'time'  => str_replace( ' ', 'T', (string) $m->created ) . 'Z',
		);
	}

	/* ------------------------------------------------------------- telling the two sides */

	/**
	 * A fixed sentence in the visitor's language: translated once by the engine when it is the chat's foreign
	 * language, then kept. English otherwise.
	 */
	private static function phrase( string $en, string $lang ): string {
		if ( 'en' === substr( $lang, 0, 2 ) || self::settings()['foreign'] !== $lang ) {
			return $en;
		}
		$all = (array) get_option( self::PHRASE, array() );
		$k   = md5( $en );
		if ( isset( $all[ $lang ][ $k ] ) ) {
			return (string) $all[ $lang ][ $k ];
		}
		$t = self::translate( $en, 'en', $lang );
		if ( '' === $t ) {
			return $en;
		}
		$all[ $lang ][ $k ] = $t;
		update_option( self::PHRASE, $all, false );
		return $t;
	}

	/** The owner's private link: the conversation from the phone, without logging in. */
	public static function agent_link( $chat ): string {
		return add_query_arg( 'trrf_a', (string) $chat->agent_token, home_url( '/' ) );
	}

	/**
	 * An e-mail to the owner: the message translated, the original, where to answer.
	 *
	 * @param object|null $chat Conversation.
	 */
	private static function tell_owner( $chat, int $msg ): void {
		$s = self::settings();
		if ( ! $chat || ! $s['notify'] || self::limited( 'mail-owner-' . $chat->id, 1, 120 ) ) {
			return;
		}
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::msgs() . ' WHERE id = %d', $msg ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $m ) {
			return;
		}
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$lang = self::language_name( (string) $chat->lang );
		/* translators: 1: site name, 2: visitor's name, 3: language */
		$subject = sprintf( __( '[%1$s] Chat: %2$s wrote to you (%3$s)', 'translate-rocket' ), $site, (string) $chat->name, $lang );
		$body    = array();
		if ( '' !== (string) $m->shown ) {
			$body[] = (string) $m->shown;
			$body[] = '';
			/* translators: %s: language */
			$body[] = sprintf( __( 'As written, in %s:', 'translate-rocket' ), $lang );
		}
		$body[] = (string) $m->body;
		$body[] = '';
		$body[] = __( 'Answer here:', 'translate-rocket' );
		$body[] = add_query_arg( array( 'page' => self::SLUG, 'chat' => (int) $chat->id ), admin_url( 'admin.php' ) );
		$body[] = '';
		$body[] = __( 'From the phone, without logging in (a private link: do not forward it):', 'translate-rocket' );
		$body[] = self::agent_link( $chat );
		if ( '' !== (string) $chat->email ) {
			$body[] = '';
			$body[] = __( 'Their e-mail:', 'translate-rocket' ) . ' ' . (string) $chat->email;
		}
		wp_mail( $s['mail'], $subject, implode( "\n", $body ) );
	}

	/**
	 * An e-mail to the visitor who left an address: the answer (translated when it is in the chat's foreign
	 * language), and where to write back. At most one every five minutes.
	 *
	 * @param object $chat Conversation.
	 */
	private static function tell_visitor( $chat, int $msg ): void {
		if ( '' === (string) $chat->email || self::limited( 'mail-visitor-' . $chat->id, 1, 300 ) ) {
			return;
		}
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::msgs() . ' WHERE id = %d', $msg ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $m ) {
			return;
		}
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$lang = (string) $chat->lang;
		$link = add_query_arg( 'trrf', (string) $chat->token, (string) $chat->page );
		$body = array();
		if ( '' !== (string) $m->shown ) {
			$body[] = (string) $m->shown;
			$body[] = '';
			$body[] = self::phrase( 'As we wrote it:', $lang );
		}
		$body[] = (string) $m->body;
		$body[] = '';
		$body[] = self::phrase( 'To answer, write here:', $lang );
		$body[] = $link;
		wp_mail( (string) $chat->email, '[' . $site . '] ' . self::phrase( 'We answered your message', $lang ), implode( "\n", $body ) );
	}

	/* ------------------------------------------------------------- keeping the house */

	/** Conversations older than the days chosen go away. */
	public static function daily(): void {
		if ( (int) get_option( self::DB_OPT ) < self::DB_VER ) {
			return;
		}
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::settings()['days'] * DAY_IN_SECONDS );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::chats() . ' WHERE updated < %s LIMIT 500', $cut ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			self::remove( $id );
		}
	}

	public static function remove( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::msgs(), array( 'chat_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::chats(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** «Delete» was pressed. */
	public static function delete(): void {
		check_admin_referer( self::DEL );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'translate-rocket' ) );
		}
		self::remove( absint( wp_unslash( $_POST['chat'] ?? 0 ) ) );
		wp_safe_redirect( add_query_arg( 'deleted', 1, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/** «Close» or «Open again» was pressed. */
	public static function state(): void {
		check_admin_referer( self::STATE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'translate-rocket' ) );
		}
		global $wpdb;
		$id = absint( wp_unslash( $_POST['chat'] ?? 0 ) );
		$wpdb->update( self::chats(), array( 'status' => empty( $_POST['close'] ) ? 0 : 1 ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_safe_redirect( add_query_arg( 'chat', $id, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/** Everything goes when the plugin is deleted (called from uninstall.php). */
	public static function uninstall(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::msgs() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::chats() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		delete_option( self::OPT );
		delete_option( self::DB_OPT );
		delete_option( self::PHRASE );
		delete_option( self::USED );
		wp_clear_scheduled_hook( self::CRON );
	}

	/* ------------------------------------------------------------- privacy tools of WordPress */

	public static function exporters( array $list ): array {
		$list['trrocket-chat'] = array(
			'exporter_friendly_name' => __( 'TranslateRocket: chat', 'translate-rocket' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $list;
	}

	public static function erasers( array $list ): array {
		$list['trrocket-chat'] = array(
			'eraser_friendly_name' => __( 'TranslateRocket: chat', 'translate-rocket' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $list;
	}

	/**
	 * @return int[]
	 */
	private static function of( string $email ): array {
		if ( (int) get_option( self::DB_OPT ) < self::DB_VER ) {
			return array();
		}
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::chats() . ' WHERE email = %s', $email ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	public static function export( string $email ): array {
		global $wpdb;
		$data = array();
		foreach ( self::of( $email ) as $id ) {
			$c    = self::chat( $id );
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::msgs() . ' WHERE chat_id = %d ORDER BY id', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$text = array();
			foreach ( $rows as $m ) {
				$text[] = $m->created . ' ' . $m->sender . ': ' . $m->body;
			}
			$data[] = array(
				'group_id'    => 'trrocket-chat',
				'group_label' => __( 'Chat', 'translate-rocket' ),
				'item_id'     => 'trrocket-chat-' . $id,
				'data'        => array(
					array( 'name' => __( 'Name', 'translate-rocket' ), 'value' => (string) $c->name ),
					array( 'name' => __( 'Language', 'translate-rocket' ), 'value' => (string) $c->lang ),
					array( 'name' => __( 'Page', 'translate-rocket' ), 'value' => (string) $c->page ),
					array( 'name' => __( 'Messages', 'translate-rocket' ), 'value' => implode( "\n", $text ) ),
				),
			);
		}
		return array( 'data' => $data, 'done' => true );
	}

	public static function erase( string $email ): array {
		$ids = self::of( $email );
		foreach ( $ids as $id ) {
			self::remove( $id );
		}
		return array( 'items_removed' => count( $ids ), 'items_retained' => false, 'messages' => array(), 'done' => true );
	}

	/* ------------------------------------------------------------- the owner's screen */

	public static function menu(): void {
		add_submenu_page( 'translate-rocket', __( 'Chat with visitors', 'translate-rocket' ), __( 'Chat', 'translate-rocket' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * 100 conversations of the owner's list, newest first, from $offset (17/12/2026: the first block and «Load more»,
	 * through Admin::ajax_more_rows()). One query for the block: counts and last message come with each row.
	 *
	 * @return array{html:string,next:int,total:int,more:bool}
	 */
	public static function admin_block( int $offset, int $open = 0 ): array {
		global $wpdb;
		if ( (int) get_option( self::DB_OPT ) < self::DB_VER ) {
			return array( 'html' => '', 'next' => 0, 'total' => 0, 'more' => false );
		}
		$a     = self::chats();
		$b     = self::msgs();
		$per   = Admin::MORE_BLOCK;
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.*, (SELECT COUNT(*) FROM {$b} m WHERE m.chat_id = c.id AND m.sender = 'visitor' AND m.id > c.seen_a) AS news, (SELECT m2.body FROM {$b} m2 WHERE m2.id = c.last_id) AS last_body, (SELECT m3.shown FROM {$b} m3 WHERE m3.id = c.last_id) AS last_shown FROM {$a} c ORDER BY c.updated DESC, c.id DESC LIMIT %d OFFSET %d", $per, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$a}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$base  = admin_url( 'admin.php?page=' . self::SLUG );
		$html  = '';
		foreach ( $rows as $c ) {
			$last  = 'visitor' === $c->last_from && '' !== (string) $c->last_shown ? (string) $c->last_shown : (string) $c->last_body;
			$html .= '<li class="' . ( (int) $c->id === $open ? 'is-open' : '' ) . ( (int) $c->news ? ' is-new' : '' ) . '"><a href="' . esc_url( add_query_arg( 'chat', (int) $c->id, $base ) . '#trrocket-chat-thread' ) . '"><strong>' . esc_html( (string) $c->name ) . '</strong> <span class="trrocket-chat-lang">' . esc_html( self::language_name( (string) $c->lang ) ) . '</span>';
			if ( (int) $c->news ) {
				$html .= ' <span class="trrocket-chat-news">' . (int) $c->news . '</span>';
			}
			if ( (int) $c->status ) {
				$html .= ' <span class="trrocket-chat-closed">' . esc_html__( 'closed', 'translate-rocket' ) . '</span>';
			}
			/* translators: %s: how long ago, e.g. «5 minutes» */
			$html .= '<em>' . esc_html( ( 'agent' === $c->last_from ? __( 'You', 'translate-rocket' ) . ': ' : '' ) . wp_html_excerpt( $last, 70, '…' ) ) . '</em><small>' . esc_html( sprintf( __( '%s ago', 'translate-rocket' ), human_time_diff( (int) strtotime( $c->updated . ' UTC' ) ) ) ) . '</small></a></li>';
		}
		$next = $offset + count( $rows );
		return array( 'html' => $html, 'next' => $next, 'total' => $total, 'more' => $next < $total );
	}

	public static function render(): void {
		global $wpdb;
		$s    = self::settings();
		$base = admin_url( 'admin.php?page=' . self::SLUG );
		// 17/12/2026: the list's style (its own scroll box) came only with an open conversation: with none open, 100 bare links.
		wp_enqueue_style( 'trrocket-chat', TRROCKET_URL . 'assets/css/chat.css', array(), Plugin::asset_ver( 'assets/css/chat.css' ) );
		echo '<div class="wrap trrocket-wrap">';
		Admin::header( self::SLUG );
		echo '<h1 class="trr-page-title">' . esc_html__( 'Chat with visitors', 'translate-rocket' ) . '</h1>';
		echo '<p class="trrocket-tagline">' . esc_html__( 'A small chat at the bottom of your pages. Choose one foreign language: whoever writes in it, you read in yours, and your answers reach them in theirs. Messages in other languages arrive as they were written.', 'translate-rocket' ) . '</p>';
		if ( self::by_premium() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'TranslateRocket Premium is active: its chat, in every language, is the one your visitors see. This one is off.', 'translate-rocket' ) . '</p></div>';
		}
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'translate-rocket' ) . '</p></div>';
		}
		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Conversation deleted.', 'translate-rocket' ) . '</p></div>';
		}
		if ( $s['on'] && ! Registry::ordered() ) {
			echo '<div class="notice notice-warning inline"><p>';
			printf(
				/* translators: %s: link to the AI screen */
				wp_kses( __( 'No translation engine is set up yet: messages arrive as they were written. Add one on %s (several are free).', 'translate-rocket' ), array( 'a' => array( 'href' => array() ) ) ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-ai' ) ) . '">' . esc_html__( 'AI', 'translate-rocket' ) . '</a>'
			);
			echo '</p></div>';
		}

		// Conversations.
		if ( (int) get_option( self::DB_OPT ) >= self::DB_VER ) {
			// 17/12/2026 (Federico: «metterne tipo 100 e poi load more»): the 100 newest, as before, and now «Load more» for the
			// older ones (they could not be opened at all past the 100th).
			$open  = absint( wp_unslash( $_GET['chat'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$primo = self::admin_block( 0, $open );
			$rows  = '' !== $primo['html'];
			echo '<div class="trrocket-card trrocket-chat-card" id="trrocket-chat-list"><h2>' . esc_html__( 'Conversations', 'translate-rocket' ) . '</h2>';
			if ( ! $rows ) {
				echo '<p class="description">' . esc_html__( 'No conversation yet. When a visitor writes, it appears here and you are told by e-mail.', 'translate-rocket' ) . '</p>';
			} else {
				echo '<div class="trrocket-chat-cols"><div class="trrocket-chat-side"><ul class="trrocket-chat-list" id="trrocket-chat-ul"' . Admin::more_attrs( 'chat', array( 'open' => $open ), $primo ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_attrs().
				echo $primo['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in admin_block().
				echo '</ul>' . Admin::more_bar( 'trrocket-chat-ul' ) . '</div><div class="trrocket-chat-thread" id="trrocket-chat-thread">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_bar().
				$c = $open ? self::chat( $open ) : null;
				if ( $c ) {
					echo '<p class="trrocket-chat-who"><strong>' . esc_html( (string) $c->name ) . '</strong> · ' . esc_html( self::language_name( (string) $c->lang ) );
					if ( '' !== (string) $c->email ) {
						echo ' · <a href="' . esc_url( 'mailto:' . $c->email ) . '">' . esc_html( (string) $c->email ) . '</a>';
					}
					echo ' · <a href="' . esc_url( (string) $c->page ) . '" target="_blank" rel="noopener">' . esc_html__( 'the page they wrote from', 'translate-rocket' ) . '</a></p>';
					if ( ! self::translated_pair( (string) $c->lang, (string) $c->agent_lang ) && (string) $c->lang !== (string) $c->agent_lang ) {
						/* translators: %s: the foreign language chosen for the chat */
						echo '<p class="description">' . esc_html( sprintf( __( 'This visitor writes in a language the chat does not translate (it translates %s): their messages and your answers go as they are written. TranslateRocket Premium translates every language.', 'translate-rocket' ), self::language_name( $s['foreign'] ) ) ) . ' ' . \TranslateRocket\Admin\PremiumNote::trial( '', false ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trial()
					}
					echo self::markup( true, 'agent', (string) $c->agent_token, (int) $c->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in markup()
					echo '<div class="trrocket-chat-acts"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::STATE ) . '"><input type="hidden" name="chat" value="' . (int) $c->id . '">';
					wp_nonce_field( self::STATE );
					echo (int) $c->status ? '<button type="submit" class="button">' . esc_html__( 'Open it again', 'translate-rocket' ) . '</button>' : '<input type="hidden" name="close" value="1"><button type="submit" class="button">' . esc_html__( 'Close the conversation', 'translate-rocket' ) . '</button>';
					echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return window.confirm(this.getAttribute(\'data-sure\'))" data-sure="' . esc_attr__( 'Delete this conversation and all its messages? It cannot be undone.', 'translate-rocket' ) . '"><input type="hidden" name="action" value="' . esc_attr( self::DEL ) . '"><input type="hidden" name="chat" value="' . (int) $c->id . '">';
					wp_nonce_field( self::DEL );
					echo '<button type="submit" class="button">' . esc_html__( 'Delete', 'translate-rocket' ) . '</button></form>';
					echo '<details class="trrocket-chat-phone"><summary>' . esc_html__( 'Answer from the phone', 'translate-rocket' ) . '</summary><p class="description">' . esc_html__( 'A private link to this conversation, without logging in. Do not forward it: whoever has it can answer as you.', 'translate-rocket' ) . '</p><input type="text" readonly class="large-text code" value="' . esc_attr( self::agent_link( $c ) ) . '" onfocus="this.select()" aria-label="' . esc_attr__( 'Private link', 'translate-rocket' ) . '"></details></div>';
				} else {
					echo '<p class="description">' . esc_html__( 'Choose a conversation to read it and answer.', 'translate-rocket' ) . '</p>';
				}
				echo '</div></div>';
			}
			echo '</div>';
		}

		// Settings.
		$langs = self::site_languages();
		echo '<div class="trrocket-card" id="trrocket-chat-set"><h2>' . esc_html__( 'Settings', 'translate-rocket' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '">';
		echo '<p><label><input type="checkbox" name="chat_on" value="1"' . checked( $s['on'], true, false ) . '> <strong>' . esc_html__( 'Turn the chat on', 'translate-rocket' ) . '</strong></label></p>';
		echo '<p><label for="trrocket-chat-where">' . esc_html__( 'Where visitors see it', 'translate-rocket' ) . '</label><br><select name="chat_where" id="trrocket-chat-where"><option value="all"' . selected( $s['where'], 'all', false ) . '>' . esc_html__( 'A button at the bottom of every page', 'translate-rocket' ) . '</option><option value="shortcode"' . selected( $s['where'], 'shortcode', false ) . '>' . esc_html__( 'Only where I put the shortcode [translaterocket_chat]', 'translate-rocket' ) . '</option></select></p>';
		echo '<p><label for="trrocket-chat-lang">' . esc_html__( 'The language you read and answer in', 'translate-rocket' ) . '</label><br><select name="chat_lang" id="trrocket-chat-lang">';
		foreach ( $langs as $l ) {
			echo '<option value="' . esc_attr( $l ) . '"' . selected( $s['lang'], $l, false ) . '>' . esc_html( self::language_name( $l ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="trrocket-chat-foreign"><strong>' . esc_html__( 'The foreign language the chat translates', 'translate-rocket' ) . '</strong></label><br><select name="chat_foreign" id="trrocket-chat-foreign">';
		if ( count( $langs ) < 2 ) {
			echo '<option value="">' . esc_html__( 'Add a language to your site first', 'translate-rocket' ) . '</option>';
		}
		foreach ( $langs as $l ) {
			if ( $l !== $s['lang'] ) {
				echo '<option value="' . esc_attr( $l ) . '"' . selected( $s['foreign'], $l, false ) . '>' . esc_html( self::language_name( $l ) ) . '</option>';
			}
		}
		echo '</select><br><span class="description">' . esc_html__( 'The language most of your foreign visitors speak. Messages in it are translated both ways; the others arrive as written. TranslateRocket Premium translates every language.', 'translate-rocket' ) . '</span></p>';
		echo '<p><label for="trrocket-chat-hello">' . esc_html__( 'The line of welcome (write it in the language of your site: it is translated with the pages)', 'translate-rocket' ) . '</label><br><input type="text" class="large-text" maxlength="200" name="chat_hello" id="trrocket-chat-hello" value="' . esc_attr( $s['hello'] ) . '"></p>';
		echo '<p><label for="trrocket-chat-color">' . esc_html__( 'Colour', 'translate-rocket' ) . '</label> <input type="color" name="chat_color" id="trrocket-chat-color" value="' . esc_attr( $s['color'] ) . '"> &nbsp; <label for="trrocket-chat-side">' . esc_html__( 'Side of the screen', 'translate-rocket' ) . '</label> <select name="chat_side" id="trrocket-chat-side"><option value="right"' . selected( $s['side'], 'right', false ) . '>' . esc_html__( 'Right', 'translate-rocket' ) . '</option><option value="left"' . selected( $s['side'], 'left', false ) . '>' . esc_html__( 'Left', 'translate-rocket' ) . '</option></select></p>';
		echo '<p><label><input type="checkbox" name="chat_notify" value="1"' . checked( $s['notify'], true, false ) . '> ' . esc_html__( 'Tell me by e-mail when a visitor writes', 'translate-rocket' ) . '</label><br><label class="screen-reader-text" for="trrocket-chat-mail">' . esc_html__( 'E-mail address', 'translate-rocket' ) . '</label><input type="email" class="regular-text" name="chat_mail" id="trrocket-chat-mail" value="' . esc_attr( $s['mail'] ) . '"></p>';
		echo '<p><label><input type="checkbox" name="chat_email" value="1"' . checked( $s['email'], true, false ) . '> ' . esc_html__( 'Ask the visitor for an e-mail (optional for them), to tell them when you answer', 'translate-rocket' ) . '</label></p>';
		echo '<p><label for="trrocket-chat-days">' . esc_html__( 'Delete conversations after so many days without messages', 'translate-rocket' ) . '</label><br><input type="number" min="7" max="730" class="small-text" name="chat_days" id="trrocket-chat-days" value="' . (int) $s['days'] . '"></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'translate-rocket' ) . '</button></p></form></div>';
		echo '</div>';
	}
}
