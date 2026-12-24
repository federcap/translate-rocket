<?php
/**
 * Makes a QR code (ISO/IEC 18004): text in, black and white squares out.
 *
 * Written for TranslateRocket, no library and no outside service: the code is made on this site. Every size (1-40)
 * and every error-correction level, bytes only, because an address is bytes. The two tables below are the numbers
 * of the standard.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Qr;

defined( 'ABSPATH' ) || exit;

/**
 * The encoder.
 */
final class Encoder {

	/** Levels, from the lightest to the strongest: about 7, 15, 25 and 30% of the code can be missing. */
	const LEVELS = array( 'L', 'M', 'Q', 'H' );

	/** Two bits that name the level inside the code. */
	const LEVEL_BITS = array( 'L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2 );

	/** Correction bytes of each block, by level and size 1-40. */
	const CORRECTION = array(
		'L' => array( 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30 ),
		'M' => array( 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28 ),
		'Q' => array( 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30 ),
		'H' => array( 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30 ),
	);

	/** Blocks the text is split into, by level and size 1-40. */
	const BLOCKS = array(
		'L' => array( 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25 ),
		'M' => array( 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49 ),
		'Q' => array( 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68 ),
		'H' => array( 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81 ),
	);

	/**
	 * Make a code. The level asked for is the least: when a stronger one fits in the same size it is used, for free.
	 *
	 * @param string $text  Bytes to write.
	 * @param string $level L, M, Q or H.
	 * @return array{size:int,rows:string[],version:int,level:string,mask:int}|null Null when the text is too long.
	 */
	public static function make( string $text, string $level = 'M' ): ?array {
		$level = in_array( $level, self::LEVELS, true ) ? $level : 'M';
		$len   = strlen( $text );
		$v     = 0;
		for ( $i = 1; $i <= 40; $i++ ) {
			if ( self::room( $i, $level ) >= $len ) {
				$v = $i;
				break;
			}
		}
		if ( ! $v || 0 === $len ) {
			return null;
		}
		foreach ( self::LEVELS as $l ) {
			if ( array_search( $l, self::LEVELS, true ) > array_search( $level, self::LEVELS, true ) && self::room( $v, $l ) >= $len ) {
				$level = $l;
			}
		}
		$words = self::words( $text, $v, $level );
		$best  = null;
		$worst = PHP_INT_MAX;
		list( $grid, $fixed ) = self::base( $v );
		$path = self::path( $v, $fixed );
		foreach ( $path as $k => $xy ) {
			$grid[ $xy[1] ][ $xy[0] ] = isset( $words[ $k >> 3 ] ) ? ( $words[ $k >> 3 ] >> ( 7 - ( $k & 7 ) ) ) & 1 : 0;
		}
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$g = $grid;
			foreach ( $path as $xy ) {
				if ( self::flip( $mask, $xy[0], $xy[1] ) ) {
					$g[ $xy[1] ][ $xy[0] ] ^= 1;
				}
			}
			self::format( $g, $level, $mask );
			$rows = array_map( 'implode', $g );
			$p    = self::penalty( $rows );
			if ( $p < $worst ) {
				$worst = $p;
				$best  = array(
					'size'    => count( $rows ),
					'rows'    => $rows,
					'version' => $v,
					'level'   => $level,
					'mask'    => $mask,
				);
			}
		}
		return $best;
	}

	/** Bytes of text a code of this size and level can hold. */
	public static function room( int $v, string $level ): int {
		return self::data_words( $v, $level ) - ( $v < 10 ? 2 : 3 );
	}

	/** All the bytes of a code, correction included. */
	public static function all_words( int $v ): int {
		$bits = ( 16 * $v + 128 ) * $v + 64;
		if ( $v >= 2 ) {
			$a     = intdiv( $v, 7 ) + 2;
			$bits -= ( 25 * $a - 10 ) * $a - 55;
			$bits -= $v >= 7 ? 36 : 0;
		}
		return $bits >> 3;
	}

	/** The bytes left for the text and its header. */
	public static function data_words( int $v, string $level ): int {
		return self::all_words( $v ) - self::CORRECTION[ $level ][ $v - 1 ] * self::BLOCKS[ $level ][ $v - 1 ];
	}

	/**
	 * The blocks of a code: for each one, which bytes of the finished sequence are its own, in order.
	 *
	 * @return array<int,int[]>
	 */
	public static function blocks( int $v, string $level ): array {
		$n     = self::BLOCKS[ $level ][ $v - 1 ];
		$ecc   = self::CORRECTION[ $level ][ $v - 1 ];
		$all   = self::all_words( $v );
		$short = $n - $all % $n;            // blocks one byte shorter than the others, first in line
		$data  = intdiv( $all, $n ) - $ecc; // text bytes of a short block
		$out   = array_fill( 0, $n, array() );
		$at    = 0;
		for ( $i = 0; $i <= $data; $i++ ) {
			for ( $b = 0; $b < $n; $b++ ) {
				if ( $i < $data || $b >= $short ) {
					$out[ $b ][] = $at++;
				}
			}
		}
		for ( $i = 0; $i < $ecc; $i++ ) {
			for ( $b = 0; $b < $n; $b++ ) {
				$out[ $b ][] = $at++;
			}
		}
		return $out;
	}

	/**
	 * Header, text, filling and correction, in the order they are drawn.
	 *
	 * @return int[]
	 */
	private static function words( string $text, int $v, string $level ): array {
		$room = self::data_words( $v, $level );
		$bits = '0100' . str_pad( decbin( strlen( $text ) ), $v < 10 ? 8 : 16, '0', STR_PAD_LEFT );
		foreach ( unpack( 'C*', $text ) as $c ) {
			$bits .= str_pad( decbin( $c ), 8, '0', STR_PAD_LEFT );
		}
		$bits .= str_repeat( '0', min( 4, $room * 8 - strlen( $bits ) ) );
		$bits .= str_repeat( '0', ( 8 - strlen( $bits ) % 8 ) % 8 );
		$data  = array_map( 'bindec', str_split( $bits, 8 ) );
		for ( $pad = 0xEC; count( $data ) < $room; $pad ^= 0xEC ^ 0x11 ) {
			$data[] = $pad;
		}
		$ecc = self::CORRECTION[ $level ][ $v - 1 ];
		$gen = self::generator( $ecc );
		$out = array();
		$at  = 0;
		foreach ( self::blocks( $v, $level ) as $places ) {
			$own   = array_slice( $data, $at, count( $places ) - $ecc );
			$at   += count( $own );
			$whole = array_merge( $own, self::remainder( $own, $gen ) );
			foreach ( $places as $k => $place ) {
				$out[ $place ] = $whole[ $k ];
			}
		}
		ksort( $out );
		return $out;
	}

	/** Multiply two bytes in the field of the standard (polynomial 0x11D). */
	public static function mul( int $a, int $b ): int {
		static $exp = null, $log = null;
		if ( null === $exp ) {
			$x = 1;
			for ( $i = 0; $i < 255; $i++ ) {
				$exp[ $i ] = $x;
				$log[ $x ] = $i;
				$x       <<= 1;
				$x        ^= $x > 255 ? 0x11D : 0;
			}
		}
		return $a && $b ? $exp[ ( $log[ $a ] + $log[ $b ] ) % 255 ] : 0;
	}

	/** @return int[] */
	private static function generator( int $degree ): array {
		$out                  = array_fill( 0, $degree, 0 );
		$out[ $degree - 1 ] = 1;
		$root                 = 1;
		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $j = 0; $j < $degree; $j++ ) {
				$out[ $j ] = self::mul( $out[ $j ], $root ) ^ ( $out[ $j + 1 ] ?? 0 );
			}
			$root = self::mul( $root, 2 );
		}
		return $out;
	}

	/**
	 * @param int[] $data Bytes.
	 * @param int[] $gen  Generator.
	 * @return int[]
	 */
	private static function remainder( array $data, array $gen ): array {
		$out = array_fill( 0, count( $gen ), 0 );
		foreach ( $data as $b ) {
			$f     = $b ^ array_shift( $out );
			$out[] = 0;
			foreach ( $gen as $i => $g ) {
				$out[ $i ] ^= self::mul( $g, $f );
			}
		}
		return $out;
	}

	/**
	 * Where the small alignment squares are, on each axis.
	 *
	 * @return int[]
	 */
	public static function alignment( int $v ): array {
		if ( 1 === $v ) {
			return array();
		}
		$n    = intdiv( $v, 7 ) + 2;
		$step = 32 === $v ? 26 : intdiv( $v * 4 + $n * 2 + 1, $n * 2 - 2 ) * 2;
		$out  = array( 6 );
		for ( $i = $n - 2; $i >= 0; $i-- ) {
			$out[] = $v * 4 + 10 - $i * $step;
		}
		return $out;
	}

	/**
	 * Everything that does not depend on the text, and which squares it takes.
	 *
	 * @return array{0:array<int,int[]>,1:array<int,bool[]>}
	 */
	public static function base( int $v ): array {
		$n     = $v * 4 + 17;
		$grid  = array_fill( 0, $n, array_fill( 0, $n, 0 ) );
		$fixed = array_fill( 0, $n, array_fill( 0, $n, false ) );
		$put   = static function ( int $x, int $y, int $dark ) use ( &$grid, &$fixed, $n ): void {
			if ( $x >= 0 && $y >= 0 && $x < $n && $y < $n ) {
				$grid[ $y ][ $x ]  = $dark;
				$fixed[ $y ][ $x ] = true;
			}
		};
		for ( $i = 0; $i < $n; $i++ ) {
			$put( 6, $i, 1 - $i % 2 );
			$put( $i, 6, 1 - $i % 2 );
		}
		foreach ( array( array( 3, 3 ), array( $n - 4, 3 ), array( 3, $n - 4 ) ) as $c ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$d = max( abs( $dx ), abs( $dy ) );
					$put( $c[0] + $dx, $c[1] + $dy, 2 !== $d && 4 !== $d ? 1 : 0 );
				}
			}
		}
		$al = self::alignment( $v );
		$z  = count( $al ) - 1;
		foreach ( $al as $i => $x ) {
			foreach ( $al as $j => $y ) {
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $z === $j ) || ( $z === $i && 0 === $j ) ) {
					continue; // the three big corners are there
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$put( $x + $dx, $y + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) ? 1 : 0 );
					}
				}
			}
		}
		foreach ( self::format_places( $n ) as $pair ) {
			$put( $pair[0][0], $pair[0][1], 0 );
			$put( $pair[1][0], $pair[1][1], 0 );
		}
		$put( 8, $n - 8, 1 );
		if ( $v >= 7 ) {
			$rem = $v;
			for ( $i = 0; $i < 12; $i++ ) {
				$rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
			}
			$bits = $v << 12 | $rem;
			for ( $i = 0; $i < 18; $i++ ) {
				$a = $n - 11 + $i % 3;
				$b = intdiv( $i, 3 );
				$put( $a, $b, ( $bits >> $i ) & 1 );
				$put( $b, $a, ( $bits >> $i ) & 1 );
			}
		}
		return array( $grid, $fixed );
	}

	/**
	 * The squares left for the text, in the order it runs through them.
	 *
	 * @param array<int,bool[]> $fixed Squares taken.
	 * @return array<int,int[]> [x, y].
	 */
	public static function path( int $v, array $fixed ): array {
		$n   = $v * 4 + 17;
		$out = array();
		for ( $right = $n - 1; $right >= 1; $right -= 2 ) {
			$right = 6 === $right ? 5 : $right;
			$up    = 0 === ( ( $right + 1 ) & 2 );
			for ( $i = 0; $i < $n; $i++ ) {
				$y = $up ? $n - 1 - $i : $i;
				foreach ( array( $right, $right - 1 ) as $x ) {
					if ( ! $fixed[ $y ][ $x ] ) {
						$out[] = array( $x, $y );
					}
				}
			}
		}
		return $out;
	}

	/** Does this mask turn this square over? */
	public static function flip( int $mask, int $x, int $y ): bool {
		switch ( $mask ) {
			case 0:
				return 0 === ( $x + $y ) % 2;
			case 1:
				return 0 === $y % 2;
			case 2:
				return 0 === $x % 3;
			case 3:
				return 0 === ( $x + $y ) % 3;
			case 4:
				return 0 === ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2;
			case 5:
				return 0 === $x * $y % 2 + $x * $y % 3;
			case 6:
				return 0 === ( $x * $y % 2 + $x * $y % 3 ) % 2;
			default:
				return 0 === ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2;
		}
	}

	/** The fifteen bits that say level and mask. */
	public static function format_bits( string $level, int $mask ): int {
		$d   = self::LEVEL_BITS[ $level ] << 3 | $mask;
		$rem = $d;
		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 );
		}
		return ( $d << 10 | $rem ) ^ 0x5412;
	}

	/**
	 * The two places of each of those bits.
	 *
	 * @return array<int,array<int,int[]>>
	 */
	public static function format_places( int $n ): array {
		$out = array();
		for ( $i = 0; $i < 15; $i++ ) {
			$a     = $i < 6 ? array( 8, $i ) : ( 6 === $i ? array( 8, 7 ) : ( 7 === $i ? array( 8, 8 ) : ( 8 === $i ? array( 7, 8 ) : array( 14 - $i, 8 ) ) ) );
			$out[] = array( $a, $i < 8 ? array( $n - 1 - $i, 8 ) : array( 8, $n - 15 + $i ) );
		}
		return $out;
	}

	/**
	 * @param array<int,int[]> $g Squares.
	 */
	private static function format( array &$g, string $level, int $mask ): void {
		$bits = self::format_bits( $level, $mask );
		foreach ( self::format_places( count( $g ) ) as $i => $pair ) {
			foreach ( $pair as $xy ) {
				$g[ $xy[1] ][ $xy[0] ] = ( $bits >> $i ) & 1;
			}
		}
	}

	/**
	 * How hard this picture is to read, by the four rules of the standard. The easiest of the eight is kept.
	 *
	 * @param string[] $rows Rows of 0 and 1.
	 */
	private static function penalty( array $rows ): int {
		$n    = count( $rows );
		$cols = array();
		for ( $x = 0; $x < $n; $x++ ) {
			$c = '';
			for ( $y = 0; $y < $n; $y++ ) {
				$c .= $rows[ $y ][ $x ];
			}
			$cols[] = $c;
		}
		$p = 0;
		foreach ( array_merge( $rows, $cols ) as $line ) {
			preg_match_all( '/0{5,}|1{5,}/', $line, $m );
			foreach ( $m[0] as $run ) {
				$p += strlen( $run ) - 2;
			}
			$p += 40 * preg_match_all( '/(?=10111010000|00001011101)/', '0000' . $line . '0000' );
		}
		for ( $y = 1; $y < $n; $y++ ) {
			for ( $x = 1; $x < $n; $x++ ) {
				$c = $rows[ $y ][ $x ];
				if ( $rows[ $y ][ $x - 1 ] === $c && $rows[ $y - 1 ][ $x ] === $c && $rows[ $y - 1 ][ $x - 1 ] === $c ) {
					$p += 3;
				}
			}
		}
		$dark = substr_count( implode( '', $rows ), '1' );
		return $p + 10 * (int) floor( abs( $dark * 20 - $n * $n * 10 ) / ( $n * $n ) );
	}
}
