<?php
/**
 * «Word explanations»: the entries (23/12/2026).
 *
 * A word of the site, its other forms and a short explanation, shown to the visitor on the page (Frontend\Explain)
 * and in an A-Z list (Frontend\ExplanationList). Not to be confused with the «Glossary», which says how a term
 * is translated: here a term is explained to the reader.
 *
 * The word, its forms and its explanation are ordinary strings of the site, filed under a page of their own
 * («[word explanations]»), so every translator the site uses works on them. The owner can also write, for one
 * language, the word and the forms by hand: these stay in the entry, because the same word may be translated
 * another way elsewhere on the site.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Entries, settings, strings and the list ready to use in each language.
 */
final class Explanations {

	const OPTION    = 'trrocket_explanations';
	const PAGE      = '[word explanations]';
	const TRANSIENT = 'trrocket_we_';
	const MAX_TEXT  = 600;
	const MAX_WORD  = 80;
	const MAX_FORMS = 20;
	const STYLES    = array( 'dotted', 'line', 'soft' );

	/**
	 * What is stored: revision and entries, once per request.
	 *
	 * @var array{rev:int,items:array<string,array>}|null
	 */
	private static $store = null;

	/**
	 * Lists already built in this request, by language.
	 *
	 * @var array<string,array>
	 */
	private static $ready = array();

	/* --------------------------------------------------------------- settings */

	/**
	 * The choices of the screen. They live in the plugin's own settings, already in memory on every page:
	 * a site with no entry never asks the database anything.
	 *
	 * @return array{count:int,repeat:string,style:string,exclude:string[]}
	 */
	public static function settings(): array {
		$all = Settings::get();
		$s   = isset( $all['explanations'] ) && is_array( $all['explanations'] ) ? $all['explanations'] : array();
		return array(
			'count'   => max( 0, (int) ( $s['count'] ?? 0 ) ),
			'repeat'  => ( $s['repeat'] ?? '' ) === 'all' ? 'all' : 'first',
			'style'   => in_array( $s['style'] ?? '', self::STYLES, true ) ? $s['style'] : self::STYLES[0],
			'exclude' => array_values( array_filter( array_map( 'strval', (array) ( $s['exclude'] ?? array() ) ), 'strlen' ) ),
		);
	}

	/**
	 * Save the choices. Paths may be written as full addresses.
	 *
	 * @param array<string,mixed> $in Values from the form (unslashed).
	 */
	public static function save_settings( array $in ): void {
		$paths = array();
		$lines = $in['exclude'] ?? '';
		foreach ( is_array( $lines ) ? array_filter( $lines, 'is_string' ) : preg_split( '/[\r\n]+/', (string) $lines ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( preg_match( '#^https?://[^/]+(/.*)?$#i', $line, $m ) ) {
				$line = $m[1] ?? '/';
			}
			$line = trim( (string) preg_replace( '/[?\#].*$/', '', $line ) );
			if ( '' !== $line && strlen( $line ) <= 300 ) {
				$paths[ '/' . ltrim( $line, '/' ) ] = true;
			}
		}
		$cur            = self::settings();
		$cur['repeat']  = ( $in['repeat'] ?? '' ) === 'all' ? 'all' : 'first';
		$cur['style']   = in_array( $in['style'] ?? '', self::STYLES, true ) ? $in['style'] : self::STYLES[0];
		$cur['exclude'] = array_slice( array_keys( $paths ), 0, 200 );
		self::write_settings( $cur );
		Cache::flush();
	}

	/**
	 * @param array<string,mixed> $s Clean values.
	 */
	private static function write_settings( array $s ): void {
		$all                 = Settings::get();
		$all['explanations'] = $s;
		Settings::update( $all );
	}

	/**
	 * Is there anything to explain on this site?
	 */
	public static function active(): bool {
		/**
		 * Whether word explanations have something to show.
		 *
		 * An add-on that brings entries of its own through «trrocket_explanation_entries» returns true here.
		 *
		 * @param bool $active True when the site has at least one entry.
		 */
		return (bool) apply_filters( 'trrocket_explanations_active', self::settings()['count'] > 0 );
	}

	/* ---------------------------------------------------------------- entries */

	/**
	 * @return array{rev:int,items:array<string,array>}
	 */
	private static function store(): array {
		if ( null === self::$store ) {
			$v           = get_option( self::OPTION, array() );
			self::$store = array(
				'rev'   => (int) ( is_array( $v ) ? ( $v['rev'] ?? 0 ) : 0 ),
				'items' => is_array( $v ) && isset( $v['items'] ) && is_array( $v['items'] ) ? $v['items'] : array(),
			);
		}
		return self::$store;
	}

	/**
	 * Every entry as the owner wrote it, by id.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		return self::store()['items'];
	}

	/**
	 * One entry, or null.
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * How many entries a site can have.
	 */
	public static function limit(): int {
		/**
		 * The largest number of entries.
		 *
		 * @param int $limit Default 2000.
		 */
		return max( 1, (int) apply_filters( 'trrocket_explanations_limit', 2000 ) );
	}

	/**
	 * An entry, cleaned field by field.
	 *
	 * @param array<string,mixed> $in Raw values (unslashed): word, forms (list or text), text, image, url, langs.
	 * @return array{word:string,forms:string[],text:string,image:int,url:string,langs:array<string,array>}
	 */
	public static function clean( array $in ): array {
		$word  = self::clean_word( $in['word'] ?? '' );
		$image = absint( $in['image'] ?? 0 );
		// Pictures come from the media library, nowhere else.
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			$image = 0;
		}
		$langs = array();
		foreach ( (array) ( $in['langs'] ?? array() ) as $lang => $l ) {
			$lang = strtolower( (string) $lang );
			if ( ! is_array( $l ) || ! preg_match( '/^[a-z]{2,3}(?:-[a-z]{2,4})?$/', $lang ) ) {
				continue;
			}
			$one = array_filter(
				array(
					'word'    => self::clean_word( $l['word'] ?? '' ),
					'forms'   => self::clean_forms( $l['forms'] ?? array() ),
					'reading' => self::clean_word( $l['reading'] ?? '' ),
				)
			);
			if ( $one ) {
				$langs[ $lang ] = $one;
			}
		}
		$url = trim( (string) ( $in['url'] ?? '' ) );
		$url = '' === $url ? '' : esc_url_raw( $url, array( 'http', 'https' ) );
		return array(
			'word'  => $word,
			'forms' => self::clean_forms( $in['forms'] ?? array(), $word ),
			'text'  => self::clean_text( $in['text'] ?? '' ),
			'image' => $image,
			'url'   => $url,
			'langs' => $langs,
		);
	}

	/**
	 * @param mixed $v Word.
	 */
	public static function clean_word( $v ): string {
		$v = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		return trim( mb_substr( $v, 0, self::MAX_WORD ) );
	}

	/**
	 * One paragraph of plain text: a single string for the translators.
	 *
	 * @param mixed $v Explanation.
	 */
	public static function clean_text( $v ): string {
		$v = is_scalar( $v ) ? sanitize_textarea_field( (string) $v ) : '';
		$v = trim( (string) preg_replace( '/\s+/u', ' ', $v ) );
		return trim( mb_substr( $v, 0, self::MAX_TEXT ) );
	}

	/**
	 * Other forms: a list, or a text with commas, semicolons, bars or new lines (the comma of Arabic, Chinese and
	 * Japanese too).
	 *
	 * @param mixed  $v    Forms.
	 * @param string $word The word itself, left out of its own forms.
	 * @return string[]
	 */
	public static function clean_forms( $v, string $word = '' ): array {
		if ( ! is_array( $v ) ) {
			$v = preg_split( '/[,;|\r\n\x{060C}\x{3001}\x{FF0C}\x{061B}]+/u', is_scalar( $v ) ? (string) $v : '' );
		}
		$out = array();
		foreach ( (array) $v as $f ) {
			$f = self::clean_word( $f );
			if ( '' !== $f && $f !== $word ) {
				$out[ $f ] = true;
			}
		}
		return array_map( 'strval', array_slice( array_keys( $out ), 0, self::MAX_FORMS ) );
	}

	/**
	 * Save one entry. Returns its id, or an error in words.
	 *
	 * @param array<string,mixed> $in Raw values (unslashed).
	 * @param string              $id Entry to replace, or '' for a new one.
	 * @return string|\WP_Error
	 */
	public static function save( array $in, string $id = '' ) {
		$entry = self::clean( $in );
		if ( '' === $entry['word'] ) {
			return new \WP_Error( 'word', __( 'Write the word to explain.', 'translate-rocket' ) );
		}
		if ( '' === $entry['text'] ) {
			return new \WP_Error( 'text', __( 'Write a short explanation of the word.', 'translate-rocket' ) );
		}
		$all = self::all();
		foreach ( $all as $k => $e ) {
			if ( (string) $k !== $id && self::same_word( $e['word'], $entry['word'] ) ) {
				/* translators: %s: the word. */
				return new \WP_Error( 'twice', sprintf( __( '«%s» is already in the list: open it and change it there.', 'translate-rocket' ), $entry['word'] ) );
			}
		}
		if ( '' === $id || ! isset( $all[ $id ] ) ) {
			if ( count( $all ) >= self::limit() ) {
				/* translators: %d: number of entries. */
				return new \WP_Error( 'full', sprintf( __( 'The list is full (%d words). Delete one you no longer need.', 'translate-rocket' ), self::limit() ) );
			}
			$id = self::new_id( $all );
		}
		$all[ $id ] = $entry;
		self::write( $all );
		self::file_strings( array( $entry ) );
		self::prune_strings();
		self::changed();
		/**
		 * A word explanation was added or changed.
		 *
		 * @param string $id    Entry id.
		 * @param array  $entry The entry as stored.
		 */
		do_action( 'trrocket_explanation_saved', $id, $entry );
		return $id;
	}

	/**
	 * Save many entries at once (CSV). A word already in the list is replaced; what the file does not say is kept.
	 *
	 * @param array<int,array<string,mixed>> $rows Raw values.
	 * @return array{added:int,updated:int,skipped:int}
	 */
	public static function save_many( array $rows ): array {
		$all    = self::all();
		$by     = array();
		$done   = array(
			'added'   => 0,
			'updated' => 0,
			'skipped' => 0,
		);
		$filed  = array();
		$saved  = array();
		$sbs    = array();
		$target = array_map( 'strtolower', (array) ( Settings::get()['target_languages'] ?? array() ) );
		foreach ( $all as $id => $e ) {
			$by[ self::word_key( $e['word'] ) ] = (string) $id;
		}
		foreach ( $rows as $row ) {
			$key = self::word_key( self::clean_word( $row['word'] ?? '' ) );
			$id  = $by[ $key ] ?? '';
			if ( '' !== $id ) {
				$row          = $row + $all[ $id ];
				$row['langs'] = array_replace_recursive( $all[ $id ]['langs'], (array) $row['langs'] );
			}
			$e = self::clean( $row );
			if ( '' === $key || '' === $e['word'] || '' === $e['text'] || ( '' === $id && count( $all ) >= self::limit() ) ) {
				++$done['skipped'];
				continue;
			}
			if ( '' === $id ) {
				$id         = self::new_id( $all );
				$by[ $key ] = $id;
				++$done['added'];
			} else {
				++$done['updated'];
			}
			$all[ $id ]   = $e;
			$filed[]      = $e;
			$saved[ $id ] = $e;
			foreach ( (array) ( $row['texts'] ?? array() ) as $lang => $t ) {
				$t = self::clean_text( $t );
				if ( '' !== $t && in_array( $lang, $target, true ) ) {
					$sbs[] = array( $e['text'], $lang, $t );
				}
			}
		}
		if ( $filed ) {
			self::write( $all );
			self::file_strings( $filed );
			self::prune_strings();
			Strings::batch_start();
			foreach ( $sbs as $s ) {
				Strings::save_by_source( $s[0], $s[1], $s[2] );
			}
			Strings::batch_end();
			self::changed();
			foreach ( $saved as $id => $e ) {
				do_action( 'trrocket_explanation_saved', (string) $id, $e ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- documented in save().
			}
		}
		return $done;
	}

	/**
	 * Remove an entry. Its translations stay in the memory: written again, the word finds them.
	 */
	public static function delete( string $id ): bool {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		self::write( $all );
		self::prune_strings();
		self::changed();
		/**
		 * A word explanation was deleted.
		 *
		 * @param string $id Entry id.
		 */
		do_action( 'trrocket_explanation_deleted', $id );
		return true;
	}

	/**
	 * @param array<string,array> $items Entries by id.
	 */
	private static function write( array $items ): void {
		$rev         = self::store()['rev'] + 1;
		self::$store = array(
			'rev'   => $rev,
			'items' => $items,
		);
		self::$ready = array();
		update_option( self::OPTION, self::$store, false );
		$s = self::settings();
		if ( count( $items ) !== $s['count'] ) {
			$s['count'] = count( $items );
			self::write_settings( $s );
		}
	}

	/**
	 * Something about the explanations changed: the lists are built again and the pages kept in a cache go away.
	 * Also for an add-on whose own entries changed.
	 */
	public static function changed(): void {
		self::$ready = array();
		Cache::flush();
	}

	/**
	 * @param array<string,array> $all Entries by id.
	 */
	private static function new_id( array $all ): string {
		do {
			$id = 'w' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 8 );
		} while ( isset( $all[ $id ] ) );
		return $id;
	}

	private static function word_key( string $word ): string {
		return WordFinder::fold( $word );
	}

	private static function same_word( string $a, string $b ): bool {
		return self::word_key( $a ) === self::word_key( $b );
	}

	/* ---------------------------------------------------------------- strings */

	/**
	 * The texts of an entry that get translated.
	 *
	 * @param array<string,mixed> $e Entry.
	 * @return string[]
	 */
	private static function texts( array $e ): array {
		return array_merge( array( $e['word'] ), $e['forms'], array( $e['text'] ) );
	}

	/**
	 * File the texts among the site's strings, under their own page.
	 *
	 * @param array<int|string,array>|null $entries   Entries, or null for all of them.
	 * @param string[]|null                $secondary Languages, or null for the site's.
	 */
	public static function file_strings( ?array $entries = null, ?array $secondary = null ): void {
		$secondary = null === $secondary ? Plugin::instance()->router()->secondary_languages() : $secondary;
		$entries   = null === $entries ? self::all() : $entries;
		if ( empty( $secondary ) || empty( $entries ) ) {
			return;
		}
		$texts = array();
		foreach ( $entries as $e ) {
			foreach ( self::texts( $e ) as $t ) {
				if ( ! NoTranslate::text_excluded( $t ) ) {
					$texts[ $t ] = array(
						'original' => $t,
						'type'     => 'text',
						'context'  => null,
					);
				}
			}
		}
		foreach ( array_chunk( array_values( $texts ), 100 ) as $chunk ) {
			Strings::remember_batch( $chunk, $secondary, self::PAGE, 'Word explanations' );
		}
	}

	/**
	 * Texts no longer in any entry leave the page of the explanations (the strings themselves are not touched:
	 * the same word may be on a page of the site).
	 */
	private static function prune_strings(): void {
		global $wpdb;
		$keep = array();
		foreach ( self::all() as $e ) {
			foreach ( self::texts( $e ) as $t ) {
				$keep[ trim( $t ) ] = true;
			}
		}
		$occ  = Database::occurrences_table();
		$str  = Database::strings_table();
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.string_id AS id, s.original AS t FROM {$occ} o INNER JOIN {$str} s ON s.id = o.string_id WHERE o.url_hash = %s", Strings::url_hash( self::PAGE ) ) ); // phpcs:ignore WordPress.DB
		$gone = array();
		foreach ( $rows as $r ) {
			if ( ! isset( $keep[ $r->t ] ) ) {
				$gone[] = (int) $r->id;
			}
		}
		foreach ( array_chunk( $gone, 200 ) as $ids ) {
			$in = implode( ',', $ids );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$occ} WHERE url_hash = %s AND string_id IN ({$in})", Strings::url_hash( self::PAGE ) ) ); // phpcs:ignore WordPress.DB -- $in is a list of integers.
		}
	}

	/**
	 * The entries are in use although no page «shows» them the way the engine reads pages: without this the
	 * clean-up of texts not seen for a month would throw their translations away.
	 */
	public static function touch(): void {
		if ( self::settings()['count'] < 1 ) {
			return;
		}
		global $wpdb;
		$occ = Database::occurrences_table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$occ} SET last_seen = %s WHERE url_hash = %s", current_time( 'mysql' ), Strings::url_hash( self::PAGE ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A language was added: the words are filed for it too.
	 *
	 * @param mixed $old Settings before.
	 * @param mixed $new Settings now.
	 */
	public static function languages_changed( $old, $new ): void {
		$a = is_array( $old ) ? (array) ( $old['target_languages'] ?? array() ) : array();
		$b = is_array( $new ) ? (array) ( $new['target_languages'] ?? array() ) : array();
		if ( array_diff( $b, $a ) && (int) ( $new['explanations']['count'] ?? 0 ) > 0 ) {
			self::file_strings( null, array_values( array_map( 'strval', $b ) ) );
		}
	}

	/* ------------------------------------------------------ one list per language */

	/**
	 * The entries as a reader of this language sees them, by id. An entry is there only when its explanation is in
	 * that language: a visitor of the Italian page never gets an English box.
	 *
	 * @param string $lang Language code.
	 * @return array<string,array{word:string,forms:string[],text:string,image:int,url:string,reading:string}>
	 */
	public static function in_language( string $lang ): array {
		return self::built( $lang )['items'];
	}

	/**
	 * The search list for the pages of this language (see WordFinder).
	 *
	 * @param string $lang Language code.
	 * @return array<string,mixed>
	 */
	public static function finder( string $lang ): array {
		return self::built( $lang )['finder'];
	}

	/**
	 * Both of the above, kept in a transient: 500 entries are put together once, not at every page. Only a copy of
	 * what the entries and the translations say; when the host drops it, it is made again.
	 *
	 * @return array{items:array<string,array>,finder:array<string,mixed>}
	 */
	private static function built( string $lang ): array {
		if ( isset( self::$ready[ $lang ] ) ) {
			return self::$ready[ $lang ];
		}
		$default = Plugin::instance()->router()->is_default( $lang );
		$gen     = get_option( 'trrocket_map_gen', array() );
		$gen     = is_array( $gen ) ? (int) ( $gen[ $lang ] ?? 1 ) : 1;
		/**
		 * Part of the key of the ready-made list. An add-on with its own entries adds here a number that changes
		 * whenever they change.
		 *
		 * @param string $key  Key.
		 * @param string $lang Language code.
		 */
		$key  = (string) apply_filters( 'trrocket_explanations_key', TRROCKET_VERSION . '|' . self::store()['rev'] . '|' . ( $default ? 0 : $gen ), $lang );
		$name = self::TRANSIENT . $lang;
		$hit  = get_transient( $name );
		if ( is_array( $hit ) && ( $hit['key'] ?? '' ) === $key && isset( $hit['items'], $hit['finder'] ) ) {
			self::$ready[ $lang ] = $hit;
			return $hit;
		}

		$entries = self::all();
		$map     = array();
		if ( ! $default && $entries ) {
			$texts = array();
			foreach ( $entries as $e ) {
				$texts = array_merge( $texts, self::texts( $e ) );
			}
			$map = Strings::translate_texts( array_values( array_unique( $texts ) ), $lang );
		}
		$items = array();
		foreach ( $entries as $id => $e ) {
			$own  = $e['langs'][ $lang ] ?? array();
			$text = $default ? $e['text'] : (string) ( $map[ $e['text'] ] ?? '' );
			if ( '' === trim( $text ) ) {
				continue;
			}
			$word  = ( $own['word'] ?? '' ) !== '' ? $own['word'] : ( $default ? $e['word'] : (string) ( $map[ $e['word'] ] ?? $e['word'] ) );
			$forms = $own['forms'] ?? array();
			if ( ! $forms ) {
				foreach ( $e['forms'] as $f ) {
					$forms[] = $default ? $f : (string) ( $map[ $f ] ?? $f );
				}
			}
			$items[ (string) $id ] = array(
				'word'    => trim( $word ),
				'forms'   => array_values( array_diff( array_unique( array_filter( array_map( 'trim', $forms ), 'strlen' ) ), array( trim( $word ) ) ) ),
				'text'    => trim( $text ),
				'image'   => (int) $e['image'],
				'url'     => (string) $e['url'],
				'reading' => (string) ( $own['reading'] ?? '' ),
			);
		}
		/**
		 * The entries shown in one language, by id. An add-on can add its own (same fields) or change these; with
		 * entries of its own it also answers «trrocket_explanations_active» and «trrocket_explanations_key».
		 *
		 * @param array<string,array> $items word, forms, text, image (attachment id), url, reading.
		 * @param string              $lang  Language code.
		 */
		$items = (array) apply_filters( 'trrocket_explanation_entries', $items, $lang );
		$made  = array(
			'key'    => $key,
			'items'  => $items,
			'finder' => WordFinder::build( $items, $lang ),
		);
		set_transient( $name, $made, WEEK_IN_SECONDS );
		self::$ready[ $lang ] = $made;
		return $made;
	}

	/**
	 * Where «Read more» of an entry leads, in the reader's language ('' = nowhere).
	 *
	 * @param string              $id    Entry id.
	 * @param array<string,mixed> $entry Entry in that language.
	 * @param string              $lang  Language code.
	 */
	public static function url( string $id, array $entry, string $lang ): string {
		$url    = (string) ( $entry['url'] ?? '' );
		$router = Plugin::instance()->router();
		if ( '' !== $url && ! $router->is_default( $lang ) ) {
			$home = $router->home_for_language( $router->default_language() );
			$url  = Frontend\Engine::localize_link( $url, (string) wp_parse_url( $home, PHP_URL_HOST ), rtrim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' ), $lang, $router->secondary_languages() );
		}
		/**
		 * The address of «Read more» in a word's box and in the A-Z list: for instance a page of its own per word.
		 *
		 * @param string $url   Address, '' for none.
		 * @param string $id    Entry id.
		 * @param array  $entry Entry in the language of the page.
		 * @param string $lang  Language code.
		 */
		return (string) apply_filters( 'trrocket_explanation_url', $url, $id, $entry, $lang );
	}

	/**
	 * How far each language is: entries shown out of all of them.
	 *
	 * @return array<string,int>
	 */
	public static function progress(): array {
		$out = array();
		foreach ( Plugin::instance()->router()->secondary_languages() as $lang ) {
			$out[ $lang ] = count( array_intersect_key( self::in_language( $lang ), self::all() ) );
		}
		return $out;
	}

	/* ---------------------------------------------------------- where not to show */

	/**
	 * Is this page left out of the explanations?
	 *
	 * @param string $path Path without the language.
	 */
	public static function page_excluded( string $path ): bool {
		return NoTranslate::path_matches( $path, self::settings()['exclude'] );
	}

	/**
	 * Remove everything this feature stored (used when the owner chose to delete the plugin's data).
	 */
	public static function erase(): void {
		global $wpdb;
		delete_option( self::OPTION );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . self::TRANSIENT ) . '%', $wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT ) . '%' ) ); // phpcs:ignore WordPress.DB
	}
}
