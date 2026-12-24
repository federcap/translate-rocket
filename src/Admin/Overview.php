<?php
/**
 * «Everything you can do, free»: the map at the top of the plugin home.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * 9/10/2026 (Federico: «gli altri plugin in prima pagina ti mettono le opzioni free e a pagamento,
 * da noi non si capisce: ci sono potenzialità immense ma non è chiaro»). Almost everybody who
 * left did it on the first day, many without ever configuring an engine.
 *
 * Two columns, one line each: what TranslateRocket already does (with its state on this site and
 * the page where it is set), and what the free add-on Labs adds. Without Labs those lines carry a
 * lock and one button to get it; with Labs they show on/off and lead to its settings. Everything
 * is free: there is no paid column to hide.
 */
class Overview {

	/**
	 * Print the card.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = Settings::get();
		$targets = (array) ( $s['target_languages'] ?? array() );
		$labs    = LabsPromo::installed();
		$lab     = (array) get_option( 'trrlabs_settings', array() );
		$on      = static function ( string $k ) use ( $lab ): bool {
			return ! empty( $lab[ $k ] );
		};
		$page = static function ( string $slug ): string {
			return admin_url( 'admin.php?page=' . $slug );
		};

		// Where the switcher is, in words.
		$sw   = (array) ( $s['switcher'] ?? array() );
		$dove = '';
		foreach ( (array) ( $s['switchers'] ?? array() ) as $prof ) {
			if ( is_array( $prof ) && ! empty( $prof['in_menu'] ) ) {
				$dove = __( 'in the header menu', 'translate-rocket' );
			}
		}
		if ( '' === $dove ) {
			if ( ! empty( $sw['in_menu'] ) ) {
				$dove = __( 'in the header menu', 'translate-rocket' );
			} elseif ( ! empty( $sw['in_spot'] ) ) {
				$dove = __( 'in a spot of your page', 'translate-rocket' );
			} elseif ( ! empty( $sw['floating'] ) ) {
				$dove = __( 'floating in a corner', 'translate-rocket' );
			}
		}
		$chiave = (string) ( $s['active_provider'] ?? '' );

		$core = array(
			array(
				'ok'   => ! empty( $targets ),
				'ico'  => 'translation',
				'tit'  => __( 'Unlimited languages and pages', 'translate-rocket' ),
				'doc'  => '/features/',
				'info' => __( 'Add as many languages as you like and translate every page, post, menu, product and form. No word limit, no page limit, nothing to pay. A new language can stay offline, visible only to you, until you are happy with it.', 'translate-rocket' ),
				/* translators: %d: number of languages */
				'stat' => ! empty( $targets ) ? sprintf( __( 'Languages added: %d', 'translate-rocket' ), count( $targets ) ) : __( 'Add your first language below', 'translate-rocket' ),
				'url'  => '#trrocket-source',
			),
			array(
				'ok'   => '' !== $chiave,
				'ico'  => 'lightbulb',
				'tit'  => __( 'One-click AI translation with a free key', 'translate-rocket' ),
				'doc'  => '/features/free-ai-accounts/',
				'info' => __( 'Paste a free key from Groq, Cloudflare or OpenRouter (or a paid one: DeepL, OpenAI, Google, Anthropic) on AI Translation, then press «Translate all missing». When one provider reaches its daily limit, the next in your order takes over. On Translations you can also pick a single engine.', 'translate-rocket' ),
				/* translators: %s: name of the AI provider */
				'stat' => '' !== $chiave ? sprintf( __( 'On, with %s', 'translate-rocket' ), Admin::engine_name( $chiave ) ) : __( 'Get a free Groq key: 2 minutes, no card', 'translate-rocket' ),
				'url'  => $page( 'translate-rocket-ai' ),
			),
			array(
				'ok'   => true,
				'ico'  => 'admin-site-alt3',
				'tit'  => __( 'Translate in your browser, with no key', 'translate-rocket' ),
				'doc'  => '/browser-translator/',
				'info' => __( 'Chrome and Edge on a computer have a translator built in: TranslateRocket uses it on the Translations screen, with no key and nothing sent to an AI company. The first time, the browser downloads its language model. On phones, use a free AI key or the copy-and-paste tool instead.', 'translate-rocket' ),
				'stat' => __( 'Ready in Chrome and Edge on a computer', 'translate-rocket' ),
				'url'  => $page( 'translate-rocket-strings' ),
			),
			array(
				'ok'   => true,
				'ico'  => 'edit',
				'tit'  => __( 'Edit any sentence by hand, on the page', 'translate-rocket' ),
				'info' => __( 'Open any page of your site with «Translate visually» in the admin bar, click a sentence and type your translation. What you write by hand is kept: machine translation only fills in what is still missing.', 'translate-rocket' ),
				'stat' => __( 'Ready: «Translate visually» in the admin bar', 'translate-rocket' ),
				'url'  => $page( 'translate-rocket-strings' ),
			),
			array(
				'ok'   => true,
				'ico'  => 'clock',
				'tit'  => __( 'Publish when translated', 'translate-rocket' ),
				'doc'  => '/features/publish-when-translated/',
				'info' => __( 'Next to WordPress\' «Publish» there is a second button, «Publish when translated»: the new page stays unpublished, is translated in the background and goes online by itself only when every language is ready. You find it in the editor and in the quick actions of the Posts and Pages lists.', 'translate-rocket' ),
				'stat' => __( 'Ready: next to «Publish» in the editor', 'translate-rocket' ),
				'url'  => admin_url( 'edit.php?post_status=draft&post_type=page' ),
			),
			array(
				'ok'   => '' !== $dove,
				'ico'  => 'flag',
				'tit'  => __( 'Language switcher', 'translate-rocket' ),
				'info' => __( 'The menu your visitors use to change language, with flags or names. Put it in your header menu, floating in a corner, or in a spot of your page with a block; colours, size and style are set on the Switcher screen.', 'translate-rocket' ),
				/* translators: %s: where the switcher is, e.g. «in the header menu» */
				'stat' => '' !== $dove ? sprintf( __( 'On, %s', 'translate-rocket' ), $dove ) : __( 'Choose where it goes', 'translate-rocket' ),
				'url'  => $page( 'translate-rocket-switcher' ),
			),
			array(
				'ok'   => true,
				'ico'  => 'search',
				'tit'  => __( 'SEO: translated addresses, hreflang, sitemap', 'translate-rocket' ),
				'doc'  => '/features/translated-links/',
				'info' => __( 'Each language has its own addresses (/de/, /fr/…) and you can translate the page addresses too. Hreflang tags tell Google which page is in which language, and the translated pages go into your sitemap. Search engines get real HTML in every language.', 'translate-rocket' ),
				'stat' => __( 'On by itself', 'translate-rocket' ),
				'url'  => $page( 'translate-rocket' ) . '#trr-set-seo',
			),
			array(
				'ok'   => true,
				'ico'  => 'editor-help',
				'tit'  => __( 'Explain a word to your visitors', 'translate-rocket' ),
				'info' => __( 'Write a word of your trade and a short explanation: on every page the word gets a light underline that opens its meaning, with the mouse, a tap or the keyboard, in the visitor\'s language. An A-Z page with all your words is included.', 'translate-rocket' ),
				/* translators: %d: number of words */
				'stat' => \TranslateRocket\Explanations::settings()['count'] > 0 ? sprintf( __( 'Words explained: %d', 'translate-rocket' ), \TranslateRocket\Explanations::settings()['count'] ) : __( 'Add your first word when you like', 'translate-rocket' ),
				'url'  => $page( ExplanationsPage::SLUG ),
				'doc'  => ExplanationsPage::GUIDE,
			),
			array(
				'ok'   => (bool) \TranslateRocket\Suggestions::languages(),
				'ico'  => 'testimonial',
				'tit'  => __( 'Visitors suggest a better translation', 'translate-rocket' ),
				'info' => __( 'A small button on your translated pages: a visitor who finds a clumsy sentence chooses it and writes a better one, with no account. You find the proposals in a list and approve, correct or discard them. Nothing changes on your site until you approve.', 'translate-rocket' ),
				/* translators: %d: number of suggestions */
				'stat' => \TranslateRocket\Suggestions::count() > 0 ? sprintf( __( 'Waiting for you: %d', 'translate-rocket' ), \TranslateRocket\Suggestions::count() ) : ( \TranslateRocket\Suggestions::languages() ? __( 'On, nothing waiting', 'translate-rocket' ) : __( 'Off: turn it on when you like', 'translate-rocket' ) ),
				'url'  => $page( SuggestionsPage::SLUG ),
				'doc'  => SuggestionsPage::GUIDE,
			),
			array(
				'ok'   => true,
				'ico'  => 'download',
				'tit'  => __( 'Import from TranslatePress, Weglot, WPML, Polylang', 'translate-rocket' ),
				'info' => __( 'Moving from another plugin? Bring the translations you already have, so you do not translate them again. The import screen shows what it found before anything is saved.', 'translate-rocket' ),
				'stat' => __( 'Ready when you need it', 'translate-rocket' ),
				'url'  => $page( 'translate-rocket-import' ),
			),
		);

		$plus = array(
			array(
				'on'  => $on( 'edge_unofficial' ) || $on( 'mymemory' ) || $on( 'google_unofficial' ) || $on( 'yandex_unofficial' ),
				'ico' => 'unlock',
				'dove' => '#trrlabs-order',
				'motori' => true,
				'tit' => __( 'Translate with no key at all, from your server', 'translate-rocket' ),
				'doc' => '/labs/no-key-server-engines/',
				'info' => __( 'Labs adds free engines that need no key and no account — Microsoft Edge Translator, MyMemory, Yandex — called by your server. Some are unofficial endpoints: you read and accept their conditions before they are switched on.', 'translate-rocket' ),
			),
			array(
				'on'  => $on( 'auto_translate' ) || $on( 'auto_site' ),
				'ico' => 'update',
				'dove' => '#trrlabs-auto',
				'tit' => __( 'The whole site by itself, and every new page as you publish', 'translate-rocket' ),
				'doc' => '/labs/whole-site/',
				'info' => __( 'Labs reads every page of your site and translates it in the background, a little at a time, then translates each new or updated page when you publish it. You follow the progress on the Automatic translation screen.', 'translate-rocket' ),
			),
			array(
				'on'  => $on( 'groq_ai' ) || $on( 'openrouter_ai' ) || $on( 'cloudflare_ai' ),
				'ico' => 'networking',
				'dove' => '#trrlabs-chain',
				'motori' => true,
				'tit' => __( 'More free AI engines, one after the other when one runs out', 'translate-rocket' ),
				'doc' => '/features/engine-order/',
				'info' => __( 'Set up several free AI providers (Groq, OpenRouter, Cloudflare) and Labs chains them: when one reaches its daily limit, the next continues, so even a large site keeps moving.', 'translate-rocket' ),
			),
			array(
				'on'  => 'browser' !== (string) ( $lab['run_where'] ?? 'both' ),
				'ico' => 'smartphone',
				'dove' => '#trrlabs-dove',
				'motori' => true,
				'tit' => __( 'Works from any browser, phones too', 'translate-rocket' ),
				'doc' => '/labs/translation-station/',
				'info' => __( 'The work runs on your server, not in the open browser tab: it goes on while you use a phone, a tablet or any browser, and when nobody is in wp-admin at all.', 'translate-rocket' ),
			),
			array(
				'on'  => (bool) array_filter( (array) get_option( 'trrlabs_domains', array() ) ),
				'ico' => 'admin-site',
				'dove' => 'page:translate-rocket-labs-domains',
				'tit' => __( 'A domain of its own for each language', 'translate-rocket' ),
				'doc' => '/labs/domain-per-language/',
				'info' => __( 'Give a language its own domain (for example yoursite.de for German) instead of a folder like /de/. Labs checks that the domain and its certificate point to your site, and sends the old addresses to the new ones.', 'translate-rocket' ),
			),
			// 10/10/2026 (Federico: «la traduzione remota è una funzione di Labs che possono usare tutti; nella
			// pagina iniziale non hai messo tutto»): every Labs feature, said for any site owner.
			array(
				'on'  => (bool) array_filter( (array) get_option( 'trrlabs_guest_links', array() ) ),
				'ico' => 'groups',
				'dove' => '#trrlabs-guests',
				'tit' => __( 'Remote collaboration: invite a translator or a reviewer with a secret link — no WordPress account, you approve their work', 'translate-rocket' ),
				'doc' => '/labs/collaborators/',
				'info' => __( 'Create a secret link for a translator, a colleague or a client: they translate or review your pages in the visual editor, without a WordPress account or your password. Their changes wait for your approval (unless you trust the link), and the link can expire or be revoked with one click.', 'translate-rocket' ),
			),
			array(
				'on'  => $on( 'second_opinion' ) || $on( 'polish' ),
				'ico' => 'visibility',
				'dove' => '#trrlabs-review',
				'tit' => __( 'A free AI rereads the machine translations, flags the doubtful ones and polishes them over time', 'translate-rocket' ),
				'doc' => '/labs/second-opinion/',
				'info' => __( 'A second free AI reads what the machine translated, marks the sentences that look wrong for you to check and, within a daily limit you choose, rewrites them more naturally.', 'translate-rocket' ),
			),
			array(
				'on'  => true,
				'ico' => 'backup',
				'dove' => 'page:translate-rocket-history',
				'tit' => __( 'History of every change: who changed a translation, and the way back', 'translate-rocket' ),
				'doc' => '/labs/history-undo/',
				'info' => __( 'Every change to a translation is kept: who made it (a person, a collaborator, the AI, an import), when, and what it said before. Any earlier version can be put back with one click.', 'translate-rocket' ),
			),
			array(
				'on'  => $on( 'weekly_report' ),
				'ico' => 'email-alt',
				'dove' => '#trrlabs-auto',
				'tit' => __( 'A weekly e-mail: what was translated and what is still waiting', 'translate-rocket' ),
				'doc' => '/labs/weekly-report/',
				'info' => __( 'Once a week an e-mail tells you what was translated on your site and what is still waiting, so you know where things stand without opening wp-admin.', 'translate-rocket' ),
			),
		);
		// 25/11/2026 (Federico): to whoever does not have Labs, Labs is presented only for its engines without a key
		// (its other functions are no longer developed; new ones go to Premium). With Labs installed every line stays,
		// so the functions already in use can still be found and switched.
		if ( ! $labs ) {
			$plus = array_values( array_filter( $plus, static function ( array $r ): bool { return ! empty( $r['motori'] ); } ) );
		}
		$labs_url = $labs ? $page( 'translate-rocket-labs' ) : $page( LabsPromo::SLUG );
		?>
		<details class="trrocket-card trr-ov" open>
			<summary class="trr-ov-head">
				<?php
				// 21/10/2026 (Federico: «free ben visibile e con del verde»): the part after the dash («all free», «tutto
				// gratis», «全部免费») becomes a green label. Same translated sentence, so no language loses its text.
				$tit   = __( 'Everything you can do — all free', 'translate-rocket' );
				$pezzi = preg_split( '/\s*—+\s*/u', $tit );
				$gratis = ( is_array( $pezzi ) && count( $pezzi ) > 1 ) ? (string) array_pop( $pezzi ) : '';
				?>
				<span class="trr-ov-tit"><?php echo esc_html( '' !== $gratis ? implode( ' — ', $pezzi ) : $tit ); ?><?php if ( '' !== $gratis ) : ?> <span class="trr-ov-free"><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo esc_html( $gratis ); ?></span><?php endif; ?></span>
				<span class="trr-ov-sub"><?php esc_html_e( 'No paid plan, no word limit. Green is working on your site; click a line to set it up.', 'translate-rocket' ); ?></span>
			</summary>
			<div class="trr-ov-cols">
				<div class="trr-ov-col">
					<h3><?php esc_html_e( 'In TranslateRocket', 'translate-rocket' ); ?> <span class="trr-ov-tag"><?php esc_html_e( 'installed', 'translate-rocket' ); ?></span></h3>
					<ul>
						<?php foreach ( $core as $r ) : ?>
							<?php // 14/10/2026 (Federico: «spunte verdi più importanti, più carattere, ogni funzione porta alla sua pagina»). ?>
							<li class="<?php echo $r['ok'] ? 'is-on' : 'is-todo'; ?>">
								<span class="trr-ov-ico dashicons dashicons-<?php echo esc_attr( $r['ico'] ); ?>" aria-hidden="true"></span>
								<span class="trr-ov-txt">
									<strong><?php echo esc_html( $r['tit'] ); ?> <?php self::info( (string) $r['info'], (string) ( $r['doc'] ?? '' ) ); ?></strong>
									<a class="trr-ov-go" href="<?php echo esc_url( $r['url'] ); ?>"><?php echo esc_html( $r['stat'] ); ?> <span aria-hidden="true">→</span></a>
								</span>
								<span class="trr-ov-dot" aria-hidden="true"><?php echo $r['ok'] ? '✓' : '!'; ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
				<div class="trr-ov-col trr-ov-labs">
					<h3><?php esc_html_e( 'With Labs', 'translate-rocket' ); ?> <span class="trr-free-badge trr-free-big">FREE</span> <span class="trr-ov-tag trr-ov-free"><?php esc_html_e( 'free add-on: no paid plan, no card', 'translate-rocket' ); ?></span></h3>
					<ul>
						<?php foreach ( $plus as $r ) : ?>
							<?php
							$stato = $labs ? ( $r['on'] ? 'is-on' : 'is-off' ) : 'is-locked';
							// With Labs: the section of Labs where it is set; without: the page that says what Labs is (inside the plugin).
							$dove = (string) $r['dove'];
							$link = ! $labs ? $labs_url : ( 0 === strpos( $dove, 'page:' ) ? $page( substr( $dove, 5 ) ) : $page( 'translate-rocket-labs' ) . $dove );
							?>
							<li class="<?php echo esc_attr( $stato ); ?>">
								<span class="trr-ov-ico dashicons dashicons-<?php echo esc_attr( $r['ico'] ); ?>" aria-hidden="true"></span>
								<span class="trr-ov-txt">
									<strong><?php echo esc_html( $r['tit'] ); ?> <?php self::info( (string) $r['info'], (string) ( $r['doc'] ?? '' ) ); ?></strong>
									<a class="trr-ov-go" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $labs ? ( $r['on'] ? __( 'On — open its settings', 'translate-rocket' ) : __( 'Off — turn it on in Labs', 'translate-rocket' ) ) : __( 'Comes with Labs, the free add-on — see what it does', 'translate-rocket' ) ); ?> <span aria-hidden="true">→</span></a>
								</span>
								<span class="trr-ov-dot" aria-hidden="true"><?php echo 'is-on' === $stato ? '✓' : ( 'is-locked' === $stato ? '+' : '○' ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( ! $labs ) : ?>
						<p class="trr-ov-cta">
							<a class="button button-primary" href="<?php echo esc_url( LabsPromo::site_url( 'overview' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Labs — free', 'translate-rocket' ); ?> ↗</a>
							<a href="<?php echo esc_url( $labs_url ); ?>"><?php esc_html_e( 'See everything Labs adds', 'translate-rocket' ); ?></a>
						</p>
					<?php endif; ?>
				</div>
			</div>
			<?php PremiumNote::render( 'overview' ); // 24/11/2026: Premium is a separate plugin; here only what it is. ?>
			<p class="trr-ov-help">
				<strong><?php esc_html_e( 'Fast support, free.', 'translate-rocket' ); ?></strong>
				<?php esc_html_e( 'Stuck, or something looks wrong? Write in the forum: the developer answers quickly, usually the same day.', 'translate-rocket' ); ?>
				<a href="https://wordpress.org/support/plugin/translate-rocket/#new-topic-0" target="_blank" rel="noopener"><?php esc_html_e( 'Ask for help', 'translate-rocket' ); ?> ↗</a>
				· <a href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket-diagnostics&setup=1#trr-tk-subject' ) ); ?>"><?php echo AutoPage::free_setup_ok() ? esc_html__( 'Or ask for a free setup (for small sites)', 'translate-rocket' ) : esc_html__( 'Or ask for help with the setup', 'translate-rocket' ); ?></a>
			</p>
		</details>
		<?php
	}

	/**
	 * The ⓘ button with more detail (same markup as Admin::info(), opened by admin-info.js).
	 * 10/10/2026, Federico: «for every feature a small info button with more details».
	 *
	 * @param string $text Detail shown on click.
	 */
	private static function info( string $text, string $doc = '' ): void {
		// 21/10/2026 (Federico: «info ovunque con il link al sito web per ogni cosa»): the page of the site that explains it.
		Admin::info_static( $text, '' === $doc ? '' : Admin::doc( $doc ) );
	}
}
