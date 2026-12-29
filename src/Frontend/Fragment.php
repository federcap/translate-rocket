<?php
/**
 * A piece of HTML translated on its own.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * The page engine works on whole pages. A fragment — the HTML a «Load more»
 * button fetches, a filtered product grid, a mini-cart, an e-mail body — has no
 * page around it: its text nodes and the same visible attributes are looked up
 * in the language's memory and swapped, nothing else is touched, and on any
 * parse problem the fragment comes back exactly as it was.
 */
class Fragment {

	/**
	 * Attributes swapped in a fragment (the page engine's short list).
	 */
	const ATTRIBUTES = array( 'alt', 'title', 'placeholder', 'aria-label', 'data-title', 'data-text' );

	/**
	 * When an array, the texts met while translating are added to it (RestContent collects what a translated
	 * page loads from the REST API); null otherwise.
	 *
	 * @var string[]|null
	 */
	public static $seen = null;

	/**
	 * @param string $html Fragment or whole document.
	 * @param string $lang Target language.
	 */
	public static function translate( string $html, string $lang ): string {
		if ( '' === trim( $html ) || '' === $lang || ! class_exists( '\DOMDocument' ) || false === strpos( $html, '<' ) ) {
			return self::text( $html, $lang );
		}
		$is_doc = ( false !== stripos( $html, '<body' ) || false !== stripos( $html, '<html' ) );
		$orig   = $html;
		// Scripts and styles travel untouched (6/10/2026: SupportCandy's ticket form on /it/ lost half of
		// its script — PHP's HTML parser ends a script at the first «</div» inside a JS string — and its
		// «Submit» button did nothing). Their bodies are set aside and put back as they were.
		$kept = array();
		$html = (string) preg_replace_callback(
			'#(<(script|style)\b[^>]*>)(.*?)(</\2\s*>)#is',
			static function ( $m ) use ( &$kept ) {
				if ( '' === trim( $m[3] ) ) {
					return $m[0];
				}
				$k          = 'trrkeep' . count( $kept ) . 'x' . substr( md5( $m[3] ), 0, 8 );
				$kept[ $k ] = $m[3];
				return $m[1] . $k . $m[4];
			},
			$html
		);

		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$load = ( $is_doc ? $html : '<div id="trr-frag">' . $html . '</div>' );
		$ok   = \TranslateRocket\Frontend\Utf8Html::load( $dom, $load, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok ) {
			return $orig;
		}

		$xpath = new \DOMXPath( $dom );
		$scope = $is_doc ? $xpath->query( '//body' )->item( 0 ) : $xpath->query( '//*[@id="trr-frag"]' )->item( 0 );
		if ( null === $scope ) {
			return $orig;
		}

		// What the page engine leaves alone is left alone here too (29/12/2026): the «do not translate» marks, the owner's
		// excluded selectors, codes and people's names came back translated in anything loaded after the page.
		$marks = "ancestor-or-self::*[@translate='no' or @data-no-translation or @data-wg-notranslate or @data-notranslate or contains(concat(' ',normalize-space(@class),' '),' notranslate ') or contains(concat(' ',normalize-space(@class),' '),' skiptranslate ')][not(self::html or self::body)]";
		$extra = \TranslateRocket\NoTranslate::xpath_skip( $html );
		$leave = 'not(' . $marks . ( '' !== $extra ? ' or ' . $extra : '' ) . ')';

		$texts = $xpath->query( './/text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::textarea) and ' . $leave . ']', $scope );
		$nodes = $texts ? iterator_to_array( $texts ) : array();
		$attrs = array();
		foreach ( self::ATTRIBUTES as $attr ) {
			$found = $xpath->query( './/*[@' . $attr . '][' . $leave . ']', $scope );
			foreach ( $found ? $found : array() as $el ) {
				$attrs[] = array( $el, $attr );
			}
		}
		$inputs = $xpath->query( ".//input[@value][translate(@type,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='submit' or translate(@type,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='button'][{$leave}]", $scope );
		foreach ( $inputs ? $inputs : array() as $el ) {
			$attrs[] = array( $el, 'value' );
		}

		// A sentence with a line break, a link or a bold word in it is known whole, as the page files it (29/12/2026: a
		// review on two lines came back in the source language when it was loaded after the page).
		$units = array();
		foreach ( InlineText::units( $xpath, $marks . ( '' !== $extra ? ' or ' . $extra : '' ) ) as $el ) {
			$src = InlineText::source( $el );
			if ( '' !== $src ) {
				$units[] = array( $el, $src );
			}
		}

		$candidates = array_column( $units, 1 );
		foreach ( $nodes as $node ) {
			$candidates[] = trim( (string) $node->nodeValue );
			// «Add to cart: “Blue mug”»: the quoted name may be known when the sentence is not.
			foreach ( Engine::quoted( (string) $node->nodeValue ) as $q ) {
				$candidates[] = $q;
			}
		}
		foreach ( $attrs as $pair ) {
			$candidates[] = trim( (string) $pair[0]->getAttribute( $pair[1] ) );
			foreach ( Engine::quoted( (string) $pair[0]->getAttribute( $pair[1] ) ) as $q ) {
				$candidates[] = $q;
			}
		}
		$candidates = array_values( array_unique( array_filter( $candidates, 'strlen' ) ) );
		if ( is_array( self::$seen ) ) {
			foreach ( $nodes as $node ) {
				self::$seen[] = trim( (string) $node->nodeValue );
			}
			foreach ( $attrs as $pair ) {
				self::$seen[] = trim( (string) $pair[0]->getAttribute( $pair[1] ) );
			}
		}
		// No early way out when nothing is translated yet: the links must still take the page's language
		// (6/10/2026: a portfolio's second page, loaded by AJAX, linked «Read more» out of /en/).
		$map = empty( $candidates ) ? array() : Strings::translate_texts( $candidates, $lang );

		$notes   = ReviewNote::on() ? ReviewNote::before( $xpath, $scope ) : array();
		$changed = false;
		foreach ( $nodes as $node ) {
			$val = (string) $node->nodeValue;
			$t   = trim( $val );
			if ( '' === $t ) {
				continue;
			}
			$new = ( isset( $map[ $t ] ) && '' !== $map[ $t ] ) ? $map[ $t ] : Engine::with_quoted( $t, $map );
			if ( null !== $new && $new !== $t ) {
				$node->nodeValue = str_replace( $t, $new, $val );
				$changed         = true;
			}
		}
		foreach ( $attrs as $pair ) {
			list( $el, $attr ) = $pair;
			$t = trim( (string) $el->getAttribute( $attr ) );
			if ( '' === $t ) {
				continue;
			}
			$new = ( isset( $map[ $t ] ) && '' !== $map[ $t ] ) ? $map[ $t ] : Engine::with_quoted( $t, $map );
			if ( null !== $new && $new !== $t ) {
				$el->setAttribute( $attr, $new );
				$changed = true;
			}
		}
		// Last: the rewritten sentence is made of copies of its elements, which must carry the attributes translated above.
		foreach ( $units as $unit ) {
			if ( ! empty( $map[ $unit[1] ] ) && $map[ $unit[1] ] !== $unit[1] && InlineText::apply( $unit[0], $map[ $unit[1] ] ) ) {
				$changed = true;
			}
		}
		if ( $notes ) {
			ReviewNote::after( $notes, $lang );
		}
		// Internal links: to the same language as the page that asked (the home_url
		// filter stays off on admin-ajax, so they arrived in the source language).
		$links = $xpath->query( ".//a[@href][not(ancestor-or-self::*[contains(@class,'trrocket')])]", $scope );
		if ( $links && $links->length ) {
			$router    = \TranslateRocket\Plugin::instance()->router();
			$raw_home  = (string) get_option( 'home' );
			$home_host = (string) wp_parse_url( $raw_home, PHP_URL_HOST );
			$home_path = rtrim( (string) wp_parse_url( $raw_home, PHP_URL_PATH ), '/' );
			foreach ( $links as $a ) {
				$href = (string) $a->getAttribute( 'href' );
				$new  = Engine::localize_link( $href, $home_host, $home_path, $lang, $router->secondary_languages() );
				if ( $new !== $href ) {
					$a->setAttribute( 'href', $new );
					$changed = true;
				}
			}
		}
		if ( ! $changed ) {
			return $orig;
		}

		if ( $is_doc ) {
			$out = (string) $dom->saveHTML( $dom->documentElement );
			if ( null !== $dom->doctype && '' !== $out ) {
				$out = '<!DOCTYPE ' . $dom->doctype->name . '>' . "\n" . $out;
			}
		} else {
			$out = '';
			foreach ( $scope->childNodes as $child ) {
				$out .= $dom->saveHTML( $child );
			}
		}
		if ( '' === $out ) {
			return $orig;
		}
		$out = strtr( $out, $kept );
		// A body that did not come back exactly (the parser moved or dropped it): the untouched answer.
		foreach ( $kept as $body ) {
			if ( false === strpos( $out, $body ) ) {
				return $orig;
			}
		}
		return $out;
	}

	/**
	 * A plain string (no markup): the whole of it, when the memory knows it.
	 *
	 * @param string $text Text.
	 * @param string $lang Target language.
	 */
	public static function text( string $text, string $lang ): string {
		$t = trim( $text );
		if ( '' === $t || '' === $lang || ! preg_match( '/\p{L}/u', $t ) ) {
			return $text;
		}
		if ( is_array( self::$seen ) ) {
			self::$seen[] = $t;
		}
		$map = Strings::translate_texts( array( $t ), $lang );
		return ( isset( $map[ $t ] ) && '' !== $map[ $t ] ) ? str_replace( $t, $map[ $t ], $text ) : $text;
	}
}
