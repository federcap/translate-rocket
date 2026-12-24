<?php
/**
 * A countdown that speaks the language of the page: shortcode [translaterocket_countdown] and block
 * «TranslateRocket countdown» (24/12/2026).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Languages;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The page carries one fixed moment, in UTC, so it is right in a cached copy and for a visitor in another time zone.
 * The browser counts, and takes the words «days, hours, minutes» and their plurals from its own language data: nothing
 * to translate, and the running digits are never filed as sentences. The two sentences of the owner are ordinary text
 * of the page. One date for everybody: there is no option for a countdown that starts again for each visitor.
 */
final class Countdown {

	const TAG    = 'translaterocket_countdown';
	const HANDLE = 'trrocket-countdown';

	/** Style => accent colour. */
	const STYLES = array(
		'boxes'   => '#4f46e5',
		'minimal' => '',
		'inline'  => '#c2255c',
		'flip'    => '#2b2d42',
		'rings'   => '#0ca678',
		'bar'     => '#17163a',
		'card'    => '#c2255c',
		'badge'   => '#a61e4d',
	);

	/** The ones written inside a line of text: only elements allowed in a paragraph. */
	const IN_LINE = array( 'inline', 'badge' );

	/** What can be asked, with what is used otherwise. */
	const DEFAULTS = array(
		'date'      => '',
		'text'      => '',
		'end'       => '',
		'style'     => 'boxes',
		'size'      => 'm',
		'seconds'   => 'yes',
		'show_date' => 'yes',
		'theme'     => 'site',
		'color'     => '',
		'radius'    => '',
		'align'     => '',
		'button'    => '',
		'url'       => '',
		'image'     => '',
		'place'     => 'top',
	);

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'early' ) );
	}

	/**
	 * Script and style, known to WordPress but loaded only by a page that has a countdown.
	 */
	public static function files(): void {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_register_style( self::HANDLE, TRROCKET_URL . 'assets/css/countdown.css', array(), Plugin::asset_ver( 'assets/css/countdown.css' ) );
			wp_register_script( self::HANDLE, TRROCKET_URL . 'assets/js/countdown.js', array(), Plugin::asset_ver( 'assets/js/countdown.js' ), true );
		}
	}

	/**
	 * Load them now.
	 */
	public static function enqueue(): void {
		self::files();
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * A page whose own text has the countdown gets the style in its head, so it is not drawn twice.
	 */
	public function early(): void {
		$post = is_singular() ? get_post() : null;
		if ( $post instanceof \WP_Post && ( false !== strpos( $post->post_content, '[' . self::TAG ) || false !== strpos( $post->post_content, 'wp:translaterocket/countdown' ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * The block.
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		self::files();
		wp_register_script(
			'trrocket-countdown-block',
			TRROCKET_URL . 'assets/js/countdown-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render', self::HANDLE ),
			Plugin::asset_ver( 'assets/js/countdown-block.js' ),
			true
		);
		wp_set_script_translations( 'trrocket-countdown-block', 'translate-rocket', TRROCKET_PATH . 'languages' );
		$attributes = array();
		foreach ( self::DEFAULTS as $k => $v ) {
			$attributes[ 'align' === $k ? 'textAlign' : $k ] = array(
				'type'    => 'string',
				'default' => $v,
			);
		}
		register_block_type(
			'translaterocket/countdown',
			array(
				'api_version'     => 3,
				'editor_script'   => 'trrocket-countdown-block',
				'editor_style'    => self::HANDLE,
				'render_callback' => array( $this, 'block' ),
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'attributes'      => $attributes,
			)
		);
	}

	/**
	 * @param mixed $a Shortcode attributes.
	 */
	public function shortcode( $a ): string {
		return self::render( shortcode_atts( self::DEFAULTS, is_array( $a ) ? $a : array(), self::TAG ) );
	}

	/**
	 * @param mixed $a Block attributes. The block's own «align» is its width: the text's is «textAlign».
	 */
	public function block( $a ): string {
		$a          = is_array( $a ) ? $a : array();
		$a['align'] = $a['textAlign'] ?? '';
		$html       = self::render( $a );
		return '' === $html ? '' : '<div ' . ( function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '' ) . '>' . $html . '</div>';
	}

	/**
	 * A date as people write it in the shortcode, in the time of the site: «2027-01-31 18:00», «2027-01-31T18:00»,
	 * with or without seconds, or the day alone (midnight, when that day begins).
	 *
	 * @param string $date Date.
	 * @return int Unix time, 0 when it is not a date that exists.
	 */
	public static function moment( string $date ): int {
		if ( ! preg_match( '/^\s*(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?\s*$/', $date, $m ) ) {
			return 0;
		}
		$h = (int) ( $m[4] ?? 0 );
		$i = (int) ( $m[5] ?? 0 );
		$s = (int) ( $m[6] ?? 0 );
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || $h > 23 || $i > 59 || $s > 59 ) {
			return 0;
		}
		$d = date_create( sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $m[1], $m[2], $m[3], $h, $i, $s ), wp_timezone() );
		return $d ? max( 0, $d->getTimestamp() ) : 0;
	}

	/**
	 * Every value checked against what is allowed.
	 *
	 * @param array<string,mixed> $a Raw attributes.
	 * @return array<string,string>
	 */
	public static function clean( array $a ): array {
		$out = array();
		foreach ( self::DEFAULTS as $k => $v ) {
			$out[ $k ] = isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? trim( (string) $a[ $k ] ) : $v;
		}
		$allowed = array(
			'style' => array_keys( self::STYLES ),
			'size'  => array( 's', 'm', 'l' ),
			'theme' => array( 'site', 'light', 'dark' ),
			'align' => array( '', 'start', 'center', 'end' ),
			'place' => array( 'top', 'here' ),
		);
		foreach ( $allowed as $k => $of ) {
			$out[ $k ] = strtolower( $out[ $k ] );
			if ( ! in_array( $out[ $k ], $of, true ) ) {
				$out[ $k ] = self::DEFAULTS[ $k ];
			}
		}
		foreach ( array( 'seconds', 'show_date' ) as $k ) {
			$out[ $k ] = in_array( strtolower( $out[ $k ] ), array( 'no', '0', 'false', 'off' ), true ) ? 'no' : 'yes';
		}
		$out['color']  = preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $out['color'] ) ? strtolower( $out['color'] ) : '';
		$out['radius'] = preg_match( '/^\d{1,2}(?:px)?$/', $out['radius'] ) ? (string) min( 40, (int) $out['radius'] ) : '';
		$out['text']   = sanitize_text_field( $out['text'] );
		$out['end']    = sanitize_text_field( $out['end'] );
		$out['button'] = sanitize_text_field( $out['button'] );
		$out['url']    = esc_url_raw( $out['url'] );
		$out['image']  = ctype_digit( $out['image'] ) ? $out['image'] : esc_url_raw( $out['image'], array( 'http', 'https' ) );
		return $out;
	}

	/**
	 * Black or white: which one is read better on a colour.
	 *
	 * @param string $hex Colour.
	 */
	public static function ink( string $hex ): string {
		$h = ltrim( $hex, '#' );
		$h = 3 === strlen( $h ) ? $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2] : $h;
		$l = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c  = hexdec( substr( $h, 2 * $i, 2 ) ) / 255;
			$l += $w * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		return 1.05 / ( $l + 0.05 ) >= ( $l + 0.05 ) / 0.05 ? '#ffffff' : '#111111';
	}

	/**
	 * The moment in words, for who has no JavaScript: with it, the browser writes it again in the visitor's own time.
	 *
	 * @param int    $at   Unix time.
	 * @param string $lang Language code.
	 */
	public static function in_words( int $at, string $lang ): string {
		if ( class_exists( '\\IntlDateFormatter' ) ) {
			try {
				$f = new \IntlDateFormatter( Languages::locale( $lang ), \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, wp_timezone() );
				$t = $f->format( $at );
				if ( is_string( $t ) && '' !== $t ) {
					return $t;
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // a time zone or a language this server does not know: WordPress writes it
			}
		}
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at );
	}

	/**
	 * The countdown as HTML.
	 *
	 * @param array<string,mixed> $a    Attributes (see DEFAULTS).
	 * @param int                 $door Only for a page that opens at a time: the server's clock, Unix time.
	 * @param string              $lang Language; '' for the page's.
	 */
	public static function render( array $a, int $door = 0, string $lang = '' ): string {
		$a  = self::clean( $a );
		$at = self::moment( $a['date'] );
		if ( ! $at ) {
			if ( ! current_user_can( 'edit_posts' ) ) {
				return ''; // a visitor never sees our problem
			}
			self::enqueue();
			/* translators: %s: an example of a date, 2027-01-31 18:00. */
			return '<p class="trrocket-cd-error" data-no-translation>' . esc_html( sprintf( __( 'The countdown needs a date that exists, written like this: %s. Only people who write on this site see this message.', 'translate-rocket' ), '2027-01-31 18:00' ) ) . '</p>';
		}
		$over = $at <= time() && ! $door;
		if ( $over && '' === $a['end'] ) {
			return '';
		}
		self::enqueue();
		$lang  = '' !== $lang ? $lang : Plugin::instance()->router()->current_language();
		$style = $a['style'];
		$row   = in_array( $style, self::IN_LINE, true );
		$block = $row ? 'span' : 'div';
		$p     = $row ? 'span' : 'p';
		$units = in_array( $style, array( 'boxes', 'minimal', 'flip', 'rings' ), true );
		$color = '' !== $a['color'] ? $a['color'] : self::STYLES[ $style ];
		$css   = '' !== $color ? '--trr-cd-c:' . $color . ';--trr-cd-ink:' . self::ink( $color ) . ';' : '';
		$css  .= '' !== $a['radius'] ? '--trr-cd-r:' . (int) $a['radius'] . 'px;' : '';
		$class = 'trrocket-cd trrocket-cd--' . $style . ' trrocket-cd--' . $a['size'] . ' trrocket-cd--' . $a['theme'] . ( '' !== $a['align'] ? ' is-' . $a['align'] : '' ) . ( $over ? ' is-over' : '' );
		$time  = '<time datetime="' . esc_attr( gmdate( 'Y-m-d\TH:i:s\Z', $at ) ) . '">' . esc_html( self::in_words( $at, $lang ) ) . '</time>';
		$data  = ' data-at="' . $at . '" data-style="' . esc_attr( $style ) . '" data-seconds="' . ( 'yes' === $a['seconds'] ? '1' : '0' ) . '" data-lang="' . esc_attr( str_replace( '_', '-', Languages::locale( $lang ) ) ) . '"';
		$data .= 'bar' === $style && 'top' === $a['place'] && ! $door ? ' data-top="1"' : '';
		$data .= $door ? ' data-door="1" data-now="' . $door . '"' : '';

		$in = '';
		if ( ! $over ) {
			// In the styles made of one line the date itself stands where the count will be: without JavaScript it is read there.
			$count = '<' . $block . ' class="trrocket-cd-n" data-no-translation role="timer" aria-live="off">' . ( $units ? '' : $time ) . '</' . $block . '>';
			if ( 'inline' === $style && false !== strpos( $a['text'], '{count}' ) ) {
				// The whole sentence is one text to translate, and in each language {count} goes where that language wants it:
				// the script writes it out from there.
				$in .= '<span class="trrocket-cd-text" data-whole hidden>' . esc_html( $a['text'] ) . '</span>' . $count;
			} else {
				$in .= ( '' !== $a['text'] ? '<' . $p . ' class="trrocket-cd-text">' . esc_html( str_replace( '{count}', '', $a['text'] ) ) . '</' . $p . '> ' : '' ) . $count;
			}
			if ( $units ) {
				$line = '<p class="trrocket-cd-date" data-no-translation>' . $time . '</p>';
				$in  .= 'yes' === $a['show_date'] ? $line : '<noscript>' . $line . '</noscript>';
			}
		}
		if ( '' !== $a['end'] ) {
			$in .= '<' . $p . ' class="trrocket-cd-end"' . ( $over ? '' : ' hidden' ) . '>' . esc_html( $a['end'] ) . '</' . $p . '>';
		}
		if ( ! $row && '' !== $a['button'] && '' !== $a['url'] ) {
			$in .= '<a class="trrocket-cd-button" href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['button'] ) . '</a>';
		}
		if ( 'card' === $style ) {
			$in = self::picture( $a['image'] ) . '<div class="trrocket-cd-body">' . $in . '</div>';
		}
		$html = '<' . $block . ' class="' . esc_attr( $class ) . '"' . ( '' !== $css ? ' style="' . esc_attr( $css ) . '"' : '' ) . ( Languages::is_rtl( $lang ) ? ' dir="rtl"' : '' ) . $data . '>' . $in . '</' . $block . '>';
		/**
		 * A countdown, ready to be shown.
		 *
		 * @param string               $html HTML.
		 * @param array<string,string> $a    Its attributes, checked.
		 * @param int                  $at   The moment, Unix time.
		 */
		return (string) apply_filters( 'trrocket_countdown', $html, $a, $at );
	}

	/**
	 * The picture of the card: one of the media library by its number, or an address.
	 *
	 * @param string $image Number or address.
	 */
	private static function picture( string $image ): string {
		$img = '';
		if ( ctype_digit( $image ) ) {
			$img = wp_get_attachment_image( (int) $image, 'medium_large', false, array( 'class' => 'trrocket-cd-img' ) );
		} elseif ( '' !== $image ) {
			$img = '<img class="trrocket-cd-img" src="' . esc_url( $image ) . '" alt="" loading="lazy" />';
		}
		return '<div class="trrocket-cd-pic">' . $img . '</div>';
	}
}
