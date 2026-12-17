<?php
/**
 * «Translate my site»: one button, the plugin chooses everything else (Simple view).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Languages;
use TranslateRocket\Settings;
use TranslateRocket\Providers\MyMemoryProvider;
use TranslateRocket\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * 5/11/2026 (Federico: «the user arrives, makes one click and translates, stop»; 39 deactivations, most of them after
 * a few minutes with 0 sentences translated: «too many choices, keys, where to start»).
 *
 * One button does, in a row: reads every page of the site (the scan), picks the engine by itself — the owner's key if
 * there is one, else the translator built into Chrome/Edge for the languages it has, else MyMemory (official, free) —
 * translates every language, and puts the languages online. Nothing to choose: the engine menu, the keys, the switches
 * stay under Advanced.
 */
class OneClick {

	const NONCE = 'trrocket_oneclick';

	/**
	 * 1.8.63 (28/11/2026, a deactivation «translations not good enough»: a shop of 88,695 sentences in 4 languages, the
	 * browser's translator only, 5% done after 10 hours): how far the reading of the pages got — array( i, total, done ).
	 * «Stop» promised «continue from where it stopped» and the next click read the 2,023 pages again from the first.
	 */
	const READ = 'trrocket_oneclick_read';

	/** A site this size (pages) is told before the click how long the browser alone takes. Filter: trrocket_big_site_pages. */
	const BIG = 300;

	/** Sentences an hour with the browser's translator, roughly (one at a time; the 28/11 shop: ~2,000-2,700). */
	const BROWSER_PER_HOUR = 2500;

	public function register(): void {
		add_action( 'wp_ajax_trrocket_oneclick_done', array( $this, 'ajax_done' ) );
		add_action( 'wp_ajax_trrocket_oneclick_mm', array( $this, 'ajax_mm' ) );
		add_action( 'wp_ajax_trrocket_oneclick_read', array( $this, 'ajax_read' ) );
		add_action( 'wp_ajax_trrocket_oneclick_reach', array( $this, 'ajax_reach' ) );
		add_action( 'wp_ajax_trrocket_oneclick_report', array( $this, 'ajax_report' ) );
		add_action( 'wp_ajax_trrocket_oneclick_diag', array( $this, 'ajax_diag' ) );
		add_action( 'wp_ajax_trrocket_fresh_nonces', array( $this, 'ajax_fresh_nonces' ) );
	}

	/** The last run, in a few technical words (1.8.87). */
	const DIAG = 'trrocket_oneclick_diag';

	/**
	 * 17/12/2026 (uhpedrive.com, Labs request: «running for two days … HTTP 403 (translate_step)»): a run left open
	 * longer than WordPress keeps a page's security codes (12 to 24 hours) had every step refused. The page asks here
	 * for new ones and goes on. Only a logged-in administrator gets them, and another site cannot read the answer.
	 */
	public function ajax_fresh_nonces(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		nocache_headers();
		wp_send_json_success(
			array(
				'nonce'     => wp_create_nonce( self::NONCE ),
				'stepNonce' => wp_create_nonce( 'trrocket_auto_translate' ),
				'brNonce'   => wp_create_nonce( 'trrocket_browser' ),
			)
		);
	}

	/**
	 * 1.8.87 (12/12/2026, a deactivation «Other»: Chrome, 37 of 50 sentences in 11 minutes, not reproduced on the same
	 * theme): the end of a run keeps how it went — outcome, sentences still missing, per language the engine and the
	 * state of the browser's translator, sentences that came back empty or failed. No site text, no address. Kept on this
	 * site only; the deactivation box sends it with its other numbers when the owner presses Send.
	 */
	public function ajax_diag(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$get = static function ( string $k, int $max ): string {
			$v = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			return substr( (string) preg_replace( '/[^a-z0-9:,\/_-]/i', '', $v ), 0, $max );
		};
		update_option(
			self::DIAG,
			array(
				'outcome' => $get( 'outcome', 40 ),
				'missing' => (int) $get( 'missing', 9 ),
				'langs'   => $get( 'langs', 400 ),
				'empty'   => (int) $get( 'empty', 9 ),
				'fail'    => (int) $get( 'fail', 9 ),
				'when'    => time(),
			),
			false
		);
		wp_send_json_success();
	}

	/**
	 * The last run in one line, for the deactivation box: «done-some · missing 13 · de:browser/stuck40 · empty 2 · 25 min ago».
	 */
	public static function diag_line(): string {
		$d = get_option( self::DIAG );
		if ( ! is_array( $d ) || empty( $d['outcome'] ) ) {
			return 'no run';
		}
		return $d['outcome'] . ' · missing ' . (int) $d['missing'] . ' · ' . ( '' !== (string) $d['langs'] ? (string) $d['langs'] : '-' )
			. ' · empty ' . (int) $d['empty'] . ' · failed ' . (int) $d['fail']
			. ' · ' . (int) floor( max( 0, time() - (int) $d['when'] ) / MINUTE_IN_SECONDS ) . ' min ago';
	}

	/** Where a report of a failed run goes, only when the owner presses «Send» (1.8.74). */
	const REPORT = 'https://translaterocket.com/wp-json/translaterocket/v1/report';

	/**
	 * 1.8.74 (6/12/2026, Federico: «why do we wait for customers to deactivate before we find a solution?»): before the
	 * click, does this server reach the free engine? The fa_IR owner of 5/12 waited 6 minutes to learn that it did not.
	 * One small request, no text, kept 12 hours (Reach).
	 */
	public function ajax_reach(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$id = MyMemoryProvider::ID;
		$r  = \TranslateRocket\Providers\Reach::known( $id );
		if ( null === $r || ! empty( $_POST['fresh'] ) ) {
			$r = \TranslateRocket\Providers\Reach::check( $id );
		}
		$r = is_array( $r ) ? $r : array( 'state' => 'ok', 'detail' => '' );
		// 1.8.86 (12/12/2026, Safari users: the server reached MyMemory, but its free day for this server's address was
		// already used up, and the run found out only after the click): when the browser has no translator of its own,
		// one real word is translated before the click. The answer is kept 10 minutes, so reloading the page costs nothing.
		if ( 'ok' === (string) $r['state'] && ! empty( $_POST['try'] ) ) {
			$tried = get_transient( 'trrocket_mm_try' );
			if ( ! is_array( $tried ) ) {
				$s       = Settings::get();
				$source  = (string) ( $s['source_language'] ?? 'en' );
				$targets = self::targets();
				$target  = $targets ? (string) reset( $targets ) : ( 'en' === $source ? 'it' : 'en' );
				$res     = ( new MyMemoryProvider() )->translate( array( 'en' === $source ? 'Welcome' : 'OK' ), $source, $target );
				if ( $res->resting > 0 ) {
					$tried = array( 'state' => 'limit', 'detail' => (string) $res->error );
				} elseif ( ! $res->success ) {
					$tried = array( 'state' => 'net', 'detail' => (string) $res->error );
				} else {
					$tried = array( 'state' => 'ok', 'detail' => '' );
				}
				set_transient( 'trrocket_mm_try', $tried, 10 * MINUTE_IN_SECONDS );
			}
			if ( 'limit' === $tried['state'] ) {
				wp_send_json_success( array( 'ok' => false, 'state' => 'limit', 'detail' => 'MyMemory: ' . preg_replace( '/^MyMemory:\s*/', '', (string) $tried['detail'] ) ) );
			}
			if ( 'ok' !== $tried['state'] ) {
				$r = array( 'state' => 'net', 'detail' => preg_replace( '/^MyMemory:\s*/', '', (string) $tried['detail'] ) );
			}
		}
		wp_send_json_success(
			array(
				'ok'     => 'ok' === (string) $r['state'],
				'state'  => (string) $r['state'],
				'detail' => 'MyMemory: ' . ( '' !== (string) $r['detail'] ? (string) $r['detail'] : (string) $r['state'] ),
			)
		);
	}

	/**
	 * 1.8.74: the owner pressed «Send this error to the developer» under a run that failed. Sent once, only then, to
	 * translaterocket.com: what went wrong and the same plugin numbers as the deactivation box (no site address, no
	 * name, no e-mail, no page or translation content). Nothing is kept on the site.
	 */
	public function ajax_report(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! in_array( $kind, array( 'unreach', 'nothing', 'error', 'limit-first' ), true ) ) {
			wp_send_json_error( array(), 400 );
		}
		/**
		 * Whether a failed run may be reported to translaterocket.com when the owner presses «Send».
		 *
		 * @param bool $send Default true.
		 */
		if ( ! apply_filters( 'trrocket_report_send', true ) ) {
			wp_send_json_error( array( 'off' => 1 ) );
		}
		$detail = isset( $_POST['detail'] ) ? sanitize_text_field( wp_unslash( $_POST['detail'] ) ) : '';
		// the error text may carry this site's own address (a page that could not be read): never sent
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $host ) {
			$detail = str_ireplace( $host, '[site]', $detail );
		}
		$detail = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[e-mail]', $detail );
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$reach  = \TranslateRocket\Providers\Reach::known( MyMemoryProvider::ID );
		$r      = wp_remote_post(
			self::REPORT,
			array(
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'kind'    => $kind,
						'detail'  => mb_substr( (string) $detail, 0, 500 ),
						'reach'   => is_array( $reach ) ? (string) $reach['state'] : '',
						'context' => Farewell::context(),
						'browser' => Farewell::browser( $ua ),
					)
				),
			)
		);
		$ok = ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r );
		$ok ? wp_send_json_success() : wp_send_json_error( array() );
	}

	/**
	 * Is this a big site for the one-click run (pages read, home included)?
	 *
	 * @param int $pages Pages the run reads.
	 */
	public static function is_big( int $pages ): bool {
		return $pages >= (int) apply_filters( 'trrocket_big_site_pages', self::BIG );
	}

	/**
	 * Where the reading of the pages starts again: 'from' (a page index) and 'fresh' (the whole site was read in the
	 * last 24 hours, so the run goes straight to translating).
	 *
	 * @param int $total Pages the run reads now.
	 * @return array{from:int,fresh:bool}
	 */
	public static function read_state( int $total ): array {
		$r   = get_option( self::READ );
		$out = array(
			'from'  => 0,
			'fresh' => false,
		);
		if ( ! is_array( $r ) ) {
			return $out;
		}
		$done = (int) ( $r['done'] ?? 0 );
		if ( $done > 0 ) {
			// read to the end not long ago, and the site has not grown since: nothing to read again. 3/12/2026: only if
			// that reading found text — a reading that found none (pages blocked, or the texts deleted since) is done again.
			$out['fresh'] = ( time() - $done ) < DAY_IN_SECONDS && $total <= (int) ( $r['total'] ?? 0 ) && self::has_text();
			return $out;
		}
		$i = (int) ( $r['i'] ?? 0 );
		// pages go by ID (oldest first): a page added since only comes after, so the same index is still the place
		if ( $i > 0 && $i < $total ) {
			$out['from'] = $i;
		}
		return $out;
	}

	/**
	 * At least one sentence was collected from the pages.
	 */
	private static function has_text(): bool {
		global $wpdb;
		$t = \TranslateRocket\Database::strings_table();
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$t} LIMIT 1" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * How far the reading got (sent every few pages and at the end).
	 */
	public function ajax_read(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$i     = isset( $_POST['i'] ) ? absint( wp_unslash( $_POST['i'] ) ) : 0;
		$total = isset( $_POST['total'] ) ? absint( wp_unslash( $_POST['total'] ) ) : 0;
		$done  = ! empty( $_POST['done'] );
		update_option(
			self::READ,
			array(
				'i'     => $done ? $total : $i,
				'total' => $total,
				'done'  => $done ? time() : 0,
			),
			false
		);
		// 9/12/2026: the reading has just finished — the average length of a sentence is known now, and the run needs
		// it for its «at the free engine's pace» line (the page was printed before there was anything to measure).
		wp_send_json_success( $done ? array( 'avg' => \TranslateRocket\Estimate::avg_chars() ) : array() );
	}

	/**
	 * The languages to translate into (the site's own left out).
	 *
	 * @return string[]
	 */
	private static function targets(): array {
		$s   = Settings::get();
		$src = (string) ( $s['source_language'] ?? 'en' );
		return array_values( array_filter( array_map( 'strval', (array) ( $s['target_languages'] ?? array() ) ), static fn( $l ) => '' !== $l && $l !== $src ) );
	}

	/**
	 * The card. Called on the Languages screen in the Simple view, when there are languages to translate into.
	 */
	public static function render(): void {
		$targets = self::targets();
		if ( empty( $targets ) ) {
			return;
		}
		$s       = Settings::get();
		$source  = (string) ( $s['source_language'] ?? 'en' );
		$offline = array_map( 'strval', (array) ( $s['offline_languages'] ?? array() ) );
		$missing = 0;
		$langs   = array();
		foreach ( $targets as $l ) {
			$m        = \TranslateRocket\Strings::untranslated_count( $l, true );
			$missing += $m;
			$langs[]  = array(
				'code'    => $l,
				'label'   => Languages::label( $l ),
				'bcp'     => BrowserEngine::bcp47( $l ),
				'missing' => $m,
				'online'  => ! in_array( $l, $offline, true ),
				'home'    => \TranslateRocket\Coexistence::on() ? \TranslateRocket\Coexistence::preview_url( $l ) : \TranslateRocket\Plugin::instance()->router()->home_for_language( $l ),
			);
		}
		$names = implode( ', ', wp_list_pluck( $langs, 'label' ) );
		$scan  = Admin::scan_data();
		$pages = max( count( (array) $scan['urls'] ), 1 + (int) $scan['total'] );
		// 1.8.63 (28/11/2026): the big shop of the deactivation was promised «one click» and never told the browser alone
		// would take days. Said before the click now, with the faster way next to it.
		$hours = $missing > 0 ? (int) ceil( $missing / self::BROWSER_PER_HOUR ) : 0;
		$big   = empty( Registry::ordered() ) && self::is_big( $pages ) && ( 0 === $hours || $hours > 2 );
		// d1054 (26/11/2026): side by side nothing goes online. «Done! Your site is now in…» and /es/ (a 404, or the other
		// plugin's own page) made a working translation look like nothing had happened.
		$coex = \TranslateRocket\Coexistence::on() ? \TranslateRocket\Coexistence::active_names() : '';
		?>
		<div class="trrocket-card trr-oneclick" id="trr-oneclick">
			<?php // 7/11/2026 (Federico): the most important button of the plugin — centred, coloured, a rocket and a line on what it does. ?>
			<div class="trr-oneclick-hero">
				<p class="trr-oneclick-title"><?php esc_html_e( 'Your whole site, translated in one click', 'translate-rocket' ); ?></p>
				<?php // 7/11/2026 (Federico): wider, bold words, small icons — four steps instead of one long sentence. ?>
				<ul class="trr-oneclick-steps">
					<li><span class="trr-ocs-ico" aria-hidden="true">📄</span><strong><?php esc_html_e( 'Reads every page', 'translate-rocket' ); ?></strong><span><?php esc_html_e( 'pages, posts, products and archives', 'translate-rocket' ); ?></span></li>
					<li><span class="trr-ocs-ico" aria-hidden="true">🌍</span><strong><?php esc_html_e( 'Translates everything', 'translate-rocket' ); ?></strong><span><?php esc_html_e( 'texts, menus, buttons and SEO', 'translate-rocket' ); ?></span></li>
					<?php if ( '' !== $coex ) : // d1054: side by side nothing goes online; do not promise it. ?>
						<li><span class="trr-ocs-ico" aria-hidden="true">👁️</span><strong><?php esc_html_e( 'Shows you a preview', 'translate-rocket' ); ?></strong><span>
						<?php
						/* translators: %s: the other translation plugin, e.g. "Polylang". */
						echo esc_html( sprintf( __( '%s keeps your public site', 'translate-rocket' ), $coex ) );
						?>
						</span></li>
					<?php else : ?>
						<li><span class="trr-ocs-ico" aria-hidden="true">✅</span><strong><?php esc_html_e( 'Puts it online', 'translate-rocket' ); ?></strong><span><?php esc_html_e( 'one address for each language', 'translate-rocket' ); ?></span></li>
					<?php endif; ?>
				</ul>
				<?php // 7/11/2026 (Federico): the target languages as flag + name chips, right above the button. ?>
				<p class="trr-oneclick-into"><?php esc_html_e( 'Your site will be translated into:', 'translate-rocket' ); ?></p>
				<ul class="trr-oneclick-langchips" aria-label="<?php echo esc_attr( $names ); ?>">
					<?php foreach ( $langs as $lg ) : ?>
						<li><span class="trrocket-flag"><?php echo \TranslateRocket\Flags::html( $lg['code'], Languages::flag( $lg['code'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Flags::html returns escaped markup. ?></span><strong><?php echo esc_html( $lg['label'] ); ?></strong></li>
					<?php endforeach; ?>
					<li class="trr-oneclick-langchange"><a href="#trr-languages">✏️ <?php esc_html_e( 'change', 'translate-rocket' ); ?></a></li>
				</ul>
				<?php // 1.8.74: said before the click when this server cannot reach the free engine (one-click.js fills it). ?>
				<div class="trr-oneclick-big trr-oneclick-warn" id="trr-oneclick-warn" data-trrocket="unreach-before" role="status" hidden></div>
				<?php
				// 9/12/2026 (uninstall: 7 languages × 1,561 sentences, no key, 35 sentences in 5 days): before the click, how
				// long the free engine alone takes for these languages, with the free ways out (estimate.js fills it).
				\TranslateRocket\Estimate::box( 'oneclick' );
				?>
				<p class="trr-oneclick-btnrow">
					<button type="button" class="button button-primary button-hero" id="trr-oneclick-go" disabled><span class="trr-go-rocket" aria-hidden="true">🚀<span class="trr-go-fire"></span><span class="trr-go-smoke"></span><span class="trr-go-smoke"></span><span class="trr-go-smoke"></span></span><span class="trr-go-label"><?php esc_html_e( 'Translate my site', 'translate-rocket' ); ?></span></button>
				</p>
				<p class="description trr-oneclick-free"><span class="trr-ocf-pill">🎁 <strong><?php esc_html_e( 'Free', 'translate-rocket' ); ?></strong></span> <span class="trr-ocf-pill">🔑 <strong><?php esc_html_e( 'No key, no account', 'translate-rocket' ); ?></strong></span> <span class="trr-ocf-pill">🖥️ <?php esc_html_e( 'Keep this tab open while it works', 'translate-rocket' ); ?></span></p>
				<?php if ( $big ) : ?>
					<div class="trr-oneclick-big" id="trr-oneclick-big" data-trrocket="big-site">
						<p><strong>
						<?php
						/* translators: %s: number of pages. */
						echo esc_html( sprintf( __( 'A big site: about %s pages.', 'translate-rocket' ), number_format_i18n( $pages ) ) );
						?>
						</strong>
						<?php
						if ( $hours > 0 ) {
							/* translators: 1: number of sentences, 2: number of hours. */
							echo esc_html( sprintf( __( 'About %1$s sentences are still to translate. The translator in this browser does one sentence at a time and works only while this tab is open: roughly %2$s hours.', 'translate-rocket' ), number_format_i18n( $missing ), number_format_i18n( $hours ) ) );
						} else {
							esc_html_e( 'The translator in this browser does one sentence at a time and works only while this tab is open: for a site this size, many hours, often days.', 'translate-rocket' );
						}
						?>
						</p>
						<p><?php esc_html_e( 'Much faster: a free AI key translates many sentences at once.', 'translate-rocket' ); ?> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket-ai' ) ); ?>"><?php esc_html_e( 'Get a free Groq key: 2 minutes, no card', 'translate-rocket' ); ?></a></p>
						<?php if ( '' === $coex ) : ?>
							<p class="description"><?php esc_html_e( 'Each language goes online as soon as it is finished; until then your visitors see the site as it is now.', 'translate-rocket' ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php // 7/11/2026 (1.8.34): the guide link lost in the one-click redesign of 1.8.32, back on Start. ?>
				<p class="trr-guide-link">📘 <a href="<?php echo esc_url( Admin::doc( '/getting-started/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Step-by-step setup guide ↗', 'translate-rocket' ); ?></a></p>
			</div>
			<?php
			// 5/11/2026 (Federico): MyMemory with the owner's e-mail from the start, ten times the free day — only if they tick
			// it (never pre-ticked). one-click.js shows it only when MyMemory is the engine that will work.
			$me = sanitize_email( (string) wp_get_current_user()->user_email );
			if ( '' !== $me && '' === MyMemoryProvider::email() && empty( Registry::ordered() ) ) :
				?>
				<p class="trr-oneclick-consent" id="trr-oneclick-consent" hidden>
					<label><input type="checkbox" id="trr-oneclick-mm-ok"><span>
					<?php
					/* translators: %s: the administrator's e-mail address. */
					// 6/11/2026 (Federico): the pencil lets the owner give MyMemory any other address, not only the WordPress one.
					printf( esc_html__( 'Translate ten times more each day: send my e-mail (%s) to MyMemory with each sentence.', 'translate-rocket' ), self::mail_with_pencil( $me ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
					?>
					</span></label>
					<span class="description"><?php esc_html_e( 'Optional. MyMemory (Translated.net) allows about 50,000 characters a day instead of 5,000 when it knows who is asking. Nothing else is sent, and you can remove it here at any time.', 'translate-rocket' ); ?> <a href="https://mymemory.translated.net/terms-and-conditions" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'translate-rocket' ); ?></a></span>
				</p>
			<?php elseif ( '' !== MyMemoryProvider::email() ) : ?>
				<p class="description trr-oneclick-mm-on" id="trr-oneclick-mm-on">
					<?php
					/* translators: %s: e-mail address. */
					printf( esc_html__( 'MyMemory knows your e-mail (%s): about 50,000 characters a day.', 'translate-rocket' ), self::mail_with_pencil( MyMemoryProvider::email() ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
					?>
					<button type="button" class="button-link" id="trr-oneclick-mm-off"><?php esc_html_e( 'Remove it', 'translate-rocket' ); ?></button>
				</p>
			<?php endif; ?>
			<div class="trr-oneclick-run" id="trr-oneclick-run" hidden>
				<div class="trr-prog"><div class="trr-prog-bar"><div class="trr-prog-fill" id="trr-oneclick-fill" style="width:0"></div></div></div>
				<p id="trr-oneclick-step" role="status" aria-live="polite"></p>
				<?php // 7/11/2026 (Federico): which page is being read / which sentence is being translated right now. ?>
				<p class="trr-oneclick-now" id="trr-oneclick-now" hidden><span class="trr-oneclick-now-lab" id="trr-oneclick-now-lab"></span> <span class="trr-oneclick-now-what" id="trr-oneclick-now-what"></span></p>
				<p class="description" id="trr-oneclick-engine"></p>
				<?php // 1.8.63: each language that is finished goes online at once, and is listed here with its link. ?>
				<p class="trr-oneclick-live" id="trr-oneclick-live" hidden></p>
				<p class="trr-oneclick-ctrl">
					<button type="button" class="button" id="trr-oneclick-pause" disabled>⏸ <?php esc_html_e( 'Pause', 'translate-rocket' ); ?></button>
					<button type="button" class="button" id="trr-oneclick-stop" disabled>⏹ <?php esc_html_e( 'Stop', 'translate-rocket' ); ?></button>
				</p>
			</div>
			<div class="trr-oneclick-end" id="trr-oneclick-end" hidden></div>
		</div>
		<?php
		// 9/12/2026: estimate.js (enqueued by Estimate::box() when no engine with a key works) gives the run its «at the
		// free engine's pace» line; with a key it is not loaded and the run does not ask for it.
		wp_enqueue_script( 'trrocket-oneclick', TRROCKET_URL . 'assets/js/one-click.js', wp_script_is( 'trrocket-estimate', 'enqueued' ) ? array( 'trrocket-estimate' ) : array(), \TranslateRocket\Plugin::asset_ver( 'assets/js/one-click.js' ), true );
		wp_localize_script(
			'trrocket-oneclick',
			'TRRocketOneClick',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'stepNonce' => wp_create_nonce( 'trrocket_auto_translate' ),
				'brNonce'   => wp_create_nonce( 'trrocket_browser' ),
				'scan'      => $scan,
				'read'      => self::read_state( $pages ),
				'coex'      => '' !== $coex,
				'source'    => BrowserEngine::bcp47( $source ),
				'langs'     => $langs,
				'missing'   => $missing,
				// The owner's own key (or Labs engines in the chain): it stays the engine, nothing changes for them.
				'hasKey'    => ! empty( Registry::ordered() ),
				'aiUrl'     => admin_url( 'admin.php?page=translate-rocket-ai' ),
				'trialUrl'  => PremiumNote::shown() ? PremiumNote::TRIAL : '',
				'free'      => MyMemoryProvider::ID,
				'freeLeft'  => ! MyMemoryProvider::used_up(),
				// 5/11/2026: when MyMemory's free day runs out, one click lets it use the owner's e-mail (ten times more).
				'mmEmail'   => '' !== MyMemoryProvider::email(),
				'myEmail'   => (string) wp_get_current_user()->user_email,
				'i18n'      => array(
					'reading'    => __( 'Reading your pages… %1$s of %2$s', 'translate-rocket' ),
					'nowPage'    => __( 'Now reading:', 'translate-rocket' ),
					'nowText'    => __( 'Now translating:', 'translate-rocket' ),
					/* translators: 1: language, 2: done, 3: total. */
					'translating' => __( '%1$s: %2$s of %3$s sentences', 'translate-rocket' ),
					'preparing'  => __( 'Getting the translator ready…', 'translate-rocket' ),
					/* translators: %s: percent. */
					'download'   => __( 'Downloading the language model, once: %s', 'translate-rocket' ),
					// 15/12/2026 (deactivation 1237, «switching to another plugin» after 3 minutes; reproduced in Chrome): one
					// click lets Chrome download ONE language model — the others answered NotAllowedError and went to MyMemory.
					/* translators: %s: language name. */
					'needClick'  => __( 'Chrome needs one more click to download the %s translator (once, it stays on this computer).', 'translate-rocket' ),
					/* translators: %s: language name. */
					'needClickBtn' => __( 'Download the %s translator', 'translate-rocket' ),
					'needClickSkip' => __( 'Use the free online service instead', 'translate-rocket' ),
					'withKey'    => __( 'Translating with your AI key.', 'translate-rocket' ),
					'withBrowser' => __( 'Translating with the translator built into your browser — free, on this computer.', 'translate-rocket' ),
					'withFree'   => __( 'Translating with MyMemory — free, about 5,000 characters a day.', 'translate-rocket' ),
					'withFreeMail' => __( 'Translating with MyMemory — free, about 50,000 characters a day with your e-mail.', 'translate-rocket' ),
					'finishing'  => '' !== $coex ? __( 'Saving the translations…', 'translate-rocket' ) : __( 'Putting the languages online…', 'translate-rocket' ),
					/* translators: 1: list of languages, 2: the other translation plugin, e.g. "Polylang". */
					'done'       => '' !== $coex ? str_replace( '%2$s', $coex, __( 'Done: translated into %1$s. Only you can see it for now, with Preview: %2$s still runs the languages of your public site. Deactivate %2$s and one button puts these translations online.', 'translate-rocket' ) ) : __( 'Done! Your site is now in %s.', 'translate-rocket' ),
					'see'        => '' !== $coex ? __( 'Preview', 'translate-rocket' ) : __( 'See it', 'translate-rocket' ),
					/* translators: 1: list of languages online, 2: how many languages wait. */
					'donePart'   => __( 'Online now: %1$s. %2$s languages wait for the next run and stay hidden from visitors until then.', 'translate-rocket' ),
					/* translators: %s: list of languages online. 1.8.87: one language waiting («1 languages wait» before). */
					'donePart1'  => __( 'Online now: %s. One more language waits for the next run and stays hidden from visitors until then.', 'translate-rocket' ),
					'noneYet'    => __( 'No language could be translated yet: the free daily limit was already reached.', 'translate-rocket' ),
					/* translators: %s: number of sentences. */
					'partial'    => __( '%s sentences are still waiting. Press the button again tomorrow to finish them — or open this page in Chrome or Edge on a computer, which translates without a daily limit.', 'translate-rocket' ),
					'limit'      => __( 'The free daily limit is reached for today.', 'translate-rocket' ),
					'noneReach'  => __( 'No language could be translated yet: your server could not reach the free translation service.', 'translate-rocket' ),
					/* translators: %s: the error, e.g. "MyMemory: cURL error 28: Connection timed out". */
					'reachWhy'   => __( 'The answer was: «%s». It is not a daily limit, so waiting until tomorrow will not change it: usually the hosting, a firewall or the country of the server blocks the connection. Two free ways do not need it: this page in Chrome or Edge on a computer, where the browser translates, or a free AI key.', 'translate-rocket' ),
					/* translators: %s: number of sentences. */
					'partialReach' => __( '%s sentences are still waiting.', 'translate-rocket' ),
					// 1.8.74 (6/12/2026): before the click, and a report the owner may send when a run fails.
					/* translators: %s: the error, e.g. "MyMemory: cURL error 28: Connection timed out". */
					'warnReach'  => __( 'Before you start: your server cannot reach the free translation service right now («%s»). Waiting will not help: usually the hosting, a firewall or the country of the server blocks the connection.', 'translate-rocket' ),
					'nbTitle'    => __( 'This browser has no translator built in, so TranslateRocket cannot use it to translate for free.', 'translate-rocket' ),
					'nbSafari'   => __( 'Safari has more limits here than Chrome and Edge: for a whole site, Chrome or Edge on a computer work best.', 'translate-rocket' ),
					'nbChoose'   => __( 'Choose how to translate for free:', 'translate-rocket' ),
					'nbMm'       => __( 'MyMemory: starts now, about 5,000 characters a day (about 10 times more if you tick the box with your e-mail below).', 'translate-rocket' ),
					'nbKey'      => __( 'A free AI key: recommended for a whole site.', 'translate-rocket' ),
					'nbOpen'     => __( 'Open this page in Chrome or Edge on a computer: no daily limit.', 'translate-rocket' ),
					'nbCopy'     => __( 'Copy the address of this page', 'translate-rocket' ),
					'nbCopied'   => __( 'Copied: paste it in Chrome or Edge.', 'translate-rocket' ),
					'nbLimit'    => __( 'MyMemory has already used up the free limit of today for this server, so option 1 would translate nothing until tomorrow: choose option 2 or 3.', 'translate-rocket' ),
					'warnWays'   => __( 'Two free ways work without it: open this page in Chrome or Edge on a computer, where the browser translates, or use a free AI key.', 'translate-rocket' ),
					'reportAsk'  => __( 'Help us fix it: send this error to the TranslateRocket developer.', 'translate-rocket' ),
					'reportWhat' => __( 'Only the error, the plugin, WordPress and PHP versions, the theme and the names of the other active plugins are sent. No site address, no content, no e-mail.', 'translate-rocket' ),
					'reportBtn'  => __( 'Send the error', 'translate-rocket' ),
					'reportOk'   => __( 'Sent, thank you. We read every report.', 'translate-rocket' ),
					'reportNo'   => __( 'It could not be sent. You can write to us with «Help».', 'translate-rocket' ),
					/* translators: %s: list of languages. */
					'doneSome'   => __( 'Your site is now in %s, but not all of it yet.', 'translate-rocket' ),
					'keyToday'   => __( 'To finish today, for free: an AI key translates the rest in a few minutes.', 'translate-rocket' ),
					'premTry'    => __( 'Want it done for you? TranslateRocket Premium has an AI hosted in Europe with no key, double-checked translation, and keeps the site translated by itself.', 'translate-rocket' ),
					'premBtn'    => __( 'Try Premium free for 14 days', 'translate-rocket' ),
					'keyBtn'     => __( 'Get a free Groq key: 2 minutes, no card', 'translate-rocket' ),
					'nothing'    => __( 'Nothing to translate yet: no text found on your pages.', 'translate-rocket' ),
					'nothingWhy' => __( 'TranslateRocket reads your pages the way a visitor opens them. A security plugin, a firewall of your hosting or a maintenance mode can stop it. Open your home page in a new tab to check that it shows, then press «Translate my site» again. If it still finds nothing, write to us with «Help» and we will look at it.', 'translate-rocket' ),
					/* translators: %s: error message. */
					'error'      => __( 'Something went wrong: %s. Press the button again to continue where it stopped.', 'translate-rocket' ),
					/* translators: %s: e-mail address. */
					'mmAsk'      => __( 'Get ten times more for free: let MyMemory know my e-mail (%s)', 'translate-rocket' ),
					'mmWhy'      => __( 'MyMemory allows about 50,000 characters a day instead of 5,000 when it knows who is asking. Only the address is sent, with each sentence; you can remove it from this card at any time.', 'translate-rocket' ),
					// 1.8.76 (7/12/2026): when nothing could be translated, the e-mail is the way to go on today, not «ten times more».
					/* translators: %s: e-mail address. */
					'mmNow'      => __( 'Translate now, for free: let MyMemory know my e-mail (%s)', 'translate-rocket' ),
					'mmNowWhy'   => __( 'The free share of your server is used up for today, often by other sites on the same hosting. With your e-mail MyMemory gives you a share of your own, about 50,000 characters a day, starting now. Only the address is sent, with each sentence; you can remove it from this card at any time.', 'translate-rocket' ),
					'mmGo'       => __( 'Saved. Translating again now…', 'translate-rocket' ),
					'mmOff'      => __( 'Removed: MyMemory no longer receives your e-mail.', 'translate-rocket' ),
					'mmSave'     => __( 'Save', 'translate-rocket' ),
					'mmEdit'     => __( 'E-mail for MyMemory', 'translate-rocket' ),
					'mmBad'      => __( 'Please enter a valid e-mail address.', 'translate-rocket' ),
					'mmOk'       => __( 'Done. Press «Translate my site» again to continue.', 'translate-rocket' ),
					'leave'      => __( 'The translation is still running. Leave anyway?', 'translate-rocket' ),
					'pause'      => __( 'Pause', 'translate-rocket' ),
					'resume'     => __( 'Resume', 'translate-rocket' ),
					'paused'     => __( 'Paused. Press «Resume» to go on from here.', 'translate-rocket' ),
					'stopping'   => __( 'Stopping after the current sentence…', 'translate-rocket' ),
					'stopped'    => __( 'Stopped. Everything translated so far is saved. Press «Translate my site» to continue from where it stopped.', 'translate-rocket' ),
					// 1.8.63 (28/11/2026): the time left, at the pace of this run, and each language online as soon as it is done.
					'readSkip'   => __( 'Your pages were read less than a day ago: going straight to translating.', 'translate-rocket' ),
					/* translators: %s: number of minutes. */
					'etaMin'     => __( 'about %s minutes left at this pace', 'translate-rocket' ),
					/* translators: %s: number of hours. */
					'etaHours'   => __( 'about %s hours left at this pace, with this tab open', 'translate-rocket' ),
					/* translators: %s: number of minutes. */
					'readMin'    => __( 'about %s minutes to read the other pages', 'translate-rocket' ),
					/* translators: %s: number of hours. */
					'readHours'  => __( 'about %s hours to read the other pages, then the translation starts', 'translate-rocket' ),
					// 9/12/2026 (7 languages × 1,561 sentences, no key: 35 sentences in 5 days and not a word on the time): with
					// MyMemory the time left is a matter of its daily allowance, not of the speed of this run.
					/* translators: %s: a time, e.g. "about 3 weeks" or "more than 4 months". */
					'paceFree'   => __( 'at the pace of the free engine: %s', 'translate-rocket' ),
					/* translators: %s: a time, e.g. "about 3 weeks" or "more than 4 months". */
					'paceLeft'   => __( 'At the pace of the free engine, what is left takes %s.', 'translate-rocket' ),
					/* translators: %s: language name. */
					'langOnline' => '' !== $coex ? __( '%s is translated: see it with Preview.', 'translate-rocket' ) : __( '%s is online: your visitors can see it now.', 'translate-rocket' ),
				),
			)
		);
	}

	/**
	 * The e-mail in bold with a small pencil next to it: one-click.js turns it into a field to write another address.
	 *
	 * @param string $mail Address shown.
	 */
	private static function mail_with_pencil( string $mail ): string {
		return '<strong class="trr-mm-addr">' . esc_html( $mail ) . '</strong>'
			. ' <button type="button" class="button-link trr-mm-edit" title="' . esc_attr__( 'Use another e-mail', 'translate-rocket' ) . '" aria-label="' . esc_attr__( 'Use another e-mail', 'translate-rocket' ) . '"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>';
	}

	/**
	 * The owner agreed (one click) to send their e-mail to MyMemory: ten times the free day.
	 */
	public function ajax_mm(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		// «Remove it»: the address is no longer sent (the day goes back to the smaller limit).
		if ( ! empty( $_POST['off'] ) ) {
			delete_option( MyMemoryProvider::EMAIL );
			wp_send_json_success( array( 'email' => '' ) );
		}
		// 6/11/2026: any address the owner typed with the pencil; otherwise their WordPress one.
		$e = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : sanitize_email( (string) wp_get_current_user()->user_email );
		if ( '' === $e || ! is_email( $e ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid e-mail address.', 'translate-rocket' ) ) );
		}
		update_option( MyMemoryProvider::EMAIL, $e, false );
		// the day starts again with the larger limit (MyMemory counts by address and e-mail)
		delete_option( MyMemoryProvider::TODAY );
		wp_send_json_success( array( 'email' => $e ) );
	}

	/**
	 * The last step: the languages go online (they were added offline), the caches are emptied.
	 */
	public function ajax_done(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => __( 'You are not allowed to do this.', 'translate-rocket' ) ), 403 );
		}
		$s       = Settings::get();
		$targets = self::targets();
		// 1.8.63 (28/11/2026): one language, as soon as its run is finished — the others stay as they are (offline while
		// they wait), so a big site shows its first language after a quarter of the time, not only at the very end.
		$one = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		if ( '' !== $one ) {
			if ( ! in_array( $one, $targets, true ) ) {
				wp_send_json_error( array(), 400 );
			}
			$online = 0 < \TranslateRocket\Strings::translated_count( $one );
			if ( $online ) {
				$s['offline_languages'] = array_values( array_diff( array_map( 'strval', (array) ( $s['offline_languages'] ?? array() ) ), array( $one ) ) );
				Settings::update( $s );
				\TranslateRocket\Cache::flush();
			}
			wp_send_json_success(
				array(
					'label'  => Languages::label( $one ),
					'home'   => \TranslateRocket\Coexistence::on() ? \TranslateRocket\Coexistence::preview_url( $one ) : \TranslateRocket\Plugin::instance()->router()->home_for_language( $one ),
					'online' => $online,
				)
			);
		}
		// d998 (26/11/2026): with 76 languages and MyMemory's free day, 74 of them had 0 sentences and all 76 went online —
		// the Dutch pages under /es/, /fr/… with hreflang, while the card said «Done! Your site is now in» all of them.
		// A language with nothing translated yet stays offline; it goes online on the run that translates it.
		$empty = array();
		foreach ( $targets as $l ) {
			if ( 0 === \TranslateRocket\Strings::translated_count( $l ) ) {
				$empty[] = $l;
			}
		}
		$offline                = array_diff( array_map( 'strval', (array) ( $s['offline_languages'] ?? array() ) ), $targets );
		$s['offline_languages'] = array_values( array_unique( array_merge( $offline, $empty ) ) );
		Settings::update( $s );
		\TranslateRocket\Cache::flush();
		$out = array();
		foreach ( $targets as $l ) {
			$out[] = array(
				'label'   => Languages::label( $l ),
				'home'    => \TranslateRocket\Coexistence::on() ? \TranslateRocket\Coexistence::preview_url( $l ) : \TranslateRocket\Plugin::instance()->router()->home_for_language( $l ),
				'missing' => \TranslateRocket\Strings::untranslated_count( $l ),
				'online'  => ! in_array( $l, $empty, true ),
			);
		}
		wp_send_json_success( array( 'langs' => $out ) );
	}
}
