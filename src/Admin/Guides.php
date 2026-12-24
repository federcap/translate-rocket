<?php
/**
 * The guide of every screen and every engine, one press away.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: «a web page for every function, with the link in the plugin, where it is explained well»).
 * The one list of addresses: a new screen adds its line here, and its page goes online with the release that brings it
 * (_ssh/collaudi/collaudo-guide-online.sh asks for each of them before a release). The site shows the guide in the
 * reader's language by itself. Nothing is sent: these are plain links.
 */
class Guides {

	const SITE = 'https://translaterocket.com/';

	/** Screen => page on the site. */
	const SCREENS = array(
		'translate-rocket'             => 'getting-started/',
		'translate-rocket-next'        => 'getting-started/',
		'translate-rocket-strings'     => 'features/translations/',
		'translate-rocket-auto'        => 'features/automatic-translation/',
		'translate-rocket-ai'          => 'api-keys/',
		'translate-rocket-switcher'    => 'features/language-switcher/',
		'translate-rocket-search'      => 'features/search-every-language/',
		'translate-rocket-chat'        => 'features/chat/',
		'translate-rocket-memory'      => 'features/memory-and-words/',
		'translate-rocket-import'      => 'migrate/',
		'translate-rocket-exclusions'  => 'features/exclusions/',
		'translate-rocket-copies'      => 'features/independent-copies/',
		'translate-rocket-diagnostics' => 'features/diagnostics/',
		'translate-rocket-help'        => 'support/',
		'translate-rocket-explanations' => 'features/word-explanations/',
		'translate-rocket-replace'     => 'features/find-and-replace/',
		'translate-rocket-countdown'   => 'features/countdown/',
		'translate-rocket-suggestions' => 'features/visitor-suggestions/',
		'translate-rocket-qr'          => 'features/qr-code/',
	);

	/** Engine => how to get its key, step by step. */
	const ENGINES = array(
		'groq'       => 'api-keys/groq-api-key/',
		'cloudflare' => 'api-keys/cloudflare-workers-ai-api-key/',
		'openrouter' => 'api-keys/openrouter-api-key/',
		'microsoft'  => 'api-keys/microsoft-translator-api-key/',
		'zai'        => 'api-keys/zai-api-key/',
		'ownai'      => 'api-keys/your-own-ai-server/',
		'deepl'      => 'api-keys/deepl-api-key/',
		'google'     => 'api-keys/google-translate-api-key/',
		'openai'     => 'api-keys/openai-api-key/',
		'gemini'     => 'api-keys/gemini-api-key/',
		'anthropic'  => 'api-keys/claude-api-key/',
	);

	/** The address of a screen's guide, or ''. Another plugin's screen can add its own. */
	public static function url( string $screen ): string {
		$u = isset( self::SCREENS[ $screen ] ) ? self::SITE . self::SCREENS[ $screen ] : '';
		/**
		 * The guide a TranslateRocket screen links to.
		 *
		 * @param string $u      Address, '' for none.
		 * @param string $screen Page slug of the screen.
		 */
		return (string) apply_filters( 'trrocket_guide_url', $u, $screen );
	}

	/**
	 * What a screen or a function is called in a request: the short word in ?about=, and the words we read. A new
	 * function adds its line, so its reports arrive already sorted. English on purpose: support reads it.
	 */
	const ABOUT = array(
		'start'       => 'Languages and first setup',
		'next'        => 'Next steps',
		'strings'     => 'Translations',
		'auto'        => 'Automatic translation',
		'ai'          => 'AI engines and keys',
		'switcher'    => 'Language switcher',
		'search'      => 'Search box',
		'chat'        => 'Chat with visitors',
		'memory'      => 'Translation memory',
		'import'      => 'Import',
		'exclusions'  => 'Exclusions, words and glossary',
		'copies'      => 'Independent copies',
		'diagnostics' => 'Diagnostics',
		'help'        => 'Help',
		'explanations' => 'Word explanations',
		'replace'     => 'Find and replace',
		'publish'     => 'Publish when translated',
		'countdown'   => 'Countdown',
		'suggestions' => 'Visitor suggestions',
		'qr'          => 'QR code of the page',
	);

	/** Where «Report a problem» goes from a screen: the request form, which already knows the screen. */
	public static function report_url( string $about ): string {
		return add_query_arg( array( 'page' => 'translate-rocket-diagnostics', 'about' => $about ), admin_url( 'admin.php' ) ) . '#trr-ticket';
	}

	/** The subject already written when the person comes from «Report a problem», or ''. */
	public static function subject(): string {
		$a = isset( $_GET['about'] ) ? sanitize_key( wp_unslash( $_GET['about'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- picks a line of a fixed list
		/**
		 * Words for the subject of a request, by the short name in ?about=.
		 *
		 * @param array<string,string> $about Short name => words, in English.
		 */
		$list = (array) apply_filters( 'trrocket_report_about', self::ABOUT );
		return isset( $list[ $a ] ) ? '[' . $list[ $a ] . '] ' : '';
	}

	/** «Guide» and «Report a problem», under the menu of every screen. */
	public static function link( string $screen ): void {
		$u     = self::url( $screen );
		$about = 'translate-rocket' === $screen ? 'start' : str_replace( 'translate-rocket-', '', $screen );
		echo '<p class="trr-guida">';
		if ( isset( self::ABOUT[ $about ] ) ) {
			echo '<a class="trr-segnala" href="' . esc_url( self::report_url( $about ) ) . '"><span class="dashicons dashicons-flag" aria-hidden="true"></span> ' . esc_html__( 'Report a problem', 'translate-rocket' ) . '</a>';
		}
		if ( '' !== $u ) {
			echo '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span> ' . esc_html__( 'Guide to this screen, with pictures', 'translate-rocket' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'translate-rocket' ) . '</span></a>';
		}
		echo '</p>';
	}

	/** The key guide on the card of an engine. */
	public static function engine( string $id ): void {
		if ( isset( self::ENGINES[ $id ] ) ) {
			echo '<p class="description trr-guida-motore"><a href="' . esc_url( self::SITE . self::ENGINES[ $id ] ) . '" target="_blank" rel="noopener">' . esc_html( 'ownai' === $id ? __( 'How to set it up, step by step', 'translate-rocket' ) : __( 'How to get this key, step by step', 'translate-rocket' ) ) . '</a></p>';
		}
	}
}
