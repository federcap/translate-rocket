<?php
/**
 * Global "do not translate" rules.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide exclusions that keep certain content in the original language:
 *  - URL paths (with "*" wildcards), e.g. /checkout/*  — the page is served untouched;
 *  - CSS selectors (simple tag / .class / #id) — matching elements are skipped;
 *  - exact source strings — never collected, translated or sent to an AI.
 *
 * This is separate from {@see Exclusions}, which controls per-page visibility.
 */
class NoTranslate {

	/**
	 * Tool classes that are whole class names, not prefixes (16/10/2026): «elementor-hidden» is the editor's
	 * hidden element; «elementor-hidden-mobile» & co. are the site's per-device visibility and must be translated.
	 */
	const EXACT_CLASSES = array( 'elementor-hidden' );

	/**
	 * Prefixes of ids and classes that belong to administrator tooling shown on the
	 * front end — debug bars, page-builder helpers, comment/notes apps — never to the
	 * page itself. Text inside them is neither collected nor translated.
	 *
	 * @return string[]
	 */
	public static function tool_prefixes(): array {
		/**
		 * Id/class prefixes of front-end tooling to leave alone.
		 *
		 * @param string[] $prefixes Defaults cover Query Monitor, Debug Bar, Elementor's
		 *                           editor helpers and notes, and the block editor.
		 */
		return (array) apply_filters(
			'trrocket_tool_prefixes',
			array(
				'query-monitor', 'qm-', 'debug-bar', 'querylist',
				'elementor-notes', 'e-notes', 'elementor-admin-bar', 'elementor-editor', 'elementor-panel',
				'elementor-template-library', 'elementor-hidden', 'elementor-navigator', 'elementor-preview',
				'elementor-document-handle', 'elementor-add-section', 'elementor-add-new-section', 'elementor-first-add',
				'elementor-select-preset', 'e-con-select-', 'customize-partial-edit-shortcut',
				'wp-admin-bar', 'edit-post-', 'interface-',
			)
		);
	}

	/**
	 * @return string[]
	 */
	public static function paths(): array {
		return self::clean_list( Settings::get()['exclude_paths'] ?? array() );
	}

	/**
	 * @return string[]
	 */
	public static function selectors(): array {
		return self::clean_list( Settings::get()['exclude_selectors'] ?? array() );
	}

	/**
	 * What is never translated on any site, before the owner's own list: codes that
	 * only look like words. A product SKU such as «TSHIRT-BLUE» translated into
	 * «MAGLIETTA-BLU» is quoted to support by the customer, and the variation
	 * script writes the original back when a variant is chosen — two codes on one
	 * page (casi raccolti, negozio 9, 25/9/2026).
	 *
	 * @return string[]
	 */
	public static function factory_selectors(): array {
		/**
		 * Filters the selectors TranslateRocket never translates, whatever the settings say.
		 *
		 * @param string[] $selectors Simple selectors: tag, .class or #id, or two of them («.box .name»).
		 */
		return self::clean_list( apply_filters( 'trrocket_factory_exclude_selectors', array_merge( array( '.sku' ), self::PERSON_SELECTORS ) ) );
	}

	/**
	 * The name of who wrote a review or a comment (29/12/2026: «Mark Hill» became «Segna Collina» under his own review,
	 * and every customer's name was filed among the sentences and sent to the engine): WooCommerce's product page,
	 * its review blocks, WordPress' comment list and its comment block.
	 */
	const PERSON_SELECTORS = array(
		'.woocommerce-review__author',
		'.wc-block-components-review-list-item__author',
		'.wc-block-review-list-item__author',
		'.wp-block-woocommerce-product-review-author-name',
		'.wp-block-comment-author-name',
		'.comment-author .fn',
		// Site Reviews
		'.glsr-review-author',
		'.glsr-review-avatar',
		// Customer Reviews for WooCommerce: grid, slider, replies, questions and answers
		'.reviewer .reviewer-name',
		'.cr-reviewer-name-text',
		'.cr-grid-reply-author-name',
		'.cr-grid-reply-thumbnail',
		'.cr-review-card .review-thumbnail',
		'.cr-qna-list-q-author-b',
		'.wp-block-avatar', // the photo: its alternative text is «Penny Brook Avatar»
	);

	/**
	 * @return string[]
	 */
	public static function strings(): array {
		return self::clean_list( Settings::get()['exclude_strings'] ?? array() );
	}

	/**
	 * The site's own address («example.com», also «Example.com»), kept as it is inside every sentence without being
	 * written in Words & phrases (5/11/2026, Federico: «the domain name automatically among the words to exclude»).
	 * Hosts without a dot (localhost) and IP addresses are left out.
	 *
	 * @return string[]
	 */
	public static function site_names(): array {
		$out = array();
		foreach ( array( home_url(), site_url() ) as $u ) {
			$h = strtolower( (string) wp_parse_url( (string) $u, PHP_URL_HOST ) );
			$h = (string) preg_replace( '/^www\./', '', $h );
			if ( false === strpos( $h, '.' ) || filter_var( $h, FILTER_VALIDATE_IP ) ) {
				continue;
			}
			$out[] = $h;
			$out[] = ucfirst( $h );
		}
		/**
		 * Filters the site addresses kept as they are inside sentences. Return an empty array to turn it off.
		 *
		 * @param string[] $names Lower-case host and the same with a capital letter.
		 */
		return self::clean_list( apply_filters( 'trrocket_keep_site_names', array_values( array_unique( $out ) ) ) );
	}

	/**
	 * Whether a clean request path (no language prefix) matches an exclusion
	 * pattern. "*" is a wildcard; matching is case-insensitive.
	 */
	public static function path_excluded( string $path ): bool {
		return self::path_matches( $path, self::paths() );
	}

	/**
	 * Whether a clean path matches one of these patterns («*» as above).
	 *
	 * @param string   $path     Path without the language.
	 * @param string[] $patterns Patterns.
	 */
	public static function path_matches( string $path, array $patterns ): bool {
		$path = '/' . trim( $path, '/' );
		foreach ( $patterns as $pattern ) {
			$pattern = '/' . trim( $pattern, '/' );
			$regex   = preg_quote( $pattern, '#' );
			$regex   = str_replace( '/\*', '(?:/.*)?', $regex ); // "/foo/*" also matches "/foo".
			$regex   = str_replace( '\*', '.*', $regex );        // any other "*".
			if ( preg_match( '#^' . $regex . '$#i', $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an exact source string is on the never-translate list.
	 */
	public static function text_excluded( string $text ): bool {
		$set = self::string_set();
		return array() !== $set && isset( $set[ self::fold( $text ) ] );
	}

	/**
	 * The same name whichever apostrophe and space it is written with (30/11/2026, reproduced for an art shop: WordPress
	 * prints D'ART with a curly apostrophe, so the name typed in Words & phrases was not recognised). Capitals still count.
	 */
	public static function fold( string $text ): string {
		return trim(
			str_replace(
				array( '&#8217;', '&#8216;', '&rsquo;', '&lsquo;', '&#039;', '&#39;', '&apos;', "\u{2019}", "\u{2018}", "\u{02BC}", '&nbsp;', '&#160;', "\u{00A0}", "\u{202F}" ),
				array( "'", "'", "'", "'", "'", "'", "'", "'", "'", "'", ' ', ' ', ' ', ' ' ),
				$text
			)
		);
	}

	/**
	 * A pattern (no delimiters, for «/u») that finds a name with any of those apostrophes and spaces.
	 */
	public static function fold_pattern( string $term ): string {
		$out = '';
		foreach ( (array) preg_split( "/(['\\x20])/", self::fold( $term ), -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
			if ( "'" === $part ) {
				$out .= "(?:['\\x{2019}\\x{2018}\\x{02BC}]|&#8217;|&#8216;|&rsquo;|&lsquo;|&#0?39;|&apos;)";
			} elseif ( ' ' === $part ) {
				$out .= '(?:[ \\x{00A0}\\x{202F}]|&nbsp;|&#160;)';
			} else {
				$out .= preg_quote( (string) $part, '/' );
			}
		}
		return $out;
	}

	/**
	 * XPath predicate fragment matching any element covered by the configured
	 * selectors (for skipping in the engine), or '' if there are none. Selector
	 * names are sanitized to [A-Za-z0-9_-] so they are safe to interpolate.
	 *
	 * @param string $html The page, when known: a class or id that is nowhere in it is left out (each one costs an
	 *                     ancestor walk for every piece of text).
	 */
	public static function xpath_skip( string $html = '' ): string {
		$parts = array();
		foreach ( array_merge( self::factory_selectors(), self::selectors() ) as $sel ) {
			// «.box .name»: an element of the second class inside one of the first.
			if ( preg_match( '/^\.([A-Za-z0-9_-]+)\s+\.([A-Za-z0-9_-]+)$/', $sel, $two ) ) {
				if ( '' === $html || ( false !== strpos( $html, $two[1] ) && false !== strpos( $html, $two[2] ) ) ) {
					$parts[] = "ancestor-or-self::*[contains(concat(' ', normalize-space(@class), ' '), ' {$two[2]} ')][ancestor::*[contains(concat(' ', normalize-space(@class), ' '), ' {$two[1]} ')]]";
				}
				continue;
			}
			$type = $sel[0] ?? '';
			$name = preg_replace( '/[^A-Za-z0-9_-]/', '', substr( $sel, ( '.' === $type || '#' === $type ) ? 1 : 0 ) );
			if ( '' === $name || ( '' !== $html && ( '.' === $type || '#' === $type ) && false === strpos( $html, $name ) ) ) {
				continue;
			}
			if ( '.' === $type ) {
				$parts[] = "ancestor-or-self::*[contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')]";
			} elseif ( '#' === $type ) {
				$parts[] = "ancestor-or-self::*[@id='{$name}']";
			} else {
				$parts[] = 'ancestor-or-self::' . $name;
			}
		}
		return implode( ' or ', $parts );
	}

	/**
	 * Normalize an array (or newline string) into a trimmed, non-empty list.
	 *
	 * @param mixed $value Stored value.
	 * @return string[]
	 */
	private static function clean_list( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\r\n|\r|\n/', $value );
		}
		return array_values( array_filter( array_map( 'trim', (array) $value ), 'strlen' ) );
	}

	/**
	 * @return array<string,true>
	 */
	private static function string_set(): array {
		static $cache = null;
		if ( null === $cache ) {
			$cache = array();
			foreach ( self::strings() as $s ) {
				$cache[ self::fold( $s ) ] = true;
			}
		}
		return $cache;
	}
}
