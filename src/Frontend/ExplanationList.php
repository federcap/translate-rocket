<?php
/**
 * «Word explanations», the A-Z page: every explained word in the language of the page, under its letter
 * (23/12/2026). Shortcode [translaterocket_glossary] and block «TranslateRocket A-Z glossary».
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Explanations;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\WordFinder;

defined( 'ABSPATH' ) || exit;

/**
 * The list.
 */
final class ExplanationList {

	/**
	 * Letters with an accent that are letters of their own in a language's alphabet. Everywhere else É is under E.
	 */
	const OWN_LETTERS = array(
		'es' => 'Ñ', 'gl' => 'Ñ', 'eu' => 'Ñ', 'tl' => 'Ñ',
		'sv' => 'ÅÄÖ', 'fi' => 'ÅÄÖ', 'et' => 'ŠŽÕÄÖÜ', 'da' => 'ÆØÅ', 'no' => 'ÆØÅ', 'nb' => 'ÆØÅ', 'nn' => 'ÆØÅ', 'is' => 'ÁÐÉÍÓÚÝÞÆÖ',
		'pl' => 'ĄĆĘŁŃÓŚŹŻ', 'cs' => 'ČŘŠŽ', 'sk' => 'ÄČĽŠŽ', 'sl' => 'ČŠŽ', 'hr' => 'ČĆĐŠŽ', 'bs' => 'ČĆĐŠŽ', 'sr' => 'ČĆĐŠŽ',
		'hu' => 'ÁÉÍÓÖŐÚÜŰ', 'ro' => 'ĂÂÎȘȚŞŢ', 'tr' => 'ÇĞİIÖŞÜ', 'az' => 'ÇƏĞİIÖŞÜ', 'sq' => 'ÇË', 'lt' => 'ČŠŽ', 'lv' => 'ČĢĶĻŅŠŽ',
		'vi' => 'ĂÂĐÊÔƠƯ', 'mt' => 'ĊĠĦŻ', 'eo' => 'ĈĜĤĴŜŬ', 'cy' => '',
	);

	/**
	 * The rows of the Japanese syllabary, each with the characters under it.
	 */
	const KANA = array(
		'あ' => 'あいうえおぁぃぅぇぉゔ', 'か' => 'かきくけこがぎぐげごゕゖ', 'さ' => 'さしすせそざじずぜぞ', 'た' => 'たちつてとだぢづでどっ', 'な' => 'なにぬねの',
		'は' => 'はひふへほばびぶべぼぱぴぷぺぽ', 'ま' => 'まみむめも', 'や' => 'やゆよゃゅょ', 'ら' => 'らりるれろ', 'わ' => 'わをんゎ',
	);

	/**
	 * How many lists this page has: their anchors must differ.
	 *
	 * @var int
	 */
	private static $n = 0;

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_shortcode( 'translaterocket_glossary', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * The two files, for the list and for the editor.
	 */
	public static function files(): void {
		if ( ! wp_style_is( Explain::HANDLE, 'registered' ) ) {
			wp_register_style( Explain::HANDLE, TRROCKET_URL . 'assets/css/explanations.css', array(), Plugin::asset_ver( 'assets/css/explanations.css' ) );
			wp_register_script( Explain::HANDLE, TRROCKET_URL . 'assets/js/explanations.js', array(), Plugin::asset_ver( 'assets/js/explanations.js' ), true );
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
			'trrocket-glossary-block',
			TRROCKET_URL . 'assets/js/glossary-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			Plugin::asset_ver( 'assets/js/glossary-block.js' ),
			true
		);
		wp_set_script_translations( 'trrocket-glossary-block', 'translate-rocket', TRROCKET_PATH . 'languages' );
		register_block_type(
			'translaterocket/glossary',
			array(
				'api_version'     => 3,
				'editor_script'   => 'trrocket-glossary-block',
				'editor_style'    => Explain::HANDLE,
				'render_callback' => array( $this, 'block' ),
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'attributes'      => array(
					'search'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'letters' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'images'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
	}

	/**
	 * @param mixed $a Shortcode attributes: search, letters, images — «no» to leave one out.
	 */
	public function shortcode( $a ): string {
		$a  = shortcode_atts(
			array(
				'search'  => 'yes',
				'letters' => 'yes',
				'images'  => 'yes',
			),
			is_array( $a ) ? $a : array(),
			'translaterocket_glossary'
		);
		$si = static function ( $v ): bool {
			return ! in_array( strtolower( (string) $v ), array( 'no', '0', 'false', 'off' ), true );
		};
		return $this->render( $si( $a['search'] ), $si( $a['letters'] ), $si( $a['images'] ) );
	}

	/**
	 * @param mixed $a Block attributes.
	 */
	public function block( $a ): string {
		$a    = is_array( $a ) ? $a : array();
		$html = $this->render( ! isset( $a['search'] ) || $a['search'], ! isset( $a['letters'] ) || $a['letters'], ! isset( $a['images'] ) || $a['images'] );
		if ( '' === $html ) {
			return '';
		}
		return '<div ' . ( function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '' ) . '>' . $html . '</div>';
	}

	/**
	 * The words of a language under their letters, in the order of its alphabet.
	 *
	 * @param array<string,array> $items Entries by id.
	 * @param string              $lang  Language code.
	 * @return array<string,array<string,array>> Letter => entries by id.
	 */
	public static function groups( array $items, string $lang ): array {
		$lang = strtolower( $lang );
		$name = array();
		foreach ( $items as $id => $e ) {
			$name[ $id ] = self::sort_name( $e, $lang );
		}
		$cmp      = self::comparer( $lang );
		$ids      = array_keys( $items );
		$groups   = array();
		$ordinals = array();
		usort(
			$ids,
			static function ( $a, $b ) use ( $name, $cmp ) {
				$c = $cmp( $name[ $a ], $name[ $b ] );
				return 0 !== $c ? $c : strcmp( (string) $a, (string) $b );
			}
		);
		foreach ( $ids as $id ) {
			$l                              = self::letter( $name[ $id ], $lang );
			$groups[ $l ][ (string) $id ]   = $items[ $id ];
		}
		$letters = array_map( 'strval', array_keys( $groups ) );
		$rows    = array_keys( self::KANA );
		foreach ( $letters as $l ) {
			$k = array_search( $l, $rows, true );
			// Signs and digits after the letters; in Japanese the rows, then what has no reading.
			$ordinals[ $l ] = '#' === $l ? 9 : ( '漢字' === $l ? 8 : ( false !== $k ? 1 : ( 'ja' === $lang ? 2 : 1 ) ) );
		}
		usort(
			$letters,
			static function ( $a, $b ) use ( $ordinals, $cmp ) {
				return $ordinals[ $a ] !== $ordinals[ $b ] ? $ordinals[ $a ] <=> $ordinals[ $b ] : $cmp( $a, $b );
			}
		);
		$out = array();
		foreach ( $letters as $l ) {
			$out[ $l ] = $groups[ $l ];
		}
		return $out;
	}

	/**
	 * The word as it is put in order: the reading for Japanese, pinyin for Chinese, no article for Arabic.
	 *
	 * @param array<string,mixed> $e Entry.
	 */
	private static function sort_name( array $e, string $lang ): string {
		$base = explode( '-', $lang )[0];
		$w    = trim( (string) ( ( $e['reading'] ?? '' ) !== '' ? $e['reading'] : $e['word'] ) );
		if ( 'ar' === $base ) {
			$w = (string) preg_replace( '/^ال(?=.{2,})/u', '', $w );
		} elseif ( 'ja' === $base ) {
			$w = self::hiragana( $w );
		} elseif ( 'zh' === $base && preg_match( '/^\p{Han}/u', $w ) && function_exists( 'transliterator_transliterate' ) ) {
			$p = transliterator_transliterate( 'Han-Latin; Latin-ASCII', $w );
			$w = is_string( $p ) && '' !== $p ? $p : $w;
		}
		return (string) preg_replace( '/^[^\p{L}\p{N}]+/u', '', $w );
	}

	/**
	 * Katakana as hiragana: they share the same letter.
	 */
	private static function hiragana( string $w ): string {
		if ( function_exists( 'mb_convert_kana' ) ) {
			return mb_convert_kana( $w, 'cHV', 'UTF-8' );
		}
		return $w;
	}

	/**
	 * A function that compares two words in the order of the language.
	 */
	private static function comparer( string $lang ): callable {
		if ( class_exists( '\\Collator', false ) ) {
			$c = \Collator::create( Languages::locale( $lang ) );
			if ( $c ) {
				return static function ( $a, $b ) use ( $c ): int {
					return (int) $c->compare( (string) $a, (string) $b );
				};
			}
		}
		return static function ( $a, $b ) use ( $lang ): int {
			$x = remove_accents( WordFinder::fold( (string) $a, $lang ) );
			$y = remove_accents( WordFinder::fold( (string) $b, $lang ) );
			return $x === $y ? strcmp( (string) $a, (string) $b ) : strcmp( $x, $y );
		};
	}

	/**
	 * The letter a word goes under, or «#» for digits and signs.
	 */
	public static function letter( string $word, string $lang ): string {
		$base = explode( '-', strtolower( $lang ) )[0];
		// Thai and Lao write some vowels before the consonant they follow: the consonant counts.
		$word = (string) preg_replace( '/^[\x{0E40}-\x{0E44}\x{0EC0}-\x{0EC4}]/u', '', $word );
		if ( ! preg_match( '/^\p{L}/u', $word, $m ) ) {
			return '#';
		}
		$c = $m[0];
		if ( preg_match( '/^[\x{3041}-\x{3096}]$/u', $c ) ) {
			foreach ( self::KANA as $row => $all ) {
				if ( false !== strpos( $all, $c ) ) {
					return $row;
				}
			}
		}
		if ( 'ja' === $base && preg_match( '/^\p{Han}$/u', $c ) ) {
			return '漢字';
		}
		if ( preg_match( '/^[\x{AC00}-\x{D7A3}]$/u', $c ) ) {
			// A Korean syllable goes under its first consonant; the double ones under the simple one.
			$code  = ( ( ord( $c[0] ) & 0x0F ) << 12 ) | ( ( ord( $c[1] ) & 0x3F ) << 6 ) | ( ord( $c[2] ) & 0x3F );
			$first = array( 'ㄱ', 'ㄱ', 'ㄴ', 'ㄷ', 'ㄷ', 'ㄹ', 'ㅁ', 'ㅂ', 'ㅂ', 'ㅅ', 'ㅅ', 'ㅇ', 'ㅈ', 'ㅈ', 'ㅊ', 'ㅋ', 'ㅌ', 'ㅍ', 'ㅎ' );
			return $first[ intdiv( $code - 0xAC00, 588 ) ] ?? $c;
		}
		if ( preg_match( '/^[أإآٱ]$/u', $c ) ) {
			return 'ا';
		}
		if ( ( 'tr' === $base || 'az' === $base ) && ( 'i' === $c || 'İ' === $c ) ) {
			return 'İ';
		}
		$up  = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $c, 'UTF-8' ) : strtoupper( $c );
		$own = self::OWN_LETTERS[ $base ] ?? '';
		if ( '' !== $own && false !== strpos( $own, $up ) ) {
			return $up;
		}
		if ( preg_match( '/^\p{Latin}/u', $up ) ) {
			$plain = remove_accents( $up );
			return strtoupper( substr( $plain, 0, 1 ) );
		}
		if ( preg_match( '/^\p{Greek}/u', $up ) ) {
			$up = strtr( $up, array( 'Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ϊ' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ϋ' => 'Υ', 'Ώ' => 'Ω' ) );
		}
		return 'Ё' === $up ? 'Е' : $up;
	}

	/**
	 * The list as HTML. Everything is there from the start; the search is added by the script.
	 */
	public function render( bool $search = true, bool $letters = true, bool $images = true, string $lang = '' ): string {
		$router = Plugin::instance()->router();
		$lang   = '' !== $lang ? $lang : $router->current_language();
		$items  = Explanations::active() ? Explanations::in_language( $lang ) : array();
		if ( ! $items ) {
			if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) ) {
				self::files();
				return '<p class="trrocket-wg-empty">' . esc_html__( 'The list is empty for now: add the words on TranslateRocket → Word explanations and they appear here, in every language.', 'translate-rocket' ) . '</p>';
			}
			return '';
		}
		self::files();
		wp_enqueue_style( Explain::HANDLE );
		if ( $search ) {
			wp_enqueue_script( Explain::HANDLE );
		}
		++self::$n;
		$pre    = 'trr-az' . ( self::$n > 1 ? self::$n : '' ) . '-';
		$groups = self::groups( $items, $lang );
		$rtl    = Languages::is_rtl( $lang );
		$html   = '<div class="trrocket-wg" data-no-translation dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '">';
		if ( $search ) {
			$say   = Explain::say( SearchBox::PAROLA, $lang, __( 'Search', 'translate-rocket' ) );
			$html .= '<form class="trrocket-wg-search" role="search" action="#" hidden><input type="search" autocomplete="off" aria-label="' . esc_attr( $say ) . '" placeholder="' . esc_attr( $say ) . '…" /></form>'
				. '<p class="trrocket-wg-none" role="status" hidden>' . esc_html( Explain::say( Explain::NONE, $lang, __( 'No words found.', 'translate-rocket' ) ) ) . '</p>';
		}
		$i = 0;
		if ( $letters && count( $groups ) > 1 ) {
			$html .= '<nav class="trrocket-wg-letters" aria-label="' . esc_attr( implode( ' ', array( array_keys( $groups )[0], '–', array_keys( $groups )[ count( $groups ) - 1 ] ) ) ) . '">';
			foreach ( $groups as $l => $unused ) {
				$html .= '<a href="#' . esc_attr( $pre . ( ++$i ) ) . '">' . esc_html( (string) $l ) . '</a>';
			}
			$html .= '</nav>';
		}
		$more = Explain::say( Explain::MORE, $lang, __( 'Read more', 'translate-rocket' ) );
		$i    = 0;
		foreach ( $groups as $l => $words ) {
			$html .= '<section class="trrocket-wg-group" id="' . esc_attr( $pre . ( ++$i ) ) . '"><h2 class="trrocket-wg-letter">' . esc_html( (string) $l ) . '</h2><dl class="trrocket-wg-items">';
			foreach ( $words as $id => $e ) {
				$url   = Explanations::url( (string) $id, $e, $lang );
				$row   = '<div class="trrocket-wg-item" id="' . esc_attr( $pre . $id ) . '" data-find="' . esc_attr( implode( ' ', array_merge( array( $e['word'], $e['reading'] ?? '' ), $e['forms'] ) ) ) . '">'
					. '<dt>' . esc_html( $e['word'] ) . ( $e['forms'] ? ' <span class="trrocket-wg-forms">(' . esc_html( implode( WordFinder::by_character( $lang ) ? '、' : ( $rtl ? '، ' : ', ' ), $e['forms'] ) ) . ')</span>' : '' ) . '</dt>'
					. '<dd>' . ( $images ? Explain::image( (int) ( $e['image'] ?? 0 ), 'thumbnail' ) : '' ) . esc_html( $e['text'] )
					. ( '' !== $url ? ' <a class="trrocket-wg-more" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $more . ': ' . $e['word'] ) . '">' . esc_html( $more ) . '</a>' : '' )
					. '</dd></div>';
				/**
				 * One word of the A-Z list.
				 *
				 * @param string $row  HTML of the word.
				 * @param string $id   Entry id.
				 * @param array  $e    Entry in the language of the page.
				 * @param string $lang Language code.
				 */
				$html .= apply_filters( 'trrocket_explanation_row', $row, (string) $id, $e, $lang );
			}
			$html .= '</dl></section>';
		}
		return $html . '</div>';
	}
}
