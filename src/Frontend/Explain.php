<?php
/**
 * «Word explanations» on the pages: the words are underlined and open a small box (23/12/2026).
 *
 * The marks are put in the finished page, after the translation and outside the engine's own buffer: the engine reads,
 * files and stores exactly the sentences it would without this feature, so no translation is ever lost by explaining a
 * word. The page is not parsed and written again: the marks are inserted in the HTML as it is, and every other byte
 * stays the same. The result is plain HTML, equal for every visitor, that any page cache can keep.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\BuilderMode;
use TranslateRocket\Explanations;
use TranslateRocket\HtmlWords;
use TranslateRocket\Languages;
use TranslateRocket\NoTranslate;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Marks the words of a page.
 */
final class Explain {

	const HANDLE = 'trrocket-explanations';

	/**
	 * Marks on one page, at most.
	 */
	const MAX_MARKS = 300;

	/**
	 * «Read more» and «No words found» in each language: an answer in the reader's language without waiting for a
	 * translation, like the words of the search box. Missing ones fall back to the language pack.
	 */
	const MORE = array(
		'en' => 'Read more', 'it' => 'Leggi tutto', 'es' => 'Leer más', 'fr' => 'En savoir plus', 'de' => 'Mehr erfahren', 'pt' => 'Ler mais', 'pt-br' => 'Leia mais',
		'nl' => 'Lees meer', 'ru' => 'Подробнее', 'pl' => 'Czytaj więcej', 'sv' => 'Läs mer', 'da' => 'Læs mere', 'fi' => 'Lue lisää', 'no' => 'Les mer', 'cs' => 'Více informací',
		'el' => 'Διαβάστε περισσότερα', 'tr' => 'Devamını oku', 'ar' => 'اقرأ المزيد', 'he' => 'קרא עוד', 'hi' => 'और पढ़ें', 'ja' => '詳しく見る', 'ko' => '더 알아보기', 'zh' => '了解更多',
		'zh-tw' => '了解更多', 'uk' => 'Докладніше', 'ro' => 'Citește mai mult', 'hu' => 'Bővebben', 'bg' => 'Научете повече', 'hr' => 'Saznaj više', 'sk' => 'Viac informácií',
		'sl' => 'Preberi več', 'th' => 'อ่านเพิ่มเติม', 'vi' => 'Xem thêm', 'id' => 'Baca selengkapnya', 'fa' => 'بیشتر بخوانید', 'ca' => 'Més informació',
	);
	const NONE = array(
		'en' => 'No words found.', 'it' => 'Nessuna parola trovata.', 'es' => 'No se encontraron palabras.', 'fr' => 'Aucun mot trouvé.', 'de' => 'Keine Wörter gefunden.',
		'pt' => 'Nenhuma palavra encontrada.', 'pt-br' => 'Nenhuma palavra encontrada.', 'nl' => 'Geen woorden gevonden.', 'ru' => 'Слова не найдены.', 'pl' => 'Nie znaleziono słów.',
		'sv' => 'Inga ord hittades.', 'da' => 'Ingen ord fundet.', 'fi' => 'Sanoja ei löytynyt.', 'no' => 'Ingen ord funnet.', 'cs' => 'Žádná slova nenalezena.', 'el' => 'Δεν βρέθηκαν λέξεις.',
		'tr' => 'Kelime bulunamadı.', 'ar' => 'لم يتم العثور على كلمات.', 'he' => 'לא נמצאו מילים.', 'hi' => 'कोई शब्द नहीं मिला।', 'ja' => '該当する用語はありません。', 'ko' => '단어를 찾을 수 없습니다.',
		'zh' => '未找到词条。', 'zh-tw' => '找不到詞條。', 'uk' => 'Слів не знайдено.', 'ro' => 'Niciun cuvânt găsit.', 'hu' => 'Nincs találat.', 'bg' => 'Няма намерени думи.',
		'hr' => 'Nema pronađenih riječi.', 'sk' => 'Nenašli sa žiadne slová.', 'sl' => 'Ni najdenih besed.', 'th' => 'ไม่พบคำ', 'vi' => 'Không tìm thấy từ nào.',
		'id' => 'Kata tidak ditemukan.', 'fa' => 'واژه‌ای یافت نشد.', 'ca' => 'No s\'ha trobat cap paraula.',
	);

	/**
	 * Level of our buffer.
	 *
	 * @var int
	 */
	private $level = 0;

	/**
	 * Hook into WordPress.
	 */
	public function boot(): void {
		// One step before the engine (1): our buffer is outside its own and receives the page already translated,
		// also when the engine answers with a page it had stored.
		add_action( 'template_redirect', array( $this, 'start' ), 0 );
	}

	/**
	 * «Read more» and the like in the language of the page.
	 *
	 * @param array<string,string> $words Words by language.
	 * @param string               $lang  Language code.
	 * @param string               $or    What to write for a language not listed.
	 */
	public static function say( array $words, string $lang, string $or ): string {
		$lang = strtolower( $lang );
		$base = explode( '-', $lang )[0];
		return $words[ $lang ] ?? ( $words[ $base ] ?? $or );
	}

	/**
	 * Is this a page of the site a visitor reads?
	 */
	private function wanted(): bool {
		if ( is_admin() || is_feed() || is_robots() || is_embed() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( BuilderMode::active() || BuilderMode::template_view() || VisualEditor::is_editing() ) {
			return false;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'POST' ), true ) ) {
			return false;
		}
		// The cart and the checkout are forms, drawn again by scripts at every change.
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			return false;
		}
		$path = Plugin::instance()->router()->current_clean_path();
		return ! NoTranslate::path_excluded( $path ) && ! Explanations::page_excluded( $path );
	}

	/**
	 * Start reading the page.
	 */
	public function start(): void {
		// On a site with no entry it all ends here: nothing is read, nothing is loaded.
		/**
		 * Whether words are explained on this page.
		 *
		 * @param bool $on True on the pages a visitor reads, except the ones left out.
		 */
		if ( ! Explanations::active() || ! apply_filters( 'trrocket_explain_page', $this->wanted() ) ) {
			return;
		}
		ob_start( array( $this, 'process' ) );
		$this->level = ob_get_level();
		add_action( 'shutdown', array( $this, 'close' ), 0 );
	}

	/**
	 * Close our buffer at the end of the page, after the engine's.
	 */
	public function close(): void {
		$level       = $this->level;
		$this->level = 0;
		while ( $level > 0 && ob_get_level() >= $level ) {
			if ( ! ob_end_flush() ) {
				break;
			}
		}
	}

	/**
	 * The finished page, with the words marked. Whatever goes wrong, the page goes out as it was.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public function process( $html ) {
		$html = (string) $html;
		try {
			if ( ! self::is_page( $html ) ) {
				return $html;
			}
			$lang   = Plugin::instance()->router()->current_language();
			$finder = Explanations::finder( $lang );
			if ( empty( $finder['table'] ) ) {
				return $html;
			}
			$done = self::mark( $html, $finder, $lang );
			return $done['ids'] ? self::with_boxes( $done['html'], $done['ids'], $lang ) : $html;
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	/**
	 * A whole HTML page (not a JSON answer, a file, an AMP page).
	 */
	private static function is_page( string $html ): bool {
		if ( false === stripos( $html, '<body' ) || ! preg_match( '~<html\b([^>]*)>~i', substr( $html, 0, 5000 ), $m ) || preg_match( '~\s(?:amp|⚡)(?:[\s=]|$)~u', $m[1] ) ) {
			return false;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'html' ) ) {
				return false;
			}
		}
		return (bool) preg_match( '//u', $html );
	}

	/**
	 * Mark the words in a page. HtmlWords walks it and finds them; here only what a marked word looks like.
	 *
	 * @param string              $html   Page.
	 * @param array<string,mixed> $finder Table of the language (WordFinder).
	 * @param string              $lang   Language of the page.
	 * @return array{html:string,ids:string[]}
	 */
	public static function mark( string $html, array $finder, string $lang ): array {
		$set  = Explanations::settings();
		$open = '<span class="trrocket-we trrocket-we--' . $set['style'] . '" tabindex="0" role="button" aria-expanded="false" aria-describedby="trrocket-we-';
		$ids  = array();
		/**
		 * Where words are never explained.
		 *
		 * @param array $rules «tags», «classes» and «ids»: names as keys. Menus, headings, links, buttons, forms, code
		 *                     and what the site excludes from translation are already there.
		 */
		$skip = (array) apply_filters( 'trrocket_explain_skip', HtmlWords::skip() );
		$html = HtmlWords::replace_found(
			$html,
			$finder,
			static function ( string $id, string $written ) use ( $open, &$ids ): string {
				$ids[ $id ] = true;
				return $open . esc_attr( $id ) . '">' . $written . '</span>';
			},
			array(
				'lang' => $lang,
				'once' => 'all' !== $set['repeat'],
				'max'  => self::MAX_MARKS,
				'skip' => $skip,
			)
		);
		return array(
			'html' => $html,
			'ids'  => array_map( 'strval', array_keys( $ids ) ),
		);
	}

	/**
	 * One box: the word, its picture, its explanation and where to read more.
	 *
	 * @param string              $id    Entry id.
	 * @param array<string,mixed> $e     Entry in the language of the page.
	 * @param string              $lang  Language code.
	 */
	public static function box( string $id, array $e, string $lang ): string {
		$url  = Explanations::url( $id, $e, $lang );
		$img  = self::image( (int) ( $e['image'] ?? 0 ), 'medium' );
		$html = '<div class="trrocket-we-box" id="trrocket-we-' . esc_attr( $id ) . '" data-we="' . esc_attr( $id ) . '" role="' . ( '' === $url ? 'tooltip' : 'group' ) . '" hidden>'
			. $img
			. '<strong class="trrocket-we-word">' . esc_html( $e['word'] ) . '</strong>'
			. '<span class="trrocket-we-text">' . esc_html( $e['text'] ) . '</span>';
		if ( '' !== $url ) {
			$more  = self::say( self::MORE, $lang, __( 'Read more', 'translate-rocket' ) );
			$html .= '<a class="trrocket-we-more" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $more . ': ' . $e['word'] ) . '">' . esc_html( $more ) . '</a>';
		}
		$html .= '</div>';
		/**
		 * The box of one word.
		 *
		 * @param string $html Box. Its id and the «hidden» attribute are needed by the script.
		 * @param string $id   Entry id.
		 * @param array  $e    Entry in the language of the page.
		 * @param string $lang Language code.
		 */
		return (string) apply_filters( 'trrocket_explanation_box', $html, $id, $e, $lang );
	}

	/**
	 * A picture of the media library, '' when it is gone. The word beside it says what it is: no alternative text.
	 */
	public static function image( int $id, string $size ): string {
		$src = $id ? wp_get_attachment_image_src( $id, $size ) : false;
		if ( ! $src ) {
			return '';
		}
		return '<img class="trrocket-we-img" src="' . esc_url( $src[0] ) . '" width="' . (int) $src[1] . '" height="' . (int) $src[2] . '" alt="" loading="lazy" decoding="async" />';
	}

	/**
	 * Address of a file of ours, with its version.
	 */
	public static function asset( string $file ): string {
		return TRROCKET_URL . $file . '?ver=' . rawurlencode( Plugin::asset_ver( $file ) );
	}

	/**
	 * Add the boxes and the two small files, only here: a page without a marked word loads nothing.
	 *
	 * @param string   $html Page.
	 * @param string[] $ids  Entries marked.
	 * @param string   $lang Language code.
	 */
	private static function with_boxes( string $html, array $ids, string $lang ): string {
		$items = Explanations::in_language( $lang );
		$boxes = '';
		foreach ( $ids as $id ) {
			if ( isset( $items[ $id ] ) ) {
				$boxes .= self::box( $id, $items[ $id ], $lang );
			}
		}
		// «data-nosnippet»: search engines do not quote a box in place of the page's own words.
		$foot = '<div class="trrocket-we-boxes" data-no-translation data-nosnippet dir="' . ( Languages::is_rtl( $lang ) ? 'rtl' : 'ltr' ) . '">' . $boxes . '</div>';
		if ( false === strpos( $html, self::HANDLE . '-js' ) ) {
			$foot .= '<script defer id="' . self::HANDLE . '-js" src="' . esc_url( self::asset( 'assets/js/explanations.js' ) ) . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the page is already built: whether it has a marked word is known only now.
		}
		$end  = strripos( $html, '</body' );
		$html = false === $end ? $html . $foot : substr( $html, 0, $end ) . $foot . substr( $html, $end );
		if ( false === strpos( $html, self::HANDLE . '-css' ) ) {
			$css  = '<link rel="stylesheet" id="' . self::HANDLE . '-css" href="' . esc_url( self::asset( 'assets/css/explanations.css' ) ) . '" media="all" />' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- as above.
			$head = stripos( $html, '</head' );
			$html = false === $head ? $html : substr( $html, 0, $head ) . $css . substr( $html, $head );
		}
		return $html;
	}
}
