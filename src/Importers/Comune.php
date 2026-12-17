<?php
/**
 * The bits every importer needs.
 *
 * Two things kept coming out identical in each new importer: turning another
 * plugin's language code into ours, and cutting a body of HTML into the same
 * lines the rest of the plugin works with. Copied a sixth time they would drift
 * apart, so they live here.
 *
 * Note: PolylangImporter and WpmlImporter carry their own copies of the mapping,
 * written before this class existed. They are shipped and working, and changing
 * them buys nothing today — but if that mapping ever needs a new entry, add it
 * here **and** there until they are unified.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Importers;

defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers for the importers.
 */
class Comune {

	/**
	 * Is this translated copy one to import? Only a published, private or scheduled
	 * one: another plugin keeps drafts, pending ones and the trash in the same group,
	 * and a translation left half-done or binned on purpose used to become the
	 * published one (casi raccolti, importatori 27, 25/9/2026).
	 *
	 * @param mixed $post A post or null.
	 */
	public static function pubblicato( $post ): bool {
		return $post instanceof \WP_Post && in_array( $post->post_status, array( 'publish', 'private', 'future' ), true );
	}

	/**
	 * Another plugin's language code (or a WordPress locale) into ours.
	 *
	 * Handles `it_IT`, `pt-BR`, `zh_CN` and friends. Everything unknown falls
	 * back to the first two letters, which is right far more often than not.
	 *
	 * @param string $codice Code or locale.
	 */
	public static function lingua( string $codice ): string {
		$codice = strtolower( str_replace( '-', '_', trim( $codice ) ) );

		$mappa = array(
			'pt_br'   => 'pt-br',
			'pt_pt'   => 'pt',
			'zh_cn'   => 'zh',
			'zh_hans' => 'zh',
			'zh_tw'   => 'zh-tw',
			'zh_hant' => 'zh-tw',
			'sr_rs'   => 'sr',
			// Norwegian Bokmal is 'no' in our catalogue (locale nb_NO), as WeglotCsv already
			// maps it: 'nb' was no language of ours, so a Norwegian site imported nothing
			// and was not told (casi raccolti, importatori 25, 25/9/2026).
			'nb_no'   => 'no',
			'nb'      => 'no',
			'nn_no'   => 'nn',
		);
		if ( isset( $mappa[ $codice ] ) ) {
			return $mappa[ $codice ];
		}

		return strlen( $codice ) > 2 ? substr( $codice, 0, 2 ) : $codice;
	}

	/**
	 * A body of HTML, one line per translatable block.
	 *
	 * The same shape every importer uses, so a site arriving from any of them
	 * ends up with strings of the same granularity — and so the same sentence
	 * imported twice from two places lands on the same row.
	 *
	 * @return string[]
	 */
	public static function righe( string $html ): array {
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$html = (string) preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', $html );
		$html = (string) preg_replace( '#</(p|h[1-6]|li|div|blockquote|figcaption|td|th)>#i', "\n", $html );
		$html = (string) preg_replace( '#<br\s*/?>#i', "\n", $html );
		$testo = wp_strip_all_tags( $html );

		$fuori = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $testo ) as $riga ) {
			$riga = trim( $riga );
			// Una riga senza nemmeno una lettera (numeri, simboli, separatori)
			// non e' una frase da tradurre.
			if ( '' !== $riga && preg_match( '/\p{L}/u', $riga ) ) {
				$fuori[] = $riga;
			}
		}
		return $fuori;
	}

	/**
	 * Pair two versions of the same post: title, excerpt and body.
	 *
	 * The body is only paired when both sides cut into the **same number of
	 * lines**. Anything else would pair a paragraph with the wrong one, which
	 * is worse than importing nothing: a wrong translation is invisible until
	 * a reader trips over it.
	 *
	 * @param object|\WP_Post $origine   The post in the source language.
	 * @param object|\WP_Post $tradotto  The same post in another language.
	 * @param string          $lingua    Our language code.
	 * @param bool            $salva     Whether to store, or only count.
	 */
	public static function appaia( $origine, $tradotto, string $lingua, bool $salva ): int {
		$fatti = 0;

		$coppie = array(
			array( (string) $origine->post_title, (string) $tradotto->post_title ),
			array( (string) $origine->post_excerpt, (string) $tradotto->post_excerpt ),
		);
		foreach ( $coppie as $c ) {
			if ( self::coppia( $c[0], $lingua, $c[1], $salva ) ) {
				++$fatti;
			}
		}

		$a = self::righe( (string) $origine->post_content );
		$b = self::righe( (string) $tradotto->post_content );
		if ( ! empty( $a ) && count( $a ) === count( $b ) ) {
			foreach ( $a as $i => $riga ) {
				if ( self::coppia( $riga, $lingua, $b[ $i ], $salva ) ) {
					++$fatti;
				}
			}
		}

		// A page built with a page builder has an empty post_content: its words
		// are in a meta. Without this, such a site imports nothing of its pages.
		$fatti += self::builder( $origine, $tradotto, $lingua, $salva );

		return $fatti;
	}

	/**
	 * The page builders that keep the page text OUTSIDE `post_content`.
	 *
	 * A page built with Elementor has an empty `post_content`: every word lives
	 * in the `_elementor_data` meta, as JSON. Until 21/09/2026 the importers
	 * read only title, excerpt and `post_content`, so a site arriving from WPML
	 * or Polylang with an Elementor-built site brought over **nothing** of its
	 * pages — while the readme promised "one click imports everything you have
	 * already paid for or typed by hand". Polylang/WPML + Elementor is one of
	 * the most common combinations there is, and it is what Alain came from.
	 *
	 * Elementor and Bricks keep JSON. SiteOrigin's Page Builder (`panels_data`)
	 * and Beaver Builder (`_fl_builder_data`) keep a serialized PHP array — with
	 * stdClass objects for Beaver's nodes. WordPress has already unserialized it
	 * by the time get_post_meta() returns; here it is turned into plain arrays
	 * through JSON, so nothing is ever unserialized by this code (29/09/2026,
	 * after the plugin probes: a SiteOrigin page has an empty post_content).
	 *
	 * @var array<string,string>
	 */
	const BUILDER_META = array(
		'_elementor_data'        => 'Elementor',
		'_bricks_page_content_2' => 'Bricks',
		'panels_data'            => 'SiteOrigin',
		'_fl_builder_data'       => 'Beaver Builder',
	);

	/**
	 * Keys inside `settings` that are never page text, whatever their value.
	 *
	 * @var string[]
	 */
	const CHIAVI_TECNICHE = array( '_id', 'id', '_element_id', '_css_classes', 'elType', 'widgetType', 'spectraId', 'block_id', 'uniqueId', 'blockId', 'className', 'anchor', 'tagName', 'align' );

	/**
	 * Pair the text of a page built with a page builder.
	 *
	 * WPML and Polylang translate a page by **duplicating** it, so the two
	 * copies carry the same tree with the same widgets in the same places. That
	 * is what makes this safe: every value is paired with the one at the very
	 * same path, never by position in a flat list — pairing a paragraph with
	 * the wrong one is worse than importing nothing, because a wrong
	 * translation stays invisible until a reader trips over it.
	 *
	 * Anything identical in both languages is dropped by `coppia()`: that alone
	 * removes every colour, size and setting, with no list of which widget
	 * field is text — so widgets from plugins nobody has heard of work too.
	 *
	 * @param object|\WP_Post $origine  The post in the source language.
	 * @param object|\WP_Post $tradotto The same post in another language.
	 * @param string          $lingua   Our language code.
	 * @param bool            $salva    Whether to store, or only count.
	 */
	public static function builder( $origine, $tradotto, string $lingua, bool $salva ): int {
		$fatti = 0;

		// The builders' own meta fields belong to a post, so they need both ids.
		// The rest below reads the content alone: an importer that hands over a
		// translation as a bare row with no post behind it (Multilanguage keeps its
		// translations in a table of its own) still gets its sentences with links
		// and bold words, and its block attributes. Found 22/09/2026: returning
		// early here dropped exactly those, in every language.
		$con_id = ! empty( $origine->ID ) && ! empty( $tradotto->ID );

		foreach ( $con_id ? array_keys( self::BUILDER_META ) : array() as $chiave ) {
			$a = self::campi( (int) $origine->ID, $chiave );
			$b = self::campi( (int) $tradotto->ID, $chiave );
			if ( empty( $a ) || empty( $b ) ) {
				continue;
			}
			foreach ( $a as $percorso => $testo ) {
				if ( ! isset( $b[ $percorso ] ) ) {
					continue;
				}
				$fatti += self::testo_o_righe( (string) $testo, (string) $b[ $percorso ], $lingua, $salva );
			}
		}

		// Whole sentences of the page content (a link or a bold word inside).
		// The Polylang and WPML importers pair the content line by line with their
		// own code, so this is where those sentences are added for everyone.
		$fatti += self::unite( (string) $origine->post_content, (string) $tradotto->post_content, $lingua, $salva );

		// Blocks that keep their words in their attributes, not in their HTML.
		// Spectra 3 is the case that surfaced it (21/09/2026): every text of
		// `<!-- wp:spectra/content {"text":"…"} /-->` lives in the comment, the
		// block has no HTML at all, and 26,642 characters of page came out as 4
		// lines. The HTML of ordinary blocks is already read by `righe()`; here
		// only the attributes are, so nothing is counted twice.
		$a = self::attributi_blocchi( (string) $origine->post_content );
		$b = self::attributi_blocchi( (string) $tradotto->post_content );
		foreach ( $a as $percorso => $testo ) {
			if ( isset( $b[ $percorso ] ) ) {
				$fatti += self::testo_o_righe( (string) $testo, (string) $b[ $percorso ], $lingua, $salva );
			}
		}

		return $fatti;
	}

	/**
	 * The text held in block attributes, as path => text.
	 *
	 * A block is addressed by its own id when it has one — Spectra's
	 * `spectraId`, the `block_id` / `uniqueId` of other block libraries — for
	 * the same reason as Elementor widgets: a block added in one language only
	 * must not shift every pairing after it.
	 *
	 * @return array<string,string>
	 */
	private static function attributi_blocchi( string $contenuto ): array {
		if ( false === strpos( $contenuto, '<!-- wp:' ) || ! function_exists( 'parse_blocks' ) ) {
			return array();
		}
		if ( strlen( $contenuto ) > 4194304 ) {
			return array();
		}
		$fuori = array();
		self::scendi_blocchi( parse_blocks( $contenuto ), '', $fuori );
		return $fuori;
	}

	/**
	 * @param array<int,array<string,mixed>> $blocchi  Parsed blocks.
	 * @param string                         $percorso Path so far.
	 * @param array<string,string>           $fuori    Collected values, by path.
	 */
	private static function scendi_blocchi( array $blocchi, string $percorso, array &$fuori ): void {
		if ( substr_count( $percorso, '/' ) > 30 ) {
			return;
		}
		foreach ( $blocchi as $i => $blocco ) {
			if ( ! is_array( $blocco ) || empty( $blocco['blockName'] ) ) {
				continue;
			}
			$attr = isset( $blocco['attrs'] ) && is_array( $blocco['attrs'] ) ? $blocco['attrs'] : array();
			$id   = '';
			foreach ( array( 'spectraId', 'block_id', 'uniqueId', 'blockId' ) as $k ) {
				if ( isset( $attr[ $k ] ) && is_string( $attr[ $k ] ) && '' !== $attr[ $k ] ) {
					$id = $attr[ $k ];
					break;
				}
			}
			$qui = $percorso . '/' . (string) $blocco['blockName'] . ( '' !== $id ? '#' . $id : '@' . $i );
			if ( ! empty( $attr ) ) {
				self::scendi( $attr, $qui, true, $fuori );
			}
			if ( ! empty( $blocco['innerBlocks'] ) && is_array( $blocco['innerBlocks'] ) ) {
				self::scendi_blocchi( $blocco['innerBlocks'], $qui, $fuori );
			}
		}
	}

	/**
	 * The translatable values of one builder meta, as path => text.
	 *
	 * Only values under a `settings` node are taken: in Elementor and in Bricks
	 * that is where the words are, while ids and element types sit outside it.
	 *
	 * @return array<string,string>
	 */
	private static function campi( int $post_id, string $chiave ): array {
		$grezzo = get_post_meta( $post_id, $chiave, true );
		if ( is_array( $grezzo ) || is_object( $grezzo ) ) {
			// SiteOrigin, Beaver Builder: already an array (objects inside for Beaver).
			$grezzo = wp_json_encode( $grezzo );
		}
		if ( ! is_string( $grezzo ) || '' === $grezzo ) {
			return array();
		}
		// A page's builder data is measured in kilobytes. Something in the
		// megabytes is broken or hostile, and decoding it could exhaust the
		// memory of a shared host halfway through an import — which would
		// leave the site with a job half done and no way to tell.
		if ( strlen( $grezzo ) > 4194304 ) {
			return array();
		}
		$dati = json_decode( $grezzo, true );
		if ( ! is_array( $dati ) ) {
			return array();
		}
		$fuori = array();
		self::scendi( $dati, '', false, $fuori );
		return $fuori;
	}

	/**
	 * Walk the tree, collecting the text found under `settings`.
	 *
	 * @param mixed                $nodo     Current node.
	 * @param string               $percorso Path so far.
	 * @param bool                 $dentro   Whether we are inside a `settings` node.
	 * @param array<string,string> $fuori    Collected values, by path.
	 */
	private static function scendi( $nodo, string $percorso, bool $dentro, array &$fuori ): void {
		if ( is_string( $nodo ) ) {
			if ( $dentro && self::e_testo( $nodo ) ) {
				$fuori[ $percorso ] = $nodo;
			}
			return;
		}
		if ( ! is_array( $nodo ) ) {
			return;
		}
		// A corrupted or hostile meta must not recurse for ever.
		if ( substr_count( $percorso, '.' ) > 40 ) {
			return;
		}
		// A pattern's own label and description ("Single column layout with ...")
		// sit next to its category: they describe the pattern to the editor and
		// never appear on the page.
		$schema = isset( $nodo['categorySlug'] ) || isset( $nodo['category'] );
		foreach ( $nodo as $k => $v ) {
			$k = (string) $k;
			if ( $dentro && in_array( $k, self::CHIAVI_TECNICHE, true ) ) {
				continue;
			}
			if ( 'metadata' === $k || ( $schema && in_array( $k, array( 'description', 'title', 'name', 'category', 'categorySlug' ), true ) ) ) {
				continue;
			}
			// SiteOrigin: where a widget sits (grid, cell, class, its random id) —
			// never words; and the layout's own grids and cells hold only sizes.
			if ( in_array( $k, array( 'panels_info', 'grids', 'grid_cells', 'panels_style', 'style' ), true ) ) {
				continue;
			}
			// An element is addressed by its own id, not by where it sits in the
			// list: the translated copy keeps the same widget ids, but a widget
			// added in one language only shifts everything after it. Addressing
			// by position would then stop pairing at the first such widget —
			// and every real translation after it would be lost.
			$segmento = $k;
			if ( is_array( $v ) && isset( $v['id'] ) && is_string( $v['id'] ) && '' !== $v['id'] ) {
				$segmento = '#' . $v['id'];
			}
			// Elementor and Beaver keep the words under «settings»; SiteOrigin's
			// widget instances ARE the settings, listed under «widgets».
			self::scendi( $v, '' === $percorso ? $segmento : $percorso . '.' . $segmento, $dentro || 'settings' === $k || 'widgets' === $k, $fuori );
		}
	}

	/**
	 * Is this value page text, rather than a link or an id?
	 *
	 * Links are excluded because the other plugin translates those too, and an
	 * address stored as the translation of another address would then be put
	 * into the page as if it were text.
	 */
	private static function e_testo( string $v ): bool {
		$v = trim( $v );
		if ( '' === $v || ! preg_match( '/\p{L}/u', $v ) ) {
			return false;
		}
		if ( ! preg_match( '/\s/', $v ) && preg_match( '#^(https?://|//|/|\#|mailto:|tel:|data:)#i', $v ) ) {
			return false;
		}
		// An id such as "a1b2c3" or "4f8e91d": letters and digits, no spaces.
		if ( preg_match( '/^[0-9a-f]{4,10}$/i', $v ) && preg_match( '/\d/', $v ) ) {
			return false;
		}
		// A generated id such as "spectra-mgt744fe-33i4ak": one word of letters,
		// digits and dashes, with at least one digit. A sentence has spaces.
		if ( preg_match( '/^[A-Za-z0-9_-]+$/', $v ) && preg_match( '/\d/', $v ) && preg_match( '/[-_]/', $v ) ) {
			return false;
		}
		// A style, not a sentence: a block keeps gradients, colours and sizes in
		// its settings too ("linear-gradient(180deg, var(--x) 0%, ...)"). Found in
		// the 21/09 WPML test, imported as if it were text.
		if ( preg_match( '/(^|[\s,(])(var|calc|rgba?|hsla?|linear-gradient|radial-gradient|conic-gradient|url)\s*\(/i', $v ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Pair one value: whole when it is a line, line by line when it is HTML.
	 */
	public static function testo_o_righe( string $a, string $b, string $lingua, bool $salva ): int {
		if ( false === strpos( $a, '<' ) && false === strpos( $b, '<' ) ) {
			return self::coppia( $a, $lingua, $b, $salva ) ? 1 : 0;
		}
		$fatti = self::unite( $a, $b, $lingua, $salva );
		$ra    = self::righe( $a );
		$rb    = self::righe( $b );
		if ( empty( $ra ) || count( $ra ) !== count( $rb ) ) {
			return $fatti;
		}
		foreach ( $ra as $i => $riga ) {
			if ( self::coppia( $riga, $lingua, $rb[ $i ], $salva ) ) {
				++$fatti;
			}
		}
		return $fatti;
	}

	/**
	 * Pair the sentences the engine reads WHOLE: text with a link or a bold word
	 * inside, which since 1.5.0 travels as "Read the <1>booking conditions</1>
	 * before you confirm." `righe()` strips the tags and stores "Read the booking
	 * conditions before you confirm.", which the engine never looks up — so every
	 * imported paragraph with a link or a bold word stayed in the source language
	 * (found 21/09/2026; before 1.5.0 it failed too, the engine cut such a
	 * sentence into pieces).
	 *
	 * Paired only when both sides hold the same number of such sentences and each
	 * pair carries the same placeholders: anything else would put a link on the
	 * wrong words.
	 */
	private static function unite( string $a, string $b, string $lingua, bool $salva ): int {
		$ua = self::frasi_unite( $a );
		$ub = self::frasi_unite( $b );
		if ( empty( $ua ) || count( $ua ) !== count( $ub ) ) {
			return 0;
		}
		$fatti = 0;
		foreach ( $ua as $i => $frase ) {
			if ( \TranslateRocket\Frontend\InlineText::parts_ok( $frase, $ub[ $i ] )
				&& self::coppia( $frase, $lingua, $ub[ $i ], $salva ) ) {
				++$fatti;
			}
		}
		return $fatti;
	}

	/**
	 * The whole sentences of a piece of HTML, in the engine's own shape.
	 *
	 * Built with the engine's own `InlineText::units()` and `source()`, so the
	 * shape cannot drift from what the page is looked up with. Code, preformatted
	 * text, scripts, styles, text areas and anything marked translate="no" are
	 * left out, as the engine leaves them out.
	 *
	 * @return string[] In document order.
	 */
	public static function frasi_unite( string $html ): array {
		if ( false === strpos( $html, '<' ) || strlen( $html ) > 4194304
			|| ! class_exists( '\TranslateRocket\Frontend\InlineText' ) ) {
			return array();
		}
		$doc  = new \DOMDocument();
		$prec = libxml_use_internal_errors( true );
		$ok   = \TranslateRocket\Frontend\Utf8Html::load( $doc, '<div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prec );
		if ( ! $ok ) {
			return array();
		}
		$skip = 'ancestor-or-self::script or ancestor-or-self::style or ancestor-or-self::code'
			. ' or ancestor-or-self::pre or ancestor-or-self::textarea'
			. " or ancestor-or-self::*[@translate='no'][not(self::html or self::body)]";
		$fuori = array();
		foreach ( \TranslateRocket\Frontend\InlineText::units( new \DOMXPath( $doc ), $skip ) as $el ) {
			$frase = \TranslateRocket\Frontend\InlineText::source( $el );
			if ( '' !== $frase ) {
				$fuori[] = $frase;
			}
		}
		return $fuori;
	}

	/**
	 * A term and its translation (Polylang's term_translations, WPML's tax_*
	 * rows): name, description and slug. Categories, tags, product categories and
	 * the values of WooCommerce attributes («Red» → «Rosso») live here; before
	 * 28/09/2026 no importer read them, so a shop arriving from Polylang or WPML
	 * kept its categories and variation choices in the source language.
	 *
	 * @param int    $origine  Source-language term id.
	 * @param int    $tradotto Translated term id.
	 * @param string $lingua   Our language code.
	 * @param bool   $salva    Store, or only count.
	 */
	public static function termine( int $origine, int $tradotto, string $lingua, bool $salva ): int {
		$a = get_term( $origine );
		$b = get_term( $tradotto );
		if ( ! $a instanceof \WP_Term || ! $b instanceof \WP_Term || $a->term_id === $b->term_id ) {
			return 0;
		}
		$n = 0;
		if ( self::coppia( (string) $a->name, $lingua, (string) $b->name, $salva ) ) {
			++$n;
		}
		if ( '' !== trim( (string) $a->description ) && '' !== trim( (string) $b->description )
			&& self::coppia( (string) $a->description, $lingua, (string) $b->description, $salva ) ) {
			++$n;
		}
		if ( $salva && '' !== (string) $b->slug && $b->slug !== $a->slug ) {
			\TranslateRocket\TermSlugs::set( (int) $a->term_id, $lingua, (string) $b->slug );
		}
		return $n;
	}

	/**
	 * What a WooCommerce product keeps outside its title and text: the purchase
	 * note, the attributes written in the product itself («Material: Ceramic»),
	 * and each variation's description. Variations are paired by their order, the
	 * way WooCommerce Multilingual and Polylang for WooCommerce keep them in step.
	 *
	 * @param mixed  $origine  Source-language product (WP_Post).
	 * @param mixed  $tradotto Translated product (WP_Post).
	 * @param string $lingua   Our language code.
	 * @param bool   $salva    Store, or only count.
	 */
	public static function prodotto( $origine, $tradotto, string $lingua, bool $salva ): int {
		$n = 0;
		foreach ( self::coppie_prodotto( $origine, $tradotto ) as $coppia ) {
			if ( self::coppia( $coppia[0], $lingua, $coppia[1], $salva ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * The pairs prodotto() stores, also read by CopyCleanup before it offers to
	 * trash a product copy (a copy whose purchase note was never imported must not
	 * be called «ready»).
	 *
	 * @param mixed $origine  Source-language product (WP_Post).
	 * @param mixed $tradotto Translated product (WP_Post).
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function coppie_prodotto( $origine, $tradotto ): array {
		if ( ! $origine instanceof \WP_Post || ! $tradotto instanceof \WP_Post || 'product' !== $origine->post_type ) {
			return array();
		}
		$out  = array();
		$pari = static function ( $x, $y ) use ( &$out ) {
			$x = trim( wp_strip_all_tags( (string) $x ) );
			$y = trim( wp_strip_all_tags( (string) $y ) );
			if ( '' !== $x && '' !== $y ) {
				$out[] = array( $x, $y );
			}
		};
		$pari( get_post_meta( $origine->ID, '_purchase_note', true ), get_post_meta( $tradotto->ID, '_purchase_note', true ) );

		// Attributes typed in the product (not the shared pa_* ones, those are terms).
		$aa = get_post_meta( $origine->ID, '_product_attributes', true );
		$bb = get_post_meta( $tradotto->ID, '_product_attributes', true );
		if ( is_array( $aa ) && is_array( $bb ) ) {
			$bb = array_values( array_filter( $bb, static function ( $x ) { return is_array( $x ) && empty( $x['is_taxonomy'] ); } ) );
			$i  = 0;
			foreach ( $aa as $x ) {
				if ( ! is_array( $x ) || ! empty( $x['is_taxonomy'] ) ) {
					continue;
				}
				$y = $bb[ $i++ ] ?? null;
				if ( ! is_array( $y ) ) {
					break;
				}
				$pari( $x['name'] ?? '', $y['name'] ?? '' );
				$va = array_map( 'trim', explode( '|', (string) ( $x['value'] ?? '' ) ) );
				$vb = array_map( 'trim', explode( '|', (string) ( $y['value'] ?? '' ) ) );
				if ( count( $va ) === count( $vb ) ) {
					foreach ( $va as $k => $v ) {
						$pari( $v, $vb[ $k ] );
					}
				}
			}
		}

		// Variations, in order.
		$figli = static function ( int $id ): array {
			return get_posts( array( 'post_type' => 'product_variation', 'post_parent' => $id, 'post_status' => array( 'publish', 'private' ), 'numberposts' => 200, 'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ), 'fields' => 'ids' ) );
		};
		$va = $figli( (int) $origine->ID );
		$vb = $figli( (int) $tradotto->ID );
		if ( $va && count( $va ) === count( $vb ) ) {
			foreach ( $va as $k => $id ) {
				$pari( get_post_meta( $id, '_variation_description', true ), get_post_meta( $vb[ $k ], '_variation_description', true ) );
			}
		}
		return $out;
	}

	/**
	 * Advanced Custom Fields filled in the translated copy (Polylang, WPML): text,
	 * text area, editor, the title of a link field, and the sub-fields of repeaters
	 * and groups (ACF stores those as their own meta keys). ACF was the second
	 * most cited plugin in the competitors' forums; before 28/09/2026 these words
	 * stayed behind in the copy and the translated page showed the source ones.
	 *
	 * @param mixed  $origine  Source-language post (WP_Post).
	 * @param mixed  $tradotto Translated post (WP_Post).
	 * @param string $lingua   Our language code.
	 * @param bool   $salva    Store, or only count.
	 */
	public static function campi_acf( $origine, $tradotto, string $lingua, bool $salva ): int {
		$n = 0;
		// Whole values, then the same pairing as a page body: an editor field keeps a
		// bold word inside its sentence, stored the way the engine reads it (<1>…</1>).
		foreach ( self::coppie_campi( $origine, $tradotto, true ) as $coppia ) {
			$n += self::testo_o_righe( $coppia[0], $coppia[1], $lingua, $salva );
		}
		return $n;
	}

	/**
	 * The pairs campi_acf() stores. A meta key is an ACF field when ACF left its
	 * reference next to it («_name» => «field_…»); nothing else is touched, so
	 * ids, prices and settings in other meta are never taken for text.
	 *
	 * @param mixed $origine  Source-language post (WP_Post).
	 * @param mixed $tradotto Translated post (WP_Post).
	 * @param bool  $grezzi   Whole values (HTML kept) instead of lines.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function coppie_campi( $origine, $tradotto, bool $grezzi = false ): array {
		if ( ! $origine instanceof \WP_Post || ! $tradotto instanceof \WP_Post ) {
			return array();
		}
		$ma = get_post_meta( $origine->ID );
		$mb = get_post_meta( $tradotto->ID );
		if ( ! is_array( $ma ) || ! is_array( $mb ) ) {
			return array();
		}
		$out = array();
		$add = static function ( $x, $y ) use ( &$out, $grezzi ) {
			$x = (string) $x;
			$y = (string) $y;
			if ( '' === trim( $x ) || '' === trim( $y ) || ! preg_match( '/\p{L}/u', $x ) ) {
				return;
			}
			if ( $grezzi ) {
				$out[] = array( $x, $y );
				return;
			}
			// An editor field holds HTML: paired line by line when both sides have
			// the same lines, as the body of a page is.
			$ra = self::righe( $x );
			$rb = self::righe( $y );
			if ( count( $ra ) > 1 && count( $ra ) === count( $rb ) ) {
				foreach ( $ra as $i => $riga ) {
					$out[] = array( $riga, $rb[ $i ] );
				}
				return;
			}
			$out[] = array( trim( $x ), trim( $y ) );
		};
		foreach ( $ma as $chiave => $valori ) {
			$chiave = (string) $chiave;
			if ( '' === $chiave || '_' === $chiave[0] || ! isset( $mb[ $chiave ] ) ) {
				continue;
			}
			$rif = $ma[ '_' . $chiave ][0] ?? '';
			if ( ! is_string( $rif ) || 0 !== strpos( $rif, 'field_' ) ) {
				continue;
			}
			$a = maybe_unserialize( $valori[0] ?? '' );
			$b = maybe_unserialize( $mb[ $chiave ][0] ?? '' );
			if ( is_string( $a ) && is_string( $b ) ) {
				if ( is_numeric( $a ) || false !== filter_var( $a, FILTER_VALIDATE_URL ) ) {
					continue;
				}
				$add( $a, $b );
			} elseif ( is_array( $a ) && is_array( $b ) && isset( $a['title'], $b['title'] ) ) {
				// Link field: its visible title (the address is rewritten per language anyway).
				$add( $a['title'], $b['title'] );
			}
		}
		return $out;
	}

	/**
	 * SEO title and description written by hand in the copy (Yoast, Rank Math, SEOPress, All in One SEO).
	 *
	 * 18/12/2026 (ticket 47): a site that came from Polylang had its own French SEO titles and descriptions
	 * on every French copy; the import took title, excerpt, slug and body and left these behind, so the
	 * translated page went out with a title translated from the English one. The page shows the title after
	 * the SEO plugin has filled its variables in («%title% %sep% %sitename%»), so the words between the
	 * variables are paired one by one: the engine puts a title back together from its translated pieces.
	 *
	 * @param mixed  $origine  Source-language post (WP_Post).
	 * @param mixed  $tradotto Translated post (WP_Post).
	 * @param string $lingua   Our language code.
	 * @param bool   $salva    Store, or only count.
	 */
	public static function seo( $origine, $tradotto, string $lingua, bool $salva ): int {
		$n = 0;
		foreach ( self::coppie_seo( $origine, $tradotto ) as $coppia ) {
			if ( self::coppia( $coppia[0], $lingua, $coppia[1], $salva ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * The pairs seo() stores.
	 *
	 * @param mixed $origine  Source-language post (WP_Post).
	 * @param mixed $tradotto Translated post (WP_Post).
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function coppie_seo( $origine, $tradotto ): array {
		if ( ! $origine instanceof \WP_Post || ! $tradotto instanceof \WP_Post ) {
			return array();
		}
		$chiavi = array(
			'_yoast_wpseo_title'     => true,
			'_yoast_wpseo_metadesc'  => false,
			'rank_math_title'        => true,
			'rank_math_description'  => false,
			'_seopress_titles_title' => true,
			'_seopress_titles_desc'  => false,
			'_aioseo_title'          => true,
			'_aioseo_description'    => false,
		);
		$coppie = array();
		$viste  = array();
		foreach ( $chiavi as $chiave => $titolo ) {
			$a = get_post_meta( (int) $origine->ID, $chiave, true );
			$b = get_post_meta( (int) $tradotto->ID, $chiave, true );
			if ( ! is_string( $a ) || ! is_string( $b ) || '' === trim( $a ) || '' === trim( $b ) ) {
				continue;
			}
			// A description is shown as one sentence, variables filled in: its fragments are of no use on the
			// page and, stored alone («Read more on»), could change the same words somewhere else.
			if ( ! $titolo && ( self::ha_variabili( $a ) || self::ha_variabili( $b ) ) ) {
				continue;
			}
			$pa = $titolo ? self::pezzi_seo( $a, true ) : array();
			$pb = $titolo ? self::pezzi_seo( $b, true ) : array();
			// The whole text, when it has no variable: it is what the page shows.
			if ( 1 === count( self::pezzi_seo( $a, false ) ) && 1 === count( self::pezzi_seo( $b, false ) ) && ! self::ha_variabili( $a ) && ! self::ha_variabili( $b ) ) {
				$pa[] = trim( $a );
				$pb[] = trim( $b );
			} elseif ( count( $pa ) !== count( $pb ) ) {
				continue; // different shape: no way to say which words go with which
			}
			if ( count( $pa ) !== count( $pb ) ) {
				$pa = array( trim( $a ) );
				$pb = array( trim( $b ) );
			}
			foreach ( $pa as $i => $pezzo ) {
				$k = $pezzo . "\n" . $pb[ $i ];
				if ( isset( $viste[ $k ] ) ) {
					continue;
				}
				$viste[ $k ] = true;
				$coppie[]    = array( $pezzo, $pb[ $i ] );
			}
		}
		return $coppie;
	}

	/** Whether an SEO field holds a variable of its plugin («%title%», «%%sitename%%», «#site_title»). */
	private static function ha_variabili( string $testo ): bool {
		return 1 === preg_match( '/%%[a-z0-9_-]+%%|%[a-z0-9_]+(?:\([^)%]*\))?%|(?<![\w&])#[a-z][a-z0-9_]+/i', $testo );
	}

	/**
	 * The words of an SEO field, without its variables; a title is also cut at its separators (« - », « | »).
	 *
	 * @return string[]
	 */
	private static function pezzi_seo( string $testo, bool $titolo ): array {
		$testo = (string) preg_replace( '/%%[a-z0-9_-]+%%|%[a-z0-9_]+(?:\([^)%]*\))?%|(?<![\w&])#[a-z][a-z0-9_]+/i', "\x1F", $testo );
		$parti = preg_split( $titolo ? '/\x1F|\s+[-|–—·•»]{1,2}\s+/u' : '/\x1F/u', $testo );
		$fuori = array();
		foreach ( (array) $parti as $p ) {
			$p = trim( (string) $p, " \t\n\r\0\x0B-|–—·•»" );
			if ( '' !== $p ) {
				$fuori[] = $p;
			}
		}
		return $fuori;
	}

	/**
	 * Store one pair, or just say whether it would count.
	 */
	public static function coppia( string $origine, string $lingua, string $testo, bool $salva ): bool {
		$forme_o = self::forme( $origine );
		$forme_t = self::forme( $testo );
		if ( empty( $forme_o ) || empty( $forme_t ) ) {
			return false;
		}
		// Identiche non e' una traduzione: e' una copia. Salvarla sarebbe peggio che
		// inutile: la frase risulterebbe tradotta, resterebbe nella lingua di partenza
		// sulla pagina tradotta, e la traduzione automatica non la toccherebbe piu'.
		// (Visto il 21/9 nel collaudo con WPML: titoli di pagine mai tradotte importati
		// come «traduzioni» identiche.)
		if ( $forme_o[0] === $forme_t[0] ) {
			return false;
		}
		// "u003cstrongu003e", "u0026amp;": JSON escapes that lost their backslash
		// when the other copy was saved without slashing. Such a "translation" is
		// damaged text, and importing it would put the damage on the page.
		$residuo = '/u00(3c|3e|26|22|27|2d|2f)/i';
		if ( preg_match( $residuo, $forme_t[0] ) && ! preg_match( $residuo, $forme_o[0] ) ) {
			return false;
		}
		if ( ! $salva ) {
			return true;
		}
		$fatto = false;
		foreach ( $forme_o as $i => $forma ) {
			$tradotta = $forme_t[ $i ] ?? $forme_t[0];
			if ( \TranslateRocket\Strings::store_imported( $forma, $lingua, $tradotta ) ) {
				$fatto = true;
			}
		}
		return $fatto;
	}

	/**
	 * Store a pair from a file that says nothing about where the words are used.
	 *
	 * A translation memory from another tool (a TMX from a CAT tool) knows the
	 * words, not whether they are page text, an aria-label or an og:site_name.
	 * The pair is stored like any imported one (both shapes, identical copies
	 * dropped), then on every other kind of string already in the catalog with
	 * those very words — otherwise "Cart" would be translated as text and stay in
	 * the source language as the label of the cart icon.
	 */
	public static function ovunque( string $origine, string $lingua, string $testo ): bool {
		// A TMX or CSV is the site's own catalogue coming back (or a translator's
		// file): a pair with the same words on both sides is a decision — «Agrigento»
		// stays «Agrigento» — not a copy to drop, or the round trip export → import
		// would lose it (seen 30/09/2026, collaudo-import-tmx-csv).
		if ( trim( $origine ) === trim( $testo ) ) {
			return '' !== trim( $origine ) && \TranslateRocket\Strings::store_imported( trim( $origine ), $lingua, trim( $testo ) );
		}
		if ( ! self::coppia( $origine, $lingua, $testo, true ) ) {
			return false;
		}
		global $wpdb;
		$tabella = \TranslateRocket\Database::strings_table();
		$forme_o = self::forme( $origine );
		$forme_t = self::forme( $testo );
		foreach ( $forme_o as $i => $forma ) {
			$tradotta = $forme_t[ $i ] ?? $forme_t[0];
			$varianti = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT type, context FROM {$tabella} WHERE original = %s", $forma ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $varianti as $v ) {
				$tipo = (string) $v->type;
				$ctx  = (string) $v->context;
				if ( 'text' === $tipo && '' === $ctx ) {
					continue; // already stored by coppia()
				}
				\TranslateRocket\Strings::store_imported( $forma, $lingua, $tradotta, $tipo, '' !== $ctx ? $ctx : null );
			}
		}
		return true;
	}

	/**
	 * The shapes a piece of imported text can take on the page.
	 *
	 * The engine looks a sentence up exactly as it reads it in the page, after
	 * WordPress has dressed it: `&amp;` is `&`, `don't` is `don’t`, ` - ` is
	 * ` – `. The other plugin's tables hold it as it was typed. Stored only in
	 * that raw shape, an imported translation of any sentence with an
	 * apostrophe, a quote, a dash or an ampersand was never used — the page
	 * stayed in the source language and nothing said why (found 21/09/2026:
	 * two rows for the same sentence, the imported one never read).
	 *
	 * Both shapes are returned, raw first, because not every text goes through
	 * WordPress' dressing: titles and post content do, while a page builder's
	 * heading widget prints its text as it is. Storing both costs one row when
	 * they differ and nothing when they do not.
	 *
	 * @return string[] Distinct non-empty shapes, raw (decoded) first.
	 */
	public static function forme( string $testo ): array {
		$testo = trim( $testo );
		if ( '' === $testo ) {
			return array();
		}
		$grezza  = trim( html_entity_decode( $testo, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$vestita = trim( html_entity_decode( wptexturize( $testo ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$fuori   = array();
		foreach ( array( $grezza, $vestita ) as $f ) {
			if ( '' !== $f && ! in_array( $f, $fuori, true ) ) {
				$fuori[] = $f;
			}
		}
		return $fuori;
	}
}
