<?php
/**
 * «Translated automatically · Show original» under a translated review or comment (29/12/2026).
 *
 * Off until the owner turns it on (Exclusions). The original words travel with the page in a <template>: nothing is
 * shown twice, nothing is asked to the server, and the page stays the same for every visitor (page caches keep it).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Database;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The note under the reviews.
 */
final class ReviewNote {

	const HANDLE = 'trrocket-review-note';

	/**
	 * Reviews with a note on one page, at most.
	 */
	const MAX = 200;

	/**
	 * The words of a review: class of the box around the whole review, class of its text, class of its title ('' = none).
	 * WordPress comments (classic and blocks), WooCommerce, Customer Reviews for WooCommerce, Site Reviews.
	 */
	const PLACES = array(
		array( 'glsr-review', 'glsr-review-content', 'glsr-review-title' ),
		array( 'cr-review-card', 'review-content', 'cr-comment-head-text' ),
		array( 'cr-grid-replies-container', 'cr-grid-reply-content', '' ),
		array( 'comment_container', 'description', 'cr-comment-head-text' ),
		array( 'comment', 'comment-content', '' ),
		array( '', 'wp-block-comment-content', '' ),
		array( '', 'wp-block-woocommerce-product-review-content', '' ),
	);

	const AUTO = array(
		'en' => 'Translated automatically', 'it' => 'Tradotto automaticamente', 'es' => 'Traducido automáticamente', 'fr' => 'Traduit automatiquement', 'de' => 'Automatisch übersetzt',
		'pt' => 'Traduzido automaticamente', 'nl' => 'Automatisch vertaald', 'ru' => 'Переведено автоматически', 'pl' => 'Przetłumaczono automatycznie', 'sv' => 'Automatiskt översatt',
		'da' => 'Automatisk oversat', 'fi' => 'Käännetty automaattisesti', 'no' => 'Automatisk oversatt', 'cs' => 'Přeloženo automaticky', 'el' => 'Αυτόματη μετάφραση',
		'tr' => 'Otomatik olarak çevrildi', 'ar' => 'مترجم تلقائيًا', 'he' => 'תורגם אוטומטית', 'hi' => 'स्वचालित रूप से अनुवादित', 'ja' => '自動翻訳', 'ko' => '자동 번역됨',
		'zh' => '自动翻译', 'zh-tw' => '自動翻譯', 'uk' => 'Перекладено автоматично', 'ro' => 'Tradus automat', 'hu' => 'Automatikusan lefordítva', 'bg' => 'Преведено автоматично',
		'hr' => 'Automatski prevedeno', 'sk' => 'Preložené automaticky', 'sl' => 'Samodejno prevedeno', 'th' => 'แปลโดยอัตโนมัติ', 'vi' => 'Được dịch tự động',
		'id' => 'Diterjemahkan secara otomatis', 'fa' => 'ترجمهٔ خودکار', 'ca' => 'Traduït automàticament',
	);

	const ORIGINAL = array(
		'en' => 'Show original', 'it' => 'Mostra originale', 'es' => 'Ver original', 'fr' => 'Voir l’original', 'de' => 'Original anzeigen',
		'pt' => 'Mostrar original', 'nl' => 'Origineel tonen', 'ru' => 'Показать оригинал', 'pl' => 'Pokaż oryginał', 'sv' => 'Visa original',
		'da' => 'Vis original', 'fi' => 'Näytä alkuperäinen', 'no' => 'Vis original', 'cs' => 'Zobrazit originál', 'el' => 'Εμφάνιση πρωτοτύπου',
		'tr' => 'Orijinalini göster', 'ar' => 'عرض النص الأصلي', 'he' => 'הצגת המקור', 'hi' => 'मूल दिखाएँ', 'ja' => '原文を表示', 'ko' => '원문 보기',
		'zh' => '显示原文', 'zh-tw' => '顯示原文', 'uk' => 'Показати оригінал', 'ro' => 'Afișează originalul', 'hu' => 'Eredeti megjelenítése', 'bg' => 'Показване на оригинала',
		'hr' => 'Prikaži izvornik', 'sk' => 'Zobraziť originál', 'sl' => 'Prikaži izvirnik', 'th' => 'แสดงต้นฉบับ', 'vi' => 'Xem bản gốc',
		'id' => 'Tampilkan teks asli', 'fa' => 'نمایش متن اصلی', 'ca' => 'Mostra l’original',
	);

	const TRANSLATION = array(
		'en' => 'Show translation', 'it' => 'Mostra traduzione', 'es' => 'Ver traducción', 'fr' => 'Voir la traduction', 'de' => 'Übersetzung anzeigen',
		'pt' => 'Mostrar tradução', 'nl' => 'Vertaling tonen', 'ru' => 'Показать перевод', 'pl' => 'Pokaż tłumaczenie', 'sv' => 'Visa översättning',
		'da' => 'Vis oversættelse', 'fi' => 'Näytä käännös', 'no' => 'Vis oversettelse', 'cs' => 'Zobrazit překlad', 'el' => 'Εμφάνιση μετάφρασης',
		'tr' => 'Çeviriyi göster', 'ar' => 'عرض الترجمة', 'he' => 'הצגת התרגום', 'hi' => 'अनुवाद दिखाएँ', 'ja' => '翻訳を表示', 'ko' => '번역 보기',
		'zh' => '显示译文', 'zh-tw' => '顯示譯文', 'uk' => 'Показати переклад', 'ro' => 'Afișează traducerea', 'hu' => 'Fordítás megjelenítése', 'bg' => 'Показване на превода',
		'hr' => 'Prikaži prijevod', 'sk' => 'Zobraziť preklad', 'sl' => 'Prikaži prevod', 'th' => 'แสดงคำแปล', 'vi' => 'Xem bản dịch',
		'id' => 'Tampilkan terjemahan', 'fa' => 'نمایش ترجمه', 'ca' => 'Mostra la traducció',
	);

	/**
	 * Is the note on?
	 */
	public static function on(): bool {
		return ! empty( Settings::get()['review_note'] );
	}

	/**
	 * Hook into WordPress.
	 */
	public function boot(): void {
		if ( self::on() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		}
	}

	/**
	 * The small script and style, on translated pages only.
	 */
	public function enqueue(): void {
		$router = \TranslateRocket\Plugin::instance()->router();
		if ( $router->is_default( $router->current_language() ) || VisualEditor::is_editing() ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, TRROCKET_URL . 'assets/css/review-note.css', array(), TRROCKET_VERSION );
		wp_enqueue_script( self::HANDLE, TRROCKET_URL . 'assets/js/review-note.js', array(), TRROCKET_VERSION, true );
	}

	/**
	 * Before the texts are translated: which reviews are here, and how they read.
	 *
	 * @param \DOMXPath     $xpath Page or fragment.
	 * @param \DOMNode|null $scope Where to look.
	 * @return array[] One per review: «parts» (element, original HTML, original text).
	 */
	public static function before( \DOMXPath $xpath, ?\DOMNode $scope = null ): array {
		$found = array();
		$taken = array();
		foreach ( self::PLACES as $place ) {
			list( $box, $text, $title ) = $place;
			$query = './/*[' . self::has( $text ) . ']' . ( '' === $box ? '' : '[ancestor::*[' . self::has( $box ) . ']]' );
			$list  = $xpath->query( $query, $scope ? $scope : $xpath->document );
			foreach ( $list ? $list : array() as $el ) {
				if ( ! $el instanceof \DOMElement || isset( $taken[ $el->getNodePath() ] ) || count( $found ) >= self::MAX ) {
					continue;
				}
				$taken[ $el->getNodePath() ] = true;
				$parts                       = array( self::part( $el ) );
				if ( '' !== $title ) {
					$t = $xpath->query( 'ancestor::*[' . self::has( $box ) . '][1]//*[' . self::has( $title ) . ']', $el );
					if ( $t && $t->item( 0 ) instanceof \DOMElement ) {
						$parts[] = self::part( $t->item( 0 ) );
					}
				}
				$found[] = $parts;
			}
		}
		return $found;
	}

	/**
	 * After the texts are translated: the note under every review that changed.
	 *
	 * @param array[] $found What before() gave.
	 * @param string  $lang  Language of the page.
	 * @return bool Whether a note was added.
	 */
	public static function after( array $found, string $lang ): bool {
		$changed = array();
		$texts   = array();
		foreach ( $found as $parts ) {
			$here = array();
			foreach ( $parts as $p ) {
				if ( null !== $p['el']->ownerDocument && (string) $p['el']->textContent !== $p['text'] ) {
					$here[] = $p;
					$texts  = array_merge( $texts, $p['strings'] );
				}
			}
			if ( $here && $here[0]['el']->isSameNode( $parts[0]['el'] ) ) { // a translated title over words still in the original: nothing to say
				$changed[] = array( $parts[0]['el'], $here );
			}
		}
		if ( ! $changed ) {
			return false;
		}
		$status = self::status( $texts, $lang );
		foreach ( $changed as $one ) {
			list( $el, $parts ) = $one;
			$dom  = $el->ownerDocument;
			$note = $dom->createElement( 'div' );
			$note->setAttribute( 'class', 'trrocket-rn notranslate' );
			$note->setAttribute( 'translate', 'no' );
			$mine = array();
			foreach ( $parts as $p ) {
				$mine = array_merge( $mine, array_values( array_intersect_key( $status, array_flip( $p['strings'] ) ) ) );
			}
			$auto = ! $mine || in_array( 1, $mine, true );
			if ( $auto ) { // a translation the owner wrote or checked is not «automatic»
				$span = $dom->createElement( 'span' );
				$span->setAttribute( 'class', 'trrocket-rn-auto' );
				$span->appendChild( $dom->createTextNode( Explain::say( self::AUTO, $lang, self::AUTO['en'] ) ) );
				$note->appendChild( $span );
			}
			$button = $dom->createElement( 'button' );
			$button->setAttribute( 'type', 'button' );
			$button->setAttribute( 'class', 'trrocket-rn-btn' );
			$button->setAttribute( 'aria-pressed', 'false' );
			$button->setAttribute( 'data-other', Explain::say( self::TRANSLATION, $lang, self::TRANSLATION['en'] ) );
			$button->appendChild( $dom->createTextNode( Explain::say( self::ORIGINAL, $lang, self::ORIGINAL['en'] ) ) );
			$note->appendChild( $button );
			foreach ( $parts as $p ) {
				$keep = $dom->createElement( 'template' );
				$keep->setAttribute( 'data-part', $p['el']->isSameNode( $el ) ? 'text' : 'title' );
				foreach ( $p['nodes'] as $n ) {
					$keep->appendChild( $n );
				}
				$note->appendChild( $keep );
				$p['el']->setAttribute( 'data-trr-rn', $p['el']->isSameNode( $el ) ? 'text' : 'title' );
			}
			if ( $el->parentNode ) {
				$el->parentNode->insertBefore( $note, $el->nextSibling );
			}
		}
		return true;
	}

	/**
	 * XPath: the element has this class.
	 */
	private static function has( string $name ): string {
		return "contains(concat(' ',normalize-space(@class),' '),' {$name} ')";
	}

	/**
	 * An element as it is now.
	 */
	private static function part( \DOMElement $el ): array {
		$nodes   = array();
		$strings = array();
		foreach ( $el->childNodes as $c ) {
			$nodes[] = $c->cloneNode( true );
		}
		foreach ( $el->getElementsByTagName( '*' ) as $c ) {
			$strings[] = InlineText::source( $c );
		}
		$strings[] = InlineText::source( $el );
		$inside    = ( new \DOMXPath( $el->ownerDocument ) )->query( './/text()', $el );
		foreach ( $inside ? $inside : array() as $c ) {
			$strings[] = trim( (string) $c->nodeValue );
		}
		$strings = array_values( array_unique( array_filter( $strings, 'strlen' ) ) );
		return array(
			'el'      => $el,
			'nodes'   => $nodes,
			'text'    => (string) $el->textContent,
			'strings' => $strings,
		);
	}

	/**
	 * How these texts were translated: 1 by a machine, 2 by a person. A text with no row of its own is not in the answer.
	 *
	 * @param string[] $texts Original texts.
	 * @param string   $lang  Language.
	 * @return array<string,int>
	 */
	private static function status( array $texts, string $lang ): array {
		global $wpdb;
		$hashes = array();
		foreach ( array_unique( $texts ) as $t ) {
			$hashes[ sha1( $t ) ] = $t;
		}
		$out = array();
		foreach ( array_chunk( array_keys( $hashes ), 200 ) as $some ) {
			$in = implode( ',', array_fill( 0, count( $some ), '%s' ) );
			// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- our own tables, placeholders built above.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT st.text_hash AS h, MIN( tr.status ) AS s FROM ' . Database::strings_table() . ' st INNER JOIN ' . Database::translations_table() . " tr ON tr.string_id = st.id WHERE st.text_hash IN ({$in}) AND tr.language = %s AND tr.status > 0 GROUP BY st.text_hash", array_merge( $some, array( $lang ) ) ) );
			foreach ( (array) $rows as $row ) {
				if ( isset( $hashes[ $row->h ] ) ) {
					$out[ $hashes[ $row->h ] ] = (int) $row->s;
				}
			}
		}
		return $out;
	}
}
