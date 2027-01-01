<?php
/**
 * Import translations from TranslatePress.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Importers;

use TranslateRocket\Strings;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Slugs;

defined( 'ABSPATH' ) || exit;

/**
 * TranslatePress keeps translations in three tables. We import the two that hold
 * real, reusable content:
 *   - {prefix}trp_dictionary_{source}_{target} : page-content strings (imported).
 *   - {prefix}trp_slug_translations            : translated post slugs (imported).
 * The {prefix}trp_gettext_{target} table (theme/plugin interface) is mostly a copy of the
 * language packs, which TranslateRocket uses directly: only the labels a person changed
 * there (different from the language pack) are imported.
 */
class TranslatePressImporter implements ImporterInterface {

	/** Where a stepped import got to (language index, last dictionary row, translations so far). */
	const CURSOR = 'trrocket_tp_import_cursor';

	/**
	 * How this plugin names its option and its tables: «trp» for TranslatePress. Its forks keep the same layout under
	 * another name (see WebTImporter).
	 */
	protected function prefix(): string {
		return 'trp';
	}

	public function id(): string {
		return 'translatepress';
	}

	public function label(): string {
		return 'TranslatePress';
	}

	/**
	 * @return array<string,mixed>
	 */
	private function settings(): array {
		$s = get_option( $this->prefix() . '_settings' );
		return is_array( $s ) ? $s : array();
	}

	public function is_available(): bool {
		$s = $this->settings();
		return ! empty( $s['default-language'] ) && ! empty( $s['translation-languages'] );
	}

	/**
	 * Map a TranslatePress locale (en_US) to our short code (en).
	 */
	private function map_lang( string $tp ): string {
		$tp  = strtolower( $tp );
		$map = array(
			'pt_br' => 'pt-br',
			// 30/12/2026: Norwegian is «no» here; «nb» is not one of our codes and the whole language was skipped.
			'nb_no' => 'no',
			'nn_no' => 'no',
			'zh_cn' => 'zh',
			'zh_tw' => 'zh-tw',
		);
		return $map[ $tp ] ?? substr( $tp, 0, 2 );
	}

	private function dictionary_table( string $default, string $target ): string {
		global $wpdb;
		// Sanitize identifiers: locale codes can only safely contain [a-z0-9_].
		// This neutralizes any SQL injection via a tampered trp_settings option,
		// since a table name cannot be passed through $wpdb->prepare().
		$clean = static function ( string $code ): string {
			return (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $code ) );
		};
		return $wpdb->prefix . $this->prefix() . '_dictionary_' . $clean( $default ) . '_' . $clean( $target );
	}

	/**
	 * Which rows of a dictionary are real translations (14/10/2026, from TranslatePress' own code): status 1
	 * (machine) and 2 (reviewed by a person); never 0 (not translated) nor 3 (a «similar» sentence TranslatePress
	 * copied by itself), and never an obsolete block (block_type 2, a column older versions do not have).
	 *
	 * @param string $table Dictionary table.
	 */
	private function real_rows( string $table ): string {
		global $wpdb;
		$where = "status IN (1,2) AND translated <> ''";
		$col   = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '` LIKE %s', 'block_type' ) ); // phpcs:ignore WordPress.DB
		if ( null !== $col ) {
			$where .= ' AND ( block_type IS NULL OR block_type <> 2 )';
		}
		return $where;
	}

	/**
	 * An address, not a sentence: TranslatePress keeps translated links in the same table. Links are
	 * localised by the engine itself, so such a row is never imported as text.
	 *
	 * @param string $text Original.
	 */
	private static function only_address( string $text ): bool {
		$t = trim( $text );
		return '' !== $t && ! preg_match( '/\s/u', $t ) && (bool) preg_match( '#^(https?://|//|/|www\.)#i', $t );
	}

	private function table_exists( string $table ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Languages this plugin still has a dictionary for, but that were taken off its list of languages.
	 *
	 * 31/12/2026 (Oliver, a shop moving from WEB-T: «Chinese translations are missing»): the import follows the list
	 * of languages in the other plugin's settings, so a language removed from that list was left out without a word,
	 * its table still full. It is still left out — the owner took it off — but the Import page now says so, by name.
	 *
	 * @return string[] Language names.
	 */
	public function left_out_languages(): array {
		global $wpdb;
		$s = $this->settings();
		if ( empty( $s['default-language'] ) ) {
			return array();
		}
		$head   = $this->dictionary_table( (string) $s['default-language'], '' );
		$listed = array_map( 'strtolower', array_map( 'strval', (array) ( $s['translation-languages'] ?? array() ) ) );
		$out    = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $head ) . '%' ) ) as $table ) { // phpcs:ignore WordPress.DB
			$target = strtolower( substr( (string) $table, strlen( $head ) ) );
			if ( '' === $target || ! preg_match( '/^[a-z0-9_]+$/', $target ) || in_array( $target, $listed, true ) ) {
				continue;
			}
			if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE " . $this->real_rows( $table ) ) ) { // phpcs:ignore WordPress.DB
				continue;
			}
			$lang  = $this->map_lang( $target );
			$out[] = Languages::exists( $lang ) ? Languages::english_label( $lang ) . ' (' . $target . ')' : $target;
		}
		return $out;
	}

	public function count_available(): int {
		global $wpdb;
		$s = $this->settings();
		if ( empty( $s['default-language'] ) ) {
			return 0;
		}
		$total = 0;
		foreach ( (array) ( $s['translation-languages'] ?? array() ) as $target ) {
			if ( $target === $s['default-language'] ) {
				continue;
			}
			$table = $this->dictionary_table( $s['default-language'], $target );
			if ( $this->table_exists( $table ) ) {
				$total += (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE " . $this->real_rows( $table ) ); // phpcs:ignore WordPress.DB
			}
			// The gettext (theme/plugin interface) table is not counted: it is mostly a copy of the
			// language packs, and only the labels changed by hand come in (see import_labels()).
		}
		$slugs = $wpdb->prefix . $this->prefix() . '_slug_translations';
		if ( $this->table_exists( $slugs ) ) {
			$total += (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$slugs}` WHERE translated <> ''" ); // phpcs:ignore WordPress.DB
		}
		return $total;
	}

	public function import(): array {
		global $wpdb;
		$s = $this->settings();
		if ( empty( $s['default-language'] ) ) {
			return array(
				'count' => 0,
				'error' => str_replace( 'TranslatePress', $this->label(), __( 'TranslatePress is not configured.', 'translate-rocket' ) ),
			);
		}

		$our_default = Plugin::instance()->router()->default_language();
		// 26/10/2026 (5.001 rows: 125 s in one request; many hosts cut a request at 30-60 s, so a big TranslatePress
		// site stopped half-way with a 504): the import goes in steps of about 20 seconds. Where it got to is kept
		// (language, last row) and the import page starts the next step by itself until everything is in.
		$cur     = get_option( self::CURSOR );
		$cur     = is_array( $cur ) ? $cur : array( 'lang' => 0, 'id' => 0, 'count' => 0 );
		$count   = (int) $cur['count'];
		$fino    = microtime( true ) + (float) apply_filters( 'trrocket_import_step_seconds', 20 );
		$n_lang  = -1;

		foreach ( (array) ( $s['translation-languages'] ?? array() ) as $target ) {
			if ( $target === $s['default-language'] ) {
				continue;
			}
			++$n_lang;
			if ( $n_lang < (int) $cur['lang'] ) {
				continue; // done in an earlier step
			}
			$lang = $this->map_lang( $target );
			if ( ! Languages::exists( $lang ) || $lang === $our_default ) {
				continue;
			}

			// 1) Page-content dictionary.
			$table = $this->dictionary_table( $s['default-language'], $target );
			$labels_from = $n_lang === (int) $cur['lang'] && isset( $cur['labels'] ) ? (int) $cur['labels'] : null;
			if ( null === $labels_from && $this->table_exists( $table ) ) {
				// 26/10/2026: the whole dictionary in one query filled the memory on big sites (tens of thousands of rows
				// per language): it is read in blocks of 2.000 rows, in id order.
				$dove   = $this->real_rows( $table );
				$ultimo = $n_lang === (int) $cur['lang'] ? (int) $cur['id'] : 0;
				// 30/12/2026 (Oliver): the same words can sit in two rows, «&» and «&amp;», one by a machine and one
				// corrected by a person. They are one sentence here and the last one read stays: the machine rows are
				// read first, the reviewed ones after, so a correction always wins whatever its place in the table.
				$da_stato = $n_lang === (int) $cur['lang'] ? (int) ( $cur['status'] ?? 1 ) : 1;
				foreach ( array( 1, 2 ) as $stato ) {
				if ( $stato < $da_stato ) {
					continue; // done in an earlier step
				}
				if ( $stato > $da_stato ) {
					$ultimo = 0;
				}
				do {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, original, translated, status FROM `{$table}` WHERE {$dove} AND status = %d AND id > %d ORDER BY id LIMIT 2000", $stato, $ultimo ) ); // phpcs:ignore WordPress.DB
				foreach ( $rows as $row ) {
					if ( microtime( true ) >= $fino ) {
						update_option( self::CURSOR, array( 'lang' => $n_lang, 'status' => $stato, 'id' => $ultimo, 'count' => $count ), false );
						return array(
							'count' => $count,
							'error' => '',
							'more'  => true,
						);
					}
					$ultimo = (int) $row->id;
					if ( self::only_address( (string) $row->original ) ) {
						continue;
					}
					// TranslatePress stores its segments in RENDERED form — HTML
					// entities included ("Bed &amp; Breakfast", "pi&ugrave;"). Our
					// engine matches DECODED DOM text ("Bed & Breakfast", "più"),
					// so entity-form rows would never match (and an entity-form
					// translation would print "&amp;" literally). Decode both.
					$original   = html_entity_decode( (string) $row->original, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$translated = html_entity_decode( (string) $row->translated, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

					// The same words in both languages mean two different things here.
					// Approved by a person (status 2), it is a decision — a name, a brand,
					// "Villa Aurora" — and it is kept, so that automatic translation
					// never touches it afterwards. Left by a machine (status 1), it is a
					// sentence nobody translated, and it is skipped like any copy.
					if ( trim( $original ) === trim( $translated ) ) {
						if ( 2 === (int) $row->status && Strings::store_imported( $original, $lang, $translated ) ) {
							++$count;
						}
						continue;
					}
					if ( Comune::coppia( $original, $lang, $translated, true ) ) {
						++$count;
					}
				}
				} while ( 2000 === count( $rows ) );
				}
			}

			// 2) Theme and plugin labels changed by hand.
			$after = $this->import_labels( (string) $target, $lang, (int) $labels_from, $fino, $count );
			if ( null !== $after ) {
				update_option( self::CURSOR, array( 'lang' => $n_lang, 'id' => 0, 'labels' => $after, 'count' => $count ), false );
				return array(
					'count' => $count,
					'error' => '',
					'more'  => true,
				);
			}
		}

		// 3) Translated post slugs (one shared table for all target languages).
		$count += $this->import_slugs( $our_default );
		delete_option( self::CURSOR );

		return array(
			'count' => $count,
			'error' => '',
		);
	}

	/**
	 * 30/12/2026 (Oliver, a shop moving from WEB-T: «will it preserve manually edited WooCommerce strings?»): the labels
	 * of themes and plugins a person changed in the other plugin. Its gettext table marks as «reviewed» every label it
	 * copied from a language pack too, so the status alone says nothing: a label was changed by hand when it differs from
	 * what WordPress itself prints in that language. It is stored under that printed text, the one the page shows.
	 *
	 * @param string $target Locale in the other plugin (it_IT).
	 * @param string $lang   Our language code.
	 * @param int    $after  Last row already done.
	 * @param float  $until  When this step must stop.
	 * @param int    $count  Translations imported so far (updated).
	 * @return int|null The last row done when time ran out, null when the language is finished.
	 */
	private function import_labels( string $target, string $lang, int $after, float $until, int &$count ): ?int {
		global $wpdb;
		$table  = $wpdb->prefix . $this->prefix() . '_gettext_' . preg_replace( '/[^a-z0-9_]/', '', strtolower( $target ) );
		$locale = Languages::page_locale( $lang );
		if ( ! $this->table_exists( $table ) ) {
			return null;
		}
		// Without the language installed every label would look changed.
		if ( 'en_US' !== $locale && ! in_array( $locale, get_available_languages(), true ) ) {
			return null;
		}
		$switched = switch_to_locale( $locale );
		if ( ! $switched && determine_locale() !== $locale ) {
			return null;
		}
		$stop = null;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, original, translated, domain FROM `{$table}` WHERE status = 2 AND translated <> '' AND ( plural_form IS NULL OR plural_form = 0 ) AND id > %d ORDER BY id LIMIT 2000", $after ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $row ) {
				if ( microtime( true ) >= $until ) {
					$stop = $after;
					break 2;
				}
				$after  = (int) $row->id;
				$domain = (string) $row->domain;
				if ( '' === $domain || 'default' === $domain || 'translate-rocket' === $domain ) {
					continue; // WordPress' own labels: the language pack.
				}
				$printed = trim( translate( (string) $row->original, $domain ) ); // phpcs:ignore WordPress.WP.I18n
				$chosen  = trim( (string) $row->translated );
				if ( '' === $printed || self::same_label( $printed, $chosen ) || self::only_address( $printed ) ) {
					continue;
				}
				if ( Strings::store_imported( $printed, $lang, $chosen, 'gettext', $domain ) ) {
					++$count;
				}
			}
		} while ( 2000 === count( (array) $rows ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $stop;
	}

	/**
	 * The same label, written with other entities or spaces.
	 */
	private static function same_label( string $a, string $b ): bool {
		$plain = static function ( string $x ): string {
			return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $x, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		};
		return $plain( $a ) === $plain( $b );
	}

	/**
	 * Import TranslatePress slug translations into our per-post slug meta.
	 * Matches each original slug to a published post by post_name.
	 *
	 * @param string $our_default Our default language code (never overwritten).
	 * @return int Number of slugs imported.
	 */
	private function import_slugs( string $our_default ): int {
		global $wpdb;
		$originals    = $wpdb->prefix . $this->prefix() . '_slug_originals';
		$translations = $wpdb->prefix . $this->prefix() . '_slug_translations';
		if ( ! $this->table_exists( $originals ) || ! $this->table_exists( $translations ) ) {
			return 0;
		}

		$rows = $wpdb->get_results(
			"SELECT o.original AS orig, t.translated AS trad, t.language AS lang
			 FROM `{$translations}` t INNER JOIN `{$originals}` o ON o.id = t.original_id
			 WHERE t.translated <> '' AND o.original <> ''"
		); // phpcs:ignore WordPress.DB

		$count = 0;
		foreach ( $rows as $row ) {
			$lang = $this->map_lang( (string) $row->lang );
			if ( ! Languages::exists( $lang ) || $lang === $our_default ) {
				continue;
			}
			$post_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' LIMIT 1",
					$row->orig
				)
			); // phpcs:ignore WordPress.DB
			if ( $post_id > 0 ) {
				Slugs::set( $post_id, $lang, (string) $row->trad );
				++$count;
			}
		}
		return $count;
	}
}
