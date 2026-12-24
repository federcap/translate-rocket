<?php
/**
 * Reads a QR code back: no picture leaves TranslateRocket before it has been read.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Qr;

defined( 'ABSPATH' ) || exit;

/**
 * The reader of our own squares (not of photographs).
 */
final class Reader {

	/**
	 * The text inside a code, or null when anything in it is out of place.
	 *
	 * @param string[] $rows Rows of 0 and 1.
	 */
	public static function text( array $rows ): ?string {
		$n = count( $rows );
		$v = ( $n - 17 ) / 4;
		if ( $v < 1 || $v > 40 || (int) $v !== $v ) {
			return null;
		}
		$found = self::format( $rows );
		if ( null === $found ) {
			return null;
		}
		list( $level, $mask ) = $found;
		list( , $fixed )      = Encoder::base( $v );
		$words                = array();
		foreach ( Encoder::path( $v, $fixed ) as $k => $xy ) {
			$bit                = (int) $rows[ $xy[1] ][ $xy[0] ] ^ (int) Encoder::flip( $mask, $xy[0], $xy[1] );
			$words[ $k >> 3 ] = ( $words[ $k >> 3 ] ?? 0 ) << 1 | $bit;
		}
		$ecc  = Encoder::CORRECTION[ $level ][ $v - 1 ];
		$data = '';
		foreach ( Encoder::blocks( $v, $level ) as $places ) {
			$own = array();
			foreach ( $places as $p ) {
				$own[] = $words[ $p ];
			}
			// A block is whole when it is zero in every root of the generator.
			for ( $i = 0, $root = 1; $i < $ecc; $i++, $root = Encoder::mul( $root, 2 ) ) {
				$s = 0;
				foreach ( $own as $w ) {
					$s = Encoder::mul( $s, $root ) ^ $w;
				}
				if ( 0 !== $s ) {
					return null;
				}
			}
			foreach ( array_slice( $own, 0, count( $own ) - $ecc ) as $w ) {
				$data .= str_pad( decbin( $w ), 8, '0', STR_PAD_LEFT );
			}
		}
		$count = $v < 10 ? 8 : 16;
		if ( '0100' !== substr( $data, 0, 4 ) ) {
			return null;
		}
		$len = (int) bindec( substr( $data, 4, $count ) );
		$out = '';
		foreach ( $len ? str_split( substr( $data, 4 + $count, $len * 8 ), 8 ) : array() as $b ) {
			$out .= chr( (int) bindec( $b ) );
		}
		return strlen( $out ) === $len ? $out : null;
	}

	/**
	 * Level and mask, written twice: both must say the same.
	 *
	 * @param string[] $rows Rows.
	 * @return array{0:string,1:int}|null
	 */
	private static function format( array $rows ): ?array {
		$a = 0;
		$b = 0;
		foreach ( Encoder::format_places( count( $rows ) ) as $i => $pair ) {
			$a |= (int) $rows[ $pair[0][1] ][ $pair[0][0] ] << $i;
			$b |= (int) $rows[ $pair[1][1] ][ $pair[1][0] ] << $i;
		}
		foreach ( Encoder::LEVELS as $level ) {
			for ( $mask = 0; $mask < 8; $mask++ ) {
				if ( $a === $b && Encoder::format_bits( $level, $mask ) === $a ) {
					return array( $level, $mask );
				}
			}
		}
		return null;
	}

	/**
	 * What a picture in the middle takes away: of the errors the weakest block can repair, the share already used
	 * (1 = all of them). Every byte the picture touches is counted as lost.
	 *
	 * @param int    $v     Size 1-40.
	 * @param string $level Level.
	 * @param int    $side  Squares covered on each side, in the middle.
	 */
	public static function damage( int $v, string $level, int $side ): float {
		$n               = $v * 4 + 17;
		$from            = intdiv( $n - $side, 2 );
		$to              = $from + $side;
		list( , $fixed ) = Encoder::base( $v );
		$lost            = array();
		foreach ( Encoder::path( $v, $fixed ) as $k => $xy ) {
			if ( $xy[0] >= $from && $xy[0] < $to && $xy[1] >= $from && $xy[1] < $to ) {
				$lost[ $k >> 3 ] = true;
			}
		}
		$most = 0;
		foreach ( Encoder::blocks( $v, $level ) as $places ) {
			$most = max( $most, count( array_intersect_key( array_flip( $places ), $lost ) ) );
		}
		return $most / max( 1, intdiv( Encoder::CORRECTION[ $level ][ $v - 1 ], 2 ) );
	}
}
