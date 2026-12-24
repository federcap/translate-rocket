<?php
/**
 * Translating with the translator built into the administrator's browser.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Languages;
use TranslateRocket\Strings;
use TranslateRocket\Translator;

defined( 'ABSPATH' ) || exit;

/**
 * Chrome and Edge ship a translator that runs on the device itself, exposed to
 * pages as the standard Translator API. This class lets the bulk screen drive
 * it: the browser does the translating, PHP only hands out the strings that are
 * still missing and stores what comes back.
 *
 * Why this exists: until now the plugin could not translate anything at all
 * until the site owner had gone off to a third party, created an account and
 * pasted an API key back. That is where most people stopped. This removes the
 * step entirely — install, pick languages, translate — at no cost, with the
 * text never leaving the computer.
 *
 * It does not replace the API providers. It is desktop-only, it is slower
 * because it translates one phrase at a time, and its quality sits below DeepL
 * and the AI models. It is the way in, not the way up.
 */
class BrowserEngine {

	/**
	 * How many texts one round trip hands to the browser. Small enough that a
	 * run shows progress and can be stopped, big enough not to chat.
	 */
	const BATCH = 60;

	/**
	 * 1.8.24: the translator built into Chrome saved something just now (engine, language, when): the «Automatic»
	 * page shows it live, for 90 seconds.
	 */
	const NOW = 'trrocket_now_browser';

	/**
	 * Wire up the two endpoints the browser talks to.
	 */
	public function register(): void {
		add_action( 'wp_ajax_trrocket_browser_pending', array( $this, 'ajax_pending' ) );
		add_action( 'wp_ajax_trrocket_browser_store', array( $this, 'ajax_store' ) );
		add_action( 'wp_ajax_trrocket_browser_beat', array( $this, 'ajax_beat' ) ); // 7/11/2026: «Stop» from another tab, within 10 sentences
	}

	/**
	 * A light heartbeat every few sentences: a «Stop» pressed anywhere reaches this run within seconds,
	 * not at the end of its batch of 60 (tried on the bench: up to 30 s).
	 */
	public function ajax_beat(): void {
		$this->guard();
		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked it.
		$tab  = \TranslateRocket\RunGuard::tab_from_request();
		if ( '' === $tab || '' === $lang ) {
			wp_send_json_success( array( 'stopped' => 0 ) );
		}
		wp_send_json_success( array( 'stopped' => \TranslateRocket\RunGuard::beat( $tab, 'browser', $lang ) ? 0 : 1 ) );
	}

	/**
	 * Both endpoints are administrator-only and nonce-checked. Dies on failure.
	 */
	private function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'translate-rocket' ) ), 403 );
		}
		check_ajax_referer( 'trrocket_browser', 'nonce' );
	}

	/**
	 * Hand the browser the next batch of strings that still need translating.
	 */
	public function ajax_pending(): void {
		$this->guard();

		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		if ( '' === $lang ) {
			wp_send_json_error( array( 'message' => __( 'No language given.', 'translate-rocket' ) ), 400 );
		}

		// One page's editor sends its hash: only that page's strings (6/10/2026).
		$loc     = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';
		// 7/11/2026: same rules as the server steps — no second run from another tab, and «Stop» ends this one
		// (Labs' background worker sends no tab: after «Stop» it rests ten minutes).
		$tab   = \TranslateRocket\RunGuard::tab_from_request();
		$altra = '' !== $tab && ! empty( $_POST['first'] ) ? \TranslateRocket\RunGuard::other( $tab ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked it.
		if ( null !== $altra ) {
			wp_send_json_success( array( 'items' => array(), 'reused' => 0, 'missing' => 0, 'already' => Admin::already_msg( $altra ) ) );
		}
		if ( ! \TranslateRocket\RunGuard::beat( $tab, 'browser', $lang, ! empty( $_POST['first'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked it.
			wp_send_json_success( array( 'items' => array(), 'reused' => 0, 'missing' => 0, 'stopped' => 1 ) );
		}
		$pending = Translator::pending_for_browser( $lang, $loc, self::BATCH );
		if ( empty( $pending['items'] ) ) {
			\TranslateRocket\RunGuard::done( $tab );
		}
		if ( '' === $loc ) {
			if ( empty( $pending['items'] ) ) {
				\TranslateRocket\Cache::bulk_done_if_waiting(); // the run is over: its last sentences show now
			} else {
				\TranslateRocket\Cache::bulk_mode(); // the translations reused and saved here are one step of the run too
			}
		}

		wp_send_json_success(
			array(
				'items'   => $pending['items'],
				'reused'  => (int) $pending['reused'],
				'missing' => '' !== $loc ? count( Strings::untranslated_for_page_language( $loc, $lang ) ) : Strings::untranslated_count( $lang, true ),
			)
		);
	}

	/**
	 * Take back what the browser translated and store it.
	 */
	public function ajax_store(): void {
		$this->guard();

		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		$raw  = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		if ( '' === $lang || ! is_string( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to store.', 'translate-rocket' ) ), 400 );
		}

		$items = json_decode( $raw, true );
		if ( ! is_array( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not read the translations.', 'translate-rocket' ) ), 400 );
		}

		// Translations are content, not markup: strip tags but keep the text as
		// typed. Translator::store_browser() then checks every id against the
		// text it claims to belong to before writing anything.
		$clean = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$clean[] = array(
				'text'        => (string) ( $item['text'] ?? '' ),
				// Keeps the <1>…</1> marks: plain sanitizing stripped them, and every sentence with a link was refused (6/10/2026).
				'translation' => \TranslateRocket\Frontend\InlineText::sanitize( (string) ( $item['translation'] ?? '' ) ),
				'ids'         => array_map( 'intval', (array) ( $item['ids'] ?? array() ) ),
			);
		}

		$res = Translator::store_browser( $lang, $clean );
		if ( ! empty( $res['saved'] ) ) {
			update_option( self::NOW, array( 'lang' => $lang, 't' => time() ), false );
		}
		// One page (the visual editor sends its hash): it shows at once. The whole site, 60 sentences at a time for
		// hours: the site's caches are emptied at most every ten minutes, and at once when nothing is left (see
		// Cache::bulk_step(), 2/11/2026).
		$loc     = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';
		$missing = Strings::untranslated_count( $lang, true );
		if ( '' !== $loc ) {
			\TranslateRocket\Cache::flush_later(); // once at the end of the request (the saves booked it already)
		} elseif ( $missing > 0 ) {
			\TranslateRocket\Cache::bulk_step();
		} else {
			\TranslateRocket\Cache::bulk_done();
		}

		wp_send_json_success(
			array(
				'saved'   => (int) $res['saved'],
				'skipped' => (int) $res['skipped'],
				'missing' => $missing,
			)
		);
	}

	/**
	 * Our language codes as the Translator API wants them (BCP 47).
	 *
	 * Ours are already close — "it", "pt-br", "zh-tw" — but the region wants
	 * upper case, and Chinese is asked for by script rather than by region.
	 *
	 * @param string $code Plugin language code.
	 */
	public static function bcp47( string $code ): string {
		$code = strtolower( trim( $code ) );
		$special = array(
			'zh'    => 'zh-Hans',
			'zh-cn' => 'zh-Hans',
			'zh-tw' => 'zh-Hant',
			'zh-hk' => 'zh-Hant',
		);
		if ( isset( $special[ $code ] ) ) {
			return $special[ $code ];
		}
		$parts = explode( '-', $code );
		if ( isset( $parts[1] ) ) {
			return $parts[0] . '-' . strtoupper( $parts[1] );
		}
		return $parts[0];
	}

	/**
	 * What the browser's own translator needs, said wherever it turns out not to work:
	 * "no translator" alone left people on Windows Server or an http copy of their site guessing.
	 */
	private static function needs(): string {
		return __( 'Chrome and Edge translate on the device only on a computer that can run their built-in model: Windows 10 or 11, macOS 13 or later, Linux or ChromeOS (not Windows Server), 16 GB of RAM with 4 CPU cores or a graphics card with more than 4 GB, and 22 GB of free disk space. Edge needs version 148 or later, and the admin must be on https or localhost.', 'translate-rocket' );
	}

	/**
	 * The button and its progress area, for the bulk screen.
	 *
	 * Printed for everyone; the script hides it again when the browser turns out
	 * not to have a translator, because that is the only place the answer is
	 * known. Feature detection belongs in the browser, not in a user-agent
	 * guess on the server.
	 *
	 * @param string $lang       Target language code.
	 * @param string $source     Source language code.
	 * @param int    $missing    Strings still missing.
	 * @param bool   $no_api_key Whether the site has no provider configured.
	 * @param string $loc        One page only (its hash), or '' for the whole language.
	 */
	public static function render_panel( string $lang, string $source, int $missing, bool $no_api_key, string $loc = '' ): void {
		// 14/10/2026 (visual check on the showcase site): with nothing missing, a whole panel with a greyed-out
		// «Translate 0 missing in this browser» only pushed the list down. Nothing to translate, no panel.
		if ( $missing <= 0 ) {
			return;
		}
		// 6/10/2026: drawn visible. It used to start hidden and be shown by the script in every case
		// (only its content changes: Chrome's translator, the copy-and-paste round trip, the phone note);
		// shown after the first paint, it pushed the table below down by its whole height.
		?>
		<div id="trr-browser-engine" style="margin:10px 0;padding:14px 16px;border:1px solid #dcdcde;border-left:4px solid #2271b1;background:#fff">
			<p style="margin:0 0 6px;font-weight:600">
				<span aria-hidden="true">🌐</span> <span id="trr-browser-title"><?php esc_html_e( 'Translate with your browser — no API key', 'translate-rocket' ); ?></span>
				<span id="trr-browser-title-alt" hidden><?php esc_html_e( 'Translate without an API key', 'translate-rocket' ); ?></span>
			</p>
			<?php // 7/11/2026 (Federico): a short list with bold words and small icons instead of one long paragraph. ?>
			<ul class="trr-br-points" id="trr-browser-intro">
				<li><span aria-hidden="true">💻</span> <strong><?php esc_html_e( 'Chrome and Edge on a computer', 'translate-rocket' ); ?></strong> <?php esc_html_e( 'translate on the device itself, one sentence at a time', 'translate-rocket' ); ?></li>
				<li><span aria-hidden="true">🎁</span> <strong><?php esc_html_e( 'Free', 'translate-rocket' ); ?></strong> — <?php esc_html_e( 'no account, no key', 'translate-rocket' ); ?></li>
				<li><span aria-hidden="true">🔒</span> <strong><?php esc_html_e( 'Private', 'translate-rocket' ); ?></strong> — <?php esc_html_e( 'the text never leaves this computer', 'translate-rocket' ); ?></li>
				<li><span aria-hidden="true">⚡</span> <strong><?php esc_html_e( 'The quickest way', 'translate-rocket' ); ?></strong> <?php esc_html_e( 'to have your site translated today', 'translate-rocket' ); ?></li>
				<li><span aria-hidden="true">📊</span> <?php esc_html_e( 'Quality:', 'translate-rocket' ); ?> <strong><?php esc_html_e( 'Good', 'translate-rocket' ); ?></strong> — <?php esc_html_e( 'below DeepL and the AI models', 'translate-rocket' ); ?></li>
			</ul>
			<p style="margin:0 0 8px" id="trr-browser-actions" class="trr-br-actions">
				<button type="button" class="button button-primary" id="trr-browser-go" <?php disabled( 0 === $missing ); ?>>
					<?php
					printf(
						/* translators: %d: number of missing strings. */
						esc_html__( 'Translate %d missing in this browser', 'translate-rocket' ),
						(int) $missing
					);
					?>
				</button>
				<?php // Not the hidden attribute: WordPress gives .button display:inline-block, and an author display rule beats the browser's [hidden]. ?>
				<?php // 7/11/2026 (Federico): Pause next to Stop, both clearly visible and centred. ?>
				<button type="button" class="button trr-br-pause" id="trr-browser-pause" style="display:none">⏸ <?php esc_html_e( 'Pause', 'translate-rocket' ); ?></button>
				<button type="button" class="button trr-br-stop" id="trr-browser-stop" style="display:none">⏹ <?php esc_html_e( 'Stop', 'translate-rocket' ); ?></button>
			</p>
			<p id="trr-browser-status" class="trr-br-status" style="margin:0;min-height:1.4em" aria-live="polite"></p>
			<div id="trr-browser-fallback" hidden>
				<p class="description" style="margin:0 0 10px" id="trr-browser-needs"><?php echo esc_html( self::needs() ); ?></p>
				<p class="description" style="margin:0 0 10px">
					<?php esc_html_e( 'Your browser has no translator of its own — Chrome and Edge on a computer do. You can still work without a key: copy the missing strings out, run them through any translator you like, and paste the result back.', 'translate-rocket' ); ?>
				</p>
				<p style="margin:0">
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'translate-rocket-import', 'lang' => $lang ), admin_url( 'admin.php' ) ) ); ?>#trr-external-ai">
						<?php esc_html_e( 'Open the copy &amp; paste tool', 'translate-rocket' ); ?>
					</a>
				</p>
			</div>
			<?php if ( $no_api_key ) : ?>
				<p class="description trr-br-later" style="margin:8px 0 0">
					<span aria-hidden="true">➕</span> <strong><?php esc_html_e( 'Better quality later?', 'translate-rocket' ); ?></strong>
					<?php esc_html_e( 'You can add an API provider later for better quality — what you translate here is kept and never translated again.', 'translate-rocket' ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php

		wp_enqueue_script(
			'trrocket-browser-engine',
			TRROCKET_URL . 'assets/js/browser-engine.js',
			array(),
			\TranslateRocket\Plugin::asset_ver( 'assets/js/browser-engine.js' ),
			true
		);
		wp_localize_script(
			'trrocket-browser-engine',
			'TRRocketBrowser',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'trrocket_browser' ),
				'lang'   => $lang,
				'loc'    => $loc,
				'source' => self::bcp47( $source ),
				'target' => self::bcp47( $lang ),
				'label'  => Languages::label( $lang ),
				'i18n'   => array(
					/* translators: %s: language name. */
					'unsupported' => sprintf( __( 'Your browser has no built-in translator for %s.', 'translate-rocket' ), Languages::label( $lang ) ),
					'insecure'    => __( 'The translator built into Chrome and Edge only works over a secure connection. Your admin is on plain http, so it cannot be used here.', 'translate-rocket' ),
					// Sul telefono il pulsante resta VISIBILE ma spento: se sparisce, chi
					// amministra dal telefono non sa nemmeno che la funzione esiste.
					'phone'       => __( 'Translating in the browser needs Chrome or Edge on a computer: on phones and tablets the built-in translator does not exist. Open this page on a computer, or use the copy-and-paste route below, which works here too.', 'translate-rocket' ),
					'downloading' => __( 'Downloading the language model — this happens once…', 'translate-rocket' ),
					'preparing'   => __( 'Preparing…', 'translate-rocket' ),
					/* translators: 1: strings done, 2: strings total. */
					'progress'    => __( 'Translating %1$d of %2$d…', 'translate-rocket' ),
					/* translators: %d: number of strings translated. */
					'done'        => __( 'Done — %d strings translated in this browser.', 'translate-rocket' ),
					'nothing'     => __( 'Nothing left to translate in this language.', 'translate-rocket' ),
					'stopped'     => __( 'Stopped.', 'translate-rocket' ),
					'pause'       => __( 'Pause', 'translate-rocket' ),
					'resume'      => __( 'Resume', 'translate-rocket' ),
					'paused'      => __( 'Paused. Press «Resume» to go on from here.', 'translate-rocket' ),
					'failed'      => __( 'The browser translator stopped with an error.', 'translate-rocket' ),
					'needs'       => self::needs(),
					'reload'      => __( 'Reload the page to see the new totals.', 'translate-rocket' ),
					'refreshing'  => __( 'Updating the totals…', 'translate-rocket' ),
					// 1.8.14: when the browser's translator does not start, the next free way.
					'stuck'       => __( 'Your browser has not started downloading its translator. You can keep waiting, or use a free Groq key: it works in any browser and takes 2 minutes.', 'translate-rocket' ),
					'failedTry'   => __( 'A free Groq key works in any browser and takes 2 minutes.', 'translate-rocket' ),
					'tryGroq'     => __( 'Set up a free Groq key', 'translate-rocket' ),
				),
				'aiUrl'  => admin_url( 'admin.php?page=translate-rocket-ai' ),
				// Whoever already has an AI engine set up has the alternative in the menu: no suggestion for them.
				'hasAi'  => ! empty( \TranslateRocket\Providers\Registry::ordered() ),
			)
		);
	}
}
