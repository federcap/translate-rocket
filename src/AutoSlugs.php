<?php
/**
 * Page and post addresses from their translated titles (1.8.21).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * 24/10/2026 (Federico: «on translaterocket.com the slugs are not translated — wouldn't it be better for indexing?»).
 * Until now a page had a translated address only when someone typed it in the editor or an import brought it: the
 * setting «translate_slugs» existed but nothing read it. Now, when it is on, every published page, post and product
 * gets in each language the address made from its translated title — /it/guida/come-tradurre-wordpress/ — the links
 * of the site follow, and the original address answers with a 301 (Router, as for the addresses typed by hand).
 *
 * Rules: an address typed by hand is never touched; once made, an address never changes (search engines and shared
 * links keep working), even if the title translation is edited later; two pages never share an address in a language.
 * The work runs on WP-Cron, a few seconds at a time, and passes again every hour for the pages translated meanwhile.
 */
class AutoSlugs {

	const HOOK   = 'trrocket_auto_slugs';
	const CURSOR = 'trrocket_auto_slugs_cursor';
	const AUTO   = '_trrocket_slug_auto_'; // meta: this language's address was made here (not typed by hand)
	const BLOCK  = 40;

	/**
	 * @param string $lang '' = the site setting; a language = whether its addresses are translated too.
	 */
	public static function enabled( string $lang = '' ): bool {
		return ! empty( Settings::get()['translate_slugs'] ) && ! self::keeps_original( $lang );
	}

	/**
	 * 29/12/2026 (ticket 55: Japanese addresses copied from the browser become «%e6%9c%80…»): a language whose
	 * addresses stay the original ones — pages, categories, fixed words. What the owner typed by hand stays in use.
	 *
	 * @param string $lang Language ('' = none).
	 */
	public static function keeps_original( string $lang ): bool {
		return '' !== $lang && in_array( strtolower( $lang ), self::original_list( Settings::get() ), true );
	}

	/**
	 * @param mixed $settings Plugin settings.
	 * @return string[]
	 */
	private static function original_list( $settings ): array {
		$l = is_array( $settings ) ? ( $settings['slugs_original'] ?? array() ) : array();
		return is_array( $l ) ? array_map( 'strtolower', array_map( 'strval', $l ) ) : array();
	}

	/**
	 * 24/10/2026 (translaterocket.com: switched off while a WP-Cron pass was running, the pass went on and made 235
	 * addresses after the undo): the option read again from the database, not from this request's copy — another
	 * request may have switched it off meanwhile.
	 */
	private static function still_on(): bool {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) ); // phpcs:ignore WordPress.DB
		$val = maybe_unserialize( (string) $raw );
		return is_array( $val ) && ! empty( $val['translate_slugs'] );
	}

	/**
	 * The words a page is called by in the menus (custom label of a menu item that opens it): usually short — «How it
	 * works» — while a page title can be a whole slogan.
	 *
	 * @return array<int,string> post id => label
	 */
	private static function menu_labels(): array {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out = array();
		foreach ( wp_get_nav_menus() as $m ) {
			foreach ( (array) wp_get_nav_menu_items( $m->term_id ) as $it ) {
				if ( is_object( $it ) && 'post_type' === ( $it->type ?? '' ) && (int) $it->object_id > 0 ) {
					$label = trim( html_entity_decode( wp_strip_all_tags( (string) $it->title ), ENT_QUOTES, 'UTF-8' ) );
					if ( '' !== $label && ! isset( $out[ (int) $it->object_id ] ) ) {
						$out[ (int) $it->object_id ] = $label;
					}
				}
			}
		}
		return $out;
	}

	public function register(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'settings_changed' ), 20, 2 );
		if ( self::enabled() && ! wp_next_scheduled( self::HOOK ) && ! wp_installing() ) {
			wp_schedule_event( time() + 60, 'hourly', self::HOOK );
		}
	}

	/**
	 * Switched on: start right away (a minute later, on WP-Cron). Switched off: stop; the addresses already made stay,
	 * and the Router stops using them only if the owner deletes them (they are post meta, like the typed ones).
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new New settings.
	 */
	public static function settings_changed( $old, $new ): void {
		$was = is_array( $old ) && ! empty( $old['translate_slugs'] );
		$is  = is_array( $new ) && ! empty( $new['translate_slugs'] );
		// A language translates its addresses again: its pages are waited for no longer than after switching on.
		if ( $is && ( ! $was || array_diff( self::original_list( $old ), self::original_list( $new ) ) ) ) {
			delete_option( self::CURSOR );
			wp_clear_scheduled_hook( self::HOOK );
			wp_schedule_single_event( time() + 5, self::HOOK );
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
		} elseif ( ! $is && $was ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * WP-Cron: work for a few seconds, then come back.
	 */
	public static function run(): void {
		if ( ! self::enabled() ) {
			return;
		}
		$r = self::step( 8.0 );
		if ( ! $r['done'] && self::still_on() ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
	}

	/**
	 * Post types whose addresses carry their slug: the public ones, without attachments.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		$t = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		return (array) apply_filters( 'trrocket_auto_slug_post_types', $t );
	}

	/**
	 * Some pages, from the cursor on, for at most $budget seconds.
	 *
	 * @param float $budget Seconds.
	 * @return array{done:bool,made:int,read:int}
	 */
	public static function step( float $budget = 8.0 ): array {
		global $wpdb;
		$t0     = microtime( true );
		$router = Plugin::instance()->router();
		$langs  = array_values( array_filter( array_map( 'strval', (array) $router->secondary_languages() ), static function ( $l ) {
			return '' !== $l && ! self::keeps_original( $l );
		} ) );
		$types  = self::types();
		$made   = 0;
		$read   = 0;
		$done   = false;
		if ( ! $langs || ! $types ) {
			return array( 'done' => true, 'made' => 0, 'read' => 0 );
		}
		$front = (int) get_option( 'page_on_front' );
		$ph    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		while ( microtime( true ) - $t0 < $budget ) {
			$after = (int) get_option( self::CURSOR, 0 );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_name, post_type FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$ph}) ORDER BY ID LIMIT %d", array_merge( array( $after ), $types, array( self::BLOCK ) ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				$done = true;
				delete_option( self::CURSOR );
				break;
			}
			if ( ! self::still_on() ) {
				break; // switched off meanwhile (another request): stop here
			}
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $rows, 'ID' ) ) ); // one query for the addresses already there
			$titles = array();
			$labels = self::menu_labels();
			$words  = array();
			foreach ( $rows as $r ) {
				$t = trim( html_entity_decode( wp_strip_all_tags( (string) $r->post_title ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $t ) {
					$titles[ (int) $r->ID ] = $t;
					$words[]                = $t;
				}
				if ( isset( $labels[ (int) $r->ID ] ) ) {
					$words[] = $labels[ (int) $r->ID ];
				}
			}
			foreach ( $langs as $lang ) {
				$map = $words ? Strings::translate_texts( array_values( array_unique( $words ) ), $lang ) : array();
				foreach ( $rows as $r ) {
					$id = (int) $r->ID;
					++$read;
					if ( $id === $front || '' === (string) $r->post_name || ! isset( $titles[ $id ] ) || '' !== Slugs::get( $id, $lang ) || Slugs::keeps_original( $id, $lang ) ) {
						continue; // the home has no slug in its address; a typed, emptied or already made address stays
					}
					// the menu label first (short), then the title — each only if translated and short enough
					$slug = '';
					$GLOBALS['trrocket_slug_locale'] = Languages::locale( $lang );
					foreach ( array( $labels[ $id ] ?? '', $titles[ $id ] ) as $words_src ) {
						$tr = '' !== $words_src ? trim( (string) ( $map[ $words_src ] ?? '' ) ) : '';
						// 24/10/2026 (translaterocket.com, prova generale): «vs TranslatePress» stays the same in every
						// language — a name, not a translation: no address from it (it only lost «translaterocket-»)
						if ( '' !== $tr && 0 !== strcasecmp( $tr, $words_src ) ) {
							$slug = self::slug_for( $tr, $id, $lang, (string) $r->post_name );
							if ( '' !== $slug ) {
								break;
							}
						}
					}
					if ( '' !== $slug ) {
						Slugs::set( $id, $lang, $slug );
						update_post_meta( $id, self::AUTO . $lang, 1 );
						++$made;
					}
				}
			}
			update_option( self::CURSOR, (int) end( $rows )->ID, false );
		}
		if ( $made ) {
			Cache::flush();
		}
		return array( 'done' => $done, 'made' => $made, 'read' => $read );
	}

	/**
	 * The address for a translated title: free in this language, never another page's own slug, '' when it would be
	 * the same as the original (nothing to translate) or empty.
	 *
	 * @param string $title    Translated title.
	 * @param int    $post_id  Page.
	 * @param string $lang     Language.
	 * @param string $original The page's own slug.
	 */
	public static function slug_for( string $title, int $post_id, string $lang, string $original ): string {
		global $wpdb;
		// 24/10/2026 (translaterocket.com): «すべての機能が、無料。» kept «、» and «。» in the address — punctuation and
		// symbols of every script out (the hyphen stays: it separates words).
		$title = (string) preg_replace( '/[^\p{L}\p{N}\p{M}\s\-]+/u', ' ', $title );
		// 24/10/2026 (prova generale): the letters of the address's own language — German «Über» → «ueber», Danish
		// «å» → «aa» — not those of the site (WordPress knows them, if told the language: remove_accents' locale).
		$loc = (string) ( $GLOBALS['trrocket_slug_locale'] ?? '' );
		if ( '' !== $loc ) {
			$title = remove_accents( $title, $loc );
		}
		$base = sanitize_title( $title );
		// 24/10/2026: a page title can be a slogan («From English-only to multilingual in an afternoon») — an address of
		// six words at most, else none: the original address stays, and one can be typed in the editor.
		// 8/11/2026 (1.8.35, Matjaž: 266 of 317 product names longer than six words had no translated address; «the url
		// should be the same as the title» for long-tail searches): the whole title, as WordPress makes the original
		// address. The six-word limit of 1.8.21 is gone; a site can still set one with this filter (0 = no limit).
		$max    = (int) apply_filters( 'trrocket_auto_slug_max_words', 0, $post_id, $lang );
		$parole = preg_split( '/[\s\-]+/u', trim( $title ), -1, PREG_SPLIT_NO_EMPTY );
		$cjk    = (bool) preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', $title );
		$lungo  = $max > 0 && ( $cjk ? mb_strlen( (string) preg_replace( '/\s+/u', '', $title ) ) > 14 * $max / 6 : count( (array) $parole ) > $max );
		if ( strlen( $base ) > 190 && 0 === $max ) {
			// the whole title, longer than WordPress keeps: cut at the last word that fits
			$base = (string) preg_replace( '/-[^-]*$/', '', substr( $base, 0, 191 ) );
		}
		if ( '' === $base || $base === $original || strlen( $base ) > 190 || $lungo ) {
			return '';
		}
		$slug = $base;
		for ( $n = 2; $n < 50; $n++ ) {
			$other = Slugs::resolve( $slug, $lang );
			$own   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' AND ID <> %d LIMIT 1", $slug, $post_id ) ); // phpcs:ignore WordPress.DB
			if ( ( 0 === $other || $other === $post_id ) && 0 === $own ) {
				return $slug;
			}
			$slug = substr( $base, 0, 180 ) . '-' . $n;
		}
		return '';
	}
}
