<?php
/**
 * Convert a page into another language: the translation written in place of the original.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Frontend\Engine;
use TranslateRocket\Frontend\InlineText;
use TranslateRocket\Frontend\Utf8Html;

defined( 'ABSPATH' ) || exit;

/**
 * 9/12/2026 (uninstall survey, a Chinese site built from an English starter template: «I want a
 * translator that replaces the original text directly»). Not everybody wants a site in several
 * languages: who imported a template or a catalogue in English and sells in one country wants
 * that page to BE in their language. TranslateRocket already has the translation (read from the
 * page and translated as always): here it is written into the page itself — title, excerpt,
 * content, Elementor data, SEO title and description.
 *
 * Rules that make it safe:
 *  - only translations already saved for that language are used: no engine is called, nothing is
 *    spent, and what the owner corrected by hand is what gets written;
 *  - before the first change the original is set aside on the page itself (`_trrocket_convert_backup`),
 *    and «Undo» puts back exactly those bytes; a second conversion never overwrites that copy;
 *  - markup is never taken from a translation: tags, links, images, blocks and their settings stay
 *    the ones the page had; if the result does not have the same elements as before, that part is
 *    left as it was.
 *
 * One page at a time here; TranslateRocket Premium runs the same functions over the whole site.
 */
final class Convert {

	const META_BACKUP = '_trrocket_convert_backup';

	/** SEO title and description of the plugins that keep them on the page itself. */
	const SEO_KEYS = array(
		'_yoast_wpseo_title',
		'_yoast_wpseo_metadesc',
		'rank_math_title',
		'rank_math_description',
		'_seopress_titles_title',
		'_seopress_titles_desc',
		'_aioseo_title',
		'_aioseo_description',
	);

	/** Settings that are never text, whatever their value looks like. */
	const NOT_TEXT = '/^(_|id$|url$|href$|src$|class|style|css|colou?r|size|unit|align|anchor|slug$|type$|tag$|html_tag|header_size|icon|image|link$|target|rel$|width|height|font|typography|animation|layout|position|ref$|metadata|lock$|name$|key$|value$|view$|skin|hover|shape|border|background|padding|margin|z_index|order|query|taxonomy|post_type|template|selected_|custom_css|code$|shortcode$|script)/i';

	/** Settings about how a text looks («title_size», «text_align», «button_type»): never text. */
	const NOT_TEXT_END = '/(^|_)(size|align|alignment|type|tag|colou?r|width|height|position|style|typography\w*|font\w*|animation\w*|hover\w*|spacing|gap|padding|margin|border\w*|radius|shadow\w*|background\w*|display|direction|transform|decoration|weight|family|icon|url|link|id|class|css|view|skin|layout|order|state|toggle|enable|show|hide|html_tag|header_size)$/i';

	/** Groups of settings with no text inside (a link, a picture, a font…). */
	const NOT_TEXT_GROUP = '/^(__\w*|link|url|image|\w+_image|selected_icon|icon|typography|\w+_typography|background\w*|border\w*|padding|margin|\w*_size|size|query|metadata|lock|style|layout)$/i';

	/** Settings whose name says «this is text» (used to list what has no translation yet). */
	const TEXT_KEY = '/(title|text|heading|content|description|label|caption|button|placeholder|editor|subtitle|sub_title|quote|prefix|suffix|message|alt$|summary|excerpt|answer|question|testimonial|job$|ribbon|period|price_?note|inner)/i';

	/**
	 * Whether the language is one of the site's languages (the only ones with saved translations).
	 */
	public static function lang_ok( string $lang ): bool {
		return '' !== $lang && in_array( $lang, (array) ( Settings::get()['target_languages'] ?? array() ), true );
	}

	/**
	 * The copy set aside before the first conversion, or null.
	 *
	 * @return array{lang:string,time:int}|null
	 */
	public static function backup_of( int $post_id ): ?array {
		$b = get_post_meta( $post_id, self::META_BACKUP, true );
		if ( ! is_array( $b ) || empty( $b['post'] ) ) {
			return null;
		}
		return array(
			'lang' => (string) ( $b['lang'] ?? '' ),
			'time' => (int) ( $b['time'] ?? 0 ),
		);
	}

	/**
	 * What a conversion would do, without writing anything.
	 *
	 * @return array{changed:int,missing:string[],missing_src:string[],pairs:array<string,string>,parts:array<string,int>,kept:string[]}|\WP_Error
	 */
	public static function preview( int $post_id, string $lang ) {
		return self::run( $post_id, $lang, false );
	}

	/**
	 * Write the translation in place of the original.
	 *
	 * @return array{changed:int,missing:string[],missing_src:string[],pairs:array<string,string>,parts:array<string,int>,kept:string[]}|\WP_Error
	 */
	public static function convert( int $post_id, string $lang ) {
		return self::run( $post_id, $lang, true );
	}

	/**
	 * Lists a sentence with no saved translation. $src is the form the saved translations are looked up
	 * by — with the <1>…</1> placeholders for a sentence with links or bold — when it differs from the
	 * text shown (9/12/2026, for Premium: a translation stored under the shown text was never found).
	 *
	 * @param array<string,mixed> $st State.
	 */
	private static function miss( array &$st, string $shown, ?string $src = null ): void {
		$st['missing'][]     = $shown;
		$st['missing_src'][] = null === $src ? $shown : $src;
	}

	/**
	 * Notes which saved original became which written text (9/12/2026, for Premium: after a whole-site
	 * conversion the other languages' translations can be filed again under the new originals).
	 *
	 * @param array<string,mixed> $st State.
	 */
	private static function pair( array &$st, string $old, string $written ): void {
		$st['pairs'][ $old ] = $written;
	}

	/**
	 * The saved translations of some originals into a language, found with the same forgiving lookup
	 * the conversion uses (raw, collapsed spaces, curly quotes, entities). Keys are the texts asked for.
	 *
	 * @param string[] $texts Originals, as in «pairs» keys.
	 * @return array<string,string>
	 */
	public static function translations_of( array $texts, string $lang ): array {
		if ( ! self::lang_ok( $lang ) ) {
			return array();
		}
		return self::lookup( array_values( array_filter( array_map( 'strval', $texts ), 'strlen' ) ), $lang );
	}

	/**
	 * The lookup forms of the missing sentences, same order and same cap as «missing» once made unique.
	 *
	 * @param array<string,mixed> $st State.
	 * @return string[]
	 */
	private static function missing_src( array $st, int $cap ): array {
		$src = (array) ( $st['missing_src'] ?? array() );
		$out = array();
		foreach ( array_unique( (array) $st['missing'] ) as $i => $shown ) {
			$out[] = (string) ( $src[ $i ] ?? $shown );
			if ( count( $out ) >= $cap ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * One value that is not a post — a term's name or description, a menu item, a widget, the site's
	 * title, an ACF field, an option — with the saved translations, writing nothing (9/12/2026, for
	 * TranslateRocket Premium's «whole site»). Plain text goes whole or line by line, HTML keeps its own
	 * tags; if the HTML would not come back with the same elements, the value comes back unchanged.
	 *
	 * @return array{text:string,changed:int,missing:string[],missing_src:string[],pairs:array<string,string>}
	 */
	public static function value( string $value, string $lang ): array {
		$st = array( 'changed' => 0, 'missing' => array(), 'parts' => array(), 'kept' => array() );
		if ( '' === trim( $value ) || ! self::lang_ok( $lang ) || ! class_exists( '\DOMDocument' ) ) {
			return array( 'text' => $value, 'changed' => 0, 'missing' => array(), 'missing_src' => array(), 'pairs' => array() );
		}
		$new = self::bake_value( $value, $lang, $st, true );
		if ( $new !== $value && false !== strpos( $value, '<' ) && ! self::same_structure( $value, $new ) ) {
			return array( 'text' => $value, 'changed' => 0, 'missing' => array(), 'missing_src' => array(), 'pairs' => array() );
		}
		return array(
			'text'    => $new,
			'changed' => (int) $st['changed'],
			'missing' => array_values( array_unique( $st['missing'] ) ),
			'missing_src' => self::missing_src( $st, PHP_INT_MAX ),
			'pairs'       => (array) ( $st['pairs'] ?? array() ),
		);
	}

	/**
	 * Meta keys converted besides the content: the page builder's data and the SEO fields.
	 *
	 * @return string[]
	 */
	private static function text_meta_keys( int $post_id ): array {
		/**
		 * More meta keys whose value is text a visitor reads (plain or HTML).
		 *
		 * @param string[] $keys    Meta keys.
		 * @param int      $post_id Page.
		 */
		$more = (array) apply_filters( 'trrocket_convert_meta_keys', array(), $post_id );
		return array_values( array_unique( array_filter( array_map( 'strval', array_merge( self::SEO_KEYS, $more ) ) ) ) );
	}

	/**
	 * Preview and conversion are the same walk: the second one saves.
	 *
	 * @return array|\WP_Error
	 */
	private static function run( int $post_id, string $lang, bool $write ) {
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return new \WP_Error( 'trr_convert_post', __( 'This page cannot be converted.', 'translate-rocket' ) );
		}
		if ( ! self::lang_ok( $lang ) ) {
			return new \WP_Error( 'trr_convert_lang', __( 'Choose one of the languages of your site.', 'translate-rocket' ) );
		}
		if ( Copies::is_copy( $post_id ) ) {
			return new \WP_Error( 'trr_convert_copy', __( 'This is an independent copy in one language already: edit it directly.', 'translate-rocket' ) );
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			return new \WP_Error( 'trr_convert_dom', __( 'Your server lacks the PHP «dom» extension, which this function needs.', 'translate-rocket' ) );
		}

		$st = array(
			'changed' => 0,
			'missing' => array(),
			'parts'   => array(),
			'kept'    => array(),
		);

		$new_post = array();
		$fields   = array(
			'title'   => 'post_title',
			'excerpt' => 'post_excerpt',
			'content' => 'post_content',
		);
		foreach ( $fields as $part => $field ) {
			$old = (string) $post->$field;
			if ( '' === trim( $old ) ) {
				continue;
			}
			$before = $st['changed'];
			$new    = 'content' === $part ? self::bake_content( $old, $lang, $st ) : self::bake_value( $old, $lang, $st, true );
			if ( $new !== $old ) {
				if ( 'content' === $part && ! self::same_structure( $old, $new ) ) {
					// The parser gave back different elements (broken or unusual markup): the content stays as it is.
					$st['changed'] = $before;
					$st['kept'][]  = $part;
					continue;
				}
				$new_post[ $field ]    = $new;
				$st['parts'][ $part ] = $st['changed'] - $before;
			}
		}

		$new_meta = array();
		// Elementor keeps the page in its own JSON: the content above is only its last print.
		$el_raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $el_raw ) && '' !== $el_raw ) {
			$before = $st['changed'];
			$el_new = self::bake_elementor( $el_raw, $lang, $st );
			if ( null !== $el_new && $el_new !== $el_raw ) {
				$new_meta['_elementor_data'] = $el_new;
				$st['parts']['elementor']    = $st['changed'] - $before;
			}
		}
		foreach ( self::text_meta_keys( $post_id ) as $key ) {
			$val = get_post_meta( $post_id, $key, true );
			if ( ! is_string( $val ) || '' === trim( $val ) ) {
				continue;
			}
			$before = $st['changed'];
			$quiet  = array( 'changed' => 0, 'missing' => array(), 'parts' => array(), 'kept' => array() );
			// A title made of variables («%%title%% - %%sitename%%») is not a sentence: it is not listed as missing.
			$new = self::bake_value( $val, $lang, $quiet, false );
			if ( $new !== $val ) {
				$new_meta[ $key ]     = $new;
				$st['changed']       += $quiet['changed'];
				$st['pairs']          = array_merge( (array) ( $st['pairs'] ?? array() ), (array) ( $quiet['pairs'] ?? array() ) );
				$st['parts']['seo']   = ( $st['parts']['seo'] ?? 0 ) + ( $st['changed'] - $before );
			}
		}

		$st['missing_src'] = self::missing_src( $st, 50 );
		$st['pairs']       = (array) ( $st['pairs'] ?? array() );
		$st['missing'] = array_slice( array_values( array_unique( $st['missing'] ) ), 0, 50 );

		if ( ! $write || ( empty( $new_post ) && empty( $new_meta ) ) ) {
			return $st;
		}

		// The original, set aside once: converting twice (another language, or again after new
		// translations) must still be able to come back to the page as it was at the start.
		if ( null === self::backup_of( $post_id ) ) {
			$backup = array(
				'lang' => $lang,
				'time' => time(),
				'user' => get_current_user_id(),
				'post' => array(
					'post_title'   => (string) $post->post_title,
					'post_excerpt' => (string) $post->post_excerpt,
					'post_content' => (string) $post->post_content,
				),
				'meta' => array(),
			);
			foreach ( array_merge( array( '_elementor_data' ), self::text_meta_keys( $post_id ) ) as $key ) {
				$backup['meta'][ $key ] = metadata_exists( 'post', $post_id, $key ) ? get_post_meta( $post_id, $key, true ) : null;
			}
			if ( ! update_post_meta( $post_id, self::META_BACKUP, wp_slash( $backup ) ) ) {
				return new \WP_Error( 'trr_convert_backup', __( 'The copy of the original could not be saved: nothing was changed.', 'translate-rocket' ) );
			}
			// Read back before touching anything: a copy that did not arrive whole is no copy.
			$check = get_post_meta( $post_id, self::META_BACKUP, true );
			if ( ! is_array( $check ) || ( $check['post']['post_content'] ?? null ) !== (string) $post->post_content ) {
				delete_post_meta( $post_id, self::META_BACKUP );
				return new \WP_Error( 'trr_convert_backup', __( 'The copy of the original could not be saved: nothing was changed.', 'translate-rocket' ) );
			}
		} else {
			$b = get_post_meta( $post_id, self::META_BACKUP, true );
			if ( is_array( $b ) ) {
				$b['lang'] = $lang;
				update_post_meta( $post_id, self::META_BACKUP, wp_slash( $b ) );
			}
		}

		$done = self::write( $post_id, $new_post, $new_meta );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Cache::flush();

		/**
		 * A page was converted.
		 *
		 * @param int    $post_id Page.
		 * @param string $lang    Language written into it.
		 * @param array  $st      What changed.
		 */
		do_action( 'trrocket_converted', $post_id, $lang, $st );
		return $st;
	}

	/**
	 * Put the page back as it was before the first conversion.
	 *
	 * @return true|\WP_Error
	 */
	public static function undo( int $post_id ) {
		$b = get_post_meta( $post_id, self::META_BACKUP, true );
		if ( ! is_array( $b ) || empty( $b['post'] ) || ! ( get_post( $post_id ) instanceof \WP_Post ) ) {
			return new \WP_Error( 'trr_convert_none', __( 'There is no copy of the original for this page.', 'translate-rocket' ) );
		}
		$done = self::write( $post_id, (array) $b['post'], (array) ( $b['meta'] ?? array() ) );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		delete_post_meta( $post_id, self::META_BACKUP );
		Cache::flush();

		/**
		 * A conversion was undone.
		 *
		 * @param int $post_id Page.
		 */
		do_action( 'trrocket_convert_undone', $post_id );
		return true;
	}

	/**
	 * Save fields and meta. A null meta value means «this key did not exist»: it is removed.
	 *
	 * @param array<string,string>      $fields Post fields.
	 * @param array<string,string|null> $meta   Meta values.
	 * @return true|\WP_Error
	 */
	private static function write( int $post_id, array $fields, array $meta ) {
		if ( ! empty( $fields ) ) {
			// The text comes from the page itself and goes back to it: the filter that removes what the
			// CURRENT user may not write (an iframe, a script, on a multisite) must not eat the page.
			$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
			if ( $kses ) {
				kses_remove_filters();
			}
			$res = wp_update_post( wp_slash( array_merge( array( 'ID' => $post_id ), $fields ) ), true );
			if ( $kses ) {
				kses_init_filters();
			}
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		foreach ( $meta as $key => $value ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, (string) $key );
			} else {
				update_post_meta( $post_id, (string) $key, wp_slash( $value ) );
			}
		}
		if ( array_key_exists( '_elementor_data', $meta ) ) {
			// Elementor prints from its own stored files and element cache: without this the old text stays on the page.
			delete_post_meta( $post_id, '_elementor_css' );
			delete_post_meta( $post_id, '_elementor_element_cache' );
			delete_post_meta( $post_id, '_elementor_page_assets' );
		}
		clean_post_cache( $post_id );
		return true;
	}

	/**
	 * Same elements before and after: the same tags, as many times.
	 */
	private static function same_structure( string $old, string $new ): bool {
		return self::tag_counts( $old ) === self::tag_counts( $new );
	}

	/**
	 * @return array<string,int>
	 */
	private static function tag_counts( string $html ): array {
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		preg_match_all( '/<([a-z][a-z0-9-]*)\b/i', $html, $m );
		$out = array_count_values( array_map( 'strtolower', $m[1] ) );
		// The parser may add or drop these without changing what is shown.
		unset( $out['tbody'], $out['html'], $out['body'], $out['head'] );
		ksort( $out );
		return $out;
	}

	/**
	 * The saved translations of some texts, whatever way the page stores them.
	 *
	 * The translations were read from the page as visitors see it, where WordPress has already
	 * turned straight quotes into curly ones and collapsed the spaces; the stored text still has
	 * them as typed. Each text is looked up as stored, as printed, and with its entities decoded.
	 *
	 * @param string[] $texts Texts.
	 * @return array<string,string> Text as given => translation.
	 */
	private static function lookup( array $texts, string $lang ): array {
		$forms = array();
		foreach ( $texts as $t ) {
			$t = trim( (string) $t );
			if ( '' === $t || isset( $forms[ $t ] ) || ! preg_match( '/\p{L}/u', $t ) ) {
				continue;
			}
			$one   = (string) preg_replace( '/\s+/u', ' ', $t );
			$dec   = html_entity_decode( $one, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$forms[ $t ] = array_values( array_unique( array( $t, $one, html_entity_decode( wptexturize( $one ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $dec, html_entity_decode( wptexturize( $dec ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
		}
		if ( empty( $forms ) ) {
			return array();
		}
		$all = array();
		foreach ( $forms as $list ) {
			foreach ( $list as $f ) {
				$all[ $f ] = true;
			}
		}
		$map = Strings::translate_texts( array_keys( $all ), $lang );
		$out = array();
		foreach ( $forms as $t => $list ) {
			foreach ( $list as $f ) {
				if ( isset( $map[ $f ] ) && '' !== trim( (string) $map[ $f ] ) && $map[ $f ] !== $f ) {
					$out[ $t ] = (string) $map[ $f ];
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a text is worth listing as «no translation yet».
	 */
	private static function worth( string $t ): bool {
		$t = trim( $t );
		if ( '' === $t || ! preg_match( '/\p{L}{2}/u', $t ) || Engine::is_noise( $t ) || NoTranslate::text_excluded( $t ) ) {
			return false;
		}
		// Shortcodes alone, or a template variable.
		if ( preg_match( '/^(\s*\[[^\]]*\]\s*)+$/', $t ) || preg_match( '/^[%{\[]{1,2}[\w.-]+[%}\]]{1,2}$/', $t ) ) {
			return false;
		}
		return true;
	}

	/**
	 * A value that may be plain text or HTML.
	 *
	 * @param bool $list List what has no translation.
	 */
	private static function bake_value( string $value, string $lang, array &$st, bool $list ): string {
		if ( false !== strpos( $value, '<' ) && false !== strpos( $value, '>' ) ) {
			return self::bake_html( $value, $lang, $st, $list );
		}
		return self::bake_text( $value, $lang, $st, $list );
	}

	/**
	 * Plain text: the whole of it, or line by line.
	 */
	private static function bake_text( string $text, string $lang, array &$st, bool $list ): string {
		$t = trim( $text );
		if ( '' === $t || ! preg_match( '/\p{L}/u', $t ) ) {
			return $text;
		}
		$map = self::lookup( array( $t ), $lang );
		if ( isset( $map[ $t ] ) ) {
			++$st['changed'];
			self::pair( $st, $t, self::plain( $map[ $t ] ) );
			return str_replace( $t, self::plain( $map[ $t ] ), $text );
		}
		if ( false !== strpos( $t, "\n" ) ) {
			$lines = preg_split( '/(\r?\n)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
			$map   = self::lookup( (array) $lines, $lang );
			$out   = '';
			foreach ( (array) $lines as $line ) {
				$k = trim( $line );
				if ( '' !== $k && isset( $map[ $k ] ) ) {
					$out .= str_replace( $k, self::plain( $map[ $k ] ), $line );
					++$st['changed'];
					self::pair( $st, $k, self::plain( $map[ $k ] ) );
				} else {
					if ( $list && self::worth( $k ) ) {
						self::miss( $st, $k );
					}
					$out .= $line;
				}
			}
			return $out;
		}
		if ( $list && self::worth( $t ) ) {
			self::miss( $st, $t );
		}
		return $text;
	}

	/**
	 * A translation going into a plain-text place: the <1>…</1> marks of a sentence with a link have no place there.
	 */
	private static function plain( string $translation ): string {
		return InlineText::has_parts( $translation ) ? trim( wp_strip_all_tags( InlineText::to_tags( $translation ) ) ) : $translation;
	}

	/**
	 * The content of a page: blocks' settings first, then the HTML.
	 */
	private static function bake_content( string $content, string $lang, array &$st ): string {
		// Classic-editor text without paragraph tags: WordPress makes the paragraphs when it prints,
		// so each one is a sentence of its own here too.
		if ( false === strpos( $content, '<!-- wp:' ) && preg_match( '/\n\s*\n/', $content ) && ! preg_match( '/<(div|section|article|table|ul|ol|dl|blockquote|figure|form|p)\b/i', $content ) ) {
			$chunks = preg_split( '/(\n\s*\n)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
			$out    = '';
			foreach ( (array) $chunks as $chunk ) {
				$out .= '' === trim( $chunk ) ? $chunk : self::bake_value( $chunk, $lang, $st, true );
			}
			return $out;
		}

		// Block comments travel outside the parser and come back byte for byte; only the
		// text inside their settings is changed, and written back the way WordPress writes it.
		$kept    = array();
		$content = (string) preg_replace_callback(
			'/<!--\s*(\/?)wp:([a-z][a-z0-9_-]*\/)?([a-z][a-z0-9_-]*)\s+(\{.*?\}\s+)?(\/)?-->/s',
			static function ( $m ) use ( &$kept, $lang, &$st ) {
				$whole = $m[0];
				if ( '' === $m[1] && isset( $m[4] ) && '' !== trim( (string) $m[4] ) ) {
					$attrs = json_decode( trim( $m[4] ), true );
					if ( is_array( $attrs ) ) {
						$changed = false;
						$attrs   = self::bake_tree( $attrs, $lang, $st, '', $changed );
						if ( $changed && function_exists( 'serialize_block_attributes' ) ) {
							$whole = '<!-- wp:' . ( $m[2] ?? '' ) . $m[3] . ' ' . serialize_block_attributes( $attrs ) . ' ' . ( ! empty( $m[5] ) ? '/' : '' ) . '-->';
						}
					}
				}
				$k          = 'trrkeepc' . count( $kept ) . 'x' . substr( md5( $whole ), 0, 8 );
				$kept[ $k ] = $whole;
				return '<!--' . $k . '-->';
			},
			$content
		);
		$content = self::bake_html( $content, $lang, $st, true );
		foreach ( $kept as $k => $whole ) {
			if ( false === strpos( $content, '<!--' . $k . '-->' ) ) {
				// A block comment did not come back: the caller compares and keeps the original.
				return '';
			}
			$content = str_replace( '<!--' . $k . '-->', $whole, $content );
		}
		return $content;
	}

	/**
	 * A piece of HTML: whole sentences first (with their links and bold words), then the
	 * single texts, then the attributes a visitor reads. On any doubt it comes back as it was.
	 */
	private static function bake_html( string $html, string $lang, array &$st, bool $list ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}
		$orig = $html;
		$kept = array();
		$html = (string) preg_replace_callback(
			'#(<(script|style)\b[^>]*>)(.*?)(</\2\s*>)#is',
			static function ( $m ) use ( &$kept ) {
				if ( '' === trim( $m[3] ) ) {
					return $m[0];
				}
				$k          = 'trrkeeps' . count( $kept ) . 'x' . substr( md5( $m[3] ), 0, 8 );
				$kept[ $k ] = $m[3];
				return $m[1] . $k . $m[4];
			},
			$html
		);

		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$ok   = Utf8Html::load( $dom, '<div id="trr-conv">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok ) {
			return $orig;
		}
		$xpath = new \DOMXPath( $dom );
		$scope = $xpath->query( '//*[@id="trr-conv"]' )->item( 0 );
		if ( ! ( $scope instanceof \DOMElement ) ) {
			return $orig;
		}

		$skip_el = 'ancestor-or-self::script or ancestor-or-self::style or ancestor-or-self::textarea or ancestor-or-self::code or ancestor-or-self::pre or ancestor-or-self::*[@translate="no"] or ancestor-or-self::*[contains(concat(" ",normalize-space(@class)," ")," notranslate ")]';
		$skip    = str_replace( 'ancestor-or-self::', 'ancestor::', $skip_el );

		$found = $xpath->query( ".//text()[not({$skip})]", $scope );
		$nodes = $found ? iterator_to_array( $found ) : array();

		$units = array();
		foreach ( InlineText::units( $xpath, $skip_el ) as $el ) {
			$src = InlineText::source( $el );
			if ( '' !== $src && ! Engine::is_noise( $src ) ) {
				$units[] = array( $el, $src );
			}
		}
		$attrs = array();
		foreach ( array( 'alt', 'title', 'placeholder', 'aria-label' ) as $attr ) {
			$els = $xpath->query( './/*[@' . $attr . '][not(' . $skip_el . ')]', $scope );
			foreach ( $els ? $els : array() as $el ) {
				$attrs[] = array( $el, $attr );
			}
		}

		$cand = array();
		foreach ( $units as $u ) {
			$cand[] = $u[1];
		}
		foreach ( $nodes as $node ) {
			$cand[] = trim( (string) $node->nodeValue );
		}
		foreach ( $attrs as $p ) {
			$cand[] = trim( (string) $p[0]->getAttribute( $p[1] ) );
		}
		$map = self::lookup( $cand, $lang );

		$changed = false;
		$inside  = array(); // texts that belong to a sentence already written (or listed) whole
		foreach ( $units as $u ) {
			list( $el, $src ) = $u;
			$inner = iterator_to_array( $xpath->query( './/text()', $el ) );
			if ( isset( $map[ $src ] ) && InlineText::apply( $el, $map[ $src ] ) ) {
				foreach ( $inner as $n ) {
					$inside[ spl_object_id( $n ) ] = 'done';
				}
				$changed = true;
				++$st['changed'];
				self::pair( $st, $src, (string) $map[ $src ] );
				continue;
			}
			// No translation for the whole sentence: its pieces are tried one by one below (sites
			// translated by old versions have them), and the sentence is listed once, not per piece.
			$pieces = 0;
			foreach ( $inner as $n ) {
				$t = trim( (string) $n->nodeValue );
				if ( '' !== $t && isset( $map[ $t ] ) ) {
					++$pieces;
				}
				$inside[ spl_object_id( $n ) ] = 'unit';
			}
			if ( 0 === $pieces && $list && self::worth( wp_strip_all_tags( InlineText::to_tags( $src ) ) ) ) {
				self::miss( $st, trim( wp_strip_all_tags( InlineText::to_tags( $src ) ) ), $src );
			}
		}
		foreach ( $nodes as $node ) {
			$state = $inside[ spl_object_id( $node ) ] ?? '';
			if ( 'done' === $state ) {
				continue;
			}
			$val = (string) $node->nodeValue;
			$t   = trim( $val );
			if ( '' === $t ) {
				continue;
			}
			if ( isset( $map[ $t ] ) ) {
				$node->nodeValue = str_replace( $t, self::plain( $map[ $t ] ), $val );
				$changed         = true;
				++$st['changed'];
				self::pair( $st, $t, self::plain( $map[ $t ] ) );
			} elseif ( '' === $state && $list && self::worth( $t ) ) {
				self::miss( $st, $t );
			}
		}
		foreach ( $attrs as $p ) {
			list( $el, $attr ) = $p;
			$t = trim( (string) $el->getAttribute( $attr ) );
			if ( '' !== $t && isset( $map[ $t ] ) ) {
				$el->setAttribute( $attr, self::plain( $map[ $t ] ) );
				$changed = true;
				++$st['changed'];
				self::pair( $st, $t, self::plain( $map[ $t ] ) );
			}
		}
		if ( ! $changed ) {
			return $orig;
		}

		$out = '';
		foreach ( $scope->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}
		if ( '' === $out ) {
			return $orig;
		}
		$out = strtr( $out, $kept );
		foreach ( $kept as $body ) {
			if ( false === strpos( $out, $body ) ) {
				return $orig;
			}
		}
		return $out;
	}

	/**
	 * Elementor's data: the text settings of every widget, nothing else.
	 *
	 * @return string|null New JSON, or null when the data cannot be read.
	 */
	private static function bake_elementor( string $json, string $lang, array &$st ): ?string {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$changed = false;
		$data    = self::bake_elements( $data, $lang, $st, $changed );
		if ( ! $changed ) {
			return $json;
		}
		$out = wp_json_encode( $data );
		return is_string( $out ) && '' !== $out ? $out : null;
	}

	/**
	 * @param array $elements Elementor elements.
	 * @return array
	 */
	private static function bake_elements( array $elements, string $lang, array &$st, bool &$changed ): array {
		foreach ( $elements as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
				$elements[ $i ]['settings'] = self::bake_tree( $el['settings'], $lang, $st, '', $changed );
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$elements[ $i ]['elements'] = self::bake_elements( $el['elements'], $lang, $st, $changed );
			}
		}
		return $elements;
	}

	/**
	 * The text among a tree of settings (an Elementor widget, a block's attributes).
	 *
	 * A setting is taken for text when its name says so, or when its value reads like a sentence
	 * (a space, a capital, a non-Latin letter); «center», «yes», «h2», an address, a colour never are.
	 *
	 * @param array  $tree Settings.
	 * @param string $key  Name of the setting this tree is the value of.
	 * @return array
	 */
	private static function bake_tree( array $tree, string $lang, array &$st, string $key, bool &$changed ): array {
		foreach ( $tree as $k => $v ) {
			$name = is_string( $k ) ? $k : $key;
			if ( is_array( $v ) ) {
				if ( '' !== $name && preg_match( self::NOT_TEXT_GROUP, $name ) ) {
					continue;
				}
				$tree[ $k ] = self::bake_tree( $v, $lang, $st, $name, $changed );
				continue;
			}
			if ( ! is_string( $v ) || '' === trim( $v ) || ! preg_match( '/\p{L}/u', $v ) ) {
				continue;
			}
			if ( '' !== $name && ( '_' === $name[0] || preg_match( self::NOT_TEXT_END, $name ) || preg_match( '/^(show|hide|enable|is|has)_/i', $name ) ) ) {
				continue;
			}
			$named = '' !== $name && (bool) preg_match( self::TEXT_KEY, $name );
			if ( ! $named && '' !== $name && preg_match( self::NOT_TEXT, $name ) ) {
				continue;
			}
			$t = trim( $v );
			if ( preg_match( '#^(https?:)?//#i', $t ) || preg_match( '/^#[0-9a-f]{3,8}$/i', $t ) || Engine::is_noise( $t ) ) {
				continue;
			}
			// One lower-case word («yes», «center», «info») is a choice, not a sentence, whatever the setting is
			// called: a site that has «yes» among its translations must not get its switches rewritten.
			if ( preg_match( '/^[a-z0-9_-]+$/', $t ) ) {
				continue;
			}
			$before = $st['changed'];
			$new    = self::bake_value( $v, $lang, $st, $named );
			if ( $new !== $v ) {
				if ( false !== strpos( $v, '<' ) && ! self::same_structure( $v, $new ) ) {
					$st['changed'] = $before;
					continue;
				}
				$tree[ $k ] = $new;
				$changed    = true;
			}
		}
		return $tree;
	}
}
