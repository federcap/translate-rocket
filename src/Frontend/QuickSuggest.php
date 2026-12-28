<?php
/**
 * Quick suggestions for the search box (26/12/2026).
 *
 * Until 1.10.0 they came from suggest.php, a file of the plugin that loaded wp-load.php by itself: fast, but the
 * wordpress.org guidelines ask plugins not to start WordPress on their own. Now the request is an ordinary one to
 * the site, answered as soon as the plugins are loaded: no «init», no theme, no rewrite rules, no main query.
 * What cannot be asked that early (the pages' addresses and kinds, the languages and their bases) is kept in the
 * pages table of the index and in the «trrocket_search_light» option. If it is not ready, or anything fails, the
 * search box uses the REST route: same answer, only slower.
 *
 * Only GET, only the public pages the site's own search would find, only JSON.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Database;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.DB -- public read-only search, no state changed

/**
 * The quick answer.
 */
class QuickSuggest {

	/** The word in the address that asks for it. */
	const ARG = 'trrocket_quick_suggest';

	/** Called when the plugin's main file loads: nothing is added to any other request. */
	public static function listen(): void {
		if ( isset( $_GET[ self::ARG ] ) && isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'] ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'serve' ), PHP_INT_MIN );
		}
	}

	/**
	 * The address the box asks: the site's root, or the language's own domain when it has one (the browser would
	 * refuse an answer from another domain).
	 *
	 * @param string $lang Language of the page.
	 */
	public static function url( string $lang ): string {
		$home = rtrim( (string) get_option( 'home' ), '/' );
		$snap = get_option( Search::LIGHT );
		$base = is_array( $snap ) && isset( $snap['bases'][ $lang ] ) ? rtrim( (string) $snap['bases'][ $lang ], '/' ) : '';
		if ( '' !== $base && wp_parse_url( $base, PHP_URL_HOST ) && wp_parse_url( $base, PHP_URL_HOST ) !== wp_parse_url( $home, PHP_URL_HOST ) ) {
			$home = $base;
		}
		return set_url_scheme( $home . '/' ) . '?' . self::ARG . '=1';
	}

	/** Answers and stops: the rest of WordPress is not needed. */
	public static function serve(): void {
		foreach ( array( 'DONOTCACHEPAGE', 'DONOTMINIFY', 'DONOTCDN' ) as $c ) {
			if ( ! defined( $c ) ) {
				define( $c, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by the cache plugins
			}
		}
		try {
			$r = self::find();
		} catch ( \Throwable $e ) {
			$r = self::answer( array(), 503, 'no-store' );
		}
		status_header( $r['code'] );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: ' . $r['cache'] );
		echo wp_json_encode( $r['rows'] );
		exit;
	}

	/**
	 * A value of the request as plain text.
	 *
	 * @param string $k Name.
	 */
	private static function arg( string $k ): string {
		return isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
	}

	/**
	 * What goes back to the browser.
	 *
	 * @param array  $rows  Suggestions.
	 * @param int    $code  HTTP status.
	 * @param string $cache Cache-Control.
	 * @return array{rows:array,code:int,cache:string}
	 */
	private static function answer( array $rows, int $code = 200, string $cache = 'public, max-age=120' ): array {
		return array(
			'rows'  => $rows,
			'code'  => $code,
			'cache' => $cache,
		);
	}

	/**
	 * The suggestions.
	 *
	 * @return array{rows:array,code:int,cache:string}
	 */
	private static function find(): array {
		$trr_q = trim( self::arg( 'q' ) );
		if ( ! function_exists( 'mb_strlen' ) || mb_strlen( $trr_q ) < 3 || mb_strlen( $trr_q ) > 80 ) {
			return self::answer( array(), 200, 'public, max-age=300' );
		}
		$snap = get_option( Search::LIGHT );
		if ( ! is_array( $snap ) || empty( $snap['enabled'] ) || empty( $snap['langs'] ) || ! isset( $snap['default'], $snap['home'], $snap['bases'] ) || Database::DB_VERSION !== get_option( 'trrocket_db_version' ) ) {
			return self::answer( array(), 503, 'no-store' ); // not prepared yet: the box uses the REST route
		}
		$lang = sanitize_key( self::arg( 'lang' ) );
		if ( ! in_array( $lang, (array) $snap['langs'], true ) ) {
			$lang = (string) $snap['default'];
		}
		$n     = '' !== self::arg( 'n' ) ? max( 3, min( 13, (int) self::arg( 'n' ) ) ) : 6; // 1.8.80: one more than shown.
		$tutte = '1' === self::arg( 'all' );
		$tipi  = array();
		foreach ( explode( ',', self::arg( 'types' ) ) as $t ) {
			$t = strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $t ) );
			if ( '' !== $t && isset( $snap['labels'][ $t ] ) ) {
				$tipi[] = $t;
			}
		}
		$default = (string) $snap['default'];

		// Kept 10 minutes, like the REST route: the same letters typed by many visitors cost one search.
		$chiave = 'trrocket_sugl_' . md5( strtolower( $trr_q ) . '|' . $lang . '|' . implode( ',', $tipi ) . '|' . ( $tutte ? 1 : 0 ) . '|' . $n . '|' . wp_json_encode( get_option( 'trrocket_map_gen', array() ) ) );
		$tenuti = get_transient( $chiave );
		if ( is_array( $tenuti ) ) {
			return self::answer( $tenuti );
		}
		// At most 30 fresh searches a minute from one address.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$lim = 'trrocket_sugl_ip_' . md5( $ip . '|' . ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) );
		$fat = (int) get_transient( $lim );
		if ( $fat >= 30 ) {
			return self::answer( array(), 200, 'no-store' );
		}
		set_transient( $lim, $fat + 1, 60 );

		global $wpdb;
		$lingue = array();
		if ( $tutte ) {
			$lingue = array_values( array_diff( (array) $snap['langs'], array( $default ) ) );
		} elseif ( $lang !== $default ) {
			$lingue = array( $lang );
		}
		// 22/10/2026: every language in one query (see Search::ids_for()).
		$ids = $lingue ? Search::find( $trr_q, $lingue, $n ) : array();
		// What WordPress's own search would add: pages with the words in their source title (someone typing in
		// the site's language). Published, searchable kinds only — the pages table holds nothing else.
		$posts = Search::posts_table();
		$like  = '%' . $wpdb->esc_like( $trr_q ) . '%';
		$nativi = $wpdb->get_col( $wpdb->prepare( "SELECT p.post_id FROM {$posts} p JOIN {$wpdb->posts} w ON w.ID = p.post_id AND w.post_status = 'publish' AND w.post_password = '' WHERE w.post_title LIKE %s OR w.post_content LIKE %s ORDER BY w.post_title LIKE %s DESC, w.post_date DESC LIMIT %d", $like, $like, $like, $n ) );
		// 28/10/2026: someone reading the site's own language sees its matches first (see Search::ids_for()).
		$nativi = array_map( 'intval', (array) $nativi );
		$ids    = array_map( 'intval', $ids );
		$ids    = array_values( array_unique( $lang === $default ? array_merge( $nativi, $ids ) : array_merge( $ids, $nativi ) ) );
		if ( empty( $ids ) ) {
			set_transient( $chiave, array(), 600 );
			return self::answer( array() );
		}

		$righe = $wpdb->get_results( "SELECT post_id, url, title, ptype, label FROM {$posts} WHERE post_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')', OBJECT_K );
		$out   = array();
		$titoli = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $righe[ $id ] ) || ( $tipi && ! in_array( (string) $righe[ $id ]->ptype, $tipi, true ) ) ) {
				continue;
			}
			$t = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) preg_replace( '/<[^>]+>/', ' ', html_entity_decode( (string) $righe[ $id ]->title, ENT_QUOTES, 'UTF-8' ) ) ) ) );
			if ( '' === $t ) {
				continue;
			}
			$titoli[] = $t;
			$tipo     = (string) $righe[ $id ]->ptype;
			$k        = isset( $snap['labels'][ $tipo ][ $lang ] ) ? (string) $snap['labels'][ $tipo ][ $lang ] : (string) $righe[ $id ]->label;
			$out[]    = array( 'id' => $id, 't' => $t, 'u' => (string) $righe[ $id ]->url, 'k' => $k );
			if ( count( $out ) >= $n ) {
				break;
			}
		}

		// Titles in the page's language, and addresses on the language's base (a prefix, or a domain of its own).
		$mappa = array();
		if ( $lang !== $default && $titoli ) {
			$hashes = array();
			foreach ( $titoli as $t ) {
				$hashes[] = Strings::hash( $t, 'text', null );
			}
			$st = Database::strings_table();
			$tr = Database::translations_table();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.original, t.translation FROM {$st} s JOIN {$tr} t ON t.string_id = s.id AND t.language = %s AND t.status > 0 WHERE s.string_hash IN (" . implode( ',', array_fill( 0, count( $hashes ), '%s' ) ) . ')', array_merge( array( $lang ), $hashes ) ) ) as $r ) {
				if ( '' !== trim( (string) $r->translation ) ) {
					$mappa[ (string) $r->original ] = (string) $r->translation;
				}
			}
		}
		$home = rtrim( (string) $snap['home'], '/' );
		$base = isset( $snap['bases'][ $lang ] ) ? rtrim( (string) $snap['bases'][ $lang ], '/' ) : $home;
		foreach ( $out as &$r ) {
			if ( isset( $mappa[ $r['t'] ] ) ) {
				$r['t'] = $mappa[ $r['t'] ];
			}
			if ( $lang !== $default && '' !== $home && 0 === strpos( $r['u'], $home . '/' ) ) {
				$r['u'] = $base . substr( $r['u'], strlen( $home ) );
			}
			unset( $r['id'] );
		}
		unset( $r );

		set_transient( $chiave, $out, 600 );
		return self::answer( $out );
	}
}
