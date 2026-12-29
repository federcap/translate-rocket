<?php
/**
 * Puts something in place of the words of a finished page, whatever the use (23/12/2026).
 *
 * It walks the HTML as it is written, after the translation, and gives every word found to a function of the caller,
 * which answers with the HTML to put there. The page is not parsed and written again: every byte that is not a
 * replaced word stays the same. «Word explanations» uses it to underline the words (Frontend\Explain).
 *
 *     $html = HtmlWords::replace(
 *         $html,
 *         array( 'r1' => array( 'word' => 'half board', 'forms' => array( 'HB' ) ) ),
 *         static function ( string $id, string $written ) {
 *             return '<strong>' . $written . '</strong>';
 *         },
 *         array( 'lang' => 'en' )
 *     );
 *
 * Which words: WordFinder (whole words, longest first, Unicode capitals, languages without spaces). Where not: skip().
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * The walk through a page.
 */
final class HtmlWords {

	/**
	 * Elements without a closing tag.
	 */
	const VOID = ' area base br col embed hr img input link meta param source track wbr ';

	/**
	 * Elements whose content is not HTML: skipped up to their closing tag.
	 */
	const RAW = ' script style textarea title iframe noscript noembed noframes xmp ';

	/**
	 * Elements left alone.
	 */
	const SKIP_TAGS = ' h1 h2 h3 h4 h5 h6 a button select option optgroup label legend output summary nav code pre kbd samp var svg math canvas object audio video template dialog abbr dfn ruby map menu picture ';

	/**
	 * Classes left alone: menus, breadcrumbs, buttons, titles, prices, text only for screen readers.
	 */
	const SKIP_CLASSES = '/(?:^|\s)(?:trrocket[\w-]*|notranslate|skiptranslate|screen-reader-text|sr-only|visually-hidden|menu|sub-menu|nav-menu|[\w-]*breadcrumbs?|btn|button|wp-block-button(?:__link)?|wp-element-button|elementor-heading-title|elementor-button[\w-]*|elementor-location-(?:header|footer)|entry-title|page-title|product_title|wp-block-post-title|price|onsale|tagcloud|swiper-pagination|slick-dots)(?:\s|$)/i';

	/**
	 * Classes that hide an element on some screens: a word found there does not count as already done.
	 */
	const SOME_SCREENS = '/(?:^|\s)(?:elementor-hidden-[\w-]+|hidden-(?:xs|sm|md|lg|xl|phone|mobile|tablet|desktop)|(?:hide|show)-(?:for|on|in)-[\w-]+|(?:mobile|desktop|tablet)-only|d-none|fusion-no-[\w-]+-visibility|vc_hidden-[\w-]+|et_pb_[\w-]*hidden[\w-]*)(?:\s|$)/i';

	/**
	 * Replace the words of a page.
	 *
	 * @param string                                        $html  A whole page, or a piece of one; UTF-8.
	 * @param array<string,array{word:string,forms?:array}> $rules What to look for: id => word and its other forms.
	 * @param callable                                      $give  function( string $id, string $written ): ?string — the
	 *                                                             HTML to put in place of the word, already safe (it is
	 *                                                             not escaped here and not searched again), or null to
	 *                                                             leave it. $written is the word as it is in the page,
	 *                                                             HTML entities included: it can go back as it is.
	 * @param array<string,mixed>                           $args  «lang»: language of the page, needed;
	 *                                                             «once»: only the first time for each id (false);
	 *                                                             «max»: replacements in a page (1000);
	 *                                                             «skip»: where not, from skip().
	 * @return string The page; the very same string when nothing was replaced.
	 */
	public static function replace( string $html, array $rules, callable $give, array $args = array() ): string {
		return self::replace_found( $html, WordFinder::build( $rules, (string) ( $args['lang'] ?? '' ) ), $give, $args );
	}

	/**
	 * The same with a table already made by WordFinder::build(): with hundreds of words, keep it between the pages.
	 *
	 * @param string              $html   Page.
	 * @param array<string,mixed> $finder Table.
	 * @param callable            $give   As in replace().
	 * @param array<string,mixed> $args   As in replace().
	 */
	public static function replace_found( string $html, array $finder, callable $give, array $args = array() ): string {
		$pos  = stripos( $html, '<body' );
		$lang  = (string) ( $args['lang'] ?? ( $finder['lang'] ?? '' ) );
		$once  = ! empty( $args['once'] );
		$max   = max( 1, (int) ( $args['max'] ?? 1000 ) );
		$rules = self::rules( (array) ( $args['skip'] ?? self::skip() ), $lang );
		$len   = strlen( $html );
		$stack = array(); // open elements: tag, skipped?, region hidden on some screens (0 = none), inside main/article?
		$top   = array( '', false, 0, false );
		if ( false === $pos ) {
			$pos   = 0; // a piece of a page: as if it were right inside <body>
			$top   = array( 'body', false, 0, false );
			$stack = array( $top );
		}
		$done  = array( 0 => array() );
		$zone  = 0;
		$marks = array();
		$known = array();

		while ( $pos < $len ) {
			$lt = strpos( $html, '<', $pos );
			if ( false === $lt ) {
				break;
			}
			if ( $lt > $pos && ! $top[1] && $stack ) {
				foreach ( self::find_in_html( substr( $html, $pos, $lt - $pos ), $finder ) as $f ) {
					list( $at, $size, $id ) = $f;
					if ( $once && ( isset( $done[0][ $id ] ) || isset( $done[ $top[2] ][ $id ] ) ) ) {
						continue;
					}
					$put = $give( (string) $id, substr( $html, $pos + $at, $size ) );
					if ( ! is_string( $put ) ) {
						continue; // left as it is, and not counted
					}
					$done[ $top[2] ][ $id ] = true;
					$marks[]                = array( $pos + $at, $size, $put );
					if ( count( $marks ) >= $max ) {
						break 2;
					}
				}
			}
			$next = $html[ $lt + 1 ] ?? '';
			if ( '!' === $next || '?' === $next ) {
				$comment = '<!--' === substr( $html, $lt, 4 );
				$end     = strpos( $html, $comment ? '-->' : '>', $lt + ( $comment ? 4 : 2 ) );
				if ( false === $end ) {
					break;
				}
				$pos = $end + ( $comment ? 3 : 1 );
				continue;
			}
			if ( '/' !== $next && ! ctype_alpha( $next ) ) {
				$pos = $lt + 1; // a «<» in the text
				continue;
			}
			// Most tags are short and without quotes: read by hand, three times quicker.
			$gt  = strpos( $html, '>', $lt );
			$raw = false === $gt ? '' : substr( $html, $lt + 1, $gt - $lt - 1 );
			if ( '' !== $raw && strlen( $raw ) === strcspn( $raw, "\"'=<" ) && preg_match( '~^/?[a-zA-Z]~', $raw ) ) {
				$shut = '/' === $raw[0] ? '/' : '';
				$name = substr( $raw, strlen( $shut ), strcspn( $raw, " \t\r\n\f/", strlen( $shut ) ) );
				$m    = array( '<' . $raw . '>', $shut, $name, (string) substr( $raw, strlen( $shut ) + strlen( $name ) ) );
			} elseif ( ! preg_match( '~\G<(/?)([a-zA-Z][^\s/>]*+)((?:[^>"\'=]++|=\s*+"[^"]*+"|=\s*+\'[^\']*+\'|[="\'])*+)>~', $html, $m, 0, $lt ) ) {
				if ( preg_match( '~\G</?[a-zA-Z]~', $html, $m, 0, $lt ) ) {
					break; // a tag that never ends: the rest is left alone
				}
				$pos = $lt + 1; // a «<» in the text
				continue;
			}
			$pos = $lt + strlen( $m[0] );
			$tag = strtolower( $m[2] );
			if ( '/' === $m[1] ) {
				for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
					if ( $stack[ $i ][0] === $tag ) {
						array_splice( $stack, $i );
						break;
					}
				}
				$top = $stack ? $stack[ count( $stack ) - 1 ] : array( '', false, 0, false );
				if ( 'body' === $tag ) {
					break;
				}
				continue;
			}
			if ( false !== strpos( self::VOID, ' ' . $tag . ' ' ) ) {
				continue;
			}
			if ( false !== strpos( self::RAW, ' ' . $tag . ' ' ) ) {
				$end = stripos( $html, '</' . $tag, $pos );
				if ( false === $end ) {
					break;
				}
				$close = strpos( $html, '>', $end );
				if ( false === $close ) {
					break;
				}
				$pos = $close + 1;
				continue;
			}
			if ( '/' === substr( $m[3], -1 ) && $top[1] && preg_match( '~^(?:path|circle|rect|line|polygon|polyline|ellipse|use|stop|image|g)$~', $tag ) ) {
				continue; // <path … /> of a drawing
			}
			// A paragraph, a list entry or a cell left open is closed by the next one.
			if ( $top[0] === $tag && false !== strpos( ' p li dt dd td th tr option ', ' ' . $tag . ' ' ) ) {
				array_pop( $stack );
				$top = $stack ? $stack[ count( $stack ) - 1 ] : array( '', false, 0, false );
			}
			$new = array( $tag, $top[1], $top[2], $top[3] || 'main' === $tag || 'article' === $tag );
			if ( ! $new[1] ) {
				if ( isset( $rules['tags'][ $tag ] ) || ( $rules['parts'] && ! $top[3] && ( 'header' === $tag || 'footer' === $tag ) ) ) {
					$new[1] = true;
				} elseif ( '' !== trim( $m[3] ) ) {
					// The same attributes come back hundreds of times on a page.
					$k = ( 'body' === $tag ? 'body' : '' ) . $m[3];
					if ( ! isset( $known[ $k ] ) ) {
						$known[ $k ] = self::by_attributes( $tag, $m[3], $rules );
					}
					$what   = $known[ $k ];
					$new[1] = 1 === $what;
					if ( 2 === $what ) {
						$new[2]         = ++$zone;
						$done[ $zone ]  = array();
					}
				}
			}
			$stack[] = $new;
			$top     = $new;
		}

		if ( ! $marks ) {
			return $html;
		}
		$out  = '';
		$from = 0;
		foreach ( $marks as $mk ) {
			$out .= substr( $html, $from, $mk[0] - $from ) . $mk[2];
			$from = $mk[0] + $mk[1];
		}
		return $out . substr( $html, $from );
	}

	/**
	 * What is left alone unless the caller says otherwise: menus, headings, links, buttons, forms, code, and what the
	 * site excludes from translation. Change the result and give it to replace() as «skip».
	 *
	 * @return array{tags:array<string,bool>,classes:array<string,bool>,ids:array<string,bool>,class_pattern:string,site_parts:bool}
	 *               Names as keys; «class_pattern» is a regular expression for the whole class attribute ('' = none);
	 *               «site_parts» true also leaves alone the header and the footer of the site.
	 */
	public static function skip(): array {
		$tags    = array_fill_keys( preg_split( '/\s+/', trim( self::SKIP_TAGS ) ), true );
		$classes = array();
		$ids     = array( 'wpadminbar' => true );
		foreach ( array_merge( NoTranslate::factory_selectors(), NoTranslate::selectors() ) as $sel ) {
			if ( preg_match( '/\s/', $sel ) ) {
				continue; // two selectors («.comment-author .fn»): this walk knows single names only
			}
			$name = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', ltrim( $sel, '.#' ) );
			if ( '' === $name ) {
				continue;
			}
			if ( '.' === $sel[0] ) {
				$classes[ $name ] = true;
			} elseif ( '#' === $sel[0] ) {
				$ids[ $name ] = true;
			} else {
				$tags[ strtolower( $name ) ] = true;
			}
		}
		return array(
			'tags'          => $tags,
			'classes'       => $classes,
			'ids'           => $ids,
			'class_pattern' => self::SKIP_CLASSES,
			'site_parts'    => true,
		);
	}

	/**
	 * The same, ready for the walk.
	 *
	 * @param array<string,mixed> $skip From skip(), perhaps changed.
	 * @return array<string,mixed>
	 */
	private static function rules( array $skip, string $lang ): array {
		return array(
			'tags'    => (array) ( $skip['tags'] ?? array() ),
			'classes' => (array) ( $skip['classes'] ?? array() ),
			'ids'     => (array) ( $skip['ids'] ?? array() ),
			'pattern' => (string) ( $skip['class_pattern'] ?? self::SKIP_CLASSES ),
			'parts'   => (bool) ( $skip['site_parts'] ?? true ),
			'tools'   => array_map( 'strtolower', array_map( 'strval', NoTranslate::tool_prefixes() ) ),
			'lang'    => explode( '-', strtolower( $lang ) )[0],
		);
	}

	/**
	 * What the attributes of an element say.
	 *
	 * @param string              $tag   Element.
	 * @param string              $attrs Its attributes as written.
	 * @param array<string,mixed> $rules From rules().
	 * @return int 0 = read it, 1 = leave it alone, 2 = shown only on some screens.
	 */
	private static function by_attributes( string $tag, string $attrs, array $rules ): int {
		$root = 'body' === $tag || 'html' === $tag;
		if ( ! $root && preg_match( '~\s(?:data-no-translation|data-wg-notranslate|data-notranslate|contenteditable(?!\s*=\s*["\']?false)|onclick|data-wp-text|x-text|v-html|v-text|ng-bind)(?:[\s=/]|$)|\stranslate\s*=\s*["\']?no\b|\saria-hidden\s*=\s*["\']?true|\srole\s*=\s*["\']?(?:button|link|tab|tablist|menu|menubar|menuitem|navigation|heading|textbox|switch|option|listbox|status|alert|timer)\b~i', $attrs ) ) {
			return 1;
		}
		if ( $rules['parts'] && preg_match( '~\sdata-elementor-type\s*=\s*["\']?(?:header|footer)\b~i', $attrs ) ) {
			return 1;
		}
		$found = 0;
		if ( false !== stripos( $attrs, 'class' ) && preg_match( '~\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $attrs, $m ) ) {
			$class = end( $m );
			if ( ! $root && '' !== $rules['pattern'] && preg_match( $rules['pattern'], $class ) ) {
				return 1;
			}
			foreach ( preg_split( '/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
				if ( isset( $rules['classes'][ $c ] ) || ( ! $root && self::is_tool( strtolower( $c ), $rules['tools'] ) ) ) {
					return 1;
				}
			}
			if ( ! $root && preg_match( self::SOME_SCREENS, $class ) ) {
				$found = 2;
			}
		}
		if ( false !== stripos( $attrs, 'id' ) && preg_match( '~\sid\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $attrs, $m ) ) {
			$id = end( $m );
			if ( isset( $rules['ids'][ $id ] ) || ( ! $root && self::is_tool( strtolower( $id ), $rules['tools'] ) ) ) {
				return 1;
			}
		}
		if ( ! $root && '' !== $rules['lang'] && preg_match( '~\slang\s*=\s*["\']?([a-z]{2,3})~i', $attrs, $m ) && strtolower( $m[1] ) !== $rules['lang'] ) {
			return 1; // a sentence quoted in another language
		}
		if ( preg_match( '~\shidden(?:[\s=/]|$)~i', $attrs ) ) {
			$found = 2; // a closed tab: the word is marked there and in the part one sees
		}
		return $found;
	}

	/**
	 * @param string[] $tools Prefixes of administrators' tools.
	 */
	private static function is_tool( string $name, array $tools ): bool {
		foreach ( $tools as $t ) {
			if ( 0 === strpos( $name, $t ) ) {
				if ( in_array( $t, NoTranslate::EXACT_CLASSES, true ) && $name !== $t ) {
					continue;
				}
				return true;
			}
		}
		return false;
	}

	/**
	 * Find the words in a piece of text as it is written in the page (&amp;, &#8217;…), with places in that writing.
	 *
	 * @param string              $raw    Text between two tags.
	 * @param array<string,mixed> $finder Table.
	 * @return array<int,array{0:int,1:int,2:string}>
	 */
	private static function find_in_html( string $raw, array $finder ): array {
		if ( strlen( $raw ) < 2 || ! preg_match( '/[^\s\d]/', $raw ) ) {
			return array();
		}
		if ( false === strpos( $raw, '&' ) || ! preg_match_all( '/&(?:#\d{1,7}|#x[0-9a-f]{1,6}|[a-z][a-z0-9]{1,31});/i', $raw, $m, PREG_OFFSET_CAPTURE ) ) {
			return WordFinder::find( $raw, $finder );
		}
		$text  = '';
		$from  = 0;
		$jumps = array(); // from this place of the plain text on, the page is so many bytes ahead
		$ahead = 0;
		foreach ( $m[0] as $e ) {
			$plain  = html_entity_decode( $e[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text  .= substr( $raw, $from, $e[1] - $from ) . $plain;
			$from   = $e[1] + strlen( $e[0] );
			$ahead += strlen( $e[0] ) - strlen( $plain );
			$jumps[] = array( strlen( $text ), $ahead );
		}
		$text .= substr( $raw, $from );
		$out   = array();
		$j     = 0;
		$add   = 0;
		$n     = count( $jumps );
		foreach ( WordFinder::find( $text, $finder ) as $f ) {
			while ( $j < $n && $jumps[ $j ][0] <= $f[0] ) {
				$add = $jumps[ $j ][1];
				++$j;
			}
			$k   = $j;
			$end = $add;
			while ( $k < $n && $jumps[ $k ][0] <= $f[0] + $f[1] ) {
				$end = $jumps[ $k ][1];
				++$k;
			}
			$out[] = array( $f[0] + $add, $f[1] + $end - $add, $f[2] );
		}
		return $out;
	}
}
