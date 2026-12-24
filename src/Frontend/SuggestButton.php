<?php
/**
 * «Suggest a better translation»: the button on the translated pages, and the answers to its script (24/12/2026).
 *
 * The page carries only the button: the same for every visitor, so any cache can keep it, with no key in it. When the
 * visitor opens it, the script asks the very address of the page with a POST. WordPress then decides by itself, as for any
 * visit, which page it is and whether this visitor may read it: a draft, a private page, a page with a password, one moved
 * by a membership plugin never get here. And a sentence is given only to who already reads its translation: the script
 * sends the text it sees, the server answers with the original of that text on that page, never the other way round.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\BuilderMode;
use TranslateRocket\Exclusions;
use TranslateRocket\Languages;
use TranslateRocket\NoTranslate;
use TranslateRocket\Plugin;
use TranslateRocket\Suggestions;

defined( 'ABSPATH' ) || exit;

/**
 * The visitor's side.
 */
final class SuggestButton {

	const HANDLE = 'trrocket-suggest';
	const FIELD  = 'trr_suggest';
	const WORDS  = 'trrocket_suggest_words';

	/** Sentences of one page the script can ask about. */
	const MAX_NUMBERS = 800;

	/** Seconds between the choice of the sentence and the sending: a person needs at least these. */
	const MIN_SECONDS = 3;

	/** Seconds after which the sentence must be chosen again. */
	const MAX_SECONDS = 7200;

	/**
	 * The button in each language, ready without waiting for a language pack, like the words of the search box.
	 */
	const LABEL = array(
		'en' => 'Suggest a better translation', 'it' => 'Suggerisci una traduzione migliore', 'es' => 'Sugerir una traducción mejor', 'fr' => 'Suggérer une meilleure traduction',
		'de' => 'Bessere Übersetzung vorschlagen', 'pt' => 'Sugerir uma tradução melhor', 'pt-br' => 'Sugerir uma tradução melhor', 'nl' => 'Betere vertaling voorstellen',
		'ru' => 'Предложить лучший перевод', 'pl' => 'Zaproponuj lepsze tłumaczenie', 'sv' => 'Föreslå en bättre översättning', 'da' => 'Foreslå en bedre oversættelse',
		'fi' => 'Ehdota parempaa käännöstä', 'no' => 'Foreslå en bedre oversettelse', 'cs' => 'Navrhnout lepší překlad', 'el' => 'Προτείνετε καλύτερη μετάφραση',
		'tr' => 'Daha iyi bir çeviri öner', 'ar' => 'اقترح ترجمة أفضل', 'he' => 'הצעת תרגום טוב יותר', 'hi' => 'बेहतर अनुवाद सुझाएँ', 'ja' => 'より良い翻訳を提案', 'ko' => '더 나은 번역 제안',
		'zh' => '建议更好的翻译', 'zh-tw' => '建議更好的翻譯', 'uk' => 'Запропонувати кращий переклад', 'ro' => 'Sugerează o traducere mai bună', 'hu' => 'Jobb fordítás javaslata',
		'bg' => 'Предложете по-добър превод', 'hr' => 'Predloži bolji prijevod', 'sk' => 'Navrhnúť lepší preklad', 'sl' => 'Predlagaj boljši prevod', 'th' => 'แนะนำคำแปลที่ดีกว่า',
		'vi' => 'Đề xuất bản dịch tốt hơn', 'id' => 'Sarankan terjemahan yang lebih baik', 'fa' => 'پیشنهاد ترجمهٔ بهتر', 'ca' => 'Suggereix una traducció millor',
	);

	/**
	 * Hook into WordPress. Off, this is one option already in memory.
	 */
	public function boot(): void {
		if ( ! Suggestions::settings()['on'] ) {
			return;
		}
		if ( isset( $_POST[ self::FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- visitors of cached pages have no nonce: see answer().
			// Last: whatever sends this visitor away from the page (a membership, a coming soon, a redirect) goes first.
			add_action( 'template_redirect', array( $this, 'answer' ), 9999 );
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 30 );
	}

	/**
	 * The languages this page can be read in with the button: its own, or, where the language is changed on the page
	 * without changing address, the ones the visitor can choose.
	 *
	 * @return string[]
	 */
	private function languages(): array {
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		$on     = array_values( array_intersect( Suggestions::languages(), $router->public_languages() ) );
		if ( ! $router->is_default( $lang ) ) {
			return in_array( $lang, $on, true ) ? array( $lang ) : array();
		}
		return 'off' !== InPlace::mode() && InPlace::covers( $router->current_clean_path() ) ? $on : array();
	}

	/**
	 * A public page of the site, the same for everyone. Never the pages about one person.
	 */
	private function wanted(): bool {
		if ( is_admin() || is_feed() || is_robots() || is_embed() || is_trackback() || is_404() || is_search() || is_preview() || is_customize_preview()
			|| BuilderMode::active() || BuilderMode::template_view() || VisualEditor::is_editing() || Preview::hidden() || CopyServer::is_serving_copy() ) {
			return false;
		}
		foreach ( array( 'is_cart', 'is_checkout', 'is_account_page', 'is_wc_endpoint_url', 'edd_is_checkout', 'edd_is_success_page', 'edd_is_purchase_history_page', 'bp_is_user' ) as $fn ) {
			if ( function_exists( $fn ) && $fn() ) {
				return false;
			}
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
				return false;
			}
			foreach ( $this->languages() as $lang ) {
				if ( Exclusions::is_excluded( (int) $post->ID, $lang ) ) {
					return false;
				}
			}
		}
		$path = Plugin::instance()->router()->current_clean_path();
		return ! NoTranslate::path_excluded( $path ) && ! NoTranslate::path_matches( $path, Suggestions::settings()['exclude'] );
	}

	/**
	 * Does this page have the button?
	 */
	private function here(): bool {
		/**
		 * Whether visitors can suggest a translation on this page.
		 *
		 * @param bool $on True on the public pages of the languages chosen by the owner.
		 */
		return $this->languages() && apply_filters( 'trrocket_suggest_page', $this->wanted() );
	}

	/**
	 * The button and its script.
	 */
	public function assets(): void {
		if ( '' !== InPlace::view_language() || ! $this->here() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, TRROCKET_URL . 'assets/js/suggest-translation.js', array(), Plugin::asset_ver( 'assets/js/suggest-translation.js' ), true );
		add_action( 'wp_footer', array( $this, 'button' ), 5 ); // before the footer scripts are printed
	}

	/**
	 * Hidden until the script is there: without JavaScript there is no button that does nothing.
	 */
	public function button(): void {
		$router = Plugin::instance()->router();
		$plain  = $router->is_default( $router->current_language() );
		$langs  = array();
		foreach ( $this->languages() as $l ) {
			$langs[ $l ] = array(
				'btn' => Explain::say( self::LABEL, $l, __( 'Suggest a better translation', 'translate-rocket' ) ),
				'dir' => Languages::is_rtl( $l ) ? 'rtl' : 'ltr',
			);
		}
		$cfg = array(
			'lang'  => $plain ? '' : (string) key( $langs ),
			'langs' => $langs,
			'side'  => Suggestions::settings()['side'],
			'css'   => TRROCKET_URL . 'assets/css/suggest-translation.css?ver=' . rawurlencode( Plugin::asset_ver( 'assets/css/suggest-translation.css' ) ),
			'view'  => InPlace::PARAM,
			'max'   => self::MAX_NUMBERS,
			'text'  => Suggestions::MAX_TEXT,
			'note'  => Suggestions::MAX_NOTE,
		);
		echo '<div id="trrocket-suggest" class="trrocket-suggest notranslate" translate="no" data-no-translation data-nosnippet data-cfg="' . esc_attr( (string) wp_json_encode( $cfg ) ) . '" hidden></div>' . "\n";
	}

	/* ------------------------------------------------------------------ the words of the panel */

	/**
	 * The words of the panel in a language. Read once from the catalogue and kept: opening a catalogue for a visitor's
	 * click would cost more than the rest of the answer.
	 *
	 * @param string $lang Language.
	 * @return array<string,string>
	 */
	public static function words( string $lang ): array {
		$file = '';
		$loc  = Languages::locale( $lang );
		foreach ( array( WP_LANG_DIR . '/plugins/translate-rocket-' . $loc . '.mo', TRROCKET_PATH . 'languages/translate-rocket-' . $loc . '.mo' ) as $f ) {
			if ( '' !== $loc && is_readable( $f ) ) {
				$file = $f;
				break;
			}
		}
		$sig = TRROCKET_VERSION . '|' . Plugin::asset_ver( 'src/Frontend/SuggestButton.php' ) . '|' . ( '' !== $file ? $file . filemtime( $file ) : '' );
		$all = get_option( self::WORDS );
		$all = is_array( $all ) ? $all : array();
		if ( isset( $all[ $lang ]['sig'] ) && $all[ $lang ]['sig'] === $sig ) {
			return $all[ $lang ]['words'];
		}
		$mo = null;
		if ( '' !== $file ) {
			require_once ABSPATH . WPINC . '/pomo/mo.php';
			$mo = new \MO();
			$mo = $mo->import_from_file( $file ) ? $mo : null;
		}
		$words = self::english();
		foreach ( $words as $k => $w ) {
			$words[ $k ] = $mo ? (string) $mo->translate( $w ) : $w;
		}
		$words['title'] = Explain::say( self::LABEL, $lang, $words['title'] );
		$all[ $lang ]   = array(
			'sig'   => $sig,
			'words' => $words,
		);
		update_option( self::WORDS, $all, false );
		return $words;
	}

	/**
	 * The words, in English: the page may be running in any language, and the catalogue to use is the one of words().
	 *
	 * @return array<string,string>
	 */
	private static function english(): array {
		$same = static function ( $translated, $text, $domain ) {
			return 'translate-rocket' === $domain ? $text : $translated;
		};
		add_filter( 'gettext', $same, PHP_INT_MAX, 3 );
		$words = array(
			'title'     => __( 'Suggest a better translation', 'translate-rocket' ),
			'close'     => __( 'Close', 'translate-rocket' ),
			'pick'      => __( 'Choose on the page the sentence you would improve.', 'translate-rocket' ),
			'prev'      => __( 'Previous sentence', 'translate-rocket' ),
			'next'      => __( 'Next sentence', 'translate-rocket' ),
			'choose'    => __( 'Choose this sentence', 'translate-rocket' ),
			'none'      => __( 'On this page there is no sentence you can improve here.', 'translate-rocket' ),
			'not'       => __( 'You cannot suggest anything for this text. Choose one of the marked sentences.', 'translate-rocket' ),
			'original'  => __( 'Original text', 'translate-rocket' ),
			'now'       => __( 'Translation now', 'translate-rocket' ),
			'missing'   => __( 'Not translated yet', 'translate-rocket' ),
			'mine'      => __( 'Your translation', 'translate-rocket' ),
			'marks'     => __( 'Keep the numbers in brackets, like [1]: they hold the place of a link or of a formatted word. You can move them.', 'translate-rocket' ),
			'note'      => __( 'A note for the site (optional)', 'translate-rocket' ),
			'privacy'   => __( 'Please do not write personal data. You are not asked who you are, and nothing about you is kept with the suggestion.', 'translate-rocket' ),
			'send'      => __( 'Send the suggestion', 'translate-rocket' ),
			'back'      => __( 'Another sentence', 'translate-rocket' ),
			'thanks'    => __( 'Thank you! Whoever runs this site will read your suggestion. The page stays as it is until they approve it.', 'translate-rocket' ),
			'e_empty'   => __( 'Write your translation first.', 'translate-rocket' ),
			'e_long'    => __( 'This is much longer than the original. Please shorten it.', 'translate-rocket' ),
			'e_code'    => __( 'Only plain text, please: no HTML, no code.', 'translate-rocket' ),
			'e_link'    => __( 'Please do not add links or e-mail addresses.', 'translate-rocket' ),
			'e_marks'   => __( 'A number in brackets is missing or repeated. Each one must be there exactly as in the original, like [1]…[/1].', 'translate-rocket' ),
			/* translators: %s and {name} are examples to be left as they are. */
			'e_holders' => __( 'Keep the parts like %s or {name} exactly as they are in the original: the site fills them in.', 'translate-rocket' ),
			'e_same'    => __( 'This is the same as the translation now. Write what you would change.', 'translate-rocket' ),
			'e_note'    => __( 'The note is too long.', 'translate-rocket' ),
			'e_fast'    => __( 'That was very quick. Wait a few seconds and send it again.', 'translate-rocket' ),
			'e_old'     => __( 'This sentence has changed, or the page has been open for a long time. Choose the sentence again.', 'translate-rocket' ),
			'e_many'    => __( 'You have sent many suggestions, thank you. Please go on a little later.', 'translate-rocket' ),
			'e_full'    => __( 'The site has many suggestions to read for now. Please try again another day.', 'translate-rocket' ),
			'e_error'   => __( 'It did not work. Please try again.', 'translate-rocket' ),
		);
		remove_filter( 'gettext', $same, PHP_INT_MAX );
		return $words;
	}

	/* ------------------------------------------------------------------ the answers */

	/**
	 * open: which of the sentences the script sees can be improved. find: one sentence, original and translation.
	 * send: the proposal. No nonce: the page may come from a cache, and there is no session to protect. What a nonce would
	 * give (nobody sends from another site) comes from the signature: it is only given to a script that can read our answer.
	 */
	public function answer(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the name every cache plugin reads
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		if ( $router->is_default( $lang ) || ! $this->here() ) {
			self::say( array( 'error' => 'none' ), 403 );
		}
		$page = $router->current_page_key();
		switch ( self::post( 'suggest' ) ) {
			case 'open':
				$this->open( $page, $lang );
				break;
			case 'find':
				$this->find( $page, $lang );
				break;
			case 'send':
				$this->send( $page, $lang );
				break;
		}
		self::say( array( 'error' => 'e_error' ), 400 );
	}

	/**
	 * One value of the request.
	 */
	private static function post( string $k ): string {
		$k = 'trr_' . $k; // no plugin nor WordPress itself takes our fields for its own
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- see answer(); each value is checked where it is used.
		return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : '';
	}

	/**
	 * Answer and stop. No «<» as it is: the page's own buffers must never take this for a page to translate.
	 *
	 * @param array<string,mixed> $what Answer.
	 * @param int                 $code HTTP status.
	 */
	private static function say( array $what, int $code = 200 ): void {
		status_header( $code );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode( $what, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE );
		exit;
	}

	/**
	 * The panel opens.
	 */
	private function open( string $page, string $lang ): void {
		$words = self::words( $lang );
		if ( Suggestions::limited( 'open', 40, 600 ) ) {
			self::say(
				array(
					'error' => 'e_many',
					'words' => $words,
				),
				429
			);
		}
		$ask = array_slice( array_filter( explode( ',', self::post( 'numbers' ) ), 'ctype_xdigit' ), 0, self::MAX_NUMBERS );
		$ask = array_flip( $ask );
		$yes = array();
		if ( $ask ) {
			foreach ( Suggestions::of_page( $page, $lang ) as $key => $r ) {
				$n = Suggestions::number( (string) $key );
				if ( isset( $ask[ $n ] ) ) {
					$yes[ $n ] = true;
				}
			}
		}
		self::say(
			array(
				'ok'    => array_map( 'strval', array_keys( $yes ) ),
				'words' => $words,
			)
		);
	}

	/**
	 * A sentence was chosen. The text the visitor reads is the key.
	 */
	private function find( string $page, string $lang ): void {
		if ( Suggestions::limited( 'find', 120, 600 ) ) {
			self::say( array( 'error' => 'e_many' ), 429 );
		}
		$text = self::post( 'text' );
		$r    = strlen( $text ) <= 5 * Suggestions::MAX_TEXT && preg_match( '//u', $text ) ? ( Suggestions::of_page( $page, $lang )[ Suggestions::key( $text ) ] ?? null ) : null;
		if ( ! $r ) {
			self::say( array( 'error' => 'not' ), 404 );
		}
		$def = Plugin::instance()->router()->default_language();
		$t   = time();
		self::say(
			array(
				'original' => Suggestions::to_visitor( (string) $r->original ),
				'now'      => Suggestions::to_visitor( (string) $r->now ),
				'marks'    => InlineText::has_parts( (string) $r->original ),
				'from'     => array( $def, Languages::is_rtl( $def ) ? 'rtl' : 'ltr' ),
				'id'       => (int) $r->string_id,
				'time'     => $t,
				'sign'     => Suggestions::sign( array( (int) $r->string_id, $t, $lang, $page, sha1( (string) $r->now ) ) ),
			)
		);
	}

	/**
	 * The proposal arrives.
	 */
	private function send( string $page, string $lang ): void {
		// Filled only by a robot. It gets the usual thanks, and nothing is kept.
		if ( '' !== self::post( 'website' ) ) {
			self::say( array( 'thanks' => true ) );
		}
		$id   = (int) self::post( 'id' );
		$t    = (int) self::post( 'time' );
		$mine = null;
		foreach ( Suggestions::of_page( $page, $lang ) as $r ) {
			if ( $id > 0 && (int) $r->string_id === $id ) {
				$mine = $r;
				break;
			}
		}
		// The same answer for a false signature, a sentence of another page and one that changed meanwhile.
		if ( ! $mine || ! hash_equals( Suggestions::sign( array( $id, $t, $lang, $page, sha1( (string) $mine->now ) ) ), self::post( 'sign' ) ) || time() - $t > self::MAX_SECONDS ) {
			self::say( array( 'error' => 'e_old' ), 409 );
		}
		if ( time() - $t < self::MIN_SECONDS ) {
			self::say( array( 'error' => 'e_fast' ), 425 );
		}
		list( $text, $why ) = Suggestions::check( (string) $mine->original, (string) $mine->now, self::post( 'text' ) );
		if ( '' !== $why ) {
			self::say(
				array(
					'error' => 'e_' . $why,
					'field' => 'text',
				),
				422
			);
		}
		list( $note, $why ) = Suggestions::check_note( self::post( 'note' ) );
		if ( '' !== $why ) {
			self::say(
				array(
					'error' => 'notelink' === $why ? 'e_link' : 'e_note',
					'field' => 'note',
				),
				422
			);
		}
		// Counted only now: a visitor who corrects a mistake is not punished for it.
		if ( Suggestions::limited( 'send', 6, 600 ) || Suggestions::limited( 'send', 30, DAY_IN_SECONDS ) ) {
			self::say( array( 'error' => 'e_many' ), 429 );
		}
		$why = Suggestions::add( $id, $lang, $text, (string) $mine->now, $note, $page );
		if ( '' !== $why ) {
			self::say( array( 'error' => 'e_' . $why ), 'full' === $why ? 429 : 500 );
		}
		self::say( array( 'thanks' => true ) );
	}
}
