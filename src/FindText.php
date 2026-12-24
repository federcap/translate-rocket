<?php
/**
 * Find and replace in one translation: which words match, and what must never be touched.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Frontend\InlineText;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: «find and replace»). No database here: a text goes in, a text comes out.
 *
 * The sentence is read as the visitor reads it: tags and numbered marks (<1>…</1>) weigh nothing, so «ho<1>tel</1>» is
 * the word «hotel», and «hot» is not a whole word in it. A match that lies in one piece of text is replaced; one that a
 * tag cuts in two is only reported. Tags with their attributes, placeholders, shortcodes and addresses are closed
 * boxes: nothing is looked for in them, and after the replacement they must all still be there, the same ones.
 */
final class FindText {

	/** Boxes that must be the same, one by one and in the same order, after a replacement. */
	const HARD = array( 'comment', 'block', 'template', 'mark', 'tag', 'open', 'brace', 'shortcode', 'percent', 'printf' );

	/** Scripts written without spaces between words: «whole word» has no meaning at their side of a match. */
	const NO_SPACES = '\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}\x{30FC}';

	/** Letters, marks, digits, and the invisible characters that sit inside a word (Persian, soft hyphen). */
	const WORD = '\p{L}\p{M}\p{N}_\x{200C}\x{200D}\x{00AD}';

	/** Arabic vowel signs and the stretched line, usually not typed in a search. */
	const ARABIC_SIGNS = '\x{0610}-\x{061A}\x{0640}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E8}\x{06EA}-\x{06ED}';

	const ENTITY = '&(?:[a-zA-Z][a-zA-Z0-9]{1,31}|\#[0-9]{1,7}|\#[xX][0-9a-fA-F]{1,6});';

	/** @var array<string,array{0:string,1:string}> Patterns already built: with the word limits, without. */
	private static $built = array();

	/**
	 * What the person asked for, cleaned.
	 *
	 * @param array<string,mixed> $in find, replace, case, whole.
	 * @return array{find:string,replace:string,case:bool,whole:bool}
	 */
	public static function rule( array $in ): array {
		$find    = self::line( (string) ( $in['find'] ?? '' ) );
		$replace = self::line( (string) ( $in['replace'] ?? '' ) );
		if ( preg_match( '/[\p{L}\p{N}]/u', $find ) ) {
			// a phone adds a space after a suggested word: not part of what is looked for
			$find    = trim( $find );
			$replace = trim( $replace );
		}
		if ( class_exists( '\Normalizer' ) ) {
			$n    = \Normalizer::normalize( $find, \Normalizer::FORM_C );
			$find = is_string( $n ) ? $n : $find;
		}
		return array(
			'find'    => $find,
			'replace' => $replace,
			'case'    => ! empty( $in['case'] ),
			'whole'   => ! empty( $in['whole'] ),
		);
	}

	/**
	 * Why this cannot be looked for: '' (fine), 'empty', 'long', 'tags', 'same'.
	 *
	 * @param array $rule Rule from rule().
	 */
	public static function refuse( array $rule ): string {
		if ( '' === trim( $rule['find'] ) ) {
			return 'empty';
		}
		if ( strlen( $rule['find'] ) > 2000 || strlen( $rule['replace'] ) > 4000 ) {
			return 'long';
		}
		$tag = '/<(?=[a-zA-Z0-9\/!?%#])/';
		if ( preg_match( $tag, $rule['find'] ) || preg_match( $tag, $rule['replace'] ) ) {
			return 'tags';
		}
		return $rule['find'] === $rule['replace'] ? 'same' : '';
	}

	private static function line( string $s ): string {
		$s = function_exists( 'wp_check_invalid_utf8' ) ? wp_check_invalid_utf8( $s ) : $s;
		return (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $s );
	}

	/**
	 * One translation with the rule applied.
	 *
	 * @param string $text   The saved translation.
	 * @param string $lang   Its language.
	 * @param array  $rule   Rule from rule().
	 * @param string $source The original sentence ('' when not known yet).
	 * @return array{text:string,n:int,split:int,inside:bool,why:string,before:string,after:string}
	 *         n: replacements made. split: matches cut by a tag, left alone. inside: the words are only in an address
	 *         or a code. why: 'code' or 'empty' when a replacement was possible but must not be done. before/after: the
	 *         two texts with every match between the characters 1 and 2, for the preview.
	 */
	public static function change( string $text, string $lang, array $rule, string $source = '' ): array {
		$none = array( 'text' => $text, 'n' => 0, 'split' => 0, 'inside' => false, 'why' => '', 'before' => '', 'after' => '' );
		list( $strict, $loose ) = self::patterns( $rule, $lang );
		if ( ! self::may( $text, $lang, $rule ) ) {
			return $none; // almost every sentence stops here
		}
		$boxes = self::boxes( $text );
		if ( null === $boxes ) {
			return $none; // not valid UTF-8
		}

		// The text as it is read, and where each piece of it is in the saved one.
		$plain  = '';
		$pieces = array(); // start in $plain, start in $text, length
		$at     = 0;
		$inside = false;
		foreach ( $boxes as $b ) {
			if ( ! in_array( $b[0], self::HARD, true ) && self::is_the_address( $b[1], $rule ) ) {
				continue; // the very address looked for, whole: it can be replaced
			}
			if ( $b[2] > $at ) {
				$pieces[] = array( strlen( $plain ), $at, $b[2] - $at );
				$plain   .= substr( $text, $at, $b[2] - $at );
			}
			$plain .= self::weighs_nothing( $b ) ? '' : "\u{FFFC}";
			$inside = $inside || 1 === preg_match( $loose, $b[1] );
			$at     = $b[2] + strlen( $b[1] );
		}
		if ( $at < strlen( $text ) ) {
			$pieces[] = array( strlen( $plain ), $at, strlen( $text ) - $at );
			$plain   .= substr( $text, $at );
		}

		if ( ! preg_match_all( $strict, $plain, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			$none['inside'] = $inside;
			return $none;
		}
		$put    = InlineText::has_parts( $source ) || InlineText::has_parts( $text ) ? str_replace( '<', '&lt;', $rule['replace'] ) : $rule['replace'];
		$out    = '';
		$before = '';
		$after  = '';
		$done   = 0; // read of $text so far
		$n      = 0;
		$split  = 0;
		$p      = 0;
		foreach ( $found as $m ) {
			if ( ! isset( $m['hit'] ) || $m['hit'][1] < 0 || '' === $m['hit'][0] ) {
				continue; // an entity, passed over whole
			}
			$from = $m['hit'][1];
			$to   = $from + strlen( $m['hit'][0] );
			while ( isset( $pieces[ $p + 1 ] ) && $pieces[ $p + 1 ][0] <= $from ) {
				++$p;
			}
			if ( $to > $pieces[ $p ][0] + $pieces[ $p ][2] ) {
				++$split;
				continue;
			}
			$start = $pieces[ $p ][1] + $from - $pieces[ $p ][0];
			$end   = $start + strlen( $m['hit'][0] );
			$new   = self::like_the_match( $m['hit'][0], $rule, $put, $lang );
			$same  = substr( $text, $done, $start - $done );
			$out  .= $same;
			$cut   = 0; // spaces that go away with a removed word
			if ( '' === $new ) {
				$next = substr( $text, $end, 1 );
				$free = '' === $out || ' ' === substr( $out, -1 );
				if ( $free && ' ' === $next ) {
					$cut = 1;
				} elseif ( ' ' === substr( $out, -1 ) && ( '' === $next || false !== strpos( ',.;:!?)', $next ) ) ) {
					$out  = substr( $out, 0, -1 );
					$same = (string) substr( $same, 0, -1 );
				}
			}
			$before .= substr( $text, $done, $start - $done ) . chr( 1 ) . $m['hit'][0] . chr( 2 ) . substr( $text, $end, $cut );
			$after  .= $same . chr( 1 ) . $new . chr( 2 );
			$out    .= $new;
			$done    = $end + $cut;
			++$n;
		}
		$rest = substr( $text, $done );
		$res  = array_merge( $none, array( 'split' => $split, 'inside' => $inside && 0 === $n && 0 === $split ) );
		if ( 0 === $n ) {
			return $res;
		}
		$new = trim( $out . $rest ); // as every saved translation
		if ( $new === $text ) {
			return $res; // «Rome» found while looking for «rome» to write «Rome»: nothing changes
		}
		if ( '' === $new || ! preg_match( '/[^\s\p{P}\p{S}\p{Z}]/u', (string) preg_replace( '~<[^<>]*>~', '', $new ) ) ) {
			$res['why'] = 'empty';
			return $res;
		}
		if ( ! self::boxes_kept( $boxes, $new, $text, $source, $rule ) ) {
			$res['why'] = 'code';
			return $res;
		}
		$res['text']   = $new;
		$res['n']      = $n;
		$res['before'] = $before . $rest;
		$res['after']  = $after . $rest;
		return $res;
	}

	/**
	 * A quick look: can the words be in this text, also with a tag in the middle? No means no; yes means read it well.
	 */
	public static function may( string $text, string $lang, array $rule ): bool {
		$loose = self::patterns( $rule, $lang )[1];
		if ( 1 === preg_match( $loose, $text ) ) {
			return true;
		}
		return false !== strpos( $text, '<' ) && 1 === preg_match( $loose, (string) preg_replace( '/<[^<>]*+>/', '', $text ) );
	}

	/**
	 * Are these the very words of the rule, with its idea of capitals?
	 */
	public static function is( string $words, array $rule, string $lang ): bool {
		$loose = self::patterns( $rule, $lang )[1];
		$end   = (int) strrpos( $loose, '~' );
		return 1 === preg_match( '~^(?:' . substr( $loose, 1, $end - 1 ) . ')$~D' . substr( $loose, $end + 1 ), $words );
	}

	/* ------------------------------------------------------------------------------ what is looked for */

	/**
	 * The two patterns of a rule: with the limits of a word, and without (a first, quick look).
	 *
	 * @return array{0:string,1:string}
	 */
	private static function patterns( array $rule, string $lang ): array {
		$turkic = in_array( strtolower( substr( $lang, 0, 2 ) ), array( 'tr', 'az' ), true );
		$key    = ( $turkic ? 't' : '-' ) . ( $rule['case'] ? 'c' : '-' ) . ( $rule['whole'] ? 'w' : '-' ) . $rule['find'];
		if ( isset( self::$built[ $key ] ) ) {
			return self::$built[ $key ];
		}
		$find  = (string) preg_replace( '/[\s\x{00A0}\x{202F}]+/u', ' ', $rule['find'] );
		$chars = preg_split( '//u', $find, -1, PREG_SPLIT_NO_EMPTY );
		$chars = is_array( $chars ) ? $chars : array();
		// Vowel signs written in the search count; not written, they are allowed in the text.
		$signs = 1 !== preg_match( '/[' . self::ARABIC_SIGNS . ']/u', $find );
		$body  = '';
		foreach ( $chars as $c ) {
			$body .= self::one_character( $c, $rule['case'], $turkic, $signs );
		}
		$first = (string) reset( $chars );
		$last  = (string) end( $chars );
		$left  = '';
		$right = '';
		if ( preg_match( '/[\p{L}\p{M}\p{N}]/u', $last ) ) {
			$right = '(?!\p{M})'; // never half a letter: an accent, a Thai or Hindi vowel would be left alone
		}
		if ( $rule['whole'] ) {
			$letter = '(?![' . self::NO_SPACES . '])[' . self::WORD . ']';
			$is     = '/^(?![' . self::NO_SPACES . '])[' . self::WORD . ']$/u';
			if ( preg_match( $is, $first ) ) {
				$left = '(?<!' . $letter . ')';
			}
			if ( preg_match( $is, $last ) ) {
				$right .= '(?!' . $letter . ')';
			}
		}
		$flags = $rule['case'] ? 'u' : 'iu';
		if ( count( self::$built ) > 50 ) {
			self::$built = array();
		}
		self::$built[ $key ] = array(
			'~' . $left . '(?<hit>' . $body . ')' . $right . '|' . self::ENTITY . '~' . $flags,
			'~' . $body . '~' . $flags,
		);
		return self::$built[ $key ];
	}

	/**
	 * One character of the search, with the ways it can be written in a saved translation.
	 */
	private static function one_character( string $c, bool $case, bool $turkic, bool $signs ): string {
		switch ( $c ) {
			case ' ':
				return '(?:[\s\x{00A0}\x{202F}]|&nbsp;|&\#160;|&\#xa0;)++';
			case '&':
				return '(?:&amp;|&\#0?38;|&(?!\#?[a-zA-Z0-9]{2,31};))';
			case "'":
			case "\u{2019}":
				return '(?:[\'\x{2019}]|&\#0?39;|&\#8217;|&rsquo;|&apos;)';
			case '"':
				return '(?:"|&quot;|&\#0?34;)';
			case '<':
				return '(?:<|&lt;)';
			case '>':
				return '(?:>|&gt;)';
		}
		if ( $turkic && ! $case ) {
			// In Turkish «I» is the capital of «ı», and «İ» the capital of «i».
			if ( 'i' === $c || "\u{0130}" === $c ) {
				return '(?-i:[i\x{0130}])';
			}
			if ( 'I' === $c || "\u{0131}" === $c ) {
				return '(?-i:[I\x{0131}])';
			}
		}
		$q = preg_quote( $c, '~' );
		if ( class_exists( '\Normalizer' ) ) {
			$d = \Normalizer::normalize( $c, \Normalizer::FORM_D );
			if ( is_string( $d ) && $d !== $c ) {
				$q = '(?:' . $q . '|' . preg_quote( $d, '~' ) . ')'; // the same letter written as letter + accent
			}
		}
		if ( $signs && preg_match( '/^\p{Arabic}$/u', $c ) && preg_match( '/^\p{L}$/u', $c ) ) {
			$q .= '[' . self::ARABIC_SIGNS . ']*+';
		}
		return $q;
	}

	/**
	 * «hotel» → «albergo» also turns «Hotel» into «Albergo» and «HOTEL» into «ALBERGO»; only when both were typed in
	 * small letters and capitals do not count. «iphone» → «iPhone» is written as typed, always.
	 */
	public static function like_the_match( string $match, array $rule, string $put, string $lang ): string {
		if ( $rule['case'] || '' === $put || ! function_exists( 'mb_strtoupper' ) ) {
			return $put;
		}
		$low = static function ( string $s ): bool {
			return mb_strtolower( $s, 'UTF-8' ) === $s;
		};
		if ( ! $low( $rule['find'] ) || ! $low( $put ) || $low( $match ) ) {
			return $put;
		}
		$up = static function ( string $s ) use ( $lang ): string {
			return mb_strtoupper( in_array( strtolower( substr( $lang, 0, 2 ) ), array( 'tr', 'az' ), true ) ? str_replace( 'i', "\u{0130}", $s ) : $s, 'UTF-8' );
		};
		if ( mb_strtoupper( $match, 'UTF-8' ) === $match && preg_match_all( '/\p{L}/u', $match ) > 1 && false === strpos( $put, '&' ) ) {
			return $up( $put );
		}
		if ( preg_match( '/^\p{Lu}/u', $match ) && preg_match( '/^\p{Ll}/u', $put, $f ) ) {
			return $up( $f[0] ) . substr( $put, strlen( $f[0] ) );
		}
		return $put;
	}

	/* ------------------------------------------------------------------------------ what is never touched */

	/**
	 * The closed boxes of a text: kind, content, position.
	 *
	 * @return array<int,array{0:string,1:string,2:int}>|null Null when the text cannot be read.
	 */
	public static function boxes( string $text ): ?array {
		// Every piece is bounded: a sentence comes from the page, and one made of ten thousand «{» must not stop the site.
		static $re = '', $codes = '';
		if ( '' === $re ) {
			$url = '[^\s<>"\'`]';
			$hard = '(?<comment><!--.*?(?:-->|$))'
				. '|(?<block><(?i:script|style|textarea)\b.*?(?:</(?i:script|style|textarea)\s*>|$))'
				. '|(?<template><%.{0,300}?%>|<\?.{0,300}?\?>|<\#.{0,300}?\#>)'
				. '|(?<mark></?\d{1,3}/?>)'
				. '|(?<tag></?[a-zA-Z](?:"[^"]*"|\'[^\']*\'|[^\'"<>])*+>|</?[a-zA-Z][^<>]*+>)'
				. '|(?<open><[a-zA-Z/!][^<>]*+$)'
				. '|(?<brace>\$?\{(?:[^{}]++|\{(?:[^{}]++|\{[^{}]*+\})*+\})*+\})'
				. '|(?<shortcode>\[/[a-zA-Z][\w-]*+\]|\[[a-zA-Z][\w-]*+(?:\s[^\[\]]*?)?=[^\[\]]*+\]|\[[a-zA-Z][\w-]*+/\]|\[[a-z][a-z0-9]*+[_-][a-z0-9_-]++\])'
				. '|(?<percent>%%[a-zA-Z_][\w-]*+%%|%[a-zA-Z_][\w-]*+%)'
				. '|(?<printf>(?<!\d)%(?:\d++\$)?[-+0\#\']*+\d*+(?:\.\d++)?[bcdeEfFgGosuxX]|%(?:\d++\$)?[-+0\#\']*+\d*+(?:\.\d++)?[bcdeEfFgGosuxX](?!\p{L}))';
			$soft = '|(?<url>(?<![\p{L}\p{N}])(?i:[a-z][a-z0-9+.-]{1,20}://|mailto:|//(?=[a-z0-9-]+\.)|www\.)' . $url . '++|^(?i:tel|sms):\S++$)'
				. '|(?<mail>(?<![\p{L}\p{N}._%+-])[\p{L}\p{N}._%+-]++@[\p{L}\p{N}-]++(?:\.[\p{L}\p{N}-]++)++)'
				. '|(?<file>(?<![\p{L}\p{N}_%\~.-])[\p{L}\p{N}_%\~.-]{1,120}\.(?i:jpe?g|png|webp|gif|svg|avif|pdf|zip|mp[34]|webm|html|php)(?![\p{L}\p{N}]))'
				. '|(?<domain>(?<![\p{L}\p{N}.-])(?i:(?:[a-z0-9](?:[a-z0-9-]*+)\.)+(?:com|org|net|info|biz|eu|it|de|fr|es|pt|nl|be|ch|at|pl|gr|ru|ua|ro|cz|uk|us|ca|br|mx|ar|jp|cn|kr|in|au|tr|ir|ae|sa|io|co|app|dev|shop|store|online|site|travel|hotel|ai|me|tv))(?![\p{L}\p{N}])(?:[/?\#]' . $url . '*+)?)'
				. '|(?<path>(?<![\p{L}\p{N}/<])/(?:[\p{L}\p{N}_.%\~-]++/)++[\p{L}\p{N}_.%\~\#?=&-]*+)';
			$codes = '~(?=[<{$[%])(?:' . $hard . ')~su';
			$re    = '~' . $hard . $soft . '~su';
		}
		if ( false === strpbrk( $text, '<{[%/@.:' ) ) {
			return array();
		}
		// The addresses are looked for only where one can be: it is most of the time spent here.
		$one = 1 === preg_match( '~[@:]|\.[\p{L}\p{N}]|(?<![<\d])/(?!>)~u', $text );
		$r   = preg_match_all( $one ? $re : $codes, $text, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		if ( false === $r ) {
			return null;
		}
		$out = array();
		foreach ( $all as $m ) {
			$kind = '';
			foreach ( $m as $name => $g ) {
				if ( is_string( $name ) && $g[1] >= 0 && '' !== $g[0] ) {
					$kind = $name;
					break;
				}
			}
			$out[] = array( $kind, $m[0][0], (int) $m[0][1] );
		}
		return $out;
	}

	/**
	 * A tag that does not break the word around it: a numbered mark with something in it, a link, a bold.
	 */
	private static function weighs_nothing( array $b ): bool {
		if ( 'comment' === $b[0] ) {
			return true;
		}
		if ( 'mark' === $b[0] ) {
			return '/>' !== substr( $b[1], -2 ); // <2/> is a line break or a picture
		}
		return 'tag' === $b[0] && preg_match( '~^</?([a-zA-Z][a-zA-Z0-9-]*)~', $b[1], $m ) && in_array( strtolower( $m[1] ), InlineText::INLINE, true );
	}

	/**
	 * The person is looking for an address, and this is that address, whole («info@old.example»).
	 */
	private static function is_the_address( string $box, array $rule ): bool {
		$box = rtrim( $box, '.,;:!?)' );
		return $rule['case'] ? $box === $rule['find'] : 0 === strcasecmp( $box, $rule['find'] );
	}

	/**
	 * After the replacement every tag, mark, placeholder and shortcode is still there, in the same order and with nothing
	 * new, and every address too. A bare «%» is not brought into a sentence that goes through sprintf().
	 */
	private static function boxes_kept( array $old, string $new, string $text, string $source, array $rule ): bool {
		$now = self::boxes( $new );
		if ( null === $now ) {
			return false;
		}
		$hard = static function ( array $list ): array {
			$out = array();
			foreach ( $list as $b ) {
				if ( in_array( $b[0], self::HARD, true ) ) {
					$out[] = $b[1];
				}
			}
			return $out;
		};
		if ( $hard( $old ) !== $hard( $now ) ) {
			return false;
		}
		$left = array();
		foreach ( $now as $b ) {
			$left[ $b[1] ] = ( $left[ $b[1] ] ?? 0 ) + 1;
		}
		foreach ( $old as $b ) {
			if ( in_array( $b[0], self::HARD, true ) || self::is_the_address( $b[1], $rule ) ) {
				continue;
			}
			if ( empty( $left[ $b[1] ] ) ) {
				return false;
			}
			--$left[ $b[1] ];
		}
		$printf = '/%(?:\d+\$)?[-+0#\']*\d*(?:\.\d+)?[bcdeEfFgGosuxX]/';
		if ( substr_count( $text, '%' ) !== substr_count( $new, '%' ) && ( preg_match( $printf, $source ) || preg_match( $printf, $text ) ) ) {
			return false;
		}
		return true;
	}
}
