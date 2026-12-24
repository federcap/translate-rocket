<?php
/**
 * Draws a QR code: SVG always, PNG when the server has GD and there are no words to write (the browser makes the others).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Qr;

defined( 'ABSPATH' ) || exit;

/**
 * One picture. Everything is measured in squares of the code, then written as SVG or painted with GD: the two come
 * from the same list of shapes, so they cannot differ.
 */
final class Picture {

	/** The share of the correction a logo may use. The rest is for dirt, folds and bad light. */
	const LOGO_MAX = 0.35; // 24/12/2026: up to here a code with a logo is read as often as one without (416 tries with OpenCV)

	const FONT = "'Noto Sans','Segoe UI','Helvetica Neue',Arial,'Noto Sans JP','Hiragino Sans','Yu Gothic','Noto Sans SC','Microsoft YaHei','Noto Sans Arabic',sans-serif";

	/** Letters of languages written without spaces: a line can end after any of them. */
	const NO_SPACES = '\x{0E00}-\x{0EFF}\x{1000}-\x{109F}\x{1780}-\x{17FF}\x{2E80}-\x{A4CF}\x{AC00}-\x{D7AF}\x{F900}-\x{FAFF}\x{FF00}-\x{FF60}';

	/** @var array<string,mixed> */
	private $o = array();

	/** @var array<string,mixed> From Encoder::make(). */
	private $code = array();

	/** @var array<int,array<int,mixed>> Shapes, in order. */
	private $ops = array();

	/** @var float */
	private $w = 0;

	/** @var float */
	private $h = 0;

	/** @var float[] Where the first square of the code is. */
	private $at = array( 0, 0 );

	/** @var int Squares left to the logo on each side, 0 for none. */
	private $hole = 0;

	/**
	 * @param string              $text  What the code says.
	 * @param array<string,mixed> $style From Style::clean().
	 */
	public static function make( string $text, array $style ): ?self {
		$code = Encoder::make( $text, (string) $style['level'] );
		if ( null === $code || Reader::text( $code['rows'] ) !== $text ) {
			return null; // never a code that has not been read back
		}
		$me       = new self();
		$me->o    = $style;
		$me->code = $code;
		$me->compose();
		return $me;
	}

	/** Width in squares. */
	public function width(): float {
		return $this->w;
	}

	/** Height in squares. */
	public function height(): float {
		return $this->h;
	}

	/** Are there words on it? GD has no letters for every alphabet: the browser makes that PNG. */
	public function has_words(): bool {
		return in_array( 'text', array_column( $this->ops, 0 ), true );
	}

	/**
	 * What the browser needs to look at the finished picture with its own eyes.
	 *
	 * @return array<string,mixed>
	 */
	public function plan(): array {
		return array(
			'rows'  => $this->code['rows'],
			'x'     => $this->at[0],
			'y'     => $this->at[1],
			'hole'  => $this->hole,
			'level' => $this->code['level'],
		);
	}

	/**
	 * What can go wrong with this picture once printed.
	 *
	 * @param float $cm Width it is printed at.
	 * @return array<int,string[]> [bad|warn, sentence].
	 */
	public function doubts( float $cm ): array {
		$out = array();
		$bg  = $this->o['background'];
		if ( ! $this->is_readable() ) {
			$out[] = array( 'bad', __( 'The colours are too close to each other: phones cannot read this code. Choose a darker colour, or a lighter background.', 'translate-rocket' ) );
		} elseif ( min( Style::contrast( $this->o['color'], $bg ), Style::contrast( $this->o['accent'], $bg ) ) < Style::CONTRAST_GOOD ) {
			$out[] = array( 'warn', __( 'Low contrast: some phones may struggle, above all in poor light. A darker colour is safer.', 'translate-rocket' ) );
		}
		if ( Style::light( $this->o['color'] ) > Style::light( $bg ) || Style::light( $this->o['accent'] ) > Style::light( $bg ) ) {
			$out[] = array( 'warn', __( 'Light code on a dark background: recent phones read it, older ones and many scanner apps do not. Dark on light is safer.', 'translate-rocket' ) );
		}
		if ( $this->o['margin'] < 4 ) {
			$out[] = array( 'warn', __( 'The empty margin is smaller than the standard asks (4 squares). It works only if what is printed around the code is plain and of the same colour as its background.', 'translate-rocket' ) );
		}
		if ( $cm * 10 / $this->w < 0.5 ) {
			/* translators: %s: a width in centimetres, e.g. 2.5. */
			$out[] = array( 'warn', sprintf( __( 'At this size the squares are very small. Print it at least %s cm wide.', 'translate-rocket' ), number_format_i18n( ceil( $this->w * 0.5 ) / 10, 1 ) ) );
		}
		return $out;
	}

	/** Enough contrast, and one side of it: a code half darker and half lighter than its background is nothing. */
	public function is_readable(): bool {
		$bg = Style::light( $this->o['background'] );
		return min( Style::contrast( $this->o['color'], $this->o['background'] ), Style::contrast( $this->o['accent'], $this->o['background'] ) ) >= Style::CONTRAST_MIN
			&& ( Style::light( $this->o['color'] ) < $bg ) === ( Style::light( $this->o['accent'] ) < $bg );
	}

	/** From how far away it can be read, in centimetres: about ten times the width of the code itself. */
	public function distance( float $cm ): int {
		return max( 5, (int) ( 5 * round( $cm * $this->code['size'] / $this->w * 2 ) ) );
	}

	/* ------------------------------------------------------------------ the shapes */

	private function compose(): void {
		$o   = $this->o;
		$box = $this->code['size'] + 2 * $o['margin'];
		switch ( $o['style'] ) {
			case 'frame':
				$this->frame( $box );
				break;
			case 'card':
				$this->card( $box );
				break;
			case 'languages':
				$this->languages( $box );
				break;
			default:
				$this->w = $box;
				$f       = $box * 0.075;
				$lines   = self::wrap( (string) $o['caption'], $f, $box * 0.92, 3 );
				$this->h = $box + ( $lines ? ceil( count( $lines ) * $f * 1.3 + $f * 0.7 ) : 0 );
				$this->rect( 0, 0, $this->w, $this->h, 0, $o['background'] );
				$this->code_at( 0, 0 );
				$this->lines( $lines, $this->w / 2, $box + $f * 0.1, $f, 600, $o['color'] );
		}
	}

	/** The words in a coloured band under the code. */
	private function frame( float $box ): void {
		$p       = max( 1, round( $box * 0.05 ) );
		$this->w = $box + 2 * $p;
		$f       = $box * 0.1;
		$lines   = self::wrap( (string) $this->o['caption'], $f, $box * 0.94, 2, true );
		$this->h = ceil( $box + 2 * $p + ( $lines ? count( $lines ) * $f * 1.25 + $f * 0.7 : 0 ) );
		$this->rect( 0, 0, $this->w, $this->h, $p * 1.6, $this->o['accent'] );
		$this->rect( $p, $p, $box, $box, $p, $this->o['background'] );
		$this->code_at( $p, $p );
		$this->lines( $lines, $this->w / 2, $box + $p + ( $this->h - $box - $p - count( $lines ) * $f * 1.25 ) / 2, $f, 700, Style::ink( $this->o['accent'] ), 1.25 );
	}

	/** Title, a few words, the code and the address: a small poster. */
	private function card( float $box ): void {
		$o       = $this->o;
		$bg      = $o['background'];
		$this->w = $box + 2 * round( $box * 0.22 ); // the code falls on whole squares
		$w       = $this->w;
		$in      = $w * 0.86;
		$soft    = Style::contrast( '#555b63', $bg ) >= 4.5 ? '#555b63' : Style::ink( $bg );
		$lively  = Style::contrast( $o['accent'], $bg ) >= 4.5 ? $o['accent'] : Style::ink( $bg );
		$y       = $w * 0.1;
		$this->rect( 0, 0, $w, 1, 0, $bg ); // the background of the whole card: its height is known at the end
		$this->rect( 0, 0, $w, round( $w * 0.03 ), 0, $o['accent'] );
		foreach ( array(
			array( $o['title'], $w * 0.068, 3, 700, Style::ink( $bg ), 1.22 ),
			array( $o['text'], $w * 0.04, 4, 400, $soft, 1.4 ),
		) as $t ) {
			$lines = self::wrap( (string) $t[0], $t[1], $in, $t[2], $t[3] >= 600 );
			if ( $lines ) {
				$this->lines( $lines, $w / 2, $y, $t[1], $t[3], $t[4], $t[5] );
				$y += count( $lines ) * $t[1] * $t[5] + $w * 0.02;
			}
		}
		$y = ceil( $y );
		$this->code_at( ( $w - $box ) / 2, $y );
		$y    += $box;
		$lines = self::wrap( (string) $o['caption'], $w * 0.05, $in, 2, true );
		$this->lines( $lines, $w / 2, $y, $w * 0.05, 700, $lively );
		$y    += count( $lines ) * $w * 0.05 * 1.3 + $w * 0.008;
		$f     = $w * 0.036;
		$long  = self::length( (string) $o['address'] ) * $f;
		$f    *= $long > $in ? $in / $long : 1;
		$this->text( (string) $o['address'], $w / 2, $y + $f, $f, 400, $soft, false );
		$this->h         = ceil( $y + $f + $w * 0.075 );
		$this->ops[0][4] = $this->h;
	}

	/** The code with the languages of the page under it. */
	private function languages( float $box ): void {
		$o       = $this->o;
		$p       = max( 1, round( $box * 0.04 ) );
		$this->w = $box + 2 * $p;
		$w       = $this->w;
		$bg      = $o['background'];
		$this->rect( 0, 0, $w, 1, 0, $bg );
		$this->code_at( $p, $p );
		$f     = $w * 0.082;
		$y     = $box + $p;
		$lines = self::wrap( (string) $o['caption'], $f, $w * 0.9, 2, true );
		$this->lines( $lines, $w / 2, $y, $f, 700, Style::contrast( $o['accent'], $bg ) >= 4.5 ? $o['accent'] : Style::ink( $bg ) );
		$y    += count( $lines ) * $f * 1.3 + $w * 0.03;
		$names = array_values( $o['names'] );
		if ( count( $names ) > 30 ) {
			$names = array_merge( array_slice( $names, 0, 29 ), array( '+' . ( count( $names ) - 29 ) ) );
		}
		$f    = $w * ( count( $names ) > 12 ? 0.04 : 0.05 );
		$gap  = $f * 0.5;
		$rows = array();
		$row  = array();
		$long = 0;
		foreach ( $names as $name ) {
			$one = min( $w * 0.9, self::length( $name ) * $f + $f * 1.5 );
			if ( $row && $long + $gap + $one > $w * 0.93 ) {
				$rows[] = array( $row, $long );
				$row    = array();
				$long   = 0;
			}
			$long += ( $row ? $gap : 0 ) + $one;
			$row[] = array( $name, $one );
		}
		if ( $row ) {
			$rows[] = array( $row, $long );
		}
		foreach ( $rows as $r ) {
			$x = ( $w - $r[1] ) / 2;
			foreach ( $o['rtl'] ? array_reverse( $r[0] ) : $r[0] as $one ) {
				$this->rect( $x, $y, $one[1], $f * 1.9, $f * 0.95, $o['accent'] );
				$this->text( $one[0], $x + $one[1] / 2, $y + $f * 1.32, $f, 600, Style::ink( $o['accent'] ), (bool) preg_match( '/[\x{0590}-\x{08FF}]/u', $one[0] ) );
				$x += $one[1] + $gap;
			}
			$y += $f * 1.9 + $gap;
		}
		$this->h         = ceil( $y + $w * 0.03 );
		$this->ops[0][4] = $this->h;
	}

	/** The code itself, with its margin. */
	private function code_at( float $x, float $y ): void {
		$o        = $this->o;
		$n        = $this->code['size'];
		$x       += $o['margin'];
		$y       += $o['margin'];
		$this->at = array( $x, $y );
		$rows     = $this->code['rows'];
		if ( $o['logo'] ) {
			$k = (int) floor( $n * 0.27 );
			$k = 0 === $k % 2 ? $k - 1 : $k; // odd, like the code: right in the middle
			while ( $k > 3 && Reader::damage( $this->code['version'], $this->code['level'], $k ) > self::LOGO_MAX ) {
				$k -= 2;
			}
			$this->hole = $k > 3 ? $k : 0;
		}
		// The three corners are drawn on their own, the middle is left to the logo.
		for ( $i = 0; $i < 7; $i++ ) {
			$rows[ $i ]          = '0000000' . substr( $rows[ $i ], 7, $n - 14 ) . '0000000';
			$rows[ $n - 1 - $i ] = '0000000' . substr( $rows[ $n - 1 - $i ], 7 );
		}
		$from = intdiv( $n - $this->hole, 2 );
		for ( $i = 0; $i < $this->hole; $i++ ) {
			$rows[ $from + $i ] = substr_replace( $rows[ $from + $i ], str_repeat( '0', $this->hole ), $from, $this->hole );
		}
		$this->ops[] = array( 'code', $x, $y, $rows, $o['module'], $o['color'] );
		// 24/12/2026: with rounder corners the square on the very corner turns light and readers miss the code (tried with OpenCV).
		$round       = array(
			'square'  => array( 0, 0, 0 ),
			'rounded' => array( 1, 0.6, 0.5 ),
			'circle'  => array( 1, 0.6, 1.5 ),
		);
		$r           = $round[ $o['eye'] ];
		foreach ( array( array( 0, 0 ), array( $n - 7, 0 ), array( 0, $n - 7 ) ) as $c ) {
			$this->rect( $x + $c[0], $y + $c[1], 7, 7, $r[0], $o['accent'] );
			$this->rect( $x + $c[0] + 1, $y + $c[1] + 1, 5, 5, $r[1], $o['background'] );
			$this->rect( $x + $c[0] + 2, $y + $c[1] + 2, 3, 3, $r[2], $o['accent'] );
		}
		if ( $this->hole ) {
			$side        = $this->hole - 0.8;
			$big         = max( $o['logo']['w'], $o['logo']['h'] );
			$lw          = $side * $o['logo']['w'] / $big;
			$lh          = $side * $o['logo']['h'] / $big;
			$this->ops[] = array( 'image', $x + ( $n - $lw ) / 2, $y + ( $n - $lh ) / 2, $lw, $lh, $o['logo'] );
		}
	}

	private function rect( float $x, float $y, float $w, float $h, float $r, string $color ): void {
		$this->ops[] = array( 'rect', $x, $y, $w, $h, $r, $color );
	}

	private function text( string $s, float $x, float $y, float $f, int $weight, string $color, bool $rtl ): void {
		if ( '' !== $s ) {
			$this->ops[] = array( 'text', $s, $x, $y, $f, $weight, $color, $rtl );
		}
	}

	/**
	 * @param string[] $lines Lines, centred.
	 */
	private function lines( array $lines, float $x, float $top, float $f, int $weight, string $color, float $step = 1.3 ): void {
		foreach ( $lines as $i => $s ) {
			$this->text( $s, $x, $top + $f + $i * $f * $step, $f, $weight, $color, (bool) $this->o['rtl'] );
		}
	}

	/**
	 * How long a text is, in heights of its letters. An estimate a little on the wide side: the fonts of the person who
	 * opens the file are not known.
	 */
	public static function length( string $s ): float {
		$n = 0.0;
		foreach ( (array) preg_split( '//u', $s, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
			if ( preg_match( '/^\p{M}|^[\x{200B}-\x{200F}]/u', $c ) ) {
				continue;
			}
			if ( preg_match( '/^[\x{1100}-\x{11FF}\x{2E80}-\x{A4CF}\x{AC00}-\x{D7AF}\x{F900}-\x{FAFF}\x{FF00}-\x{FF60}]/u', $c ) ) {
				$n += 1.02;
			} elseif ( preg_match( '/^[MW@%mw—…]/u', $c ) ) {
				$n += 0.9;
			} elseif ( preg_match( '/^\p{Lu}/u', $c ) ) {
				$n += 0.72;
			} else {
				$n += preg_match( '/^[\s.,;:\'|!ilIjtfr\/()-]/u', $c ) ? 0.36 : 0.6;
			}
		}
		return $n;
	}

	/**
	 * Lines no longer than this. Words are kept whole; in languages without spaces a line can end anywhere.
	 *
	 * @return string[]
	 */
	public static function wrap( string $s, float $f, float $room, int $max, bool $bold = false ): array {
		if ( '' === $s ) {
			return array();
		}
		$room /= $f * ( $bold ? 1.07 : 1 );
		preg_match_all( '/[' . self::NO_SPACES . ']\p{M}*[、。，．！？」』）]?\s*|[^\s' . self::NO_SPACES . ']+\s*/u', $s, $m );
		$bits = array();
		foreach ( $m[0] as $b ) { // a single word longer than a line (a German one, an address) is broken
			while ( self::length( trim( $b ) ) > $room ) {
				$cut = $b;
				while ( '' !== $cut && self::length( $cut ) > $room - 0.4 ) {
					$cut = (string) preg_replace( '/.$/us', '', $cut );
				}
				if ( '' === $cut ) {
					break;
				}
				$bits[] = $cut . '-';
				$b      = substr( $b, strlen( $cut ) );
			}
			$bits[] = $b;
		}
		$out  = array();
		$line = '';
		foreach ( $bits as $b ) {
			if ( '' !== $line && self::length( rtrim( $line . $b ) ) > $room ) {
				$out[] = trim( $line );
				$line  = '';
			}
			$line .= $b;
		}
		$out[] = trim( $line );
		if ( count( $out ) > $max ) {
			$out             = array_slice( $out, 0, $max );
			$out[ $max - 1 ] = rtrim( (string) preg_replace( '/[\s,;:.\-]*\S{0,2}$/u', '', $out[ $max - 1 ] ) ) . '…';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ SVG */

	/** A number as short as it can be written. */
	private static function n( float $v ): string {
		$s = number_format( $v, 3, '.', '' );
		$s = rtrim( rtrim( $s, '0' ), '.' );
		return '-0' === $s || '' === $s ? '0' : $s;
	}

	private static function x( string $s ): string {
		return htmlspecialchars( $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * @param string $width  Width as written in the file: «50mm», «220». '' for none.
	 * @param string $height Height, the same way.
	 * @param string $label  What it is, for whoever cannot see it.
	 */
	public function svg( string $width = '', string $height = '', string $label = '' ): string {
		$s = '<svg xmlns="http://www.w3.org/2000/svg" letter-spacing="0" word-spacing="0" text-rendering="auto" viewBox="0 0 ' . self::n( $this->w ) . ' ' . self::n( $this->h ) . '"'
			. ( '' !== $width ? ' width="' . self::x( $width ) . '"' : '' ) . ( '' !== $height ? ' height="' . self::x( $height ) . '"' : '' )
			. ( '' !== $label ? ' role="img" aria-label="' . self::x( $label ) . '"' : '' ) . '>';
		foreach ( $this->ops as $op ) {
			switch ( $op[0] ) {
				case 'rect':
					$s .= '<rect x="' . self::n( $op[1] ) . '" y="' . self::n( $op[2] ) . '" width="' . self::n( $op[3] ) . '" height="' . self::n( $op[4] ) . '"' . ( $op[5] > 0 ? ' rx="' . self::n( $op[5] ) . '"' : '' ) . ' fill="' . self::x( $op[6] ) . '"/>';
					break;
				case 'code':
					$s .= '<path transform="translate(' . self::n( $op[1] ) . ' ' . self::n( $op[2] ) . ')" fill="' . self::x( $op[5] ) . '"' . ( 'square' === $op[4] ? ' shape-rendering="crispEdges"' : '' ) . ' d="' . self::squares( $op[3], $op[4] ) . '"/>';
					break;
				case 'image':
					$s .= '<image x="' . self::n( $op[1] ) . '" y="' . self::n( $op[2] ) . '" width="' . self::n( $op[3] ) . '" height="' . self::n( $op[4] ) . '" href="data:' . self::x( $op[5]['mime'] ) . ';base64,' . base64_encode( (string) file_get_contents( $op[5]['file'] ) ) . '"/>'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions -- a picture of the media library, written inside the drawing so that the file is complete on its own.
					break;
				case 'text': // written 50 times bigger and scaled: browsers round the space between very small letters
					$s .= '<text transform="translate(' . self::n( $op[2] ) . ' ' . self::n( $op[3] ) . ') scale(.02)" font-family="' . self::x( self::FONT ) . '" font-size="' . self::n( $op[4] * 50 ) . '" font-weight="' . (int) $op[5] . '" fill="' . self::x( $op[6] ) . '" text-anchor="middle"' . ( $op[7] ? ' direction="rtl"' : '' ) . '>' . self::x( $op[1] ) . '</text>';
			}
		}
		return $s . '</svg>';
	}

	/**
	 * @param string[] $rows Rows.
	 */
	private static function squares( array $rows, string $shape ): string {
		$d = '';
		foreach ( $rows as $y => $row ) {
			preg_match_all( '/1+/', $row, $m, PREG_OFFSET_CAPTURE );
			foreach ( $m[0] as $run ) {
				$x = $run[1];
				$l = strlen( $run[0] );
				if ( 'dots' === $shape ) {
					for ( $i = 0; $i < $l; $i++ ) {
						$d .= 'M' . self::n( $x + $i + 0.04 ) . ' ' . self::n( $y + 0.5 ) . 'a.46.46 0 1 0 .92 0a.46.46 0 1 0-.92 0z';
					}
				} elseif ( 'rounded' === $shape ) {
					list( $tl, $tr, $br, $bl ) = self::corners( $rows, $x, $y, $l );
					$d .= 'M' . self::n( $x + $tl ) . ' ' . $y . 'H' . self::n( $x + $l - $tr ) . ( $tr ? 'a.5.5 0 0 1 .5.5' : '' )
						. 'V' . self::n( $y + 1 - $br ) . ( $br ? 'a.5.5 0 0 1-.5.5' : '' ) . 'H' . self::n( $x + $bl ) . ( $bl ? 'a.5.5 0 0 1-.5-.5' : '' )
						. 'V' . self::n( $y + $tl ) . ( $tl ? 'a.5.5 0 0 1 .5-.5' : '' ) . 'z';
				} else {
					$d .= 'M' . $x . ' ' . $y . 'h' . $l . 'v1h-' . $l . 'z';
				}
			}
		}
		return $d;
	}

	/**
	 * The four corners of a run of squares: rounded where nothing touches them.
	 *
	 * @param string[] $rows Rows.
	 * @return float[] Top left, top right, bottom right, bottom left.
	 */
	private static function corners( array $rows, int $x, int $y, int $l ): array {
		$e    = $x + $l - 1;
		$dark = static function ( int $cx, int $cy ) use ( $rows ): bool {
			return isset( $rows[ $cy ] ) && '1' === $rows[ $cy ][ $cx ];
		};
		return array( $dark( $x, $y - 1 ) ? 0 : 0.5, $dark( $e, $y - 1 ) ? 0 : 0.5, $dark( $e, $y + 1 ) ? 0 : 0.5, $dark( $x, $y + 1 ) ? 0 : 0.5 );
	}

	/* ------------------------------------------------------------------ PNG */

	/** Dots per inch of a printed picture. */
	const DPI = 300;

	/** The widest PNG made here; a bigger one is made by the browser. */
	const GD_MAX = 2400;

	/** Width in dots for a printed width: whole squares, so that the edges are sharp. */
	public function pixels( float $cm ): int {
		return (int) ( max( 4, round( $cm / 2.54 * self::DPI / $this->w ) ) * $this->w );
	}

	/** Can this server make the PNG by itself? */
	public function gd_can( float $cm ): bool {
		/**
		 * Whether PNG files are made on the server (GD). False: always in the browser.
		 *
		 * @param bool $gd GD is there.
		 */
		$gd = apply_filters( 'trrocket_qr_gd', function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) );
		return $gd && ! $this->has_words() && $this->pixels( $cm ) <= self::GD_MAX;
	}

	/**
	 * The PNG, or null when it cannot be made here or when, looked at again, a square of it is wrong.
	 */
	public function png( float $cm ): ?string {
		if ( ! $this->gd_can( $cm ) ) {
			return null;
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		$px  = $this->pixels( $cm );
		$one = (int) round( $px / $this->w ); // dots for each square
		$py  = (int) round( $this->h * $one );
		$ss  = $px <= 1000 ? 3 : ( $px <= 1600 ? 2 : 1 ); // painted bigger, then reduced: smooth curves
		$k   = $one * $ss;
		$im  = imagecreatetruecolor( $px * $ss, $py * $ss );
		if ( ! $im ) {
			return null;
		}
		foreach ( $this->ops as $op ) {
			if ( 'rect' === $op[0] ) {
				self::gd_rect( $im, $op[1] * $k, $op[2] * $k, $op[3] * $k, $op[4] * $k, $op[5] * $k, self::gd_color( $im, $op[6] ) );
			} elseif ( 'code' === $op[0] ) {
				self::gd_code( $im, $op, $k );
			} elseif ( 'image' === $op[0] ) {
				$logo = @imagecreatefromstring( (string) file_get_contents( $op[5]['file'] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a file of the media library.
				if ( ! $logo ) {
					return null;
				}
				imagecopyresampled( $im, $logo, (int) round( $op[1] * $k ), (int) round( $op[2] * $k ), 0, 0, (int) round( $op[3] * $k ), (int) round( $op[4] * $k ), imagesx( $logo ), imagesy( $logo ) );
			}
		}
		if ( $ss > 1 ) {
			$small = imagecreatetruecolor( $px, $py );
			imagecopyresampled( $small, $im, 0, 0, 0, 0, $px, $py, $px * $ss, $py * $ss );
			$im = $small;
		}
		if ( ! $this->looks_right( $im, $one ) ) {
			return null;
		}
		if ( function_exists( 'imageresolution' ) ) {
			imageresolution( $im, self::DPI, self::DPI );
		}
		ob_start();
		imagepng( $im, null, 9 );
		return (string) ob_get_clean();
	}

	/**
	 * Look at the middle of every square of the finished picture: does it say what the code says?
	 *
	 * @param \GdImage|resource $im  Picture.
	 * @param int               $one Dots for each square.
	 */
	private function looks_right( $im, int $one ): bool {
		$n    = $this->code['size'];
		$bg   = Style::light( $this->o['background'] );
		$inks = array( Style::light( $this->o['color'] ), Style::light( $this->o['accent'] ) );
		$from = intdiv( $n - $this->hole, 2 );
		$to   = $from + $this->hole;
		foreach ( $this->code['rows'] as $y => $row ) {
			for ( $x = 0; $x < $n; $x++ ) {
				if ( $x >= $from && $x < $to && $y >= $from && $y < $to ) {
					continue; // under the logo
				}
				$c    = imagecolorat( $im, (int) ( ( $this->at[0] + $x + 0.5 ) * $one ), (int) ( ( $this->at[1] + $y + 0.5 ) * $one ) );
				$l    = Style::light( sprintf( '#%06x', $c & 0xFFFFFF ) );
				$dark = abs( $l - $bg ) > min( abs( $l - $inks[0] ), abs( $l - $inks[1] ) );
				if ( ( '1' === $row[ $x ] ) !== $dark ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * @param \GdImage|resource $im Picture.
	 * @return int
	 */
	private static function gd_color( $im, string $hex ) {
		list( $r, $g, $b ) = Style::rgb( $hex );
		return imagecolorallocate( $im, $r, $g, $b );
	}

	/**
	 * @param \GdImage|resource $im Picture.
	 * @param int               $c  Colour.
	 */
	private static function gd_rect( $im, float $x, float $y, float $w, float $h, float $r, $c ): void {
		$x1 = (int) round( $x );
		$y1 = (int) round( $y );
		$x2 = (int) round( $x + $w ) - 1;
		$y2 = (int) round( $y + $h ) - 1;
		$r  = (int) round( min( $r, $w / 2, $h / 2 ) );
		if ( $r < 1 ) {
			imagefilledrectangle( $im, $x1, $y1, $x2, $y2, $c );
			return;
		}
		if ( $x2 - $x1 - 2 * $r >= 0 ) {
			imagefilledrectangle( $im, $x1 + $r, $y1, $x2 - $r, $y2, $c );
		}
		if ( $y2 - $y1 - 2 * $r >= 0 ) {
			imagefilledrectangle( $im, $x1, $y1 + $r, $x2, $y2 - $r, $c );
		}
		foreach ( array( $x1 + $r, $x2 - $r ) as $cx ) {
			foreach ( array( $y1 + $r, $y2 - $r ) as $cy ) {
				imagefilledellipse( $im, $cx, $cy, 2 * $r, 2 * $r, $c );
			}
		}
	}

	/**
	 * @param \GdImage|resource $im Picture.
	 * @param array<int,mixed>  $op Shape «code».
	 * @param int               $k  Dots for each square.
	 */
	private static function gd_code( $im, array $op, int $k ): void {
		$c = self::gd_color( $im, $op[5] );
		foreach ( $op[3] as $y => $row ) {
			preg_match_all( '/1+/', $row, $m, PREG_OFFSET_CAPTURE );
			foreach ( $m[0] as $run ) {
				$x  = $run[1];
				$l  = strlen( $run[0] );
				$px = ( $op[1] + $x ) * $k;
				$py = ( $op[2] + $y ) * $k;
				if ( 'dots' === $op[4] ) {
					for ( $i = 0; $i < $l; $i++ ) {
						imagefilledellipse( $im, (int) round( $px + ( $i + 0.5 ) * $k ), (int) round( $py + 0.5 * $k ), (int) round( 0.92 * $k ), (int) round( 0.92 * $k ), $c );
					}
					continue;
				}
				self::gd_rect( $im, $px, $py, $l * $k, $k, 'rounded' === $op[4] ? $k / 2 : 0, $c );
				if ( 'rounded' === $op[4] ) {
					$h = $k / 2;
					foreach ( self::corners( $op[3], $x, $y, $l ) as $i => $round ) { // a corner that touches another square is filled
						if ( ! $round ) {
							self::gd_rect( $im, $px + ( 1 === $i || 2 === $i ? $l * $k - $h : 0 ), $py + ( $i > 1 ? $h : 0 ), $h, $h, 0, $c );
						}
					}
				}
			}
		}
	}
}
