<?php
/**
 * Light suggestions for the search box (1.8.10, 18/10/2026).
 *
 * Federico, after typing in the box on translaterocket.com: «the suggestions are particularly slow». They
 * took 2–7 seconds, and the search itself a tenth of one: the rest was WordPress and every other plugin
 * starting up for each keystroke. This file answers the same question through SHORTINIT, which stops
 * WordPress after the database, the cache and the formatting functions — no plugins, no theme, no
 * rewrite rules — the way search plugins such as FiboSearch do. What it needs and WordPress cannot give it
 * here (the pages' addresses and kinds, the languages and their bases) is kept by the full plugin in the
 * pages table of the index and in the «trrocket_search_light» option. The search box tries this file
 * first and falls back to the REST route if a host blocks direct access to plugin files or anything
 * fails: the answer is the same, only slower.
 *
 * Only GET, only the public pages the site's own search would find, only JSON.
 *
 * @package TranslateRocket
 */

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput, WordPress.DB

header( 'Content-Type: application/json; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
header( 'X-Robots-Tag: noindex' );

if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
	http_response_code( 405 );
	echo '[]';
	exit;
}

$trr_q = isset( $_GET['q'] ) ? trim( (string) wp_unslash_light( $_GET['q'] ) ) : '';
if ( ! function_exists( 'mb_strlen' ) || mb_strlen( $trr_q ) < 3 || mb_strlen( $trr_q ) > 80 ) {
	header( 'Cache-Control: public, max-age=300' );
	echo '[]';
	exit;
}

/**
 * The input as typed (PHP adds no slashes on its own since 8.0; older setups may).
 *
 * @param mixed $v Value.
 */
function wp_unslash_light( $v ): string {
	$v = is_string( $v ) ? $v : '';
	return function_exists( 'get_magic_quotes_gpc' ) && @get_magic_quotes_gpc() ? stripslashes( $v ) : $v; // phpcs:ignore
}

// wp-load.php sits above the plugin folder, usually three levels up; a relocated wp-content can be deeper.
$trr_dir  = __DIR__;
$trr_load = '';
for ( $i = 0; $i < 6; $i++ ) {
	$trr_dir = dirname( $trr_dir );
	if ( is_file( $trr_dir . '/wp-load.php' ) ) {
		$trr_load = $trr_dir . '/wp-load.php';
		break;
	}
}
if ( '' === $trr_load ) {
	http_response_code( 404 );
	echo '[]';
	exit;
}

define( 'SHORTINIT', true );

try {
	require $trr_load;
	require_once ABSPATH . WPINC . '/option.php';   // get_option, transients (not loaded under SHORTINIT)

	spl_autoload_register(
		static function ( $class ) {
			if ( 0 === strpos( $class, 'TranslateRocket\\' ) ) {
				$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, 16 ) ) . '.php';
				if ( is_file( $file ) ) {
					require_once $file;
				}
			}
		}
	);

	$snap = get_option( \TranslateRocket\Frontend\Search::LIGHT );
	if ( ! is_array( $snap ) || empty( $snap['enabled'] ) || empty( $snap['langs'] ) || ! isset( $snap['default'], $snap['home'], $snap['bases'] ) ) {
		http_response_code( 503 ); // the full plugin has not prepared this yet: the box uses the REST route
		echo '[]';
		exit;
	}

	$lang = isset( $_GET['lang'] ) ? strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $_GET['lang'] ) ) : '';
	if ( ! in_array( $lang, (array) $snap['langs'], true ) ) {
		$lang = (string) $snap['default'];
	}
	$n     = isset( $_GET['n'] ) ? max( 3, min( 13, (int) $_GET['n'] ) ) : 6; // 1.8.80: one more than shown.
	$tutte = isset( $_GET['all'] ) && '1' === (string) $_GET['all'];
	$tipi  = array();
	foreach ( explode( ',', isset( $_GET['types'] ) ? (string) $_GET['types'] : '' ) as $t ) {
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
		header( 'Cache-Control: public, max-age=120' );
		echo wp_json_encode( $tenuti );
		exit;
	}
	// At most 30 fresh searches a minute from one address.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$lim = 'trrocket_sugl_ip_' . md5( $ip . '|' . ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) );
	$fat = (int) get_transient( $lim );
	if ( $fat >= 30 ) {
		header( 'Cache-Control: no-store' );
		echo '[]';
		exit;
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
	$ids = $lingue ? \TranslateRocket\Frontend\Search::find( $trr_q, $lingue, $n ) : array();
	// What WordPress's own search would add: pages with the words in their source title (someone typing in
	// the site's language). Published, searchable kinds only — the pages table holds nothing else.
	$posts = \TranslateRocket\Frontend\Search::posts_table();
	$like  = '%' . $wpdb->esc_like( $trr_q ) . '%';
	$nativi = $wpdb->get_col( $wpdb->prepare( "SELECT p.post_id FROM {$posts} p JOIN {$wpdb->posts} w ON w.ID = p.post_id AND w.post_status = 'publish' WHERE w.post_title LIKE %s OR w.post_content LIKE %s ORDER BY w.post_title LIKE %s DESC, w.post_date DESC LIMIT %d", $like, $like, $like, $n ) );
	// 28/10/2026: someone reading the site's own language sees its matches first (see Search::ids_for()).
	$nativi = array_map( 'intval', (array) $nativi );
	$ids    = array_map( 'intval', $ids );
	$ids    = array_values( array_unique( $lang === $default ? array_merge( $nativi, $ids ) : array_merge( $ids, $nativi ) ) );
	if ( empty( $ids ) ) {
		set_transient( $chiave, array(), 600 );
		header( 'Cache-Control: public, max-age=120' );
		echo '[]';
		exit;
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
			$hashes[] = \TranslateRocket\Strings::hash( $t, 'text', null );
		}
		$st = \TranslateRocket\Database::strings_table();
		$tr = \TranslateRocket\Database::translations_table();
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
	header( 'Cache-Control: public, max-age=120' );
	echo wp_json_encode( $out );
} catch ( \Throwable $e ) {
	http_response_code( 503 );
	header( 'Cache-Control: no-store' );
	echo '[]';
}
