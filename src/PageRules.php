<?php
/**
 * Find and replace on the page: rules that put formatted text or HTML in place of some words.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Frontend\InlineText;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: «sostituzione avanzata, dove metti anche dei tag, grassetto, o HTML»).
 *
 * A rule works on the finished page, after the translation: articles and saved translations never change, and with the
 * rule off everything is as before. HtmlWords walks the page and WordFinder finds the words (the same ones «Word
 * explanations» uses): whole words, in the text only — never in the title of the document, meta, attributes, scripts,
 * styles, code, fields or addresses.
 *
 * What a rule may write is decided here, on every save AND every time the rule is read: a row of the database is not
 * trusted. Nobody gets scripts, event handlers or «javascript:»; without «unfiltered_html» only bold, italic, links and
 * line breaks.
 *
 * No rule works on what another one wrote: every match becomes a sign that no rule can find, and the signs become HTML
 * once, at the end.
 */
final class PageRules {

	const OPTION = 'trrocket_fr_rules';
	const MAX    = 100;
	const HTML   = 5000; // bytes of a replacement
	const WORD   = '{word}';

	/** Tags that stay inside a line and can go in a heading, a menu entry or a link. */
	const LIGHT = array( 'b', 'strong', 'i', 'em', 'u', 's', 'small', 'big', 'sub', 'sup', 'span', 'mark', 'del', 'ins', 'br', 'wbr', 'cite', 'q', 'bdi', 'bdo', 'font' );

	/** Never, not even for an administrator: they run, load or send something, or swallow the page. */
	const NEVER = array( 'script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'input', 'button', 'select', 'option', 'optgroup', 'textarea', 'fieldset', 'legend', 'label', 'link', 'meta', 'base', 'title', 'head', 'body', 'html', 'svg', 'math', 'template', 'noscript', 'frame', 'frameset', 'dialog', 'main', 'plaintext', 'xmp', 'param', 'source', 'track', 'map', 'area' );

	/** The sign of a match on its way: U+10FE00, the number in U+10FE01…0A, U+10FE0B (private characters). */
	const SIGN = "\xF4\x8F\xB8";

	/* ------------------------------------------------------------------------------ the list */

	/**
	 * Is any rule on? Read from the options WordPress has already loaded: on a site without rules, not one query.
	 */
	public static function any(): bool {
		return self::data()['on'] > 0;
	}

	/**
	 * @return array{on:int,rules:array<int,array<string,mixed>>}
	 */
	private static function data( bool $fresh = false ): array {
		if ( $fresh ) {
			global $wpdb;
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) ); // phpcs:ignore WordPress.DB -- another tab may have changed the list a moment ago
		} else {
			$all = wp_load_alloptions();
			$raw = $all[ self::OPTION ] ?? '';
		}
		$d = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $d ) || ! isset( $d['rules'] ) || ! is_array( $d['rules'] ) ) {
			return array( 'on' => 0, 'rules' => array() );
		}
		return array( 'on' => (int) ( $d['on'] ?? 0 ), 'rules' => $d['rules'] );
	}

	/**
	 * Every rule, in the order of the list, cleaned.
	 *
	 * @param bool $fresh   Read from the database now.
	 * @param bool $only_on Only the ones switched on.
	 * @return array<string,array<string,mixed>>
	 */
	public static function all( bool $fresh = false, bool $only_on = false ): array {
		$out = array();
		foreach ( self::data( $fresh )['rules'] as $r ) {
			if ( is_array( $r ) && ( ! $only_on || ! empty( $r['on'] ) ) ) {
				$r = self::normal( $r );
				if ( '' !== $r['id'] && '' !== $r['find'] ) {
					$out[ $r['id'] ] = $r;
				}
			}
		}
		return $out;
	}

	/**
	 * One rule with every field as it must be, whoever wrote it.
	 *
	 * @param array<string,mixed> $r Rule.
	 * @return array{id:string,find:string,html:string,free:bool,langs:string[],pages:string[],first:bool,case:bool,on:bool,user:int,when:int}
	 */
	public static function normal( array $r ): array {
		$find  = FindText::rule( array( 'find' => is_string( $r['find'] ?? null ) ? $r['find'] : '' ) )['find'];
		$free  = ! empty( $r['free'] );
		$langs = array();
		foreach ( (array) ( $r['langs'] ?? array() ) as $l ) {
			if ( is_string( $l ) && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $l ) ) {
				$langs[ $l ] = $l;
			}
		}
		$pages = array();
		foreach ( (array) ( $r['pages'] ?? array() ) as $p ) {
			$p = is_string( $p ) ? self::path( $p ) : '';
			if ( '' !== $p && count( $pages ) < 50 ) {
				$pages[ $p ] = $p;
			}
		}
		return array(
			'id'    => is_scalar( $r['id'] ?? null ) && preg_match( '/^[a-f0-9]{8}$/D', (string) $r['id'] ) ? (string) $r['id'] : '',
			'find'  => strlen( $find ) > 500 ? '' : trim( $find ),
			'html'  => self::clean( is_string( $r['html'] ?? null ) ? $r['html'] : '', $free ),
			'free'  => $free,
			'langs' => array_values( $langs ),
			'pages' => array_values( $pages ),
			'first' => ! empty( $r['first'] ),
			'case'  => ! empty( $r['case'] ),
			'on'    => ! empty( $r['on'] ) && ( $pages || empty( $r['pages'] ) ) && ( $langs || empty( $r['langs'] ) ), // never wider than it was meant
			'user'  => (int) ( $r['user'] ?? 0 ),
			'when'  => (int) ( $r['when'] ?? 0 ),
		);
	}

	/**
	 * A page as it is compared: its path in the original language, «*» for anything («/shop/*»).
	 */
	public static function path( string $p ): string {
		$p = (string) preg_replace( '~^https?://[^/]+/?~i', '/', trim( $p ) );
		$p = trim( (string) preg_replace( '/[?#].*$/s', '', $p ) );
		if ( '' === $p || strlen( $p ) > 500 ) {
			return '';
		}
		$p = '/' . trim( rawurldecode( $p ), '/' );
		if ( ! preg_match( '//u', $p ) || preg_match( '/[\x00-\x20<>"\'\\\\]/', $p ) ) {
			return '';
		}
		return '/' === $p || '*' === substr( $p, -1 ) ? $p : $p . '/';
	}

	/**
	 * Why this rule cannot be used: '' (fine), a reason of FindText::refuse(), 'words' (only signs), 'page' (not an
	 * address), 'html' (too long).
	 */
	public static function refuse( array $r ): string {
		$find = FindText::rule( array( 'find' => (string) ( $r['find'] ?? '' ) ) )['find'];
		$no   = FindText::refuse( array( 'find' => $find, 'replace' => '' ) );
		if ( '' !== $no ) {
			return $no;
		}
		if ( strlen( $find ) > 500 ) {
			return 'long';
		}
		if ( ! preg_match( '/[\p{L}\p{N}]/u', $find ) ) {
			return 'words';
		}
		if ( in_array( '', array_map( array( __CLASS__, 'path' ), (array) ( $r['pages'] ?? array() ) ), true ) ) {
			return 'page';
		}
		return strlen( (string) ( $r['html'] ?? '' ) ) > self::HTML ? 'html' : '';
	}

	/**
	 * Add a rule, or change the one with this id.
	 *
	 * @param array<string,mixed> $r Rule; «html» as it was typed.
	 * @return string '' or why not; 'many' when the list is full, 'gone' when the rule to change is no longer there.
	 */
	public static function save( array $r ): string {
		$no = self::refuse( $r );
		if ( '' !== $no ) {
			return $no;
		}
		$r['free'] = current_user_can( 'unfiltered_html' );
		$r['user'] = get_current_user_id();
		$r['when'] = time();
		$list      = self::all( true );
		$new       = '' === (string) ( $r['id'] ?? '' );
		if ( $new ) {
			if ( count( $list ) >= self::MAX ) {
				return 'many';
			}
			$r['id'] = substr( md5( microtime( true ) . '|' . wp_rand() ), 0, 8 );
		} elseif ( ! isset( $list[ $r['id'] ] ) ) {
			return 'gone';
		}
		$r                = self::normal( $r );
		$shown            = $r['on'] || ( ! $new && $list[ $r['id'] ]['on'] );
		$list[ $r['id'] ] = $r;
		self::write( $list, $shown );
		return '';
	}

	/** Switch a rule on or off. */
	public static function turn( string $id, bool $on ): bool {
		$list = self::all( true );
		if ( ! isset( $list[ $id ] ) ) {
			return false;
		}
		if ( $on !== $list[ $id ]['on'] ) {
			$list[ $id ]['on'] = $on;
			self::write( $list, true );
		}
		return true;
	}

	/** Take a rule away. */
	public static function delete( string $id ): bool {
		$list = self::all( true );
		if ( ! isset( $list[ $id ] ) ) {
			return false;
		}
		$on = $list[ $id ]['on'];
		unset( $list[ $id ] );
		self::write( $list, $on );
		return true;
	}

	/** One place up (-1) or down (+1). */
	public static function move( string $id, int $by ): bool {
		$list = self::all( true );
		$ids  = array_keys( $list );
		$i    = array_search( $id, $ids, true );
		if ( false === $i ) {
			return false;
		}
		$j = $i + ( $by < 0 ? -1 : 1 );
		if ( $j < 0 || $j >= count( $ids ) ) {
			return true;
		}
		$other     = $ids[ $j ];
		$ids[ $j ] = $id;
		$ids[ $i ] = $other;
		$new       = array();
		foreach ( $ids as $k ) {
			$new[ $k ] = $list[ $k ];
		}
		self::write( $new, $list[ $id ]['on'] && $list[ $other ]['on'] );
		return true;
	}

	/**
	 * @param array<string,array> $list  Rules.
	 * @param bool                $shown The pages change: their caches are emptied, once.
	 */
	private static function write( array $list, bool $shown ): void {
		$on = count( array_filter( array_column( $list, 'on' ) ) );
		// The options kept in memory may be older than the database (an object cache out of step, another tab): WordPress would
		// compare with those, and could lose the change without a word. Read again first.
		foreach ( array( 'alloptions', 'notoptions', self::OPTION ) as $k ) {
			wp_cache_delete( $k, 'options' );
		}
		// ASCII only: an old options table that cannot hold an emoji still gives back the same text. Loaded with the other
		// options at every request (autoload), so asking whether there are rules costs nothing.
		update_option( self::OPTION, (string) wp_json_encode( array( 'on' => $on, 'rules' => array_values( $list ) ) ), true );
		if ( $shown ) {
			Cache::flush();
		}
	}

	/* ------------------------------------------------------------------------------ what a rule may write */

	/**
	 * The HTML of a rule, safe to print.
	 *
	 * @param string $html Typed text.
	 * @param bool   $free Its author may write HTML.
	 */
	public static function clean( string $html, bool $free ): string {
		if ( strlen( $html ) > 4 * self::HTML || ! preg_match( '//u', $html ) ) {
			return '';
		}
		$html = str_replace( array( "\r\n", "\r" ), "\n", $html );
		$html = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\xF4\x8F\xB8[\x80-\xBF]/', '', $html );
		if ( ! preg_match( '/[<>&]/', $html ) ) {
			return trim( $html );
		}
		$rules = $free ? self::wide() : self::narrow();
		for ( $i = 0; $i < 6; $i++ ) { // what is left around a removed tag may be a tag nobody has looked at
			$was  = $html;
			$html = (string) preg_replace( '/<!--.*?(?:-->|$)/s', '', $html );
			$html = (string) preg_replace( '~<(script|style|iframe|object|svg|math|template|noscript|textarea|title|xmp)\b[^>]*+>.*?(?:</\1\s*>|$)~is', '', $html );
			$html = wp_kses( $html, $rules, array( 'http', 'https', 'mailto', 'tel', 'sms' ) );
			if ( $was === $html ) {
				break;
			}
		}
		$html = trim( force_balance_tags( $html ) ); // an open <b> would make the rest of the page bold
		// A second pair of eyes, on the tags alone: if anything of this is left, the text without any tag.
		if ( 6 === $i || preg_match( '~<(?:' . implode( '|', self::NEVER ) . ')\b|<[^>]*[\s/"\'](?:on[a-z]+|srcdoc|formaction)\s*=|<[^>]*=\s*["\']?\s*(?:javascript|vbscript|data)\s*:|<[^>]*expression\s*\(~i', $html ) ) {
			return esc_html( trim( wp_strip_all_tags( $html ) ) );
		}
		return (string) preg_replace_callback(
			'~<a\b[^>]*\starget\s*=[^>]*>~i',
			static function ( $m ) {
				if ( preg_match( '~\srel\s*=\s*["\'][^"\']*noopener~i', $m[0] ) ) {
					return $m[0];
				}
				return rtrim( (string) preg_replace( '~\s+rel\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', '', substr( $m[0], 0, -1 ) ) ) . ' rel="noopener">';
			},
			$html
		);
	}

	/**
	 * Bold, italic, links and line breaks.
	 */
	private static function narrow(): array {
		return array(
			'b'      => array(),
			'strong' => array(),
			'i'      => array(),
			'em'     => array(),
			'br'     => array(),
			'a'      => array( 'href' => true, 'title' => true, 'target' => true, 'rel' => true ),
		);
	}

	/**
	 * What WordPress allows in an article, without what belongs to a form or to the page as a whole. «id» goes away too
	 * (the same rule can write many times on a page), and so do the «data-» attributes, that scripts listen to.
	 */
	private static function wide(): array {
		static $rules = null;
		if ( null === $rules ) {
			$rules = array_diff_key( (array) wp_kses_allowed_html( 'post' ), array_fill_keys( self::NEVER, 1 ) );
			foreach ( $rules as $tag => $attrs ) {
				if ( is_array( $attrs ) ) {
					unset( $rules[ $tag ]['id'], $rules[ $tag ]['name'], $rules[ $tag ]['data-*'] );
				}
			}
		}
		return $rules;
	}

	/* ------------------------------------------------------------------------------ on a page */

	/**
	 * The rules for a page, ready.
	 *
	 * @param array<string,array> $rules  Rules, clean.
	 * @param string              $lang   Language of the page.
	 * @param string[]            $paths  Its paths in the original language; none = do not look at the page.
	 * @param bool                $flat   Only the rules that write text without tags.
	 * @return array<string,array>
	 */
	public static function for_page( array $rules, string $lang, array $paths, bool $flat = false ): array {
		$out = array();
		foreach ( $rules as $id => $r ) {
			if ( ( $r['langs'] && ! in_array( strtolower( $lang ), $r['langs'], true ) ) || ( $paths && ! self::is_there( $r['pages'], $paths ) ) ) {
				continue;
			}
			$tags = array();
			if ( preg_match_all( '~<([a-z][a-z0-9]*)~i', $r['html'], $m ) ) {
				$tags = array_map( 'strtolower', $m[1] );
			}
			if ( $flat && $tags ) {
				continue;
			}
			$r['tags']  = (bool) $tags;
			$r['light'] = ! array_diff( $tags, self::LIGHT );
			$r['same']  = array( 'find' => $r['find'], 'replace' => '', 'case' => $r['case'], 'whole' => true );
			$out[ $id ] = $r;
		}
		return $out;
	}

	/**
	 * @param string[] $pages Pages of the rule; none = every page.
	 * @param string[] $paths Paths of this page.
	 */
	private static function is_there( array $pages, array $paths ): bool {
		foreach ( $pages as $p ) {
			$re = '~^' . str_replace( '\*', '.*', preg_quote( $p, '~' ) ) . '$~iu';
			foreach ( $paths as $here ) {
				$here = self::path( $here );
				if ( '' !== $here && 1 === preg_match( $re, $here ) ) {
					return true;
				}
			}
		}
		return ! $pages;
	}

	/**
	 * The page with the rules applied.
	 *
	 * @param string              $html  Page or a piece of it, UTF-8.
	 * @param string              $lang  Its language.
	 * @param array<string,array> $rules From for_page().
	 * @param callable|null       $wrap  function( string $put, string $id, string $written ): string — what to write
	 *                                   instead (previews).
	 * @return array{html:string,n:array<string,int>} n: replacements by rule.
	 */
	public static function run( string $html, string $lang, array $rules, ?callable $wrap = null ): array {
		$page  = $html;
		$rules = self::possible( $html, $rules );
		if ( ! $rules || false !== strpos( $html, self::SIGN ) ) {
			return array( 'html' => $page, 'n' => array() );
		}
		// Rules of the same kind walk the page together: four walks at most, whatever the number of rules. The order of the
		// list only matters between rules that share a word: such a rule never goes before the other one.
		$walks = array();
		foreach ( $rules as $id => $r ) {
			$fold = WordFinder::fold( $r['find'], $lang );
			preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]|[\p{L}\p{M}\p{N}]+/u', $fold, $m );
			$words = array_fill_keys( $m[0], 1 );
			$at    = -1;
			for ( $i = count( $walks ) - 1; $i >= 0; $i-- ) {
				if ( $walks[ $i ][0] === $r['light'] && $walks[ $i ][1] === $r['first'] ) {
					$at = $i;
				}
				if ( array_intersect_key( $words, $walks[ $i ][3] ) ) {
					break;
				}
			}
			if ( $at < 0 ) {
				$walks[] = array( $r['light'], $r['first'], array(), array() );
				$at      = count( $walks ) - 1;
			}
			$walks[ $at ][2][ $id ] = array( 'word' => $r['find'], 'forms' => $r['case'] ? array() : array( $fold ) ); // «HOTEL» alone would be read as an abbreviation
			$walks[ $at ][3]       += $words;
		}
		$list = array();
		foreach ( $walks as $w ) {
			$html = HtmlWords::replace(
				$html,
				$w[2],
				static function ( string $id, string $written ) use ( $rules, $lang, &$list ): ?string {
					// WordFinder is generous (articles, hamza): here it must be the very words of the rule.
					if ( false !== strpos( $written, self::SIGN ) || ! FindText::is( html_entity_decode( $written, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $rules[ $id ]['same'], $lang ) ) {
						return null;
					}
					$list[] = array( $id, $written );
					$n      = '';
					foreach ( str_split( (string) ( count( $list ) - 1 ) ) as $d ) {
						$n .= self::SIGN . chr( 0x81 + (int) $d );
					}
					return self::SIGN . "\x80" . $n . self::SIGN . "\x8B";
				},
				array( 'lang' => $lang, 'once' => $w[1], 'skip' => self::where_not( $w[0] ) )
			);
		}
		if ( ! $list ) {
			return array( 'html' => $page, 'n' => array() );
		}
		$count = array();
		$out   = '';
		$from  = 0;
		preg_match_all( '~\xF4\x8F\xB8\x80((?:\xF4\x8F\xB8[\x81-\x8A])++)\xF4\x8F\xB8\x8B~', $html, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$n = '';
			for ( $i = 3, $l = strlen( $m[1][0] ); $i < $l; $i += 4 ) {
				$n .= (string) ( ord( $m[1][0][ $i ] ) - 0x81 );
			}
			list( $id, $written ) = $list[ (int) $n ];
			$out .= substr( $html, $from, $m[0][1] - $from );
			$from = $m[0][1] + strlen( $m[0][0] );
			if ( strpbrk( $rules[ $id ]['find'], './@' ) && ( preg_match( '~[/@.:_-]$~', substr( $out, -1 ) ) || preg_match( '~\G(?:[/?#=@_-]|\.[a-z0-9])~i', $html, $x, 0, $from ) ) ) {
				$out .= $written; // a piece of a longer address written on the page
				continue;
			}
			$put          = self::put( $rules[ $id ], $written, $lang );
			$out         .= $wrap ? $wrap( $put, $id, $written ) : $put;
			$count[ $id ] = ( $count[ $id ] ?? 0 ) + 1;
		}
		return array( 'html' => $out . substr( $html, $from ), 'n' => $count );
	}

	/**
	 * What goes in place of one match.
	 */
	private static function put( array $r, string $written, string $lang ): string {
		if ( false === strpos( $r['html'], self::WORD ) ) {
			return $r['tags'] ? $r['html'] : FindText::like_the_match( $written, array( 'find' => $r['find'], 'case' => $r['case'] ), $r['html'], $lang );
		}
		// The words as they are on the page: only in the text, never inside a tag (a quote would close the attribute).
		$out = '';
		foreach ( (array) preg_split( '~(<[^>]*>)~', $r['html'], -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $bit ) {
			$out .= str_replace( self::WORD, 1 === $i % 2 ? '' : $written, (string) $bit );
		}
		return $out;
	}

	/**
	 * Without the rules whose words cannot be on this page: most pages have none of them, and are not walked at all.
	 */
	private static function possible( string $html, array $rules ): array {
		if ( false !== strpos( $html, "\u{00AD}" ) || false !== stripos( $html, '&shy;' ) ) {
			return $rules; // a hyphen may hide inside the word
		}
		foreach ( $rules as $id => $r ) {
			// Its longest piece in plain Latin letters or digits, which nobody writes as an entity. Not with «i»: in Turkish
			// its capital is another letter.
			if ( preg_match( '/^[\x20-\x7E]*$/', $r['find'] ) && preg_match_all( '/[a-hj-z0-9]{2,}/i', $r['find'], $m ) ) {
				usort( $m[0], static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
				if ( false === stripos( $html, $m[0][0] ) ) {
					unset( $rules[ $id ] );
				}
			}
		}
		return $rules;
	}

	/**
	 * Where not. Words with bold or italic can go anywhere there is text to read, headings, menus and links included; a
	 * link, a picture or a block not in headings, links, buttons and menus.
	 */
	private static function where_not( bool $light ): array {
		static $skip = array();
		if ( ! isset( $skip[ (int) $light ] ) ) {
			$s               = HtmlWords::skip();
			$s['site_parts'] = false;
			if ( $light ) {
				foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'button', 'label', 'legend', 'summary', 'nav', 'dialog', 'abbr', 'dfn' ) as $t ) {
					unset( $s['tags'][ $t ] );
				}
				$s['class_pattern'] = '/(?:^|\s)(?:trrocket[\w-]*|notranslate|skiptranslate)(?:\s|$)/i';
			} else {
				$s['class_pattern'] = str_replace( '|elementor-location-(?:header|footer)', '', HtmlWords::SKIP_CLASSES );
			}
			// What this site excludes from translation stays excluded, also when it is one of the tags above.
			foreach ( NoTranslate::selectors() as $sel ) {
				if ( preg_match( '/^[a-z][a-z0-9]*$/i', $sel ) ) {
					$s['tags'][ strtolower( $sel ) ] = true;
				}
			}
			$skip[ (int) $light ] = $s;
		}
		return $skip[ (int) $light ];
	}

	/* ------------------------------------------------------------------------------ examples */

	/**
	 * Sentences of the site the rule would change, before and after, as safe HTML.
	 *
	 * @param array<string,mixed> $r    Rule, clean.
	 * @param string              $src  The site's own language.
	 * @param string[]            $all  Its other languages.
	 * @param int                 $want How many.
	 * @return array<int,array{lang:string,before:string,after:string}>
	 */
	public static function examples( array $r, string $src, array $all, int $want = 10 ): array {
		global $wpdb;
		$langs = array_slice( $r['langs'] ? $r['langs'] : array_merge( array( $src ), $all ), 0, 12 );
		$str   = Database::strings_table();
		$tra   = Database::translations_table();
		$like  = '%' . $wpdb->esc_like( $r['find'] ) . '%';
		$on    = '';
		$args  = array();
		$fixed = array_filter( $r['pages'], static fn( $p ) => false === strpos( $p, '*' ) );
		if ( $fixed && count( $fixed ) === count( $r['pages'] ) ) {
			foreach ( $fixed as $p ) {
				array_push( $args, Strings::url_hash( $p ), Strings::url_hash( rtrim( $p, '/' ) ) );
			}
			$on = ' AND s.id IN ( SELECT string_id FROM ' . Database::occurrences_table() . ' WHERE url_hash IN (' . implode( ',', array_fill( 0, count( $args ), '%s' ) ) . ') )';
		}
		$each = max( 2, (int) ceil( $want / count( $langs ) ) );
		$out  = array();
		foreach ( $langs as $lang ) {
			if ( $lang === $src ) {
				$q = $wpdb->prepare( "SELECT s.original FROM {$str} s WHERE s.type = 'text' AND s.original LIKE %s{$on} ORDER BY s.id LIMIT 40", array_merge( array( $like ), $args ) ); // phpcs:ignore WordPress.DB
			} else {
				$q = $wpdb->prepare( "SELECT t.translation FROM {$tra} t INNER JOIN {$str} s ON s.id = t.string_id WHERE t.language = %s AND t.status > 0 AND t.translation LIKE %s AND s.type = 'text'{$on} ORDER BY t.id LIMIT 40", array_merge( array( $lang, $like ), $args ) ); // phpcs:ignore WordPress.DB
			}
			$rules = self::for_page( array( 'x' => array( 'langs' => array() ) + $r ), $lang, array() );
			$n     = 0;
			foreach ( (array) $wpdb->get_col( $q ) as $text ) { // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one short query per language, twelve at most, when a person asks for a preview
				$text = (string) $text;
				if ( InlineText::has_parts( $text ) ) {
					$text = (string) preg_replace( array( '~<\d{1,3}/>~', '~<\d{1,3}>~', '~</\d{1,3}>~' ), array( ' ', '<span>', '</span>' ), $text );
				}
				$text = '<p>' . wp_kses( $text, self::shown() ) . '</p>';
				$was  = self::run( $text, $lang, $rules, static fn( $put, $id, $written ) => '<del>' . $written . '</del>' );
				if ( ! $was['n'] ) {
					continue;
				}
				$new   = self::run( $text, $lang, $rules, static fn( $put ) => '<ins>' . $put . '</ins>' );
				$out[] = array(
					'lang'   => $lang,
					'before' => force_balance_tags( wp_kses( $was['html'], self::shown() ) ),
					'after'  => force_balance_tags( wp_kses( $new['html'], self::shown() ) ),
				);
				if ( ++$n >= $each || count( $out ) >= $want ) {
					break;
				}
			}
			if ( count( $out ) >= $want ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The path of a page that has the words of a rule in a language, or ''.
	 */
	public static function a_page( array $r, string $lang, string $src ): string {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $r['find'] ) . '%';
		$from = Database::occurrences_table() . ' o INNER JOIN ' . Database::strings_table() . " s ON s.id = o.string_id AND s.type = 'text'";
		if ( $lang === $src ) {
			$urls = $wpdb->get_col( $wpdb->prepare( "SELECT o.url FROM {$from} WHERE s.original LIKE %s LIMIT 200", $like ) ); // phpcs:ignore WordPress.DB
		} else {
			$urls = $wpdb->get_col( $wpdb->prepare( "SELECT o.url FROM {$from} INNER JOIN " . Database::translations_table() . ' t ON t.string_id = s.id AND t.language = %s AND t.status > 0 WHERE t.translation LIKE %s LIMIT 200', $lang, $like ) ); // phpcs:ignore WordPress.DB
		}
		$n = array();
		foreach ( (array) $urls as $u ) {
			if ( '' !== (string) $u && '/' === $u[0] && self::is_there( $r['pages'], array( $u ) ) ) {
				$n[ $u ] = ( $n[ $u ] ?? 0 ) + 1;
			}
		}
		arsort( $n );
		return (string) key( $n );
	}

	/**
	 * What is printed in the preview on the administration screen: no classes, so nothing takes the look or the scripts
	 * of the screen itself.
	 */
	public static function shown(): array {
		static $r = null;
		if ( null === $r ) {
			$r = self::wide() + self::narrow();
			foreach ( $r as $tag => $attrs ) {
				if ( is_array( $attrs ) ) {
					unset( $r[ $tag ]['class'], $r[ $tag ]['role'] );
				}
			}
			$r['del']  = array();
			$r['ins']  = array();
			$r['span'] = array( 'style' => true );
		}
		return $r;
	}
}
