<?php
/**
 * «Visitors suggest a better translation» (24/12/2026): what is kept, what is accepted, what an approval does.
 *
 * A visitor who reads a clumsy sentence on a translated page writes a better one; nothing changes on the site until the
 * owner approves it. Off by default. Everything that arrives is untrusted text: it is checked here, whoever calls.
 * No account, no name, no e-mail, no IP address is kept: only the sentence, the proposal and an optional note.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Frontend\InlineText;
use TranslateRocket\Frontend\ScriptData;

defined( 'ABSPATH' ) || exit;

/**
 * The suggestions.
 */
final class Suggestions {

	const OPT    = 'trrocket_suggest';
	const DB_OPT = 'trrocket_suggest_db';
	const DB_VER = 1;
	const CRON   = 'trrocket_suggest_daily';
	const SALT   = 'trrocket_suggest_salt';
	const MAILED = 'trrocket_suggest_mailed';

	const PENDING   = 0;
	const APPROVED  = 1;
	const DISCARDED = 2;

	/** Letters of the longest sentence a visitor can work on, and of the longest proposal. */
	const MAX_TEXT = 2000;
	const MAX_NOTE = 300;

	/** Suggestions waiting, at most: a flood fills this and stops. */
	const MAX_PENDING = 500;

	/** Proposals waiting for the same sentence, at most: one sentence cannot take the whole list. */
	const MAX_EACH = 10;

	/** Days a suggestion waits, and days a decided one is remembered (so the owner is not asked twice). */
	const KEEP_PENDING = 180;
	const KEEP_DECIDED = 90;

	/** The white space the page and the server do not count when they compare a sentence. Same list in the script. */
	const BLANKS = '/[\s\x{00a0}\x{1680}\x{2000}-\x{200b}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}\x{feff}]+/u';

	/**
	 * Hook into WordPress. Until the function is turned on, nothing here runs.
	 */
	public static function boot(): void {
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
	}

	/* ------------------------------------------------------------------ settings and table */

	/**
	 * The settings, cleaned.
	 *
	 * @return array{on:bool,langs:string[],side:string,digest:bool,mail:string,exclude:string[]}
	 */
	public static function settings(): array {
		$s = get_option( self::OPT );
		$s = is_array( $s ) ? $s : array();
		return array(
			'on'      => ! empty( $s['on'] ),
			'langs'   => array_values( array_filter( array_map( 'strval', (array) ( $s['langs'] ?? array() ) ) ) ),
			'side'    => 'end' === ( $s['side'] ?? '' ) ? 'end' : 'start',
			'digest'  => ! empty( $s['digest'] ),
			'mail'    => is_email( (string) ( $s['mail'] ?? '' ) ) ? (string) $s['mail'] : '',
			'exclude' => array_values( array_filter( array_map( 'strval', (array) ( $s['exclude'] ?? array() ) ) ) ),
		);
	}

	/**
	 * Save the settings. The table is made the first time the function is turned on.
	 *
	 * @param array<string,mixed> $in As posted, unslashed.
	 */
	public static function save_settings( array $in ): void {
		$text  = static function ( string $k ) use ( $in ): string {
			return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : '';
		};
		$known = Plugin::instance()->router()->secondary_languages();
		$out   = array(
			'on'      => '' !== $text( 'on' ),
			'langs'   => array_values( array_intersect( $known, array_map( 'strval', array_filter( (array) ( $in['langs'] ?? array() ), 'is_scalar' ) ) ) ),
			'side'    => 'end' === $text( 'side' ) ? 'end' : 'start',
			'digest'  => '' !== $text( 'digest' ),
			'mail'    => sanitize_email( $text( 'mail' ) ),
			'exclude' => array(),
		);
		foreach ( preg_split( '/[\r\n]+/', $text( 'exclude' ) ) as $p ) {
			$p = trim( sanitize_text_field( $p ) );
			if ( '' !== $p && count( $out['exclude'] ) < 200 ) {
				$out['exclude'][] = '/' . ltrim( $p, '/' );
			}
		}
		$before = get_option( self::OPT );
		if ( $out['on'] ) {
			self::install();
		}
		update_option( self::OPT, $out, true );
		// The button is part of the page: the copies kept by a cache are made again, but only when it changes.
		$look = static function ( $s ): string {
			return empty( $s['on'] ) ? '' : (string) wp_json_encode( array( $s['langs'] ?? array(), $s['side'] ?? '', $s['exclude'] ?? array() ) );
		};
		if ( $look( $before ) !== $look( $out ) ) {
			Cache::flush();
		}
	}

	/**
	 * The languages the button is shown in: chosen by the owner and still on the site.
	 *
	 * @return string[]
	 */
	public static function languages(): array {
		$s = self::settings();
		return $s['on'] && self::installed() && ! Coexistence::on() ? array_values( array_intersect( Plugin::instance()->router()->secondary_languages(), $s['langs'] ) ) : array();
	}

	/**
	 * The table's name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'trrocket_suggestions';
	}

	/**
	 * Is the table there?
	 */
	public static function installed(): bool {
		return (int) get_option( self::DB_OPT ) >= self::DB_VER;
	}

	/**
	 * Make the table.
	 */
	public static function install(): void {
		global $wpdb;
		if ( ! self::installed() ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$t = self::table();
			// was: the translation the visitor saw. hits: how many visitors proposed the very same words.
			dbDelta(
				"CREATE TABLE {$t} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				string_id BIGINT UNSIGNED NOT NULL,
				language VARCHAR(20) NOT NULL,
				text_hash CHAR(40) NOT NULL,
				proposal TEXT NOT NULL,
				was TEXT NOT NULL,
				note TEXT NOT NULL,
				page VARCHAR(191) NOT NULL DEFAULT '',
				hits INT UNSIGNED NOT NULL DEFAULT 1,
				status TINYINT NOT NULL DEFAULT 0,
				created DATETIME NOT NULL,
				updated DATETIME NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY string_text (string_id,language,text_hash),
				KEY status (status,language)
			) {$wpdb->get_charset_collate()};"
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) {
				Logger::error( 'db', __( 'Database tables could not be created.', 'translate-rocket' ), $t );
				return;
			}
			update_option( self::DB_OPT, self::DB_VER, true );
		}
		self::book();
	}

	/**
	 * Book the daily round (again, after the plugin was switched off and on).
	 */
	public static function book(): void {
		if ( self::installed() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/* ------------------------------------------------------------------ comparing a sentence */

	/**
	 * A stored text as the page shows it: without the marks of links and bold words.
	 */
	public static function plain( string $text ): string {
		if ( InlineText::has_parts( $text ) ) {
			$text = (string) preg_replace( '#</?\d{1,3}/?>#', '', $text );
			$text = str_replace( '&lt;', '<', $text ); // as InlineText puts it in the page
		}
		return $text;
	}

	/**
	 * What two texts must share to be the same sentence: every letter, no white space (a line break of the page is no
	 * white space in one place and a space in another).
	 */
	public static function key( string $text ): string {
		return (string) preg_replace( self::BLANKS, '', $text );
	}

	/**
	 * The short number the script sends for a sentence it sees.
	 */
	public static function number( string $key ): string {
		return sprintf( '%08x', crc32( $key ) );
	}

	/**
	 * The sentences of a page a visitor can suggest for, by key. Only what the page was read to contain, and only its
	 * text: no address, no title for search engines, nothing the owner excluded or fixed in the glossary.
	 *
	 * @param string $page Page key (Router::current_page_key()).
	 * @param string $lang Language.
	 * @return array<string,object>
	 */
	public static function of_page( string $page, string $lang ): array {
		$out = array();
		if ( '' === $page || '/' !== $page[0] ) {
			return $out; // «[woocommerce emails]» and the like are not pages
		}
		foreach ( Strings::for_page_language( Strings::url_hash( $page ), $lang ) as $r ) {
			$original = (string) $r->original;
			$r->now   = (int) $r->status > 0 ? (string) $r->translation : '';
			if ( 'text' !== $r->type || self::length( $original ) > self::MAX_TEXT || self::length( $r->now ) > self::MAX_TEXT
				|| self::ambiguous( $original ) || self::ambiguous( $r->now ) || self::locked( $original, $lang ) ) {
				continue;
			}
			$k = self::key( self::plain( '' !== $r->now ? $r->now : $original ) );
			if ( '' === $k || ! preg_match( '/\p{L}/u', $k ) || ( isset( $out[ $k ] ) && '' === $r->now ) ) {
				continue;
			}
			$out[ $k ] = $r;
		}
		return $out;
	}

	/**
	 * A sentence whose own words would be taken for our marks when shown to a visitor: «see note [1]» with a link in it.
	 */
	private static function ambiguous( string $text ): bool {
		return InlineText::has_parts( $text ) && 1 === preg_match( '#\[/?\d{1,3}/?\]#', $text );
	}

	/**
	 * A text whose translation is decided elsewhere: excluded from translation, or fixed in the glossary.
	 */
	public static function locked( string $original, string $lang ): bool {
		if ( NoTranslate::text_excluded( $original ) ) {
			return true;
		}
		$o = trim( $original );
		foreach ( Settings::glossary( $lang ) as $term => $forced ) {
			if ( '' !== (string) $forced && trim( (string) $term ) === $o ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * For a visitor the marks are [1]…[/1]: «<1>» looks like a mistake.
	 */
	public static function to_visitor( string $text ): string {
		return InlineText::has_parts( $text ) ? str_replace( '&lt;', '<', (string) preg_replace( '#<(/?\d{1,3}/?)>#', '[$1]', $text ) ) : $text;
	}

	/**
	 * Letters in a text.
	 */
	public static function length( string $t ): int {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $t, 'UTF-8' ) : strlen( $t );
	}

	/* ------------------------------------------------------------------ what is accepted */

	/**
	 * A proposal, cleaned, or why it is refused. A text with a tag in it is refused, not stripped: what the owner reads is
	 * what the visitor wrote.
	 *
	 * @param string $original Source sentence, with its marks.
	 * @param string $now      Translation the visitor sees, '' when there is none.
	 * @param string $text     What they wrote, unslashed.
	 * @return array{0:string,1:string} The text, and '' or a code: empty, long, code, link, marks, holders, same.
	 */
	public static function check( string $original, string $now, string $text ): array {
		if ( strlen( $text ) > 4 * self::MAX_TEXT + 1000 ) {
			return array( '', 'long' );
		}
		if ( ! preg_match( '//u', $text ) ) {
			return array( '', 'code' );
		}
		// Control characters, and the ones that turn the reading direction to disguise a text.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/[\x{202a}-\x{202e}\x{2066}-\x{2069}\x{fff9}-\x{fffb}]|(?![\n\t])\p{Cc}/u', '', $text );
		if ( false === strpos( $original . $now, "\n" ) ) {
			$text = (string) preg_replace( '/\s*\n\s*/u', ' ', $text );
		}
		$text = trim( $text );
		if ( '' === $text || ! preg_match( '/[\p{L}\p{N}]/u', $text ) ) {
			return array( '', 'empty' );
		}
		if ( self::length( $text ) > min( self::MAX_TEXT, max( 200, 4 * self::length( $original ) ) ) ) {
			return array( '', 'long' );
		}
		$bare = self::plain( $original ) . "\n" . self::plain( $now );
		if ( InlineText::has_parts( $original ) ) {
			$text = (string) preg_replace( '#\[(/?\d{1,3}/?)\]#', '<$1>', str_replace( '<', '&lt;', $text ) );
			$text = InlineText::normalize( $original, $text );
			if ( ! InlineText::parts_ok( $original, $text ) ) {
				return array( '', 'marks' );
			}
		}
		$seen = self::plain( $text );
		// Tags, entities, blocks and shortcodes the sentence did not have: a translation can end up inside a page's content
		// («Convert to another language», independent copies).
		foreach ( array( '<', '>' ) as $c ) {
			if ( false !== strpos( $seen, $c ) && false === strpos( $bare, $c ) ) {
				return array( '', 'code' );
			}
		}
		if ( preg_match_all( '~<[a-z/!?][^>]*>?|&(?:#x?[0-9a-f]+|[a-z][a-z0-9]+);|\[/?[a-z_][^\]]*\]?~i', $seen, $m ) ) {
			foreach ( $m[0] as $x ) {
				if ( false === strpos( $bare, $x ) ) {
					return array( '', 'code' );
				}
			}
		}
		if ( self::new_link( $seen, $bare ) ) {
			return array( '', 'link' );
		}
		if ( ! self::same_holders( $original, $seen ) ) {
			return array( '', 'holders' );
		}
		if ( '' !== $now && preg_replace( self::BLANKS, ' ', $text ) === preg_replace( self::BLANKS, ' ', trim( $now ) ) ) {
			return array( '', 'same' );
		}
		return array( $text, '' );
	}

	/**
	 * An address or an e-mail that the sentence did not have.
	 */
	private static function new_link( string $text, string $bare ): bool {
		$re = '~(?:https?|ftp|javascript|data|vbscript)\s*:\s*\S+|www\.\S+|[^\s@]+@[^\s@]+\.\p{L}{2,}'
			. '|(?<![\p{L}\p{N}])[\p{L}\p{N}][\p{L}\p{N}-]*(?:\.[\p{L}\p{N}-]+)*\.(?:com|net|org|info|biz|shop|store|online|site|xyz|top|club|link|live|app|dev|io|co|ru|cn|tk|ml|ga|cf|icu|vip|click|pro|bet|casino)(?![\p{L}\p{N}])~iu';
		if ( preg_match_all( $re, $text, $m ) ) {
			foreach ( $m[0] as $x ) {
				if ( false === stripos( $bare, rtrim( $x, '.,;:!?)' ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The same things to be filled in: %s, %1$s, %name%, {name}, {{name}}.
	 */
	private static function same_holders( string $original, string $text ): bool {
		if ( ! ScriptData::same_placeholders( $original, $text ) ) {
			return false;
		}
		preg_match_all( '/\{\{?[^{}\s]{1,60}\}?\}/u', $original, $a );
		preg_match_all( '/\{\{?[^{}\s]{1,60}\}?\}/u', $text, $b );
		sort( $a[0] );
		sort( $b[0] );
		return $a[0] === $b[0];
	}

	/**
	 * The note for the owner: plain text. With an address or an e-mail in it, it is refused: personal data and advertising
	 * do not get in.
	 *
	 * @param string $note Unslashed.
	 * @return array{0:string,1:string} The note, and '' or a code: note, notelink.
	 */
	public static function check_note( string $note ): array {
		if ( ! preg_match( '//u', $note ) || self::length( $note ) > self::MAX_NOTE ) {
			return array( '', 'note' );
		}
		if ( self::new_link( $note, '' ) ) {
			return array( '', 'notelink' );
		}
		return array( sanitize_text_field( (string) preg_replace( '/[\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '', $note ) ), '' );
	}

	/* ------------------------------------------------------------------ against floods */

	/**
	 * So many times in so many seconds for this visitor, and no more.
	 *
	 * @param string $what   open, find or send.
	 * @param int    $max    Times.
	 * @param int    $window Seconds.
	 */
	public static function limited( string $what, int $max, int $window ): bool {
		$k = 'trrocket_sg_' . $what . $window . '_' . self::visitor();
		if ( ! self::lock( $k ) ) {
			return true;
		}
		$got  = get_transient( $k );
		$got  = is_array( $got ) && $got[1] > time() ? $got : array( 0, time() + $window );
		$full = $got[0] >= $max;
		if ( ! $full ) {
			++$got[0];
			set_transient( $k, $got, max( 1, $got[1] - time() ) );
		}
		self::unlock( $k );
		return $full;
	}

	/**
	 * The visitor of today: a number made from the address with a random key that changes every day and is thrown away.
	 * Nobody can go back from it to the address, and it is only the name of a counter.
	 */
	private static function visitor(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * The visitor's address, used only to count how many suggestions arrive and never stored. For a site behind a proxy
		 * that does not pass the real one in REMOTE_ADDR.
		 *
		 * @param string $ip Address.
		 */
		$ip  = (string) apply_filters( 'trrocket_suggest_ip', $ip );
		$bin = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
		if ( false !== $bin ) {
			$ip = bin2hex( substr( $bin, 0, 8 ) ); // one IPv6 customer has a whole /64
		}
		$s = get_option( self::SALT );
		if ( ! is_array( $s ) || ( $s['day'] ?? '' ) !== gmdate( 'Y-m-d' ) || empty( $s['key'] ) ) {
			$s = array(
				'day' => gmdate( 'Y-m-d' ),
				'key' => bin2hex( random_bytes( 16 ) ),
			);
			update_option( self::SALT, $s, false );
		}
		return substr( hash_hmac( 'sha256', $ip, $s['key'] . wp_salt( 'nonce' ) ), 0, 24 );
	}

	/** A lock of the database with this name, waited for at most three seconds. As in Chat. */
	private static function lock( string $name ): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$got   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', self::lock_name( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $quiet );
		return '0' !== (string) $got; // a database without locks (SQLite) goes on as before
	}

	private static function unlock( string $name ): void {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $quiet );
	}

	private static function lock_name( string $name ): string {
		global $wpdb;
		return 'trrsg_' . md5( DB_NAME . $wpdb->prefix . $name );
	}

	/**
	 * Sign what the script brings back: the sentence, the page and the time cannot be changed on the way.
	 *
	 * @param array<int,string|int> $what Values.
	 */
	public static function sign( array $what ): string {
		return substr( hash_hmac( 'sha256', implode( '|', $what ), 'trrocket_suggest|' . wp_salt( 'nonce' ) ), 0, 40 );
	}

	/* ------------------------------------------------------------------ in and out of the table */

	/**
	 * Keep a proposal already checked. The same words proposed again only add to the count.
	 *
	 * @param int    $string_id Sentence.
	 * @param string $lang      Language.
	 * @param string $text      Proposal.
	 * @param string $was       Translation the visitor saw.
	 * @param string $note      Note.
	 * @param string $page      Page key.
	 * @return string '' or a code: full, error.
	 */
	public static function add( int $string_id, string $lang, string $text, string $was, string $note, string $page ): string {
		global $wpdb;
		$t    = self::table();
		$hash = sha1( $text );
		$now  = gmdate( 'Y-m-d H:i:s' );
		$had  = 'trrocket_sg_had_' . md5( self::visitor() . "|{$string_id}|{$lang}|{$hash}" );
		if ( ! self::lock( 'add' ) ) {
			return 'error';
		}
		$out = '';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$t} WHERE string_id = %d AND language = %s AND text_hash = %s", $string_id, $lang, $hash ) );
		if ( $row && self::APPROVED !== (int) $row->status ) {
			// One visitor counts once a day for the same words. A discarded proposal stays discarded.
			if ( ! get_transient( $had ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET hits = hits + 1, updated = %s WHERE id = %d", $now, $row->id ) );
			}
		} else {
			/**
			 * Suggestions that can wait for the owner at the same time.
			 *
			 * @param int $max Suggestions.
			 */
			$max = (int) apply_filters( 'trrocket_suggest_max_pending', self::MAX_PENDING );
			$n   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS a, COALESCE( SUM( string_id = %d AND language = %s ), 0 ) AS b FROM {$t} WHERE status = 0", $string_id, $lang ) );
			if ( ! $n ) {
				$out = 'error';
			} elseif ( (int) $n->a >= $max || (int) $n->b >= self::MAX_EACH ) {
				$out = 'full';
			} else {
				if ( $row ) { // approved once, changed since, proposed again: it waits again, as new
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id = %d", $row->id ) );
				}
				$ok  = $wpdb->query( $wpdb->prepare( "INSERT INTO {$t} (string_id, language, text_hash, proposal, was, note, page, hits, status, created, updated) VALUES (%d, %s, %s, %s, %s, %s, %s, 1, 0, %s, %s)", $string_id, $lang, $hash, $text, $was, $note, mb_substr( $page, 0, 191 ), $now, $now ) );
				$out = $ok ? '' : 'error';
			}
		}
		// phpcs:enable
		if ( '' === $out ) {
			set_transient( $had, 1, DAY_IN_SECONDS );
		}
		self::unlock( 'add' );
		return $out;
	}

	/**
	 * How many wait, by language.
	 *
	 * @return array<string,int>
	 */
	public static function waiting(): array {
		global $wpdb;
		$out = array();
		if ( self::installed() ) {
			foreach ( (array) $wpdb->get_results( 'SELECT language, COUNT(*) AS n FROM ' . self::table() . ' WHERE status = 0 GROUP BY language' ) as $r ) { // phpcs:ignore WordPress.DB
				$out[ (string) $r->language ] = (int) $r->n;
			}
		}
		return $out;
	}

	/**
	 * How many wait in all, asked once per request (menu, bar and screen show it).
	 */
	public static function count(): int {
		static $n = null;
		if ( null === $n ) {
			$n = array_sum( self::waiting() );
		}
		return (int) $n;
	}

	/**
	 * A page of the list, the most proposed first, each with its sentence as it is today.
	 *
	 * @param string $lang   Language, '' for all.
	 * @param int    $limit  Rows.
	 * @param int    $offset From.
	 * @return object[]
	 */
	public static function rows( string $lang, int $limit, int $offset ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB -- own table names, values prepared.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( self::today() . " WHERE g.status = 0 AND ( %s = '' OR g.language = %s ) ORDER BY g.hits DESC, g.id DESC LIMIT %d OFFSET %d", $lang, $lang, $limit, $offset ) );
		return array_map( array( __CLASS__, 'dress' ), $rows );
	}

	/**
	 * One suggestion that waits, with its sentence as it is today.
	 */
	public static function row( int $id ): ?object {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( self::today() . ' WHERE g.status = 0 AND g.id = %d', $id ) ); // phpcs:ignore WordPress.DB
		return $r ? self::dress( $r ) : null;
	}

	/** The suggestion with the sentence and its translation of today. */
	private static function today(): string {
		return 'SELECT g.*, s.original, tr.translation, tr.status AS tr_status FROM ' . self::table() . ' g LEFT JOIN ' . Database::strings_table() . ' s ON s.id = g.string_id LEFT JOIN ' . Database::translations_table() . ' tr ON tr.string_id = g.string_id AND tr.language = g.language';
	}

	/**
	 * What the owner needs to know before approving.
	 */
	private static function dress( object $r ): object {
		$r->now     = null !== $r->original && (int) $r->tr_status > 0 ? (string) $r->translation : '';
		$r->seen    = sha1( $r->now );
		$r->changed = $r->now !== $r->was;
		$r->why     = '';
		if ( null === $r->original ) {
			$r->why = 'gone';
		} elseif ( ! in_array( $r->language, Plugin::instance()->router()->secondary_languages(), true ) ) {
			$r->why = 'nolang';
		} elseif ( self::locked( (string) $r->original, (string) $r->language ) ) {
			$r->why = 'locked';
		}
		return $r;
	}

	/**
	 * Approve: the words become the translation, through the usual saving path, as written by a person.
	 *
	 * @param int         $id   Suggestion.
	 * @param string|null $seen Fingerprint of the translation the owner was looking at; null for many at once, when nobody
	 *                          looked at them one by one: then one that changed after the suggestion is left waiting.
	 * @param string|null $text The owner's own version, null for the visitor's.
	 * @return string '' or a code: none, gone, nolang, locked, changed, refused.
	 */
	public static function approve( int $id, ?string $seen, ?string $text = null ): string {
		$r = self::row( $id );
		if ( ! $r ) {
			return 'none';
		}
		if ( '' !== $r->why ) {
			return $r->why;
		}
		if ( null === $seen ? $r->changed : ! hash_equals( $r->seen, $seen ) ) {
			return 'changed';
		}
		$text = null === $text ? (string) $r->proposal : trim( InlineText::sanitize( $text ) );
		if ( '' === $text ) {
			return 'refused';
		}
		$pages = CachePages::of_string( (int) $r->string_id, (string) $r->language );
		if ( ! Strings::save_translation( (int) $r->string_id, (string) $r->language, $text ) ) {
			return 'refused';
		}
		Cache::only( $pages );
		self::decide( $id, self::APPROVED );
		return '';
	}

	/**
	 * Discard.
	 */
	public static function discard( int $id ): bool {
		return self::decide( $id, self::DISCARDED );
	}

	/**
	 * A decision was taken: the note is no longer needed.
	 */
	private static function decide( int $id, int $status ): bool {
		global $wpdb;
		$t = self::table();
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %d, note = '', updated = %s WHERE id = %d AND status = 0", $status, gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------------ every day */

	/**
	 * Throw away what is old, and tell the owner what is new if they asked for it.
	 */
	public static function daily(): void {
		global $wpdb;
		if ( ! self::installed() ) {
			return;
		}
		$t   = self::table();
		$s   = Database::strings_table();
		$ago = static function ( int $days ): string {
			return gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		};
		// phpcs:disable WordPress.DB
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE ( status = 0 AND updated < %s ) OR ( status > 0 AND updated < %s )", $ago( self::KEEP_PENDING ), $ago( self::KEEP_DECIDED ) ) );
		// The sentence has not existed for a week: neither does what was proposed for it.
		$wpdb->query( $wpdb->prepare( "DELETE g FROM {$t} g LEFT JOIN {$s} s ON s.id = g.string_id WHERE s.id IS NULL AND g.updated < %s", $ago( 7 ) ) );
		// phpcs:enable
		$salt = get_option( self::SALT );
		if ( is_array( $salt ) && ( $salt['day'] ?? '' ) !== gmdate( 'Y-m-d' ) ) {
			delete_option( self::SALT );
		}
		self::digest();
	}

	/**
	 * One e-mail a day at most, only to the address chosen by the owner, only when something new waits. It says how many and
	 * where to read them: what visitors wrote is not in it.
	 */
	private static function digest(): void {
		global $wpdb;
		$set = self::settings();
		$to  = '' !== $set['mail'] ? $set['mail'] : (string) get_option( 'admin_email' );
		if ( ! $set['on'] || ! $set['digest'] || ! is_email( $to ) ) {
			return;
		}
		$t   = self::table();
		$new = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( MAX(id), 0 ) FROM {$t} WHERE status = 0 AND id > %d", (int) get_option( self::MAILED, 0 ) ) ); // phpcs:ignore WordPress.DB
		if ( $new < 1 ) {
			return;
		}
		update_option( self::MAILED, $new, false );
		$all   = self::waiting();
		$lines = array();
		foreach ( $all as $lang => $n ) {
			$lines[] = '- ' . Languages::label( $lang ) . ': ' . $n;
		}
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		/* translators: 1: name of the site, 2: how many. */
		$subject = sprintf( __( '[%1$s] Translation suggestions waiting: %2$d', 'translate-rocket' ), $site, array_sum( $all ) );
		$body    = __( 'Your visitors have suggested better translations. Nothing changes on your site until you approve them.', 'translate-rocket' ) . "\n\n"
			. implode( "\n", $lines ) . "\n\n" . admin_url( 'admin.php?page=translate-rocket-suggestions' ) . "\n\n"
			. __( 'You asked for this e-mail in TranslateRocket → Visitor suggestions, where you can switch it off.', 'translate-rocket' );
		wp_mail( $to, $subject, $body );
	}
}
