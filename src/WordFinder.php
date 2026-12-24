<?php
/**
 * Finds the words of the explanations inside a text, in any language.
 *
 * Two ways of reading, by language:
 *  - words with spaces between them (most languages, Arabic and Korean included): the text is read word by word and
 *    each word is looked up in a table, so 500 entries cost as much as 5;
 *  - no spaces (Japanese, Chinese, Thai, Lao, Khmer, Burmese): the text is read character by character.
 * In both the longest form wins, only whole words count, and capitals do not matter — except for abbreviations
 * written in capitals: «IT» is not «it».
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the table and searches with it.
 */
final class WordFinder {

	/**
	 * Languages written without spaces.
	 */
	const NO_SPACES = array( 'ja', 'zh', 'yue', 'wuu', 'th', 'lo', 'km', 'my', 'bo' );

	/**
	 * What follows a noun in Korean without a space.
	 */
	const JOSA = '은|는|이|가|을|를|의|에|에서|에게|에는|에도|에서는|으로|로|으로는|로는|와|과|도|만|까지|부터|이나|나|이란|란|이라는|라는|이라고|라고|이며|이고|입니다|이다|인|처럼|보다|마다|조차';

	/**
	 * Words already folded in this request: a page repeats the same few hundred.
	 *
	 * @var array<string,string>
	 */
	private static $memo = array();

	/**
	 * Is this language read character by character?
	 */
	public static function by_character( string $lang ): bool {
		return in_array( explode( '-', strtolower( $lang ) )[0], self::NO_SPACES, true );
	}

	/**
	 * The same text whichever capitals, apostrophe, hyphen and space it is written with. Accents count.
	 */
	public static function fold( string $text, string $lang = '' ): string {
		if ( class_exists( '\\Normalizer', false ) && preg_match( '/\p{M}/u', $text ) ) {
			$n    = \Normalizer::normalize( $text, \Normalizer::FORM_C );
			$text = is_string( $n ) ? $n : $text;
		}
		$text = str_replace(
			array( "\u{2019}", "\u{2018}", "\u{02BC}", "\u{2010}", "\u{2011}", "\u{00A0}", "\u{202F}", "\u{00AD}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}" ),
			array( "'", "'", "'", '-', '-', ' ', ' ', '', '', '', '', '' ),
			$text
		);
		$base = explode( '-', $lang )[0];
		if ( 'tr' === $base || 'az' === $base ) {
			$text = str_replace( array( 'I', 'İ' ), array( 'ı', 'i' ), $text );
		}
		if ( function_exists( 'mb_convert_case' ) && defined( 'MB_CASE_FOLD' ) ) {
			$text = str_replace( "i\u{0307}", 'i', mb_convert_case( $text, MB_CASE_FOLD, 'UTF-8' ) );
		} else {
			$text = strtr( $text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * One word as it is compared.
	 */
	private static function key( string $word, string $base ): string {
		$k = $base . $word;
		if ( isset( self::$memo[ $k ] ) ) {
			return self::$memo[ $k ];
		}
		$w = preg_match( '/^[a-z0-9]+$/', $word ) ? $word : self::fold( $word, $base );
		if ( in_array( $base, array( 'ar', 'fa', 'ur', 'ps', 'sd', 'ug', 'ckb' ), true ) ) {
			// Vowel signs and the long stroke are optional in writing; the alef with a hamza is often written without.
			$w = (string) preg_replace( '/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $w );
			$w = str_replace( array( 'أ', 'إ', 'آ', 'ٱ' ), 'ا', $w );
			if ( 'ar' === $base ) {
				// The article is written joined to the word: «الفائدة» is «فائدة», «بالفائدة» too.
				$w = (string) preg_replace( '/^(?:[وفبك]?ال|لل)(?=.{3,})/u', '', $w );
			}
		}
		if ( count( self::$memo ) > 20000 ) {
			self::$memo = array();
		}
		self::$memo[ $k ] = $w;
		return $w;
	}

	/**
	 * The pieces of a text: words and single signs, each with its place and whether a space comes before it.
	 *
	 * @return array<int,array{0:string,1:int,2:bool}>
	 */
	private static function pieces( string $text ): array {
		if ( ! preg_match_all( '/[\p{L}\p{M}\p{N}\x{200C}\x{200D}\x{00AD}]+|[^\s\p{L}\p{M}\p{N}\x{200C}\x{200D}\x{00AD}\x{00A0}\x{202F}]/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$out = array();
		$end = 0;
		foreach ( $m[0] as $p ) {
			$out[] = array( $p[0], $p[1], $p[1] > $end );
			$end   = $p[1] + strlen( $p[0] );
		}
		return $out;
	}

	/**
	 * An abbreviation in capitals («VAT», «B2B»): it only matches written like that.
	 */
	private static function is_capitals( string $form ): bool {
		return preg_match( '/^[^\p{Ll}\p{Lo}\p{Lt}]+$/u', $form ) && preg_match_all( '/\p{Lu}/u', $form ) >= 2 && ! preg_match( '/\s/u', $form );
	}

	/**
	 * A single character as it is compared in the languages without spaces.
	 */
	private static function char( string $c ): string {
		if ( 1 === strlen( $c ) ) {
			return strtolower( $c );
		}
		if ( 3 === strlen( $c ) && $c >= "\u{FF01}" && $c <= "\u{FF5E}" ) {
			// Full-width Latin letters and digits, common in Japanese.
			$code = ( ( ord( $c[0] ) & 0x0F ) << 12 ) | ( ( ord( $c[1] ) & 0x3F ) << 6 ) | ( ord( $c[2] ) & 0x3F );
			return strtolower( chr( $code - 0xFEE0 ) );
		}
		return "\u{3000}" === $c || "\u{00A0}" === $c ? ' ' : $c;
	}

	/**
	 * The table for one language.
	 *
	 * @param array<string,array> $items Entries by id: word and forms are used.
	 * @param string              $lang  Language code.
	 * @return array<string,mixed>
	 */
	public static function build( array $items, string $lang ): array {
		$lang  = strtolower( $lang );
		$base  = explode( '-', $lang )[0];
		$chars = self::by_character( $lang );
		$table = array();
		$seen  = array();
		foreach ( $items as $id => $e ) {
			foreach ( array_merge( array( $e['word'] ?? '' ), (array) ( $e['forms'] ?? array() ) ) as $form ) {
				$form = trim( (string) $form );
				if ( '' === $form ) {
					continue;
				}
				if ( $chars ) {
					$list = array_map( array( __CLASS__, 'char' ), (array) preg_split( '//u', $form, -1, PREG_SPLIT_NO_EMPTY ) );
					$same = implode( '', $list );
					if ( ! $list || isset( $seen[ $same ] ) ) {
						continue; // the first entry with a form keeps it
					}
					$seen[ $same ]          = true;
					$table[ $list[0] ][]    = array( (string) $id, count( $list ), $same );
					continue;
				}
				$pieces = self::pieces( $form );
				if ( ! $pieces ) {
					continue;
				}
				$caps = self::is_capitals( $form );
				$keys = array();
				foreach ( $pieces as $i => $p ) {
					$keys[] = ( $i && $p[2] ? ' ' : '' ) . self::key( $p[0], $base );
				}
				$same = implode( "\n", $keys ) . ( $caps ? "\n" . $form : '' );
				if ( isset( $seen[ $same ] ) ) {
					continue;
				}
				$seen[ $same ]        = true;
				$table[ $keys[0] ][]  = array( (string) $id, count( $keys ), $keys, $caps ? array_column( $pieces, 0 ) : array(), strlen( $form ), false !== strpos( $form, '.' ) );
			}
		}
		foreach ( $table as $k => $list ) {
			usort(
				$list,
				static function ( $a, $b ) {
					return $b[1] <=> $a[1] ? $b[1] <=> $a[1] : ( ( $b[4] ?? 0 ) <=> ( $a[4] ?? 0 ) );
				}
			);
			// Without spaces a search starts at every character: the forms go by their size in bytes, the longest first, so
			// a character that starts hundreds of words costs a few lookups and not hundreds of comparisons.
			if ( $chars ) {
				$sizes = array();
				foreach ( $list as $f ) {
					$sizes[ strlen( $f[2] ) ][ $f[2] ] = $f;
				}
				krsort( $sizes );
				$list = $sizes;
			}
			$table[ $k ] = $list;
		}
		return array(
			'lang'  => $lang,
			'chars' => $chars,
			// Is there a form that starts with a sign («.NET»)?
			'signs' => ! $chars && (bool) preg_grep( '/^[^\p{L}\p{M}\p{N}]/u', array_map( 'strval', array_keys( $table ) ) ),
			// The first character of every form: only there a search starts.
			'first' => $chars ? implode( '', array_map( static function ( $c ) { return preg_quote( (string) $c, '/' ); }, array_keys( $table ) ) ) : '',
			'table' => $table,
		);
	}

	/**
	 * The words found in a text, from left to right: place, length in bytes and entry id. Also those the caller will
	 * not show (already explained above): a longer expression keeps a shorter one inside it from being marked.
	 *
	 * @param string              $text   Plain text, valid UTF-8.
	 * @param array<string,mixed> $finder From build().
	 * @return array<int,array{0:int,1:int,2:string}>
	 */
	public static function find( string $text, array $finder ): array {
		if ( empty( $finder['table'] ) || '' === trim( $text ) ) {
			return array();
		}
		return $finder['chars'] ? self::find_chars( $text, $finder ) : self::find_words( $text, $finder );
	}

	/**
	 * @param array<string,mixed> $finder From build().
	 * @return array<int,array{0:int,1:int,2:string}>
	 */
	private static function find_words( string $text, array $finder ): array {
		$base  = explode( '-', $finder['lang'] )[0];
		$table = $finder['table'];
		if ( 'ko' !== $base && empty( $finder['signs'] ) && ! self::any( $text, $table, $base ) ) {
			return array();
		}
		$p     = self::pieces( $text );
		$n     = count( $p );
		$out   = array();
		$urls  = null;
		for ( $i = 0; $i < $n; $i++ ) {
			$key   = self::key( $p[ $i ][0], $base );
			$cands = $table[ $key ] ?? array();
			$cut   = array();
			if ( 'ko' === $base ) {
				// «보증금을» is «보증금» with its particle: every possible stem.
				$whole = $p[ $i ][0];
				for ( $l = strlen( $whole ) - 3; $l >= 3; $l -= 3 ) {
					$stem = substr( $whole, 0, $l );
					if ( ! isset( $table[ $stem ] ) || ! preg_match( '/^(?:' . self::JOSA . ')$/u', substr( $whole, $l ) ) ) {
						continue;
					}
					foreach ( $table[ $stem ] as $c ) {
						if ( 1 === $c[1] ) {
							$cands[] = $c;
							$cut[ count( $cands ) - 1 ] = $l;
						}
					}
				}
			}
			foreach ( $cands as $ci => $c ) {
				$len = $c[1];
				if ( $i + $len > $n ) {
					continue;
				}
				$ok   = true;
				$last = 0;
				for ( $j = 1; $j < $len; $j++ ) {
					$q    = $p[ $i + $j ];
					$want = $c[2][ $j ];
					$have = ( $q[2] ? ' ' : '' ) . self::key( $q[0], $base );
					if ( $have === $want ) {
						continue;
					}
					if ( 'ko' === $base && $j === $len - 1 && 0 === strpos( $have, $want ) && preg_match( '/^(?:' . self::JOSA . ')$/u', substr( $have, strlen( $want ) ) ) ) {
						$last = strlen( trim( $want ) );
						continue;
					}
					$ok = false;
					break;
				}
				if ( ! $ok ) {
					continue;
				}
				if ( $c[3] ) {
					foreach ( $c[3] as $j => $raw ) {
						if ( str_replace( "\u{00AD}", '', $p[ $i + $j ][0] ) !== $raw ) {
							$ok = false;
							break;
						}
					}
					if ( ! $ok ) {
						continue;
					}
				}
				$e = $i + $len - 1;
				// Part of something longer: «e-mail» is not «mail», «net_price» is not «price».
				if ( $i > 0 && ! $p[ $i ][2] && in_array( $p[ $i - 1 ][0], array( '-', "\u{2010}", "\u{2011}", '_', '@', '#', '&' ), true ) && $i > 1 && ! $p[ $i - 1 ][2] ) {
					continue;
				}
				if ( $e + 1 < $n && ! $p[ $e + 1 ][2] ) {
					$next = $p[ $e + 1 ][0];
					if ( '_' === $next || '@' === $next ) {
						continue;
					}
					if ( ! $c[3] && in_array( $next, array( '-', "\u{2010}", "\u{2011}" ), true ) && $e + 2 < $n && ! $p[ $e + 2 ][2] && preg_match( '/^[\p{L}\p{N}]/u', $p[ $e + 2 ][0] ) ) {
						continue;
					}
				}
				$from = $p[ $i ][1];
				if ( isset( $cut[ $ci ] ) ) {
					$to = $from + $cut[ $ci ];
				} else {
					$to = $p[ $e ][1] + ( $last ? $last : strlen( $p[ $e ][0] ) );
				}
				if ( empty( $c[5] ) ) {
					if ( null === $urls ) {
						$urls = self::addresses( $text );
					}
					foreach ( $urls as $u ) {
						if ( $from < $u[1] && $to > $u[0] ) {
							continue 2;
						}
					}
				}
				$out[] = array( $from, $to - $from, $c[0] );
				$i     = $e;
				break;
			}
		}
		return $out;
	}

	/**
	 * Does any word of the text start a form? Most sentences of a page end here, before anything is measured.
	 *
	 * @param array<string,array> $table Table.
	 */
	private static function any( string $text, array $table, string $base ): bool {
		if ( ! preg_match_all( '/[\p{L}\p{M}\p{N}\x{200C}\x{200D}\x{00AD}]+/u', $text, $m ) ) {
			return false;
		}
		foreach ( $m[0] as $w ) {
			if ( isset( $table[ self::$memo[ $base . $w ] ?? self::key( $w, $base ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Web and e-mail addresses written in the text: nothing is marked inside them.
	 *
	 * @return array<int,array{0:int,1:int}>
	 */
	private static function addresses( string $text ): array {
		if ( false === strpos( $text, '.' ) || ! preg_match_all( '~(?:https?://|www\.)[^\s<>]+|[^\s<>@]+@[^\s<>@]+\.[^\s<>@]+|[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)*\.[\p{L}]{2,}(?:/[^\s<>]*)?~u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $u ) {
			$out[] = array( $u[1], $u[1] + strlen( $u[0] ) );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $finder From build().
	 * @return array<int,array{0:int,1:int,2:string}>
	 */
	private static function find_chars( string $text, array $finder ): array {
		$table = $finder['table'];
		$base  = explode( '-', $finder['lang'] )[0];
		// Capitals and full-width letters are written another way in the table: compared on a copy, with the places
		// of the original when the copy is shorter.
		$low = strtr( $text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
		$at  = null;
		if ( preg_match( '/[\x{FF01}-\x{FF5E}\x{3000}\x{00A0}]/u', $text ) ) {
			$low = '';
			$at  = array();
			$pos = 0;
			foreach ( (array) preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
				$at[ strlen( $low ) ] = $pos;
				$low                 .= self::char( $ch );
				$pos                 += strlen( $ch );
			}
			$at[ strlen( $low ) ] = $pos;
		}
		if ( ! preg_match_all( '/[' . $finder['first'] . ']/u', $low, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$size   = strlen( $low );
		$out    = array();
		$urls   = null;
		$breaks = null;
		$free   = 0; // up to here the text is already taken by a longer word
		foreach ( $m[0] as $hit ) {
			$i = $hit[1];
			if ( $i < $free ) {
				continue;
			}
			foreach ( $table[ $hit[0] ] ?? array() as $bytes => $forms ) {
				$end = $i + $bytes;
				$f   = $end > $size ? null : ( $forms[ substr( $low, $i, $bytes ) ] ?? null );
				if ( null === $f ) {
					continue;
				}
				$after = $end < $size ? substr( $low, $end, ord( $low[ $end ] ) < 0x80 ? 1 : ( ord( $low[ $end ] ) < 0xE0 ? 2 : ( ord( $low[ $end ] ) < 0xF0 ? 3 : 4 ) ) ) : '';
				$before = '';
				if ( $i > 0 ) {
					$k = $i - 1;
					while ( $k > 0 && 0x80 === ( ord( $low[ $k ] ) & 0xC0 ) ) {
						--$k;
					}
					$before = substr( $low, $k, $i - $k );
				}
				preg_match( '/.$/us', $f[2], $last );
				if ( ! self::edges_ok( $before, $hit[0], $last[0], $after, $f[1] ) ) {
					continue;
				}
				if ( $f[1] <= 4 && in_array( $base, array( 'th', 'lo', 'km', 'my' ), true ) ) {
					if ( null === $breaks ) {
						$breaks = self::word_breaks( $low, $base );
					}
					if ( $breaks && ( ! isset( $breaks[ $i ] ) || ! isset( $breaks[ $end ] ) ) ) {
						continue;
					}
				}
				if ( null === $urls ) {
					$urls = self::addresses_ascii( $low );
				}
				foreach ( $urls as $u ) {
					if ( $i < $u[1] && $end > $u[0] ) {
						continue 2;
					}
				}
				$out[] = null === $at ? array( $i, $end - $i, $f[0] ) : array( $at[ $i ], $at[ $end ] - $at[ $i ], $f[0] );
				$free  = $end;
				break;
			}
		}
		return $out;
	}

	/**
	 * Where a word may start and end in a script without spaces: never in the middle of a Latin word, of a run of
	 * katakana or of a Thai syllable; a single Chinese character only when it stands alone.
	 */
	private static function edges_ok( string $before, string $first, string $last, string $after, int $len ): bool {
		foreach ( array( array( $before, $first ), array( $last, $after ) ) as $pair ) {
			if ( '' === $pair[0] || '' === $pair[1] ) {
				continue;
			}
			$both = $pair[0] . $pair[1];
			if ( preg_match( '/^[\p{Latin}\p{Cyrillic}\p{Greek}\p{Nd}]{2}$/u', $both ) || preg_match( '/^[\p{Katakana}ー]{2}$/u', $both ) ) {
				return false;
			}
			if ( 1 === $len && preg_match( '/^\p{Han}{2}$/u', $both ) ) {
				return false;
			}
		}
		if ( '' !== $after && preg_match( '/^[\p{M}\x{0E30}-\x{0E33}\x{0E45}\x{0EB0}-\x{0EB3}]/u', $after ) ) {
			return false;
		}
		return '' === $before || ! preg_match( '/^[\x{0E40}-\x{0E44}\x{0EC0}-\x{0EC4}]/u', $before );
	}

	/**
	 * Word limits of a Thai, Lao, Khmer or Burmese text, by byte (empty without the intl extension).
	 *
	 * @return array<int,true>
	 */
	private static function word_breaks( string $text, string $base ): array {
		if ( ! class_exists( '\\IntlBreakIterator', false ) ) {
			return array();
		}
		$it = \IntlBreakIterator::createWordInstance( $base );
		if ( ! $it || ! $it->setText( $text ) ) {
			return array();
		}
		$out = array();
		foreach ( $it as $b ) {
			$out[ (int) $b ] = true;
		}
		return $out;
	}

	/**
	 * Addresses in a text without spaces: Latin characters only, or the address would swallow the sentence.
	 *
	 * @return array<int,array{0:int,1:int}>
	 */
	private static function addresses_ascii( string $text ): array {
		if ( false === strpos( $text, '.' ) || ! preg_match_all( '~(?:https?://|www\.)[!-\~]+|[!-\~]+@[!-\~]+\.[!-\~]+|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?:/[!-\~]*)?~i', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $u ) {
			$out[] = array( $u[1], $u[1] + strlen( $u[0] ) );
		}
		return $out;
	}
}
