<?php
/**
 * Source-string repository.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Stores and queries detected strings, their translations and the pages they
 * appear on. Writes happen in batches (a few queries per page, not one per
 * string) and the per-language replacement map is cached in a transient.
 */
class Strings {

	/**
	 * Transient TTL for the replacement map.
	 */
	const MAP_TTL = 43200; // 12 hours.

	/**
	 * Virtual page URL that groups theme/plugin interface (gettext) strings.
	 */
	const INTERFACE_URL = '[interface]';

	/**
	 * Stable hash identifying a unique source string.
	 *
	 * @param string      $original Original text.
	 * @param string      $type     text|attribute|meta|slug.
	 * @param string|null $context  Extra qualifier (e.g. attribute name).
	 */
	public static function hash( string $original, string $type, ?string $context ): string {
		return sha1( $type . '|' . (string) $context . '|' . $original );
	}

	/**
	 * Stable hash for a page URL.
	 */
	public static function url_hash( string $url ): string {
		return sha1( $url );
	}

	/**
	 * Drop, among the texts not yet in the list, two kinds that must never become new originals.
	 *
	 * 4/11/2026 (translaterocket.com stuck at 88%: 201 «sentences to translate» were Hindi, Vietnamese,
	 * Czech… titles): a piece read on a page in another language — a search answer, a «load more», a
	 * title another plugin already printed translated — can carry text that is already a translation.
	 * Filed as a new original it is «missing» in every language for good, and the page never reaches
	 * 100%. On a page in another language, a new text equal to a translation saved for that language is
	 * that translation coming back: it is not filed.
	 * Same day: the signed-in person's own name and e-mail (a support form that greets the administrator)
	 * were filed as sentences, ready to be sent to a translation service. They never are.
	 * Only texts not yet in the list are looked at, so a page already read costs one indexed query.
	 *
	 * @param array<string,array{hash:string,original:string,context:string,type:string}> $by_hash Items by hash.
	 * @return array<string,array{hash:string,original:string,context:string,type:string}>
	 */
	private static function without_echoes_and_person( array $by_hash ): array {
		global $wpdb;
		$strings = Database::strings_table();
		$hashes  = array_keys( $by_hash );
		$known   = array();
		foreach ( array_chunk( $hashes, 500 ) as $chunk ) {
			$in    = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$known = array_merge( $known, (array) $wpdb->get_col( $wpdb->prepare( "SELECT string_hash FROM {$strings} WHERE string_hash IN ({$in})", $chunk ) ) ); // phpcs:ignore WordPress.DB -- one placeholder per value.
		}
		$new = array_diff_key( $by_hash, array_flip( $known ) );
		if ( empty( $new ) ) {
			return $by_hash;
		}

		$drop = array();
		// The signed-in person.
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			// The e-mail only: a login such as «admin» is also an ordinary word («Go to the admin area»).
			$user  = wp_get_current_user();
			$marks = array_filter( array( (string) $user->user_email ), static function ( $m ) {
				return false !== strpos( $m, '@' );
			} );
			foreach ( $new as $h => $row ) {
				foreach ( $marks as $m ) {
					if ( false !== stripos( $row['original'], $m ) ) {
						$drop[ $h ] = true;
						break;
					}
				}
			}
		}

		// A translation coming back, on a page in another language.
		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' !== $lang && ! $router->is_default( $lang ) ) {
			$texts = array();
			foreach ( $new as $h => $row ) {
				if ( 'image' !== $row['type'] && ! isset( $drop[ $h ] ) ) {
					$texts[ $row['original'] ] = $h;
				}
			}
			$translations = Database::translations_table();
			foreach ( array_chunk( array_keys( $texts ), 100 ) as $chunk ) {
				$in    = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
				$found = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT translation FROM {$translations} WHERE language = %s AND status > 0 AND translation IN ({$in})", array_merge( array( $lang ), $chunk ) ) ); // phpcs:ignore WordPress.DB -- one placeholder per value.
				foreach ( $found as $t ) {
					if ( isset( $texts[ $t ] ) ) {
						$drop[ $texts[ $t ] ] = true;
					}
				}
			}
		}

		return empty( $drop ) ? $by_hash : array_diff_key( $by_hash, $drop );
	}

	/**
	 * Record a batch of strings found on one page, in a handful of queries:
	 * upsert sources, ensure (missing) translation rows, record occurrences.
	 *
	 * @param array<int,array{original:string,type:string,context:?string}> $items     Detected strings.
	 * @param string[]                                                       $secondary Target languages.
	 * @param string                                                         $url       Source page path.
	 * @param string                                                         $title     Source page title.
	 */
	public static function remember_batch( array $items, array $secondary, string $url = '', string $title = '', bool $whole_page = false ): void {
		global $wpdb;
		if ( Publish\Reader::active() ) { // «Publish when translated» reading an unpublished page: it has no address of its own yet
			list( $url, $title ) = Publish\Reader::file_under( $url, $title, $whole_page );
		}
		self::forget_counts();

		// De-duplicate within this page by hash.
		$by_hash = array();
		foreach ( $items as $item ) {
			$original = trim( (string) ( $item['original'] ?? '' ) );
			if ( '' === $original ) {
				continue;
			}
			$type    = (string) ( $item['type'] ?? 'text' );
			$context = isset( $item['context'] ) ? (string) $item['context'] : '';
			$hash    = self::hash( $original, $type, $context );

			$by_hash[ $hash ] = array(
				'hash'     => $hash,
				'original' => $original,
				'context'  => $context,
				'type'     => $type,
			);
		}
		if ( empty( $by_hash ) ) {
			return;
		}

		$by_hash = self::without_echoes_and_person( $by_hash );
		if ( empty( $by_hash ) ) {
			return;
		}

		$strings = Database::strings_table();
		$now     = current_time( 'mysql' );

		// 1) Upsert all source strings in one statement.
		$place = array();
		$vals  = array();
		foreach ( $by_hash as $row ) {
			$place[] = '(%s,%s,%s,%s,%s,%s,%s)';
			array_push( $vals, $row['hash'], sha1( $row['original'] ), $row['original'], $row['context'], $row['type'], $now, $now );
		}
		$sql = "INSERT INTO {$strings} (string_hash, text_hash, original, context, type, first_seen, last_seen) VALUES "
			. implode( ',', $place )
			. ' ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen), text_hash = VALUES(text_hash)';
		$wpdb->query( $wpdb->prepare( $sql, $vals ) ); // phpcs:ignore WordPress.DB

		// 2) Resolve ids for these hashes in one query.
		$hashes      = array_keys( $by_hash );
		$placeholder = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$rows        = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, string_hash FROM {$strings} WHERE string_hash IN ({$placeholder})", $hashes ) // phpcs:ignore WordPress.DB -- dynamic %s list for IN(), one placeholder per value.
		); // phpcs:ignore WordPress.DB

		$id_by_hash = array();
		foreach ( $rows as $row ) {
			$id_by_hash[ $row->string_hash ] = (int) $row->id;
		}
		if ( empty( $id_by_hash ) ) {
			return;
		}

		// 3) Ensure a (missing) translation row per target language.
		if ( ! empty( $secondary ) ) {
			$translations = Database::translations_table();
			$place        = array();
			$vals         = array();
			foreach ( $id_by_hash as $id ) {
				foreach ( $secondary as $lang ) {
					$place[] = '(%d,%s,%d,%s)';
					array_push( $vals, $id, $lang, 0, $now );
				}
			}
			if ( ! empty( $place ) ) {
				$sql = "INSERT IGNORE INTO {$translations} (string_id, language, status, updated_at) VALUES " . implode( ',', $place );
				$wpdb->query( $wpdb->prepare( $sql, $vals ) ); // phpcs:ignore WordPress.DB
			}
		}

		// 4) Record occurrences (string ↔ page).
		if ( '' !== $url ) {
			$occurrences = Database::occurrences_table();
			$url_hash    = self::url_hash( $url );
			$url_short   = mb_substr( $url, 0, 191 );
			$title_short = mb_substr( $title, 0, 191 );

			$place = array();
			$vals  = array();
			foreach ( $id_by_hash as $id ) {
				$place[] = '(%d,%s,%s,%s,%s)';
				array_push( $vals, $id, $url_hash, $url_short, $title_short, $now );
			}
			$sql = "INSERT INTO {$occurrences} (string_id, url_hash, url, title, last_seen) VALUES "
				. implode( ',', $place )
				. ' ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen), title = VALUES(title)';
			$wpdb->query( $wpdb->prepare( $sql, $vals ) ); // phpcs:ignore WordPress.DB
			// 18/10/2026 (translaterocket.com /download/: 705 sentences of changelogs rewritten weeks ago still counted
			// as the page's, 180 of them «missing»): when the whole page has just been read, what was last seen on it
			// more than two days ago is no longer on it. Two days, not now: the pieces a page loads afterwards (a
			// slider, a map, a form) are filed under the same address and recorded again at most once a day.
			if ( $whole_page ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$occurrences} WHERE url_hash = %s AND last_seen < %s", $url_hash, gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - 2 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB -- last_seen is site time, like $now
				// 10/11/2026 (dgtlagence.com: «yesterday every language was at 100%, today several are around 70%»): a
				// sentence that was on this page before, is not on it now, was never translated, and differs only in its
				// numbers from one that is on it now, is the old value of a counter, a date or a price. It leaves the
				// page at once instead of after two days.
				$now_sig = array();
				foreach ( $by_hash as $row ) {
					if ( preg_match( '/\d/', $row['original'] ) ) {
						$now_sig[ $row['type'] . '|' . preg_replace( '/\d+/', '#', $row['original'] ) ] = true;
					}
				}
				if ( ! empty( $now_sig ) ) {
					$translations = Database::translations_table();
					$old          = (array) $wpdb->get_results( $wpdb->prepare( "SELECT st.id, st.original, st.type FROM {$occurrences} o INNER JOIN {$strings} st ON st.id = o.string_id WHERE o.url_hash = %s AND o.last_seen < %s AND st.original REGEXP '[0-9]' AND NOT EXISTS ( SELECT 1 FROM {$translations} tr WHERE tr.string_id = st.id AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> '' ) LIMIT 500", $url_hash, $now ) ); // phpcs:ignore WordPress.DB
					$gone         = array();
					foreach ( $old as $r ) {
						if ( isset( $now_sig[ $r->type . '|' . preg_replace( '/\d+/', '#', (string) $r->original ) ] ) ) {
							$gone[] = (int) $r->id;
						}
					}
					if ( ! empty( $gone ) ) {
						$wpdb->query( $wpdb->prepare( "DELETE FROM {$occurrences} WHERE url_hash = %s AND string_id IN (" . implode( ',', $gone ) . ')', $url_hash ) ); // phpcs:ignore WordPress.DB -- integer ids
					}
				}
				// 23/11/2026 (lungomare.ee: the SEO box of the Home showed the title of another page, filed there by a draft
				// opened in preview — see Engine): a page has its own SEO title and description. When the whole page has just been read and
				// they are in what was found, every other title or description filed under this address is not this page's:
				// it leaves at once, not after two days.
				foreach ( array( 'title', 'description' ) as $what ) {
					$mine = array();
					foreach ( $by_hash as $row ) {
						if ( 'meta' === $row['type'] && $what === $row['context'] && isset( $id_by_hash[ $row['hash'] ] ) ) {
							$mine[] = (int) $id_by_hash[ $row['hash'] ];
						}
					}
					if ( ! empty( $mine ) ) {
						$wpdb->query( $wpdb->prepare( "DELETE o FROM {$occurrences} o INNER JOIN {$strings} st ON st.id = o.string_id WHERE o.url_hash = %s AND st.type = 'meta' AND st.context = %s AND o.string_id NOT IN (" . implode( ',', $mine ) . ')', $url_hash, $what ) ); // phpcs:ignore WordPress.DB -- integer ids
					}
				}
			}
		}

		/**
		 * Fires after a page's translatable strings have been recorded.
		 *
		 * Extension point: an add-on can hook this to translate the page's new
		 * strings in the background (e.g. via Translator::translate_missing()).
		 *
		 * @param string[] $secondary Target languages.
		 * @param string   $url       Source page path ('' if none).
		 */
		do_action( 'trrocket_page_collected', $secondary, $url );
	}

	/**
	 * Total number of distinct source strings found.
	 */
	public static function total_sources(): int {
		global $wpdb;
		$strings = Database::strings_table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings}" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Counts for one language: detected / translated / missing.
	 *
	 * @return array{detected:int,translated:int,missing:int}
	 */
	public static function language_stats( string $lang ): array {
		// 16/10/2026 (big-site probe): the «next steps» drawer asks this for every language on every admin screen, the
		// WordPress page list included — 7 to 15 s a screen on a site of 5.000 pages. Counted again only when something
		// changed (see conto()).
		// 27/10/2026 (globaltoolszone.com, 4.074 pages, 13 languages, Query Monitor: «these calls are eating my cpu»):
		// while the site translates, every saved sentence changes the signature, and the Automatic screen asks every
		// language each 30 s — 26 heavy counts each time. These numbers are for reading: on a big site they may be a
		// little behind (see conto(), $calm), the «what is left» of a translation step is not (untranslated_count()).
		return self::conto(
			'ls',
			$lang,
			static function () use ( $lang ) {
				return self::language_stats_now( $lang );
			},
			true
		);
	}

	/**
	 * Sentences on the site's pages (images left out): the same for every language, so counted once — not once per
	 * language (27/10/2026: 13 times the same 0,1–0,8 s count on every refresh of the Automatic screen).
	 */
	public static function detected_count(): int {
		global $wpdb;
		static $memo = null;
		if ( null !== $memo ) {
			return $memo; // one request: translating does not change it, collecting pages happens elsewhere
		}
		$st = Database::strings_table();
		$oc = Database::occurrences_table();
		// What changes it: sentences added or deleted, pages read or forgotten. Indexed counts: milliseconds.
		$n     = $wpdb->get_row( "SELECT (SELECT COUNT(*) FROM {$st}) AS s, (SELECT MAX(id) FROM {$st}) AS ms, (SELECT COUNT(*) FROM {$oc}) AS o, (SELECT MAX(id) FROM {$oc}) AS mo", ARRAY_N ); // phpcs:ignore WordPress.DB
		$firma = md5( implode( '|', (array) $n ) );
		$k     = get_option( 'trrocket_cn_detected' );
		if ( is_array( $k ) && isset( $k['firma'], $k['v'] ) && $firma === $k['firma'] ) {
			$memo = (int) $k['v'];
			return $memo;
		}
		$memo = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$st} s WHERE s.type <> 'image' AND EXISTS ( SELECT 1 FROM {$oc} o WHERE o.string_id = s.id )" ); // phpcs:ignore WordPress.DB
		update_option( 'trrocket_cn_detected', array( 'firma' => $firma, 'v' => $memo ), false );
		return $memo;
	}

	/**
	 * language_stats() counted now.
	 *
	 * @return array{detected:int,translated:int,missing:int}
	 */
	private static function language_stats_now( string $lang ): array {
		global $wpdb;
		$translations = Database::translations_table();

		// Il totale sono TUTTE le stringhe sorgente conosciute, non solo quelle
		// gia' accodate per questa lingua: contando solo le righe della tabella
		// traduzioni, una lingua appena aggiunta risultava "0 su 0 rilevate" e
		// il pannello sembrava dire che non c'era niente da tradurre.
		// Images are left out, as untranslated_count() and the AI button leave them out: an image's
		// address is not text to translate (it can be swapped per language, if wanted). Counted here,
		// a site translated in full read «14 strings still to translate — 89%» for ever, next to a
		// button saying «Everything is translated» (4/10/2026: the 14 were the logo and photos).
		$strings     = Database::strings_table();
		$occurrences = Database::occurrences_table();
		// 18/10/2026 (translaterocket.com, Federico: «the count must reach 100%»): a sentence that is on no page
		// any more — a changelog line rewritten, a paragraph deleted, text of a page taken off the list — kept its
		// row and its translations, and 887 of them counted as the site's: 269 «missing» for ever. What counts
		// is what is on the pages: a sentence with at least one page to its name. The rows stay (an old
		// translation comes back the day the sentence does); they just do not count.
		$detected = self::detected_count();

		// Only translations whose string still exists and is on a page: a translation left behind by a
		// deleted string (a page reset, an old test) made «translated» bigger than
		// «detected», and «missing» clamped to 0 — the guide said «Everything is
		// translated» with a new phrase still waiting (30/09/2026).
		$translated = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$translations} tr
				 WHERE tr.language = %s AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> ''
				   AND tr.string_id IN ( SELECT /*+ SUBQUERY(MATERIALIZATION) */ s.id FROM {$strings} s WHERE s.type <> 'image' AND EXISTS ( SELECT 1 FROM {$occurrences} o WHERE o.string_id = s.id ) )",
				$lang
			)
		); // phpcs:ignore WordPress.DB

		return array(
			'detected'   => $detected,
			'translated' => $translated,
			'missing'    => max( 0, $detected - $translated ),
		);
	}

	/**
	 * Pages (distinct URLs) with per-language progress.
	 *
	 * @return array<int,object>
	 */
	public static function pages_with_stats( string $lang ): array {
		global $wpdb;
		$occurrences  = Database::occurrences_table();
		$translations = Database::translations_table();
		$strings      = Database::strings_table();
		// 11/10/2026 (Federico: «è al 70% ma non mi dà la possibilità di tradurre»): a page counted its images
		// and the sentences deleted since, which no engine can translate, and stayed at 94% for ever beside a
		// language at 100%. Same rules as language_stats(): only sentences that exist, images left out.
		// 16/10/2026 (big-site probe, 5.000 pages / 226.000 occurrences): 6 s, on every visit of the Translations screen
		// and on every «Show more». Kept until something really changes (see stats_key()).
		$firma  = self::stats_key( $lang );
		$tenuti = get_transient( 'trrocket_psp_' . $lang ); // one place per language, the signature inside
		if ( is_array( $tenuti ) && isset( $tenuti['firma'] ) && $firma === $tenuti['firma'] ) {
			return (array) $tenuti['righe'];
		}
		$righe = (array) $wpdb->get_results(
			$wpdb->prepare(
				// The same numbers as joining strings and translations row by row (checked on the big site, with images,
				// empty and unfinished translations, orphan rows), but each list is read once: 11 s -> 2 s on 226.000 rows.
				"SELECT o.url_hash AS url_hash,
						MAX(o.url) AS url,
						MAX(o.title) AS title,
						COUNT(*) AS total,
						SUM( o.string_id IN (
							SELECT tr.string_id FROM {$translations} tr
							WHERE tr.language = %s AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> ''
						) ) AS translated
				 FROM {$occurrences} o
				 WHERE o.url <> %s
				   AND o.string_id IN ( SELECT /*+ SUBQUERY(MATERIALIZATION) */ st.id FROM {$strings} st WHERE st.type <> 'image' )
				 GROUP BY o.url_hash
				 ORDER BY url ASC",
				$lang,
				self::INTERFACE_URL
			)
		); // phpcs:ignore WordPress.DB
		set_transient( 'trrocket_psp_' . $lang, array( 'firma' => $firma, 'righe' => $righe ), 10 * MINUTE_IN_SECONDS );
		return $righe;
	}

	/**
	 * A count of one language, kept until something that can change it changes.
	 *
	 * @param string   $what  Which count (part of the name it is kept under).
	 * @param string   $lang  Language.
	 * @param callable $conta Counts it now.
	 * @param bool     $calm  A count for reading only: on a big site, where counting is slow, it may be up to a few
	 *                        minutes behind while the site translates.
	 * @return mixed
	 */
	private static function conto( string $what, string $lang, callable $conta, bool $calm = false ) {
		global $wpdb;
		$fatti = &self::$fatti_conti;
		// What changes when a count can change: a translation saved (map generation), sentences added or deleted,
		// pages read, translations added or deleted in this language. Read at every call, never kept: the AI step
		// translates and then asks how many are left, in the same request. Indexed counts: milliseconds.
		$gen    = get_option( 'trrocket_map_gen', array() );
		// 1.8.27 (28/10/2026, globaltoolszone, 780.000 translations: «one from strings… is giving headaches»): this signature
		// ran at EVERY call — 2 counts × 13 languages = 26 times per screen — and its COUNT(*) on the translations table
		// of one language was itself a scan of 780.000 rows. Now: once per request, and only the highest ids (index-only,
		// a millisecond): sentences added, pages read, translations added. What is saved or deleted in a language bumps
		// its map generation (flush_maps), which is the other half of the signature.
		// 1.8.30: read again after the plugin itself adds, deletes or forgets something in the same request (see
		// forget_counts()), and «a page taken off the list» is part of it too.
		if ( null === self::$firma_db ) {
			$st             = Database::strings_table();
			$tr             = Database::translations_table();
			$oc             = Database::occurrences_table();
			self::$firma_db = $wpdb->get_row( "SELECT /* trr-firma */ (SELECT COUNT(*) FROM {$st}) AS s, (SELECT MAX(id) FROM {$st}) AS ms, (SELECT MAX(id) FROM {$oc}) AS mo, (SELECT MAX(id) FROM {$tr}) AS mt", ARRAY_N ); // phpcs:ignore WordPress.DB
		}
		$firma = md5( $lang . '|' . ( is_array( $gen ) ? (int) ( $gen[ $lang ] ?? 1 ) : 1 ) . '|' . (int) get_option( 'trrocket_pages_gen', 0 ) . '|' . implode( '|', (array) self::$firma_db ) );
		$nome  = 'trrocket_cn' . $what . '_' . $lang; // one place per count and language, the signature inside
		if ( isset( $fatti[ $nome ] ) && $firma === $fatti[ $nome ]['firma'] ) {
			return $fatti[ $nome ]['v'];
		}
		// 27/10/2026: kept in an option, not a transient — with an object cache (LiteSpeed, Redis) emptied by every
		// purge, the transient was gone at every look and each screen counted everything again.
		$tenuto = get_option( $nome );
		$fresco = is_array( $tenuto ) && isset( $tenuto['firma'], $tenuto['v'] );
		// 1.8.30: what changes outside the plugin (phpMyAdmin, another plugin) moves no signature: a count is never
		// older than 10 minutes — an hour where counting is slow (a big site: Matjaž, 29/10/2026, «wp-admin and its
		// counting still causing trouble… slow queries that add up»), so a screen never pays for it every 10 minutes.
		$costo   = (float) ( $tenuto['secs'] ?? 0 );
		$vecchio = $costo >= 0.1 ? 3600 : 600;
		if ( $fresco && ( $firma !== $tenuto['firma'] || ( time() - (int) ( $tenuto['at'] ?? 0 ) ) >= $vecchio ) ) {
			$fresco = false;
		}
		if ( ! $fresco && $calm && $costo >= 0.1 && is_array( $tenuto ) && isset( $tenuto['v'] ) && ! self::$conta_ora ) {
			// 1.8.30.1 (30/10/2026, Matjaž: «as soon as my patches are gone it's even worse on admin page»; his size on
			// the bench, 13 languages translating: the plugin's start page 28-34 s, 28-46 counts of ~1 s each, on 1.8.29
			// too). Something changed — on a big site that translates, every second — or the hour passed: a screen that
			// only SHOWS the number gets the last one at once, and the count is done again after the page has been sent,
			// one at a time, at most one every 20 s (refresh_later()). A small site (a count under 0,1 s) counts now.
			self::refresh_later( $nome, $conta, $firma );
			$fatti[ $nome ] = array( 'firma' => $firma, 'v' => $tenuto['v'] );
			return $tenuto['v'];
		}
		if ( ! $fresco ) {
			$t0     = microtime( true );
			$v      = $conta();
			$tenuto = array(
				'firma' => $firma,
				'v'     => $v,
				'secs'  => round( microtime( true ) - $t0, 3 ),
				'at'    => time(),
			);
			update_option( $nome, $tenuto, false );
		}
		$fatti[ $nome ] = array( 'firma' => $firma, 'v' => $tenuto['v'] );
		return $tenuto['v'];
	}

	/**
	 * The name the per-page numbers of a language are kept under: it changes, and so they are counted again, when a
	 * translation is saved (the map generation), when sentences or pages are added or deleted, when a page is taken
	 * off the list (trrocket_pages_gen) and when translations are added or deleted. Read at every call: indexed counts,
	 * milliseconds even with hundreds of thousands of rows.
	 */
	private static function stats_key( string $lang ): string {
		global $wpdb;
		$gen = get_option( 'trrocket_map_gen', array() );
		$oc  = Database::occurrences_table();
		$st  = Database::strings_table();
		$tr  = Database::translations_table();
		$n   = $wpdb->get_row( $wpdb->prepare( "SELECT (SELECT MAX(id) FROM {$oc}) AS mo, (SELECT COUNT(*) FROM {$st}) AS s, (SELECT MAX(id) FROM {$st}) AS ms, (SELECT COUNT(*) FROM {$tr} WHERE language = %s) AS t", $lang ), ARRAY_N ); // phpcs:ignore WordPress.DB
		return md5( $lang . '|' . ( is_array( $gen ) ? (int) ( $gen[ $lang ] ?? 1 ) : 1 ) . '|' . (int) get_option( 'trrocket_pages_gen', 0 ) . '|' . implode( '|', (array) $n ) );
	}

	/**
	 * Who translated each page in a language (13/10/2026, Federico: «a tag with the translator used for that page,
	 * several when there were several, just to keep a trace»). The engine is already saved with every translated
	 * sentence: here it is counted page by page.
	 *
	 * @return array<string,array<string,int>> url_hash => provider id => translated sentences, most first.
	 */
	public static function engines_by_page( string $lang ): array {
		global $wpdb;
		$firma  = self::stats_key( $lang ); // 2,4 s on the big site: kept like pages_with_stats()
		$tenuti = get_transient( 'trrocket_pse_' . $lang );
		if ( is_array( $tenuti ) && isset( $tenuti['firma'] ) && $firma === $tenuti['firma'] ) {
			return (array) $tenuti['righe'];
		}
		$occurrences  = Database::occurrences_table();
		$translations = Database::translations_table();
		$strings      = Database::strings_table();
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				// As in pages_with_stats(): each list read once (2,7 s -> 1,2 s on the big site, same rows).
				"SELECT o.url_hash AS url_hash, ok.provider AS provider, COUNT(*) AS n
				 FROM {$occurrences} o
				 INNER JOIN (
					SELECT /*+ NO_MERGE() */ tr.string_id, COALESCE( NULLIF( tr.provider, '' ), 'unknown' ) AS provider FROM {$translations} tr
					WHERE tr.language = %s AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> ''
				 ) ok ON ok.string_id = o.string_id
				 WHERE o.string_id IN ( SELECT /*+ SUBQUERY(MATERIALIZATION) */ st.id FROM {$strings} st WHERE st.type <> 'image' )
				 GROUP BY o.url_hash, ok.provider",
				$lang
			)
		); // phpcs:ignore WordPress.DB
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r->url_hash ][ (string) $r->provider ] = (int) $r->n;
		}
		foreach ( $out as &$per ) {
			arsort( $per );
		}
		unset( $per );
		set_transient( 'trrocket_pse_' . $lang, array( 'firma' => $firma, 'righe' => $out ), 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Translation progress for the interface-strings page in a language.
	 *
	 * @return array{total:int,translated:int}
	 */
	public static function interface_stats( string $lang ): array {
		$rows  = self::for_page_language( self::url_hash( self::INTERFACE_URL ), $lang );
		$total = count( $rows );
		$done  = 0;
		foreach ( $rows as $row ) {
			if ( (int) $row->status > 0 && null !== $row->translation && '' !== $row->translation ) {
				++$done;
			}
		}
		return array(
			'total'      => $total,
			'translated' => $done,
		);
	}

	/**
	 * The name shown for a page or heading in the translation screens.
	 *
	 * @param string $url   Its URL, or a heading such as «[forms]».
	 * @param string $title Name stored with it.
	 */
	public static function heading_name( string $url, string $title ): string {
		// Texts that are not on a page («[forms]», «[woocommerce emails]»…) are collected while a visitor uses
		// a translated page, with the language pack of that page loaded: their stored name could be in Italian
		// for an administrator who reads English. They are named here, in the reader's language.
		$names = array(
			self::INTERFACE_URL          => __( 'Site interface (themes & plugins)', 'translate-rocket' ),
			Explanations::PAGE           => __( 'Word explanations', 'translate-rocket' ),
			'[forms]'                    => __( 'Forms: messages and e-mails', 'translate-rocket' ),
			'[woocommerce emails]'       => __( 'WooCommerce emails', 'translate-rocket' ),
			'[woocommerce pdf]'          => __( 'WooCommerce PDF documents', 'translate-rocket' ),
			'[contact form 7 e-mails]'   => __( 'Contact Form 7 e-mails', 'translate-rocket' ),
			'[wpforms e-mails]'          => __( 'WPForms e-mails', 'translate-rocket' ),
			'[fluent forms e-mails]'     => __( 'Fluent Forms e-mails', 'translate-rocket' ),
			'[ninja forms e-mails]'      => __( 'Ninja Forms e-mails', 'translate-rocket' ),
			'[formidable e-mails]'       => __( 'Formidable e-mails', 'translate-rocket' ),
			'[everest forms e-mails]'    => __( 'Everest Forms e-mails', 'translate-rocket' ),
			'[sureforms e-mails]'        => __( 'SureForms e-mails', 'translate-rocket' ),
			'[loaded content]'           => __( 'Content loaded by the page (maps, sliders…)', 'translate-rocket' ),
			'[givewp e-mails]'           => __( 'GiveWP e-mails', 'translate-rocket' ),
		);
		if ( isset( $names[ $url ] ) ) {
			return $names[ $url ];
		}
		return '' !== $title ? $title : $url;
	}

	/**
	 * URL + title for a page, looked up by its url hash.
	 */
	public static function page_info( string $url_hash ): ?object {
		global $wpdb;
		$occurrences = Database::occurrences_table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT MAX(url) AS url, MAX(title) AS title FROM {$occurrences} WHERE url_hash = %s",
				$url_hash
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * Strings on one page joined with their translation for the editor.
	 *
	 * @return array<int,object>
	 */
	public static function for_page_language( string $url_hash, string $lang ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();
		$occurrences  = Database::occurrences_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT st.id AS string_id, st.original, st.type, st.context, tr.translation, tr.status, tr.updated_at
				 FROM {$occurrences} o
				 INNER JOIN {$strings} st ON st.id = o.string_id
				 LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
				 WHERE o.url_hash = %s
				 ORDER BY st.id ASC",
				$lang,
				$url_hash
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * Untranslated strings on one page (for the copy-paste export).
	 *
	 * @return array<int,object>
	 */
	public static function untranslated_for_page_language( string $url_hash, string $lang ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();
		$occurrences  = Database::occurrences_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT st.id AS string_id, st.original
				 FROM {$occurrences} o
				 INNER JOIN {$strings} st ON st.id = o.string_id
				 LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
				 WHERE o.url_hash = %s
				   -- 11/10/2026: the «AI» button of a page sent image addresses to the engine, as the
				   -- whole-language button never does (a translated address makes the image disappear).
				   AND st.type <> 'image'
				   AND ( tr.id IS NULL OR tr.status = 0 OR tr.translation IS NULL OR tr.translation = '' )
				 ORDER BY st.id ASC",
				$lang,
				$url_hash
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * All strings joined with their translation for a language (flat editor).
	 *
	 * @return array<int,object>
	 */
	public static function for_language( string $lang, int $limit = 300, int $offset = 0 ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT st.id AS string_id, st.original, st.type, st.context, tr.translation, tr.status
				 FROM {$strings} st
				 LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
				 ORDER BY st.id ASC
				 LIMIT %d OFFSET %d",
				$lang,
				$limit,
				$offset
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * Search every string (and its translation) for a language — the Translation
	 * Memory. Matches the source or the translation text; optionally only the
	 * still-missing ones.
	 *
	 * @param string $lang         Language code.
	 * @param string $term         Search term (empty = everything).
	 * @param int    $limit        Max rows.
	 * @param bool   $only_missing Only rows without a translation yet.
	 * @return array<int,object>
	 */
	public static function search( string $lang, string $term = '', int $limit = 300, bool $only_missing = false, int $offset = 0, bool $only_kept = false ): array {
		global $wpdb;
		list( $sql, $args ) = self::search_sql( 'st.id AS string_id, st.original, st.type, st.context, tr.translation, tr.status', $lang, $term, $only_missing, $only_kept );
		$sql   .= ' ORDER BY st.id ASC LIMIT %d OFFSET %d';
		$args[] = $limit;
		$args[] = max( 0, $offset );
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * How many strings search() would find with no limit: the Memory screen shows them 50 at a time (14/10/2026,
	 * the visual check: 300 rows at once made a page of 20,000 pixels, and «300 strings» hid the real total).
	 */
	public static function search_count( string $lang, string $term = '', bool $only_missing = false, bool $only_kept = false ): int {
		global $wpdb;
		list( $sql, $args ) = self::search_sql( 'COUNT(*)', $lang, $term, $only_missing, $only_kept );
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The query of search() and search_count().
	 *
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function search_sql( string $campi, string $lang, string $term, bool $only_missing, bool $only_kept = false ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		$where = array();
		$args  = array( $lang );
		if ( '' !== $term ) {
			$like    = '%' . $wpdb->esc_like( $term ) . '%';
			$where[] = '( st.original LIKE %s OR tr.translation LIKE %s )';
			$args[]  = $like;
			$args[]  = $like;
		}
		if ( $only_missing ) {
			$where[] = "( tr.id IS NULL OR tr.status = 0 OR tr.translation IS NULL OR tr.translation = '' )";
		}
		if ( $only_kept ) {
			// 1.8.8: the sentences an engine left as they were (a name, text in another language).
			$where[] = "tr.provider = 'kept'";
		}

		$sql = "SELECT {$campi}
				FROM {$strings} st
				LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s";
		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where );
		}
		return array( $sql, $args );
	}

	/**
	 * How many source strings still have no usable translation in this language.
	 *
	 * Counts from the strings table with a LEFT JOIN, so a string that has never
	 * been queued for this language is included. language_stats() cannot do that:
	 * it counts rows in the translations table, so anything never touched for the
	 * language is invisible to it and the total comes out short (186 instead of
	 * 270 on a test site).
	 *
	 * @param string $lang Language code.
	 */
	public static function untranslated_count( string $lang, bool $calm = false ): int {
		// $calm (1.8.27): a screen that only needs to know whether there is work (Labs' browser worker) keeps the last
		// count for a while on a big site while it translates, like the progress numbers (see conto()).
		return (int) self::conto( 'uc', $lang, static function () use ( $lang ) { return self::untranslated_count_now( $lang ); }, $calm );
	}

	/**
	 * untranslated_count() counted now.
	 */
	private static function untranslated_count_now( string $lang ): int {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		$occurrences  = Database::occurrences_table();

		// Only sentences that are on a page (18/10/2026, see language_stats_now()).
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				 FROM {$strings} st
				 LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
				 WHERE st.type <> 'image'
				   AND EXISTS ( SELECT 1 FROM {$occurrences} o WHERE o.string_id = st.id )
				   AND ( tr.id IS NULL OR tr.status = 0 OR tr.translation IS NULL OR tr.translation = '' )",
				$lang
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * How many strings already have a usable translation in this language.
	 *
	 * The exact mirror of untranslated_count(): same exclusions, same idea of
	 * "usable", so the two add up to the total and a percentage built from them
	 * cannot go over 100.
	 *
	 * @param string $lang Language code.
	 */
	public static function translated_count( string $lang, bool $calm = false ): int {
		return (int) self::conto( 'tc', $lang, static function () use ( $lang ) { return self::translated_count_now( $lang ); }, $calm );
	}

	/**
	 * translated_count() counted now.
	 */
	private static function translated_count_now( string $lang ): int {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		$occurrences  = Database::occurrences_table();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				 FROM {$strings} st
				 INNER JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
				 WHERE st.type <> 'image'
				   AND EXISTS ( SELECT 1 FROM {$occurrences} o WHERE o.string_id = st.id )
				   AND tr.status <> 0
				   AND tr.translation IS NOT NULL
				   AND tr.translation <> ''",
				$lang
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * Source rows still without a usable translation in this language.
	 *
	 * @param string $lang  Language code.
	 * @param int    $limit How many rows at most.
	 * @return array<int,object>
	 */
	public static function untranslated_for_language( string $lang, int $limit = 200 ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();
		$occurrences  = Database::occurrences_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT st.id AS string_id, st.original
				 FROM {$strings} st
				 LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
				 -- Le immagini restano fuori: il loro 'testo' e' un indirizzo di
				 -- file, e mandarlo a un traduttore lo storpierebbe facendo
				 -- sparire l'immagine dalla pagina. Si cambiano a mano, con il
				 -- selettore nell'editor visuale.
				 -- 18/10/2026: e restano fuori le frasi che non stanno su nessuna pagina (vedi language_stats_now):
				 -- tradurle costerebbe e non si vedrebbero mai.
				 WHERE st.type <> 'image'
				   AND EXISTS ( SELECT 1 FROM {$occurrences} o WHERE o.string_id = st.id )
				   AND ( tr.id IS NULL OR tr.status = 0 OR tr.translation IS NULL OR tr.translation = '' )
				 ORDER BY st.id ASC
				 LIMIT %d",
				$lang,
				$limit
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * Provider name of a sentence kept as it is: the original stands as its translation.
	 */
	const KEPT = 'kept';

	/**
	 * 4/11/2026 (Federico: «a list of everything not translated, and at some point you accept it as it is»): the
	 * sentences still missing in at least one of these languages, with the languages they miss.
	 *
	 * @param string[] $langs Languages.
	 * @param int      $limit  Sentences at most.
	 * @param int      $offset Sentences skipped first (17/12/2026: «Load more», 100 at a time).
	 * @return array<int,array{id:int,original:string,langs:string[]}>
	 */
	public static function missing_anywhere( array $langs, int $limit = 300, int $offset = 0 ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();
		$occurrences  = Database::occurrences_table();
		$out          = array();
		foreach ( $langs as $l ) {
			// Newest first: what was just written is what one is looking at (same filter as untranslated_for_language()).
			$righe = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT st.id AS string_id, st.original
					 FROM {$strings} st
					 LEFT JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
					 WHERE st.type <> 'image'
					   AND EXISTS ( SELECT 1 FROM {$occurrences} o WHERE o.string_id = st.id )
					   AND ( tr.id IS NULL OR tr.status = 0 OR tr.translation IS NULL OR tr.translation = '' )
					 ORDER BY st.id DESC
					 LIMIT %d",
					(string) $l,
					$limit + $offset // the first limit + offset of every language hold the whole block from offset (all newest first)
				)
			); // phpcs:ignore WordPress.DB
			foreach ( $righe as $r ) {
				$id = (int) $r->string_id;
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = array( 'id' => $id, 'original' => (string) $r->original, 'langs' => array() );
				}
				$out[ $id ]['langs'][] = (string) $l;
			}
		}
		krsort( $out );
		return array_slice( array_values( $out ), $offset, $limit );
	}

	/**
	 * Keeps these sentences as they are in these languages: the original is saved as the translation, so the page
	 * shows what it showed already and the sentence stops counting as missing. Only where there is no usable
	 * translation: one already made is never overwritten. Code samples, names, a line nobody needs translated:
	 * «what is done is done».
	 *
	 * @param int[]    $ids   Source string ids.
	 * @param string[] $langs Languages.
	 * @return int Translations written.
	 */
	public static function keep_as_is( array $ids, array $langs ): int {
		global $wpdb;
		$langs = array_values( array_filter( array_map( 'strval', $langs ), 'strlen' ) );
		$orig  = self::originals( $ids );
		if ( ! $orig || ! $langs ) {
			return 0;
		}
		$tt  = Database::translations_table();
		$now = current_time( 'mysql' );
		$lin = implode( ',', array_fill( 0, count( $langs ), '%s' ) );
		$n   = 0;
		foreach ( array_chunk( array_keys( $orig ), 200 ) as $chunk ) {
			$in   = implode( ',', array_map( 'intval', $chunk ) );
			$done = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT string_id, language FROM {$tt} WHERE string_id IN ({$in}) AND language IN ({$lin}) AND status > 0 AND translation IS NOT NULL AND translation <> ''", $langs ) ) as $r ) { // phpcs:ignore WordPress.DB -- ids are ints, one placeholder per language.
				$done[ $r->string_id . '|' . $r->language ] = true;
			}
			$place = array();
			$vals  = array();
			foreach ( $chunk as $id ) {
				if ( '' === trim( (string) $orig[ $id ] ) ) {
					continue;
				}
				foreach ( $langs as $l ) {
					if ( isset( $done[ $id . '|' . $l ] ) ) {
						continue;
					}
					$place[] = '(%d,%s,%s,2,%s,%s)';
					array_push( $vals, (int) $id, $l, (string) $orig[ $id ], self::KEPT, $now );
				}
			}
			if ( $place ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$tt} (string_id, language, translation, status, provider, updated_at) VALUES " . implode( ',', $place ) . ' ON DUPLICATE KEY UPDATE translation = VALUES(translation), status = VALUES(status), provider = VALUES(provider), updated_at = VALUES(updated_at)', $vals ) ); // phpcs:ignore WordPress.DB
				$n += count( $place );
			}
		}
		foreach ( $langs as $l ) {
			self::flush_maps( $l );
		}
		return $n;
	}

	/**
	 * Sentences kept as they are, with their languages (newest first).
	 *
	 * @param int $limit  Sentences at most.
	 * @param int $offset Sentences skipped first (17/12/2026: «Load more»).
	 * @return array<int,array{id:int,original:string,langs:string[]}>
	 */
	public static function kept_as_is( int $limit = 300, int $offset = 0 ): array {
		global $wpdb;
		$st  = Database::strings_table();
		$tt  = Database::translations_table();
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT st.id, st.original, GROUP_CONCAT(tr.language ORDER BY tr.language) AS langs FROM {$tt} tr JOIN {$st} st ON st.id = tr.string_id WHERE tr.provider = %s GROUP BY st.id, st.original ORDER BY MAX(tr.updated_at) DESC, st.id DESC LIMIT %d OFFSET %d", self::KEPT, $limit, $offset ) ) as $r ) { // phpcs:ignore WordPress.DB
			$out[] = array( 'id' => (int) $r->id, 'original' => (string) $r->original, 'langs' => explode( ',', (string) $r->langs ) );
		}
		return $out;
	}

	/**
	 * How many sentences are kept as they are.
	 */
	public static function kept_count(): int {
		global $wpdb;
		$tt = Database::translations_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT string_id) FROM {$tt} WHERE provider = %s", self::KEPT ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Back to «to translate»: the kept copies of the original go away (translations made since are not touched).
	 *
	 * @param int[] $ids Source string ids.
	 * @return int Rows removed.
	 */
	public static function unkeep( array $ids ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$tt    = Database::translations_table();
		$in    = implode( ',', $ids );
		$langs = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT language FROM {$tt} WHERE provider = %s AND string_id IN ({$in})", self::KEPT ) ); // phpcs:ignore WordPress.DB -- ids are ints.
		$n     = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$tt} WHERE provider = %s AND string_id IN ({$in})", self::KEPT ) ); // phpcs:ignore WordPress.DB -- ids are ints.
		foreach ( $langs as $l ) {
			self::flush_maps( (string) $l );
		}
		return $n;
	}

	/**
	 * The maps are keyed by the source text alone, but the same words can sit in more than one row: once as
	 * page text and once as an attribute (a link whose title repeats its label). 10/11/2026 (Kenan: a menu
	 * item corrected in the visual editor came back wrong after a reload): whichever row the database
	 * returned last used to win, so an old machine translation of the title could replace the correction
	 * made by hand on the text. Now the hand-made one wins over the machine one, and between equals the
	 * most recent.
	 *
	 * @param array<string,string> $rank What already holds each key (status and date), filled here.
	 */
	private static function row_wins( array &$rank, string $key, $status, $updated ): bool {
		$r = (int) $status . '|' . (string) $updated;
		if ( isset( $rank[ $key ] ) && strcmp( $r, $rank[ $key ] ) < 0 ) {
			return false;
		}
		$rank[ $key ] = $r;
		return true;
	}

	/**
	 * Original => translation map for a language (cached in a transient).
	 *
	 * @return array<string,string>
	 */
	public static function map_for_language( string $lang ): array {
		// Per request: unserializing the transient again on every lookup adds up
		// on a submission that translates messages, then e-mails, then labels.
		if ( isset( self::$map_cache[ $lang ] ) ) {
			return self::$map_cache[ $lang ];
		}
		$key    = 'trrocket_map_' . $lang;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			self::$map_cache[ $lang ] = $cached;
			return $cached;
		}

		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT st.original AS o, tr.translation AS t, tr.status AS s, tr.updated_at AS u
				 FROM {$translations} tr
				 INNER JOIN {$strings} st ON st.id = tr.string_id
				 WHERE tr.language = %s AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> ''",
				$lang
			)
		); // phpcs:ignore WordPress.DB

		$map  = array();
		$rank = array();
		foreach ( $rows as $row ) {
			$k = trim( $row->o );
			if ( self::row_wins( $rank, $k, $row->s, $row->u ) ) {
				$map[ $k ] = $row->t;
			}
		}
		unset( $rank );

		// Glossary terms force a fixed translation for an exact string, overriding
		// (or supplying) the stored one — for consistent brand/product wording.
		foreach ( Settings::glossary( $lang ) as $term => $forced ) {
			$term = trim( (string) $term );
			if ( '' !== $term && '' !== (string) $forced ) {
				$map[ $term ] = (string) $forced;
			}
		}

		set_transient( $key, $map, self::MAP_TTL );
		self::$map_cache[ $lang ] = $map;
		return $map;
	}

	/**
	 * Above this many distinct source strings the full language map is too big to
	 * keep loading on every request, and the plugin switches to per-page batch
	 * lookups ("huge-safe" mode). Filterable for testing / edge setups.
	 */
	const HUGE_THRESHOLD = 20000;

	/**
	 * Per-request cache of the huge-mode decision (null = not decided yet).
	 *
	 * @var bool|null
	 */
	private static $is_huge = null;

	/**
	 * The counts' signature read from the tables, once per request (1.8.27); null = read it again.
	 *
	 * @var array|null
	 */
	private static $firma_db = null;

	/**
	 * The counts already given in this request, by option name.
	 *
	 * @var array
	 */
	private static $fatti_conti = array();

	/**
	 * The plugin has just changed sentences, pages or translations: the next count reads the signature again.
	 */
	public static function forget_counts(): void {
		self::$firma_db    = null;
		self::$fatti_conti = array();
	}

	/**
	 * Counts a screen showed old in this request, to be done again after the page is sent: name => [count, signature].
	 *
	 * @var array<string,array{0:callable,1:string}>
	 */
	private static $da_rifare = array();

	/**
	 * True while counting for real (refresh, tests, WP-CLI): no last number handed back.
	 *
	 * @var bool
	 */
	private static $conta_ora = false;

	/**
	 * Counts for reading are exact from here on in this request (WP-CLI, tests), not the last ones kept.
	 */
	public static function counts_exact( bool $si = true ): void {
		self::$conta_ora = $si;
	}

	/**
	 * A count shown old: done again at the end of this request (see refresh_one()).
	 */
	private static function refresh_later( string $nome, callable $conta, string $firma ): void {
		if ( empty( self::$da_rifare ) ) {
			add_action( 'shutdown', array( __CLASS__, 'refresh_one' ), PHP_INT_MAX );
		}
		self::$da_rifare[ $nome ] = array( $conta, $firma );
	}

	/**
	 * After the page has been sent: the oldest of the counts shown old, only one, and only one every 20 s on the whole
	 * site — a big site translating never spends more than a count every 20 s on numbers nobody waits for.
	 */
	public static function refresh_one(): void {
		if ( empty( self::$da_rifare ) ) {
			return;
		}
		if ( time() - (int) get_option( 'trrocket_cn_refresh_at', 0 ) < 20 ) {
			return;
		}
		update_option( 'trrocket_cn_refresh_at', time(), false );
		$scelto = '';
		$quando = PHP_INT_MAX;
		foreach ( array_keys( self::$da_rifare ) as $nome ) {
			$t = get_option( $nome );
			$a = is_array( $t ) ? (int) ( $t['at'] ?? 0 ) : 0;
			if ( $a < $quando ) {
				$quando = $a;
				$scelto = $nome;
			}
		}
		if ( '' === $scelto ) {
			return;
		}
		// The visitor does not wait for it: the answer goes out first where the server allows it.
		if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) && 'cli' !== PHP_SAPI ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			} elseif ( function_exists( 'litespeed_finish_request' ) ) {
				litespeed_finish_request();
			}
		}
		self::rifai( $scelto );
	}

	/**
	 * Every count shown old in this request, done now (tests, WP-CLI).
	 */
	public static function refresh_stale_now(): int {
		$n = 0;
		foreach ( array_keys( self::$da_rifare ) as $nome ) {
			self::rifai( $nome );
			++$n;
		}
		return $n;
	}

	/**
	 * One count done again and kept.
	 */
	private static function rifai( string $nome ): void {
		if ( ! isset( self::$da_rifare[ $nome ] ) ) {
			return;
		}
		list( $conta, $firma ) = self::$da_rifare[ $nome ];
		unset( self::$da_rifare[ $nome ] );
		$t0 = microtime( true );
		$v  = $conta();
		update_option(
			$nome,
			array(
				'firma' => $firma,
				'v'     => $v,
				'secs'  => round( microtime( true ) - $t0, 3 ),
				'at'    => time(),
			),
			false
		);
		unset( self::$fatti_conti[ $nome ] );
	}

	/**
	 * Per-request lookup cache: lang => [ text => translation|null ].
	 * Null marks "asked, no translation" so repeat lookups skip the query too.
	 *
	 * @var array<string,array<string,?string>>
	 */
	private static $lookup_cache = array();

	/**
	 * Per-request copy of the whole-language maps: lang => [ original => translation ].
	 *
	 * @var array<string,array<string,string>>
	 */
	private static $map_cache = array();

	/**
	 * How deep we are inside batch_start()/batch_end() (0 = not in a batch).
	 *
	 * @var int
	 */
	private static $batch = 0;

	/**
	 * 1.8.14: maps flushed once at the end of a translation step, not after every sentence (no transaction: see defer_start).
	 *
	 * @var int
	 */
	private static $defer = 0;

	/**
	 * Languages touched during the current batch, flushed once at batch_end().
	 *
	 * @var array<string,bool>
	 */
	private static $batch_langs = array();

	/**
	 * Start a bulk write (an import file, another plugin's tables).
	 *
	 * An exported TMX of 2,000 translations took 46 seconds to import back
	 * (28/09/2026): every translation was its own disk write, and every one
	 * emptied the language maps again. On Apache with mod_fcgid the request is
	 * cut at 40 seconds and the user got an error page. Inside a batch the writes
	 * share one database transaction and the maps and page cache are emptied once,
	 * at batch_end(). Calls can nest; only the outermost pair does the work.
	 */
	public static function batch_start(): void {
		global $wpdb;
		static $rete = false;
		if ( 0 === self::$batch++ ) {
			self::$batch_langs = array();
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB
		}
		if ( ! $rete ) {
			// Se la richiesta finisce a meta' (un exit, un'eccezione), quel che e'
			// gia' scritto si salva e le mappe si svuotano lo stesso: un import si
			// puo' sempre rifare, e prima di questa modifica restava scritto anche lui.
			$rete = true;
			register_shutdown_function(
				static function () {
					if ( self::$batch > 0 ) {
						self::$batch = 1;
						self::batch_end();
					}
				}
			);
		}
	}

	/**
	 * Close a bulk write: commit, then empty once what each write used to empty.
	 * Always call it (try/finally), or the writes stay uncommitted.
	 */
	/**
	 * 1.8.14 (ticket #22, slow log of a 2-core server): every sentence saved by «Translate all» flushed the maps — an
	 * update_option and a DELETE … LIKE '%_zh' that scans the whole options table — 126 times in one step, with MySQL at
	 * 65% CPU. During a step the flush now waits for the end, once per language. No transaction (unlike batch_start):
	 * a step waits on the engine for up to half a minute, and its rows must not stay locked meanwhile.
	 */
	public static function defer_start(): void {
		++self::$defer;
	}

	/**
	 * End of a step: the maps of the languages written meanwhile are flushed once.
	 */
	public static function defer_end(): void {
		if ( self::$defer <= 0 || --self::$defer > 0 || self::$batch > 0 ) {
			return;
		}
		$lingue            = array_keys( self::$batch_langs );
		self::$batch_langs = array();
		foreach ( $lingue as $lingua ) {
			self::flush_maps( (string) $lingua );
		}
		if ( $lingue ) {
			if ( \TranslateRocket\Cache::in_background() ) {
				\TranslateRocket\Cache::flush_background(); // 21/10/2026: at most every ten minutes (see Cache)
			} else {
				\TranslateRocket\Cache::flush_later();
			}
		}
	}

	public static function batch_end(): void {
		global $wpdb;
		if ( self::$batch <= 0 ) {
			return;
		}
		if ( --self::$batch > 0 ) {
			return;
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB
		$lingue            = array_keys( self::$batch_langs );
		self::$batch_langs = array();
		foreach ( $lingue as $lingua ) {
			self::flush_maps( (string) $lingua );
		}
		if ( $lingue ) {
			\TranslateRocket\Cache::flush_later();
			\TranslateRocket\Admin\NextSteps::forget();
		}
	}

	/**
	 * Whether the site has enough strings that loading a whole language map per
	 * request would hurt. The count is cached briefly — crossing the threshold is
	 * not time-critical and both modes are always correct.
	 */
	public static function is_huge(): bool {
		if ( null !== self::$is_huge ) {
			return self::$is_huge;
		}
		$threshold = (int) apply_filters( 'trrocket_huge_threshold', self::HUGE_THRESHOLD );
		$count     = get_transient( 'trrocket_source_count' );
		if ( false === $count ) {
			$count = self::total_sources();
			set_transient( 'trrocket_source_count', $count, 5 * MINUTE_IN_SECONDS );
		}
		self::$is_huge = (int) $count > $threshold;
		return self::$is_huge;
	}

	/**
	 * Cheap "is there anything translated for this language?" check — replaces
	 * loading the whole map just to see whether it's empty.
	 */
	public static function has_translations( string $lang ): bool {
		static $known = array();
		if ( isset( $known[ $lang ] ) ) {
			return $known[ $lang ];
		}
		global $wpdb;
		$translations   = Database::translations_table();
		$known[ $lang ] = (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$translations}
				 WHERE language = %s AND status > 0 AND translation IS NOT NULL AND translation <> ''
				 LIMIT 1",
				$lang
			)
		); // phpcs:ignore WordPress.DB
		return $known[ $lang ];
	}

	/**
	 * Translations for exactly the given source texts — the mode-aware entry
	 * point every runtime consumer should use. Returns text => translation for
	 * the texts that have one (subset map: existing isset() replacement loops
	 * work unchanged).
	 *
	 * Under the threshold it filters the cached full map (identical behaviour
	 * and cost to before); on huge sites it batch-queries only these texts via
	 * the text_hash index, so memory stays proportional to the page, not the
	 * site. Glossary terms override in both modes, like in the full map.
	 *
	 * @param string[] $texts Source texts (will be trimmed).
	 * @return array<string,string>
	 */
	public static function translate_texts( array $texts, string $lang ): array {
		$wanted = array();
		foreach ( $texts as $text ) {
			$text = trim( (string) $text );
			if ( '' !== $text ) {
				$wanted[ $text ] = true;
			}
		}
		if ( empty( $wanted ) ) {
			return array();
		}

		// 3/11/2026 (ticket 28: «Allowed memory size of 134217728 bytes exhausted» on /fr/wp-json/…/bootstrap, fine in
		// English): a REST or AJAX answer needs a handful of sentences, not the whole language — loading the full map
		// (every row, then the array, then its cached copy) cost 25+ MB on top of WooCommerce and broke the call.
		// There only the sentences asked for are looked up, unless the map is already in memory.
		$lean = ! isset( self::$map_cache[ $lang ] ) && ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_doing_ajax() );
		if ( isset( self::$map_cache[ $lang ] ) || ( ! $lean && ! self::is_huge() ) ) {
			$map = self::map_for_language( $lang );
			$out = array();
			foreach ( $wanted as $text => $unused ) {
				if ( isset( $map[ $text ] ) ) {
					$out[ $text ] = $map[ $text ];
				}
			}
			return $out;
		}

		if ( ! isset( self::$lookup_cache[ $lang ] ) ) {
			self::$lookup_cache[ $lang ] = array();
		}
		$cache =& self::$lookup_cache[ $lang ];

		// Query only what this request hasn't already asked for.
		$missing = array();
		foreach ( $wanted as $text => $unused ) {
			if ( ! array_key_exists( $text, $cache ) ) {
				$missing[ sha1( $text ) ] = $text;
			}
		}

		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		$rank = array();
		foreach ( array_chunk( array_keys( $missing ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$rows         = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT st.original AS o, tr.translation AS t, tr.status AS s, tr.updated_at AS u
					 FROM {$strings} st
					 INNER JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
					 WHERE st.text_hash IN ({$placeholders})
					   AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> ''",
					array_merge( array( $lang ), $chunk )
				)
			); // phpcs:ignore WordPress.DB
			foreach ( $rows as $row ) {
				$k = trim( $row->o );
				if ( self::row_wins( $rank, $k, $row->s, $row->u ) ) {
					$cache[ $k ] = $row->t;
				}
			}
		}
		// Remember the misses too, so they aren't re-queried this request.
		foreach ( $missing as $text ) {
			if ( ! array_key_exists( $text, $cache ) ) {
				$cache[ $text ] = null;
			}
		}

		$out = array();
		foreach ( $wanted as $text => $unused ) {
			if ( isset( $cache[ $text ] ) ) {
				$out[ $text ] = (string) $cache[ $text ];
			}
		}
		// Glossary terms force a fixed translation for an exact string, exactly
		// like they do in the full map.
		foreach ( Settings::glossary( $lang ) as $term => $forced ) {
			$term = trim( (string) $term );
			if ( '' !== $term && '' !== (string) $forced && isset( $wanted[ $term ] ) ) {
				$out[ $term ] = (string) $forced;
			}
		}
		return $out;
	}

	/**
	 * Like translate_texts(), but only from translations whose origin is not in $escludi
	 * (the «provider» column: 'browser' for the Chrome/Edge translator, 'reuse' for the
	 * copies the memory made — a copy of a browser translation is still browser quality).
	 * Read from the database, not from the page map: the map does not know the origin.
	 * Glossary terms apply as always.
	 *
	 * @param string[] $texts   Source texts.
	 * @param string[] $escludi Origins not to reuse.
	 * @return array<string,string>
	 */
	public static function reusable_texts( array $texts, string $lang, array $escludi ): array {
		$wanted = array();
		foreach ( $texts as $text ) {
			$text = trim( (string) $text );
			if ( '' !== $text ) {
				$wanted[ sha1( $text ) ] = $text;
			}
		}
		$out = array();
		if ( empty( $wanted ) ) {
			return $out;
		}
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();
		$fuori        = implode( ',', array_fill( 0, count( $escludi ), '%s' ) );
		$rank = array();
		foreach ( array_chunk( array_keys( $wanted ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$rows         = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT st.original AS o, tr.translation AS t, tr.status AS s, tr.updated_at AS u
					 FROM {$strings} st
					 INNER JOIN {$translations} tr ON tr.string_id = st.id AND tr.language = %s
					 WHERE st.text_hash IN ({$placeholders})
					   AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> ''"
					. ( $escludi ? " AND ( tr.provider IS NULL OR tr.provider NOT IN ({$fuori}) )" : '' ),
					array_merge( array( $lang ), $chunk, $escludi )
				)
			); // phpcs:ignore WordPress.DB
			foreach ( $rows as $row ) {
				$k = trim( (string) $row->o );
				if ( self::row_wins( $rank, $k, $row->s, $row->u ) ) {
					$out[ $k ] = (string) $row->t;
				}
			}
		}
		return array_merge( $out, self::glossary_texts( array_values( $wanted ), $lang ) );
	}

	/**
	 * Rows whose translation in $lang came from the browser translator — the ones
	 * «Improve with AI» sends to the AI. The copies the memory made of a browser
	 * translation (provider 'reuse', same text) count too: they are browser quality.
	 * Only status 1 (machine): a translation a person saved (status 2) is never touched.
	 *
	 * @return array<int,object> rows with string_id and original
	 */
	public static function browser_rows( string $lang, int $limit = 1000 ): array {
		global $wpdb;
		$st = Database::strings_table();
		$tr = Database::translations_table();
		return (array) $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
			"SELECT st.id AS string_id, st.original
			 FROM {$st} st INNER JOIN {$tr} t ON t.string_id = st.id AND t.language = %s
			 WHERE t.status = 1
			   AND ( t.provider = 'browser'
			         OR ( t.provider = 'reuse' AND EXISTS (
			              SELECT 1 FROM {$st} s2 INNER JOIN {$tr} t2 ON t2.string_id = s2.id AND t2.language = %s
			              WHERE s2.text_hash = st.text_hash AND t2.provider = 'browser' ) ) )
			 ORDER BY st.id LIMIT %d",
			$lang,
			$lang,
			$limit
		) );
	}

	/**
	 * How many translations in $lang came from the browser translator (see browser_rows()).
	 */
	public static function browser_count( string $lang ): int {
		return count( self::browser_rows( $lang, 100000 ) );
	}

	/**
	 * Only the glossary: the texts that have a fixed translation set by the site owner.
	 *
	 * @param string[] $texts Source texts.
	 * @return array<string,string>
	 */
	public static function glossary_texts( array $texts, string $lang ): array {
		$wanted = array();
		foreach ( $texts as $text ) {
			$wanted[ trim( (string) $text ) ] = true;
		}
		$out = array();
		foreach ( Settings::glossary( $lang ) as $term => $forced ) {
			$term = trim( (string) $term );
			if ( '' !== $term && '' !== (string) $forced && isset( $wanted[ $term ] ) ) {
				$out[ $term ] = (string) $forced;
			}
		}
		return $out;
	}

	/**
	 * Original => translation map for ONE page (by url hash) — used in huge mode
	 * where a whole-language map is off the table but a page-sized one is fine
	 * (e.g. the [interface] strings for the gettext layer). Cached per language
	 * and invalidated together with the full map.
	 *
	 * @return array<string,string>
	 */

	/**
	 * Generation number of the per-page maps of one language.
	 *
	 * flush_maps() used to invalidate those maps by DELETEing their rows from
	 * wp_options. That only works when transients live in the database: with a
	 * persistent object cache (Redis, Memcached — what Cloudways and most managed
	 * hosts run) they never touch wp_options, so the DELETE matched nothing and an
	 * edited translation kept being served from a stale map for up to twelve hours.
	 * Putting a number in the key invalidates them wherever they are stored, exactly
	 * as Cache::version() already does for whole pages.
	 */
	private static function map_gen( string $lang ): int {
		$gen = get_option( 'trrocket_map_gen', array() );
		return (int) ( is_array( $gen ) ? ( $gen[ $lang ] ?? 1 ) : 1 );
	}

	public static function map_for_page( string $url_hash, string $lang ): array {
		$key    = 'trrocket_pmap_' . substr( $url_hash, 0, 12 ) . '_' . $lang . '_' . self::map_gen( $lang );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$map  = array();
		$rank = array();
		foreach ( self::for_page_language( $url_hash, $lang ) as $row ) {
			if ( (int) $row->status > 0 && null !== $row->translation && '' !== $row->translation ) {
				$k = trim( $row->original );
				if ( self::row_wins( $rank, $k, $row->status, $row->updated_at ?? '' ) ) {
					$map[ $k ] = $row->translation;
				}
			}
		}
		foreach ( Settings::glossary( $lang ) as $term => $forced ) {
			$term = trim( (string) $term );
			if ( '' !== $term && '' !== (string) $forced ) {
				$map[ $term ] = (string) $forced;
			}
		}
		set_transient( $key, $map, self::MAP_TTL );
		return $map;
	}

	/**
	 * Drop every cached map/lookup artefact for a language (full map + page maps).
	 */
	public static function flush_maps( string $lang ): void {
		global $wpdb;
		self::forget_counts();
		delete_transient( 'trrocket_map_' . $lang );
		// Il numero di generazione: e' quello che invalida davvero le mappe per
		// pagina quando i transient NON stanno nel database (Redis, Memcached).
		$gen           = get_option( 'trrocket_map_gen', array() );
		$gen           = is_array( $gen ) ? $gen : array();
		$gen[ $lang ]  = ( (int) ( $gen[ $lang ] ?? 1 ) ) + 1;
		update_option( 'trrocket_map_gen', $gen, false );
		$suffix = '%' . $wpdb->esc_like( '_' . $lang );
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_trrocket_pmap_' ) . $suffix,
				$wpdb->esc_like( '_transient_timeout_trrocket_pmap_' ) . $suffix
			)
		); // phpcs:ignore WordPress.DB
		unset( self::$lookup_cache[ $lang ], self::$map_cache[ $lang ] );
	}

	/**
	 * The source text behind each of these string ids, as id => original.
	 *
	 * Used to check translations that arrive from outside PHP: the caller says
	 * "this id holds this text", and this is how that claim gets verified.
	 *
	 * @param int[] $ids String ids.
	 * @return array<int,string>
	 */
	public static function originals_by_id( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_unique( array_map( 'intval', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}
		$strings = Database::strings_table();
		$holes   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours, the rest are %d placeholders.
				"SELECT id, original FROM {$strings} WHERE id IN ({$holes})",
				$ids
			)
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->id ] = (string) $row->original;
		}
		return $out;
	}

	/**
	 * The original text of several strings at once, by id.
	 *
	 * @param int[] $ids String ids.
	 * @return array<int,string> id => original
	 */
	public static function originals( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$table = Database::strings_table();
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, original FROM {$table} WHERE id IN ({$in})", $ids ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->id ] = (string) $row->original;
		}
		return $out;
	}

	/**
	 * Of the boxes of a screen, the ones the person really changed, sanitized (23/12/2026: saving a page or a slice of
	 * the memory rewrote every box shown, and the machine's translations became «human», with their engine forgotten).
	 *
	 * @param mixed  $posted string id => text, as posted (unslashed).
	 * @param string $lang   Language.
	 * @return array<int,string>
	 */
	public static function changed_only( $posted, string $lang ): array {
		global $wpdb;
		$testi = array();
		foreach ( (array) $posted as $id => $t ) {
			if ( (int) $id > 0 && is_scalar( $t ) ) {
				$testi[ (int) $id ] = \TranslateRocket\Frontend\InlineText::sanitize( (string) $t );
			}
		}
		$tab    = Database::translations_table();
		$uguale = static fn( string $x ): string => trim( str_replace( "\r\n", "\n", $x ) );
		foreach ( array_chunk( array_keys( $testi ), 500 ) as $ids ) {
			$ora = array();
			$in  = implode( ',', $ids ); // integers, cast above
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT string_id, translation FROM {$tab} WHERE language = %s AND string_id IN ({$in})", $lang ) ) as $r ) { // phpcs:ignore WordPress.DB
				$ora[ (int) $r->string_id ] = (string) $r->translation;
			}
			foreach ( $ids as $id ) {
				if ( $uguale( \TranslateRocket\Frontend\InlineText::sanitize( $ora[ $id ] ?? '' ) ) === $uguale( $testi[ $id ] ) ) {
					unset( $testi[ $id ] );
				}
			}
		}
		return $testi;
	}

	/**
	 * Save (upsert) one human translation and invalidate the cached map.
	 *
	 * A sentence that holds a link or a bold word travels with numbered marks in
	 * it (see InlineText). A translation that lost them, or grew new ones, cannot
	 * be put back into the page: it would leave the visitor looking at the
	 * original text with nobody able to say why. Such a translation is refused
	 * here, whoever sent it, and the caller is told so it can say something.
	 *
	 * @return bool False when the translation was refused.
	 */
	public static function save_translation( int $string_id, string $lang, string $translation, int $status = 2, ?string $provider = null ): bool {
		global $wpdb;
		$translations = Database::translations_table();

		$translation = trim( $translation );
		if ( '' !== $translation ) {
			$originali = self::originals( array( $string_id ) );
			$originale = $originali[ $string_id ] ?? '';
			// Security audit 7/10/2026: whatever the channel, a translation never carries markup
			// its original did not have (scripts, handlers, tags). One place, for every writer.
			$translation = trim( Kses::like_original( (string) $originale, $translation ) );
			if ( '' === $translation ) {
				return false;
			}
			// 1.8.36: in the alphabet the owner chose (Serbian), whatever wrote it - engine, editor, import, Labs.
			$translation = Script::apply( $lang, $translation, (string) $originale );
			if ( \TranslateRocket\Frontend\InlineText::has_parts( $originale )
				&& ! \TranslateRocket\Frontend\InlineText::parts_ok( $originale, $translation ) ) {
				return false;
			}
		}
		$status      = ( '' === $translation ) ? 0 : $status; // 1 = machine, 2 = human.

		// What was there before, for whoever keeps a history (TranslateRocket Labs). One more
		// query per save, and only when someone listens.
		$ascolta = has_action( 'trrocket_translation_changed' );
		$prima   = $ascolta ? $wpdb->get_row( $wpdb->prepare( "SELECT translation, status, provider FROM {$translations} WHERE string_id = %d AND language = %s", $string_id, $lang ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$translations} (string_id, language, translation, status, provider, updated_at)
				 VALUES (%d, %s, %s, %d, %s, %s)
				 ON DUPLICATE KEY UPDATE translation = VALUES(translation), status = VALUES(status), provider = VALUES(provider), updated_at = VALUES(updated_at)",
				$string_id,
				$lang,
				$translation,
				$status,
				(string) $provider,
				current_time( 'mysql' )
			)
		); // phpcs:ignore WordPress.DB

		if ( $ascolta ) {
			/**
			 * A translation was saved.
			 *
			 * @param int        $string_id Source string.
			 * @param string     $lang      Language.
			 * @param array|null $before    translation, status, provider before (null: there was none).
			 * @param array      $after     translation, status, provider now.
			 */
			do_action( 'trrocket_translation_changed', $string_id, $lang, $prima, array( 'translation' => $translation, 'status' => $status, 'provider' => (string) $provider ) );
		}

		if ( self::$batch > 0 || self::$defer > 0 ) {
			// Dentro un import (o un passo di traduzione, 1.8.14): mappe e cache si svuotano una volta sola, alla fine.
			self::$batch_langs[ $lang ] = true;
			unset( self::$lookup_cache[ $lang ], self::$map_cache[ $lang ] );
			return true;
		}
		self::flush_maps( $lang );
		// La pagina tradotta che sta in cache mostra ancora la traduzione di prima:
		// va buttata, o la correzione non si vede. Si prenota invece di eseguirla
		// subito, cosi' un salvataggio in blocco la paga una volta sola: vedi
		// Cache::flush_later().
		\TranslateRocket\Cache::flush_later();
		// Un passo del pannello puo' essersi chiuso proprio adesso.
		\TranslateRocket\Admin\NextSteps::forget();
		return true;
	}

	/**
	 * Before translations are deleted on purpose (a page reset, «Remove» after an import): tell whoever
	 * keeps a history what goes. Nothing at all when nobody listens.
	 *
	 * @param string $where SQL condition on the translations table, aliased «tr» (with %s/%d placeholders).
	 * @param array  $args  Its values.
	 * @param string $why   reset | import-check | …
	 */
	public static function deleting( string $where, array $args, string $why ): void {
		if ( ! has_action( 'trrocket_translation_deleted' ) ) {
			return;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT tr.string_id, tr.language, tr.translation, tr.status, tr.provider FROM ' . Database::translations_table() . " tr WHERE {$where}", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			/**
			 * A translation is about to be deleted on purpose.
			 *
			 * @param int    $string_id Source string.
			 * @param string $lang      Language.
			 * @param array  $before    translation, status, provider.
			 * @param string $why       Why.
			 */
			do_action( 'trrocket_translation_deleted', (int) $r['string_id'], (string) $r['language'], $r, $why );
		}
	}

	/**
	 * Delete every translation of one page for a language (intentional reset).
	 */
	public static function reset_page( string $url_hash, string $lang ): void {
		global $wpdb;
		$translations = Database::translations_table();
		$occurrences  = Database::occurrences_table();
		self::deleting( "tr.language = %s AND tr.string_id IN (SELECT o.string_id FROM {$occurrences} o WHERE o.url_hash = %s)", array( $lang, $url_hash ), 'reset' );
		$wpdb->query(
			$wpdb->prepare(
				"DELETE tr FROM {$translations} tr
				 INNER JOIN {$occurrences} o ON o.string_id = tr.string_id
				 WHERE o.url_hash = %s AND tr.language = %s",
				$url_hash,
				$lang
			)
		); // phpcs:ignore WordPress.DB
		self::flush_maps( $lang );
	}

	/**
	 * Remove a page from tracking entirely (its string↔page occurrences), to
	 * clear a stale or accidentally-collected (404) page from the list. Shared
	 * source strings/translations are left untouched.
	 */
	public static function forget_page( string $url_hash ): void {
		global $wpdb;
		self::forget_counts();
		$occurrences = Database::occurrences_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$occurrences} WHERE url_hash = %s", $url_hash ) ); // phpcs:ignore WordPress.DB
		update_option( 'trrocket_pages_gen', (int) get_option( 'trrocket_pages_gen', 0 ) + 1, false ); // the page lists count again
	}

	/**
	 * Cutoff datetime (UTC) for "not seen in the last N days".
	 */
	private static function stale_cutoff( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
	}

	/**
	 * How many strings haven't been seen on any page in the last N days (their
	 * newest occurrence is older than the cutoff, or they have none at all).
	 */
	public static function count_stale( int $days = 30 ): int {
		global $wpdb;
		Explanations::touch(); // in use, although no page of the site carries them
		$strings     = Database::strings_table();
		$occurrences = Database::occurrences_table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT st.id FROM {$strings} st
					INNER JOIN {$occurrences} o ON o.string_id = st.id
					GROUP BY st.id
					HAVING MAX(o.last_seen) < %s
				) t",
				self::stale_cutoff( $days )
			)
		); // phpcs:ignore WordPress.DB
	}

	/**
	 * Delete strings not seen on any page in the last N days, with their
	 * translations and occurrences — frees the list of content that no longer
	 * exists. Returns how many strings were removed.
	 */
	public static function delete_stale( int $days = 30 ): int {
		global $wpdb;
		Explanations::touch(); // in use, although no page of the site carries them
		self::forget_counts();
		$strings      = Database::strings_table();
		$translations = Database::translations_table();
		$occurrences  = Database::occurrences_table();

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT st.id FROM {$strings} st
				 INNER JOIN {$occurrences} o ON o.string_id = st.id
				 GROUP BY st.id
				 HAVING MAX(o.last_seen) < %s",
				self::stale_cutoff( $days )
			)
		); // phpcs:ignore WordPress.DB

		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$translations} WHERE string_id IN ({$ph})", $ids ) ); // phpcs:ignore WordPress.DB -- dynamic %d list for IN(), one placeholder per value.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$occurrences} WHERE string_id IN ({$ph})", $ids ) ); // phpcs:ignore WordPress.DB -- dynamic %d list for IN(), one placeholder per value.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$strings} WHERE id IN ({$ph})", $ids ) ); // phpcs:ignore WordPress.DB -- dynamic %d list for IN(), one placeholder per value.
		// The cached language/page maps may reference deleted strings — drop them.
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_trrocket_map_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_trrocket_map_' ) . '%',
			$wpdb->esc_like( '_transient_trrocket_pmap_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_trrocket_pmap_' ) . '%'
		) );
		return count( $ids );
	}

	/**
	 * Create a source string (if new) and store its translation in one call.
	 * Used by migration importers. Returns true if a translation was stored.
	 */
	public static function store_imported( string $original, string $lang, string $translation, string $type = 'text', ?string $context = null ): bool {
		$original    = trim( $original );
		$translation = trim( $translation );
		if ( '' === $original || '' === $translation ) {
			return false;
		}

		// Imported strings come from files/tables the site owner did not author
		// by hand (a Weglot export, another plugin's tables). The engine only
		// ever re-injects them as text nodes and attribute values, but the
		// gettext layer substitutes them raw into __() output, so an untrusted
		// "<script>…" translation would be stored XSS. Strip disallowed markup
		// with the plugin's own ruleset — legitimate translations keep their
		// inline formatting; scripts and event handlers are removed. Site
		// administrators with the unfiltered_html capability keep full freedom.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			// A whole sentence carries numbered marks where its links and bold words
			// are ("<1>booking conditions</1>"). The cleaning would take them for
			// broken tags and throw them away, leaving a translation that can never
			// be put back into the page: they are set aside first and restored after.
			// Only those numbered marks come back, never a real tag.
			$con_parti   = \TranslateRocket\Frontend\InlineText::has_parts( $translation );
			$pulita      = Kses::translation( $con_parti ? \TranslateRocket\Frontend\InlineText::mask_parts( $translation ) : $translation );
			$translation = trim( $con_parti ? \TranslateRocket\Frontend\InlineText::unmask_parts( $pulita ) : $pulita );
			if ( '' === $translation ) {
				return false;
			}
		}

		// The engine writes a translation into the page as TEXT, so an entity in it
		// is shown literally: "cozinha &amp; banho" appeared as "&amp;" on the
		// translated page (21/09/2026). Entities come from the other plugin's saved
		// HTML (the block editor stores & as &amp;) and from the cleaning above,
		// which encodes a bare &. When the translation holds no markup at all, it is
		// stored decoded; with markup it is left exactly as cleaned, so nothing that
		// was escaped can turn into a tag.
		$decodificata = html_entity_decode( $translation, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $decodificata !== $translation && false === strpbrk( $translation, '<>' ) && false === strpbrk( $decodificata, '<>' ) ) {
			$translation = trim( $decodificata );
		}

		global $wpdb;
		$id = self::find_or_create( $original, $type, $context );
		if ( ! $id ) {
			return false;
		}
		// A translation corrected by hand (2) or reviewed (3) is never overwritten by an
		// import: importing again — because more was translated in the other plugin, or
		// to be sure — used to bring back the old text over the owner's corrections, and
		// the count stayed the same so nothing showed it (casi raccolti, importatori 28,
		// 25/9/2026).
		$stato = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . Database::translations_table() . ' WHERE string_id = %d AND language = %s', $id, $lang ) ); // phpcs:ignore WordPress.DB
		if ( null !== $stato && (int) $stato >= 2 ) {
			return false;
		}
		self::save_translation( $id, $lang, $translation, 1, 'import' );
		\TranslateRocket\Importers\Check::mark(); // the Import screen rereads what came in
		return true;
	}

	/**
	 * Every source string with its translations, for CSV export.
	 *
	 * @param string[] $langs Target language codes.
	 * @return array<int,array<string,mixed>> Rows: o, type, ctx, tr[lang]=translation.
	 */
	public static function export_rows( array $langs ): array {
		global $wpdb;
		$strings      = Database::strings_table();
		$translations = Database::translations_table();

		if ( empty( $langs ) ) {
			$rows = $wpdb->get_results( "SELECT original AS o, type, context AS ctx FROM {$strings} ORDER BY id" ); // phpcs:ignore WordPress.DB
			return array_map(
				function ( $r ) {
					return array(
						'o'    => (string) $r->o,
						'type' => (string) $r->type,
						'ctx'  => (string) $r->ctx,
						'tr'   => array(),
					);
				},
				$rows
			);
		}

		$placeholders = implode( ',', array_fill( 0, count( $langs ), '%s' ) );
		$rows         = $wpdb->get_results(
			// phpcs:disable WordPress.DB -- dynamic %s list for IN(), one placeholder per language.
			$wpdb->prepare(
				"SELECT s.id, s.original AS o, s.type, s.context AS ctx, t.language AS lang, t.translation AS tr
				 FROM {$strings} s
				 LEFT JOIN {$translations} t ON t.string_id = s.id AND t.language IN ($placeholders)
				 ORDER BY s.id",
				...$langs
			)
			// phpcs:enable WordPress.DB
		);

		$map = array();
		foreach ( $rows as $r ) {
			if ( ! isset( $map[ $r->id ] ) ) {
				$map[ $r->id ] = array(
					'o'    => (string) $r->o,
					'type' => (string) $r->type,
					'ctx'  => (string) $r->ctx,
					'tr'   => array(),
				);
			}
			if ( null !== $r->lang && null !== $r->tr ) {
				$map[ $r->id ]['tr'][ $r->lang ] = (string) $r->tr;
			}
		}
		return array_values( $map );
	}

	/**
	 * The id of a string, created if it is not there yet. 17/10/2026: it was one
	 * «INSERT … ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)», which SQLite (WordPress
	 * Playground, the live preview on wordpress.org, and SQLite sites) refuses: the visual
	 * editor and the importers saved nothing there. Now an ordinary upsert, then the id is
	 * read back by its hash — the same on MySQL, MariaDB and SQLite.
	 *
	 * @param string      $original Source text.
	 * @param string      $type     String type.
	 * @param string|null $context  Context.
	 */
	private static function find_or_create( string $original, string $type, ?string $context ): int {
		global $wpdb;
		$strings = Database::strings_table();
		$hash    = self::hash( $original, $type, $context );
		$now     = current_time( 'mysql' );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$strings} (string_hash, text_hash, original, context, type, first_seen, last_seen)
				 VALUES (%s, %s, %s, %s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)",
				$hash,
				sha1( $original ),
				$original,
				(string) $context,
				$type,
				$now,
				$now
			)
		); // phpcs:ignore WordPress.DB
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$strings} WHERE string_hash = %s", $hash ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Save a translation by its source text (find-or-create the string), marked as
	 * a human edit. Used by the front-end visual editor. Returns true on success.
	 */
	public static function save_by_source( string $original, string $lang, string $translation, string $type = 'text', ?string $context = null ): bool {
		$original = trim( $original );
		if ( '' === $original ) {
			return false;
		}
		$id = self::find_or_create( $original, $type, $context );
		if ( ! $id ) {
			return false;
		}
		// Torna false anche quando la traduzione c'e' ma non e' utilizzabile (i segni
		// dei link persi per strada): chi l'ha mandata deve saperlo.
		return self::save_translation( $id, $lang, $translation, 2, 'visual' );
	}
}
