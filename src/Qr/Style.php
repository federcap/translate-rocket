<?php
/**
 * How a QR code looks: eight ready styles, and everything that can be changed in them.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Qr;

use TranslateRocket\Copies;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Styles, colours and words. The drawing is in Picture.
 */
final class Style {

	/**
	 * Style => shape of the squares, shape of the three corners, where its colours come from.
	 */
	const ALL = array(
		'classic'   => array( 'square', 'square', 'black' ),
		'rounded'   => array( 'rounded', 'rounded', 'black' ),
		'dots'      => array( 'dots', 'rounded', 'black' ),
		'brand'     => array( 'rounded', 'rounded', 'site' ),
		'logo'      => array( 'square', 'rounded', 'black' ),
		'frame'     => array( 'square', 'rounded', 'frame' ),
		'card'      => array( 'square', 'rounded', 'frame' ),
		'languages' => array( 'square', 'rounded', 'frame' ),
	);

	const MODULES = array( 'square', 'rounded', 'dots' );
	const EYES    = array( 'square', 'rounded', 'circle' );

	/** Below the first a code is not to be trusted; below the second some phones struggle. */
	const CONTRAST_MIN  = 3.0;
	const CONTRAST_GOOD = 4.5;

	/** Longest words on a picture. */
	const MAX_CAPTION = 80;
	const MAX_TITLE   = 110;
	const MAX_TEXT    = 160;

	/**
	 * «Scan me», for the visitors, in their language. The site's own translation of the words wins.
	 */
	const SCAN = array(
		'en' => 'Scan me', 'it' => 'Inquadra il codice', 'es' => 'Escanea el código', 'fr' => 'Scannez le code', 'de' => 'Code scannen', 'pt' => 'Leia o código',
		'pt-br' => 'Escaneie o código', 'nl' => 'Scan de code', 'ru' => 'Отсканируйте код', 'pl' => 'Zeskanuj kod', 'sv' => 'Skanna koden', 'da' => 'Scan koden',
		'fi' => 'Skannaa koodi', 'no' => 'Skann koden', 'cs' => 'Naskenujte kód', 'el' => 'Σαρώστε τον κωδικό', 'tr' => 'Kodu okutun', 'ar' => 'امسح الرمز',
		'he' => 'סרקו את הקוד', 'hi' => 'कोड स्कैन करें', 'ja' => 'コードを読み取ってください', 'ko' => '코드를 스캔하세요', 'zh' => '扫一扫', 'zh-tw' => '掃描條碼',
		'uk' => 'Відскануйте код', 'ro' => 'Scanați codul', 'hu' => 'Olvassa be a kódot', 'bg' => 'Сканирайте кода', 'hr' => 'Skenirajte kod', 'sk' => 'Naskenujte kód',
		'sl' => 'Skenirajte kodo', 'th' => 'สแกนโค้ด', 'vi' => 'Quét mã', 'id' => 'Pindai kode', 'ms' => 'Imbas kod', 'fa' => 'کد را اسکن کنید',
		'bn' => 'কোড স্ক্যান করুন', 'ca' => 'Escaneja el codi', 'sr' => 'Скенирајте код', 'eu' => 'Eskaneatu kodea', 'gl' => 'Escanea o código', 'lt' => 'Nuskaitykite kodą',
		'lv' => 'Noskenējiet kodu', 'et' => 'Skanni koodi', 'sq' => 'Skanoni kodin', 'mk' => 'Скенирајте го кодот', 'bs' => 'Skenirajte kod', 'ur' => 'کوڈ اسکین کریں',
		'af' => 'Skandeer die kode', 'is' => 'Skannaðu kóðann',
	);

	/**
	 * Names of the styles, for the screen and the block.
	 *
	 * @return array<string,string>
	 */
	public static function names(): array {
		return array(
			'classic'   => __( 'Classic', 'translate-rocket' ),
			'rounded'   => __( 'Rounded', 'translate-rocket' ),
			'dots'      => __( 'Dots', 'translate-rocket' ),
			'brand'     => __( 'Your colours', 'translate-rocket' ),
			'logo'      => __( 'With your logo', 'translate-rocket' ),
			'frame'     => __( 'Framed', 'translate-rocket' ),
			'card'      => __( 'Card to print', 'translate-rocket' ),
			'languages' => __( 'With the languages', 'translate-rocket' ),
		);
	}

	/**
	 * What was asked for, made complete and safe.
	 *
	 * @param array<string,mixed> $in    style, module, eye, color, accent, background, margin, level, logo, caption, title, text.
	 * @param int                 $post  Page the code leads to.
	 * @param string              $words Language of the words on the picture.
	 * @return array<string,mixed>
	 */
	public static function clean( array $in, int $post, string $words ): array {
		$get   = static function ( string $k ) use ( $in ): string {
			return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? trim( (string) $in[ $k ] ) : '';
		};
		$style = isset( self::ALL[ $get( 'style' ) ] ) ? $get( 'style' ) : 'classic';
		$base  = self::ALL[ $style ];
		$site  = 'black' === $base[2] ? array( '#000000', '#000000' ) : self::site_colors();
		$o     = array(
			'style'      => $style,
			'module'     => in_array( $get( 'module' ), self::MODULES, true ) ? $get( 'module' ) : $base[0],
			'eye'        => in_array( $get( 'eye' ), self::EYES, true ) ? $get( 'eye' ) : $base[1],
			'color'      => self::color( $get( 'color' ), 'frame' === $base[2] ? '#111111' : $site[0] ),
			'background' => self::color( $get( 'background' ), '#ffffff' ),
			'margin'     => is_numeric( $get( 'margin' ) ) ? max( 0, min( 20, (int) $get( 'margin' ) ) ) : 4,
			'level'      => in_array( strtoupper( $get( 'level' ) ), Encoder::LEVELS, true ) ? strtoupper( $get( 'level' ) ) : 'M',
			'lang'       => $words,
			'rtl'        => Languages::is_rtl( $words ),
			'logo'       => array(),
			'names'      => array(),
			'title'      => '',
			'text'       => '',
			'address'    => '',
		);
		$o['accent'] = self::color( $get( 'accent' ), 'black' === $base[2] ? $o['color'] : $site[1] );

		$logo = $get( 'logo' );
		if ( 'logo' === $style || ( '' !== $logo && '0' !== $logo && 'no' !== $logo ) ) {
			$o['logo'] = self::logo( absint( $logo ) );
			if ( $o['logo'] ) {
				$o['level'] = 'H'; // a picture on the code is an error the code must repair
			}
		}

		$no      = static function ( string $v ): bool {
			return in_array( strtolower( $v ), array( 'no', 'none', '-' ), true );
		};
		$caption = $get( 'caption' );
		if ( $no( $caption ) ) {
			$o['caption'] = '';
		} elseif ( '' !== $caption ) {
			$o['caption'] = self::words( $caption, $words, self::MAX_CAPTION );
		} else {
			$o['caption'] = 'frame' === $base[2] ? self::scan( $words ) : '';
		}
		if ( 'card' === $style ) {
			$page         = self::page_words( $post, $words );
			$o['title']   = $no( $get( 'title' ) ) ? '' : ( '' !== $get( 'title' ) ? self::words( $get( 'title' ), $words, self::MAX_TITLE ) : $page[0] );
			$o['text']    = $no( $get( 'text' ) ) ? '' : ( '' !== $get( 'text' ) ? self::words( $get( 'text' ), $words, self::MAX_TEXT ) : $page[1] );
			$o['address'] = self::address( $post, $words );
		} elseif ( 'languages' === $style ) {
			foreach ( Link::languages( $post ) as $code ) {
				$o['names'][ $code ] = Languages::label( $code );
			}
		}
		return $o;
	}

	/** #rrggbb from what was written (#abc and abc123 too), or the fallback. */
	public static function color( string $v, string $or ): string {
		$v = ltrim( strtolower( trim( $v ) ), '#' );
		if ( preg_match( '/^[0-9a-f]{3}$/D', $v ) ) {
			$v = $v[0] . $v[0] . $v[1] . $v[1] . $v[2] . $v[2];
		}
		return preg_match( '/^[0-9a-f]{6}$/D', $v ) ? '#' . $v : $or;
	}

	/** @return int[] Red, green, blue. */
	public static function rgb( string $hex ): array {
		return array( (int) hexdec( substr( $hex, 1, 2 ) ), (int) hexdec( substr( $hex, 3, 2 ) ), (int) hexdec( substr( $hex, 5, 2 ) ) );
	}

	/** Brightness of a colour, 0-1 (WCAG). */
	public static function light( string $hex ): float {
		static $seen = array();
		if ( ! isset( $seen[ $hex ] ) ) {
			$l = 0.0;
			foreach ( self::rgb( $hex ) as $i => $c ) {
				$c /= 255;
				$l += array( 0.2126, 0.7152, 0.0722 )[ $i ] * ( $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
			}
			$seen[ $hex ] = $l;
		}
		return $seen[ $hex ];
	}

	/** Contrast between two colours, 1-21 (WCAG). */
	public static function contrast( string $a, string $b ): float {
		$a = self::light( $a );
		$b = self::light( $b );
		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/** Black or white, whichever is read better on this colour. */
	public static function ink( string $on ): string {
		return self::contrast( '#ffffff', $on ) >= self::contrast( '#111111', $on ) ? '#ffffff' : '#111111';
	}

	/** The same hue, darkened until it stands out this much on white. */
	private static function darken( string $hex, float $contrast ): string {
		for ( $i = 0; $i < 60 && self::contrast( $hex, '#ffffff' ) < $contrast; $i++ ) {
			list( $r, $g, $b ) = self::rgb( $hex );
			$hex               = sprintf( '#%02x%02x%02x', (int) ( $r * 0.94 ), (int) ( $g * 0.94 ), (int) ( $b * 0.94 ) );
		}
		return $hex;
	}

	/**
	 * The colours of the site: a dark one for the code and a lively one for corners and frames, made from the main
	 * colour of the theme (Elementor's global colours, the theme's palette, its options). Always dark enough to be read.
	 *
	 * @return string[] Two colours.
	 */
	public static function site_colors(): array {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$found = array();
		$kit   = (int) get_option( 'elementor_active_kit' );
		$set   = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		foreach ( is_array( $set ) && ! empty( $set['system_colors'] ) ? (array) $set['system_colors'] : array() as $c ) {
			if ( isset( $c['_id'], $c['color'] ) ) {
				$found[] = array( (string) $c['_id'], (string) $c['color'] );
			}
		}
		if ( ! $found && function_exists( 'wp_get_global_settings' ) ) {
			$p = wp_get_global_settings( array( 'color', 'palette' ) );
			$p = is_array( $p ) ? $p : array();
			foreach ( array_merge( (array) ( $p['custom'] ?? array() ), (array) ( $p['theme'] ?? array() ) ) as $c ) {
				if ( isset( $c['slug'], $c['color'] ) ) {
					$found[] = array( (string) $c['slug'], (string) $c['color'] );
				}
			}
		}
		foreach ( array( 'primary_color', 'accent_color', 'link_color' ) as $k ) {
			$c       = get_theme_mod( $k, '' );
			$found[] = array( 'primary', is_string( $c ) ? $c : '' );
		}
		$best = '';
		$most = 40; // a grey is not a colour
		foreach ( $found as $f ) {
			$c = self::color( substr( $f[1], 0, 7 ), '' );
			if ( '' === $c ) {
				continue;
			}
			$rgb   = self::rgb( $c );
			$vivid = max( $rgb ) - min( $rgb );
			if ( $vivid > 40 && preg_match( '/primary|brand/i', $f[0] ) ) {
				$vivid += 300;
			}
			if ( $vivid > $most ) {
				$most = $vivid;
				$best = $c;
			}
		}
		$best = '' !== $best ? $best : '#1d4ed8';
		/**
		 * The colours «Your colours», «Framed», «Card to print» and «With the languages» start from.
		 *
		 * @param string[] $colors The code, then its corners and frames (#rrggbb).
		 */
		$f   = array_values( (array) apply_filters( 'trrocket_qr_colors', array( self::darken( $best, 9.0 ), self::darken( $best, self::CONTRAST_GOOD ) ) ) );
		$out = array( self::color( (string) ( $f[0] ?? '' ), '#111111' ), self::color( (string) ( $f[1] ?? '' ), '#1d4ed8' ) );
		return $out;
	}

	/**
	 * The picture for the middle: the one chosen, or the site icon, or the theme's logo.
	 *
	 * @param int $id Attachment, 0 for the site's own.
	 * @return array<string,mixed> id, file, mime, w, h; empty when there is none that can be used.
	 */
	public static function logo( int $id ): array {
		foreach ( $id ? array( $id ) : array( (int) get_option( 'site_icon' ), (int) get_theme_mod( 'custom_logo' ) ) as $a ) {
			$whole = $a && wp_attachment_is_image( $a ) ? (string) get_attached_file( $a ) : '';
			if ( '' === $whole ) {
				continue;
			}
			$try = array();
			foreach ( array( 'medium', 'thumbnail' ) as $size ) { // small is enough: the file stays light
				$small = image_get_intermediate_size( $a, $size );
				if ( is_array( $small ) && ! empty( $small['file'] ) ) {
					$try[] = dirname( $whole ) . '/' . basename( $small['file'] );
				}
			}
			$try[] = $whole;
			foreach ( $try as $file ) {
				$i = is_readable( $file ) && filesize( $file ) <= 300000 ? getimagesize( $file ) : false;
				if ( $i && in_array( $i['mime'], array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) && $i[0] > 0 && $i[1] > 0 ) {
					return array(
						'id'   => $a,
						'file' => $file,
						'mime' => $i['mime'],
						'w'    => (int) $i[0],
						'h'    => (int) $i[1],
					);
				}
			}
		}
		return array();
	}

	/** «Scan me» in a language: as the site translates it, or ready-made. */
	private static function scan( string $lang ): string {
		$own = self::in( array( 'Scan me' ), $lang );
		return self::short( $own['Scan me'] ?? self::SCAN[ $lang ] ?? self::SCAN[ explode( '-', $lang )[0] ] ?? self::SCAN['en'], self::MAX_CAPTION );
	}

	/** Words written by the owner, in a language when the site has their translation. */
	private static function words( string $text, string $lang, int $max ): string {
		$text = self::plain( $text );
		return self::short( self::in( array( $text ), $lang )[ $text ] ?? $text, $max );
	}

	/**
	 * @param string[] $texts Texts in the site's language.
	 * @return array<string,string> The ones that have a translation.
	 */
	private static function in( array $texts, string $lang ): array {
		return Plugin::instance()->router()->is_default( $lang ) ? array() : Strings::translate_texts( $texts, $lang );
	}

	/** Text only: no tags, no entities, one space at a time, no control characters. */
	public static function plain( string $s ): string {
		$s = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $s ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[\s\x00-\x1F\x7F\x{FFFE}\x{FFFF}]+/u', ' ', $s ) );
	}

	/** Cut at a word, with «…». */
	private static function short( string $s, int $max ): string {
		$s = self::plain( $s );
		if ( preg_match_all( '/./us', $s ) <= $max ) {
			return $s;
		}
		preg_match( '/^.{0,' . ( $max - 1 ) . '}/us', $s, $m );
		$cut = (string) preg_replace( '/\s+\S{0,20}$/u', '', $m[0] );
		return rtrim( '' !== $cut ? $cut : $m[0], ' ,;:-' ) . '…';
	}

	/**
	 * Title and first words of a page, in a language.
	 *
	 * @return string[] Title, text.
	 */
	private static function page_words( int $post_id, string $lang ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( '', '' );
		}
		$copy = Copies::is_active( $post_id, $lang ) ? get_post( Copies::active_copy_id( $post_id, $lang ) ) : null;
		if ( $copy ) { // a page of its own for this language: its words are already in it
			$post = $copy;
			$lang = Plugin::instance()->router()->default_language();
		}
		$raw   = self::plain( $post->post_title );
		$title = self::plain( wptexturize( $post->post_title ) );
		$text  = '';
		if ( '' === $post->post_password ) {
			$text = trim( $post->post_excerpt );
			if ( '' === $text ) {
				// The first paragraph that says something, whole: the translations are kept paragraph by paragraph.
				foreach ( (array) preg_split( '#</p>|</li>|</h[1-6]>|\R{2,}#i', (string) preg_replace( '#<(style|script)\b.*?</\1>#is', '', $post->post_content ) ) as $p ) {
					$p = self::plain( (string) $p );
					if ( strlen( $p ) >= 25 ) {
						$text = $p;
						break;
					}
				}
			}
			$text = self::plain( $text );
		}
		$curly = self::plain( wptexturize( $text ) );
		$map   = self::in( array( $raw, $title, $text, $curly ), $lang );
		return array( self::short( $map[ $title ] ?? $map[ $raw ] ?? $title, self::MAX_TITLE ), self::short( $map[ $curly ] ?? $map[ $text ] ?? $curly, self::MAX_TEXT ) );
	}

	/** The address people can type, as short as it can be: the page's own, or the site when it is long. */
	private static function address( int $post_id, string $lang ): string {
		$full = Link::is_open( $post_id ) ? Link::page( $post_id, in_array( $lang, Link::languages( $post_id ), true ) ? $lang : Plugin::instance()->router()->default_language() ) : '';
		$full = self::plain( rawurldecode( (string) preg_replace( '#^https?://(www\.)?#i', '', rtrim( $full, '/' ) ) ) );
		$home = self::plain( (string) preg_replace( '#^https?://(www\.)?#i', '', rtrim( (string) get_option( 'home' ), '/' ) ) );
		return '' !== $full && false === strpos( $full, '?' ) && preg_match_all( '/./us', $full ) <= 48 ? $full : $home;
	}
}
