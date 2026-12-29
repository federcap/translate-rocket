<?php
/**
 * Main plugin orchestrator.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Admin\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton that wires together the moving parts of the plugin.
 */
final class Plugin {

	/**
	 * Single shared instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Admin controller (only loaded in wp-admin).
	 *
	 * @var Admin|null
	 */
	private $admin = null;

	/**
	 * Language router.
	 *
	 * @var Router|null
	 */
	private $router = null;

	/**
	 * Get the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * Boot the plugin.
	 */
	public function boot(): void {
		Cli::register(); // 1.8.14 (ticket #22): wp translaterocket translate
		// Translations are registered on 'init' in the main plugin file: the
		// automatic loading WordPress does for wordpress.org plugins only reads
		// the language-pack folder, never the catalogues we ship ourselves.

		// Another translation plugin active (WPML, Polylang, TranslatePress…)? Then
		// TranslateRocket runs side by side: the public site stays exactly as that
		// plugin serves it until it is deactivated. See Coexistence.
		$coexist = Coexistence::on();
		Coexistence::boot();
		\TranslateRocket\Importers\Universal::boot(); // AJAX of the universal importer (Import screen)
		\TranslateRocket\Importers\Check::boot(); // the check after an import (Import screen)
		\TranslateRocket\ToneAdvisor::boot();         // «translation style from the kind of site» (AI Translation)
		\TranslateRocket\Script::boot();              // 1.8.36: Serbian in the alphabet the owner chose
		// Frasi lette intere ma tradotte a pezzi da una versione vecchia: si ricompongono (24/9/2026).
		PiecesMigration::boot();

		// Language routing runs on both front end and admin (admin uses helpers).
		// Side by side it reads no language from the address (see Router::boot).
		$this->router = new Router();
		$this->router->boot();
		// 1.8.8 (read in the competitors' code): WooCommerce lists a plugin that never declared itself as
		// «incompatible» with high-performance order storage and the block checkout. TranslateRocket reads and
		// writes the order's language through the order object, so both are fine: say so.
		add_action(
			'before_woocommerce_init',
			static function () {
				if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TRROCKET_FILE, true );
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TRROCKET_FILE, true );
				}
			}
		);

		// Language switcher shortcode [translaterocket_switcher]. Side by side it
		// renders nothing (Preview::hidden), but the shortcode stays registered.
		( new \TranslateRocket\Frontend\Switcher() )->boot();
		// Language switcher Gutenberg block + block-based widget.
		( new \TranslateRocket\Frontend\SwitcherBlock() )->register();
		( new \TranslateRocket\Frontend\SearchBox() )->register(); // 1.8.8: shortcode, block, menu entry
		( new \TranslateRocket\Frontend\ExplanationList() )->register(); // word explanations: the A-Z page, shortcode and block
		( new \TranslateRocket\Frontend\Countdown() )->register(); // 24/12/2026: countdown, shortcode and block
		( new \TranslateRocket\Frontend\QrCode() )->register(); // 24/12/2026: QR code of the page, its shortcode, block and link
		add_action( 'update_option_trrocket_settings', array( 'TranslateRocket\\Explanations', 'languages_changed' ), 10, 2 );
		\TranslateRocket\Suggestions::boot(); // visitors suggest a better translation: the daily round
		\TranslateRocket\Chat::boot(); // 1.8.80: chat with visitors in one foreign language (Premium: every language)

		if ( ! $coexist ) {
			( new \TranslateRocket\Frontend\InPlace() )->boot(); // 1.8.92: «Translate without changing addresses»
		}

		// Front-end visual editor (also registers its AJAX endpoints on admin).
		( new \TranslateRocket\Frontend\VisualEditor() )->boot();

		if ( ! $coexist ) {
			// Dynamic (JS-injected) content: cookie banners, popups, AJAX-loaded markup.
			// Registers its AJAX endpoint always; enqueues the observer only on the front end.
			( new \TranslateRocket\Frontend\DynamicContent() )->boot();

			// Optional "Powered by TranslateRocket" badge (shortcode + opt-in footer).
			( new \TranslateRocket\Frontend\PoweredBy() )->boot();
		}

		// Content shown only in some languages: the [translaterocket_language]
		// shortcode, and the trrocket-only-xx / trrocket-hide-xx classes on blocks.
		( new \TranslateRocket\Frontend\LanguageOnly() )->boot();
		// reCAPTCHA / hCaptcha in the page language (1.8.35), whichever form plugin loads them.
		( new \TranslateRocket\Frontend\CaptchaLanguage() )->boot();
		// The same rule from the Advanced tab of every Elementor element (1.8.6): in the editor and on the site.
		( new \TranslateRocket\Integrations\ElementorLanguages() )->boot();
		// A whole menu of its own for a language (1.8.6), front end only.
		( new \TranslateRocket\MenuPerLanguage() )->register();
		// Posts still holding qTranslate / WPGlobus / WP Multilang markers: once that
		// plugin is off, show the source-language part instead of every language at once.
		( new \TranslateRocket\Frontend\InlineCleanup() )->boot();
		// Menu items limited to some languages (checkboxes in Appearance > Menus).
		// Side by side the menus are the other plugin's: only the settings screen.
		if ( ! $coexist || is_admin() ) {
			( new \TranslateRocket\MenuLanguages() )->register();
		}

		// Which pages changed after the engine last read them. Booted here and
		// not in the admin branch on purpose: the block editor saves over the
		// REST API, where is_admin() is false — hooking it there would miss
		// exactly the edits people make most.
		\TranslateRocket\Rescan::boot();
		\TranslateRocket\CopiedMeta::boot(); // 24/12/2026: a duplicated page does not take the original's translated address
		// Visits per language (1.8.6): the receiver answers visitors' browsers, so it is booted outside the admin branch.
		( new \TranslateRocket\Stats() )->register();
		( new \TranslateRocket\CacheWarmup() )->register(); // 1.8.18: pages ready again a minute after a flush
		( new \TranslateRocket\AutoSlugs() )->register(); // 1.8.21: page addresses from their translated titles
		( new \TranslateRocket\ServerQueue() )->register(); // 1.8.72: «TranslateRocket server» busy → the work waits and goes on by itself
		( new \TranslateRocket\Publish\Wait() )->register(); // 23/12/2026: «Publish when translated»
		( new \TranslateRocket\ModelWatch() )->register(); // 9/12/2026: a retired AI model is replaced, daily and at the first refusal
		( new \TranslateRocket\UrlBases() )->register(); // 1.8.37: translated URL bases (/it/prodotto/…)
		if ( ! $coexist && ! is_admin() ) {
			( new \TranslateRocket\NotFound() )->register(); // 1.8.59: a 404 with another language's slug, or an old one, moves to its page
		}
		\TranslateRocket\FindReplace::boot(); // «Find and replace»: goes on by WP-Cron when its page is closed
		if ( ! $coexist && ! is_admin() ) {
			( new \TranslateRocket\Frontend\RulesOnPage() )->boot(); // «Find and replace»: its rules, on the finished page
		}
		if ( is_admin() ) {
			( new \TranslateRocket\Admin\FindReplacePage() )->register();
			( new \TranslateRocket\Admin\PageRulesPage() )->register();
			( new \TranslateRocket\Admin\NavMenuSwitcher() )->register(); // 1.8.21: «Language switcher» in Appearance → Menus
			( new \TranslateRocket\Admin\ExternalAiPage() )->register(); // 1.8.21: translate with ChatGPT, Gemini, Claude… through a file
		}
		// The site search in every language (14/10/2026): its index follows saves made over REST too, like Rescan.
		if ( ! $coexist ) {
			( new \TranslateRocket\Frontend\Search() )->register();
		}
		// Same reason for the page cache: a page edited in the block editor is
		// saved over REST, and until 1.4.4 the cached translated page survived
		// the edit (visitors kept seeing the old text for up to six hours).
		add_action( 'save_post', array( 'TranslateRocket\\Cache', 'post_changed' ), 10, 2 );
		// Proxy Cache Purge (Varnish) empties its whole cache on the events it is told about (1.8.6).
		add_filter(
			'varnish_http_purge_events_full',
			static function ( $events ) {
				$events   = (array) $events;
				$events[] = 'trrocket_varnish_purge_all';
				return $events;
			}
		);
		add_action( 'deleted_post', array( 'TranslateRocket\\Cache', 'post_changed' ), 10, 2 );
		add_action( 'trashed_post', array( 'TranslateRocket\\Cache', 'post_changed' ) );
		add_action( 'untrashed_post', array( 'TranslateRocket\\Cache', 'post_changed' ) );
		// Text that is on every page and is saved outside the post screens: block
		// widgets (REST), the customizer, menus, products edited through the store API.
		foreach ( array( 'rest_after_save_widget', 'customize_save_after', 'wp_update_nav_menu', 'woocommerce_update_product', 'woocommerce_new_product', 'switch_theme' ) as $gancio ) {
			add_action( $gancio, array( 'TranslateRocket\\Cache', 'content_changed' ) );
		}
		// 23/12/2026: maintenance / coming soon switched on or off changes every page at once.
		add_action( 'updated_option', array( 'TranslateRocket\\Cache', 'switch_changed' ) );
		add_action( 'added_option', array( 'TranslateRocket\\Cache', 'switch_changed' ) );
		// WP Rocket asks multilingual plugins it does not know through filters: answer
		// them, or it takes the site for single-language (see Integrations\WpRocket).
		( new \TranslateRocket\Integrations\WpRocket() )->boot();
		( new \TranslateRocket\Integrations\ArubaHiSpeed() )->boot(); // 1.8.8: translated pages out of Aruba's cache too
		( new \TranslateRocket\Integrations\WoodMart() )->boot(); // 1.8.8: mega menus cached per language
		\TranslateRocket\Integrations\OEmbed::boot(); // 1.8.24: oEmbed of translated addresses
		\TranslateRocket\Integrations\Brizy::boot(); // 1.8.24: Brizy photos and links on translated pages
		\TranslateRocket\Integrations\Themify::boot(); // 1.8.26: Themify's page cache, one file per language
		\TranslateRocket\Integrations\PageCacheAddress::boot(); // 8 and 24/12/2026: file caches, one file per language
		\TranslateRocket\Integrations\SuperCache::boot(); // 1.8.86: WP Super Cache clears the translated pages of a saved post too
		\TranslateRocket\Integrations\ConsentBanners::boot(); // 1.8.18: Complianz consent on the whole site, not per language
		if ( ! $coexist ) {
			\TranslateRocket\Integrations\CartAbandonment::boot(); // 23/12/2026: cart reminders in the customer's language
		}
		\TranslateRocket\Integrations\EpsRedirects::boot(); // 23/12/2026: «301 Redirects» (EPS), rules written with a language, no loop
		\TranslateRocket\Integrations\RedirectionPlugin::boot(); // 1.8.65: Redirection's rules written with a language, no loop
		// The CDN purge (NitroPack, Cloudflare), a minute after the last change.
		add_action( Cache::REMOTE_EVENT, array( 'TranslateRocket\\Cache', 'purge_remote' ) );
		// The flush booked by background work (Labs, WP-CLI), at most every ten minutes.
		add_action( Cache::QUIET_EVENT, array( 'TranslateRocket\\Cache', 'flush_quiet_now' ) );

		// Schema upgrades must run before any code path that writes strings — the
		// front-end collection pass included (an admin can browse the site before
		// ever opening wp-admin after an update). The check is one autoloaded
		// option compare, so it's safe to run on every request.
		Database::maybe_upgrade();

		// Sempre, non solo in bacheca: il modulo dei ticket risponde alla verifica
		// del sito di supporto su una richiesta pubblica, e i suoi ganci wp_ajax_
		// scattano comunque solo su admin-ajax.
		( new \TranslateRocket\Admin\Ticket() )->register();

		if ( is_admin() ) {
			// Front-end-originated AJAX (e.g. WooCommerce cart fragments) runs through
			// admin-ajax; switch its locale and translate Woo fragments so they come
			// back in the visitor's language.
			if ( ! $coexist && Router::is_frontend_ajax() ) {
				( new \TranslateRocket\Frontend\Locale() )->boot();
				( new \TranslateRocket\Frontend\WooCommerce() )->boot();
				// «Load more», filters, quick views: the content they return.
				( new \TranslateRocket\Frontend\AjaxContent() )->boot();
			} elseif ( ! $coexist ) {
				// The shop manager marks an order «Completed», adds a note for the
				// customer, resends an e-mail: all from wp-admin. Without this the
				// e-mail left untranslated whatever language the order was placed in
				// (28/09/2026). Only the e-mail and order parts run here: boot() stops
				// before the page ones, the admin being in the default language.
				( new \TranslateRocket\Frontend\WooCommerce() )->boot();
			}
			// Forminator submits and loads forms through admin-ajax: its messages and
			// e-mail notifications follow the language of the page the form is on
			// (read from a hidden field, so a missing referer doesn't matter).
			if ( ! $coexist && wp_doing_ajax() ) {
				( new \TranslateRocket\Frontend\Forminator() )->boot();
				// WPForms, Fluent Forms and Ninja Forms send through admin-ajax: their e-mail to the visitor follows the page's language.
				( new \TranslateRocket\Frontend\FormMails() )->boot();
				// 1.8.8 (WoodMart, Flatsome, Porto: live search on admin-ajax): what the visitor types in their
				// language finds the pages, as the search page does.
				( new \TranslateRocket\Frontend\SearchWiden() )->boot();
			}
			$this->admin = new Admin();
			$this->admin->register();
			( new \TranslateRocket\Admin\MetaBox() )->register();
			( new \TranslateRocket\Admin\UpdateNotice() )->register(); // a newer TranslateRocket or Labs, said on the plugin's screens
			( new \TranslateRocket\Admin\VisibilityBox() )->register();
			( new \TranslateRocket\Admin\CopyAdmin() )->register();
			( new \TranslateRocket\Admin\CopyCleanupAdmin() )->register();
			( new \TranslateRocket\Admin\EditorButton() )->register();
			( new \TranslateRocket\Admin\PublishWait() )->register(); // 23/12/2026: «Publish when translated»
			// 1.8.79 (9/12/2026): «Convert to another language» — the translation written into the page itself.
			( new \TranslateRocket\Admin\ConvertBox() )->register();
			( new \TranslateRocket\Admin\Growth() )->register();
			// On the plugin's screens: one notice of ours at a time, other plugins' folded (5/10/2026).
			( new \TranslateRocket\Admin\NoticeTidy() )->register();
			// 1.7.4: once, to whoever still has the floating switcher: «put the languages in your menu» (6/10/2026).
			( new \TranslateRocket\Admin\MenuNews() )->register();
			( new \TranslateRocket\Admin\LabsPromo() )->register();
			( new \TranslateRocket\Admin\PremiumNote() )->register();
			( new \TranslateRocket\Admin\AutoPage() )->register(); // 9/10/2026: «Automatic translation»
			// La lingua delle schermate del plugin, scelta da ciascun utente (3/10/2026).
			( new \TranslateRocket\Admin\PluginLanguage() )->register();
			// Una domanda sola a chi disattiva: e' l'unico modo di sapere perche' se ne va.
			( new \TranslateRocket\Admin\Farewell() )->register();
			// L'elenco dei passi sta in un transient di 5 minuti: va dimenticato appena
			// cambia qualcosa che puo' averne chiuso o aperto uno, altrimenti il pannello
			// dice cose vecchie proprio dopo che hai agito.
			foreach ( array( 'update_option_trrocket_settings', 'add_option_trrocket_settings', 'trrocket_after_import' ) as $quando ) {
				add_action( $quando, array( '\\TranslateRocket\\Admin\\NextSteps', 'forget' ), 10, 0 );
			}
			( new \TranslateRocket\Admin\BrowserEngine() )->register();
			( new \TranslateRocket\Admin\OneClick() )->register(); // 5/11/2026: «Translate my site», one button
			( new \TranslateRocket\Admin\View() )->register(); // 1.8.8: Simple / Advanced
			( new \TranslateRocket\Admin\ExplanationsPage() )->register(); // word explanations
			( new \TranslateRocket\Admin\CountdownPage() )->register(); // 24/12/2026: countdown
			( new \TranslateRocket\Admin\SuggestionsPage() )->register(); // what visitors suggest
			( new \TranslateRocket\Admin\QrPage() )->register(); // 24/12/2026: QR code of the page
			( new \TranslateRocket\Admin\SearchPage() )->register(); // 1.8.8: the search box, its own screen with profiles
		} elseif ( $coexist ) {
			// Side by side: nothing reaches visitors. Only the administrator's
			// string collection while browsing, and ?trr-preview=xx pages.
			( new \TranslateRocket\Frontend\Engine() )->boot();
		} else {
			// Preview mode: if translations are for administrators only, bounce
			// other visitors off language URLs before anything else runs.
			( new \TranslateRocket\Frontend\Preview() )->boot();
			// Front end: enforce per-page language visibility before anything else.
			( new \TranslateRocket\Frontend\Visibility() )->boot();
			// Serve an independent page copy (if one is active) in place of runtime
			// translation — must boot before the Engine so its stand-down check holds.
			( new \TranslateRocket\Frontend\CopyServer() )->boot();
			// Old addresses of Polylang/WPML/Bogo pages tidied up after an import -> 301.
			( new \TranslateRocket\Frontend\MovedCopies() )->boot();
			// Word explanations: marks the words in the finished page, outside the engine's work.
			( new \TranslateRocket\Frontend\Explain() )->boot();
			// «Suggest a better translation»: the button on translated pages, and its answers.
			( new \TranslateRocket\Frontend\SuggestButton() )->boot();
			// «Translated automatically · Show original» under the reviews (off until the owner turns it on).
			( new \TranslateRocket\Frontend\ReviewNote() )->boot();
			// Detect strings (admin) and replace them per language.
			( new \TranslateRocket\Frontend\Engine() )->boot();
			// Interface (menus, buttons, theme/plugin labels): use WordPress' own
			// translations by switching the locale on translated pages.
			( new \TranslateRocket\Frontend\Locale() )->boot();
			// WooCommerce: translate JS-localised strings + AJAX cart fragments.
			( new \TranslateRocket\Frontend\WooCommerce() )->boot();
			// Search on /it/ finds what the visitor typed in Italian.
			( new \TranslateRocket\Frontend\SearchWiden() )->boot();
			// Blocks and headless themes fetching content from /wp-json for a translated page.
			( new \TranslateRocket\Frontend\RestContent() )->boot();
			// Plugins' own AJAX addresses (WP Job Manager's /jm-ajax/…): the list they return.
			if ( Router::is_ajax_endpoint() || \TranslateRocket\Frontend\AjaxContent::is_page_request_flag() || isset( $_GET['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				( new \TranslateRocket\Frontend\AjaxContent() )->boot();
			}
			// /it/feed/: titles, excerpts and bodies translated in the RSS/Atom XML.
			( new \TranslateRocket\Frontend\Feed() )->boot();
			// Someone who signs up on /it/ gets WordPress' own e-mails (new account,
			// password reset) in Italian: WordPress reads the user's locale for them.
			add_action( 'user_register', array( '\\TranslateRocket\\Frontend\\Locale', 'remember_user_language' ), 10, 1 );
			// SEOPress and All in One SEO: canonical, og:url and og:locale of the
			// translated page, our sitemap in their index.
			( new \TranslateRocket\Integrations\Seo() )->boot();
			// Ninja Forms draws its fields from JSON: translated before the JSON is written.
			( new \TranslateRocket\Integrations\NinjaForms() )->boot();
			// Form plugins: translate JS-inserted validation/notice messages.
			( new \TranslateRocket\Frontend\Forms() )->boot();
			// Forminator: hidden language field, server messages, e-mail notifications.
			( new \TranslateRocket\Frontend\Forminator() )->boot();
			// Form e-mails to the visitor in the visitor's language (CF7, WPForms, Fluent, Ninja, Formidable, Everest, SureForms).
			( new \TranslateRocket\Frontend\FormMails() )->boot();
			// Multilingual XML sitemap (hreflang alternates for every language).
			( new \TranslateRocket\Frontend\Sitemap() )->boot();
			// Optional first-visit redirect to the visitor's browser language.
			( new \TranslateRocket\Frontend\Redirect() )->boot();
			// Gli ottimizzatori vanno avvisati di non toccare i nostri script: vedi Optimizers.
			( new \TranslateRocket\Frontend\Optimizers() )->boot();
		}
	}

	/**
	 * Access the language router.
	 */
	public function router(): Router {
		if ( null === $this->router ) {
			$this->router = new Router();
		}
		return $this->router;
	}

	/**
	 * Cache-busting version for an asset (its file modification time), so
	 * updated CSS/JS is always picked up instead of a stale cached copy.
	 */
	public static function asset_ver( string $relative ): string {
		$file = TRROCKET_PATH . $relative;
		return file_exists( $file ) ? (string) filemtime( $file ) : TRROCKET_VERSION;
	}
}
