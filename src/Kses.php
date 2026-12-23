<?php
/**
 * Late-escaping helpers.
 *
 * The plugin builds its own trusted admin/front-end markup (SVG flags, icons,
 * the logo, the switcher, the visual-editor toolbar, hreflang <link>s) where the
 * dynamic values are already escaped at build time. To satisfy "escape late" with
 * real wp_kses() — instead of phpcs:ignore comments — without stripping legitimate
 * SVG elements, form controls or data-* hooks, these allowlists cover exactly the
 * tags/attributes the plugin emits.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

class Kses {

	/**
	 * Escape trusted plugin HTML that may embed inline SVG, form controls and
	 * data-* hooks. Values inside are already escaped where they are built.
	 *
	 * @param string $markup Assembled markup.
	 * @return string
	 */
	public static function html( $markup ) {
		return wp_kses( (string) $markup, self::html_rules() );
	}

	/**
	 * The HTML+SVG allowlist.
	 *
	 * @return array
	 */
	public static function html_rules() {
		$common = array(
			'class'          => true,
			'id'             => true,
			'style'          => true,
			'title'          => true,
			'hidden'         => true,
			'translate'      => true,
			'dir'            => true,
			'role'           => true,
			'tabindex'       => true,
			'aria-hidden'    => true,
			'aria-label'     => true,
			'aria-expanded'  => true,
			'aria-haspopup'  => true,
			'aria-pressed'   => true,
			'aria-controls'  => true,
			'aria-current'   => true,
			// data-* hooks used by the switcher, visual editor and AI table.
			'data-src'       => true,
			'data-preset'    => true,
			'data-text'      => true,
			'data-bg'        => true,
			'data-border'    => true,
			'data-hover'     => true,
			'data-hoverbg'   => true,
			'data-radius'    => true,
			'data-shadow'    => true,
			'data-opacity'   => true,
			'data-anim'      => true,
			'data-hoverfx'   => true,
			'data-lang'      => true,
			'data-native'    => true,
			'data-en'        => true,
			'data-post'      => true,
			'data-source'    => true,
			'data-val'       => true,
			'data-code'      => true,
			'data-ctx'       => true,
			'data-type'      => true,
			'data-key'       => true,
			'data-nonce'     => true,
			'data-attrs'     => true,
		);
		$svg = array(
			'fill'           => true,
			'stroke'         => true,
			'stroke-width'   => true,
			'stroke-linecap' => true,
			'stroke-linejoin'=> true,
			'stroke-dasharray' => true,
			'opacity'        => true,
			'transform'      => true,
			'style'          => true,
			'class'          => true,
		);
		return array(
			'div'      => $common,
			'details'  => array_merge( $common, array( 'open' => true ) ), // 14/10/2026: «More ▾» in the plugin's header
			'summary'  => $common,
			'span'     => $common,
			'p'        => $common,
			'ul'       => $common,
			'ol'       => $common,
			'li'       => $common,
			'strong'   => $common,
			'b'        => $common,
			'em'       => $common,
			'i'        => $common,
			'small'    => $common,
			'code'     => $common,
			'br'       => array(),
			'hr'       => $common,
			'table'    => $common,
			'thead'    => $common,
			'tbody'    => $common,
			'tr'       => $common,
			'th'       => $common,
			'td'       => $common,
			'h1'       => $common,
			'h2'       => $common,
			'h3'       => $common,
			'h4'       => $common,
			'a'        => $common + array( 'href' => true, 'target' => true, 'rel' => true ),
			'button'   => $common + array( 'type' => true, 'disabled' => true, 'value' => true, 'name' => true ),
			'img'      => $common + array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true, 'decoding' => true, 'srcset' => true ),
			'label'    => $common + array( 'for' => true ),
			'input'    => $common + array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'placeholder' => true, 'min' => true, 'max' => true, 'step' => true, 'readonly' => true ),
			'select'   => $common + array( 'name' => true, 'multiple' => true, 'disabled' => true ),
			'option'   => $common + array( 'value' => true, 'selected' => true, 'disabled' => true ),
			'textarea' => $common + array( 'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'readonly' => true ),
			// Inline SVG (flags, icons, logo). Attribute names are compared lower-case by wp_kses.
			'svg'            => $common + array( 'width' => true, 'height' => true, 'viewbox' => true, 'xmlns' => true, 'xmlns:xlink' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'stroke-dasharray' => true, 'focusable' => true, 'preserveaspectratio' => true ),
			'g'              => $svg,
			'path'           => $svg + array( 'd' => true, 'fill-rule' => true, 'clip-rule' => true ),
			'rect'           => $svg + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
			'circle'         => $svg + array( 'cx' => true, 'cy' => true, 'r' => true ),
			'ellipse'        => $svg + array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
			'line'           => $svg + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
			'polyline'       => $svg + array( 'points' => true ),
			'polygon'        => $svg + array( 'points' => true ),
			'defs'           => array(),
			'clippath'       => array( 'id' => true ),
			'lineargradient' => array( 'id' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'gradientunits' => true, 'gradienttransform' => true ),
			'radialgradient' => array( 'id' => true, 'cx' => true, 'cy' => true, 'r' => true, 'fx' => true, 'fy' => true, 'gradientunits' => true ),
			'stop'           => array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true, 'style' => true ),
			'text'           => $svg + array( 'x' => true, 'y' => true, 'dx' => true, 'dy' => true, 'text-anchor' => true, 'dominant-baseline' => true, 'font-family' => true, 'font-weight' => true, 'font-size' => true, 'letter-spacing' => true ),
			'tspan'          => $svg + array( 'x' => true, 'y' => true, 'dx' => true, 'dy' => true ),
			'use'            => array( 'href' => true, 'xlink:href' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true ),
		);
	}

	/**
	 * Sanitize an imported translation string. Imported values (a Weglot CSV,
	 * another plugin's tables) are not authored by hand and are later fed to
	 * the gettext layer raw, so they must never carry executable markup. Only
	 * the inline formatting a real translation needs is kept — scripts, form
	 * controls, SVG, iframes, the style attribute and event handlers are all
	 * removed (wp_kses always strips on* handlers and javascript: URLs too).
	 *
	 * @param string $translation Untrusted translation text.
	 * @return string
	 */
	public static function translation( $translation ) {
		return \TranslateRocket\Frontend\InlineText::unmask_parts( wp_kses( \TranslateRocket\Frontend\InlineText::mask_parts( (string) $translation ), self::translation_rules() ) );
	}


	/**
	 * A translation cleaned against its original (security audit, 7/10/2026): it may only carry
	 * the inline formatting of translation_rules() plus the tags and attributes the ORIGINAL
	 * already has. Whatever channel it came from (AI, import, paste, a partner plugin), a
	 * translation can never add a script, an event handler or a tag the source never had.
	 *
	 * @param string $original    Source text.
	 * @param string $translation Untrusted translation.
	 */
	public static function like_original( $original, $translation ) {
		$translation = (string) $translation;
		if ( false === strpos( $translation, '<' ) ) {
			return $translation; // no tag: nothing to strip (kses would also turn a bare «&» into «&amp;»)
		}
		$rules = self::translation_rules();
		if ( preg_match_all( '/<([a-z][a-z0-9-]*)\b([^>]*)>/i', (string) $original, $tags, PREG_SET_ORDER ) ) {
			foreach ( $tags as $t ) {
				$name = strtolower( $t[1] );
				if ( in_array( $name, array( 'script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'base', 'form' ), true ) ) {
					continue;
				}
				$attrs = isset( $rules[ $name ] ) ? $rules[ $name ] : array();
				if ( preg_match_all( '/\s([a-z][a-z0-9_:-]*)\s*=/i', $t[2], $names ) ) {
					foreach ( $names[1] as $n ) {
						$n = strtolower( $n );
						if ( 0 !== strpos( $n, 'on' ) ) {
							$attrs[ $n ] = true;
						}
					}
				}
				$rules[ $name ] = $attrs;
			}
		}
		// Only the tags go through kses, one by one: the text around them stays byte for byte
		// («&», a lone «<» or «>» in «5 < 7 > 3» — kses would turn them into entities, and the
		// engine escapes text itself). A comment could swallow what follows it: dropped.
		$masked = \TranslateRocket\Frontend\InlineText::mask_parts( $translation );
		$masked = (string) preg_replace( '/<!--[\s\S]*?(?:-->|$)/', '', $masked );
		$clean  = static function ( $m ) use ( $rules, $original ) {
			// 4/11/2026 (translaterocket.com stuck at 99,9%): a tag written letter for letter in the
			// original is not new markup: it is the text of a code example («<link rel="alternate"
			// hreflang="it" …>» in an article about hreflang, and in its meta description), shown on
			// the page as it is. Stripping it emptied the translation, refused forever. Not for the
			// tags whose CONTENT runs or loads (script, style…): there the danger is what a
			// translation puts between the two tags, and copying the tags would let it through.
			if ( false !== strpos( (string) $original, $m[0] )
				&& ! preg_match( '/^<\/?(?:script|style|iframe|frame|frameset|object|embed|applet|noscript|template|textarea|svg|math)\b/i', $m[0] ) ) {
				return $m[0];
			}
			return wp_kses( $m[0], $rules );
		};
		// 23/12/2026 (security review): «<img onerror=… a="<x>">» — the inner tag went away and what was left around it
		// became a whole tag nobody had looked at. So: again, until a pass changes nothing; never more than a few.
		for ( $i = 0; $i < 10; $i++ ) {
			$before = $masked;
			$masked = (string) preg_replace_callback( '/<\/?[a-zA-Z][^<>]*>/', $clean, $masked );
			if ( $before === $masked ) {
				break;
			}
		}
		if ( 10 === $i ) {
			$masked = str_replace( '<', '&lt;', $masked ); // nested on purpose, deeper than any real text: shown as text
		}
		// 14/10/2026 (security inventory): a tag left open («<img src=x onerror=…» with no «>») was
		// not a tag for the line above, so it stayed as it was, and on the page the browser closed it
		// with the «>» of the next tag, «onerror» included. A «<» that does not open a whole tag is text.
		$masked = (string) preg_replace( '/<(?=[a-zA-Z\/!?])(?![^<>]*>)/', '&lt;', $masked );
		return \TranslateRocket\Frontend\InlineText::unmask_parts( $masked );
	}

	/**
	 * A translation shown where its original was plain text: when the source has no «<», «>»
	 * or «"», the translation cannot bring them in as markup either (a gettext string echoed
	 * into an attribute, a text node of a fragment). Entities are kept as they are.
	 *
	 * @param string $original    Source text.
	 * @param string $translation Translation.
	 */
	public static function plain_like( $original, $translation ) {
		$translation = (string) $translation;
		$original    = (string) $original;
		$map         = array();
		foreach ( array( '<' => '&lt;', '>' => '&gt;', '"' => '&quot;' ) as $ch => $ent ) {
			if ( false === strpos( $original, $ch ) && false !== strpos( $translation, $ch ) ) {
				$map[ $ch ] = $ent;
			}
		}
		return empty( $map ) ? $translation : strtr( $translation, $map );
	}

	/**
	 * The inline-only allowlist for imported translation content.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function translation_rules() {
		$attrs = array(
			'class'     => true,
			'dir'       => true,
			'translate' => true,
			'lang'      => true,
			'title'     => true,
		);
		return array(
			'a'      => $attrs + array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'span'   => $attrs,
			'strong' => $attrs,
			'b'      => $attrs,
			'em'     => $attrs,
			'i'      => $attrs,
			'u'      => $attrs,
			'small'  => $attrs,
			'sub'    => $attrs,
			'sup'    => $attrs,
			'code'   => $attrs,
			'br'     => array(),
		);
	}

	/**
	 * Escape the <head> hreflang <link> and og:locale <meta> output.
	 *
	 * @param string $markup Assembled <link>/<meta> markup.
	 * @return string
	 */
	public static function head( $markup ) {
		return wp_kses( (string) $markup, self::head_rules() );
	}

	/**
	 * The <head> link/meta allowlist.
	 *
	 * @return array
	 */
	public static function head_rules() {
		return array(
			'link' => array(
				'rel'      => true,
				'hreflang' => true,
				'href'     => true,
			),
			'meta' => array(
				'property' => true,
				'content'  => true,
				'name'     => true,
			),
		);
	}
}
