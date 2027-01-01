<?php
/**
 * Front-end engine: detects strings (admin) and replaces them per language.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Plugin;
use TranslateRocket\Strings;
use TranslateRocket\NoTranslate;
use TranslateRocket\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * A single output-buffer pass over the page that:
 *  - records translatable strings in one batch (only while an admin browses), and
 *  - replaces them with their translation when the URL is a secondary language.
 */
class Engine {

	/**
	 * Attributes whose value is text a visitor reads.
	 *
	 * The data-* ones come from a scan of 103,887 PHP files in 138 packages (plugins and
	 * themes, `_ssh/ricerca/scan-data-attributi.py`): the attributes that receive a
	 * string the plugin itself translates, in its PUBLIC templates, are text somebody
	 * reads. data-wait-text is what Beaver Builder shows on the button while a form is
	 * sending; data-title and data-th are the column headings of WooCommerce and Tutor
	 * tables on a phone; data-bp-tooltip is BuddyPress. Any other data-* is left alone
	 * on purpose: most of them are ids, keys and field names that JavaScript matches on.
	 * The noise filter still applies, so a data-title holding a file name stays out.
	 */
	private const ATTRIBUTES   = array(
		'alt',
		'title',
		'placeholder',
		'aria-label',
		'value',
		'data-title',
		'data-th',
		'data-wait-text',
		'data-loading-text',
		'data-text',
		'data-tooltip',
		'data-bp-tooltip',
		'data-placeholder',
		'data-success_message', // WoodMart: «“Mug” has been added to your cart» on the add-to-cart button.
		'data-alt',             // Sliders and galleries park the picture's alt here (19 times on 115 real pages, 29/09/2026).
		'data-bs-content',      // Bootstrap 5 popover text.
		// ElementsKit's countdown (1M sites): the labels its script writes under the digits
		// (countdown-timer.php:1898-1907). Named one by one: «data-day» elsewhere is a key.
		'data-date-ekit-day',
		'data-date-ekit-hour',
		'data-date-ekit-minute',
		'data-date-ekit-second',
		// ElementsKit's image comparison: «Before» / «After» written over the slider.
		'data-label_before',
		'data-label_after',
		// Kadence Blocks (700k+): the tooltip of the icon in an Advanced Heading.
		'data-kb-tooltip-content',
		// Variation Swatches for WooCommerce (300k): the colour or size name shown on hover.
		'data-wvstooltip',
		// An Elementor widget's settings as JSON: only the words inside are translated
		// (see settings_doc()); Premium Addons' typing «Fancy Text» keeps its phrases here.
		'data-settings',
	);
	private const SKIP_PARENTS = array( 'script', 'style', 'code', 'pre', 'textarea', 'title' );

	/**
	 * Media whose file can have a per-language version, as tag => attributes.
	 *
	 * An <img> is rarely alone any more. A WebP plugin wraps it in a <picture> with
	 * a <source srcset> beside it, and the browser picks the <source>, so swapping
	 * only the <img src> changes nothing on screen (reproduced 23/09/2026 with
	 * `_ssh/collaudi/collaudo-immagini.sh`). Lazy loading does the same through
	 * `data-src`: the script writes it back over our `src` half a second later.
	 * A video has its own poster — usually the frame with the title written on it —
	 * and its own soundtrack, which is the whole point of having a per-language file.
	 */
	private const MEDIA_ATTRS = array(
		// `srcset` anche sull'<img>, non solo sul <source>: il logo «retina» dei temi
		// ha l'immagine normale nel `src` e quella doppia nel `srcset`, e su un
		// telefono o su un Mac il browser sceglie la seconda. Chi aveva mappato la
		// versione doppia se la vedeva ignorare (Astra, markup-extras.php:2144).
		// `data-lazy-src`/`data-lazy-srcset`/`data-lazy-original`: where ShortPixel,
		// EWWW (for other lazy loaders) and a3 Lazy Load park the real address until
		// the image scrolls into view; a picture chosen per language stayed the source
		// one with them (read in their code, 29/09/2026).
		'img'    => array( 'src', 'data-src', 'srcset', 'data-srcset', 'data-lazy-src', 'data-lazy-srcset', 'data-lazy-original' ),
		'source' => array( 'src', 'srcset', 'data-srcset', 'data-lazy-srcset' ),
		'video'  => array( 'src', 'poster' ),
		'audio'  => array( 'src' ),
	);

	/**
	 * Every media node to look at, as pairs of element and attribute.
	 *
	 * @param \DOMXPath $xpath   Document XPath.
	 * @param string    $skip_el Predicate listing the elements to stay out of.
	 * @return array<int,array{0:\DOMElement,1:string}>
	 */
	private static function media_nodes( \DOMXPath $xpath, string $skip_el ): array {
		$out = array();
		foreach ( self::MEDIA_ATTRS as $tag => $attrs ) {
			foreach ( $attrs as $attr ) {
				foreach ( $xpath->query( "//{$tag}[@{$attr}][not({$skip_el})]" ) as $el ) {
					$out[] = array( $el, $attr );
				}
			}
		}
		// The picture of the preview when the page is shared (Facebook, LinkedIn, WhatsApp, X):
		// a picture chosen per language changes there too, or the Italian page is shared with
		// the English banner (casi raccolti, siti-veri 13).
		foreach ( $xpath->query( "//head/meta[@property='og:image' or @property='og:image:url' or @property='og:image:secure_url' or @name='twitter:image'][@content]" ) as $el ) {
			$out[] = array( $el, 'content' );
		}
		return $out;
	}

	/**
	 * Texts quoted inside a sentence: WooCommerce and themes slip a product or
	 * page name into their own wording — «Be the first to review “Blue mug”»,
	 * «“Blue mug” has been added to your cart», «Add to cart: “Blue mug”». The
	 * wording comes translated from the language pack, the name never did: the
	 * sentence as a whole is new text nobody has translated (28/09/2026).
	 *
	 * @param string $value Text.
	 * @return string[] The quoted texts.
	 */
	public static function quoted( string $value ): array {
		$bordi = self::edges( $value );
		$extra = null !== $bordi ? array( $bordi[1] ) : array();
		if ( ! preg_match_all( '/[“„"«]\s*([^“”„"«»]{2,160}?)\s*[”“"»]/u', $value, $m ) ) {
			return $extra;
		}
		return array_values( array_unique( array_merge( $extra, array_map( 'trim', $m[1] ) ) ) );
	}

	/**
	 * A text between separators at its edges: « / Blue mug», «» Contact», «Home ›».
	 *
	 * @param string $value Text.
	 * @return array{0:string,1:string,2:string}|null Leading edge, core, trailing edge.
	 */
	private static function edges( string $value ): ?array {
		if ( ! preg_match( '/^([\s\x{00A0}\/»›|·•>–—:-]*)(.*?)([\s\x{00A0}\/«‹|·•<–—:-]*)$/us', $value, $m ) ) {
			return null;
		}
		$core = trim( $m[2] );
		if ( '' === $core || $core === trim( $value ) || ! preg_match( '/\p{L}/u', $core ) || ! preg_match( '/[\/»›|·•><«‹–—:-]/u', $m[1] . $m[3] ) ) {
			return null; // Nothing but spaces around it: the normal lookup already tried.
		}
		return array( $m[1], $core, $m[3] );
	}

	/**
	 * The text with every quoted name that has a translation translated, or null.
	 *
	 * @param string               $value Text.
	 * @param array<string,string> $map   Translations.
	 */
	public static function with_quoted( string $value, array $map ): ?string {
		// A breadcrumb's last step is written glued to its separator
		// («&nbsp;/&nbsp;Blue mug»): the name is known, the node's text is not.
		$bordi = self::edges( $value );
		if ( null !== $bordi && isset( $map[ $bordi[1] ] ) && '' !== $map[ $bordi[1] ] && $map[ $bordi[1] ] !== $bordi[1] ) {
			return $bordi[0] . $map[ $bordi[1] ] . $bordi[2];
		}
		$out = $value;
		foreach ( self::quoted( $value ) as $q ) {
			if ( isset( $map[ $q ] ) && '' !== $map[ $q ] && $map[ $q ] !== $q ) {
				$out = str_replace( $q, $map[ $q ], $out );
			}
		}
		return $out !== $value ? $out : null;
	}

	/**
	 * The page's translated sentences of two words or more, by their first and last word, for with_affix().
	 *
	 * @param array<string,string> $map Translations of this page.
	 * @return array{first:array<string,string[]>,last:array<string,string[]>}
	 */
	private static function affix_index( array $map ): array {
		$idx = array(
			'first' => array(),
			'last'  => array(),
		);
		foreach ( $map as $k => $v ) {
			$k   = (string) $k;
			$len = mb_strlen( $k );
			if ( $len < 8 || $len > 160 || '' === (string) $v || $v === $k || ! preg_match( '/\p{L}\S*\s+\S/u', $k ) ) {
				continue;
			}
			$w                                     = preg_split( '/\s+/u', $k );
			$idx['first'][ mb_strtolower( $w[0] ) ][] = $k;
			$idx['last'][ mb_strtolower( end( $w ) ) ][] = $k;
		}
		return $idx;
	}

	/**
	 * A sentence that starts or ends with a known name: «Continue reading Our terrace reopens» — WordPress puts
	 * the post's title into its own wording (the more link's aria-label, «Leave a comment on…», a category feed's
	 * title). The wording comes translated from the language pack; the title stayed in English (4/10/2026).
	 * Pieces of a composed title («Site » Hotel news Feed») are looked at one by one.
	 *
	 * @param string               $value Text with no translation of its own.
	 * @param array<string,string> $map   Translations of this page.
	 * @param array                $idx   affix_index() of the map.
	 */
	private static function with_affix( string $value, array $map, array $idx ): ?string {
		if ( ( empty( $idx['first'] ) && empty( $idx['last'] ) ) || mb_strlen( $value ) > 400 ) {
			return null;
		}
		$split = self::title_pieces( $value );
		list( $pieces, $seps ) = null !== $split ? $split : array( array( $value ), array() );
		$out     = '';
		$changed = false;
		foreach ( $pieces as $i => $piece ) {
			$t    = trim( $piece );
			$best = '';
			if ( '' !== $t && ! isset( $map[ $t ] ) ) {
				$w = preg_split( '/\s+/u', $t );
				foreach ( $idx['last'][ mb_strtolower( (string) end( $w ) ) ] ?? array() as $k ) {
					$at = strlen( $t ) - strlen( $k );
					if ( $at > 0 && substr( $t, $at ) === $k && preg_match( '/\s$/u', substr( $t, 0, $at ) ) && strlen( $k ) > strlen( $best ) ) {
						$best = $k;
					}
				}
				foreach ( $idx['first'][ mb_strtolower( (string) $w[0] ) ] ?? array() as $k ) {
					if ( strlen( $k ) < strlen( $t ) && 0 === strpos( $t, $k ) && preg_match( '/^[\s,.:;!?)]/u', substr( $t, strlen( $k ) ) ) && strlen( $k ) > strlen( $best ) ) {
						$best = $k;
					}
				}
			}
			if ( '' !== $best ) {
				$piece   = str_replace( $best, $map[ $best ], $piece );
				$changed = true;
			}
			$out .= $piece . ( $seps[ $i ] ?? '' );
		}
		return $changed ? $out : null;
	}

	/**
	 * The pieces of a composed title: "About our farmhouse - Olive Grove Stays".
	 *
	 * SEO plugins and themes glue page title and site name with a separator. The
	 * whole string is a new one that nobody has translated yet, while its pieces
	 * often are — after an import, always: the page title and the site name came
	 * over, the glued version never existed in the old plugin. Split on the
	 * separator (spaces around it, so "e-mail" or "10-12" stay whole).
	 *
	 * @return array{0:string[],1:string[]}|null pieces and the separators between them, or null
	 */
	private static function title_pieces( string $value ): ?array {
		$parts = preg_split( '/(\s+[-|–—·•»:]{1,2}\s+)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) || count( $parts ) < 3 ) {
			return null;
		}
		$pieces = array();
		$seps   = array();
		foreach ( $parts as $i => $p ) {
			if ( 0 === $i % 2 ) {
				$pieces[] = $p;
			} else {
				$seps[] = $p;
			}
		}
		return array( $pieces, $seps );
	}

	/**
	 * A composed title put together from its translated pieces.
	 *
	 * Only used when the whole title has no translation of its own: once it has
	 * one (the AI or a person translated it), that wins. Pieces without a
	 * translation stay as they are — usually the brand name.
	 *
	 * @param array<string,string> $map Translations of this page.
	 * @return string|null the title, or null when no piece changed.
	 */
	private static function composed_title( string $value, array $map ): ?string {
		$split = self::title_pieces( $value );
		if ( null === $split ) {
			return null;
		}
		list( $pieces, $seps ) = $split;
		$out     = '';
		$changed = false;
		foreach ( $pieces as $i => $p ) {
			$k = trim( $p );
			if ( '' !== $k && isset( $map[ $k ] ) ) {
				$p       = $map[ $k ];
				$changed = true;
			}
			$out .= $p . ( $seps[ $i ] ?? '' );
		}
		return $changed ? $out : null;
	}

	/**
	 * The file addresses inside one attribute.
	 *
	 * `srcset` is not one address but a list with a descriptor each
	 * ("small.webp 480w, big.webp 1200w"), so each address is looked up on its own
	 * and its descriptor kept as it is.
	 *
	 * @return string[]
	 */
	private static function media_urls( string $value, string $attr ): array {
		if ( 'srcset' !== $attr && 'data-srcset' !== $attr ) {
			return array( trim( $value ) );
		}
		$out = array();
		foreach ( explode( ',', $value ) as $piece ) {
			$piece = trim( $piece );
			if ( '' === $piece ) {
				continue;
			}
			$parts = preg_split( '/\s+/', $piece, 2 );
			if ( isset( $parts[0] ) && '' !== $parts[0] ) {
				$out[] = $parts[0];
			}
		}
		return $out;
	}

	/**
	 * Put the translated addresses back, keeping each descriptor.
	 *
	 * @param array<string,string> $map Original address => address for this language.
	 */
	private static function media_replace( string $value, string $attr, array $map ): string {
		if ( 'srcset' !== $attr && 'data-srcset' !== $attr ) {
			return $map[ trim( $value ) ] ?? $value;
		}
		$pezzi = array();
		foreach ( explode( ',', $value ) as $piece ) {
			$piece = trim( $piece );
			if ( '' === $piece ) {
				continue;
			}
			$parts = preg_split( '/\s+/', $piece, 2 );
			$url   = $parts[0] ?? '';
			$resto = isset( $parts[1] ) ? ' ' . $parts[1] : '';
			$pezzi[] = ( $map[ $url ] ?? $url ) . $resto;
		}
		return implode( ', ', $pezzi );
	}

	/**
	 * Collect and translate the per-device text Divi 4 keeps in data-et-multi-view.
	 *
	 * The attribute holds {"schema":{"content":{"desktop":"…","tablet":"…","phone":"…"}}}.
	 * Each value is plain text or a small HTML fragment (a heading, a line break), so it
	 * goes through HtmlText, which knows how to read and rewrite just the text in it.
	 *
	 * @param \DOMXPath $xpath     Document XPath.
	 * @param string    $skip_el   Predicate listing the elements to stay out of.
	 * @param array     $collected Strings collected on this request (by reference).
	 * @param bool      $changed   Whether the document changed (by reference).
	 */
	private function divi_multi_view( \DOMXPath $xpath, string $skip_el, array &$collected, bool &$changed ): void {
		$nodi = $xpath->query( "//*[@data-et-multi-view][not({$skip_el})]" );
		if ( ! $nodi || 0 === $nodi->length ) {
			return;
		}
		foreach ( iterator_to_array( $nodi ) as $el ) {
			$dati = json_decode( (string) $el->getAttribute( 'data-et-multi-view' ), true );
			if ( ! is_array( $dati ) || empty( $dati['schema']['content'] ) || ! is_array( $dati['schema']['content'] ) ) {
				continue;
			}
			$toccato = false;
			foreach ( $dati['schema']['content'] as $dispositivo => $testo ) {
				if ( ! is_string( $testo ) || '' === trim( $testo ) ) {
					continue;
				}
				if ( $this->do_collect ) {
					foreach ( HtmlText::segments( $testo ) as $pezzo ) {
						if ( ! preg_match( '/\p{L}/u', $pezzo ) || self::is_noise( $pezzo ) || NoTranslate::text_excluded( $pezzo ) ) {
							continue;
						}
						$collected[] = array(
							'original' => $pezzo,
							'type'     => 'text',
							'context'  => null,
						);
					}
				}
				if ( $this->is_secondary ) {
					$tradotto = HtmlText::translate( $testo, $this->current );
					if ( $tradotto !== $testo ) {
						$dati['schema']['content'][ $dispositivo ] = $tradotto;
						$toccato = true;
					}
				}
			}
			if ( $toccato ) {
				$el->setAttribute( 'data-et-multi-view', (string) wp_json_encode( $dati ) );
				$changed = true;
			}
		}
	}

	/**
	 * Which elements carry a translatable text in that attribute.
	 *
	 * `value` is the odd one out. On a text field, a checkbox or a hidden field it
	 * holds DATA — the answer that gets submitted, a key the form logic matches on —
	 * so translating it would break the form (real Gravity Forms exports pair a
	 * visible `text` with a code-like `value` such as `website-design`). On a button
	 * it is the opposite: it is the label the visitor reads. WordPress itself prints
	 * the comment form button that way — `<input type="submit" value="Post Comment">`
	 * in comment-template.php — and so do the Divi login and search modules, which is
	 * why those buttons used to stay in the source language (found 22/09/2026 on real
	 * sites, reproduced with `_ssh/collaudi/prova-value.sh`).
	 *
	 * @param string $attr    Attribute name.
	 * @param string $skip_el XPath predicate listing the elements to stay out of.
	 */
	/**
	 * A data-* attribute whose NAME says it holds words for the visitor: the fixed
	 * list above cannot know every theme's `data-product-title`, `data-toast-cta`,
	 * `data-none-results-text`, `data-a2a-title` (seen on 113 real pages, 29/09/2026).
	 * Analytics labels (data-gtm-*), lazy-load and builder internals are left out.
	 */
	// «data-bs-title» / «data-bs-original-title» are Bootstrap 5 tooltips, read by the
	// visitor: the «bs-» prefix stays in. «data-button-transition-text-1»: a numbered
	// The bare name counts too: WP User Frontend's «<li data-label="Post Title">», a
	// table's «data-label» read on a phone, «data-caption» of a gallery.
	// series of sentences (seen on a shop's «notify me» button, 29/09/2026).
	// «data-payment_label» (Fluent Forms' payment items): the word may follow an underscore too.
	// «data-day-label-plural»: Qi Addons' countdown keeps «Days» there and «Day» in data-day-label;
	// the plural, the one shown nearly always, stayed English (3/10/2026).
	const DATA_SUFFIX = '/^data-(?!(gtm|lazy|wp|wpr|elementor|trr|et|vc|wf)-)(?:[a-z0-9_-]*[-_])?(text|message|msg|label|title|tooltip|placeholder|alt|caption|cta|description|heading|subtitle|empty|error|success|confirm|notice)([-_](?:plural|singular))?(-\d+)?$/';

	// The word glued to the one before it: Ultimate Blocks' countdown keeps the message shown when
	// the offer ends in «data-expirymessage» (4/10/2026). Only words that cannot be the tail of
	// another one: «text» and «title» stay out (data-context, data-entitle are not for the visitor).
	const DATA_GLUED = '/^data-(?!(gtm|lazy|wp|wpr|elementor|trr|et|vc|wf)-)[a-z0-9]{2,}(message|msg|label|placeholder|tooltip|caption)$/';

	/**
	 * The phrases of a data-* value that is a list split on «|» by its script, or null.
	 *
	 * Essential Addons' «Fancy Text» writes «|the sea|fresh juice|a quiet garden» and types
	 * one phrase after the other (Fancy_Text.php:615-624, 3/10/2026): sent whole, the AI may
	 * move or drop the bars and the animation shows the wrong pieces. Only data-* attributes:
	 * a title like «Rooms | Hotel» is one sentence.
	 *
	 * @param string $attr  Attribute name.
	 * @param string $value Attribute value.
	 * @return string[]|null
	 */
	private static function list_pieces( string $attr, string $value ): ?array {
		if ( 0 !== strpos( $attr, 'data-' ) || false === strpos( $value, '|' ) ) {
			return null;
		}
		$out = array();
		foreach ( explode( '|', $value ) as $part ) {
			$t = trim( $part );
			if ( '' !== $t && preg_match( '/\p{L}/u', $t ) ) {
				$out[] = $t;
			}
		}
		return count( $out ) >= 2 ? $out : null;
	}

	/**
	 * Whether a data-* attribute may carry a JSON document whose words are read
	 * (an Elementor widget's data-settings, a chat box's data-button…). The same
	 * internal prefixes as DATA_SUFFIX stay out: analytics, lazy loading, the WordPress
	 * Interactivity API, builders' own state and TranslateRocket's.
	 *
	 * @param string $attr Attribute name.
	 */
	private static function json_attr( string $attr ): bool {
		return 0 === strpos( $attr, 'data-' ) && ! preg_match( '/^data-(gtm|lazy|wp|wpr|elementor|trr|et|vc|wf)-/', $attr );
	}

	/**
	 * The decoded «data-settings» JSON of an Elementor widget, or null.
	 *
	 * @param string $value Attribute value.
	 */
	private static function settings_doc( string $value ): ?array {
		$v = ltrim( $value );
		if ( '' === $v || ( '{' !== $v[0] && '[' !== $v[0] ) ) {
			return null;
		}
		$doc = json_decode( $v, true );
		return is_array( $doc ) ? $doc : null;
	}

	/**
	 * The words inside a «data-settings» JSON (for the batch lookup).
	 *
	 * @param string $attr  Attribute name.
	 * @param string $value Attribute value.
	 * @return string[]
	 */
	private static function settings_strings( string $attr, string $value ): array {
		if ( ! self::json_attr( $attr ) ) {
			return array();
		}
		$doc = self::settings_doc( $value );
		return null === $doc ? array() : ScriptData::json_strings( $doc );
	}

	/**
	 * Elements carrying each translatable attribute, keyed by attribute name: the
	 * fixed list, plus every data-* attribute the page uses whose name matches
	 * DATA_SUFFIX.
	 *
	 * @param \DOMXPath $xpath   Page.
	 * @param string    $skip_el XPath predicate for elements to leave alone.
	 * @return array<string,\DOMElement[]>
	 */
	private static function attr_nodes( \DOMXPath $xpath, string $skip_el ): array {
		$nodes = array();
		foreach ( self::ATTRIBUTES as $attr ) {
			$nodes[ $attr ] = iterator_to_array( $xpath->query( self::attr_xpath( $attr, $skip_el ) ) );
		}
		$with_data = $xpath->query( "//*[@*[starts-with(name(),'data-')]][not({$skip_el})][not(self::link)]" );
		foreach ( $with_data ? $with_data : array() as $el ) {
			if ( ! ( $el instanceof \DOMElement ) || ! $el->hasAttributes() ) {
				continue;
			}
			foreach ( $el->attributes as $a ) {
				$name = strtolower( (string) $a->nodeName );
				// (The fixed list is already collected above; a data-* name is added for
				// EVERY element that carries it — the probe caught only the first gallery
				// caption being translated, 29/09/2026.)
				// A data-* holding JSON is opened too (only its words count, see settings_doc()):
				// Social Chat builds its WhatsApp box from data-button / data-box (3/10/2026).
				$json = self::json_attr( $name ) && null !== self::settings_doc( (string) $a->nodeValue );
				if ( in_array( $name, self::ATTRIBUTES, true ) || ( ! $json && ! preg_match( self::DATA_SUFFIX, $name ) && ! preg_match( self::DATA_GLUED, $name ) ) ) {
					continue;
				}
				$nodes[ $name ][] = $el;
			}
		}
		return $nodes;
	}

	private static function attr_xpath( string $attr, string $skip_el ): string {
		if ( 'value' === $attr ) {
			$lower = "translate(@type,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";
			return "//input[@value][@type][not({$skip_el})]"
				. "[contains(' submit button reset ', concat(' ', {$lower}, ' '))]";
		}
		return "//*[@{$attr}][not({$skip_el})][not(self::link)]";
	}

	/**
	 * Current request language.
	 *
	 * @var string
	 */
	private $current = '';

	/**
	 * Target languages.
	 *
	 * @var string[]
	 */
	private $secondary = array();

	/**
	 * Whether the current language is a secondary (translated) one.
	 *
	 * @var bool
	 */
	private $is_secondary = false;

	/**
	 * Whether to record strings on this request.
	 *
	 * @var bool
	 */
	private $do_collect = false;

	/**
	 * The language of a WordPress locale, as the catalogue codes it: nl_BE and nl_NL → «nl», en_GB → «en»;
	 * the variants the catalogue keeps apart stay apart (pt_BR → «pt-br», zh_TW / zh_HK → «zh-tw», nb_NO / nn_NO → «no»).
	 *
	 * @param string $locale WordPress locale.
	 */
	public static function language_of_locale( string $locale ): string {
		$l       = strtolower( str_replace( '_', '-', $locale ) );
		$special = array(
			'pt-br' => 'pt-br',
			'zh-tw' => 'zh-tw',
			'zh-hk' => 'zh-tw',
			'nb-no' => 'no',
			'nn-no' => 'no',
		);
		if ( isset( $special[ $l ] ) ) {
			return $special[ $l ];
		}
		return (string) strtok( $l, '-' );
	}

	/**
	 * This request collects source text, on a source-language page. Read by the
	 * collector for text that JavaScript adds after the page has loaded (cookie
	 * banners, pop-ups), which the engine itself never sees.
	 *
	 * @var bool
	 */
	public static $collect_injected = false;

	/**
	 * Whether to store this request's output in the page cache on the way out.
	 *
	 * @var bool
	 */
	private $serve_cache = false;

	/**
	 * The output-buffer nesting level we opened, so we can close it explicitly on
	 * shutdown (0 = we never started a buffer on this request).
	 *
	 * @var int
	 */
	private $buffer_level = 0;

	/**
	 * The buffer of catch_early_page() is open and maybe_start() has not run yet.
	 *
	 * @var bool
	 */
	private $early = false;

	/**
	 * Verbatim <script>/<style>/<textarea> bodies, keyed by the placeholder that
	 * stands in for them while the page goes through DOMDocument.
	 *
	 * @var array<string,string>
	 */
	private $raw_blocks = array();

	/**
	 * Placeholders (keys of $raw_blocks) that hold a JSON-LD body, in page order.
	 * Those are the only script bodies the engine reads — through Schema, on the
	 * decoded data, never on the raw text.
	 *
	 * @var string[]
	 */
	private $schema_tokens = array();

	/**
	 * Placeholders that hold a wp_localize_script() block («handle-js-extra»):
	 * read through ScriptData, on the decoded data.
	 *
	 * @var string[]
	 */
	private $extra_tokens = array();

	/**
	 * Placeholders of MetForm's form templates (read by MetFormTemplate, not ScriptData).
	 *
	 * @var array<string,bool>
	 */
	private $mf_tokens = array();

	/**
	 * Tokens of Slider Revolution 7 modules (1.8.8: SR7.JSON, see Integrations\SliderRevolution).
	 *
	 * @var array<string,bool>
	 */
	private $sr7_tokens = array();

	/**
	 * Elements whose body the HTML spec treats as raw text / RCDATA: the browser
	 * reads their content as text, never as markup. libxml does not, and quietly
	 * DROPS any "</name>" sequence it finds inside them — so a perfectly valid
	 *     document.write('<span><i></i></span>')
	 * came back out of the parser as
	 *     document.write('<span><i>')
	 * breaking the script (and, in <style>, any content:'</b>' rule). Their bodies
	 * are therefore swapped for an inert placeholder before parsing and restored
	 * verbatim afterwards. <title> is deliberately absent: it is RCDATA too, but
	 * it holds real content the engine must translate, and it cannot contain
	 * markup in the first place.
	 */
	private const RAW_TEXT_ELEMENTS = array( 'script', 'style', 'textarea' );

	/**
	 * Replace raw-text element bodies with placeholders so libxml cannot mangle
	 * them. Returns the masked HTML; call unmask_raw_text() on the way out.
	 *
	 * @param string $html Page HTML.
	 */
	private function mask_raw_text( string $html ): string {
		$this->raw_blocks    = array();
		$this->schema_tokens = array();
		$this->extra_tokens  = array();
		$this->mf_tokens     = array();
		$this->sr7_tokens    = array();

		// One random salt per request: a placeholder must never collide with text
		// that legitimately appears on the page.
		$salt = dechex( wp_rand( 0x10000000, 0x7fffffff ) );

		// The body is matched with an unrolled, fully possessive loop rather than a
		// lazy ".*?": possessive quantifiers never backtrack, so this stays linear
		// and cannot blow pcre.backtrack_limit on the megabyte-sized inline scripts
		// that "combine JS" optimizers produce (a lazy match silently gave up there).
		$pattern = '#(<(' . implode( '|', self::RAW_TEXT_ELEMENTS ) . ')\b[^>]*>)'
			. '((?:[^<]++|<(?!/\2\s*+>))*+)'
			. '(</\2\s*>)#i';

		$masked = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $salt ) {
				// Nothing to protect in <script src="…"></script>, and an empty body
				// keeps the DOM identical either way.
				if ( '' === $m[3] ) {
					return $m[0];
				}
				$token                      = 'TRROCKETRAW' . $salt . count( $this->raw_blocks ) . 'END';
				$this->raw_blocks[ $token ] = $m[3];
				// Structured data is the one script body worth reading (see Schema).
				if ( 'script' === strtolower( $m[2] ) && preg_match( '#\btype\s*=\s*(["\']?)application/ld\+json\1#i', $m[1] ) ) {
					$this->schema_tokens[] = $token;
				} elseif ( 'script' === strtolower( $m[2] ) && MetFormTemplate::is_template( $m[1] ) ) {
					// A MetForm form, written as a JavaScript template (see MetFormTemplate).
					$this->extra_tokens[]      = $token;
					$this->mf_tokens[ $token ] = true;
				} elseif ( 'script' === strtolower( $m[2] ) && \TranslateRocket\Integrations\SliderRevolution::is_block( $m[3] ) ) {
					// Slider Revolution 7 draws its layers from this JSON, not from the HTML (1.8.8).
					$this->extra_tokens[]       = $token;
					$this->sr7_tokens[ $token ] = true;
				} elseif ( 'script' === strtolower( $m[2] ) && preg_match( '#\bid\s*=\s*(["\']?)([\w-]+)-js-(extra|before|after)\1#i', $m[1], $h ) ) {
					// -js-extra: wp_localize_script(); -js-before/-js-after: wp_add_inline_script()
					// (Elementor's «var elementorFrontendConfig = {…}» with its i18n lives there).
					// 18/10/2026 (translaterocket.com, Federico: «63%… the translation is complete»): the editor WordPress
					// loads for a signed-in administrator — quicktags, wplink, the media library — handed its 32 labels
					// («Close all open tags») to every page the admin opened, and they counted as missing in every
					// language. Scripts of the admin side are never what a visitor reads: left alone.
					// 7/11/2026 (1.8.34): for a signed-in user, only the blocks a visitor gets too (see note_visitor_scripts()).
					$solo_admin = is_user_logged_in() && ! isset( self::visitor_scripts()[ strtolower( $h[2] ) ] );
					if ( ! $solo_admin && ! preg_match( '#^(quicktags|wplink|editor|wp-editor|media-(views|editor|models|audiovideo|grid)|wp-admin|admin-bar|heartbeat|wp-auth-check|autosave|word-count|common|utils|thickbox|password-strength-meter|customize-[\w-]+|wp-color-picker|wp-pointer|wp-api-fetch|wp-api-request|wp-i18n|wp-hooks|wp-polyfill[\w-]*|wp-emoji[\w-]*|comment-reply)$#i', $h[2] ) ) {
						$this->extra_tokens[] = $token;
					}
				} elseif ( 'script' === strtolower( $m[2] ) && strlen( $m[3] ) <= 300000
					&& ! preg_match( '#\bsrc\s*=#i', $m[1] )
					&& self::is_js_type( $m[1] )
					&& preg_match( '#^\s*(?://[^\n]*\n\s*|/\*.*?\*/\s*)*(?:(?:var|let|const)\s+|window\.)[A-Za-z_$][\w$]*\s*=\s*[\[{]#s', $m[3] ) ) {
					// A theme's own block printed by hand — «<script>var theme_i18n = {…}</script>»
					// in wp_head — carries the same kind of sentences without the -js-extra id.
					$this->extra_tokens[] = $token;
				}
				return $m[1] . $token . $m[4];
			},
			$html
		);

		// A catastrophic backtrack or PCRE limit returns null; keep the original
		// page rather than serving a truncated one.
		if ( ! is_string( $masked ) ) {
			$this->raw_blocks = array();
			return $html;
		}
		return $masked;
	}

	/**
	 * Put the untouched raw-text bodies back after serialization.
	 *
	 * @param string $html Serialized HTML holding the placeholders.
	 */
	/**
	 * The prefixes WordPress puts before a title («Protected: », «Private: »), in the language of this
	 * page (protected_title_format / private_title_format, localized by its language pack).
	 *
	 * @var string[]|null
	 */
	private $title_prefixes = null;

	/**
	 * «Protetto: Secret recipe» → array( 'Protetto: ', 'Secret recipe' ); null when there is no such prefix.
	 *
	 * @param string $text Text node, trimmed.
	 * @return array{0:string,1:string}|null
	 */
	private function without_title_prefix( string $text ): ?array {
		if ( null === $this->title_prefixes ) {
			$this->title_prefixes = array();
			foreach ( array( __( 'Protected: %s' ), __( 'Private: %s' ) ) as $fmt ) { // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own formats, on purpose
				$pre = (string) str_replace( '%s', '', (string) $fmt );
				if ( '' !== trim( $pre ) ) {
					$this->title_prefixes[] = $pre;
				}
			}
			foreach ( array( 'protected_title_format', 'private_title_format' ) as $f ) {
				$pre = (string) str_replace( '%s', '', (string) apply_filters( $f, 'protected_title_format' === $f ? __( 'Protected: %s' ) : __( 'Private: %s' ), null ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
				if ( '' !== trim( $pre ) && ! in_array( $pre, $this->title_prefixes, true ) ) {
					$this->title_prefixes[] = $pre;
				}
			}
		}
		foreach ( $this->title_prefixes as $pre ) {
			$p = rtrim( $pre );
			if ( '' !== $p && 0 === strpos( $text, $p ) ) {
				$rest = ltrim( substr( $text, strlen( $p ) ) );
				if ( '' !== $rest && $rest !== $text && preg_match( '/\p{L}/u', $rest ) ) {
					return array( $p . ' ', $rest );
				}
			}
		}
		return null;
	}

	/**
	 * The HTML inside <script type="text/template"> (and x-template, text/html, handlebars, jquery-tmpl), collected
	 * and translated like any fragment. Real JavaScript is never touched (is_js_type()).
	 *
	 * @param string $html The finished page.
	 */
	private function template_scripts( string $html ): string {
		if ( ( ! $this->is_secondary && ! $this->do_collect ) || false === stripos( $html, 'text/' ) ) {
			return $html;
		}
		$router    = Plugin::instance()->router();
		$secondary = $router->secondary_languages();
		$lang      = $this->is_secondary ? (string) $this->current : (string) ( $secondary[0] ?? '' );
		if ( '' === $lang ) {
			return $html;
		}
		$seen = array();
		$out  = preg_replace_callback(
			'#(<script\b[^>]*\btype\s*=\s*["\']text/(?:template|x-template|html|x-handlebars-template|x-jquery-tmpl)["\'][^>]*>)(.*?)(</script\s*>)#is',
			function ( $m ) use ( $lang, &$seen ) {
				$body = (string) $m[2];
				// Only plain HTML: a template with bindings ({{ }}, <# #>, <% %>, ${ }) belongs to its script
				// (Vue, wp.template, Underscore) and is left as written — collaudo-tipo-script.
				if ( '' === trim( $body ) || false === strpos( $body, '<' ) || preg_match( '/\{\{|<#|<%|\$\{/', $body ) ) {
					return $m[0];
				}
				if ( $this->do_collect ) {
					Fragment::$seen = array();
				}
				$new = Fragment::translate( $body, $lang );
				if ( $this->do_collect ) {
					$seen           = array_merge( $seen, (array) Fragment::$seen );
					Fragment::$seen = null;
				}
				return $m[1] . ( $this->is_secondary ? $new : $body ) . $m[3];
			},
			$html
		);
		if ( ! is_string( $out ) ) {
			return $html;
		}
		if ( $this->do_collect && $seen && $secondary ) {
			$items = array();
			foreach ( $seen as $s ) {
				$s = trim( (string) $s );
				if ( '' !== $s && mb_strlen( $s ) <= 2000 && preg_match( '/\p{L}/u', $s ) && ! \TranslateRocket\NoTranslate::text_excluded( $s ) ) {
					$items[ $s ] = array( 'original' => $s, 'type' => 'text' );
				}
			}
			if ( $items ) {
				$pid = (int) get_queried_object_id();
				Strings::remember_batch( array_values( $items ), $secondary, $pid > 0 ? $router->canonical_path( $pid ) : '[script templates]', $pid > 0 ? wp_strip_all_tags( get_the_title( $pid ) ) : '' );
			}
		}
		return $out;
	}

	private function unmask_raw_text( string $html ): string {
		if ( empty( $this->raw_blocks ) ) {
			return $html;
		}
		// strtr() replaces in a single pass and never rescans what it just wrote,
		// so a restored script body can't be re-substituted.
		$restored         = strtr( $html, $this->raw_blocks );
		$this->raw_blocks = array();
		return $restored;
	}

	/**
	 * Text that is never content, and must never be collected or translated.
	 *
	 * Two reasons to be strict here. The obvious one: a phrase in the list is a
	 * phrase the site owner pays an AI to translate. The serious one: these come
	 * back changed. A file name comes back translated and the image disappears; a
	 * `${blog.title}` placeholder comes back with a space inside and the widget
	 * that reads it breaks; an email address comes back "localized" and stops being
	 * clickable.
	 *
	 * Every pattern below was seen on a real site while comparing 22 multilingual
	 * pages against their translations (23/09/2026, `_ssh/ricerca/casi/confronto-siti.md`):
	 * `BANNER_ET.png`, `${blog.title}`, `w:normal;s:50,50,37,22;l:60,60,45,27;`.
	 */
	public static function is_noise( string $text ): bool {
		$text = trim( $text );
		if ( '' === $text ) {
			return true;
		}
		// Misure e parole chiave del CSS: "16px", "1.4em", "100%", "inherit".
		if ( preg_match( '/^[\d.,\s]+(px|em|rem|pt|ex|ch|vh|vw|vmin|vmax|fr|%)$/i', $text ) ) {
			return true;
		}
		// 23/12/2026 (Royal Elementor Addons' price table, and most price tables): «/Month», «/night» is the unit of a
		// price, not a path.
		if ( preg_match( '#^/(month|mo|year|yr|week|wk|day|night|hour|hr|person|user|seat|guest|room|unit|item|piece|session|mese|anno|settimana|giorno|notte|ora|persona|utente|monat|jahr|woche|tag|nacht|stunde|nutzer|mois|année|semaine|jour|nuit|heure|personne|mes|año|semana|día|noche|hora|mês|ano|dia|noite|maand|jaar|dag|nacht|uur)\.?$#iu', $text ) ) {
			return false;
		}
		// 18/10/2026 (translaterocket.com, Federico: «the count must reach 100%, or whoever runs a bulk translation
		// thinks the plugin does not work»): an address, a path, a domain, a bare tag, a language code are not
		// sentences — no engine can translate them and they stayed «missing» for ever: «https://…», «/de/»,
		// «translaterocket.com/it/», «<head>», «en-GB», «x-default».
		if ( preg_match( '#^(https?://|//)[^\s]+$#i', $text ) || preg_match( '#^/[\w\-./]*$#', $text ) || preg_match( '#^[\w-]+(\.[\w-]+)+(/[^\s]*)?$#', $text ) ) {
			return true;
		}
		// A language code only with its region («en-GB», «pt-br», «x-default») or as a three-letter ISO code: a bare
		// two-letter one («it», «no», «de») is a word in too many languages to be sure.
		// 20/10/2026: also a code example made only of tags («<link rel="alternate" hreflang="en" … /> <link …/>»):
		// nothing in it is a word to translate, and no engine may change it.
		// 26/10/2026 (Divi, «Graphic · Digital · On-line»: «On-line» stayed in English): «2-3 letters - 2-4 letters» also
		// matched words — «On-line», «re-use», «pre-sale». A language code is a known language + a region or a script.
		if ( preg_match( '/^(\s*<\/?[a-z][\w-]*(\s[^<>]*)?\/?>)+\s*$/i', $text )
			|| ( preg_match( '/^([a-z]{2,3})-([a-z]{2}|hans|hant|latn|cyrl|arab)$/i', $text, $lc ) && ( \TranslateRocket\Languages::exists( strtolower( $lc[1] ) ) || \TranslateRocket\Languages::exists( strtolower( $text ) ) ) )
			|| 'x-default' === strtolower( $text )
			|| in_array( strtolower( $text ), array( 'eng', 'ita', 'deu', 'fra', 'spa', 'por', 'nld', 'rus', 'jpn', 'zho', 'kor', 'ara', 'pol', 'tur', 'ukr', 'ell', 'ron', 'ind', 'vie', 'tha', 'hin' ), true ) ) {
			return true;
		}
		// 7/11/2026 (trqa-tre, Federico: «la lingua deve andare al 100%»): the code of a WordPress JavaScript template
		// («<# if ( closeType ) { #>», «<# jQuery.each( actions, function() { #>») is not a sentence: once its <# … #>
		// tags and {{ }} placeholders are taken out, nothing readable is left. Such rows stayed «missing» for ever.
		if ( false !== strpos( $text, '<#' ) || false !== strpos( $text, '#>' ) ) {
			$resto = preg_replace( '/<#.*?#>|\{\{\{?[^{}]*\}?\}\}/s', '', $text );
			if ( ! preg_match( '/\p{L}/u', (string) $resto ) ) {
				return true;
			}
		}
		if ( in_array( strtolower( $text ), array( 'inherit', 'initial', 'unset', 'revert' ), true ) ) {
			return true;
		}
		// Un nome di file da solo: "BANNER_ET.png", "listino-2026.pdf".
		if ( preg_match( '/^[\w .()\-]{1,80}\.(png|jpe?g|gif|webp|avif|svg|ico|pdf|mp4|webm|mp3|wav|docx?|xlsx?|pptx?|zip|rar|css|js|json|xml)$/i', $text ) ) {
			return true;
		}
		// Un segnaposto di modello, da solo: "${blog.title}", "{{ nome }}", "%1$s".
		if ( preg_match( '/^(\$\{[^}]*\}|\{\{[^}]*\}\}|\{[a-z0-9_.\-]+\}|%\d*\$?[bcdeEfFgGosuxX])$/i', $text ) ) {
			return true;
		}
		// Template placeholders only — «{{{ data.name }}}», «{{first}} {{last}}», «%1$s – %2$s»: once
		// they are taken out nothing readable is left. Sent to an AI they come back with spaces or
		// translated words inside and the widget that fills them breaks (casi raccolti, siti-veri 22).
		if ( preg_match( '/\{\{|\$\{|%\d*\$?[sd]/', $text ) ) {
			$resto = preg_replace( '/\{\{\{?[^{}]*\}?\}\}|\$\{[^}]*\}|\{[a-z0-9_.\-]+\}|%\d*\$?[bcdeEfFgGosuxX]/i', '', $text );
			if ( ! preg_match( '/\p{L}/u', (string) $resto ) ) {
				return true;
			}
		}
		// Un elenco di coppie chiave:valore come le scrivono i temi nei data-*:
		// "w:normal;s:50,50,37,22;l:60,60,45,27;fw:500;".
		if ( preg_match( '/^([a-z-]{1,20}\s*:\s*[^;:]{1,40};\s*){2,}$/i', $text ) ) {
			return true;
		}
		// Un indirizzo e-mail da solo: e' un contatto, non una frase.
		if ( preg_match( '/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i', $text ) ) {
			return true;
		}
		// Un colore, un identificativo, una sigla senza spazi: "#1a2b3c",
		// "550e8400-e29b-41d4-a716-446655440000", "SKU-A100", "IMG_2043".
		if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $text )
			|| preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $text ) ) {
			return true;
		}
		// Parole unite dal trattino basso e senza spazi: e' un nome di file o una chiave,
		// mai una frase («Louvre_Window_Terminology», un alt lasciato col nome del file).
		if ( ! preg_match( '/\s/', $text ) && false !== strpos( $text, '_' ) && preg_match( '/^[\w.\-]+$/u', $text ) ) {
			return true;
		}
		if ( ! preg_match( '/\s/', $text ) && preg_match( '/\d/', $text ) && preg_match( '/^[\w.\-]+$/', $text ) ) {
			return true; // una sola parola con dentro delle cifre: e' un codice
		}
		return false;
	}

	/**
	 * Hook into the front end.
	 */
	public function boot(): void {
		if ( is_admin() ) {
			return;
		}
		// 24/12/2026 (Password Protected, Under Construction, reproduced): their page is printed at `wp` 0 or `template_redirect`
		// -10, before the old place of this buffer (`template_redirect` 0): on /de/ it stayed in the source language.
		add_action( 'wp', array( $this, 'catch_early_page' ), -1000 );
		add_action( 'template_redirect', array( $this, 'maybe_start' ), 1 );
		add_action( 'wp_print_footer_scripts', array( self::class, 'note_visitor_scripts' ), PHP_INT_MAX );
	}

	/**
	 * 7/11/2026 (lungomare.ee, 1.8.34): the script blocks a visitor really gets. Wordfence hands its 121 KB of admin
	 * labels (wfi18njs-js-extra) only to a signed-in user: 1702 «sentences» of the home page counted as missing in
	 * every language. Pages are read by an administrator, so the handles a signed-out visitor receives are noted here
	 * (one small option, written only when a new one shows up) and only those are read for a signed-in user.
	 */
	public static function note_visitor_scripts(): void {
		if ( is_user_logged_in() || ! function_exists( 'wp_scripts' ) ) {
			return;
		}
		$ws   = wp_scripts();
		$seen = self::visitor_scripts();
		$new  = false;
		foreach ( (array) $ws->done as $h ) {
			$h = strtolower( (string) $h );
			if ( isset( $seen[ $h ] ) || '' === $h ) {
				continue;
			}
			if ( $ws->get_data( $h, 'data' ) || $ws->get_data( $h, 'before' ) || $ws->get_data( $h, 'after' ) ) {
				$seen[ $h ] = 1;
				$new        = true;
			}
		}
		if ( $new && count( $seen ) <= 2000 ) {
			update_option( 'trrocket_visitor_scripts', $seen, true );
		}
	}

	/**
	 * Script handles with sentences that a signed-out visitor has received (see note_visitor_scripts()).
	 *
	 * @return array<string,int>
	 */
	public static function visitor_scripts(): array {
		$v = get_option( 'trrocket_visitor_scripts', array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * 23/12/2026 (CMP – Coming Soon & Maintenance, reproduced): a plugin may print a whole page of its own at
	 * template_redirect 1 and stop there; loaded before us, it left /de/ in the source language. This buffer only
	 * catches such a page: when the request goes on, maybe_start() throws it away empty and nothing changes.
	 */
	public function catch_early_page(): void {
		if ( ! $this->wanted() ) {
			return;
		}
		$this->early = true;
		ob_start( array( $this, 'early_page' ) );
		$this->buffer_level = ob_get_level();
		add_action( 'shutdown', array( $this, 'close_buffer' ), 0 );
	}

	/**
	 * Callback of the early buffer: translates only when the request ended before maybe_start().
	 *
	 * @param string $html What was printed.
	 * @return string
	 */
	public function early_page( $html ) {
		return $this->early ? $this->process( $html ) : $html;
	}

	/**
	 * The request went on: the early buffer steps aside (it stays, inert, if another plugin opened one inside it).
	 */
	private function drop_early_buffer(): void {
		if ( ! $this->early ) {
			return;
		}
		$this->early = false;
		if ( ob_get_level() === $this->buffer_level && 0 === (int) ob_get_length() ) {
			ob_end_clean();
		}
		$this->buffer_level = 0;
		remove_action( 'shutdown', array( $this, 'close_buffer' ), 0 );
	}

	/** @var bool The page of this request is in our page cache: what is worked out from it can be kept too. */
	public static $kept = false;

	/**
	 * Decide whether to buffer this request and start it.
	 */
	public function maybe_start(): void {
		$this->drop_early_buffer();
		if ( ! $this->wanted() ) {
			return;
		}

		// Page cache: serve a stored translated page to anonymous visitors, or mark
		// this request to be stored once it has been built.
		if ( $this->is_secondary && ! $this->do_collect && Cache::enabled() && $this->cacheable_request() ) {
			$cached = Cache::get( $this->request_uri(), $this->current );
			if ( false !== $cached ) {
				// The cached value is a complete, already-rendered HTML document (the whole
				// page response), not an output fragment — there is nothing to escape and
				// escaping it would corrupt the page.
				self::$kept = true;
				\TranslateRocket\Integrations\PageCacheAddress::address_back();
				echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput -- complete pre-rendered page document served from cache.
				exit;
			}
			$this->serve_cache = true;
		}

		// The engine must transform the whole page, so it buffers the entire render
		// with a callback and closes it explicitly on shutdown (see close_buffer()).
		ob_start( array( $this, 'process' ) );
		$this->buffer_level = ob_get_level();
		add_action( 'shutdown', array( $this, 'close_buffer' ), 0 );
	}

	/**
	 * Whether this request is one to translate or to collect; notes its language on the way.
	 */
	private function wanted(): bool {
		// A page builder editing this page (Elementor, Beaver Builder, Divi...): the
		// page is its canvas, full of its own tools. Leave it exactly as it is.
		if ( \TranslateRocket\BuilderMode::active() ) {
			return false;
		}
		$router             = Plugin::instance()->router();
		$this->current      = $router->current_language();
		$this->secondary    = $router->secondary_languages();
		$this->is_secondary = ! $router->is_default( $this->current );
		// Collect only where the text on the page really is the source language.
		// With the interface option on, a secondary-language page has WordPress'
		// own menus, buttons and dialogs already rendered from that language's
		// pack — collecting there files Arabic or Dutch as if it were English to
		// be translated. Source pages still discover everything.
		// An administrator reading the page — or the site reading it again as a
		// guest right after (GuestScan): the words only guests see.
		$this->do_collect   = ( current_user_can( 'manage_options' ) || GuestScan::active() ) && ! empty( $this->secondary );
		if ( $this->do_collect && $this->is_secondary && Locale::$active ) {
			$this->do_collect = false;
		}
		// A header, footer or popup template opened on its own: its text is collected
		// on the pages that use it, not filed as a page of its own.
		if ( $this->do_collect && \TranslateRocket\BuilderMode::template_view() ) {
			$this->do_collect = false;
		}
		// Side by side, the other plugin serves its own translated pages on its
		// own addresses (/en/about/): their text is not the source language. Collect
		// only where WordPress still runs in the source language.
		// 14/12/2026 (anonymous report, 1.8.87: nl_BE site with Polylang, «reading found no text, 22 pages listed»;
		// reproduced): the locales were compared whole, nl_BE against nl_NL (the catalogue's locale for «nl»), so on a
		// Belgian, British, Austrian… site nothing was ever collected. The language is what counts.
		if ( $this->do_collect && \TranslateRocket\Coexistence::on() && '' === \TranslateRocket\Coexistence::preview_language()
			&& function_exists( 'determine_locale' )
			&& self::language_of_locale( determine_locale() ) !== self::language_of_locale( \TranslateRocket\Languages::locale( $router->default_language() ) ) ) {
			$this->do_collect = false;
		}

		// An independent copy is being served for this page: it's already a real,
		// target-language post, so the engine must not translate or collect it.
		if ( CopyServer::is_serving_copy() ) {
			return false;
		}

		if ( ! $this->is_secondary && ! $this->do_collect ) {
			return false;
		}
		// Leave excluded paths entirely untouched (no translating, no collecting).
		if ( NoTranslate::path_excluded( $router->current_clean_path() ) ) {
			return false;
		}
		// Only on source pages: on a translated page the observer would see our own
		// translations being written in, and file them as source text.
		self::$collect_injected = $this->do_collect && ! $this->is_secondary;
		return true;
	}

	/**
	 * Close the page buffer we opened, deterministically, at shutdown.
	 *
	 * A whole-page translation pass can only work by buffering the complete render
	 * (ob_start with the process() callback), which by design spans many function
	 * calls and cannot be paired with ob_get_clean() in the same scope. To avoid
	 * relying on PHP's implicit teardown — and any buffer-stack misalignment with
	 * other components — we flush down to (and including) our own level here.
	 */
	public function close_buffer(): void {
		if ( $this->buffer_level < 1 ) {
			return;
		}
		$target             = $this->buffer_level;
		$this->buffer_level = 0;
		while ( ob_get_level() >= $target ) {
			if ( false === ob_end_flush() ) {
				break;
			}
		}
		\TranslateRocket\Integrations\PageCacheAddress::address_back();
	}

	/**
	 * Whether this request is safe to cache: a plain anonymous GET of a real page
	 * (no query string, not a 404 / search / feed).
	 */
	private function cacheable_request(): bool {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		// Una pagina con parametri veri (una ricerca, un filtro, una paginazione a
		// query) non si mette in cache. I parametri di sola provenienza invece non
		// cambiano nulla di cio' che si legge, quindi non devono impedirla.
		if ( ! empty( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only cache gate.
			$veri = array_diff_key( $_GET, array_flip( self::tracking_params() ) ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only cache gate.
			if ( ! empty( $veri ) ) {
				return false;
			}
		}
		if ( function_exists( 'is_404' ) && is_404() ) {
			return false;
		}
		if ( function_exists( 'is_search' ) && is_search() ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return false;
		}
		// Respect the standard "don't cache this page" flag (WooCommerce sets it on
		// cart/checkout/account and whenever the cart has items; so do cache plugins).
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}
		// WooCommerce dynamic pages, even before that flag is set.
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		// 14/10/2026 (security research): a visitor who is not logged in can still see a page of their own —
		// a password-protected post they unlocked, their name and e-mail in the comment form, their comment
		// waiting for moderation, their cart. Stored, it was served to everyone for six hours. As the page-cache
		// plugins do: no cache for such visitors, and none for a password-protected post at all.
		foreach ( array_keys( $_COOKIE ) as $c ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only the names are compared.
			if ( preg_match( '/^(wp-postpass_|comment_author_|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session_|wordpress_logged_in_|wp-settings-)/', (string) $c ) ) {
				return false;
			}
		}
		if ( function_exists( 'is_singular' ) && is_singular() ) {
			$p = get_queried_object();
			if ( $p instanceof \WP_Post && '' !== (string) $p->post_password ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Current request URI (path + query), sanitized.
	 */
	private function request_uri(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		// I parametri di tracciamento cambiano l'indirizzo ma non la pagina: se
		// entrassero nella chiave, ogni visita da una campagna, da un social o da un
		// QR sarebbe una voce di cache diversa — cioe' il traffico che costa di piu'
		// non userebbe mai la cache.
		$pezzi = explode( '?', $uri, 2 );
		// Security audit 7/10/2026: /Garden/, /garden/ and /g%61rden/ are the same page for WordPress;
		// one cache entry for all of them, or a visitor could fill the cache with spellings.
		$pezzi[0] = strtolower( rawurldecode( $pezzi[0] ) );
		if ( isset( $pezzi[1] ) ) {
			parse_str( $pezzi[1], $par );
			$resta = array_diff_key( $par, array_flip( self::tracking_params() ) );
			$uri   = $pezzi[0] . ( empty( $resta ) ? '' : '?' . http_build_query( $resta ) );
		} else {
			$uri = $pezzi[0];
		}
		return $uri;
	}

	/**
	 * Query parameters that only say where the visitor came from.
	 *
	 * They are dropped from the cache key and ignored when deciding whether a
	 * request can be cached at all. The list can be extended by a site that uses
	 * its own tracking parameter.
	 *
	 * @return string[]
	 */
	private static function tracking_params(): array {
		$lista = array(
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_term',
			'utm_content',
			'utm_id',
			'gclid',
			'gbraid',
			'wbraid',
			'fbclid',
			'msclkid',
			'ttclid',
			'twclid',
			'igshid',
			'mc_cid',
			'mc_eid',
			'_gl',
			'yclid',
			// Aggiunti il 25/9/2026 (casi raccolti, cache 29), come fanno Cache Enabler, WP Super
			// Cache e Breeze: srsltid lo mette Google Shopping su ogni clic verso un prodotto,
			// quindi su un negozio era la maggior parte del traffico a pagamento, ritradotto a
			// ogni visita. Nessuno di questi cambia cio' che la pagina mostra.
			'srsltid',
			'utm_expid',
			'dclid',
			'ref',
			'usqp',
			'cn-reloaded',
			'age-verified',
			'_ke',
			'fb_action_ids',
			'fb_action_types',
			'fb_source',
			'epik',
			'li_fat_id',
			'sc_cid',
			'pk_campaign',
			'pk_kwd',
		);
		/**
		 * Filters the query parameters treated as tracking-only.
		 *
		 * @param string[] $lista Parameter names.
		 */
		return (array) apply_filters( 'trrocket_tracking_params', $lista );
	}

	/**
	 * Localize one content href to the current secondary language.
	 *
	 * Returns the href unchanged unless it is an internal page URL (root-relative
	 * or absolute on this site's host) that routes and carries no language prefix.
	 *
	 * @param string $href      Raw href attribute value.
	 * @param string $home_host Host of home_url().
	 * @param string $home_path Path prefix of home_url() ('' unless WP lives in a sub-directory).
	 * @return string Localized (or original) href.
	 */
	/**
	 * An attribute value that is an address, or JSON holding addresses under «url», «link» or «href»: the addresses
	 * of this site get the language (22/10/2026, builders' «link on the whole box»).
	 *
	 * @param string $val       Attribute value.
	 * @param string $home_host Site host.
	 * @param string $home_path Site path.
	 */
	/**
	 * The «url» values of Divi's et_link_options_data script, localized (22/10/2026).
	 *
	 * @param string $out Finished page.
	 */
	private function localize_divi_links( string $out ): string {
		$raw_home  = (string) get_option( 'home' );
		$home_host = (string) wp_parse_url( $raw_home, PHP_URL_HOST );
		$home_path = rtrim( (string) wp_parse_url( $raw_home, PHP_URL_PATH ), '/' );
		return (string) preg_replace_callback(
			'/(et_link_options_data\s*=\s*)(\[[^;]*?\])\s*;/',
			function ( $s ) use ( $home_host, $home_path ) {
				$json = (string) preg_replace_callback(
					'/("url"\s*:\s*)"((?:[^"\\\\]|\\\\.)*)"/',
					function ( $m ) use ( $home_host, $home_path ) {
						$u = json_decode( '"' . $m[2] . '"' );
						if ( ! is_string( $u ) ) {
							return $m[0];
						}
						$l = $this->localize_href( $u, $home_host, $home_path );
						return $l === $u ? $m[0] : $m[1] . wp_json_encode( $l );
					},
					$s[2]
				);
				return $s[1] . $json . ';';
			},
			$out
		);
	}

	private function localize_in_value( string $val, string $home_host, string $home_path ): string {
		$t = ltrim( $val );
		if ( '' === $t ) {
			return $val;
		}
		if ( '{' !== $t[0] && '[' !== $t[0] ) {
			return $this->localize_href( $val, $home_host, $home_path );
		}
		$data = json_decode( $val, true );
		if ( ! is_array( $data ) ) {
			return $val;
		}
		$changed = false;
		$walk    = function ( &$node ) use ( &$walk, &$changed, $home_host, $home_path ) {
			foreach ( $node as $k => &$v ) {
				if ( is_array( $v ) ) {
					$walk( $v );
				} elseif ( is_string( $v ) && in_array( (string) $k, array( 'url', 'link', 'href' ), true ) ) {
					$n = $this->localize_href( $v, $home_host, $home_path );
					if ( $n !== $v ) {
						$v       = $n;
						$changed = true;
					}
				}
			}
		};
		$walk( $data );
		return $changed ? (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) : $val;
	}

	private function localize_href( string $href, string $home_host, string $home_path ): string {
		return self::localize_link( $href, $home_host, $home_path, $this->current, $this->secondary );
	}

	/**
	 * The same, usable outside a page: a fragment fetched by AJAX (Fragment).
	 *
	 * @param string   $href      Link as written.
	 * @param string   $home_host Host of the raw home URL.
	 * @param string   $home_path Path prefix of the raw home URL ('' at the root).
	 * @param string   $current   Language to send the link to.
	 * @param string[] $secondary Every secondary language (a link already in one is left).
	 */
	public static function localize_link( string $href, string $home_host, string $home_path, string $current, array $secondary ): string {
		if ( '' === $href || '#' === $href[0] || '?' === $href[0] ) {
			return $href;
		}
		if ( '/' === $href[0] ) {
			// Protocol-relative ("//host/…") is treated as external.
			if ( isset( $href[1] ) && '/' === $href[1] ) {
				return $href;
			}
		} elseif ( preg_match( '#^https?://#i', $href ) ) {
			$host = (string) wp_parse_url( $href, PHP_URL_HOST );
			if ( 0 !== strcasecmp( $host, $home_host ) ) {
				return $href;
			}
		} else {
			// mailto:, tel:, javascript:, data:, and rare document-relative paths.
			return $href;
		}

		$parts = wp_parse_url( $href );
		if ( false === $parts ) {
			return $href;
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';

		// In a sub-directory install only the part after the home path is routable.
		$rest = $path;
		if ( '' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$rest = (string) substr( $path, strlen( $home_path ) );
		}
		if ( '' === $rest ) {
			$rest = '/';
		}
		if ( '/' !== $rest[0] ) {
			return $href;
		}
		// System paths and direct file links (PDFs, images…) are never language-routed.
		if ( 0 === strpos( $rest, '/wp-' ) || preg_match( '/\.[a-z0-9]{2,5}$/i', $rest ) ) {
			return $href;
		}
		// A login screen moved to its own address by another plugin: no language either (ticket 61).
		if ( '/' !== $rest && Plugin::instance()->router()->is_login_path( $rest ) ) {
			return $href;
		}
		// Already carrying a language prefix — ours or another configured language's
		// (e.g. switcher links) — including via a nulled-prefix exact match.
		foreach ( array_merge( array( $current ), $secondary ) as $code ) {
			if ( $rest === '/' . $code || 0 === strpos( $rest, '/' . $code . '/' ) ) {
				// 25/10/2026 (translaterocket.com navigated as a visitor: the theme writes home_url( '/support/' ), which
				// is already /it/support/ here, and every click went through a 301 to /it/assistenza/): a link in the
				// CURRENT language still gets the page's translated address. Other languages (the switcher) stay as they are.
				if ( $code === $current && strlen( $rest ) > strlen( '/' . $code . '/' ) ) {
					$router = Plugin::instance()->router();
					if ( null !== $router ) {
						$dentro = (string) substr( $rest, strlen( '/' . $code ) );
						// /it/login/ written by a plugin that moved the login screen: back to /login/ (ticket 61).
						if ( $router->is_login_path( $dentro ) ) {
							return $router->login_url_without_language( $href );
						}
						$nuovo  = $router->translated_link_path( $dentro, $current );
						if ( $nuovo !== $dentro ) {
							$suffix = ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
							$path2  = $home_path . '/' . $code . $nuovo;
							return isset( $parts['host'] ) ? ( isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '//' ) . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . $path2 . $suffix : $path2 . $suffix;
						}
					}
				}
				return $href;
			}
		}

		$suffix   = ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' )
			. ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
		// A language on a domain of its own (mywebsite.de): no /de/ prefix. A root-relative link is
		// already right (the browser resolves it on that domain); an absolute one moves to the domain.
		$router = Plugin::instance()->router();
		// 20/10/2026: the target page's translated slug, not only the language prefix (/it/albergo-aurora/, not
		// /it/aurora/): the link lands where the switcher, canonical and hreflang point. Only the path is
		// looked at; the query and the fragment stay as written.
		if ( null !== $router ) {
			$rest = $router->translated_link_path( $rest, $current );
		}
		if ( null !== $router && $router->has_own_domain( $current ) ) {
			return isset( $parts['host'] ) ? $router->language_base( $current ) . $rest . $suffix : $href;
		}
		$new_path = $home_path . '/' . $current . $rest;
		if ( isset( $parts['host'] ) ) {
			$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '//';
			$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
			return $scheme . $parts['host'] . $port . $new_path . $suffix;
		}
		return $new_path . $suffix;
	}

	/**
	 * Whether this request is a page shown inside a frame that its plugin prints without <html> (GiveWP's
	 * donation form and receipt views).
	 */
	private static function is_frame_view(): bool {
		$route = isset( $_GET['givewp-route'] ) ? sanitize_key( wp_unslash( $_GET['givewp-route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$views = array( 'donation-form-view', 'donation-confirmation-receipt-view' );
		/**
		 * Whether a page printed without <html> is translated as a whole page.
		 *
		 * @param bool $is_view Default: GiveWP's form and receipt views.
		 */
		return (bool) apply_filters( 'trrocket_translate_frame_view', in_array( $route, $views, true ) );
	}

	/**
	 * Whether a <script>'s attributes say JavaScript: no type, or text/javascript, module,
	 * application/javascript. (The old test let the optional quote match nothing and read
	 * «"text/javascript» as another type: every block a plugin printed by hand with
	 * type="text/javascript" was skipped — Ultimate FAQ's question list, 4/10/2026.)
	 *
	 * @param string $attrs The tag's attributes.
	 */
	private static function is_js_type( string $attrs ): bool {
		if ( ! preg_match( '#\btype\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $attrs, $t ) ) {
			return true;
		}
		$type = strtolower( trim( (string) ( '' !== ( $t[1] ?? '' ) ? $t[1] : ( '' !== ( $t[2] ?? '' ) ? $t[2] : ( $t[3] ?? '' ) ) ) ) );
		return in_array( $type, array( '', 'text/javascript', 'module', 'application/javascript' ), true );
	}

	/**
	 * Give the <body> back the attributes the page wrote on it. A plugin that prints an element
	 * the <head> cannot hold (a <div> from an assistant, a bar, a tracking pixel) makes the parser
	 * open <body> right there; the real <body id="the7-body" class="elementor-kit-7 …"> that comes
	 * later is then dropped with all its attributes. Browsers merge them; the translated page lost
	 * them and with them the theme's fonts, colours, fixed header and footer menus (report from a
	 * site with The7, Elementor, WooCommerce and Angie, 5/10/2026).
	 *
	 * @param \DOMDocument $dom  Parsed page.
	 * @param string       $html The HTML it was parsed from.
	 */
	private static function keep_body_attributes( \DOMDocument $dom, string $html ): void {
		if ( ! preg_match( '#<body\b([^>]*)>#i', $html, $m ) || '' === trim( $m[1] ) ) {
			return;
		}
		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( ! ( $body instanceof \DOMElement ) ) {
			return;
		}
		$probe = new \DOMDocument();
		$prev  = libxml_use_internal_errors( true );
		\TranslateRocket\Frontend\Utf8Html::load( $probe, '<html><body' . $m[1] . '></body></html>', LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$orig = $probe->getElementsByTagName( 'body' )->item( 0 );
		if ( ! ( $orig instanceof \DOMElement ) ) {
			return;
		}
		foreach ( $orig->attributes as $a ) {
			if ( ! $body->hasAttribute( $a->nodeName ) ) {
				$body->setAttribute( $a->nodeName, $a->nodeValue );
			}
		}
	}

	/**
	 * Output-buffer callback.
	 *
	 * @param string $html Buffered page HTML.
	 */
	public function process( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}
		if ( false === stripos( $html, '<html' ) ) {
			if ( ( ! $this->is_secondary && ! $this->do_collect ) || ! self::is_frame_view() || false === strpos( $html, '<' ) ) {
				return $html;
			}
			// GiveWP 3 (100k sites) shows its donation form inside an iframe whose page it prints without
			// <html> or <body>; on /it/ every label, amount and button of the form stayed in English
			// (4/10/2026). That fragment is the whole page of the frame: it is read as a document.
			$html = "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"></head><body>" . $html . '</body></html>';
		}

		// Shield <script>/<style>/<textarea> bodies from the parser before it can
		// eat closing tags inside them (see mask_raw_text()). $html itself stays
		// untouched so the early-return paths below still serve the original page.
		$masked = $this->mask_raw_text( $html );

		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		\TranslateRocket\Frontend\Utf8Html::load( $dom, $masked, LIBXML_NOWARNING | LIBXML_NOERROR ); // 26/10/2026: UTF-8 on every libxml (Arabic read as «Ø / Ù»)
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath = new \DOMXPath( $dom );
		self::keep_body_attributes( $dom, $masked );

		$skip = '';
		foreach ( self::SKIP_PARENTS as $tag ) {
			// `title` sta in questo elenco per il titolo del documento, che si
			// traduce per conto suo piu' sotto. Ma <title> e' anche il NOME di
			// un'icona SVG, quello che legge un lettore di schermo: escludendolo
			// per tag restavano inglesi tutte le icone dei temi, e non comparivano
			// nemmeno nell'elenco delle frasi (23/09/2026). Si salta quindi solo
			// il <title> che sta nella testata del documento.
			$skip .= ( 'title' === $tag ) ? "ancestor::title[parent::head] or " : "ancestor::{$tag} or ";
		}
		// translate="no" on <html> or <body> is for the browser's own translator («don't
		// offer to translate this page»: Weglot writes it, and so do owners who dislike the
		// popup). Taken as «skip the whole page» it left sites untranslated with no clue why
		// (casi raccolti, siti-veri 30, 25/9/2026). Inside the page it is still respected.
		$skip   .= "ancestor::*[@id='wpadminbar'] or ancestor::*[@id='trrocket-ve-bar'] or ancestor::*[@translate='no'][not(self::html or self::body)]";
		$skip_el = "ancestor-or-self::*[@id='wpadminbar'] or ancestor-or-self::*[@id='trrocket-ve-bar'] or ancestor-or-self::*[@translate='no'][not(self::html or self::body)]";
		// The «do not translate» marks of the other translation tools: Google's class (used by many
		// themes and by GTranslate), TranslatePress' and Weglot's attributes. A site that migrates
		// keeps what it had excluded on purpose (casi raccolti, siti-veri 24). On <html>/<body> they
		// mean «no browser popup», like translate="no": the page is still translated.
		$segni    = "[contains(concat(' ',normalize-space(@class),' '),' notranslate ') or contains(concat(' ',normalize-space(@class),' '),' skiptranslate ') or @data-no-translation or @data-wg-notranslate or @data-notranslate][not(self::html or self::body)]";
		$skip    .= ' or ancestor::*' . $segni;
		$skip_el .= ' or ancestor-or-self::*' . $segni;
		// Tooling that only administrators see (debug panels, page-builder helpers): not
		// page content, so never collected — and never translated either.
		// 16/10/2026 (WoodMart demo: 11,8 s to find the text, 92% of it here): only the prefixes that are in
		// this page at all. 23 prefixes, three ancestor walks each, for every piece of text, cost seconds on a
		// heavy theme; a prefix absent from the HTML can never match, so leaving it out changes nothing.
		// NoTranslate::EXACT_CLASSES are whole class names: «elementor-hidden» as a prefix also caught
		// «elementor-hidden-mobile/-tablet/-desktop», Elementor's per-device visibility, and those blocks
		// were never translated.
		foreach ( NoTranslate::tool_prefixes() as $prefix ) {
			$p = str_replace( "'", '', (string) $prefix );
			if ( '' === $p || false === stripos( $html, $p ) ) {
				continue;
			}
			if ( in_array( $p, NoTranslate::EXACT_CLASSES, true ) ) {
				$skip    .= " or ancestor::*[contains(concat(' ',normalize-space(@class),' '),' {$p} ')]";
				$skip_el .= " or ancestor-or-self::*[contains(concat(' ',normalize-space(@class),' '),' {$p} ')]";
				continue;
			}
			$skip    .= " or ancestor::*[starts-with(@id,'{$p}')] or ancestor::*[contains(concat(' ',normalize-space(@class),' '),' {$p}')] or ancestor::*[starts-with(@class,'{$p}')]";
			$skip_el .= " or ancestor-or-self::*[starts-with(@id,'{$p}')] or ancestor-or-self::*[contains(concat(' ',normalize-space(@class),' '),' {$p}')] or ancestor-or-self::*[starts-with(@class,'{$p}')]";
		}

		// User-configured CSS selectors to leave untranslated.
		$extra = NoTranslate::xpath_skip( $html );
		if ( '' !== $extra ) {
			$skip    .= ' or ' . $extra;
			$skip_el .= ' or ' . $extra;
		}

		// Il predicato per gli ELEMENTI interi (le frasi unite): serve sia la lista dei
		// tag da non toccare (code, pre, script...) sia le condizioni di $skip_el, e tutte
		// con «ancestor-or-self», perche' qui si sceglie un elemento e un elemento non e'
		// antenato di se stesso. $skip ha i tag ma solo come antenati; $skip_el ha le
		// condizioni giuste ma non i tag. Da qui il terzo.
		$skip_unit = '';
		foreach ( self::SKIP_PARENTS as $tag ) {
			$skip_unit .= ( 'title' === $tag ) ? "ancestor-or-self::title[parent::head] or " : "ancestor-or-self::{$tag} or ";
		}
		$skip_unit .= $skip_el;

		$collected = array();
		$changed   = false;

		// Materialize every node the engine will touch, then resolve translations
		// for exactly the texts present on THIS page in one batch. On small sites
		// that filters the cached full map (same cost as before); on huge sites
		// (100k+ strings) it becomes an indexed batch lookup, so memory stays
		// proportional to the page instead of the whole site.
		$text_nodes = iterator_to_array( $xpath->query( "//text()[not({$skip})]" ) );

		// Frasi spezzate da un link o da una parola in grassetto: si leggono intere,
		// con i tag al posto loro (vedi InlineText). I nodi di testo che stanno
		// dentro una di queste frasi non si raccolgono piu' uno per uno: sarebbero
		// pezzi senza senso («Read the», «or»). Filtro disattivabile per chi ha un
		// tema che ne soffre.
		$units      = array();
		$unit_texts = array();
		// Gli oggetti dei nodi vanno tenuti vivi finche' si usa spl_object_id: quando
		// PHP libera un DOMNode, lo stesso numero puo' finire a un altro nodo.
		$unit_refs  = array();
		if ( apply_filters( 'trrocket_merge_inline', true ) ) {
			// ⚠️ $skip_el, non $skip: il primo dice «l'elemento stesso o un suo antenato»,
			// il secondo solo «un antenato». Qui si sceglie un ELEMENTO, e un elemento non
			// e' antenato di se stesso: con $skip un <p translate="no"> o un <code> che
			// contiene del testo veniva preso lo stesso. Trovato in revisione il 20/9.
			foreach ( InlineText::units( $xpath, $skip_unit ) as $unit_el ) {
				$src = InlineText::source( $unit_el );
				if ( '' === $src || self::is_noise( $src ) || NoTranslate::text_excluded( $src ) ) {
					continue;
				}
				$units[] = array( 'el' => $unit_el, 'src' => $src );
				foreach ( $xpath->query( './/text()', $unit_el ) as $inner ) {
					$unit_refs[]                          = $inner;
					$unit_texts[ spl_object_id( $inner ) ] = true;
				}
			}
		}
		$attr_nodes = self::attr_nodes( $xpath, $skip_el );
		// Le immagini: il loro `src` si tratta come tutto il resto, cioe' come una
		// cosa che puo' avere una versione per lingua. Serve a chi ha una foto con
		// del testo dentro, una locandina, un banner: tradurre la didascalia non
		// basta se l'immagine stessa parla un'altra lingua.
		$img_nodes = self::media_nodes( $xpath, $skip_el );
		// 1.8.30: alt / title / ARIA label added for this language to elements that have none in the original. The
		// elements are marked now, while they still have their original text and address, and filled at the end.
		$props_marked = $this->is_secondary && AddedProps::mark( $xpath, $skip_el, $this->current, VisualEditor::is_editing() );

		$desc_nodes   = iterator_to_array( $xpath->query( '//meta[@name="description"]/@content' ) );
		// Social e parole chiave. ⚠️ Prima questi venivano SOLO tradotti se il
		// testo capitava di essere gia' in mappa, e non venivano mai raccolti: su
		// un sito con Yoast o Rank Math, che mettono un titolo social diverso da
		// quello della pagina, l'anteprima su Facebook e LinkedIn restava nella
		// lingua di partenza per sempre. Adesso si raccolgono come tutto il resto.
		$social_nodes = iterator_to_array( $xpath->query( '//meta[@property="og:title" or @property="og:description" or @property="og:site_name" or @property="og:image:alt" or @name="twitter:title" or @name="twitter:description" or @name="twitter:image:alt" or @name="twitter:label1" or @name="twitter:label2" or @name="keywords"]/@content' ) );
		$title_nodes  = iterator_to_array( $xpath->query( '//head/title' ) );

		// Structured data: the prose inside JSON-LD (FAQ questions and answers, article
		// headlines, descriptions). Read from the decoded data, per placeholder.
		$schema_texts = array();
		foreach ( $this->schema_tokens as $token ) {
			if ( isset( $this->raw_blocks[ $token ] ) ) {
				$schema_texts[ $token ] = Schema::strings( $this->raw_blocks[ $token ] );
			}
		}
		// The text of the reviews (29/12/2026: the review read in Italian on the page was described to Google in
		// English). Looked up only, never filed: the page that shows the review files it, as the visitor reads it.
		$review_texts = array();
		if ( $this->is_secondary ) {
			foreach ( $this->schema_tokens as $token ) {
				if ( isset( $this->raw_blocks[ $token ] ) && false !== strpos( $this->raw_blocks[ $token ], 'reviewBody' ) ) {
					foreach ( Schema::review_paragraphs( $this->raw_blocks[ $token ] ) as $text ) {
						// WordPress prints a comment with curly quotes; the structured data keeps the straight ones.
						$review_texts[ $text ] = trim( html_entity_decode( wptexturize( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					}
				}
			}
		}
		// Sentences a theme or plugin hands to its scripts (wp_localize_script).
		$extra_texts = array();
		foreach ( $this->extra_tokens as $token ) {
			if ( isset( $this->raw_blocks[ $token ] ) ) {
				if ( isset( $this->sr7_tokens[ $token ] ) ) {
					$extra_texts[ $token ] = \TranslateRocket\Integrations\SliderRevolution::strings( $this->raw_blocks[ $token ] );
					continue;
				}
				$extra_texts[ $token ] = isset( $this->mf_tokens[ $token ] ) ? MetFormTemplate::strings( $this->raw_blocks[ $token ] ) : ScriptData::strings( $this->raw_blocks[ $token ] );
			}
		}

		$map   = array();
		$affix = array(
			'first' => array(),
			'last'  => array(),
		);
		if ( $this->is_secondary ) {
			$candidates = array();
			foreach ( $schema_texts as $texts ) {
				foreach ( $texts as $text ) {
					$candidates[] = $text;
					// «Product - Site name»: its parts may be known when the whole is not.
					foreach ( Schema::pieces( $text ) as $piece ) {
						$candidates[] = $piece;
					}
				}
			}
			foreach ( $review_texts as $text => $printed ) {
				$candidates[] = (string) $text;
				$candidates[] = $printed;
			}
			foreach ( $extra_texts as $texts ) {
				foreach ( $texts as $text ) {
					$candidates[] = $text;
				}
			}
			foreach ( $units as $unit ) {
				$candidates[] = $unit['src'];
			}
			foreach ( $text_nodes as $node ) {
				$candidates[] = trim( (string) $node->nodeValue );
				// «Protetto: Titolo» in a list: the prefix is WordPress's own and localized, the title alone is
				// the string that was collected (8/10/2026, titles of protected posts stayed untranslated).
				$senza = $this->without_title_prefix( trim( (string) $node->nodeValue ) );
				if ( null !== $senza ) {
					$candidates[] = $senza[1];
				}
				foreach ( self::quoted( (string) $node->nodeValue ) as $q ) {
					$candidates[] = $q;
				}
			}
			foreach ( $attr_nodes as $attr => $els ) {
				foreach ( $els as $el ) {
					$candidates[] = trim( (string) $el->getAttribute( $attr ) );
					foreach ( (array) self::list_pieces( $attr, (string) $el->getAttribute( $attr ) ) as $piece ) {
						$candidates[] = $piece;
					}
					foreach ( self::settings_strings( $attr, (string) $el->getAttribute( $attr ) ) as $piece ) {
						$candidates[] = $piece;
					}
					foreach ( self::quoted( (string) $el->getAttribute( $attr ) ) as $q ) {
						$candidates[] = $q;
					}
				}
			}
			foreach ( $img_nodes as $media ) {
				list( $el, $attr ) = $media;
				foreach ( self::media_urls( (string) $el->getAttribute( $attr ), $attr ) as $url ) {
					$candidates[] = $url;
				}
			}
			foreach ( $desc_nodes as $meta ) {
				$candidates[] = trim( (string) $meta->nodeValue );
			}
			foreach ( $social_nodes as $social ) {
				$candidates[] = trim( (string) $social->nodeValue );
				$split        = self::title_pieces( trim( (string) $social->nodeValue ) );
				foreach ( null === $split ? array() : $split[0] as $piece ) {
					$candidates[] = trim( $piece );
				}
			}
			foreach ( $title_nodes as $title_el ) {
				$candidates[] = trim( (string) $title_el->textContent );
				$split        = self::title_pieces( trim( (string) $title_el->textContent ) );
				foreach ( null === $split ? array() : $split[0] as $piece ) {
					$candidates[] = trim( $piece );
				}
			}
			$map = Strings::translate_texts( $candidates, $this->current );
			$affix = self::affix_index( $map );
		}

		// On a translated page, set the document language for SEO/accessibility, and
		// the text direction so right-to-left languages (Arabic, Hebrew, Persian…)
		// render correctly instead of left-to-right.
		if ( $this->is_secondary && null !== $dom->documentElement ) {
			// og:locale is printed by SEO plugins and themes from get_locale(), which
			// is the site's language unless «translate the interface» is on: the
			// Italian page told Facebook it was in English. The page's own value wins.
			$og_locale = \TranslateRocket\Languages::locale( $this->current );
			if ( '' !== $og_locale ) {
				foreach ( $xpath->query( '//meta[@property="og:locale"]/@content' ) as $og ) {
					if ( $og->ownerElement instanceof \DOMElement && trim( (string) $og->nodeValue ) !== $og_locale ) {
						$og->ownerElement->setAttribute( 'content', $og_locale );
						$changed = true;
					}
				}
				// 21/10/2026: one og:locale only. An SEO plugin we do not recognise prints its own and we add ours:
				// Facebook reads the first, validators flag the repeat. The first one stays.
				$tutti = iterator_to_array( $xpath->query( '//head/meta[@property="og:locale"]' ) );
				foreach ( array_slice( $tutti, 1 ) as $doppio ) {
					if ( $doppio instanceof \DOMElement && $doppio->parentNode ) {
						$doppio->parentNode->removeChild( $doppio );
						$changed = true;
					}
				}
			}
			$dom->documentElement->setAttribute( 'lang', $this->current );
			if ( \TranslateRocket\Languages::is_rtl( $this->current ) ) {
				$dom->documentElement->setAttribute( 'dir', 'rtl' );
			}
			$changed = true;
		}

		// Text nodes. In visual-edit mode we also wrap each one with its source so
		// the editor can map a clicked element back to its string — collect into an
		// array first so replacing nodes mid-loop is safe.
		// Only enable visual-edit wrapping on a SECONDARY language — you can't
		// translate the source language into itself.
		$editing = VisualEditor::is_editing() && $this->is_secondary;

		// Le frasi intere: si raccolgono cosi' come sono e, se c'e' la traduzione, si
		// riscrive il paragrafo riusando i tag della pagina (mai quelli che arrivano
		// dalla traduzione). Se la traduzione non c'e' ancora, o i segnaposto non
		// tornano, non si tocca niente: i pezzi vecchi restano e il visitatore vede
		// quello che vedeva prima.
		// «Show original» under the reviews: how they read before the translation (off unless the owner wants it).
		$review_notes = $this->is_secondary && ! $editing && ReviewNote::on() ? ReviewNote::before( $xpath ) : array();
		$unit_done = array();
		foreach ( $units as $unit ) {
			$src = $unit['src'];
			if ( $this->do_collect ) {
				$collected[] = array(
					'original' => $src,
					'type'     => 'text',
					'context'  => null,
				);
			}
			$inner = iterator_to_array( $xpath->query( './/text()', $unit['el'] ) );
			foreach ( $inner as $node ) {
				$unit_refs[] = $node;
			}
			if ( isset( $map[ $src ] ) && InlineText::apply( $unit['el'], $map[ $src ] ) ) {
				foreach ( $inner as $node ) {
					$unit_done[ spl_object_id( $node ) ] = true;
				}
				$changed = true;
			}
			if ( $editing ) {
				// Frase intera senza traduzione, ma coi pezzi tradotti da una versione
				// vecchia: il visitatore la vede tradotta (pezzo per pezzo), l'editor la
				// mostrava in inglese con la casella vuota. Si mostra come la vede il
				// visitatore e la casella si riempie con la frase ricomposta (24/9/2026).
				$composto = isset( $map[ $src ] ) ? null : InlineText::compose( $src, $map );
				if ( null !== $composto && InlineText::apply( $unit['el'], $composto ) ) {
					$changed = true;
				}
				// Nell'editor visivo la frase si clicca tutta insieme: il pezzo
				// dentro il link non ha vita propria.
				$cls = (string) $unit['el']->getAttribute( 'class' );
				$add = ( isset( $map[ $src ] ) || null !== $composto || isset( Gettext::$wp_translated[ trim( wp_strip_all_tags( $src ) ) ] ) ) ? 'trrocket-ed' : 'trrocket-ed trrocket-ed-untr';
				$unit['el']->setAttribute( 'class', '' === $cls ? $add : $cls . ' ' . $add );
				$unit['el']->setAttribute( 'data-trr-src', rawurlencode( $src ) );
				if ( isset( Gettext::$originals[ trim( wp_strip_all_tags( $src ) ) ] ) ) { // a label WordPress translated (1.8.21)
					$unit['el']->setAttribute( 'data-trr-orig', rawurlencode( Gettext::$originals[ trim( wp_strip_all_tags( $src ) ) ] ) );
				}
				// La frase intera ha dei segnaposto: nel riquadro dell'editor non si puo'
				// mettere il testo come si vede sulla pagina, perche' li' i segnaposto non
				// ci sono e chi corregge a mano si vedrebbe rifiutare il salvataggio senza
				// capire perche'. Si passa la traduzione COSI' COM'E' (o la frase di
				// partenza, se non e' ancora tradotta). Trovato in revisione il 20/9.
				$unit['el']->setAttribute( 'data-trr-parts', '1' );
				$unit['el']->setAttribute( 'data-trr-cur', rawurlencode( isset( $map[ $src ] ) ? $map[ $src ] : (string) $composto ) );
				foreach ( iterator_to_array( $xpath->query( './/text()', $unit['el'] ) ) as $node ) {
					$unit_refs[]                        = $node;
					$unit_done[ spl_object_id( $node ) ] = true;
				}
				$changed = true;
			}
		}
		foreach ( $text_nodes as $node ) {
			// Pezzo di una frase gia' riscritta per intero: quel nodo non e' piu'
			// nella pagina, e anche solo leggerlo farebbe saltare tutto. Il
			// controllo va PRIMA di toccare il nodo.
			if ( isset( $unit_done[ spl_object_id( $node ) ] ) ) {
				continue;
			}
			$text = trim( (string) $node->nodeValue );
			if ( '' === $text || ! preg_match( '/\p{L}/u', $text ) || self::is_noise( $text ) || NoTranslate::text_excluded( $text ) ) {
				continue;
			}
			// Pezzo di una frase che leggiamo intera: la frase e' gia' stata raccolta,
			// il pezzo no. Resta pero' la traduzione vecchia, se c'e', cosi' i siti che
			// hanno gia' tradotto a pezzi non peggiorano da un aggiornamento all'altro.
			$is_piece = isset( $unit_texts[ spl_object_id( $node ) ] );
			$senza    = $this->without_title_prefix( $text ); // «Protected: Title» → the title alone
			if ( $this->do_collect && ! $is_piece ) {
				$collected[] = array(
					'original' => null !== $senza ? $senza[1] : $text,
					'type'     => 'text',
					'context'  => null,
				);
			}
			// The visitor already reads this text in the page language: our translation, or a label
			// WordPress itself translated («Cerca», the 404 page). The visual editor must not count
			// it as missing (73% on a page translated in full, 1.8.30.4).
			$tradotto = isset( Gettext::$wp_translated[ $text ] );
			if ( isset( $map[ $text ] ) ) {
				$node->nodeValue = str_replace( $text, $map[ $text ], (string) $node->nodeValue );
				$changed         = true;
				$tradotto        = true;
			} elseif ( null !== $senza && isset( $map[ $senza[1] ] ) ) {
				$node->nodeValue = str_replace( $text, $senza[0] . $map[ $senza[1] ], (string) $node->nodeValue );
				$changed         = true;
				$tradotto        = true;
			} else {
				$with = self::with_quoted( $text, $map );
				if ( null === $with ) {
					$with = self::with_affix( $text, $map, $affix );
				}
				if ( null !== $with ) { // only a name inside the sentence: the rest may still be in the source language
					$node->nodeValue = str_replace( $text, $with, (string) $node->nodeValue );
					$changed         = true;
				}
			}
			if ( $editing && null !== $node->parentNode ) {
				$span = $dom->createElement( 'span' );
				// Flag nodes still showing the source (no translation yet) so the
				// editor can mark them as "to translate".
				$span->setAttribute( 'class', $tradotto ? 'trrocket-ed' : 'trrocket-ed trrocket-ed-untr' );
				$span->setAttribute( 'data-trr-src', rawurlencode( $text ) );
				// a theme or shop label WordPress translated: its real original, for «Restore original» (1.8.21)
				if ( isset( Gettext::$originals[ trim( $text ) ] ) ) {
					$span->setAttribute( 'data-trr-orig', rawurlencode( Gettext::$originals[ trim( $text ) ] ) );
				}
				$span->appendChild( $dom->createTextNode( (string) $node->nodeValue ) );
				$node->parentNode->replaceChild( $span, $node );
				$changed = true;
			}
		}

		if ( $review_notes && ReviewNote::after( $review_notes, (string) $this->current ) ) {
			$changed = true;
		}

		// ⚠️ Le frasi riscritte hanno sostituito i loro figli con delle COPIE: i nodi
		// degli attributi e delle immagini raccolti prima sono ormai fuori dalla pagina,
		// e scriverci sopra non cambierebbe niente (il titolo di un link e il testo
		// alternativo di un'immagine dentro una frase col grassetto restavano nella
		// lingua di partenza). Si riprendono dalla pagina com'e' adesso.
		if ( ! empty( $unit_done ) ) {
			$attr_nodes = self::attr_nodes( $xpath, $skip_el );
			$img_nodes  = self::media_nodes( $xpath, $skip_el );
		}

		// Translatable attributes. <link> is skipped: its title attributes are the
		// machine-facing feed/oEmbed/RSD labels in <head> ("Site » Feed", "JSON"…) —
		// never user-visible, they would only pollute every page's string list.
		foreach ( $attr_nodes as $attr => $els ) {
			foreach ( $els as $el ) {
				$value = trim( (string) $el->getAttribute( $attr ) );
				// A data-* holding JSON — an Elementor widget's data-settings, a chat box's data-button —
				// only its words, never its keys or effect names (Premium Addons' typing «Fancy Text»,
				// Social Chat's WhatsApp button and greeting, 3/10/2026).
				$doc = self::json_attr( $attr ) ? self::settings_doc( $value ) : null;
				if ( null !== $doc || 'data-settings' === $attr ) {
					if ( null !== $doc ) {
						foreach ( ScriptData::json_strings( $doc ) as $t ) {
							if ( $this->do_collect && ! self::is_noise( $t ) && ! NoTranslate::text_excluded( $t ) ) {
								$collected[] = array(
									'original' => $t,
									'type'     => 'attribute',
									'context'  => $attr,
								);
							}
						}
						$nuovo = ScriptData::json_translate( $doc, $map );
						if ( null !== $nuovo ) {
							$json = wp_json_encode( $nuovo );
							if ( is_string( $json ) ) {
								$el->setAttribute( $attr, $json );
								$changed = true;
							}
						}
					}
					continue;
				}
				// Il filtro del rumore vale anche qui: negli attributi finiscono nomi di
				// file, segnaposto di modello e stringhe di stile piu' che nel testo.
				if ( '' === $value || ! preg_match( '/\p{L}/u', $value ) || self::is_noise( $value ) || NoTranslate::text_excluded( $value ) ) {
					continue;
				}
				// A switch, not words: Essential Blocks writes data-show-label="true", others
				// data-hide-label="no". By its NAME it looks like text; translated («vero»), the
				// block's script breaks (3/10/2026). Lower case only: a visible «Yes» stays text.
				if ( preg_match( '/^(true|false|yes|no|on|off|show|hide|none|auto|null|enabled|disabled)$/', $value ) ) {
					continue;
				}
				// A list the script splits on «|» (Essential Addons' rotating «Fancy Text»,
				// 1M sites): each phrase is a sentence of its own, put back in its place.
				$pieces = self::list_pieces( $attr, $value );
				if ( null !== $pieces ) {
					$parts = explode( '|', $value );
					foreach ( $parts as $i => $part ) {
						$t = trim( $part );
						if ( '' === $t || ! preg_match( '/\p{L}/u', $t ) || self::is_noise( $t ) || NoTranslate::text_excluded( $t ) ) {
							continue;
						}
						if ( $this->do_collect ) {
							$collected[] = array(
								'original' => $t,
								'type'     => 'attribute',
								'context'  => $attr,
							);
						}
						if ( isset( $map[ $t ] ) ) {
							$parts[ $i ] = str_replace( $t, str_replace( '|', '&#124;', $map[ $t ] ), $part );
						}
					}
					$joined = implode( '|', $parts );
					if ( $joined !== $value ) {
						$el->setAttribute( $attr, $joined );
						$changed = true;
					}
					continue;
				}
				if ( $this->do_collect ) {
					$collected[] = array(
						'original' => $value,
						'type'     => 'attribute',
						'context'  => $attr,
					);
				}
				if ( isset( $map[ $value ] ) ) {
					$el->setAttribute( $attr, $map[ $value ] );
					$changed = true;
				} else {
					$with = self::with_quoted( $value, $map );
					if ( null === $with ) {
						$with = self::with_affix( $value, $map, $affix );
					}
					if ( null !== $with ) {
						$el->setAttribute( $attr, $with );
						$changed = true;
					}
				}
				// In edit mode, tag the element so the visual editor can edit this
				// attribute (alt/title/…) — keeps its source alongside the live value.
				if ( $editing ) {
					$key = (string) preg_replace( '/[^a-z]/', '', $attr );
					$el->setAttribute( 'data-trr-a-' . $key, rawurlencode( $value ) );
					$list = (string) $el->getAttribute( 'data-trr-attrs' );
					$el->setAttribute( 'data-trr-attrs', '' === $list ? $attr : $list . ',' . $attr );
					$cls = (string) $el->getAttribute( 'class' );
					if ( false === strpos( ' ' . $cls . ' ', ' trrocket-ed-attr ' ) ) {
						$el->setAttribute( 'class', '' === $cls ? 'trrocket-ed-attr' : $cls . ' trrocket-ed-attr' );
					}
					$changed = true;
				}
			}
		}

		// Immagini. Il "testo" qui e' l'indirizzo del file, e si comporta come una
		// stringa qualunque: si raccoglie, si cerca una versione per questa lingua,
		// e se c'e' si sostituisce.
		foreach ( $img_nodes as $media ) {
			list( $img, $attr ) = $media;
			$valore = trim( (string) $img->getAttribute( $attr ) );
			// Un'immagine incorporata nella pagina (data:) non ha un indirizzo da
			// sostituire, e ficcarla nell'elenco delle stringhe lo riempirebbe di
			// migliaia di caratteri illeggibili.
			if ( '' === $valore || 0 === stripos( $valore, 'data:' ) ) {
				continue;
			}
			$urls = self::media_urls( $valore, $attr );

			if ( $this->do_collect ) {
				foreach ( $urls as $url ) {
					if ( '' === $url || 0 === stripos( $url, 'data:' ) ) {
						continue;
					}
					$collected[] = array(
						// Il tipo e' 'image' e non 'attribute' apposta: cosi' la
						// traduzione automatica sa che qui non c'e' niente da tradurre.
						// Mandare un indirizzo a DeepL o all'AI non e' solo inutile:
						// tornerebbe indietro storpiato, e l'immagine sparirebbe.
						'original' => $url,
						'type'     => 'image',
						'context'  => $attr,
					);
				}
			}

			$nuovo = self::media_replace( $valore, $attr, $map );
			if ( $nuovo !== $valore ) {
				$img->setAttribute( $attr, $nuovo );
				if ( 'src' === $attr && 'img' === strtolower( $img->nodeName ) ) {
					// Il `srcset` batte il `src`: se resta quello dell'immagine di
					// partenza, il browser sceglie da li' e la sostituzione sembra
					// non funzionare. Ma buttarlo via e' un rimedio peggiore quando
					// il proprietario ha mappato anche le versioni piu' grandi: si
					// perderebbe l'alta definizione. Quindi lo si toglie SOLO se
					// resta indietro, cioe' se non tutte le sue voci hanno una
					// versione in questa lingua (il caso del logo «retina»).
					$set = trim( (string) $img->getAttribute( 'srcset' ) );
					if ( '' !== $set && self::media_replace( $set, 'srcset', $map ) === $set ) {
						$img->removeAttribute( 'srcset' );
						$img->removeAttribute( 'sizes' );
					}
				}
				$changed = true;
			}

			if ( $editing && 'src' === $attr && 'img' === strtolower( $img->nodeName ) ) {
				$img->setAttribute( 'data-trr-img', rawurlencode( $valore ) );
				$cls = (string) $img->getAttribute( 'class' );
				if ( false === strpos( ' ' . $cls . ' ', ' trrocket-ed-img ' ) ) {
					$img->setAttribute( 'class', '' === $cls ? 'trrocket-ed-img' : $cls . ' trrocket-ed-img' );
				}
				$changed = true;
			}
		}

		// Divi 4: the text a module shows on tablets and phones is not in the page but
		// in a JSON attribute, and Divi's own script writes it over the element when the
		// screen is small. Left alone, a translated page turns back into the source
		// language on every phone (reproduced 23/09/2026 with HTML from real Divi sites,
		// `_ssh/collaudi/collaudo-divi.sh`). Only the schema's "content" strings are
		// text; everything else in that JSON is layout and stays as it is.
		$this->divi_multi_view( $xpath, $skip_el, $collected, $changed );

		// SEO meta description. Use setAttribute() (not nodeValue) so values with an
		// ampersand — "Bed & Breakfast", "B&B" — aren't mangled into an empty string
		// by libxml's entity parsing.
		foreach ( $desc_nodes as $meta ) {
			$value = trim( (string) $meta->nodeValue );
			if ( '' === $value ) {
				continue;
			}
			if ( $this->do_collect ) {
				$collected[] = array(
					'original' => $value,
					'type'     => 'meta',
					'context'  => 'description',
				);
			}
			if ( isset( $map[ $value ] ) && $meta->ownerElement instanceof \DOMElement ) {
				$meta->ownerElement->setAttribute( $meta->nodeName, $map[ $value ] );
				$changed = true;
			}
		}

		// Social meta (Open Graph / Twitter) and keywords. Often these repeat the
		// page title and description, and then they are already in the map; but an
		// SEO plugin can set a social title of its own, and that one has to be
		// collected like any other string or it never gets translated at all.
		foreach ( $social_nodes as $social ) {
			$value = trim( (string) $social->nodeValue );
			if ( '' === $value || ! ( $social->ownerElement instanceof \DOMElement ) ) {
				continue;
			}
			if ( $this->do_collect ) {
				$el   = $social->ownerElement;
				$quale = $el->getAttribute( 'property' );
				if ( '' === $quale ) {
					$quale = $el->getAttribute( 'name' );
				}
				$collected[] = array(
					'original' => $value,
					'type'     => 'meta',
					// Il contesto e' il nome del tag ("og:title", "keywords"...):
					// serve a mostrarli uno per uno nel pannello SEO.
					'context'  => (string) $quale,
				);
			}
			$tradotto = $map[ $value ] ?? ( $this->is_secondary ? self::composed_title( $value, $map ) : null );
			if ( null !== $tradotto ) {
				$social->ownerElement->setAttribute( $social->nodeName, $tradotto );
				$changed = true;
			}
		}

		// SEO page title (<title>), kept as an indexing string. Replace the child text
		// node (not nodeValue) so ampersands survive — see the description note above.
		foreach ( $title_nodes as $title_el ) {
			$value = trim( (string) $title_el->textContent );
			if ( '' === $value ) {
				continue;
			}
			if ( $this->do_collect ) {
				$collected[] = array(
					'original' => $value,
					'type'     => 'meta',
					'context'  => 'title',
				);
			}
			$tradotto = $map[ $value ] ?? ( $this->is_secondary ? self::composed_title( $value, $map ) : null );
			if ( null !== $tradotto ) {
				while ( $title_el->firstChild ) {
					$title_el->removeChild( $title_el->firstChild );
				}
				$title_el->appendChild( $dom->createTextNode( $tradotto ) );
				$changed = true;
			}
		}

		// Structured data (JSON-LD). Collected as meta strings with the "schema" context,
		// so they are listed and machine-translated like the title and description; on a
		// translated page the decoded data is rewritten and "inLanguage" corrected. The
		// body is only replaced when something actually changed.
		foreach ( $schema_texts as $token => $texts ) {
			if ( $this->do_collect ) {
				foreach ( $texts as $text ) {
					if ( NoTranslate::text_excluded( $text ) ) {
						continue;
					}
					$collected[] = array(
						'original' => $text,
						'type'     => 'meta',
						'context'  => 'schema',
					);
				}
			}
			if ( $this->is_secondary && isset( $this->raw_blocks[ $token ] ) ) {
				$known = $map;
				foreach ( $review_texts as $text => $printed ) {
					if ( empty( $known[ $text ] ) && ! empty( $known[ $printed ] ) ) {
						$known[ $text ] = $known[ $printed ];
					}
				}
				$translated = Schema::translate( $this->raw_blocks[ $token ], $known, $this->current );
				if ( null !== $translated ) {
					$this->raw_blocks[ $token ] = $translated;
					$changed                    = true;
				}
			}
		}
		foreach ( $extra_texts as $token => $texts ) {
			if ( $this->do_collect ) {
				foreach ( $texts as $text ) {
					if ( self::is_noise( $text ) || NoTranslate::text_excluded( $text ) ) {
						continue;
					}
					$collected[] = array(
						'original' => $text,
						'type'     => 'text',
						'context'  => 'script',
					);
				}
			}
			if ( $this->is_secondary && isset( $this->raw_blocks[ $token ] ) ) {
				if ( isset( $this->sr7_tokens[ $token ] ) ) {
					$translated = \TranslateRocket\Integrations\SliderRevolution::translate( $this->raw_blocks[ $token ], $map, (string) $this->current, (array) $this->secondary );
				} else {
					$translated = isset( $this->mf_tokens[ $token ] ) ? MetFormTemplate::translate( $this->raw_blocks[ $token ], $map ) : ScriptData::translate( $this->raw_blocks[ $token ], $map );
				}
				if ( null !== $translated ) {
					$this->raw_blocks[ $token ] = $translated;
					$changed                    = true;
				}
			}
		}

		// Internal links in the page body. Menu items and WP-generated permalinks
		// arrive already localized through the home_url() filter, but links
		// hardcoded in post content — root-relative ("/about/") or absolute with
		// the site's own host, both common on migrated sites — bypass every URL
		// filter, so on a translated page they would drop the visitor back into
		// the source language on the first click. Localize them in the same DOM
		// pass, skipping /wp-* system paths, direct file links (PDF, images…)
		// and URLs that already carry a language prefix (e.g. the switcher's).
		if ( $this->is_secondary && apply_filters( 'trrocket_localize_content_links', true ) ) {
			// The RAW home URL (option, not home_url(): the router filters home_url()
			// on translated pages, which would smuggle the language prefix into the
			// base path here and double-prefix every link).
			$raw_home   = (string) get_option( 'home' );
			$home_host  = (string) wp_parse_url( $raw_home, PHP_URL_HOST );
			$home_path  = rtrim( (string) wp_parse_url( $raw_home, PHP_URL_PATH ), '/' );
			// The plugin's own UI (switcher, floating bar, badge) must NEVER be
			// rewritten: its default-language link is unprefixed BY DESIGN — the
			// 0.7.6 pass rewrote it too, trapping visitors in the translated
			// language. Same for explicit translate="no" regions (hand-made
			// language menus can opt out the same way content does).
			$link_nodes = iterator_to_array( $xpath->query( "//a[@href][not(ancestor-or-self::*[@id='wpadminbar'] or ancestor-or-self::*[@id='trrocket-ve-bar'] or ancestor-or-self::*[contains(@class,'trrocket')] or ancestor-or-self::*[@translate='no'][not(self::html or self::body)])]" ) );
			// 1.8.30: every linked page resolved at once (a menu of thousands of pages cost 3 queries per link).
			$router_l = Plugin::instance()->router();
			if ( null !== $router_l && count( $link_nodes ) > 20 ) {
				$router_l->prime_links( array_map( static function ( $a ) { return $a instanceof \DOMElement ? (string) $a->getAttribute( 'href' ) : ''; }, $link_nodes ), $this->current, $home_host, $home_path );
			}
			foreach ( $link_nodes as $a ) {
				if ( ! $a instanceof \DOMElement ) {
					continue;
				}
				$href = (string) $a->getAttribute( 'href' );
				$new  = $this->localize_href( $href, $home_host, $home_path );
				if ( $new !== $href ) {
					$a->setAttribute( 'href', $new );
					$changed = true;
				}
			}
			// Forms that post to the page itself: Divi's contact module builds its
			// action from REQUEST_URI, which no longer carries /it/ once the router
			// has read it, so the reply page — with the module's «thank you» — came
			// back in the source language (29/09/2026). Same rule as the links.
			$form_nodes = iterator_to_array( $xpath->query( "//form[@action][not(ancestor-or-self::*[@id='wpadminbar'] or ancestor-or-self::*[contains(@class,'trrocket')] or ancestor-or-self::*[@translate='no'][not(self::html or self::body)])]" ) );
			foreach ( $form_nodes as $form ) {
				if ( ! $form instanceof \DOMElement ) {
					continue;
				}
				$action = (string) $form->getAttribute( 'action' );
				$new    = $this->localize_href( $action, $home_host, $home_path );
				if ( $new !== $action ) {
					$form->setAttribute( 'action', $new );
					$changed = true;
				}
			}
			// 22/10/2026 (compatibility pass, wpLingua's URL attributes): «link on the whole box» of page builders lives in
			// data-* attributes, as an address or as JSON — Essential Addons' wrapper link (1M sites), Premium Addons'
			// element link, Divi Supreme's lightbox, clickable columns — and Divi 4 writes the links of modules, rows and
			// sections in an inline script (et_link_options_data). On /it/ they led to the page in the source language.
			/**
			 * Attributes that hold a link of the page (an address, or JSON with «url»/«link»/«href» keys).
			 *
			 * @param string[] $attrs Attribute names.
			 */
			$url_attrs = (array) apply_filters( 'trrocket_url_attributes', array( 'data-mfp-src', 'data-premium-element-link', 'data-eael-wrapper-link', 'data-column-clickable', 'data-href' ) );
			foreach ( $url_attrs as $attr ) {
				$attr = preg_replace( '/[^a-z0-9_-]/i', '', (string) $attr );
				if ( '' === $attr ) {
					continue;
				}
				foreach ( iterator_to_array( $xpath->query( '//*[@' . $attr . '][not(ancestor-or-self::*[@id=\'wpadminbar\'] or ancestor-or-self::*[contains(@class,\'trrocket\')] or ancestor-or-self::*[@translate=\'no\'][not(self::html or self::body)])]' ) ) as $el ) {
					if ( ! $el instanceof \DOMElement ) {
						continue;
					}
					$val = (string) $el->getAttribute( $attr );
					$new = $this->localize_in_value( $val, $home_host, $home_path );
					if ( $new !== $val ) {
						$el->setAttribute( $attr, $new );
						$changed = true;
					}
				}
			}
		}

		// Persist everything found on this page in one batch — but never record
		// 404 pages (browsing a stale/non-existent translated URL would otherwise
		// create a phantom "Page not found" entry in the list).
		if ( $this->do_collect && ! empty( $collected ) && ! ( function_exists( 'is_404' ) && is_404() ) && ! \TranslateRocket\Publish\Door::shown() ) {
			$router = Plugin::instance()->router();
			$qid    = ( function_exists( 'is_singular' ) && is_singular() ) ? (int) get_queried_object_id() : 0;
			// 23/11/2026 (lungomare.ee: the SEO box of the Home showed the title and description of another page;
			// reproduced with collaudo-bozza-home). A page that is not published — a draft opened in preview, and so
			// every independent copy — has /?page_id=N for an address: its path is «/», and its sentences were filed
			// under the homepage. Such a page has no address of its own yet: its sentences are still learnt (they get
			// translated), but they are filed under no page.
			$sola = $qid > 0 && ( \TranslateRocket\Copies::is_copy( $qid ) || in_array( (string) get_post_status( $qid ), array( 'draft', 'pending', 'auto-draft', 'future' ), true ) );
			$url    = $sola ? '' : ( $qid > 0 ? $router->canonical_path( $qid ) : $router->current_clean_path() );
			$title  = function_exists( 'wp_get_document_title' ) ? wp_strip_all_tags( wp_get_document_title() ) : '';
			Strings::remember_batch( $collected, $this->secondary, $url, $title, ! $sola );
			// This page has just been read: it is no longer waiting for a scan.
			if ( $qid > 0 ) {
				\TranslateRocket\Rescan::forget( $qid );
			}
			// …and now the site reads it once more as a guest, for the words a
			// logged-in administrator is never shown.
			if ( ! $this->is_secondary ) {
				GuestScan::schedule( $router->current_clean_path() );
			}
		} elseif ( $this->do_collect && ! $this->is_secondary && ! empty( $collected ) && function_exists( 'is_404' ) && is_404() && ! \TranslateRocket\Publish\Door::shown() ) {
			// D68 (ticket 62, Sergi, 31/12/2026: the title and the button of Avada's «404» layout never reached the
			// translations): the words of the «not found» page are learnt like any others, but filed under no page, so
			// an address that does not exist still never shows up in the list of pages. A sentence that repeats the
			// address asked for («Nothing found for /xyz») is left out: it would be a new one at every wrong address.
			$trr_chiesto = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
			$trr_chiesto = trim( (string) basename( untrailingslashit( $trr_chiesto ) ) );
			if ( strlen( $trr_chiesto ) >= 3 ) {
				$collected = array_filter(
					$collected,
					static function ( $item ) use ( $trr_chiesto ) {
						return false === stripos( (string) ( $item['original'] ?? '' ), $trr_chiesto );
					}
				);
			}
			if ( ! empty( $collected ) ) {
				Strings::remember_batch( array_values( $collected ), $this->secondary, '', '', false );
			}
		} elseif ( $this->is_secondary && ! $this->do_collect && function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) && ! ( function_exists( 'is_404' ) && is_404() ) && ! \TranslateRocket\Publish\Door::shown() ) {
			// 25/10/2026 (sito di prova su Cloudways: procedura guidata → «Translate my homepage now» → /it/, poi Traduzioni:
			// «0 strings out of 0 detected», «Everything is translated»): on a translated page nothing is collected (its
			// interface is already in that language), and a new site's owner may never open the source page. The site
			// reads the source page itself, as a guest, in the background — once a day at most per page, and only for a
			// page the plugin knows nothing about yet (an extra page render costs a PHP worker on a small host).
			global $wpdb;
			$rt   = Plugin::instance()->router();
			$qid  = ( function_exists( 'is_singular' ) && is_singular() ) ? (int) get_queried_object_id() : 0;
			$cp   = $qid > 0 ? $rt->canonical_path( $qid ) : $rt->current_clean_path(); // the address the sentences are filed under
			$nota = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . \TranslateRocket\Database::occurrences_table() . ' WHERE url_hash = %s LIMIT 1', Strings::url_hash( $cp ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $nota ) {
				GuestScan::schedule( $cp );
			}
		}

		// 1.8.30: the properties added for this language (marked at the start, see AddedProps).
		if ( $props_marked && AddedProps::apply( $xpath, $this->current, $editing ) ) {
			$changed = true;
		}

		if ( ! $changed ) {
			// A source page read by an administrator changes nothing — but its template scripts still have to be
			// read (CookieYes' banner lives in one; it never reached the memory before 16/10/2026).
			return $this->do_collect ? $this->template_scripts( $html ) : $html;
		}

		// Serialize from the root NODE, not the document: whole-document saveHTML()
		// entity-encodes every non-ASCII character (è → &egrave;, ▾ → &#9662;,
		// Cyrillic → NCRs). In text that's just bloat, but inside <style>/<script>
		// entities are NOT decoded by the browser, so a ▾ in a CSS content rule
		// came out as the literal text "&#9662;" on translated pages. Node
		// serialization keeps raw UTF-8; the doctype must be re-added by hand.
		$out = $dom->saveHTML( $dom->documentElement );
		if ( ! is_string( $out ) || '' === $out ) {
			return $html;
		}
		if ( null !== $dom->doctype ) {
			$out = '<!DOCTYPE ' . $dom->doctype->name . '>' . "\n" . $out;
		}

		// Scripts, styles and textareas go back exactly as the page authored them.
		$out = $this->unmask_raw_text( $out );
		// 16/10/2026 (competitors' code: CookieYes 3M sites, Cookie Law Info, many themes): a <script type="text/template">
		// holds HTML the page draws later — the cookie banner, a modal. It travelled untouched with the scripts; it is
		// a fragment of the page: collected on the source pages, translated on the others.
		$out = $this->template_scripts( $out );
		// 22/10/2026: Divi 4 writes the links of modules, rows and sections in an inline script; scripts go back into the
		// page after the DOM pass, so their addresses get the language here, on the finished page.
		if ( $this->is_secondary && false !== strpos( $out, 'et_link_options_data' ) ) {
			$out = $this->localize_divi_links( $out );
		}

		// 1.8.8: iubenda, Cookiebot and Usercentrics told the language of the page (their own legal texts).
		if ( $this->is_secondary ) {
			$out = \TranslateRocket\Integrations\ConsentBanners::adapt( $out, (string) $this->current );
			// 1.8.36: the alphabet the owner chose for Serbian, on the whole finished page.
			$out = \TranslateRocket\Script::page( (string) $this->current, $out );
		}

		// Store the finished translated page for the next anonymous visitor.
		// 23/12/2026 (LightStart, reproduced): not a «503, back soon» page, and not one that a plugin marked «don't
		// cache» while it was being built — the maintenance page stayed on /de/ for hours after it was switched off.
		if ( $this->serve_cache && $this->is_secondary && in_array( http_response_code(), array( 200, false, true ), true )
			&& ! ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
			Cache::set( $this->request_uri(), $this->current, $out );
			self::$kept = true;
		}

		return $out;
	}
}
