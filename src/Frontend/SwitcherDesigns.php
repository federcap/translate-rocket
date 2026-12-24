<?php
/**
 * Ready designs of the language switcher.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Languages;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: «many more switcher designs and customisations, in the burger menu too»). A profile with
 * «design» set is drawn here; without it (every site set up before this version) Switcher draws it exactly as before.
 *
 * Every design is a list of real links. The ones that open are a <details>, so they work with no JavaScript;
 * switcher-designs.js only adds the comforts (Esc, click outside, focus, search, a place that is never cut off).
 */
class SwitcherDesigns {

	/** Settings of a profile that did not exist before the designs: a profile without them is drawn as before. */
	const KEYS = array( 'design', 'design_phone', 'parts', 'names', 'order', 'hidden', 'cur_text', 'cur_bg', 'flag_shape', 'flag_size', 'gap', 'pad', 'btn', 'search', 'dark', 'dark_text', 'dark_bg', 'dark_border', 'dark_hover', 'burger_form', 'burger_pos', 'burger_after', 'phone_float' );

	/** What can stand next to each other in a language: flag, own name, name in the visitor's language, English name, code. */
	const PARTS = array( 'flag', 'native', 'page', 'english', 'code' );

	/** The forms offered inside a phone (burger) menu. */
	const BURGER = array( 'flags', 'list', 'pills', 'segmented', 'codes', 'accordion', 'sheet', 'window' );

	/**
	 * The CSS files needed so far on this page: true once printed.
	 *
	 * @var array<string,bool>
	 */
	private static $css_done = array();

	/**
	 * The designs. kind: inline (all the languages in view) | popup (a button opens a list) | accordion (it opens in
	 * place) | dialog (a button opens a window). parts: what a language shows unless the owner chooses. max: how many
	 * languages fit in a header or in a floating box; with more, the design opens from a button there.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		return array(
			'pills'     => array( 'kind' => 'inline', 'parts' => array( 'flag', 'native' ), 'max' => 4, 'radius' => '999', 'shadow' => 'none' ),
			'segmented' => array( 'kind' => 'inline', 'parts' => array( 'native' ), 'max' => 4, 'radius' => '10', 'shadow' => 'none' ),
			'tabs'      => array( 'kind' => 'inline', 'parts' => array( 'native' ), 'max' => 4, 'radius' => '0', 'shadow' => 'none' ),
			'text'      => array( 'kind' => 'inline', 'parts' => array( 'native' ), 'max' => 4, 'radius' => '0', 'shadow' => 'none' ),
			'codes'     => array( 'kind' => 'inline', 'parts' => array( 'code' ), 'max' => 8, 'radius' => '0', 'shadow' => 'none' ),
			'flags'     => array( 'kind' => 'inline', 'parts' => array( 'flag' ), 'max' => 8, 'radius' => '999', 'shadow' => 'none', 'shape' => 'circle' ),
			'toggle'    => array( 'kind' => 'inline', 'parts' => array( 'code' ), 'max' => 2, 'radius' => '999', 'shadow' => 'none' ),
			'cards'     => array( 'kind' => 'inline', 'parts' => array( 'flag', 'native', 'page' ), 'max' => 0, 'radius' => '12', 'shadow' => 'none' ),
			'columns'   => array( 'kind' => 'inline', 'parts' => array( 'flag', 'native' ), 'max' => 0, 'radius' => '6', 'shadow' => 'none' ),
			'list'      => array( 'kind' => 'inline', 'parts' => array( 'flag', 'native' ), 'max' => 0, 'radius' => '0', 'shadow' => 'none' ),
			'dropdown'  => array( 'kind' => 'popup', 'parts' => array( 'flag', 'native' ), 'btn' => 'current', 'radius' => '10', 'shadow' => 'medium' ),
			'chip'      => array( 'kind' => 'popup', 'parts' => array( 'flag', 'native', 'code' ), 'btn' => 'code', 'radius' => '18', 'shadow' => 'medium', 'shape' => 'circle' ),
			'globe'     => array( 'kind' => 'popup', 'parts' => array( 'native', 'code' ), 'btn' => 'globe', 'radius' => '12', 'shadow' => 'medium' ),
			'edge'      => array( 'kind' => 'popup', 'parts' => array( 'flag', 'native' ), 'btn' => 'globe_code', 'radius' => '12', 'shadow' => 'medium' ),
			'accordion' => array( 'kind' => 'accordion', 'parts' => array( 'flag', 'native' ), 'btn' => 'current', 'radius' => '10', 'shadow' => 'none' ),
			'window'    => array( 'kind' => 'dialog', 'parts' => array( 'flag', 'native', 'page' ), 'btn' => 'globe_name', 'radius' => '12', 'shadow' => 'none' ),
			'drawer'    => array( 'kind' => 'dialog', 'parts' => array( 'flag', 'native', 'page' ), 'btn' => 'globe_code', 'radius' => '12', 'shadow' => 'none' ),
			'sheet'     => array( 'kind' => 'dialog', 'parts' => array( 'flag', 'native' ), 'btn' => 'current', 'radius' => '18', 'shadow' => 'none' ),
		);
	}

	/**
	 * A known design, or '' (the classic layouts).
	 *
	 * @param mixed $key Design.
	 */
	public static function clean( $key ): string {
		$key = is_string( $key ) ? $key : '';
		return isset( self::all()[ $key ] ) ? $key : '';
	}

	/**
	 * Is anything of this profile drawn here?
	 *
	 * @param array<string,mixed> $s Profile.
	 */
	public static function used( array $s ): bool {
		return '' !== self::clean( $s['design'] ?? '' ) || '' !== self::clean( $s['design_phone'] ?? '' );
	}

	/**
	 * Default with the profile over it. The settings born with the designs never come from Default: a profile saved
	 * before them stays as it was when a design is chosen for Default.
	 *
	 * @param array<string,mixed> $d Default profile.
	 * @param array<string,mixed> $p The profile.
	 * @return array<string,mixed>
	 */
	public static function over( array $d, array $p ): array {
		return array_merge( array_diff_key( $d, array_flip( self::KEYS ) ), $p );
	}

	/**
	 * The owner's order, without the languages kept out of the switcher. The language being read always stays.
	 *
	 * @param string[]            $langs   Languages.
	 * @param string              $current Language of the page.
	 * @param array<string,mixed> $s       Profile.
	 * @return string[]
	 */
	public static function arrange( array $langs, string $current, array $s ): array {
		$order = array_values( array_filter( (array) ( $s['order'] ?? array() ), 'is_string' ) );
		if ( $order ) {
			$langs = array_values( array_unique( array_merge( array_values( array_intersect( $order, $langs ) ), $langs ) ) );
		}
		$hidden = array_filter( (array) ( $s['hidden'] ?? array() ), 'is_string' );
		if ( $hidden ) {
			$langs = array_values(
				array_filter(
					$langs,
					static function ( $l ) use ( $hidden, $current ) {
						return $l === $current || ! in_array( $l, $hidden, true );
					}
				)
			);
		}
		return $langs;
	}

	/**
	 * «Inglese» for English on an Italian page. Needs PHP's intl extension: '' where it is missing.
	 *
	 * @param string $code Language to name.
	 * @param string $in   Language of the page.
	 */
	public static function name_in( string $code, string $in ): string {
		if ( ! class_exists( '\Locale' ) ) {
			return '';
		}
		$map = array(
			'zh-tw' => 'zh-Hant',
			'no'    => 'nb',
		);
		$n   = (string) \Locale::getDisplayName( $map[ $code ] ?? self::tag( $code ), self::tag( $in ) );
		if ( '' === $n || 0 === strcasecmp( str_replace( '_', '-', $n ), $code ) ) {
			return '';
		}
		// A list of names starts with a capital, whatever the language does inside a sentence (Georgian has none).
		if ( 0 === strpos( $in, 'ka' ) || ! function_exists( 'mb_strtoupper' ) ) {
			return $n;
		}
		return mb_strtoupper( mb_substr( $n, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $n, 1, null, 'UTF-8' );
	}

	/**
	 * The name of a language as the profile wants it, for the classic layouts too.
	 *
	 * @param string              $name    The name chosen so far.
	 * @param string              $code    Language.
	 * @param string              $current Language of the page.
	 * @param array<string,mixed> $s       Profile.
	 */
	public static function name( string $name, string $code, string $current, array $s ): string {
		if ( 'page' !== ( $s['names'] ?? '' ) ) {
			return $name;
		}
		$n = self::name_in( $code, $current );
		return '' !== $n ? $n : $name;
	}

	/**
	 * A language tag for lang and hreflang: pt-br → pt-BR.
	 *
	 * @param string $code Language.
	 */
	public static function tag( string $code ): string {
		$p = explode( '-', strtolower( $code ), 2 );
		return isset( $p[1] ) ? $p[0] . '-' . ( 2 === strlen( $p[1] ) ? strtoupper( $p[1] ) : ucfirst( $p[1] ) ) : $p[0];
	}

	/**
	 * The design really drawn: too many languages for a header or a floating box, a two-language switch with three
	 * languages, an edge tab that is not floating. The Switcher screen says the same thing in words.
	 *
	 * @param string $design Chosen design.
	 * @param int    $n      Languages.
	 * @param string $place  page | foot | spot | float | bar | burger.
	 */
	public static function resolve( string $design, int $n, string $place ): string {
		$all = self::all();
		if ( ! isset( $all[ $design ] ) ) {
			return '';
		}
		if ( 'toggle' === $design && 2 !== $n ) {
			$design = 'segmented';
		}
		if ( 'edge' === $design && 'float' !== $place ) {
			$design = 'burger' === $place ? 'accordion' : 'dropdown';
		}
		if ( in_array( $place, array( 'bar', 'float' ), true ) ) {
			$kind = $all[ $design ]['kind'];
			if ( 'accordion' === $kind || ( 'inline' === $kind && $n > $all[ $design ]['max'] ) ) {
				return 'dropdown';
			}
		}
		return $design;
	}

	/**
	 * The form of the languages in the phone menu when the owner did not choose one: what is easiest to touch there.
	 *
	 * @param string $design Design of the header.
	 */
	public static function burger_auto( string $design ): string {
		$map = array(
			'dropdown' => 'accordion',
			'chip'     => 'accordion',
			'globe'    => 'accordion',
			'edge'     => 'accordion',
			'cards'    => 'list',
			'columns'  => 'list',
			'text'     => 'list',
			'tabs'     => 'segmented',
			'drawer'   => 'sheet',
		);
		return $map[ $design ] ?? $design;
	}

	/**
	 * The switcher of a profile: one design, or one for the computer and one for the phone.
	 *
	 * @param array<int,array<string,mixed>> $entries Languages (Switcher::entries()).
	 * @param array<string,mixed>            $s       Profile.
	 * @param string                         $place   See resolve().
	 * @param string                         $classic The classic layout, when only the phone has a design.
	 */
	public static function html( array $entries, array $s, string $place, string $classic = '' ): string {
		$n = count( $entries );
		if ( $n < 2 ) {
			return '';
		}
		$d = self::resolve( self::clean( $s['design'] ?? '' ), $n, $place );
		$m = self::clean( $s['design_phone'] ?? '' );
		$m = '' === $m ? $d : self::resolve( $m, $n, $place );
		if ( $d === $m ) {
			return self::one( $entries, $s, $d, $place );
		}
		self::need( array( 'base' ) );
		return '<div class="trrsw-wide">' . ( '' === $d ? $classic : self::one( $entries, $s, $d, $place ) ) . '</div>'
			. '<div class="trrsw-narrow">' . self::one( $entries, $s, $m, $place ) . '</div>';
	}

	/**
	 * One design.
	 *
	 * @param array<int,array<string,mixed>> $entries Languages.
	 * @param array<string,mixed>            $s       Profile.
	 * @param string                         $design  Design, already resolved.
	 * @param string                         $place   See resolve().
	 */
	public static function one( array $entries, array $s, string $design, string $place ): string {
		$def = self::all()[ $design ] ?? null;
		if ( null === $def || count( $entries ) < 2 ) {
			return '';
		}
		$kind = $def['kind'];
		self::need( 'inline' === $kind ? array( 'base', $design ) : array( 'base', 'popup', $design ) );
		if ( 'inline' !== $kind || 'float' === $place ) {
			self::script();
		}
		$current = $entries[0];
		foreach ( $entries as $e ) {
			if ( ! empty( $e['current'] ) ) {
				$current = $e;
			}
		}
		$parts  = self::parts( $s, $design );
		$shape  = (string) ( $s['flag_shape'] ?? '' );
		$shape  = in_array( $shape, array( 'rect', 'rounded', 'square', 'circle' ), true ) ? $shape : (string) ( $def['shape'] ?? 'rect' );
		$fx     = (string) ( $s['hover_fx'] ?? 'none' );
		$anim   = (string) ( $s['animation'] ?? 'fade' );
		$class  = 'trrsw trrsw-d-' . $design . ' trrsw-k-' . $kind . ' trrsw-at-' . $place . ' trrsw-flag-' . $shape;
		$class .= in_array( $fx, array( 'lift', 'grow', 'underline' ), true ) ? ' trrsw-fx-' . $fx : '';
		$class .= in_array( $anim, array( 'fade', 'slide', 'scale' ), true ) && 'inline' !== $kind ? ' trrsw-an-' . $anim : '';
		$menu   = in_array( $place, array( 'bar', 'burger' ), true );
		if ( 'toggle' === $design ) {
			$in = self::toggle( $entries, $current, $parts );
		} else {
			// Inside a menu the list is made of divs: themes hide or move every nested <ul> of a menu.
			$t     = $menu ? 'div' : 'ul';
			$hide  = 'hide' === ( $s['current'] ?? 'show' );
			$items = '';
			foreach ( $entries as $e ) {
				if ( $hide && ! empty( $e['current'] ) ) {
					continue;
				}
				$items .= self::item( $e, $current, $parts, $menu ? 'div' : 'li' );
			}
			$dv = (string) ( $s['divider'] ?? 'none' );
			$dv = 'codes' === $design ? ' trrsw-dv-' . ( in_array( $dv, array( 'pipe', 'bullet', 'dot', 'slash', 'dash' ), true ) ? $dv : 'slash' ) : '';
			$in = '<' . $t . ' class="trrsw-l' . $dv . '" role="list">' . $items . '</' . $t . '>';
		}
		if ( 'inline' !== $kind ) {
			$in = self::opening( $in, $s, $def, $design, $current, count( $entries ), $place );
		}
		return '<div class="' . esc_attr( $class ) . '" role="' . ( $menu ? 'group' : 'navigation' ) . '" aria-label="' . esc_attr__( 'Languages', 'translate-rocket' ) . '" translate="no" data-trr-switcher="1">' . $in . '</div>';
	}

	/**
	 * The floating switcher: in a corner, in a place of its own, or a tab at the edge of the screen.
	 *
	 * @param array<int,array<string,mixed>> $entries Languages.
	 * @param array<string,mixed>            $s       Profile (Default).
	 * @param string                         $pos     bottom-right, … or custom.
	 * @param string                         $style   Inline position of «custom».
	 * @param bool                           $phone   Only on phones (the phone menu could not take the languages).
	 * @param string                         $classic Classic layout for the computer, when only the phone has a design.
	 */
	public static function floating( array $entries, array $s, string $pos, string $style, bool $phone, string $classic ): string {
		$n = count( $entries );
		if ( $n < 2 ) {
			return '';
		}
		$d    = self::resolve( self::clean( $s['design'] ?? '' ), $n, 'float' );
		$m    = self::clean( $s['design_phone'] ?? '' );
		$m    = '' === $m ? $d : self::resolve( $m, $n, 'float' );
		$attr = '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';
		$box  = static function ( string $design, string $more ) use ( $entries, $s, $pos, $attr, $phone ): string {
			$more .= $phone ? ' trrsw-only-phone' : '';
			if ( 'edge' === $design ) {
				$left = false !== strpos( $pos, 'left' ) || ( 'custom' === $pos && false !== strpos( $attr, 'right:auto' ) );
				$open = '<div class="trrsw-edge trrsw-edge-' . ( $left ? 'left' : 'right' ) . ' trrocket-sw-default' . $more . '" translate="no">';
			} else {
				$open = '<div class="trrsw-float trrsw-pos-' . esc_attr( $pos ) . ' trrocket-sw-default' . $more . '" translate="no"' . $attr . '>';
			}
			return self::kses( $open . self::one( $entries, $s, $design, 'float' ) . '</div>' );
		};
		if ( $d === $m ) {
			return $box( $d, '' );
		}
		if ( $phone ) {
			return $box( $m, '' );
		}
		self::need( array( 'base' ) );
		$wide = '' !== $d ? $box( $d, ' trrsw-wide' )
			: self::kses( '<div class="trrsw-wide"><div class="trrocket-floating' . ( 'dropdown' === ( $s['type'] ?? '' ) ? ' trrocket-floating-dd' . ( 0 === strpos( $pos, 'bottom' ) || false !== strpos( $attr, 'bottom:' ) ? ' trrocket-dd-up' : '' ) : '' ) . ' trrocket-sw-default trrocket-pos-' . esc_attr( $pos ) . '" translate="no"' . $attr . '>' . $classic . '</div></div>' );
		return $wide . $box( $m, ' trrsw-narrow' );
	}

	/**
	 * The live preview of the Switcher screen: the design as it is in the chosen place, on a computer or on a phone.
	 *
	 * @param array<int,array<string,mixed>> $entries Languages.
	 * @param array<string,mixed>            $s       Profile, saved or not.
	 * @param string                         $view    desktop | phone.
	 * @return array{html:string,css:string}|null Null: a classic layout.
	 */
	public static function preview( array $entries, array $s, string $view ): ?array {
		$phone = 'phone' === $view;
		$place = ! empty( $s['floating'] ) ? 'float' : ( ! empty( $s['footer_row'] ) ? 'foot' : ( ! empty( $s['in_menu'] ) ? ( $phone ? 'burger' : 'bar' ) : 'page' ) );
		$d     = self::clean( $s['design'] ?? '' );
		if ( 'burger' === $place || 'bar' === $place ) {
			$d = SwitcherMenu::handles( $s ) ? SwitcherMenu::designs( $s, count( $entries ) )[ $place ] : '';
		} else {
			$m = self::clean( $s['design_phone'] ?? '' );
			$d = self::resolve( $phone && '' !== $m ? $m : $d, count( $entries ), $place );
		}
		if ( '' === $d ) {
			return null;
		}
		$css = '';
		foreach ( array_merge( array( 'base' ), 'inline' === self::all()[ $d ]['kind'] ? array() : array( 'popup' ), array( $d ), 'burger' === $place ? array( 'menu' ) : array() ) as $f ) {
			$css .= self::css_file( $f );
		}
		return array(
			'html' => self::kses( self::one( $entries, $s, $d, $place ) ),
			'css'  => $css . self::vars( '.trrocket-sw-preview', $s ) . '.trrocket-sw-preview{width:100%;}.trrsw-d-edge .trrsw-b{border-radius:12px 0 0 12px!important;}' . ( 'burger' === $place ? '#trr-root{width:100%;}' : '' ),
		);
	}

	/**
	 * What a language shows: the owner's choice, or the design's own.
	 *
	 * @param array<string,mixed> $s      Profile.
	 * @param string              $design Design.
	 * @return string[]
	 */
	public static function parts( array $s, string $design ): array {
		$p = array_values( array_intersect( self::PARTS, array_filter( (array) ( $s['parts'] ?? array() ), 'is_string' ) ) );
		if ( $p ) {
			return $p;
		}
		$p = self::all()[ $design ]['parts'];
		// «Language names» chosen for the whole profile: the design's own name follows it.
		$names = (string) ( $s['names'] ?? '' );
		$names = '' === $names && ! empty( $s['english_names'] ) ? 'english' : $names;
		if ( in_array( $names, array( 'page', 'english' ), true ) ) {
			$p = array_map(
				static function ( $x ) use ( $names ) {
					return 'native' === $x ? $names : $x;
				},
				$p
			);
		}
		return array_values( array_unique( $p ) );
	}

	/**
	 * One language: a real link, the current one too (with aria-current).
	 *
	 * @param array<string,mixed> $e       Language.
	 * @param array<string,mixed> $current The language being read.
	 * @param string[]            $parts   What to show.
	 * @param string              $tag     li | div.
	 */
	private static function item( array $e, array $current, array $parts, string $tag ): string {
		$lang = esc_attr( self::tag( (string) $e['code'] ) );
		return '<' . $tag . ' class="trrsw-i"' . ( 'div' === $tag ? ' role="listitem"' : '' ) . ' data-q="' . esc_attr( self::words( $e, $current ) ) . '">'
			. '<a class="trrsw-a" href="' . esc_url( (string) $e['href'] ) . '" hreflang="' . $lang . '" lang="' . $lang . '"' . ( ! empty( $e['current'] ) ? ' aria-current="true"' : '' ) . '>'
			. self::label( $e, $current, $parts ) . '</a></' . $tag . '>';
	}

	/**
	 * The words a visitor may search a language by.
	 *
	 * @param array<string,mixed> $e       Language.
	 * @param array<string,mixed> $current The language being read.
	 */
	private static function words( array $e, array $current ): string {
		$code = (string) $e['code'];
		return implode( ' ', array_unique( array_filter( array( Languages::label( $code ), Languages::english_label( $code ), self::name_in( $code, (string) $current['code'] ), $code ) ) ) );
	}

	/**
	 * Flag, names and code of a language.
	 *
	 * @param array<string,mixed> $e       Language.
	 * @param array<string,mixed> $current The language being read.
	 * @param string[]            $parts   What to show.
	 */
	private static function label( array $e, array $current, array $parts ): string {
		$code  = (string) $e['code'];
		$here  = (string) $current['code'];
		$names = array();
		if ( in_array( 'native', $parts, true ) ) {
			$names[ Languages::label( $code ) ] = self::tag( $code );
		}
		if ( in_array( 'page', $parts, true ) ) {
			$n = self::name_in( $code, $here );
			if ( '' !== $n ) {
				$names += array( $n => self::tag( $here ) );
			} elseif ( ! $names ) {
				$names[ Languages::label( $code ) ] = self::tag( $code );
			}
		}
		if ( in_array( 'english', $parts, true ) ) {
			$names += array( Languages::english_label( $code ) => 'en' );
		}
		$out = '';
		if ( in_array( 'flag', $parts, true ) ) {
			$out .= '<span class="trrsw-f" aria-hidden="true">' . ( '' !== (string) $e['svg'] ? $e['svg'] : esc_html( (string) $e['emoji'] ) ) . '</span>';
		}
		$i = 0;
		$t = '';
		foreach ( $names as $n => $l ) {
			$t .= '<span class="' . ( $i++ ? 'trrsw-n2' : 'trrsw-n' ) . '" lang="' . esc_attr( $l ) . '" dir="auto">' . esc_html( (string) $n ) . '</span>';
		}
		if ( '' !== $t ) {
			$out .= '<span class="trrsw-t">' . $t . '</span>';
		}
		if ( in_array( 'code', $parts, true ) ) {
			$out .= '<span class="trrsw-c"' . ( $names ? ' aria-hidden="true"' : '' ) . '>' . esc_html( Switcher::short_code( $e ) ) . '</span>';
		}
		if ( ! $names ) { // a flag or two letters say little to a screen reader
			$out .= '<span class="trrsw-sr"> ' . esc_html( Languages::label( $code ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * Two languages: one link to the other one, drawn as a switch.
	 *
	 * @param array<int,array<string,mixed>> $entries Two languages.
	 * @param array<string,mixed>            $current The language being read.
	 * @param string[]                       $parts   What to show.
	 */
	private static function toggle( array $entries, array $current, array $parts ): string {
		$second = (string) $entries[0]['code'] !== (string) $current['code'];
		$other  = $second ? $entries[0] : $entries[1];
		$side   = array();
		foreach ( $entries as $e ) {
			$side[] = '<span class="trrsw-side' . ( ! empty( $e['current'] ) ? ' is-on' : '' ) . '">' . self::label( $e, $current, $parts ) . '</span>';
		}
		$lang = esc_attr( self::tag( (string) $other['code'] ) );
		return '<a class="trrsw-a trrsw-tg' . ( $second ? ' is-second' : '' ) . '" href="' . esc_url( (string) $other['href'] ) . '" hreflang="' . $lang . '" lang="' . $lang . '" aria-label="' . esc_attr( Languages::label( (string) $other['code'] ) . ' (' . Switcher::short_code( $entries[0] ) . ' / ' . Switcher::short_code( $entries[1] ) . ')' ) . '">'
			. $side[0] . '<span class="trrsw-track" aria-hidden="true"><span class="trrsw-knob"></span></span>' . $side[1] . '</a>';
	}

	/**
	 * The button and what it opens.
	 *
	 * @param string              $list    The languages.
	 * @param array<string,mixed> $s       Profile.
	 * @param array<string,mixed> $def     Design.
	 * @param string              $design  Its name.
	 * @param array<string,mixed> $current The language being read.
	 * @param int                 $n       Languages.
	 * @param string              $place   See resolve().
	 */
	private static function opening( string $list, array $s, array $def, string $design, array $current, int $n, string $place ): string {
		$dialog = 'dialog' === $def['kind'];
		$btn    = (string) ( $s['btn'] ?? '' );
		$btn    = '' !== $btn ? $btn : (string) $def['btn'];
		$word   = trim( (string) ( $s['dd_label_text'] ?? '' ) );
		$word   = '<span class="trrsw-t">' . esc_html( '' !== $word ? $word : __( 'Language', 'translate-rocket' ) ) . '</span>';
		$globe  = '<span class="trrsw-g" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.9 5.6 3.9 9s-1.3 6.4-3.9 9c-2.6-2.6-3.9-5.6-3.9-9S9.4 5.600 12 3z"/></svg></span>';
		$names  = array_values( array_intersect( array( 'native', 'page', 'english' ), self::parts( $s, 'dropdown' ) ) );
		$name   = $names[0] ?? 'native';
		$now    = '<span class="trrsw-sr"> ' . esc_html( (string) $current['name'] ) . '</span>';
		switch ( $btn ) {
			case 'code':
				$in = self::label( $current, $current, array( 'flag', 'code' ) );
				break;
			case 'word':
				$in = $word . $now;
				break;
			case 'globe':
				$in = $globe . $now;
				break;
			case 'globe_code':
				$in = $globe . self::label( $current, $current, array( 'code' ) );
				break;
			case 'globe_name':
				$in = $globe . self::label( $current, $current, array( $name ) );
				break;
			case 'globe_word':
				$in = $globe . $word . $now;
				break;
			default:
				$btn = 'current';
				$in  = self::label( $current, $current, array( 'flag', $name ) );
		}
		$no_caret = ( array_key_exists( 'dd_caret', $s ) && empty( $s['dd_caret'] ) ) || 'globe' === $btn || 'edge' === $design || in_array( $design, array( 'window', 'drawer' ), true );
		$caret    = $no_caret ? '' : '<span class="trrsw-caret" aria-hidden="true"><svg viewBox="0 0 10 6" width="10" height="6"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
		$find     = (string) ( $s['search'] ?? 'auto' );
		$find     = 'on' === $find || ( 'off' !== $find && $n >= 10 );
		$inner    = '';
		if ( $dialog ) {
			$inner .= '<div class="trrsw-head"><span class="trrsw-title">' . esc_html__( 'Choose your language', 'translate-rocket' ) . '</span>'
				. '<button type="button" class="trrsw-x" hidden aria-label="' . esc_attr__( 'Close', 'translate-rocket' ) . '"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></div>';
		}
		if ( $find ) {
			$inner .= '<input type="search" class="trrsw-q" hidden autocomplete="off" aria-label="' . esc_attr__( 'Search a language', 'translate-rocket' ) . '" placeholder="' . esc_attr__( 'Search a language', 'translate-rocket' ) . '">';
		}
		$inner .= $list;
		if ( $find ) {
			$inner .= '<p class="trrsw-none" role="status" hidden>' . esc_html__( 'No language found', 'translate-rocket' ) . '</p>';
		}
		$tag   = $dialog ? 'dialog' : 'div';
		$attr  = $dialog ? ' open aria-label="' . esc_attr__( 'Choose your language', 'translate-rocket' ) . '"' : '';
		$hover = 'popup' === $def['kind'] && 'hover' === ( $s['dd_trigger'] ?? 'click' ) && 'burger' !== $place;
		return '<details class="trrsw-p"' . ( $hover ? ' data-hover="1"' : '' ) . '><summary class="trrsw-b trrsw-b-' . esc_attr( $btn ) . '">'
			. '<span class="trrsw-sr">' . esc_html__( 'Choose your language', 'translate-rocket' ) . ': </span>' . $in . $caret . '</summary>'
			. '<' . $tag . ' class="trrsw-panel"' . $attr . '>' . $inner . '</' . $tag . '></details>';
	}

	/*
	 * ---------------------------------------------------------------------
	 * CSS and script: only what this page uses.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The markup being drawn needs these files.
	 *
	 * @param string[] $files Names in assets/css/switcher/.
	 */
	public static function need( array $files ): void {
		foreach ( $files as $f ) {
			if ( ! isset( self::$css_done[ $f ] ) ) {
				self::$css_done[ $f ] = false;
			}
		}
	}

	/**
	 * The files a profile needs in a place.
	 *
	 * @param array<string,mixed> $s     Profile.
	 * @param int                 $n     Languages.
	 * @param string              $place See resolve().
	 * @return string[]
	 */
	public static function files( array $s, int $n, string $place ): array {
		$out = array();
		foreach ( array( $s['design'] ?? '', $s['design_phone'] ?? '' ) as $d ) {
			$d = self::resolve( self::clean( $d ), $n, $place );
			if ( '' !== $d ) {
				$out = array_merge( $out, 'inline' === self::all()[ $d ]['kind'] ? array( 'base', $d ) : array( 'base', 'popup', $d ) );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The CSS asked for and not printed yet. It counts as printed from here on.
	 */
	public static function css_pending(): string {
		$out = '';
		foreach ( self::$css_done as $f => $done ) {
			if ( ! $done ) {
				self::$css_done[ $f ] = true;
				$out                 .= self::css_file( (string) $f );
			}
		}
		return $out;
	}

	/**
	 * A <style> with what the markup just drawn needs and the head did not have (a shortcode in a widget): it goes
	 * right before the markup, so nothing is ever seen without its style. Before the head is printed there is nothing
	 * to do: Switcher::assets() finds the list.
	 */
	public static function css_late(): string {
		$editor = is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( ! $editor && ! did_action( 'wp_enqueue_scripts' ) ) {
			return '';
		}
		$css = self::css_pending();
		return '' === $css ? '' : '<style>' . $css . '</style>';
	}

	/**
	 * One file, small and stronger than the theme. Menus, headers and buttons are where themes write their heaviest
	 * rules: everything but the variables is !important, so a design looks the same in every theme.
	 *
	 * @param string $name File name without extension.
	 */
	public static function css_file( string $name ): string {
		static $memo = array();
		if ( isset( $memo[ $name ] ) ) {
			return $memo[ $name ];
		}
		$file = TRROCKET_PATH . 'assets/css/switcher/' . sanitize_file_name( $name ) . '.css';
		$css  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.
		$css  = (string) preg_replace( array( '#/\*.*?\*/#s', '/\s+/', '/\s*([{};])\s*/' ), array( '', ' ', '$1' ), $css );
		$out  = '';
		// Inside @keyframes «!important» is not allowed: those blocks pass as they are.
		foreach ( (array) preg_split( '/(@keyframes [a-z-]+\{(?:[^{}]*\{[^{}]*\})*\})/', $css, -1, PREG_SPLIT_DELIM_CAPTURE ) as $piece ) {
			$out .= 0 === strpos( (string) $piece, '@keyframes' ) ? $piece : preg_replace( '/(?<=[{;])((?!--)-?[a-z-]+:[^;{}]+)(?=;)/', '$1!important', (string) $piece );
		}
		$memo[ $name ] = trim( $out );
		return $memo[ $name ];
	}

	/**
	 * The script of the designs that open, float or live in a menu.
	 */
	public static function script(): void {
		if ( ! is_admin() ) {
			wp_enqueue_script( 'trrocket-switcher-designs', TRROCKET_URL . 'assets/js/switcher-designs.js', array(), Plugin::asset_ver( 'assets/js/switcher-designs.js' ), true );
		}
	}

	/**
	 * A colour the CSS can take, or ''.
	 *
	 * @param mixed $c Colour.
	 */
	public static function colour( $c ): string {
		$c = is_string( $c ) ? trim( $c ) : '';
		return preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([0-9.,\s%]+\)|[a-z]+)$/i', $c ) ? $c : '';
	}

	/**
	 * How light a hex colour is, 0 to 1; -1 when it is not a hex colour.
	 *
	 * @param string $c Colour.
	 */
	public static function light( string $c ): float {
		if ( ! preg_match( '/^rgba\((\d+),(\d+),(\d+)/', Switcher::to_rgba( $c, 1 ), $m ) ) {
			return -1;
		}
		return ( 0.2126 * (int) $m[1] + 0.7152 * (int) $m[2] + 0.0722 * (int) $m[3] ) / 255;
	}

	/**
	 * The owner's choices as CSS variables. What was not chosen is not written: each design has its own look.
	 *
	 * @param string              $scope Selector of the wrapper.
	 * @param array<string,mixed> $s     Profile.
	 */
	public static function vars( string $scope, array $s ): string {
		$v = self::colours( $s );
		if ( ! empty( $s['no_border'] ) ) {
			$v['bw'] = '0px';
		}
		if ( preg_match( '/^\d+(?:\.\d+)?$/', (string) ( $s['font_size'] ?? '' ) ) ) {
			$v['fs'] = $s['font_size'] . 'px';
		}
		$pads = array(
			'compact' => '.75',
			'roomy'   => '1.35',
		);
		if ( isset( $pads[ (string) ( $s['pad'] ?? '' ) ] ) ) {
			$v['p'] = $pads[ (string) $s['pad'] ];
		}
		if ( (int) ( $s['flag_size'] ?? 0 ) > 0 ) {
			$v['fl'] = max( 12, min( 64, (int) $s['flag_size'] ) ) . 'px';
		}
		$out = $v ? $scope . '{' . self::join( $v ) . '}' : '';
		// Corners, shadow and space belong to the design they were chosen for, not to the phone's other one.
		$d = self::clean( $s['design'] ?? '' );
		$d = '' !== $d ? $d : self::clean( $s['design_phone'] ?? '' );
		if ( '' !== $d ) {
			$shadows = array(
				'none'   => 'none',
				'light'  => '0 1px 3px rgba(0,0,0,.14)',
				'medium' => '0 8px 24px rgba(0,0,0,.16)',
				'strong' => '0 14px 40px rgba(0,0,0,.28)',
			);
			$v       = array();
			if ( preg_match( '/^\d+(?:\.\d+)?$/', (string) ( $s['radius'] ?? '' ) ) ) {
				$v['r'] = $s['radius'] . 'px';
			}
			if ( isset( $shadows[ (string) ( $s['shadow'] ?? '' ) ] ) ) {
				$v['sh'] = $shadows[ (string) $s['shadow'] ];
			}
			if ( preg_match( '/^\d{1,2}$/', (string) ( $s['gap'] ?? '' ) ) ) {
				$v['gap'] = $s['gap'] . 'px';
			}
			$out .= $v ? $scope . ' .trrsw-d-' . $d . '{' . self::join( $v ) . '}' : '';
		}
		// Text style, for the whole switcher.
		$t    = '';
		$font = Switcher::font_stacks()[ (string) ( $s['font_family'] ?? '' ) ] ?? '';
		$t   .= '' !== $font ? 'font-family:' . $font . '!important;' : '';
		$t   .= ! empty( $s['uppercase'] ) ? 'text-transform:uppercase!important;letter-spacing:.03em!important;' : '';
		$out .= '' !== $t ? $scope . ' .trrsw{' . $t . '}' : '';
		$out .= 'bold' === ( $s['font_weight'] ?? '' ) ? $scope . ' .trrsw .trrsw-a,' . $scope . ' .trrsw .trrsw-b{font-weight:700!important;}' : '';
		// Dark colours.
		$dark = (string) ( $s['dark'] ?? 'off' );
		if ( 'on' === $dark || 'auto' === $dark ) {
			$v    = self::join(
				array(
					'text' => self::or_else( $s['dark_text'] ?? '', '#f3f4f6' ),
					'hov'  => self::or_else( $s['dark_text'] ?? '', '#ffffff' ),
					'cur'  => 'initial',
					'curd' => self::or_else( $s['dark_bg'] ?? '', '#111827' ),
					'hovd' => 'initial',
					'cbg'  => self::or_else( $s['dark_text'] ?? '', '#f3f4f6' ),
					'bg'   => self::or_else( $s['dark_bg'] ?? '', '#1f2937' ),
					'pbg'  => self::or_else( $s['dark_bg'] ?? '', '#1f2937' ),
					'bd'   => self::or_else( $s['dark_border'] ?? '', '#4b5563' ),
					'hbg'  => self::or_else( $s['dark_hover'] ?? '', '#374151' ),
				)
			);
			$out .= 'on' === $dark ? $scope . '{' . $v . '}' : '@media(prefers-color-scheme:dark){' . $scope . '{' . $v . '}}';
		}
		// The profile shown on one kind of screen only (same breakpoint as the classic layouts).
		$device = (string) ( $s['device'] ?? 'both' );
		if ( 'desktop' === $device ) {
			$out .= '@media(max-width:782.98px){' . $scope . '{display:none !important;}}';
		} elseif ( 'mobile' === $device ) {
			$out .= '@media(min-width:783px){' . $scope . '{display:none !important;}}';
		}
		return $out;
	}

	/**
	 * Colours, made readable where only one of a pair was chosen (white text and no background: a dark list).
	 *
	 * @param array<string,mixed> $s Profile.
	 * @return array<string,string>
	 */
	private static function colours( array $s ): array {
		$v    = array();
		$keys = array(
			'text' => 'text_color',
			'hov'  => 'hover_color',
			'bg'   => 'bg_color',
			'pbg'  => 'menu_bg',
			'hbg'  => 'hover_bg',
			'bd'   => 'border_color',
			'cur'  => 'cur_text',
			'cbg'  => 'cur_bg',
		);
		foreach ( $keys as $k => $key ) {
			$c = self::colour( $s[ $key ] ?? '' );
			if ( '' !== $c ) {
				$v[ $k ] = $c;
			}
		}
		$list = $v['pbg'] ?? $v['bg'] ?? '';
		if ( '' !== $list && ! isset( $v['text'] ) && self::light( $list ) >= 0 ) {
			$v['text'] = self::light( $list ) > 0.5 ? '#1f2937' : '#ffffff';
		} elseif ( '' === $list && isset( $v['text'] ) && self::light( $v['text'] ) > 0.6 ) {
			$v['pbg'] = '#1f2937';
		}
		foreach ( array( 'cbg' => 'cur', 'hbg' => 'hov' ) as $back => $front ) {
			if ( isset( $v[ $back ] ) && ! isset( $v[ $front ] ) && self::light( $v[ $back ] ) >= 0 ) {
				// Readable on that background; the designs without a background do not use it.
				$v[ $front . 'd' ] = self::light( $v[ $back ] ) > 0.5 ? '#111827' : '#ffffff';
			}
		}
		$op = max( 0, min( 100, (int) ( $s['bg_opacity'] ?? 100 ) ) );
		if ( $op < 100 ) {
			$rgba = Switcher::to_rgba( $v['bg'] ?? '#ffffff', $op / 100 );
			if ( '' !== $rgba ) {
				$v['pbg'] = $v['pbg'] ?? $v['bg'] ?? '#ffffff'; // the open list stays solid: it lies over the page's text
				$v['bg']  = $rgba;
			}
		}
		return $v;
	}

	/**
	 * A colour, or another when it is not one.
	 *
	 * @param mixed  $c Colour.
	 * @param string $d Default.
	 */
	private static function or_else( $c, string $d ): string {
		$c = self::colour( $c );
		return '' !== $c ? $c : $d;
	}

	/**
	 * Variables as CSS.
	 *
	 * @param array<string,string> $v name => value.
	 */
	private static function join( array $v ): string {
		$out = '';
		foreach ( $v as $k => $x ) {
			$out .= '--trrsw-' . $k . ':' . $x . ';';
		}
		return $out;
	}

	/**
	 * Flag shape, flag size and the colours of the current language on the CLASSIC layouts: nothing unless chosen.
	 *
	 * @param string              $scope Selector of the wrapper.
	 * @param array<string,mixed> $s     Profile.
	 */
	public static function classic_css( string $scope, array $s ): string {
		$out  = '';
		$size = (int) ( $s['flag_size'] ?? 0 );
		$sh   = (string) ( $s['flag_shape'] ?? '' );
		if ( $size > 0 || in_array( $sh, array( 'rounded', 'square', 'circle' ), true ) ) {
			$w    = $size > 0 ? max( 12, min( 64, $size ) ) : 21;
			$h    = in_array( $sh, array( 'square', 'circle' ), true ) ? $w : (int) round( $w * 2 / 3 );
			$r    = 'circle' === $sh ? '50%' : ( 'rounded' === $sh ? '4px' : '0' );
			$wrap = $scope . ' .trrocket-flag-wrap';
			$out .= $wrap . '{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;overflow:hidden;width:' . $w . 'px;height:' . $h . 'px;border-radius:' . $r . ';}'
				. $wrap . ' .trrocket-flag-svg,' . $wrap . ' svg,' . $wrap . ' img{width:auto;height:' . $h . 'px;max-width:none;flex:0 0 auto;}';
		}
		$now = $scope . ' .trrocket-switcher .trrocket-current>span,' . $scope . ' .trrocket-dd-menu .trrocket-current>span';
		$cur = self::colour( $s['cur_text'] ?? '' );
		$cbg = self::colour( $s['cur_bg'] ?? '' );
		if ( '' !== $cur ) {
			$out .= $now . '{color:' . $cur . ' !important;}';
		}
		if ( '' !== $cbg ) {
			$out .= $now . '{background:' . $cbg . ';border-radius:6px;padding:2px 8px;}';
		}
		return $out;
	}

	/**
	 * The markup of a design, filtered: the rules of the plugin, plus the few tags and attributes only the designs use.
	 *
	 * @param string $html Markup.
	 */
	public static function kses( string $html ): string {
		$r    = \TranslateRocket\Kses::html_rules();
		$more = array(
			'lang'              => true,
			'data-q'            => true,
			'data-hover'        => true,
			'data-trr-switcher' => true,
		);
		foreach ( array( 'div', 'ul', 'li', 'span', 'p', 'a', 'details', 'summary', 'button', 'input' ) as $t ) {
			$r[ $t ] = array_merge( $r[ $t ], $more );
		}
		$r['a']['hreflang']         = true;
		$r['input']['autocomplete'] = true;
		$r['dialog']                = array_merge( $r['div'], array( 'open' => true ) );
		return wp_kses( $html, $r );
	}
}
