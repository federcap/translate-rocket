<?php
/**
 * Preview mode (soft launch): serve translations to administrators only.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Plugin;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * When the "Who sees the translations" setting is "admins", the translated
 * site stays fully browsable for administrators (so an import or a batch of
 * new translations can be reviewed on the real rendered pages) while every
 * other visitor keeps seeing the default language only: language URLs
 * redirect to their default-language equivalent, the switcher and the
 * hreflang/sitemap signals are withheld. Flipping the setting back to
 * "everyone" publishes the translations instantly.
 *
 * The same machinery serves a second, narrower case: a language the owner has
 * added but not published yet. That one language behaves exactly like preview
 * mode - hidden from the switcher, the sitemap and hreflang, its URLs sending
 * visitors to the default language - while the rest of the site is public as
 * usual.
 */
class Preview {

	/**
	 * Are translations hidden from the current viewer?
	 *
	 * True only when preview mode is on AND the viewer lacks the preview
	 * capability (filterable, so e.g. editors can be allowed to review too).
	 */
	public static function hidden(): bool {
		// Side by side with another translation plugin: nothing of TranslateRocket
		// reaches the public site — no switcher, hreflang, sitemap or redirect — for
		// anyone. The administrator previews through ?trr-preview=xx instead.
		if ( \TranslateRocket\Coexistence::on() ) {
			return true;
		}
		$settings = Settings::get();
		// The other plugin has just gone, maybe without any admin request yet
		// (WP-CLI, a folder removed): administrators only, until "Go online" —
		// the state Coexistence::takeover() records as soon as it runs.
		$pending_takeover = get_option( \TranslateRocket\Coexistence::SEEN ) && empty( \TranslateRocket\Coexistence::active() );
		if ( 'admins' !== ( $settings['serve_mode'] ?? 'everyone' ) && ! $pending_takeover ) {
			return false;
		}
		/**
		 * Capability required to see translations while preview mode is on.
		 *
		 * @param string $capability Defaults to 'manage_options'.
		 */
		$cap = apply_filters( 'trrocket_preview_capability', 'manage_options' );
		return ! current_user_can( $cap );
	}

	/**
	 * Is the language of THIS request one the viewer is not allowed to see?
	 *
	 * Two different things end up here:
	 *  - preview mode, which hides every translation from everyone but the
	 *    reviewer;
	 *  - a single language switched off while it is being translated.
	 *
	 * Both mean the same for a visitor: this page is not published yet.
	 */
	public static function language_blocked(): bool {
		if ( self::hidden() ) {
			return true;
		}
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		if ( $router->is_default( $lang ) || ! $router->is_offline( $lang ) ) {
			return false;
		}
		/** This filter is documented above. */
		$cap = apply_filters( 'trrocket_preview_capability', 'manage_options' );
		return ! current_user_can( $cap );
	}

	/**
	 * Whether preview mode is enabled at all (regardless of viewer).
	 */
	public static function enabled(): bool {
		return 'admins' === ( Settings::get()['serve_mode'] ?? 'everyone' );
	}

	/**
	 * Hook into the front end.
	 */
	public function boot(): void {
		// Side by side the language URLs are the other plugin's: nothing to bounce.
		if ( is_admin() || \TranslateRocket\Coexistence::on() ) {
			return;
		}
		// Priority -1: before Visibility (0), the Engine and its page cache (1)
		// and the browser-language Redirect (1), so a hidden viewer never
		// receives translated output from any of them.
		add_action( 'template_redirect', array( $this, 'enforce' ), -1 );
		add_action( 'wp_footer', array( $this, 'offline_bar' ), 1000 );
	}

	/**
	 * 1.8.63 (28/11/2026, the 88,695-sentence shop: the administrator opened /it/ while the run was at 5%, saw the
	 * pages nearly all in English and nothing said they were a private preview): on a language still offline, a small
	 * bar tells the administrator that visitors do not see it yet.
	 */
	public function offline_bar(): void {
		if ( ! is_user_logged_in() || isset( $_GET['trr-edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only
			return;
		}
		$router = Plugin::instance()->router();
		$lang   = $router->current_language();
		if ( $router->is_default( $lang ) || ! $router->is_offline( $lang ) ) {
			return;
		}
		/** This filter is documented above. */
		if ( ! current_user_can( apply_filters( 'trrocket_preview_capability', 'manage_options' ) ) ) {
			return;
		}
		$label = \TranslateRocket\Languages::label( $lang );
		// In the administrator's own language, not the page's (on /es/ an Italian owner reads it in Italian): the page
		// runs in Spanish, so the owner's catalogue is read here directly — the plugin language chosen, else the profile.
		$ul = \TranslateRocket\Admin\PluginLanguage::chosen();
		$ul = '' !== $ul ? $ul : get_user_locale();
		$ul = 'ja' === $ul ? 'ja_JP' : $ul;
		$mo = null;
		if ( 'en_US' !== $ul && is_readable( TRROCKET_PATH . 'languages/translate-rocket-' . $ul . '.mo' ) ) {
			require_once ABSPATH . WPINC . '/pomo/mo.php';
			$mo = new \MO();
			if ( ! $mo->import_from_file( TRROCKET_PATH . 'languages/translate-rocket-' . $ul . '.mo' ) ) {
				$mo = null;
			}
		}
		$t = static function ( string $s ) use ( $mo ): string {
			return $mo ? (string) $mo->translate( $s ) : $s;
		};
		echo '<div class="notranslate" translate="no" data-no-translation data-trrocket="offline-bar" style="position:fixed;left:12px;bottom:12px;z-index:99998;max-width:min(420px,calc(100vw - 24px));padding:10px 14px;border-radius:8px;background:#1d2327;color:#fff;font:13px/1.45 system-ui,-apple-system,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,.25)">'
			. '👁️ ' . esc_html(
				sprintf(
					$t( 'Preview: %s is not online yet. Only you see this page in this language; visitors still get your site as before.' ),
					$label
				)
			)
			. ' <a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket' ) ) . '" style="color:#9ec2ff">' . esc_html( $t( 'Translate my site' ) ) . '</a></div>';
	}

	/**
	 * Send hidden viewers from a language URL to its default-language page.
	 */
	public function enforce(): void {
		// Non solo la modalita' anteprima: anche una singola lingua tenuta
		// offline mentre la si traduce.
		if ( ! self::language_blocked() ) {
			return;
		}
		$router = Plugin::instance()->router();
		if ( $router->is_default( $router->current_language() ) ) {
			return;
		}

		// Singular pages may have been reached via a translated slug: build the
		// destination from the post's canonical (default-language) permalink so
		// the redirect never lands on a 404.
		$target = '';
		if ( function_exists( 'is_singular' ) && is_singular() ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id > 0 ) {
				$target = rtrim( (string) get_option( 'home' ), '/' ) . $router->canonical_path( $post_id );
			}
		}
		if ( '' === $target ) {
			$target = $router->url_for_language( $router->default_language() );
		}

		// This bounce lasts only until «Go online»: no cache may keep it, or the
		// language would still bounce visitors after it is published (cache cases
		// 14-15, 25/9/2026).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'TranslateRocket: language not published yet' );
		wp_safe_redirect( $target, 302 );
		exit;
	}
}
