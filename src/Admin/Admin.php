<?php
/**
 * Admin area controller.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Settings;
use TranslateRocket\Languages;
use TranslateRocket\Strings;
use TranslateRocket\Slugs;
use TranslateRocket\Translator;
use TranslateRocket\Providers\Registry;
use TranslateRocket\Importers\Importers;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin menu, settings form and the page-by-page translation editor.
 */
class Admin {

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_menu', array( $this, 'tidy_menu' ), 999 );
		add_action( 'admin_head', array( $this, 'menu_style' ) );
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_translations' ) );
		add_action( 'admin_init', array( $this, 'maybe_import_translations' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_ai_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_auto_translate' ) );
		add_action( 'admin_init', array( $this, 'maybe_delete_page_translations' ) );
		add_action( 'admin_init', array( $this, 'maybe_forget_page' ) );
		add_action( 'admin_init', array( $this, 'maybe_undo_reset' ) );
		add_action( 'admin_init', array( $this, 'maybe_import_external' ) );
		add_action( 'admin_init', array( $this, 'maybe_export_csv' ) );
		add_action( 'admin_init', array( $this, 'maybe_import_csv' ) );
		add_action( 'admin_init', array( $this, 'maybe_import_weglot' ) );
		add_action( 'admin_init', array( $this, 'maybe_export_tmx' ) );
		add_action( 'admin_init', array( $this, 'maybe_import_tmx' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_switcher' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_exclusions' ) );
		add_action( 'admin_init', array( $this, 'maybe_keep_as_is' ) );
		add_action( 'admin_init', array( $this, 'maybe_retranslate_terms' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_memory' ) );
		add_action( 'admin_post_trrocket_auto_updates', array( NextSteps::class, 'auto_updates' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_trrocket_models', array( $this, 'ajax_models' ) );
		add_action( 'wp_ajax_trrocket_translate_step', array( $this, 'ajax_translate_step' ) );
		add_action( 'wp_ajax_trrocket_stop_all', array( $this, 'ajax_stop_all' ) ); // 7/11/2026: «Interrompi» next to the hourglass
		add_action( 'wp_ajax_trrocket_mm_email', array( $this, 'ajax_mm_email' ) );
		add_action( 'wp_ajax_trrocket_sw_preview', array( $this, 'ajax_switcher_preview' ) );
		add_action( 'wp_ajax_trrocket_scan_urls', array( $this, 'ajax_scan_urls' ) );
		add_action( 'wp_ajax_trrocket_pages_rows', array( $this, 'ajax_pages_rows' ) );
		add_action( 'wp_ajax_trrocket_more_rows', array( $this, 'ajax_more_rows' ) ); // 17/12/2026: «Load more» of the long lists
		add_action( 'wp_ajax_trrocket_sw_try', array( $this, 'ajax_switcher_try' ) );
		add_action( 'wp_ajax_trrocket_gt', array( $this, 'ajax_gt' ) );
		add_action( 'wp_ajax_trrocket_deepl_usage', array( $this, 'ajax_deepl_usage' ) );
		add_action( 'wp_ajax_trrocket_test_provider', array( $this, 'ajax_test_provider' ) );
		add_action( 'wp_ajax_trrocket_reach', array( $this, 'ajax_reach' ) ); // 15/11/2026: can this server reach the engine?
		add_action( 'wp_ajax_trrocket_try_free_key', array( $this, 'ajax_try_free_key' ) );
		add_action( 'admin_init', array( $this, 'maybe_clear_log' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_wizard' ) );
		add_action( 'admin_init', array( $this, 'maybe_wizard_redirect' ) );
		// Editing a page's content drops the page cache: hooked in Plugin::boot()
		// (Cache::post_changed), because the block editor saves over REST.
		// Standing reminder while translations are in admin-only preview mode.
		add_action( 'admin_notices', array( $this, 'preview_mode_notice' ) );
		add_action( 'admin_notices', array( $this, 'provider_down_notice' ) );
		OwnServerCard::boot();
		( new WordPressKey() )->register(); // 23/12/2026: the AI key saved in WordPress 7.0+
		add_action( 'admin_notices', array( $this, 'changed_pages_notice' ) );
		add_action( 'in_admin_header', array( $this, 'quiet_wizard' ) );
		add_action( 'admin_init', array( $this, 'maybe_dismiss_provider_notice' ) );
	}

	/**
	 * Site-wide admin reminder that preview mode is on — without it, a site
	 * could silently stay "translated for admins only" forever.
	 */
	public function preview_mode_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! \TranslateRocket\Frontend\Preview::enabled() ) {
			return;
		}
		// Just after the other translation plugin was deactivated, Coexistence shows
		// the "go online" step instead: one banner, not two saying the same thing.
		if ( get_option( \TranslateRocket\Coexistence::PENDING ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning" data-trrocket="preview"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'TranslateRocket preview mode is on.', 'translate-rocket' ),
			esc_html__( 'Only administrators can see the translations — visitors get the default language. When you are happy with the result, switch visibility back to "Everyone" to publish.', 'translate-rocket' ),
			esc_url( admin_url( 'admin.php?page=translate-rocket' ) ),
			esc_html__( 'Open settings', 'translate-rocket' )
		);
	}

	/**
	 * Pages edited after the engine last read them.
	 *
	 * Text is detected while a logged-in administrator looks at a page. Edit a
	 * page in the block editor, never open it again, and its new sentences are
	 * never collected: they do not show up among the strings to translate, and
	 * on the translated pages that text quietly stays in the source language.
	 * Nothing used to say so. Now it does.
	 */
	public function changed_pages_notice(): void {
		// Only on the plugin's screens: it used to follow the person into Posts, WooCommerce and the
		// Dashboard after every edit (5/10/2026). «Next steps» and the Translations page say it too.
		if ( ! current_user_can( 'manage_options' ) || ! NoticeTidy::ours() ) {
			return;
		}
		// 14/10/2026 (visual check: three notices before every page, on a phone the title only half-way down):
		// the changed pages are a thing to do, counted in «N things waiting for you» on every screen and listed
		// in «Next steps». The whole notice stays only on Translations, where «Scan site» is.
		$schermata = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $schermata || false === strpos( (string) $schermata->id, 'translate-rocket-strings' ) ) {
			return;
		}
		$quante = \TranslateRocket\Rescan::count();
		if ( $quante < 1 ) {
			return;
		}
		$nomi = array();
		foreach ( array_slice( \TranslateRocket\Rescan::pending_alive(), 0, 3 ) as $id ) {
			$nomi[] = get_the_title( $id );
		}
		$elenco = implode( ', ', array_filter( $nomi ) );
		if ( $quante > count( $nomi ) ) {
			$elenco .= ' …';
		}
		printf(
			'<div class="notice notice-warning" data-trrocket="changed"><p><strong>%s</strong> %s<br><em>%s</em> <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: how many pages were edited. */
					_n(
						'%d page changed since TranslateRocket last read it.',
						'%d pages changed since TranslateRocket last read them.',
						$quante,
						'translate-rocket'
					),
					$quante
				)
			),
			// 5/10/2026: one sentence, not three lines (on a phone the notice took six).
			esc_html__( 'Their new text is not in your translations yet.', 'translate-rocket' ),
			esc_html( $elenco ),
			esc_url( admin_url( 'admin.php?page=translate-rocket-strings' ) ),
			esc_html__( 'Scan them now', 'translate-rocket' )
		);
	}

	/**
	 * Warn when an AI provider was retired mid-run (exhausted quota, refused
	 * key): the fallback chain keeps translating silently, so without this
	 * notice nobody would notice the switch. Set in Translator::first_ok().
	 */
	public function provider_down_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// 14/10/2026 (globaltoolszone): only on TranslateRocket's own screens, not on Plugins, Posts and every
		// other page of the dashboard.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'translate-rocket' ) ) {
			return;
		}
		foreach ( Registry::all() as $provider ) {
			$reason = get_transient( 'trrocket_provider_down_' . $provider->id() );
			if ( ! is_string( $reason ) || '' === $reason ) {
				continue;
			}
			$dismiss = wp_nonce_url(
				add_query_arg( 'trrocket_dismiss_provider', $provider->id() ),
				'trrocket_dismiss_provider_' . $provider->id()
			);
			// The provider's own words (in English, with its account codes) go under «Technical details».
			$plain = self::shown_error( $reason );
			printf(
				'<div class="notice notice-warning" data-trrocket="provider-down"><p><strong>%s</strong> %s<br>%s <a href="%s">%s</a></p>%s</div>',
				/* translators: %s: provider name (e.g. DeepL). */
				esc_html( sprintf( __( '%s is unavailable.', 'translate-rocket' ), $provider->label() ) ),
				esc_html__( 'Automatic translation is falling back to the next provider in your chain (or stopping if there is none).', 'translate-rocket' ),
				esc_html( $plain ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'translate-rocket' ),
				$plain !== $reason ? '<details class="trr-err-details"><summary>' . esc_html__( 'Technical details', 'translate-rocket' ) . '</summary><code>' . esc_html( $reason ) . '</code></details>' : ''
			);
		}
	}

	/**
	 * Clear a provider-down notice when its Dismiss link is clicked.
	 */
	public function maybe_dismiss_provider_notice(): void {
		if ( ! isset( $_GET['trrocket_dismiss_provider'], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pid = sanitize_key( wp_unslash( $_GET['trrocket_dismiss_provider'] ) );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'trrocket_dismiss_provider_' . $pid ) ) {
			return;
		}
		delete_transient( 'trrocket_provider_down_' . $pid );
		// Remember the dismissal for 12h so an in-progress job that keeps hitting
		// the dead provider doesn't re-raise the notice on its next run.
		set_transient( 'trrocket_provider_down_ack_' . $pid, 1, 12 * HOUR_IN_SECONDS );
		wp_safe_redirect( remove_query_arg( array( 'trrocket_dismiss_provider', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * AJAX: quick one-click Google translation for the dashboard editor (free,
	 * server-side). Returns the translation for the browser to drop into a field.
	 */
	public function ajax_gt(): void {
		check_ajax_referer( 'trrocket_gt', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ), 403 );
		}
		if ( ! \TranslateRocket\GoogleFree::auto_enabled() ) {
			wp_send_json_error( array( 'error' => 'disabled' ) );
		}
		$text = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$lang = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( '' === $text || ! in_array( $lang, $targets, true ) ) {
			wp_send_json_error( array( 'error' => 'invalid' ) );
		}
		$source = (string) ( Settings::get()['source_language'] ?? 'en' );
		$tr     = \TranslateRocket\GoogleFree::translate( $text, $source, $lang );
		if ( false !== $tr ) {
			wp_send_json_success( array( 'translation' => $tr ) );
		}
		wp_send_json_error( array( 'error' => __( 'Google Translate is unavailable right now.', 'translate-rocket' ) ) );
	}

	/**
	 * The side menu keeps the screens used most (5/10/2026): it listed thirteen items that only
	 * repeated the buttons at the top of every screen of the plugin. The other screens stay where
	 * they were, same address, one click away from those buttons.
	 */
	public function tidy_menu(): void {
		global $submenu;
		// Hidden, not removed: WordPress refuses a page whose menu item is gone («Sorry, you are not
		// allowed to access this page» — seen by collaudo-menu-laterale before shipping). The items stay
		// registered and a style keeps them out of sight (see menu_style()).
		// The first item repeated the plugin's name: it is the Languages screen.
		if ( isset( $submenu['translate-rocket'] ) && is_array( $submenu['translate-rocket'] ) ) {
			foreach ( $submenu['translate-rocket'] as $i => $item ) {
				if ( isset( $item[2] ) && 'translate-rocket' === $item[2] ) {
					$submenu['translate-rocket'][ $i ][0] = __( 'Languages', 'translate-rocket' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				}
			}
		}
	}

	/**
	 * Flag + name as HTML. The flag is the plugin's own SVG: an emoji flag shows as two
	 * letters («GB») in Chrome and Edge on Windows, where most of our users are.
	 *
	 * @param string $code Language code.
	 */
	public static function lang_html( string $code ): string {
		return '<span class="trrocket-flag">' . \TranslateRocket\Flags::html( $code, Languages::flag( $code ) ) . '</span> ' . esc_html( Languages::label( $code ) );
	}

	/**
	 * Lower case that never breaks UTF-8. On PHP 7, strtolower() follows the server's locale and,
	 * with a single-byte one, rewrites the bytes of «Српски» or «日本語»: esc_attr() then drops the
	 * broken text and the search finds nothing (seen on the PHP 7.4 bench, 5/10/2026).
	 *
	 * @param string $s Text.
	 */
	public static function lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtr( $s, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
	}

	/**
	 * The top-level items of the site's menus (classic menus in a location, Navigation
	 * menus of a block theme): the languages can go right after one of them.
	 *
	 * @return string[]
	 */
	public static function switcher_menu_labels(): array {
		$out = array();
		foreach ( (array) get_nav_menu_locations() as $menu_id ) {
			foreach ( (array) wp_get_nav_menu_items( (int) $menu_id ) as $it ) {
				if ( is_object( $it ) && 0 === (int) $it->menu_item_parent ) {
					$out[] = (string) $it->title;
				}
			}
		}
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 20 ) ) as $nav ) {
				foreach ( parse_blocks( (string) $nav->post_content ) as $b ) {
					if ( in_array( $b['blockName'] ?? '', array( 'core/navigation-link', 'core/navigation-submenu' ), true ) && ! empty( $b['attrs']['label'] ) ) {
						$out[] = (string) $b['attrs']['label'];
					} elseif ( 'core/home-link' === ( $b['blockName'] ?? '' ) ) {
						$out[] = (string) ( $b['attrs']['label'] ?? __( 'Home' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- the core label.
					}
				}
			}
		}
		$out = array_map(
			static function ( $x ) {
				return trim( html_entity_decode( wp_strip_all_tags( $x ), ENT_QUOTES, 'UTF-8' ) );
			},
			$out
		);
		return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
	}

	/**
	 * The menus the switcher can go in, for the Switcher page: «Automatic» first, then the
	 * theme's menu locations, then (block themes) the Navigation menus.
	 *
	 * @return array<string,string>
	 */
	public static function switcher_menu_choices(): array {
		$locs = \TranslateRocket\Frontend\Switcher::menu_locations();
		$navs = array();
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 20, 'orderby' => 'date', 'order' => 'ASC' ) ) as $nav ) {
				/* translators: %s: name of a Navigation menu of a block theme. */
				$navs[ 'nav:' . $nav->ID ] = sprintf( __( 'Navigation menu «%s»', 'translate-rocket' ), get_the_title( $nav ) ?: '#' . $nav->ID );
			}
		}
		$out  = array();
		$auto = \TranslateRocket\Frontend\Switcher::auto_location();
		if ( '' !== $auto ) {
			/* translators: %s: the menu chosen automatically. */
			$out['auto'] = sprintf( __( 'Automatic: %s', 'translate-rocket' ), $locs[ $auto ] );
		} elseif ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$out['auto'] = __( 'Automatic: the Navigation block of your header', 'translate-rocket' );
		}
		return $out ? array_merge( $out, $locs, $navs ) : array();
	}

	/**
	 * The words a language is found by: its own name, its English name, its code.
	 *
	 * @param string $code Language code.
	 * @param array  $info Native name, English name, flag.
	 */
	public static function lang_search_text( string $code, array $info ): string {
		return self::lower( trim( (string) ( $info[0] ?? '' ) . ' ' . (string) ( $info[1] ?? '' ) . ' ' . $code ) );
	}

	/**
	 * The English name next to the native one, when they differ: «Српски» alone tells
	 * nothing to whoever does not read Cyrillic (77 languages since 5/10/2026).
	 *
	 * @param array $info Native name, English name, flag.
	 */
	public static function lang_english( array $info ): void {
		$en = (string) ( $info[1] ?? '' );
		if ( '' !== $en && 0 !== strcasecmp( $en, (string) ( $info[0] ?? '' ) ) ) {
			echo ' <span class="trr-lang-en">' . esc_html( $en ) . '</span>';
		}
	}

	/**
	 * «Српски (Serbian)» for a drop-down, where markup cannot go.
	 *
	 * @param array $info Native name, English name, flag.
	 */
	public static function lang_option_label( array $info ): string {
		$en = (string) ( $info[1] ?? '' );
		return ( '' !== $en && 0 !== strcasecmp( $en, (string) ( $info[0] ?? '' ) ) ) ? $info[0] . ' (' . $en . ')' : (string) $info[0];
	}

	/**
	 * A box that filters the language grid that follows it, as you type.
	 */
	public static function lang_search_box(): void {
		echo '<p class="trr-lang-cerca"><input type="search" class="trr-lang-cerca-in" placeholder="' . esc_attr__( 'Find a language…', 'translate-rocket' ) . '" aria-label="' . esc_attr__( 'Find a language…', 'translate-rocket' ) . '" autocomplete="off" />'
			. ' <span class="trr-lang-cerca-nulla" hidden>' . esc_html__( 'No language matches.', 'translate-rocket' ) . '</span></p>';
		static $script = false;
		if ( $script ) {
			return;
		}
		$script = true;
		?>
		<script>
		( function () {
			// 13/11/2026 (bench, Chrome on a fresh install): the browser's own autofill once wrote the WordPress user
			// name in this box — the wizard has key fields of type «password» right after it — so the list showed
			// «No language matches» and nothing could be picked. Text that arrives in a box nobody has entered yet is
			// taken out again; once somebody has clicked or tabbed into the box, whatever is in it is theirs.
			var typed = false;
			[ 'focusin', 'pointerdown', 'keydown', 'paste', 'drop', 'compositionstart' ].forEach( function ( e ) {
				document.addEventListener( e, function ( ev ) {
					if ( ev.target && ev.target.classList && ev.target.classList.contains( 'trr-lang-cerca-in' ) ) { typed = true; }
				}, true );
			} );
			function unfill() {
				if ( typed ) { return; }
				document.querySelectorAll( '.trr-lang-cerca-in' ).forEach( function ( box ) {
					if ( '' !== box.value ) {
						box.value = '';
						box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					}
				} );
			}
			[ 0, 300, 1000, 2500, 6000 ].forEach( function ( ms ) { setTimeout( unfill, ms ); } );
			document.addEventListener( 'change', function ( ev ) {
				if ( ev.target && ev.target.classList && ev.target.classList.contains( 'trr-lang-cerca-in' ) ) { unfill(); }
			} );
			document.addEventListener( 'input', function ( ev ) {
				var box = ev.target;
				if ( ! box.classList || ! box.classList.contains( 'trr-lang-cerca-in' ) ) { return; }
				var grid = box.closest( 'p' ).nextElementSibling;
				while ( grid && ! grid.classList.contains( 'trrocket-lang-grid' ) ) { grid = grid.nextElementSibling; }
				if ( ! grid ) { return; }
				var q = box.value.trim().toLowerCase(), shown = 0;
				// the folded lists (wizard, Languages page) open while searching — set here, the one handler that is live from the start
				grid.classList.toggle( 'is-searching', '' !== q );
				grid.querySelectorAll( '.trrocket-lang-item' ).forEach( function ( it ) {
					// the site's own language stays hidden in the wizard grid whatever is typed
					if ( it.style.display === 'none' && ! it.hasAttribute( 'data-cerca-nascosta' ) ) { return; }
					var ok = ! q || ( it.getAttribute( 'data-cerca' ) || '' ).indexOf( q ) !== -1;
					if ( ok ) { it.removeAttribute( 'data-cerca-nascosta' ); it.style.display = ''; shown++; }
					else { it.setAttribute( 'data-cerca-nascosta', '1' ); it.style.display = 'none'; }
				} );
				var none = box.closest( 'p' ).querySelector( '.trr-lang-cerca-nulla' );
				if ( none ) { none.hidden = shown > 0; }
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Screens kept out of the side menu (still open from the buttons at the top of the plugin).
	 */
	const MENU_HIDDEN = array( 'translate-rocket-next', 'translate-rocket-memory', 'translate-rocket-import', 'translate-rocket-exclusions', 'translate-rocket-copies', 'translate-rocket-diagnostics', 'translate-rocket-wizard', 'translate-rocket-help', FindReplacePage::SLUG );

	/**
	 * The style that keeps MENU_HIDDEN out of the side menu, on every admin screen (the menu is
	 * on every one). The screen being shown stays visible, so the menu never loses its place.
	 */
	public function menu_style(): void {
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$rules   = array();
		foreach ( self::MENU_HIDDEN as $slug ) {
			if ( $slug !== $current ) {
				$rules[] = '#toplevel_page_translate-rocket .wp-submenu a[href$="page=' . $slug . '"]';
			}
		}
		if ( $rules ) {
			echo '<style id="trr-menu">' . implode( ',', $rules ) . '{display:none!important}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed slugs.
		}
		if ( View::simple() ) {
			// Simple view (1.8.8): only its three screens in the side menu (and the open one), the rest under Advanced.
			$keep = array_merge( View::SIMPLE_MAIN, array( $current ) );
			$css  = '#toplevel_page_translate-rocket .wp-submenu li:not(.wp-submenu-head){display:none!important}';
			foreach ( array_unique( $keep ) as $slug ) {
				if ( '' !== $slug ) {
					$css .= '#toplevel_page_translate-rocket .wp-submenu li:has(> a[href$="page=' . $slug . '"]){display:list-item!important}';
				}
			}
			echo '<style id="trr-menu-simple">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed slugs, sanitize_key() for the open one.
		}
	}

	/**
	 * Admin menu + submenu.
	 */
	public function menu(): void {
		add_menu_page(
			__( 'TranslateRocket', 'translate-rocket' ),
			__( 'TranslateRocket', 'translate-rocket' ),
			'manage_options',
			'translate-rocket',
			array( $this, 'render_settings_page' ),
			'dashicons-translation',
			58
		);

		// Per prima, con un numero quando qualcosa aspetta: e' il faro per chi si e'
		// perso. Il conto sta in un transient, questa riga gira su OGNI pagina admin.
		try {
			$in_attesa = \TranslateRocket\Admin\NextSteps::pending();
		} catch ( \Throwable $e ) {
			$in_attesa = 0;   // senza numero, non senza menu.
		}
		add_submenu_page(
			'translate-rocket',
			__( 'What to do next', 'translate-rocket' ),
			__( 'Next steps', 'translate-rocket' ), // 1.8.8: out of the side menu (MENU_HIDDEN); the drawer on every screen leads here
			'manage_options',
			'translate-rocket-next',
			array( '\\TranslateRocket\\Admin\\NextSteps', 'page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Translations', 'translate-rocket' ),
			__( 'Translations', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-strings',
			array( $this, 'render_editor' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Translation Memory', 'translate-rocket' ),
			__( 'Memory', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-memory',
			array( $this, 'render_memory_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'AI Translation', 'translate-rocket' ),
			__( 'AI Translation', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-ai',
			array( $this, 'render_ai_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Import', 'translate-rocket' ),
			__( 'Import', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-import',
			array( $this, 'render_import_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Switcher', 'translate-rocket' ),
			__( 'Switcher', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-switcher',
			array( $this, 'render_switcher_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Exclusions', 'translate-rocket' ),
			__( 'Exclusions', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-exclusions',
			array( $this, 'render_exclusions_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Independent copies', 'translate-rocket' ),
			__( 'Independent copies', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-copies',
			array( $this, 'render_copies_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Diagnostics', 'translate-rocket' ),
			__( 'Diagnostics', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-diagnostics',
			array( $this, 'render_diagnostics_page' )
		);

		add_submenu_page(
			'translate-rocket',
			__( 'Setup wizard', 'translate-rocket' ),
			__( 'Setup wizard', 'translate-rocket' ),
			'manage_options',
			'translate-rocket-wizard',
			array( $this, 'render_wizard_page' )
		);
	}

	/**
	 * After activation, send the admin to the setup wizard once.
	 */
	public function maybe_wizard_redirect(): void {
		if ( ! get_transient( 'trrocket_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'trrocket_activation_redirect' );
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=translate-rocket-wizard' ) );
		exit;
	}

	/**
	 * Enqueue admin CSS on our pages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( string $hook ): void {
		if ( false === strpos( $hook, 'translate-rocket' ) ) {
			return;
		}
		wp_enqueue_style(
			'trrocket-admin',
			TRROCKET_URL . 'assets/css/admin.css',
			array(),
			\TranslateRocket\Plugin::asset_ver( 'assets/css/admin.css' )
		);
		wp_enqueue_script(
			'trrocket-admin-info',
			TRROCKET_URL . 'assets/js/admin-info.js',
			array(),
			\TranslateRocket\Plugin::asset_ver( 'assets/js/admin-info.js' ),
			true
		);
		// 14/10/2026: every provider test shows the plain sentence and, folded, what the provider really answered;
		// when our own site does not answer (a gateway, the host's time limit) it says that, with the code.
		wp_add_inline_script(
			'trrocket-admin-info',
			'window.TRRocketSito=' . wp_json_encode( __( 'Your own site did not answer the request (%s): reload the page and try again; if it repeats, ask your host.', 'translate-rocket' ) ) . ';'
			. 'window.TRRocketDettagli=function(out,det){if(!out||!det){return;}var d=document.createElement("details"),s=document.createElement("summary"),c=document.createElement("code");'
			. 's.textContent=' . wp_json_encode( __( 'Technical details', 'translate-rocket' ) ) . ';c.textContent=det;c.style.cssText="display:block;white-space:pre-wrap;word-break:break-all;margin-top:4px;font-size:11px";'
			. 'd.style.marginTop="4px";d.appendChild(s);d.appendChild(c);out.appendChild(d);};',
			'before'
		);

		// The Languages page lets you upload a custom flag image (wp.media), and
		// carries the green/grey online switch beside every language.
		if ( false !== strpos( $hook, 'toplevel_page_translate-rocket' ) ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'trrocket-lang-online',
				TRROCKET_URL . 'assets/js/lang-online.js',
				array(),
				\TranslateRocket\Plugin::asset_ver( 'assets/js/lang-online.js' ),
				true
			);
		}

		if ( false !== strpos( $hook, 'translate-rocket-switcher' ) ) {
			wp_enqueue_style(
				'trrocket-frontend',
				TRROCKET_URL . 'assets/css/frontend.css',
				array(),
				\TranslateRocket\Plugin::asset_ver( 'assets/css/frontend.css' )
			);
			wp_enqueue_script(
				'trrocket-switcher-admin',
				TRROCKET_URL . 'assets/js/switcher-admin.js',
				array(),
				\TranslateRocket\Plugin::asset_ver( 'assets/js/switcher-admin.js' ),
				true
			);
			wp_localize_script(
				'trrocket-switcher-admin',
				'TRRocketSwPreview',
				array(
					'ajaxurl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'trrocket_sw_preview' ),
					'empty'   => __( 'Add target languages to see the preview.', 'translate-rocket' ),
				)
			);
			SwitcherScreen::assets(); // 23/12/2026: ready designs
		}

		if ( false !== strpos( $hook, 'translate-rocket-ai' ) ) {
			wp_enqueue_script(
				'trrocket-ai-models',
				TRROCKET_URL . 'assets/js/ai-models.js',
				array(),
				\TranslateRocket\Plugin::asset_ver( 'assets/js/ai-models.js' ),
				true
			);
			wp_localize_script(
				'trrocket-ai-models',
				'TRRocketModels',
				array(
					'ajaxurl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'trrocket_models' ),
					'i18n'    => array(
						'loading' => __( 'Loading…', 'translate-rocket' ),
						'none'    => __( 'No models found — check the API key for this provider.', 'translate-rocket' ),
						'noKey'   => __( 'Paste your API key in the field above first: the list comes from the provider, and it only answers with a key.', 'translate-rocket' ),
						'refused' => __( 'The provider refused this API key. Check that you copied it whole, with no spaces, and that it is still active.', 'translate-rocket' ),
						'busy'    => __( 'The provider says too many requests right now. Wait a minute and try again.', 'translate-rocket' ),
						'net'     => __( 'Your site could not reach the provider (network or firewall). Try again later, or ask your host.', 'translate-rocket' ),
						'provErr' => __( 'The provider answered with an error. Try again in a few minutes.', 'translate-rocket' ),
						/* translators: %d: number of AI models found. */
						'found'   => __( '%d models available — pick one from the list.', 'translate-rocket' ),
						'pick'    => __( '— pick a model —', 'translate-rocket' ),
						'rec'     => __( 'recommended', 'translate-rocket' ),
						'chars'   => __( 'characters used', 'translate-rocket' ),
						'details' => __( 'Technical details', 'translate-rocket' ),
						/* translators: %s: the technical reason, e.g. HTTP 524. */
						'site'    => __( 'Your own site did not answer the request (%s): reload the page and try again; if it repeats, ask your host.', 'translate-rocket' ),
					),
				)
			);
		}

		if ( false !== strpos( $hook, 'translate-rocket-strings' ) ) {
			wp_enqueue_script(
				'trrocket-scan',
				TRROCKET_URL . 'assets/js/scan.js',
				array(),
				\TranslateRocket\Plugin::asset_ver( 'assets/js/scan.js' ),
				true
			);
			wp_localize_script(
				'trrocket-scan',
				'TRRocketScan',
				array(
					// 14/10/2026 (a customer with 5,600 pages saw 1,001): the first block comes with the page,
					// the rest is asked for block by block while the scan runs (ajax_scan_urls).
					'urls'  => \TranslateRocket\Frontend\GuestScan::for_reader( array_merge( array( home_url( '/' ) ), self::scannable_urls( 0 ) ) ),
					'total' => self::scannable_total(),
					'block' => self::SCAN_BLOCK,
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'trrocket_scan_urls' ),
					'i18n'  => array(
						'confirm'  => __( 'Scan all published pages to detect translatable text? Keep this tab open until it finishes.', 'translate-rocket' ),
						'scanning' => __( 'Scanning', 'translate-rocket' ),
						'done'     => __( 'Scan complete — reloading…', 'translate-rocket' ),
						'none'     => __( 'No published pages found to scan.', 'translate-rocket' ),
					),
				)
			);
		}
	}

	/** Addresses handed to the scan at a time. */
	const SCAN_BLOCK = 500;

	/**
	 * 1.8.63 (28/11/2026, the 88,695-sentence shop: «Nothing else to set up» and not a word on the time): on a big site the
	 * wizard says the free way without a key takes long, and where the faster one is.
	 */
	private static function wiz_big_note(): string {
		$pages = self::scannable_total() + 1;
		if ( ! OneClick::is_big( $pages ) ) {
			return '';
		}
		/* translators: %s: number of pages. */
		return ' <strong class="trr-wiz-big" style="display:block;margin-top:8px">' . esc_html( sprintf( __( 'Your site has about %s pages, so the free way without a key takes a long time — many hours, with the tab open. A free AI key in «More options» goes much faster.', 'translate-rocket' ), number_format_i18n( $pages ) ) ) . '</strong>';
	}

	/**
	 * 5/11/2026: what the one-click translation needs to read the site by itself (same addresses as «Scan site for text»).
	 *
	 * @return array<string,mixed>
	 */
	public static function scan_data(): array {
		return array(
			'urls'  => \TranslateRocket\Frontend\GuestScan::for_reader( array_merge( array( home_url( '/' ) ), self::scannable_urls( 0 ) ) ),
			'total' => self::scannable_total(),
			'block' => self::SCAN_BLOCK,
			'nonce' => wp_create_nonce( 'trrocket_scan_urls' ),
		);
	}

	/**
	 * The content types the scan visits: every public one with its own pages (posts, pages,
	 * WooCommerce products, events…), not media files.
	 *
	 * @return string[]
	 */
	private static function scannable_types(): array {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		return $types ? $types : array( 'page', 'post' );
	}

	/**
	 * How many published items the scan visits (the home page not counted).
	 */
	private static function scannable_total(): int {
		return self::scannable_posts_total() + count( self::scannable_archives() );
	}

	/**
	 * Published items of the public post types.
	 */
	private static function scannable_posts_total(): int {
		$n = 0;
		foreach ( self::scannable_types() as $t ) {
			$c  = wp_count_posts( $t );
			$n += (int) ( $c->publish ?? 0 );
		}
		return $n;
	}

	/**
	 * 23/10/2026 (piflarnakupuje.top: the SEO titles of the product categories stayed in Slovenian in every language —
	 * a category page that no administrator ever opens is never read): the archives too — each post type's archive
	 * (/shop/, /products/) and every category, tag, product category or other public term that holds something.
	 *
	 * @return string[]
	 */
	private static function scannable_archives(): array {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out = array();
		foreach ( self::scannable_types() as $t ) {
			$a = get_post_type_archive_link( $t );
			if ( is_string( $a ) && '' !== $a ) {
				$out[] = $a;
			}
		}
		$taxes = array_values( array_diff( get_taxonomies( array( 'public' => true ) ), array( 'post_format' ) ) );
		if ( $taxes ) {
			$terms = get_terms( array( 'taxonomy' => $taxes, 'hide_empty' => true, 'number' => 5000 ) );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( self::foreign_term( $term ) ) {
					continue;
				}
				$l = get_term_link( $term );
				if ( is_string( $l ) && '' !== $l ) {
					$out[] = $l;
				}
			}
			// 12/11/2026 (kamer26.nl: «a few product categories were not translated after the automatic translation»;
			// collaudo-scan-negozio): a category with nothing in it yet was never read, although it has a page of its own —
			// its description, its SEO title — and often sits in the menu. Those with a description or in a menu are read
			// too; the thousands of empty tags and attributes of a big shop are not.
			global $wpdb;
			$in_menu = array_map(
				'intval',
				(array) $wpdb->get_col( "SELECT DISTINCT o.meta_value FROM {$wpdb->postmeta} t JOIN {$wpdb->postmeta} o ON o.post_id = t.post_id AND o.meta_key = '_menu_item_object_id' WHERE t.meta_key = '_menu_item_type' AND t.meta_value = 'taxonomy'" )
			);
			$empty   = get_terms( array( 'taxonomy' => $taxes, 'hide_empty' => false, 'number' => 5000 ) );
			foreach ( is_array( $empty ) ? $empty : array() as $term ) {
				if ( (int) $term->count > 0 || self::foreign_term( $term ) || ( '' === trim( (string) $term->description ) && ! in_array( (int) $term->term_id, $in_menu, true ) ) ) {
					continue;
				}
				$l = get_term_link( $term );
				if ( is_string( $l ) && '' !== $l ) {
					$out[] = $l;
				}
			}
		}
		$out = array_values( array_unique( $out ) );
		return $out;
	}

	/**
	 * d1054: terms of the other plugin's languages (Polylang's «Non classé») are left out of the scan.
	 *
	 * @param \WP_Term $term Term.
	 */
	private static function foreign_term( $term ): bool {
		static $coex = null;
		if ( null === $coex ) {
			$coex = \TranslateRocket\Coexistence::on();
		}
		return $coex && $term instanceof \WP_Term && \TranslateRocket\Coexistence::foreign_copy( (int) $term->term_id, 'term' );
	}

	/**
	 * Front-end URLs (source language) of one block of published items, for the
	 * one-click site scan. The browser fetches each so the engine collects its
	 * strings — no server-side self-requests (which would stall few-worker hosts).
	 * Before 14/10/2026 it stopped at 1,000: a site with 5,600 pages saw 1,001 and
	 * the rest stayed at 0/0.
	 *
	 * @param int $offset Items already handed out.
	 * @return string[]
	 */
	private static function scannable_urls( int $offset ): array {
		// after the posts, the archives (categories, tags, shop…), block by block like the rest
		$posts = self::scannable_posts_total();
		if ( $offset >= $posts ) {
			return array_slice( self::scannable_archives(), $offset - $posts, self::SCAN_BLOCK );
		}
		$urls = array();
		$ids  = get_posts(
			array(
				'post_type'        => self::scannable_types(),
				'post_status'      => 'publish',
				'numberposts'      => self::SCAN_BLOCK,
				'offset'           => max( 0, $offset ),
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		$coex = \TranslateRocket\Coexistence::on();
		foreach ( (array) $ids as $id ) {
			if ( $coex && \TranslateRocket\Coexistence::foreign_copy( (int) $id ) ) {
				continue; // d1054: Polylang's /fr/ copy is not text in the site's language
			}
			$u = get_permalink( (int) $id );
			if ( is_string( $u ) && '' !== $u ) {
				$urls[] = $u;
			}
		}
		// 13/11/2026 (kamer26.nl: «Scan for text found about 800 of the 1200 pages, then it says finished»): the browser
		// moves on by a whole block after every answer. The block where the posts end gave only the posts left, so the
		// next one started that many archives too far: with 600 posts and 600 categories, 400 categories were never read.
		// That block is now filled up with the first archives.
		$over = max( 0, $offset ) + self::SCAN_BLOCK - $posts;
		if ( $over > 0 ) {
			$urls = array_merge( $urls, array_slice( self::scannable_archives(), 0, $over ) );
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * AJAX: the next block of addresses for the site scan.
	 */
	public function ajax_scan_urls(): void {
		check_ajax_referer( 'trrocket_scan_urls' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		wp_send_json_success( array( 'urls' => \TranslateRocket\Frontend\GuestScan::for_reader( self::scannable_urls( $offset ) ) ) );
	}

	/**
	 * AJAX: return the live list of models a provider's key can use.
	 */
	public function ajax_models(): void {
		check_ajax_referer( 'trrocket_models' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$id  = isset( $_POST['provider'] ) ? sanitize_key( $_POST['provider'] ) : '';
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';

		$provider = ( '' !== $key )
			? \TranslateRocket\Providers\Registry::build( $id, array( 'api_key' => $key ) )
			: \TranslateRocket\Providers\Registry::get( $id );

		if ( null === $provider ) {
			wp_send_json_error( array( 'error' => 'unknown-provider' ) );
		}
		// Nothing typed and nothing saved: there is no key to ask the provider with.
		if ( ! $provider->is_configured() ) {
			wp_send_json_error( array( 'error' => 'no-key' ) );
		}
		$models = $provider->list_models();
		if ( empty( $models ) ) {
			$why = method_exists( $provider, 'models_error' ) ? (string) $provider->models_error() : '';
			$raw = method_exists( $provider, 'models_raw' ) ? (string) $provider->models_raw() : '';
			// 14/10/2026 (Federico: «show the available models, check the servers' answers, timeouts…»): the same
			// plain sentence as everywhere else, with its HTTP code, and the answer itself for «Technical details».
			// A 200 whose body is not JSON (a proxy's page) is not «no models»: it is an unreadable answer.
			if ( '' === $why && '' !== $raw && null === json_decode( (string) preg_replace( '/^HTTP 200: /', '', $raw ), true ) ) {
				$raw = (string) preg_replace( '/^HTTP 200: /', 'HTTP 200, unreadable answer: ', $raw );
				$why = 'provider-error';
			}
			$frase = '' !== $raw && '' !== $why ? self::plain_provider_error( $raw ) : '';
			if ( in_array( $why, array( 'http-401', 'http-403' ), true ) && 0 === strpos( $frase, __( 'The provider refused this API key. Check that you copied it whole, with no spaces, and that it is still active.', 'translate-rocket' ) ) ) {
				$why = 'key-refused';
			} elseif ( 'http-429' === $why ) {
				$why = 'busy';
			} elseif ( '' === $why ) {
				$why = 'no-models';
			} elseif ( 'net' !== $why ) {
				$why = 'provider-error';
			}
			wp_send_json_error(
				array(
					'error'   => $why,
					'message' => $frase,
					'detail'  => $raw,
				)
			);
		}
		$out = array( 'models' => array_values( $models ) );
		if ( 'zai' === $id ) {
			// Free and paid in the same list: each one says which it is.
			foreach ( $out['models'] as $m ) {
				$out['notes'][ $m ] = \TranslateRocket\Providers\ZaiProvider::is_free( $m ) ? __( 'free', 'translate-rocket' ) : __( 'paid', 'translate-rocket' );
			}
			if ( ! array_intersect( \TranslateRocket\Providers\ZaiProvider::FREE_MODELS, $out['models'] ) ) {
				$out['warn'] = sprintf( /* translators: %s: AI model name. */ __( 'The free model %s is not in this list. Press «Test this text» to see whether it still answers: every model listed here is paid.', 'translate-rocket' ), \TranslateRocket\Providers\ZaiProvider::FREE_MODELS[0] );
			}
		}
		wp_send_json_success( $out );
	}

	/**
	 * AJAX: DeepL is the one provider that reports remaining quota — fetch its
	 * /v2/usage so the AI page can show characters used / limit for this period.
	 */
	public function ajax_deepl_usage(): void {
		check_ajax_referer( 'trrocket_models' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			$key = (string) ( Settings::get()['providers']['deepl']['api_key'] ?? '' );
		}
		if ( '' === $key ) {
			wp_send_json_error( array( 'error' => __( 'Add your DeepL key first.', 'translate-rocket' ) ) );
		}
		$base = ( ':fx' === substr( $key, -3 ) ) ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
		$res  = wp_remote_get(
			$base . '/v2/usage',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'DeepL-Auth-Key ' . $key ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			wp_send_json_error( array( 'error' => __( 'Could not reach DeepL — check the key.', 'translate-rocket' ) ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || ! isset( $data['character_count'] ) ) {
			wp_send_json_error( array( 'error' => __( 'Unexpected response from DeepL.', 'translate-rocket' ) ) );
		}
		wp_send_json_success(
			array(
				'used'  => (int) $data['character_count'],
				'limit' => (int) ( $data['character_limit'] ?? 0 ),
			)
		);
	}

	/**
	 * AJAX: can this server reach an engine? (15/11/2026, Federico: «avvisare dall'hosting se ci sono limitazioni… blocchi
	 * geografici».) One engine a call, so the page fills in line by line and a host that blocks everything costs a few
	 * seconds a line, not a minute in one request. No key and no text leave the site.
	 */
	public function ajax_reach(): void {
		check_ajax_referer( 'trrocket_models' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$id    = isset( $_POST['provider'] ) ? sanitize_key( $_POST['provider'] ) : '';
		$fresh = ! empty( $_POST['fresh'] );
		$r     = $fresh ? null : \TranslateRocket\Providers\Reach::known( $id );
		if ( null === $r ) {
			$r = \TranslateRocket\Providers\Reach::check( $id );
		}
		if ( null === $r ) {
			wp_send_json_error( array( 'error' => 'unknown-provider' ) );
		}
		$label = (string) ( self::provider_defs()[ $id ]['label'] ?? $id );
		wp_send_json_success(
			array(
				'state'  => (string) $r['state'],
				'text'   => \TranslateRocket\Providers\Reach::sentence( $r, $label ),
				'badge'  => \TranslateRocket\Providers\Reach::badge( $r ),
				'detail' => (string) $r['detail'],
			)
		);
	}

	/**
	 * AJAX: live "Test connection" for a provider — translates one short word so
	 * the Diagnostics page can confirm the key actually works end to end.
	 */
	public function ajax_test_provider(): void {
		check_ajax_referer( 'trrocket_models' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$id       = isset( $_POST['provider'] ) ? sanitize_key( $_POST['provider'] ) : '';
		$provider = ( '' !== $id )
			? \TranslateRocket\Providers\Registry::get( $id )
			: \TranslateRocket\Providers\Registry::active();
		if ( null === $provider ) {
			wp_send_json_error( array( 'error' => __( 'No AI provider is configured.', 'translate-rocket' ) ) );
		}
		if ( ! $provider->is_configured() ) {
			// 9/10/2026 (a customer's site): OpenRouter had its key, but today's 50 free requests were
			// used up, and the test said «Add the API key first».
			if ( '' !== (string) ( Settings::get()['providers'][ $id ]['api_key'] ?? '' ) && \TranslateRocket\Providers\FreeUsage::exhausted( $id ) ) {
				wp_send_json_error( array( 'error' => __( 'The key is there, but today\'s free requests are used up. It works again tomorrow; meanwhile the next engine in the order takes over.', 'translate-rocket' ) ) );
			}
			if ( 'wpai' === $id ) {
				wp_send_json_error( array( 'error' => __( 'No key ready to use was found in WordPress. Add one in Settings → Connectors.', 'translate-rocket' ) ) );
			}
			if ( 'ownai' === $id ) {
				wp_send_json_error( array( 'error' => __( 'Save the address of the server and choose a model first.', 'translate-rocket' ) ) );
			}
			wp_send_json_error( array( 'error' => __( 'Add the API key first.', 'translate-rocket' ) ) );
		}
		if ( 'cloudflare' === $id ) {
			$tutto = Settings::get();
			$acc   = (string) ( $tutto['providers']['cloudflare']['account'] ?? '' );
			if ( ! \TranslateRocket\Providers\CloudflareProvider::valid_account( $acc ) ) {
				// Try to find it from the token; if that fails, no translation request at all.
				$trovato = \TranslateRocket\Providers\CloudflareProvider::find_account( (string) ( $tutto['providers']['cloudflare']['api_key'] ?? '' ) );
				if ( '' === $trovato ) {
					wp_send_json_error( array( 'error' => self::plain_provider_error( 'Could not route' ) ) );
				}
				$tutto['providers']['cloudflare']['account'] = $trovato;
				Settings::update( $tutto );
				$provider = \TranslateRocket\Providers\Registry::build( 'cloudflare', (array) $tutto['providers']['cloudflare'] );
			}
		}
		$source  = \TranslateRocket\Plugin::instance()->router()->default_language();
		$target  = '';
		foreach ( (array) Settings::get()['target_languages'] as $t ) {
			if ( (string) $t !== $source ) {
				$target = (string) $t;
				break;
			}
		}
		if ( '' === $target ) {
			$target = ( 'en' === $source ) ? 'it' : 'en';
		}
		// 22/10/2026: the language chosen next to the test button, when it is one of the site's.
		$scelta = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		if ( '' !== $scelta && $scelta !== $source && ( in_array( $scelta, array_map( 'strval', (array) Settings::get()['target_languages'] ), true ) || \TranslateRocket\Languages::exists( $scelta ) ) ) {
			$target = $scelta;
		}
		// 9/10/2026 (Federico: «ci vorrebbe un testo test api»): a short text of your choice, so you
		// see the quality too, not only that the key works. Never more than 200 characters.
		$prova = isset( $_POST['text'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['text'] ) ) ) : '';
		$prova = '' !== $prova ? mb_substr( $prova, 0, 200 ) : 'Hello';
		if ( method_exists( $provider, 'quick' ) ) {
			$provider->quick(); // the owner is waiting: one attempt, 25 s at most (14/10/2026)
		}
		$res   = $provider->translate( array( $prova ), $source, $target );
		$prove = (array) get_option( 'trrocket_provider_tests', array() );
		$avviso = ( $res->success && ! empty( $res->translations ) ) ? self::wrong_alphabet( $prova, (string) $res->translations[0], $target, $id ) : '';
		if ( $res->success && ! empty( $res->translations ) && '' !== $avviso ) {
			// a translation in the wrong alphabet is not a passed test: no green tick
			unset( $prove[ $id ] );
			update_option( 'trrocket_provider_tests', $prove, false );
			wp_send_json_success( array( 'source' => $prova, 'sample' => (string) $res->translations[0], 'target' => $target, 'usage' => self::usage_line( $id ), 'warn' => $avviso ) );
		}
		if ( $res->success && ! empty( $res->translations ) ) {
			// «dove è testata rimane uno spunto verde»: remembered with a fingerprint of key and
			// model, so the tick disappears by itself when either changes.
			$prove[ $id ] = array(
				'ok'   => 1,
				'when' => time(),
				'fp'   => self::provider_fingerprint( $id ),
			);
			update_option( 'trrocket_provider_tests', $prove, false );
			wp_send_json_success(
				array(
					'source' => $prova,
					'sample' => (string) $res->translations[0],
					'target' => $target,
					'when'   => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
					'usage'  => self::usage_line( $id ),
				)
			);
		}
		unset( $prove[ $id ] );
		update_option( 'trrocket_provider_tests', $prove, false );
		\TranslateRocket\Logger::error(
			'ai',
			/* translators: %s: provider name. */
			sprintf( __( 'Connection test failed for %s.', 'translate-rocket' ), $provider->label() ),
			$res->error
		);
		wp_send_json_error(
			array(
				'error'  => '' !== $res->error ? self::shown_error( $res->error ) : __( 'The provider did not return a translation.', 'translate-rocket' ),
				'detail' => (string) $res->error,
				'usage'  => self::usage_line( $id ),
			)
		);
	}

	/**
	 * 22/10/2026 (Federico: «ho fatto il test però sopra non mi ha aggiornato le parole tradotte, come se fosse ancora
	 * azzerato»): the «x of 1,000 free requests today» line is drawn with the page; the test sends it back fresh.
	 *
	 * @param string $id Provider id.
	 */
	private static function usage_line( string $id ): string {
		$p = \TranslateRocket\Providers\Registry::get( $id );
		if ( $p instanceof \TranslateRocket\Providers\ServerProvider ) {
			$chi = $p->ping();
			if ( ! $chi['ok'] ) {
				return '';
			}
			/* translators: %s: name of the agency's site. */
			$riga = sprintf( __( 'Server: %s.', 'translate-rocket' ), '' !== $chi['name'] ? $chi['name'] : '—' );
			if ( $chi['left'] >= 0 ) {
				/* translators: %s: a number of characters. */
				$riga .= ' ' . sprintf( __( 'Characters left this month: %s.', 'translate-rocket' ), Formati::number( $chi['left'] ) );
			}
			// 5/12/2026: the server translates only from its own source language into the languages it has.
			$mia   = (string) \TranslateRocket\Plugin::instance()->router()->default_language();
			$manca = array_values( array_diff( array_map( 'strval', (array) Settings::get()['target_languages'] ), array_merge( $chi['langs'], array( $mia ) ) ) );
			if ( ! empty( $chi['source'] ) && ! in_array( $mia, $chi['source'], true ) ) {
				/* translators: 1: language codes of the server, 2: language code of this site. */
				$riga .= ' ⚠ ' . sprintf( __( 'The server translates from %1$s, but this site is written in %2$s: it cannot translate it.', 'translate-rocket' ), implode( ', ', $chi['source'] ), $mia );
			} elseif ( ! empty( $chi['langs'] ) && ! empty( $manca ) ) {
				/* translators: %s: language codes. */
				$riga .= ' ⚠ ' . sprintf( __( 'The server does not offer these languages of your site: %s. Ask your agency to add them, or they go to your next engine.', 'translate-rocket' ), implode( ', ', $manca ) );
			}
			return $riga;
		}
		if ( $p instanceof \TranslateRocket\Providers\MicrosoftProvider ) {
			return $p->line();
		}
		return ( $p && in_array( $id, array( 'groq', 'openrouter', 'cloudflare', 'zai', 'ownai' ), true ) ) ? \TranslateRocket\Providers\FreeUsage::line( $id ) : '';
	}

	/**
	 * 22/10/2026 (Federico tested Groq with «allam-2-7b», a small Arabic model: «Benvenuto su موقعنا الإلكتروني: prenota la
	 * tua الإقامة oggi» came back with a green tick): a translation into a Latin-alphabet language that brings in
	 * letters of another alphabet, absent from the text sent, is a model that does not fit. '' when all is well.
	 *
	 * @param string $source Text sent.
	 * @param string $out    Translation.
	 * @param string $target Target language code.
	 * @param string $id     Provider id.
	 */
	public static function wrong_alphabet( string $source, string $out, string $target, string $id ): string {
		$latine = array( 'af', 'az', 'bs', 'ca', 'cs', 'cy', 'da', 'de', 'en', 'es', 'et', 'eu', 'fi', 'fil', 'fr', 'ga', 'gl', 'hr', 'hu', 'id', 'is', 'it', 'lt', 'lv', 'ms', 'mt', 'nl', 'no', 'nb', 'pl', 'pt', 'ro', 'sk', 'sl', 'sq', 'sv', 'sw', 'tl', 'tr', 'uz', 'vi' );
		$base   = strtolower( (string) preg_replace( '/[-_].*$/', '', $target ) );
		if ( ! in_array( $base, $latine, true ) ) {
			return '';
		}
		$altri = '/[\p{Arabic}\p{Hebrew}\p{Cyrillic}\p{Greek}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}\p{Devanagari}\p{Bengali}\p{Tamil}\p{Georgian}\p{Armenian}]/u';
		if ( ! preg_match_all( $altri, $out, $m ) ) {
			return '';
		}
		foreach ( $m[0] as $ch ) {
			if ( false === mb_strpos( $source, $ch ) ) {
				$def = self::recommended_model( $id );
				return '' !== $def
					/* translators: %s: the recommended AI model. */
					? sprintf( __( 'Careful: the translation contains letters of another alphabet. This model does not handle this language well: choose the recommended one, %s.', 'translate-rocket' ), $def )
					: __( 'Careful: the translation contains letters of another alphabet. This model does not handle this language well: choose another one.', 'translate-rocket' );
			}
		}
		return '';
	}

	/**
	 * The recommended model of a provider, '' when it has none.
	 *
	 * @param string $id Provider id.
	 */
	private static function recommended_model( string $id ): string {
		// 9/12/2026: the list lives in the model watch, which compares it with what each provider still offers.
		return \TranslateRocket\ModelWatch::recommended( $id );
	}

	/**
	 * Key, model and account of a provider, hashed: the green tick holds only for these.
	 *
	 * @param string $id Provider id.
	 */
	public static function provider_fingerprint( string $id ): string {
		$conf = (array) ( Settings::get()['providers'][ $id ] ?? array() );
		return md5( (string) ( $conf['api_key'] ?? '' ) . '|' . (string) ( $conf['model'] ?? '' ) . '|' . (string) ( $conf['account'] ?? '' ) . ( isset( $conf['region'] ) ? '|' . (string) $conf['region'] : '' ) . ( isset( $conf['address'] ) ? '|' . (string) $conf['address'] : '' ) );
	}

	/**
	 * Was this provider tested successfully with its current key and model? Returns the time, or 0.
	 *
	 * @param string $id Provider id.
	 */
	public static function provider_tested( string $id ): int {
		$t = (array) ( get_option( 'trrocket_provider_tests', array() )[ $id ] ?? array() );
		return ( ! empty( $t['ok'] ) && ( $t['fp'] ?? '' ) === self::provider_fingerprint( $id ) ) ? (int) $t['when'] : 0;
	}

	/**
	 * A provider's error put in words a site owner understands (see below).
	 *
	 * @param string $raw The provider's error.
	 */
	public static function test_sentence( string $lang ): string {
		$frasi = array(
			'en' => 'Welcome to our website: book your stay today.',
			'it' => 'Benvenuti nel nostro sito: prenota oggi il tuo soggiorno.',
			'es' => 'Bienvenido a nuestra web: reserva hoy tu estancia.',
			'fr' => 'Bienvenue sur notre site : réservez votre séjour dès aujourd’hui.',
			'de' => 'Willkommen auf unserer Website: buchen Sie Ihren Aufenthalt noch heute.',
			'pt' => 'Bem-vindo ao nosso site: reserve hoje a sua estadia.',
			'nl' => 'Welkom op onze website: boek vandaag nog je verblijf.',
			'pl' => 'Witamy na naszej stronie: zarezerwuj pobyt już dziś.',
			'ru' => 'Добро пожаловать на наш сайт: забронируйте отдых уже сегодня.',
			'ja' => '私たちのサイトへようこそ。今すぐご宿泊をご予約ください。',
		);
		$base = strtolower( substr( $lang, 0, 2 ) );
		return $frasi[ $base ] ?? $frasi['en'];
	}

	/**
	 * A provider's error put in words a site owner understands. The raw answer («HTTP 401: { "error":
	 * { "message": "Incorrect API key…» in English and JSON) used to be shown as it was (5/10/2026); it
	 * stays in Diagnostics → log, written just before. Same sentences as «Load available models».
	 *
	 * @param string $raw The provider's error.
	 */
	public static function plain_provider_error( string $raw ): string {
		// 24/12/2026: engines that know their own refusals say them in their own words.
		$suo = \TranslateRocket\Providers\ZaiProvider::plain( $raw );
		$suo = '' !== $suo ? $suo : \TranslateRocket\Providers\OwnServerProvider::plain( $raw );
		if ( '' !== $suo ) {
			return $suo . ( preg_match( '/HTTP (\d{3})\b/', $raw, $m ) ? ' (HTTP ' . $m[1] . ')' : '' );
		}
		// 9/10/2026 (a customer's site: the e-mail address typed as Cloudflare Account ID → «HTTP 404: Could
		// not route to /client/v4/accounts/…», shown as «try again in a few minutes», which was wrong).
		if ( preg_match( '/Could not route|object identifier is invalid|accounts\/[^\/]*\/ai\/run.*404|HTTP 404.*accounts/i', $raw ) ) {
			return __( 'The Cloudflare Account ID is not right. It is a code of 32 letters and numbers, shown on the right of the Workers AI page in Cloudflare (not your e-mail address).', 'translate-rocket' );
		}
		// 13/10/2026 (ticket from a server in China): the words of the answer used to decide, so a 403 «country not
		// supported», a firewall's 403 page or a 500 mentioning «authentication» all read «the provider refused this
		// API key». Now the HTTP code decides first, and is shown, so the real cause can be found.
		$codice = preg_match( '/HTTP (\d{3})\b/', $raw, $m ) ? (int) $m[1] : 0;
		$corpo  = trim( (string) preg_replace( '/^.*?HTTP \d{3}:?/s', '', $raw ) );
		$html   = (bool) preg_match( '/<(!doctype|html|head|body|title)\b/i', $corpo );
		$chiave = __( 'The provider refused this API key. Check that you copied it whole, with no spaces, and that it is still active.', 'translate-rocket' );
		$con    = static function ( string $frase ) use ( $codice ): string {
			return $codice > 0 ? $frase . ' (HTTP ' . $codice . ')' : $frase;
		};
		$cerca  = static function ( string $re ) use ( $raw ): bool {
			return (bool) preg_match( $re, $raw );
		};
		// 14/10/2026 (Federico: «every answer of the servers handled well»): what a 200 can hide first.
		if ( $cerca( '/safety filter|content_filter|blockReason|PROHIBITED_CONTENT|\(refusal\)/i' ) ) {
			return $con( __( 'The provider refused to translate this text because of its safety filter (it judged the content sensitive). Translate this sentence by hand, or with another provider.', 'translate-rocket' ) );
		}
		if ( $cerca( '/unreadable answer|empty response|unexpected response|could not match \d+ items|item count mismatch/i' ) ) {
			if ( $html ) {
				return $con( __( 'Instead of the provider\'s answer, your server received a web page (often a proxy, a firewall or a login page of the network). Ask your host to let your site reach the provider directly.', 'translate-rocket' ) );
			}
			return $con( __( 'The provider answered, but not with a translation in the expected form. Try again; if it happens again, choose another model or another provider.', 'translate-rocket' ) );
		}
		$credito = __( 'The provider\'s account has no credit left, or its free share is used up. Add credit or check the plan on the provider\'s site, or let the next engine take over.', 'translate-rocket' );
		$modello = __( 'The chosen model does not exist or this key cannot use it. Press «Load available models» and pick one from the list.', 'translate-rocket' );
		$lungo   = __( 'The text sent was too long for this model. Choose fewer sentences per request (AI Translation → Usage & limits), or a model with a larger context.', 'translate-rocket' );
		$tempo   = __( 'The provider did not answer within the time limit (timeout). It may be slow or far from your server: try again, or choose fewer sentences per request (AI Translation → Usage & limits).', 'translate-rocket' );
		if ( 401 === $codice ) {
			return $con( $chiave );
		}
		if ( 402 === $codice ) {
			return $con( $credito );
		}
		if ( 403 === $codice ) {
			if ( preg_match( '/country|region|territor|unsupported_country|not available in your (location|area)|location is not supported/i', $corpo ) ) {
				return $con( __( 'The provider is not available from the country or region where your server is. Use another provider, or ask your host about a server in another region.', 'translate-rocket' ) );
			}
			if ( $html ) {
				return $con( __( 'Something between your server and the provider blocked the request (a firewall or a proxy) before it reached the provider. Ask your host to allow it, or use another provider.', 'translate-rocket' ) );
			}
			// DeepL answers a wrong key with a bare JSON «Forbidden» pointing to its /auth docs.
			if ( preg_match( '/api[_ ]?key|invalid[_ ]?key|auth[_ ]?key|authori[sz]ation|credential|unauthenticated|permission[_ ]denied.*key|\bauth\b|"forbidden/i', $corpo ) ) {
				return $con( $chiave );
			}
			return $con( __( 'The provider refused the request. The key may not have access to this model, or the account needs attention: check it on the provider\'s site.', 'translate-rocket' ) );
		}
		// 22/10/2026 (Federico, OpenRouter «Test this key» on a :free model → «does not exist»): the model exists, but
		// none of the free providers behind it is answering right now. Another free model works.
		if ( $codice >= 400 && $codice < 500 && $cerca( '/no endpoints found|provider returned error|no allowed providers|no available provider/i' ) ) {
			return $con( sprintf(
				/* translators: %s: the recommended free model. */
				__( 'This model exists, but its free provider is not answering right now. Choose another model, for example %s, or try again later.', 'translate-rocket' ),
				\TranslateRocket\Providers\OpenRouterProvider::FREE_MODELS[0]
			) );
		}
		if ( 404 === $codice || ( $codice >= 400 && $codice < 500 && $cerca( '/model[_ ]?not[_ ]?found|does not exist|no such model|unknown model|invalid model|model.{0,40}(not found|deprecated|decommissioned|not supported)/i' ) ) ) {
			return $con( $modello );
		}
		if ( 408 === $codice ) {
			return $con( $tempo );
		}
		if ( 413 === $codice || ( $codice >= 400 && $codice < 500 && $cerca( '/context.?length|too long|too many tokens|maximum.{0,20}tokens|request too large|payload too large/i' ) ) ) {
			return $con( $lungo );
		}
		if ( ( 429 === $codice || ( $codice >= 400 && $codice < 500 ) ) && $cerca( '/insufficient_quota|quota|credit|billing|payment|balance|exceeded your current/i' ) && ! $cerca( '/rate.?limit|per minute|requests per/i' ) ) {
			return $con( $credito );
		}
		// Google and Gemini answer a wrong key with 400 «API key not valid» / API_KEY_INVALID.
		if ( ( 0 === $codice || ( $codice >= 400 && $codice < 500 && 429 !== $codice ) ) && preg_match( '/api key not valid|api_key_invalid|invalid[_ ]?(api[_ ]?)?key|incorrect api key|invalid x-api-key/i', $raw ) ) {
			return $con( $chiave );
		}
		// 14/10/2026 (globaltoolszone: Groq «Rate limit reached … tokens per day (TPD): Limit 200000», shown raw on every
		// screen as if a minute would do): a DAILY limit is not «wait a minute».
		if ( ( 429 === $codice || 0 === $codice ) && $cerca( '/per day|\bTPD\b|\bRPD\b|daily (limit|quota)|limit.{0,20}per.?day|requests? per day|tokens? per day/i' ) ) {
			return $con( __( 'The provider\'s daily limit is used up (on its free plan, or the one of your account). It starts again within 24 hours; meanwhile the next engine in your chain carries on, if there is one.', 'translate-rocket' ) );
		}
		if ( 429 === $codice || ( 0 === $codice && preg_match( '/rate.?limit|too many requests/i', $raw ) ) ) {
			return $con( __( 'The provider says too many requests right now. Wait a minute and try again.', 'translate-rocket' ) );
		}
		if ( $codice >= 500 ) {
			return $con( __( 'The provider, or a gateway on the way, did not answer in time or is overloaded. Try again in a few minutes; if it keeps happening, send fewer sentences per request (AI Translation → Usage & limits).', 'translate-rocket' ) );
		}
		if ( 0 === $codice ) {
			$curl = preg_match( '/cURL error (\d+)/i', $raw, $c ) ? ' (cURL ' . $c[1] . ')' : '';
			if ( $cerca( '/cURL error 28\b|timed? ?out|timeout/i' ) ) {
				return $tempo . $curl;
			}
			if ( $cerca( '/cURL error 6\b|resolve host|could not resolve|name or service not known|getaddrinfo/i' ) ) {
				return __( 'Your server could not find the provider\'s address (a DNS problem on your server). Ask your host to check the server\'s DNS.', 'translate-rocket' ) . $curl;
			}
			if ( $cerca( '/cURL error (35|51|58|60|77)\b|SSL|certificate/i' ) ) {
				return __( 'The secure connection to the provider failed (SSL certificate). Ask your host to update the server\'s certificates (CA bundle) and OpenSSL.', 'translate-rocket' ) . $curl;
			}
			if ( $cerca( '/cURL error 7\b|failed to connect|connection refused|couldn\'t connect|network is unreachable/i' ) ) {
				return __( 'Your server could not connect to the provider: the connection was refused or blocked (often an outgoing firewall). Ask your host to allow it.', 'translate-rocket' ) . $curl;
			}
			if ( $cerca( '/curl|connect/i' ) ) {
				return __( 'Your site could not reach the provider (network or firewall). Try again later, or ask your host.', 'translate-rocket' ) . $curl;
			}
		}
		return $con( __( 'The provider answered with an error. Try again in a few minutes.', 'translate-rocket' ) );
	}

	/**
	 * Handle the settings form submission.
	 */
	public function maybe_save(): void {
		if ( ! isset( $_POST['trrocket_settings_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['trrocket_settings_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'trrocket_save_settings' ) ) {
			return;
		}

		$settings = Settings::get();

		if ( isset( $_POST['source_language'] ) ) {
			$source = strtolower( sanitize_text_field( wp_unslash( $_POST['source_language'] ) ) );
			if ( Languages::exists( $source ) ) {
				$settings['source_language'] = $source;
			}
		}

		// Custom languages: remove any ticked, then add a new one if provided.
		$custom = ( isset( $settings['custom_languages'] ) && is_array( $settings['custom_languages'] ) ) ? $settings['custom_languages'] : array();
		if ( isset( $_POST['remove_custom'] ) && is_array( $_POST['remove_custom'] ) ) {
			foreach ( wp_unslash( $_POST['remove_custom'] ) as $rc ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				unset( $custom[ strtolower( sanitize_text_field( $rc ) ) ] );
			}
		}
		if ( ! empty( $_POST['custom_lang_code'] ) ) {
			$cc = (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['custom_lang_code'] ) ) ) );
			$cn = isset( $_POST['custom_lang_name'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_lang_name'] ) ) : '';
			$cf = isset( $_POST['custom_lang_flag'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_lang_flag'] ) ) : '';
			// An "svg:xx" reference is only valid if we actually ship that flag.
			if ( 0 === strpos( $cf, 'svg:' ) && ! in_array( substr( $cf, 4 ), \TranslateRocket\Flags::codes(), true ) ) {
				$cf = '';
			}
			// An uploaded "url:" flag must be a valid URL.
			if ( 0 === strpos( $cf, 'url:' ) ) {
				$u  = esc_url_raw( substr( $cf, 4 ) );
				$cf = ( '' !== $u ) ? 'url:' . $u : '';
			}
			if ( '' !== $cc && '' !== $cn && strlen( $cc ) <= 8 && ! Languages::exists( $cc ) ) {
				$custom[ $cc ] = array( $cn, $cn, '' !== $cf ? $cf : '🌐' );
			}
		}
		$settings['custom_languages'] = $custom;

		$targets = array();
		if ( isset( $_POST['target_languages'] ) && is_array( $_POST['target_languages'] ) ) {
			foreach ( wp_unslash( $_POST['target_languages'] ) as $code ) { // phpcs:ignore
				$code = strtolower( sanitize_text_field( $code ) );
				if ( ( Languages::exists( $code ) || isset( $custom[ $code ] ) ) && $code !== $settings['source_language'] ) {
					$targets[] = $code;
				}
			}
		}

		$settings['target_languages'] = array_values( array_unique( $targets ) );

		// Lingue tenute offline mentre le si traduce. Si accettano solo codici
		// che sono davvero fra le lingue scelte: togliendo una lingua, smette
		// da sola di essere "offline" e non resta a sporcare le impostazioni.
		$offline = array();
		if ( isset( $_POST['offline_languages'] ) && is_array( $_POST['offline_languages'] ) ) {
			foreach ( wp_unslash( $_POST['offline_languages'] ) as $code ) { // phpcs:ignore
				$code = strtolower( sanitize_text_field( $code ) );
				if ( in_array( $code, $settings['target_languages'], true ) ) {
					$offline[] = $code;
				}
			}
		}
		$settings['offline_languages'] = array_values( array_unique( $offline ) );

		$settings['serve_mode']          = ( isset( $_POST['serve_mode'] ) && 'admins' === sanitize_text_field( wp_unslash( $_POST['serve_mode'] ) ) ) ? 'admins' : 'everyone';
		$settings['translate_meta']      = ! empty( $_POST['translate_meta'] );
		$settings['translate_term_slugs'] = ! empty( $_POST['translate_term_slugs'] );
		$settings['translate_slugs']      = ! empty( $_POST['translate_slugs'] );
		if ( isset( $_POST['slugs_original_shown'] ) ) {
			$trr_so = isset( $_POST['slugs_original'] ) && is_array( $_POST['slugs_original'] ) ? array_map( 'strtolower', array_map( 'sanitize_text_field', wp_unslash( $_POST['slugs_original'] ) ) ) : array();
			$settings['slugs_original'] = array_values( array_intersect( array_map( 'strtolower', (array) $settings['target_languages'] ), $trr_so ) );
		}
		// 1.8.92: «Translate without changing addresses»: off, some pages, or the whole site.
		$trr_ipm = isset( $_POST['inplace_mode'] ) ? sanitize_key( wp_unslash( $_POST['inplace_mode'] ) ) : 'off';
		$trr_ipp = array();
		if ( isset( $_POST['inplace_pages'] ) ) {
			foreach ( preg_split( '/[\r\n]+/', sanitize_textarea_field( wp_unslash( $_POST['inplace_pages'] ) ) ) as $trr_line ) {
				$trr_line = \TranslateRocket\Frontend\InPlace::norm( (string) $trr_line );
				if ( '' !== $trr_line && strlen( $trr_line ) <= 300 ) {
					$trr_ipp[ $trr_line ] = true;
				}
			}
		}
		$settings['inplace'] = array(
			'mode'  => in_array( $trr_ipm, array( 'site', 'pages' ), true ) ? $trr_ipm : 'off',
			'pages' => array_slice( array_keys( $trr_ipp ), 0, 200 ),
		);
		// 1.8.37: translated URL bases, and the words the owner typed (an empty box = the suggested word).
		$settings['translate_url_bases'] = ! empty( $_POST['translate_url_bases'] );
		if ( isset( $_POST['url_bases_custom'] ) && is_array( $_POST['url_bases_custom'] ) ) {
			$trr_ub = array();
			foreach ( wp_unslash( $_POST['url_bases_custom'] ) as $trr_l => $trr_row ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized value by value below.
				$trr_l = strtolower( sanitize_key( (string) $trr_l ) );
				if ( ! is_array( $trr_row ) || ! in_array( $trr_l, (array) $settings['target_languages'], true ) ) {
					continue;
				}
				foreach ( $trr_row as $trr_b => $trr_w ) {
					$trr_b = sanitize_title( (string) $trr_b );
					$trr_w = \TranslateRocket\Slugs::clean( (string) $trr_w, $trr_l ); // 14/11/2026: letters of that language
					if ( '' !== $trr_b && '' !== $trr_w ) {
						$trr_ub[ $trr_l ][ $trr_b ] = $trr_w;
					}
				}
			}
			$settings['url_bases_custom'] = $trr_ub;
		}
		$settings['translate_interface'] = ! empty( $_POST['translate_interface'] );
		$settings['collect_from_visitors'] = ! empty( $_POST['collect_from_visitors'] );
		$settings['auto_redirect']       = ! empty( $_POST['auto_redirect'] );
		$settings['translated_search']   = ! empty( $_POST['translated_search'] );
		$settings['iubenda_policies']    = \TranslateRocket\Integrations\ConsentBanners::clean_policies( isset( $_POST['iubenda_policies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['iubenda_policies'] ) ) : '' );
		$settings['stats']               = ! empty( $_POST['stats'] );
		$settings['menus_per_language']  = \TranslateRocket\MenuPerLanguage::clean( isset( $_POST['menus_per_language'] ) ? wp_unslash( $_POST['menus_per_language'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked value by value in clean().
		$settings['cache_pages']         = ! empty( $_POST['cache_pages'] );
		$settings['cache_warmup']        = ! empty( $_POST['cache_warmup'] );
		$settings['show_poweredby']      = ! empty( $_POST['show_poweredby'] );

		// 1.8.49 (Tom, Austria): the flag of a language spoken in several countries. Only sent from the Languages page.
		if ( isset( $_POST['flag_choice'] ) && is_array( $_POST['flag_choice'] ) ) {
			$trr_fc = array();
			$trr_va = \TranslateRocket\Flags::variants();
			foreach ( wp_unslash( $_POST['flag_choice'] ) as $trr_l => $trr_c ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked against the known list below.
				$trr_l = strtolower( sanitize_key( (string) $trr_l ) );
				$trr_c = sanitize_key( (string) $trr_c );
				if ( isset( $trr_va[ $trr_l ][ $trr_c ] ) && array_key_first( $trr_va[ $trr_l ] ) !== $trr_c ) {
					$trr_fc[ $trr_l ] = $trr_c;
				}
			}
			$settings['flag_choice'] = $trr_fc;
		}

		// 1.8.36: Serbian alphabet (only sent when Serbian is among the languages).
		$alfabeto_nuovo = '';
		if ( isset( $_POST['script_sr'] ) ) {
			$v       = sanitize_key( wp_unslash( $_POST['script_sr'] ) );
			$v       = in_array( $v, array( \TranslateRocket\Script::LATIN, \TranslateRocket\Script::CYRILLIC ), true ) ? $v : '';
			$scripts = ( isset( $settings['scripts'] ) && is_array( $settings['scripts'] ) ) ? $settings['scripts'] : array();
			if ( '' !== $v && $v !== \TranslateRocket\Script::choice( 'sr' ) ) {
				$alfabeto_nuovo = $v;
			}
			if ( '' === $v ) {
				unset( $scripts['sr'] );
			} else {
				$scripts['sr'] = $v;
			}
			$settings['scripts'] = $scripts;
		}

		Settings::update( $settings );

		if ( '' !== $alfabeto_nuovo ) {
			// The translations already saved follow: a first slice now, the rest in the background.
			\TranslateRocket\Script::start_conversion( 'sr' );
			\TranslateRocket\Script::convert_step( 'sr', 3.0 );
			\TranslateRocket\Strings::flush_maps( 'sr' );
			\TranslateRocket\Cache::flush_later();
		}
		// The visibility just chosen here supersedes a pending "Go online" step.
		if ( get_option( \TranslateRocket\Coexistence::PENDING ) ) {
			delete_option( \TranslateRocket\Coexistence::PENDING );
		}
		// Any settings change can alter the output — drop any cached pages.
		\TranslateRocket\Cache::flush();

		if ( ! empty( $settings['translate_interface'] ) ) {
			$this->ensure_language_packs( $targets );
		}

		// (A check on an old language cap, gone since 0.7.0, was left here and raised «Undefined variable
		// $over» on every save: on a site showing PHP warnings it could break the redirect — 5/10/2026.)
		$redirect = array(
			'page'    => 'translate-rocket',
			'updated' => '1',
		);
		wp_safe_redirect( add_query_arg( $redirect, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Download the WordPress language packs (core + themes + plugins) for the
	 * target languages, so the interface shows up translated on their pages.
	 * Only fetches what is missing; safe to call on every save.
	 *
	 * @param string[] $targets Target language codes.
	 */
	private function ensure_language_packs( array $targets ): void {
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( ! wp_can_install_language_pack() ) {
			return;
		}
		$installed = get_available_languages();
		$added     = false;
		$wanted    = array();
		foreach ( $targets as $code ) {
			$wanted[] = Languages::locale( $code );
			if ( 'formal' === Languages::address_form( $code ) ) {
				$wanted[] = Languages::formal_locale( $code );
			}
		}
		foreach ( $wanted as $loc ) {
			if ( '' === $loc || 'en_US' === $loc || in_array( $loc, $installed, true ) ) {
				continue;
			}
			if ( wp_download_language_pack( $loc ) ) {
				$added = true;
			}
		}
		if ( ! $added ) {
			return;
		}
		// Refresh and pull theme/plugin translations for the new locales too.
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		wp_update_plugins();
		wp_update_themes();
		$updates = wp_get_translation_updates();
		if ( ! empty( $updates ) ) {
			$upgrader = new \Language_Pack_Upgrader( new \Automatic_Upgrader_Skin() );
			$upgrader->bulk_upgrade( $updates );
		}
	}

	/**
	 * Handle the manual translation editor submission.
	 */
	public function maybe_save_translations(): void {
		if ( ! isset( $_POST['trrocket_translations_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['trrocket_translations_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'trrocket_save_translations' ) ) {
			return;
		}

		$lang    = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( ! in_array( $lang, $targets, true ) ) {
			return;
		}

		$rifiutate = 0;
		if ( isset( $_POST['tr'] ) && is_array( $_POST['tr'] ) ) {
			$scritte = Strings::changed_only( wp_unslash( $_POST['tr'] ), $lang ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in changed_only().
			foreach ( $scritte as $string_id => $translation ) {
				if ( ! Strings::save_translation( (int) $string_id, $lang, $translation, 2, 'manual' ) ) {
					++$rifiutate;
				}
			}
		}

		if ( isset( $_POST['post_id'], $_POST['slug'] ) ) {
			$pid = (int) $_POST['post_id'];
			if ( $pid > 0 && current_user_can( 'edit_post', $pid ) ) {
				Slugs::set_by_hand( $pid, $lang, sanitize_text_field( wp_unslash( $_POST['slug'] ) ) );
			}
		}

		$this->redirect_editor( $lang, 'saved', $rifiutate );
	}

	/**
	 * Handle the copy-paste (Google Translate) import.
	 */
	public function maybe_import_translations(): void {
		if ( ! isset( $_POST['trrocket_import_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['trrocket_import_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'trrocket_import_translations' ) ) {
			return;
		}

		$lang    = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( ! in_array( $lang, $targets, true ) ) {
			return;
		}

		$raw = isset( $_POST['cp_import'] ) ? (string) wp_unslash( $_POST['cp_import'] ) : ''; // phpcs:ignore WordPress.Security

		// Empty paste: never touch existing translations.
		if ( '' === trim( $raw ) ) {
			$this->redirect_editor( $lang, 'noimport' );
		}

		$ids = array();
		if ( isset( $_POST['cp_ids'] ) ) {
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['cp_ids'] ) ) ) as $id ) {
				$ids[] = (int) $id;
			}
		}

		$pairs = self::paste_pairs( $raw, count( $ids ) );
		if ( null === $pairs ) {
			$this->redirect_editor( $lang, 'noimport' );
		}
		$originals = Strings::originals_by_id( array_values( array_filter( $ids ) ) );
		foreach ( $pairs as $idx => $text ) {
			if ( ! isset( $ids[ $idx ] ) || $ids[ $idx ] <= 0 ) {
				continue;
			}
			$orig = (string) ( $originals[ $ids[ $idx ] ] ?? '' );
			if ( '' === $orig || ! self::paste_plausible( $orig, $text ) ) {
				continue;
			}
			Strings::save_translation( $ids[ $idx ], $lang, sanitize_text_field( $text ) );
		}

		$this->redirect_editor( $lang, 'imported' );
	}

	/**
	 * The pasted translations, by position in the list (0-based).
	 *
	 * 8/10/2026 (a user's site: the cookie banner showed a blog post): a line WITHOUT a number used to
	 * take the place of the item in the same position, so a long text that Google Translate split over
	 * two lines pushed its second half onto another sentence. Now a line without a number continues
	 * the numbered line before it. Only a paste with no numbers at all is matched by order, and only
	 * when it has exactly as many lines as the list.
	 *
	 * @param string $raw   Pasted text.
	 * @param int    $count Items in the list.
	 * @return array<int,string>|null Null when the paste cannot be matched safely.
	 */
	public static function paste_pairs( string $raw, int $count ): ?array {
		$lines = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $raw ) as $l ) {
			$l = trim( (string) $l );
			if ( '' !== $l && 0 !== strpos( $l, '```' ) ) {
				$lines[] = $l;
			}
		}
		$numbered = false;
		foreach ( $lines as $l ) {
			if ( preg_match( '/^\d+[\.\)]\s*/u', $l ) ) {
				$numbered = true;
				break;
			}
		}
		if ( ! $numbered ) {
			return count( $lines ) === $count ? $lines : null;
		}
		$out = array();
		$cur = null;
		foreach ( $lines as $l ) {
			if ( preg_match( '/^(\d+)[\.\)]\s*(.*)$/u', $l, $m ) ) {
				$idx = (int) $m[1] - 1;
				if ( $idx < 0 || $idx >= $count || isset( $out[ $idx ] ) ) {
					$cur = null; // out of range or repeated: never guess
					continue;
				}
				$out[ $idx ] = trim( $m[2] );
				$cur         = $idx;
			} elseif ( null !== $cur ) {
				$out[ $cur ] .= ' ' . $l; // the rest of the same item, broken over lines
			}
		}
		return array_filter( $out, 'strlen' );
	}

	/**
	 * A translation that cannot belong to its original: a short label that comes back as a
	 * paragraph, or a paragraph that comes back as two words (the sign of a list that slipped).
	 *
	 * @param string $orig Original.
	 * @param string $tr   Translation.
	 */
	public static function paste_plausible( string $orig, string $tr ): bool {
		$lo = function_exists( 'mb_strlen' ) ? mb_strlen( $orig ) : strlen( $orig );
		$lt = function_exists( 'mb_strlen' ) ? mb_strlen( $tr ) : strlen( $tr );
		return $lt <= max( 60, 4 * $lo + 40 ) && $lt * 6 + 10 >= $lo;
	}

	/**
	 * Delete a page's translations for a language (intentional reset).
	 */
	public function maybe_delete_page_translations(): void {
		if ( ! isset( $_POST['trrocket_delete_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_delete_nonce'] ) ), 'trrocket_delete_page' ) ) {
			return;
		}

		$lang    = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( ! in_array( $lang, $targets, true ) ) {
			return;
		}
		$loc = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';
		if ( '' === $loc ) {
			return;
		}

		\TranslateRocket\PageReset::reset( $loc, $lang );
		$this->redirect_editor( $lang, 'reset' );
	}

	/**
	 * Put back the translations removed by "Translate again".
	 */
	public function maybe_undo_reset(): void {
		if ( ! isset( $_GET['trrocket_undo'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below.
			return;
		}
		$id = sanitize_key( wp_unslash( $_GET['trrocket_undo'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'trrocket_undo_' . $id );
		$n    = \TranslateRocket\PageReset::undo( $id );
		$lang = isset( $_GET['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) ) : '';
		$args = array(
			'page'   => 'translate-rocket-strings',
			'lang'   => $lang,
			'undone' => null === $n ? '0' : (string) (int) $n,
		);
		if ( isset( $_GET['loc'] ) ) {
			$args['loc'] = sanitize_text_field( wp_unslash( $_GET['loc'] ) );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Remove a page from tracking entirely (stale / accidental 404 cleanup).
	 */
	public function maybe_forget_page(): void {
		if ( isset( $_POST['trrocket_rekept_nonce'] ) ) {
			$this->rekept_page();
		}
		if ( ! isset( $_POST['trrocket_forget_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_forget_nonce'] ) ), 'trrocket_forget_page' ) ) {
			return;
		}
		$loc = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';
		if ( '' !== $loc ) {
			Strings::forget_page( $loc );
		}
		$lang = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'translate-rocket-strings',
					'lang'      => $lang,
					'forgotten' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Run a migration import from another plugin.
	 */
	public function maybe_import_external(): void {
		if ( ! isset( $_POST['trrocket_import_ext_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_import_ext_nonce'] ) ), 'trrocket_import_ext' ) ) {
			return;
		}

		$id       = isset( $_POST['importer'] ) ? sanitize_key( $_POST['importer'] ) : '';
		$importer = Importers::get( $id );
		$count    = 0;
		if ( $importer && $importer->is_available() ) {
			// A WPML/Polylang site can hold hundreds of translated posts, each split
			// into many body chunks — thousands of writes in one request. Give it room
			// on hosts with a tight default execution time (30s on much shared hosting),
			// or the request is killed mid-import and the redirect below never runs, so
			// the user just sees "nothing happens". The import is idempotent, so a retry
			// after a timeout is safe anyway.
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- disabled on some hosts; failing silently is fine.
			}
			// 26/10/2026: a stepped import (TranslatePress) starts again from the beginning only when the button is pressed;
			// the next steps, sent by the page itself, go on from where the last one stopped.
			if ( empty( $_POST['trr_continue'] ) ) {
				delete_option( \TranslateRocket\Importers\TranslatePressImporter::CURSOR );
			}
			Strings::batch_start();
			$result = $importer->import();
			Strings::batch_end();
			$count  = (int) ( $result['count'] ?? 0 );
			if ( ! empty( $result['more'] ) ) {
				wp_safe_redirect( add_query_arg( array( 'page' => 'translate-rocket-import', 'import_more' => $id, 'imported_so' => $count ), admin_url( 'admin.php' ) ) );
				exit;
			}
			// Un importatore puo' rifiutarsi con un motivo (per esempio: il vecchio
			// plugin dice che il sito e' scritto in un'altra lingua). Prima la bacheca
			// mostrava solo «0 importate», e l'utente non sapeva perche'.
			$errore = (string) ( $result['error'] ?? '' );
			// Imported strings won't show on the front end until caches are cleared —
			// the CSV/TMX/Weglot paths already flush; the migration path must too.
			\TranslateRocket\Cache::flush();
		}

		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'         => 'translate-rocket-import',
						'imported_n'   => $count,
						'import_error' => isset( $errore ) ? $errore : '',
					),
					static function ( $v ) {
						return '' !== $v;
					}
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Stream the translation memory as a TMX 1.4 file (the standard translation-memory
	 * format — portable to CAT tools and to other TranslateRocket sites).
	 */
	public function maybe_export_tmx(): void {
		if ( ! isset( $_GET['trrocket_export_tmx'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'trrocket_export_tmx' );

		$source = strtolower( (string) Settings::get()['source_language'] );
		$langs  = array_values( (array) Settings::get()['target_languages'] );
		$rows   = Strings::export_rows( $langs );

		nocache_headers();
		header( 'Content-Type: application/x-tmx+xml; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="translaterocket-' . gmdate( 'Y-m-d' ) . '.tmx"' );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<tmx version="1.4">' . "\n";
		echo '<header creationtool="TranslateRocket" creationtoolversion="' . self::xml( TRROCKET_VERSION ) . '" datatype="PlainText" segtype="sentence" adminlang="' . self::xml( self::bcp47( $source ) ) . '" srclang="' . self::xml( self::bcp47( $source ) ) . '" o-tmf="TranslateRocket"/>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML export; every value escaped via self::xml().
		echo '<body>' . "\n";
		foreach ( $rows as $r ) {
			$src = (string) $r['o'];
			if ( '' === trim( $src ) ) {
				continue;
			}
			$tuvs = '';
			foreach ( $langs as $l ) {
				$t = isset( $r['tr'][ $l ] ) ? (string) $r['tr'][ $l ] : '';
				if ( '' === trim( $t ) ) {
					continue;
				}
				$tuvs .= "\t\t<tuv xml:lang=\"" . self::xml( self::bcp47( (string) $l ) ) . "\"><seg>" . self::xml( $t ) . "</seg></tuv>\n";
			}
			if ( '' === $tuvs ) {
				continue; // No translations for this source — skip it.
			}
			echo "\t<tu>\n";
			// Type and context travel with the unit (TMX 1.4 <prop>, before the <tuv>s). The
			// same words can be page text, an aria-label and an og:site_name at once; without
			// these, re-importing our own file restored only one of them (22/09/2026).
			echo "\t\t<prop type=\"x-trrocket-type\">" . self::xml( (string) ( $r['type'] ?? 'text' ) ) . "</prop>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML export; escaped via self::xml().
			if ( '' !== (string) ( $r['ctx'] ?? '' ) ) {
				echo "\t\t<prop type=\"x-trrocket-context\">" . self::xml( (string) $r['ctx'] ) . "</prop>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML export; escaped via self::xml().
			}
			echo "\t\t<tuv xml:lang=\"" . self::xml( self::bcp47( $source ) ) . "\"><seg>" . self::xml( $src ) . "</seg></tuv>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML export; values escaped via self::xml().
			echo $tuvs; // phpcs:ignore WordPress.Security.EscapeOutput -- each <seg> escaped via self::xml().
			echo "\t</tu>\n";
		}
		echo '</body>' . "\n" . '</tmx>' . "\n";
		exit;
	}

	/**
	 * XML-escape a value for TMX output.
	 */
	private static function xml( string $s ): string {
		return htmlspecialchars( $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * Format a language code as a BCP-47 tag for xml:lang (e.g. pt-br -> pt-BR).
	 */
	private static function bcp47( string $code ): string {
		$code = strtolower( $code );
		if ( false === strpos( $code, '-' ) ) {
			return $code;
		}
		list( $l, $r ) = explode( '-', $code, 2 );
		return $l . '-' . strtoupper( $r );
	}

	/**
	 * Map a TMX language tag onto one of our target codes (exact, then base language).
	 *
	 * @param string[] $targets Lowercased target language codes.
	 */
	private static function match_target( string $lang, array $targets ): string {
		$lang = strtolower( $lang );
		if ( in_array( $lang, $targets, true ) ) {
			return $lang;
		}
		$base = (string) strtok( $lang, '-' );
		return in_array( $base, $targets, true ) ? $base : '';
	}

	/**
	 * Import a TMX file: each translation unit's source-language segment is the key and
	 * every matching target-language segment is stored. Parsed with no DTD/entity
	 * expansion and no network access (XXE / billion-laughs safe).
	 */
	public function maybe_import_tmx(): void {
		if ( ! isset( $_POST['trrocket_tmx_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_tmx_nonce'] ) ), 'trrocket_import_tmx' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'translate-rocket' ) );
		}
		$redirect = static function ( array $args ) {
			wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'translate-rocket-import' ), $args ), admin_url( 'admin.php' ) ) );
			exit;
		};
		if ( empty( $_FILES['trrocket_tmx']['tmp_name'] ) || ! is_uploaded_file( $_FILES['trrocket_tmx']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated path, guarded by is_uploaded_file().
			$redirect( array( 'tmx_error' => '1' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- reading the uploaded temp file.
		$xml = file_get_contents( sanitize_text_field( $_FILES['trrocket_tmx']['tmp_name'] ) );
		if ( false === $xml || '' === trim( (string) $xml ) ) {
			$redirect( array( 'tmx_error' => '1' ) );
		}
		// Refuse a DTD outright — TMX needs none, and it's the simplest XXE defence.
		if ( false !== stripos( (string) $xml, '<!DOCTYPE' ) ) {
			$redirect( array( 'tmx_error' => '1' ) );
		}

		// XXE protection: LIBXML_NONET blocks network entities, and since libxml
		// 2.9 external entity loading is disabled by default (so the deprecated
		// libxml_disable_entity_loader() is no longer needed).
		$use = libxml_use_internal_errors( true );
		$doc = simplexml_load_string( (string) $xml, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $use );
		if ( false === $doc || ! isset( $doc->body ) ) {
			$redirect( array( 'tmx_error' => '1' ) );
		}

		$source  = strtolower( (string) Settings::get()['source_language'] );
		$targets = array_map( 'strtolower', array_values( (array) Settings::get()['target_languages'] ) );
		$xmlns   = 'http://www.w3.org/XML/1998/namespace';
		$count   = 0;

		// Una sola transazione per tutto il file: vedi Strings::batch_start().
		Strings::batch_start();
		foreach ( $doc->body->tu as $tu ) {
			$segs = array();
			foreach ( $tu->tuv as $tuv ) {
				$attrs = $tuv->attributes( $xmlns );
				$lang  = ( $attrs && isset( $attrs['lang'] ) ) ? strtolower( (string) $attrs['lang'] ) : '';
				if ( '' === $lang ) {
					continue;
				}
				$segs[ $lang ] = isset( $tuv->seg ) ? (string) $tuv->seg : '';
			}
			$src_text = isset( $segs[ $source ] ) ? $segs[ $source ] : '';
			if ( '' === trim( $src_text ) ) {
				// Trados, memoQ, OmegaT write the full code (en-US, en-GB): the same
				// fallback match_target() uses for the target side. Before, such a file
				// loaded fine and imported zero (casi raccolti, importatori 26, 25/9/2026).
				foreach ( $segs as $l => $t ) {
					if ( strtok( str_replace( '_', '-', (string) $l ), '-' ) === $source && '' !== trim( $t ) ) {
						$src_text = $t;
						break;
					}
				}
			}
			if ( '' === trim( $src_text ) ) {
				continue;
			}
			// Our own export says which kind of string each unit is; a file from any
			// other tool does not.
			$tipo = null;
			$ctx  = null;
			foreach ( $tu->prop as $prop ) {
				$nome = (string) $prop['type'];
				if ( 'x-trrocket-type' === $nome ) {
					$tipo = (string) $prop;
				} elseif ( 'x-trrocket-context' === $nome ) {
					$ctx = (string) $prop;
				}
			}
			foreach ( $segs as $lang => $text ) {
				if ( '' === trim( $text ) ) {
					continue;
				}
				$target = self::match_target( $lang, $targets );
				if ( '' === $target || $target === $source ) {
					continue;
				}
				if ( null !== $tipo ) {
					// Ours: restored exactly as it was exported, identical ones included.
					$fatto = Strings::store_imported( $src_text, $target, $text, '' !== $tipo ? $tipo : 'text', ( null !== $ctx && '' !== $ctx ) ? $ctx : null );
				} else {
					// Another tool's: in the shape the page shows, and on every kind of
					// string with those words (text, aria-label, og:title...).
					$fatto = \TranslateRocket\Importers\Comune::ovunque( $src_text, $target, $text );
				}
				if ( $fatto ) {
					++$count;
				}
			}
		}
		Strings::batch_end();
		\TranslateRocket\Cache::flush();
		$redirect( array( 'tmx_imported' => $count ) );
	}

	/**
	 * Stream every translation as a UTF-8 CSV (one column per target language).
	 */
	public function maybe_export_csv(): void {
		if ( ! isset( $_GET['trrocket_export'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'trrocket_export_csv' );

		$langs = array_values( (array) Settings::get()['target_languages'] );
		$rows  = Strings::export_rows( $langs );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="translaterocket-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// A cell starting with = + - @ (or a tab/CR) is executed as a formula by
		// Excel/Sheets — a translation crafted that way could run on the admin's
		// machine when they open the export. Neutralise with a leading apostrophe
		// (the spreadsheet convention for "this is text").
		$guard = static function ( $v ) {
			$v = (string) $v;
			return ( '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ) ? "'" . $v : $v;
		};

		$out = fopen( 'php://output', 'w' );
		echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel shows accents correctly.
		// Explicit enclosure + empty escape: RFC 4180 round-trip (quotes doubled,
		// never backslash-escaped) and no PHP 8.4 implicit-$escape deprecation.
		fputcsv( $out, array_merge( array( 'original', 'type', 'context' ), $langs ), ',', '"', '' );
		foreach ( $rows as $r ) {
			$line = array( $guard( $r['o'] ), $guard( $r['type'] ), $guard( $r['ctx'] ) );
			foreach ( $langs as $l ) {
				$line[] = isset( $r['tr'][ $l ] ) ? $guard( $r['tr'][ $l ] ) : '';
			}
			fputcsv( $out, $line, ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the php://output stream of this CSV download; WP_Filesystem has no equivalent.
		exit;
	}

	/**
	 * Import translations from an uploaded Weglot CSV export.
	 */
	public function maybe_import_weglot(): void {
		if ( ! isset( $_POST['trrocket_weglot_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_weglot_nonce'] ) ), 'trrocket_import_weglot' ) ) {
			return;
		}

		$redirect = function ( $args ) {
			wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'translate-rocket-import' ), $args ), admin_url( 'admin.php' ) ) );
			exit;
		};

		if ( empty( $_FILES['trrocket_weglot_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['trrocket_weglot_csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated path, guarded by is_uploaded_file().
			$redirect( array( 'weglot_error' => 'nofile' ) );
		}
		if ( (int) ( $_FILES['trrocket_weglot_csv']['size'] ?? 0 ) > 10 * 1024 * 1024 ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- integer-cast file size, not string input.
			$redirect( array( 'weglot_error' => 'toobig' ) );
		}

		// A near-limit file can be tens of thousands of rows; give it room on
		// hosts with a tight default execution time (the import is idempotent).
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- set_time_limit is disabled on some hosts; failing silently is fine.
		}

		$fallback = isset( $_POST['trrocket_weglot_lang'] ) ? sanitize_key( wp_unslash( $_POST['trrocket_weglot_lang'] ) ) : '';
		Strings::batch_start();
		$result = \TranslateRocket\Importers\WeglotCsv::import(
			(string) $_FILES['trrocket_weglot_csv']['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- server-generated temp path, is_uploaded_file-checked above.
			$fallback
		);
		Strings::batch_end();

		if ( '' !== $result['error'] ) {
			// WeglotCsv::import() returns a stable machine code ('columns' | 'open');
			// the notice renderer owns the localized wording.
			$redirect( array( 'weglot_error' => $result['error'] ) );
		}

		\TranslateRocket\Cache::flush();
		$redirect(
			array(
				'weglot_imported' => (int) $result['count'],
				'weglot_skipped'  => (int) $result['skipped_lang'],
			)
		);
	}

	/**
	 * Import translations from an uploaded CSV produced by the export above.
	 */
	public function maybe_import_csv(): void {
		if ( ! isset( $_POST['trrocket_csv_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_csv_nonce'] ) ), 'trrocket_import_csv' ) ) {
			return;
		}

		$redirect = function ( $args ) {
			wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'translate-rocket-import' ), $args ), admin_url( 'admin.php' ) ) );
			exit;
		};

		if ( empty( $_FILES['trrocket_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['trrocket_csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated path, guarded by is_uploaded_file().
			$redirect( array( 'csv_error' => 'nofile' ) );
		}

		$fh = fopen( $_FILES['trrocket_csv']['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- streaming an uploaded temp file (is_uploaded_file-checked); WP_Filesystem cannot fgetcsv().
		if ( ! $fh ) {
			$redirect( array( 'csv_error' => 'open' ) );
		}

		$header = fgetcsv( $fh, 0, ',', '"', '' );
		if ( ! $header ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the fopen() stream above.
			$redirect( array( 'csv_error' => 'empty' ) );
		}
		// Strip a UTF-8 BOM from the first header cell if present.
		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $header[0] );

		// Map column index -> language code (only known target languages).
		$targets   = (array) Settings::get()['target_languages'];
		$lang_cols = array();
		foreach ( $header as $i => $name ) {
			$name = strtolower( trim( (string) $name ) );
			if ( $i >= 3 && in_array( $name, $targets, true ) ) {
				$lang_cols[ $i ] = $name;
			}
		}

		// Undo the export's formula-injection guard: a leading apostrophe that
		// shields a = + - @ (or tab/CR) is transport armour, not content.
		$unguard = static function ( string $v ): string {
			return ( strlen( $v ) > 1 && "'" === $v[0] && false !== strpos( "=+-@\t\r", $v[1] ) ) ? substr( $v, 1 ) : $v;
		};

		$count = 0;
		Strings::batch_start();
		while ( ( $row = fgetcsv( $fh, 0, ',', '"', '' ) ) !== false ) {
			$original = isset( $row[0] ) ? $unguard( (string) $row[0] ) : '';
			$type     = isset( $row[1] ) && '' !== $row[1] ? $unguard( (string) $row[1] ) : 'text';
			$context  = isset( $row[2] ) && '' !== $row[2] ? $unguard( (string) $row[2] ) : null;
			if ( '' === trim( $original ) ) {
				continue;
			}
			foreach ( $lang_cols as $i => $lang ) {
				$tr = isset( $row[ $i ] ) ? $unguard( (string) $row[ $i ] ) : '';
				if ( '' !== trim( $tr ) && Strings::save_by_source( $original, $lang, $tr, $type, $context ) ) {
					++$count;
				}
			}
		}
		Strings::batch_end();
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the fopen() stream above.

		\TranslateRocket\Cache::flush();
		$redirect( array( 'csv_imported' => $count ) );
	}

	/**
	 * Render the import (migrate from another plugin) page.
	 */
	public function render_import_page(): void {
		$copies_of = CopyCleanupAdmin::requested();
		if ( $copies_of ) {
			echo '<div class="wrap trrocket-wrap">';
			self::header( 'translate-rocket-import' );
			CopyCleanupAdmin::render( $copies_of );
			echo '</div>';
			return;
		}
		?>
		<div class="wrap trrocket-wrap">
			<?php self::header( 'translate-rocket-import' ); ?>
			<?php \TranslateRocket\Admin\ExternalAiPage::render(); // 1.8.21: translate with the chat AI you already have ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Import translations', 'translate-rocket' ); ?><?php $this->info( __( 'Already used another translation plugin? Bring its translations into TranslateRocket so you don’t start over.', 'translate-rocket' ) ); ?></h1>

			<?php if ( isset( $_GET['import_error'] ) && 'source_mismatch' === $_GET['import_error'] ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-error">
					<p><strong><?php esc_html_e( 'Nothing was imported, on purpose.', 'translate-rocket' ); ?></strong>
					<?php esc_html_e( 'The plugin you are coming from says your site is written in a different language from the one set in TranslateRocket. Importing now would pair every sentence with the wrong side. Set the source language in TranslateRocket to the language your pages are written in, then import again.', 'translate-rocket' ); ?></p>
				</div>
			<?php elseif ( isset( $_GET['import_more'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-info">
					<p><strong>
						<?php
						/* translators: %d: number of translations imported so far. */
						printf( esc_html__( 'Importing… %d translations so far. Keep this page open: it goes on by itself.', 'translate-rocket' ), (int) $_GET['imported_so'] ); // phpcs:ignore WordPress.Security.NonceVerification
						?>
					</strong></p>
					<form method="post" action="" id="trr-import-continue">
						<?php wp_nonce_field( 'trrocket_import_ext', 'trrocket_import_ext_nonce' ); ?>
						<input type="hidden" name="importer" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['import_more'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification ?>" />
						<input type="hidden" name="trr_continue" value="1" />
						<button type="submit" class="button"><?php esc_html_e( 'Continue', 'translate-rocket' ); ?></button>
					</form>
					<script>setTimeout(function(){var f=document.getElementById('trr-import-continue');if(f){f.submit();}},800);</script>
				</div>
			<?php elseif ( isset( $_GET['imported_n'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						/* translators: %d: number of imported translations. */
						printf( esc_html__( 'Imported %d translations.', 'translate-rocket' ), (int) $_GET['imported_n'] ); // phpcs:ignore WordPress.Security.NonceVerification
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['csv_imported'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of translations imported from the CSV. */
					printf( esc_html__( 'Imported %d translations from CSV.', 'translate-rocket' ), (int) $_GET['csv_imported'] ); // phpcs:ignore WordPress.Security.NonceVerification
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['csv_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not read the CSV file. Please upload a valid .csv exported from TranslateRocket.', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['tmx_imported'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of translations imported from TMX. */
					printf( esc_html__( 'Imported %d translations from TMX.', 'translate-rocket' ), (int) $_GET['tmx_imported'] ); // phpcs:ignore WordPress.Security.NonceVerification
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['tmx_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not read the TMX file. Please upload a valid .tmx (without a DTD).', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['weglot_imported'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of translations imported from the Weglot export. */
					printf( esc_html__( 'Imported %d translations from your Weglot export.', 'translate-rocket' ), (int) $_GET['weglot_imported'] ); // phpcs:ignore WordPress.Security.NonceVerification
					if ( ! empty( $_GET['weglot_skipped'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
						echo ' ';
						/* translators: %d: number of rows skipped because their language is not configured. */
						printf( esc_html__( '%d rows were skipped because their language is not configured as a target here.', 'translate-rocket' ), (int) $_GET['weglot_skipped'] ); // phpcs:ignore WordPress.Security.NonceVerification
					}
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['weglot_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-error is-dismissible"><p>
					<?php
					$weglot_error = sanitize_key( wp_unslash( $_GET['weglot_error'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
					if ( 'columns' === $weglot_error ) {
						esc_html_e( 'This does not look like a Weglot export: the header has no word_from / word_to columns.', 'translate-rocket' );
					} elseif ( 'toobig' === $weglot_error ) {
						esc_html_e( 'The file is too large (10 MB maximum). Export from Weglot in smaller batches, e.g. one language at a time.', 'translate-rocket' );
					} else {
						esc_html_e( 'Could not read the file. Please upload the .csv exported from your Weglot dashboard.', 'translate-rocket' );
					}
					?>
				</p></div>
			<?php endif; ?>

			<p class="trrocket-tagline"><?php esc_html_e( 'Bring your translations over from another plugin — no need to start from scratch.', 'translate-rocket' ); ?></p>

			<?php \TranslateRocket\Importers\Check::render(); ?>

			<div class="trrocket-card">
				<p class="description"><?php esc_html_e( 'Existing TranslateRocket translations are kept; imported strings are added or filled in.', 'translate-rocket' ); ?></p>
				<?php
				foreach ( Importers::all() as $importer ) :
					$available = $importer->is_available();
					$count     = $available ? $importer->count_available() : 0;
					?>
					<h3><?php echo esc_html( $importer->label() ); ?></h3>
					<?php if ( $available && $count > 0 ) : ?>
						<p>
							<?php
							/* translators: %d: number of translated pages, terms or strings found. */
							// Polylang and WPML count translated pages and terms, TranslatePress counts
							// strings: «5 found» then «Imported 33 translations» read as a contradiction
							// (seen recording the wordpress.org screenshots, 30/09/2026).
							// 1.8.86: «1 translated items found» read wrong — singular and plural from _n().
							printf( esc_html( _n( '%d translated item found (pages, terms or strings).', '%d translated items found (pages, terms or strings).', (int) $count, 'translate-rocket' ) ), (int) $count );
							?>
						</p>
						<form method="post" action="">
							<?php wp_nonce_field( 'trrocket_import_ext', 'trrocket_import_ext_nonce' ); ?>
							<input type="hidden" name="importer" value="<?php echo esc_attr( $importer->id() ); ?>" />
							<?php
							submit_button(
								/* translators: %s: source plugin name. */
								sprintf( __( 'Import from %s', 'translate-rocket' ), $importer->label() ),
								'primary',
								'submit',
								false
							);
							?>
						</form>
					<?php elseif ( $available ) : ?>
						<p class="description"><?php esc_html_e( 'Detected, but there are no translations to import yet.', 'translate-rocket' ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Not detected (the plugin is not installed or configured).', 'translate-rocket' ); ?></p>
					<?php endif; ?>
					<?php
					if ( $available ) {
						// D66 (Oliver, 31/12/2026): a language taken off the other plugin's list is not imported; say which.
						if ( $importer instanceof \TranslateRocket\Importers\TranslatePressImporter ) {
							$trr_fuori = $importer->left_out_languages();
							if ( ! empty( $trr_fuori ) ) {
								echo '<p class="description trr-lingue-fuori">' . esc_html(
									sprintf(
										/* translators: 1: plugin name, 2: list of languages. */
										__( 'Not imported: %2$s. %1$s still holds these translations, but the language is no longer in its list of languages. To bring them in, add the language to that list again in the %1$s settings, save, and run the import once more.', 'translate-rocket' ),
										$importer->label(),
										implode( ', ', $trr_fuori )
									)
								) . '</p>';
							}
						}
						CopyCleanupAdmin::intro( $importer );
						$avviso_modelli = \TranslateRocket\Importers\BuilderTemplates::notice( $importer->label() );
						if ( '' !== $avviso_modelli ) {
							echo '<p class="description trr-modelli-lingua">' . esc_html( $avviso_modelli ) . '</p>';
						}
						// I menu per lingua: finora non li nominava nessuno, e chi si trovava
						// «Header PT» in Aspetto cancellava a caso. Qui si dice che non serve.
						$avviso_menu = \TranslateRocket\Importers\BuilderTemplates::menus_notice( $importer->label() );
						if ( '' !== $avviso_menu ) {
							echo '<p class="description trr-menu-lingua">' . esc_html( $avviso_menu ) . '</p>';
						}
					}
					?>
				<?php endforeach; ?>

				<h3>Weglot</h3>
				<p class="description"><?php esc_html_e( 'Weglot keeps translations in its cloud, so there is nothing to detect locally. Export them from your Weglot dashboard (Translations → Export, CSV format) and upload the file here.', 'translate-rocket' ); ?></p>
				<?php if ( empty( Settings::get()['target_languages'] ) ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to the plugin settings. */
							esc_html__( 'Add your target languages in %s first, then upload the export.', 'translate-rocket' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket' ) ) . '">' . esc_html__( 'Settings', 'translate-rocket' ) . '</a>'
						);
						?>
					</p>
				<?php else : ?>
				<form method="post" action="" enctype="multipart/form-data">
					<?php wp_nonce_field( 'trrocket_import_weglot', 'trrocket_weglot_nonce' ); ?>
					<p>
						<input type="file" name="trrocket_weglot_csv" accept=".csv,text/csv" required />
					</p>
					<p>
						<label for="trrocket-weglot-lang"><?php esc_html_e( 'Language of the file (used only when the export has no language column):', 'translate-rocket' ); ?></label>
						<select name="trrocket_weglot_lang" id="trrocket-weglot-lang">
							<?php foreach ( (array) ( Settings::get()['target_languages'] ?? array() ) as $weglot_target ) : ?>
								<option value="<?php echo esc_attr( (string) $weglot_target ); ?>"><?php echo esc_html( Languages::label( (string) $weglot_target ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<?php submit_button( __( 'Import from Weglot', 'translate-rocket' ), 'primary', 'submit', false ); ?>
				</form>
				<?php endif; ?>

				<?php \TranslateRocket\Importers\Universal::render( current_user_can( 'manage_options' ) ); ?>

				<hr>
				<p class="description"><?php esc_html_e( 'Note: Polylang and WPML store translations as separate posts, so their import brings over string translations, titles, slugs and matching body text (best effort).', 'translate-rocket' ); ?></p>
			</div>

			<h1 class="trr-page-title" style="margin-top:28px"><?php esc_html_e( 'Export & import (CSV)', 'translate-rocket' ); ?><?php $this->info( __( 'Download all your translations as a spreadsheet (one column per language) for backup or offline editing, then upload it back.', 'translate-rocket' ) ); ?></h1>
			<div class="trrocket-card">
				<h3><?php esc_html_e( 'Export all translations', 'translate-rocket' ); ?></h3>
				<p class="description"><?php esc_html_e( 'A UTF-8 CSV with columns: original, type, context, and one column per language. Opens in Excel, Google Sheets or Numbers.', 'translate-rocket' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'page' => 'translate-rocket-import', 'trrocket_export' => 'csv' ), admin_url( 'admin.php' ) ), 'trrocket_export_csv' ) ); ?>">
						&#11015; <?php esc_html_e( 'Download CSV', 'translate-rocket' ); ?>
					</a>
				</p>

				<hr>

				<h3><?php esc_html_e( 'Import from CSV', 'translate-rocket' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Upload a CSV in the same format. Non-empty cells update the matching translation; blank cells are left untouched.', 'translate-rocket' ); ?></p>
				<form method="post" action="" enctype="multipart/form-data">
					<?php wp_nonce_field( 'trrocket_import_csv', 'trrocket_csv_nonce' ); ?>
					<input type="file" name="trrocket_csv" accept=".csv,text/csv" required />
					<?php submit_button( __( 'Import CSV', 'translate-rocket' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<h1 class="trr-page-title" style="margin-top:28px"><?php esc_html_e( 'Export & import (TMX)', 'translate-rocket' ); ?><?php $this->info( __( 'TMX is the standard translation-memory format. Export to back up your memory, move it to another TranslateRocket site, or open it in a CAT tool; import a TMX to load translations.', 'translate-rocket' ) ); ?></h1>
			<div class="trrocket-card">
				<h3><?php esc_html_e( 'Export translation memory', 'translate-rocket' ); ?></h3>
				<p class="description"><?php esc_html_e( 'A standard TMX 1.4 file: one translation unit per source string, one segment per language.', 'translate-rocket' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'page' => 'translate-rocket-import', 'trrocket_export_tmx' => '1' ), admin_url( 'admin.php' ) ), 'trrocket_export_tmx' ) ); ?>">
						&#11015; <?php esc_html_e( 'Download TMX', 'translate-rocket' ); ?>
					</a>
				</p>

				<hr>

				<h3><?php esc_html_e( 'Import TMX', 'translate-rocket' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Upload a TMX file. Segments are matched by their source-language text, then added or updated.', 'translate-rocket' ); ?></p>
				<form method="post" action="" enctype="multipart/form-data">
					<?php wp_nonce_field( 'trrocket_import_tmx', 'trrocket_tmx_nonce' ); ?>
					<input type="file" name="trrocket_tmx" accept=".tmx,application/xml,text/xml" required />
					<?php submit_button( __( 'Import TMX', 'translate-rocket' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the switcher customization settings.
	 */
	public function maybe_save_switcher(): void {
		// Only the customizer's own submit saves. The live preview posts the same form to
		// admin-ajax.php, and must never save what is only being tried out.
		if ( ! isset( $_POST['trrocket_switcher_nonce'] ) || wp_doing_ajax() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_switcher_nonce'] ) ), 'trrocket_save_switcher' ) ) {
			return;
		}

		\TranslateRocket\Cache::flush(); // The switcher appears on every page.

		$settings = Settings::get();
		if ( ! is_array( $settings['switchers'] ?? null ) ) {
			$settings['switchers'] = array();
		}

		// Add a new profile (starts as a copy of the default).
		if ( ! empty( $_POST['sw_new_profile'] ) ) {
			$slug = sanitize_key( wp_unslash( $_POST['sw_new_profile'] ) );
			if ( '' !== $slug && 'default' !== $slug && ! isset( $settings['switchers'][ $slug ] ) ) {
				// A copy of Default's look, in no place yet: header and footer stay where they are.
				$settings['switchers'][ $slug ] = array_merge(
					(array) $settings['switcher'],
					array(
						'in_menu'    => false,
						'floating'   => false,
						'in_spot'    => false,
						'footer_row' => false,
					)
				);
				Settings::update( $settings );
			}
			$this->redirect_switcher( $slug );
		}

		// Delete a profile.
		if ( ! empty( $_POST['sw_delete_profile'] ) ) {
			$slug = sanitize_key( wp_unslash( $_POST['sw_delete_profile'] ) );
			unset( $settings['switchers'][ $slug ] );
			Settings::update( $settings );
			$this->redirect_switcher( 'default' );
		}

		// Save the selected profile.
		$profile = isset( $_POST['sw_profile'] ) ? sanitize_key( wp_unslash( $_POST['sw_profile'] ) ) : 'default';
		$sw      = ( 'default' === $profile )
			? ( is_array( $settings['switcher'] ?? null ) ? $settings['switcher'] : array() )
			: ( is_array( $settings['switchers'][ $profile ] ?? null ) ? $settings['switchers'][ $profile ] : $settings['switcher'] );

		$sw = $this->switcher_from_post( $sw );

		// One profile in the header menu (6/10/2026): the one saved with «In my header menu» takes it.
		if ( ! empty( $sw['in_menu'] ) ) {
			foreach ( (array) ( $settings['switchers'] ?? array() ) as $id => $p ) {
				if ( (string) $id !== $profile && is_array( $p ) ) {
					$settings['switchers'][ $id ]['in_menu'] = false;
				}
			}
			if ( 'default' !== $profile && is_array( $settings['switcher'] ?? null ) ) {
				$settings['switcher']['in_menu']  = false;
				$settings['switcher']['floating'] = false;
				$settings['switcher']['in_spot']  = false;
			}
		}
		// One profile in the footer (1.8.1): the one saved with «Footer» takes it.
		if ( ! empty( $sw['footer_row'] ) ) {
			foreach ( (array) ( $settings['switchers'] ?? array() ) as $id => $p ) {
				if ( (string) $id !== $profile && is_array( $p ) ) {
					$settings['switchers'][ $id ]['footer_row'] = false;
				}
			}
			if ( 'default' !== $profile && is_array( $settings['switcher'] ?? null ) ) {
				$settings['switcher']['footer_row'] = false;
			}
		}
		if ( 'default' === $profile ) {
			$settings['switcher'] = $sw;
		} else {
			$sw['floating'] = false;
			$sw['in_spot']  = false;
			$settings['switchers'][ $profile ] = $sw;
		}
		Settings::update( $settings );
		$this->redirect_switcher( $profile );
	}

	/**
	 * The switcher settings posted by the customizer form, checked one by one. Used to
	 * save, and by the live preview to draw what has not been saved yet.
	 *
	 * @param array<string,mixed> $sw Current settings of the profile (kept for keys the form does not send).
	 * @return array<string,mixed>
	 */
	private function switcher_from_post( array $sw ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- both callers verify the nonce first.
		$type = isset( $_POST['sw_type'] ) ? sanitize_key( $_POST['sw_type'] ) : 'inline';
		$show = isset( $_POST['sw_show'] ) ? sanitize_key( $_POST['sw_show'] ) : 'both';
		$cur  = isset( $_POST['sw_current'] ) ? sanitize_key( $_POST['sw_current'] ) : 'show';
		$placement = isset( $_POST['sw_placement'] ) ? sanitize_key( $_POST['sw_placement'] ) : 'manual';

		$sw['type']          = in_array( $type, array( 'inline', 'list', 'dropdown', 'scroll', 'grid' ), true ) ? $type : 'inline';
		$sw['show']          = in_array( $show, array( 'both', 'flag', 'name', 'code', 'flagcode' ), true ) ? $show : 'both';
		$sw['current']       = in_array( $cur, array( 'show', 'hide' ), true ) ? $cur : 'show';
		// Placement is one either/or choice: manual (shortcode/block), in the theme's menu, OR floating.
		$sw['in_menu']       = ( 'menu' === $placement );
		$sw['in_spot']       = ( 'spot' === $placement );
		$sw['spot_selector'] = isset( $_POST['sw_spot_selector'] ) ? \TranslateRocket\Frontend\Switcher::clean_selector( wp_unslash( (string) $_POST['sw_spot_selector'] ) ) : (string) ( $sw['spot_selector'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_selector() keeps only selector characters.
		$sw['spot_where']    = ( isset( $_POST['sw_spot_where'] ) && 'start' === $_POST['sw_spot_where'] ) ? 'start' : 'end';
		$sw['spot_label']    = isset( $_POST['sw_spot_label'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_spot_label'] ) ) : (string) ( $sw['spot_label'] ?? '' );
		$sw['menu_pos']      = ( isset( $_POST['sw_menu_pos'] ) && in_array( $_POST['sw_menu_pos'], array( 'start', 'after' ), true ) ) ? sanitize_key( $_POST['sw_menu_pos'] ) : 'end';
		$sw['menu_after']    = isset( $_POST['sw_menu_after'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_menu_after'] ) ) : '';
		if ( 'after' === $sw['menu_pos'] && '' === $sw['menu_after'] ) {
			$sw['menu_pos'] = 'end';
		}
		$sw['footer_row']    = ( 'footer' === $placement ); // 1.8.1: a place of its own, no longer a box in Default
		$sw['footer_layout'] = ( isset( $_POST['sw_footer_layout'] ) && 'grid' === $_POST['sw_footer_layout'] ) ? 'grid' : 'row';
		$sw['footer_align']  = ( isset( $_POST['sw_footer_align'] ) && in_array( $_POST['sw_footer_align'], array( 'left', 'right' ), true ) ) ? sanitize_key( $_POST['sw_footer_align'] ) : 'center';
		$sw['footer_cols']   = isset( $_POST['sw_footer_cols'] ) ? max( 0, min( 6, (int) $_POST['sw_footer_cols'] ) ) : 0;
		$sw['floating']      = ( ! in_array( $placement, array( 'manual', 'menu', 'spot', 'footer' ), true ) );
		$sw['menu_phone']    = ! isset( $_POST['sw_menu_phone_shown'] ) || ! empty( $_POST['sw_menu_phone'] );
		if ( isset( $_POST['sw_menu_also_shown'] ) ) {
			$trr_ok          = \TranslateRocket\Frontend\Switcher::also_choices();
			$sw['menu_also'] = array_values( array_filter( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['sw_menu_also'] ?? array() ) ), static function ( $v ) use ( $trr_ok ) { return isset( $trr_ok[ $v ] ); } ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value checked against the real menus.
		}
		$menu_loc            = isset( $_POST['sw_menu_location'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_menu_location'] ) ) : 'auto';
		$sw['menu_location'] = ( 'auto' === $menu_loc || isset( \TranslateRocket\Frontend\Switcher::menu_locations()[ $menu_loc ] ) || preg_match( '/^nav:\d+$/', $menu_loc ) ) ? $menu_loc : 'auto';
		$sw['float_pos']     = in_array( $placement, array( 'bottom-right', 'bottom-left', 'top-right', 'top-left', 'custom' ), true ) ? $placement : 'bottom-right';
		$sw['float_x']       = isset( $_POST['sw_float_x'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_float_x'] ) ) : '';
		$sw['float_y']       = isset( $_POST['sw_float_y'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_float_y'] ) ) : '';
		$sw['english_names'] = ! empty( $_POST['sw_english'] );
		$sw['no_border']     = ! empty( $_POST['sw_no_border'] );

		$device       = isset( $_POST['sw_device'] ) ? sanitize_key( $_POST['sw_device'] ) : 'both';
		$sw['device'] = in_array( $device, array( 'both', 'desktop', 'mobile' ), true ) ? $device : 'both';

		$mobile       = isset( $_POST['sw_mobile'] ) ? sanitize_key( $_POST['sw_mobile'] ) : 'same';
		$sw['mobile'] = in_array( $mobile, array( 'same', 'flags', 'hide' ), true ) ? $mobile : 'same';

		$swidth         = isset( $_POST['sw_width'] ) ? sanitize_key( $_POST['sw_width'] ) : 'auto';
		$sw['width']    = in_array( $swidth, array( 'auto', 'small', 'medium', 'large', 'custom' ), true ) ? $swidth : 'auto';
		$wpx            = isset( $_POST['sw_width_px'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_width_px'] ) ) : '';
		$sw['width_px'] = preg_match( '/^\d+(?:\.\d+)?$/', $wpx ) ? $wpx : '';

		// Colours must be real hex values: an unvalidated colour could close the CSS
		// rule and inject arbitrary styles when interpolated into the switcher CSS.
		foreach ( array( 'text_color', 'bg_color', 'border_color', 'hover_color', 'hover_bg', 'menu_bg' ) as $key ) {
			$sw[ $key ] = isset( $_POST[ 'sw_' . $key ] )
				? (string) sanitize_hex_color( (string) wp_unslash( $_POST[ 'sw_' . $key ] ) )
				: '';
		}
		$rad          = isset( $_POST['sw_radius'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_radius'] ) ) : '';
		$sw['radius'] = preg_match( '/^\d+(?:\.\d+)?$/', $rad ) ? $rad : '';
		$font              = isset( $_POST['sw_font_family'] ) ? sanitize_key( $_POST['sw_font_family'] ) : '';
		$sw['font_family'] = isset( \TranslateRocket\Frontend\Switcher::font_stacks()[ $font ] ) ? $font : '';
		$sw['font_weight'] = ( isset( $_POST['sw_font_weight'] ) && 'bold' === $_POST['sw_font_weight'] ) ? 'bold' : 'normal';
		$fsz               = isset( $_POST['sw_font_size'] ) ? preg_replace( '/\s*px$/i', '', sanitize_text_field( wp_unslash( $_POST['sw_font_size'] ) ) ) : ''; // «14px», as the field itself suggests, was thrown away
		$sw['font_size']   = preg_match( '/^\d+(?:\.\d+)?$/', $fsz ) ? $fsz : '';
		$sw['uppercase']   = ! empty( $_POST['sw_uppercase'] );
		$div               = isset( $_POST['sw_divider'] ) ? sanitize_key( $_POST['sw_divider'] ) : 'none';
		$sw['divider']     = in_array( $div, array( 'none', 'pipe', 'bullet', 'dot', 'slash', 'dash' ), true ) ? $div : 'none';
		$shadow           = isset( $_POST['sw_shadow'] ) ? sanitize_key( $_POST['sw_shadow'] ) : 'none';
		$sw['shadow']     = in_array( $shadow, array( 'none', 'light', 'medium', 'strong' ), true ) ? $shadow : 'none';
		$anim             = isset( $_POST['sw_animation'] ) ? sanitize_key( $_POST['sw_animation'] ) : 'fade';
		$sw['animation']  = in_array( $anim, array( 'none', 'fade', 'slide', 'scale' ), true ) ? $anim : 'fade';
		$hfx              = isset( $_POST['sw_hover_fx'] ) ? sanitize_key( $_POST['sw_hover_fx'] ) : 'none';
		$sw['hover_fx']   = in_array( $hfx, array( 'none', 'lift', 'grow', 'underline' ), true ) ? $hfx : 'none';
		$sw['bg_opacity'] = isset( $_POST['sw_bg_opacity'] ) ? max( 0, min( 100, (int) $_POST['sw_bg_opacity'] ) ) : 100;

		$trigger           = isset( $_POST['sw_dd_trigger'] ) ? sanitize_key( $_POST['sw_dd_trigger'] ) : 'click';
		$sw['dd_trigger']  = in_array( $trigger, array( 'click', 'hover' ), true ) ? $trigger : 'click';
		$sw['dd_caret']    = ! empty( $_POST['sw_dd_caret'] );
		// 1.8.51: the button can say «Language», and the list can be a panel with columns.
		$dd_label          = isset( $_POST['sw_dd_label'] ) ? sanitize_key( $_POST['sw_dd_label'] ) : 'current';
		$sw['dd_label']    = in_array( $dd_label, array( 'current', 'word' ), true ) ? $dd_label : 'current';
		$sw['dd_label_text'] = isset( $_POST['sw_dd_label_text'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['sw_dd_label_text'] ) ), 0, 40 ) : '';
		$sw['dd_cols']     = isset( $_POST['sw_dd_cols'] ) ? max( 1, min( 6, (int) $_POST['sw_dd_cols'] ) ) : 1;
		foreach ( array( 'flag_tl', 'flag_tr', 'flag_br', 'flag_bl' ) as $ck ) {
			$sw[ $ck ] = isset( $_POST[ 'sw_' . $ck ] ) ? min( 50, max( 0, (int) $_POST[ 'sw_' . $ck ] ) ) : 0;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return SwitcherScreen::from_post( $sw ); // 23/12/2026: ready designs
	}

	/**
	 * AJAX: the live preview, drawn by the site's own switcher code with the settings
	 * currently in the form (saved or not).
	 */
	public function ajax_switcher_preview(): void {
		check_ajax_referer( 'trrocket_sw_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$view = ( isset( $_POST['view'] ) && 'phone' === $_POST['view'] ) ? 'phone' : 'desktop';
		wp_send_json_success( ( new \TranslateRocket\Frontend\Switcher() )->preview_parts( $this->switcher_from_post( array() ), $view ) );
	}

	/**
	 * AJAX: keep the settings in the form for a quarter of an hour and give the address of the
	 * home page drawn with them — the real header, before saving (see Switcher::trying()).
	 */
	public function ajax_switcher_try(): void {
		check_ajax_referer( 'trrocket_sw_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}
		$profile  = isset( $_POST['sw_profile'] ) ? sanitize_key( wp_unslash( $_POST['sw_profile'] ) ) : 'default';
		$settings = Settings::get();
		$base     = ( 'default' === $profile || '' === $profile )
			? ( is_array( $settings['switcher'] ?? null ) ? $settings['switcher'] : array() )
			: ( is_array( $settings['switchers'][ $profile ] ?? null ) ? $settings['switchers'][ $profile ] : (array) ( $settings['switcher'] ?? array() ) );
		$uid      = get_current_user_id();
		set_transient(
			'trrocket_sw_try_' . $uid,
			array(
				'profile' => '' === $profile ? 'default' : $profile,
				'sw'      => $this->switcher_from_post( $base ),
			),
			15 * MINUTE_IN_SECONDS
		);
		wp_send_json_success(
			array(
				'url' => add_query_arg(
					array(
						'trrocket_sw_try' => wp_create_nonce( 'trrocket_sw_try_' . $uid ),
						't'               => time(),
					),
					home_url( '/' )
				),
			)
		);
	}

	/**
	 * Redirect back to the switcher customizer for a given profile.
	 */
	private function redirect_switcher( string $profile ): void {
		$args = array(
			'page'    => 'translate-rocket-switcher',
			'updated' => '1',
		);
		if ( 'default' !== $profile && '' !== $profile ) {
			$args['profile'] = $profile;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * One colour input row.
	 */
	private function color_row( string $id, string $label, string $value ): void {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td class="trr-color-row">
				<input type="color" class="trr-color-pick" value="<?php echo esc_attr( preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? $value : '#ffffff' ); ?>" data-for="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" />
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="#333333" class="regular-text trr-color" />
			</td>
		</tr>
		<?php
	}

	/**
	 * Switcher customization page: style, colours, presets, floating, live preview.
	 */
	public function render_switcher_page(): void {
		$all    = Settings::get();
		$extras = is_array( $all['switchers'] ?? null ) ? $all['switchers'] : array();
		// phpcs:ignore WordPress.Security.NonceVerification
		$profile = isset( $_GET['profile'] ) ? sanitize_key( wp_unslash( $_GET['profile'] ) ) : 'default';
		if ( 'default' !== $profile && ! isset( $extras[ $profile ] ) ) {
			$profile = 'default';
		}
		$sw   = ( 'default' === $profile ) ? (array) $all['switcher'] : (array) $extras[ $profile ];
		$base = admin_url( 'admin.php?page=translate-rocket-switcher' );
		$g    = function ( $k, $d = '' ) use ( $sw ) {
			return isset( $sw[ $k ] ) ? $sw[ $k ] : $d;
		};
		?>
		<div class="wrap trrocket-wrap trrocket-wide">
			<?php self::header( 'translate-rocket-switcher' ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Language switcher', 'translate-rocket' ); ?></h1>
			<?php \TranslateRocket\Admin\PremiumNote::hint( 'switcher' ); ?>
			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Switcher saved.', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['menu_moved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Done: the languages are now an item of your header menu.', 'translate-rocket' ); ?> <a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See your site', 'translate-rocket' ); ?> ↗</a></p></div>
			<?php endif; ?>
			<p class="trrocket-tagline"><?php esc_html_e( 'Design your switcher — create profiles (e.g. header, footer), each with its own style and a live preview.', 'translate-rocket' ); ?></p>

			<div id="trr-sw-profiles" class="trrocket-card" style="max-width:none">
				<strong><?php esc_html_e( 'Profile:', 'translate-rocket' ); ?></strong>
				<a class="button <?php echo ( 'default' === $profile ) ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Default', 'translate-rocket' ); ?></a>
				<?php foreach ( $extras as $pid => $pdata ) : ?>
					<a class="button <?php echo ( (string) $pid === $profile ) ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'profile', $pid, $base ) ); ?>"><?php echo esc_html( $pid ); ?></a>
				<?php endforeach; ?>
				<form method="post" action="" style="display:inline-block;margin-left:10px">
					<?php wp_nonce_field( 'trrocket_save_switcher', 'trrocket_switcher_nonce' ); ?>
					<input type="text" name="sw_new_profile" class="regular-text" style="width:140px" placeholder="<?php esc_attr_e( 'header, footer…', 'translate-rocket' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( '+ Add profile', 'translate-rocket' ); ?></button>
				</form>
				<p class="description" style="margin:10px 0 0">
					<?php esc_html_e( 'Insert with:', 'translate-rocket' ); ?>
					<code><?php echo ( 'default' === $profile ) ? '[translaterocket_switcher]' : '[translaterocket_switcher id=&quot;' . esc_html( $profile ) . '&quot;]'; ?></code>
					<?php if ( 'default' !== $profile ) : ?>
						&nbsp;
						<form method="post" action="" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this profile?', 'translate-rocket' ) ); ?>');">
							<?php wp_nonce_field( 'trrocket_save_switcher', 'trrocket_switcher_nonce' ); ?>
							<input type="hidden" name="sw_delete_profile" value="<?php echo esc_attr( $profile ); ?>" />
							<button type="submit" class="button-link" style="color:#b32d2e"><?php esc_html_e( 'Delete profile', 'translate-rocket' ); ?></button>
						</form>
					<?php endif; ?>
				</p>
			</div>

			<?php // 6/10/2026 (Federico): with the languages in the header menu the theme draws them — the preview is the real site. ?>
			<div class="trrocket-card" id="trr-sw-site" <?php echo ( ! empty( $sw['in_menu'] ) || ! empty( $sw['footer_row'] ) || ( 'default' === $profile && ! empty( $sw['in_spot'] ) ) ) ? '' : 'hidden'; ?>>
				<h2><?php esc_html_e( 'Your site, live', 'translate-rocket' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Your real header, as visitors will see it with the settings on this page — before you save. In the menu your theme draws the languages; the colours and the opening you choose here are applied to them.', 'translate-rocket' ); ?></p>
				<div class="trr-sw-site-wrap" id="trr-sw-site-top" data-wait="<?php esc_attr_e( 'Loading the preview…', 'translate-rocket' ); ?>" <?php echo ( ! empty( $sw['in_menu'] ) || ( 'default' === $profile && ! empty( $sw['in_spot'] ) ) ) ? '' : 'hidden'; ?>><iframe id="trr-sw-site-frame" title="<?php esc_attr_e( 'Your site, live', 'translate-rocket' ); ?>"></iframe></div>
				<h3 id="trr-sw-site-foot-h" <?php echo ! empty( $sw['footer_row'] ) ? '' : 'hidden'; ?>><?php esc_html_e( 'Bottom of the page', 'translate-rocket' ); ?></h3>
				<div class="trr-sw-site-wrap" id="trr-sw-site-foot" data-wait="<?php esc_attr_e( 'Loading the preview…', 'translate-rocket' ); ?>" <?php echo ! empty( $sw['footer_row'] ) ? '' : 'hidden'; ?>><iframe id="trr-sw-site-frame2" title="<?php esc_attr_e( 'Bottom of the page', 'translate-rocket' ); ?>"></iframe></div>
			</div>
			<?php // 9/10/2026 (Federico: «si vede solo su Predefinito?»): when the live view is not there, say why. ?>
			<p class="description trrocket-card" id="trr-sw-site-none" <?php echo ( ! empty( $sw['in_menu'] ) || ! empty( $sw['footer_row'] ) || ( 'default' === $profile && ! empty( $sw['in_spot'] ) ) ) ? 'hidden' : ''; ?>>
				<?php
				printf(
					/* translators: %s: the shortcode of this profile */
					esc_html__( '«Your site, live» appears when TranslateRocket places this profile by itself: in the header menu, in a spot of your page or as the row at the bottom of every page. Here it is placed by you, with %s or the «Language switcher» block, so the preview below shows it on its own.', 'translate-rocket' ),
					'<code>' . ( 'default' === $profile ? '[translaterocket_switcher]' : '[translaterocket_switcher id=&quot;' . esc_html( $profile ) . '&quot;]' ) . '</code>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
				?>
			</p>
			<div style="display:flex;gap:24px;flex-wrap:wrap;align-items:flex-start">
				<form method="post" action="" class="<?php echo esc_attr( SwitcherScreen::form_class( $sw ) ); ?>" style="flex:1 1 380px;min-width:340px">
					<?php wp_nonce_field( 'trrocket_save_switcher', 'trrocket_switcher_nonce' ); ?>
					<input type="hidden" name="sw_profile" value="<?php echo esc_attr( $profile ); ?>" />
					<?php SwitcherScreen::gallery( $sw ); // 23/12/2026: ready designs ?>

					<?php // 5/10/2026: prima dove va il selettore, poi come appare; colori e rifiniture in «More style options». ?>
					<div class="trrocket-card">
						<h2><?php esc_html_e( 'Placement', 'translate-rocket' ); ?></h2>
						<?php $trr_extra = 'default' !== $profile; // 6/10/2026 (Federico): a profile like «header» can be the one in the header menu. ?>
						<?php if ( $trr_extra ) : ?>
							<p class="description"><?php esc_html_e( 'Each profile is one switcher in one place. Choose «Header» or «Footer» and this profile goes there; only one profile can be in the header and one in the footer. Floating and a spot on your page are set in the Default profile.', 'translate-rocket' ); ?> <?php $this->info( __( 'For example: a profile «header» with small flags in the header menu, and a profile «footer» with a table of languages at the bottom of every page, each with its own look. Choosing «Header» or «Footer» here moves that place to this profile. «Only where I add it» shows the profile only where you put the [translaterocket_switcher id="name"] shortcode or the «Language switcher» block.', 'translate-rocket' ) ); ?></p>
						<?php else : ?>
						<p class="description"><?php esc_html_e( 'Each profile is one switcher in one place: choose where this one goes. Only one profile can be in the header and one in the footer.', 'translate-rocket' ); ?> <?php $this->info( __( 'For example: a profile «header» with small flags in the header menu, and a profile «footer» with a table of languages at the bottom of every page, each with its own look. Create more profiles with «Add profile» above. «Only where I add it» shows the profile only where you put the [translaterocket_switcher] shortcode or the «Language switcher» block.', 'translate-rocket' ) ); ?></p>
						<?php endif; ?>
						<?php
						$placement = ! empty( $g( 'in_spot' ) ) ? 'spot' : ( ! empty( $g( 'in_menu' ) ) ? 'menu' : ( ! empty( $g( 'footer_row' ) ) && empty( $g( 'floating' ) ) ? 'footer' : ( empty( $g( 'floating' ) ) ? 'manual' : (string) $g( 'float_pos' ) ) ) );
						$trr_menus = self::switcher_menu_choices();
						?>
						<?php
						// 8/10/2026 (Federico styled a profile called «header» and the header kept showing Default): only
						// one profile can sit in the header menu, and the page says which one has it right now.
						$trr_menu_owner = '';
						if ( empty( $g( 'in_menu' ) ) ) {
							$trr_all = Settings::get();
							if ( ! empty( $trr_all['switcher']['in_menu'] ) ) {
								$trr_menu_owner = __( 'Default', 'translate-rocket' );
							}
							foreach ( (array) ( $trr_all['switchers'] ?? array() ) as $trr_pid => $trr_p ) {
								if ( is_array( $trr_p ) && ! empty( $trr_p['in_menu'] ) ) {
									$trr_menu_owner = (string) $trr_pid;
								}
							}
						}
						if ( '' !== $trr_menu_owner ) :
							?>
							<p class="description" style="background:#fff8e5;border-left:4px solid #dba617;padding:8px 12px;margin:0 0 10px">
								<?php
								printf(
									/* translators: %s: name of the profile shown in the header menu */
									esc_html__( 'Your header menu shows the «%s» profile, not this one. To style the header with this profile, choose «In my header menu» below and save.', 'translate-rocket' ),
									esc_html( $trr_menu_owner )
								);
								?>
								<button type="button" class="button button-small trr-sw-take-menu" style="margin-left:8px"><?php esc_html_e( 'Use this profile in the header menu', 'translate-rocket' ); ?></button>
							</p>
						<?php endif; ?>
						<p><label><?php esc_html_e( 'Where to show the switcher', 'translate-rocket' ); ?>
							<select name="sw_placement" id="sw_placement">
								<?php
								foreach ( array(
									'menu'         => __( 'Header — in my header menu (recommended)', 'translate-rocket' ),
									'footer'       => __( 'Footer — a row of languages at the bottom of every page', 'translate-rocket' ),
									'spot'         => __( 'In a spot I choose on my page', 'translate-rocket' ),
									'manual'       => __( 'Only where I add it — shortcode / block', 'translate-rocket' ),
									'bottom-right' => __( 'Floating — bottom right', 'translate-rocket' ),
									'bottom-left'  => __( 'Floating — bottom left', 'translate-rocket' ),
									'top-right'    => __( 'Floating — top right', 'translate-rocket' ),
									'top-left'     => __( 'Floating — top left', 'translate-rocket' ),
									'custom'       => __( 'Floating — custom position (X / Y)', 'translate-rocket' ),
								) as $v => $l ) :
									if ( $trr_extra && ! in_array( $v, array( 'menu', 'footer', 'manual' ), true ) ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $placement, $v ); ?>><?php echo esc_html( $l ); ?></option>
								<?php endforeach; ?>
							</select>
						</label></p>
						<?php
						// 1.8.1: which profile has the footer, when it is not this one.
						$trr_foot_owner = '';
						if ( empty( $g( 'footer_row' ) ) ) {
							$trr_all = Settings::get();
							if ( ! empty( $trr_all['switcher']['footer_row'] ) && $trr_extra ) {
								$trr_foot_owner = __( 'Default', 'translate-rocket' );
							}
							foreach ( (array) ( $trr_all['switchers'] ?? array() ) as $trr_pid => $trr_p ) {
								if ( (string) $trr_pid !== $profile && is_array( $trr_p ) && ! empty( $trr_p['footer_row'] ) ) {
									$trr_foot_owner = (string) $trr_pid;
								}
							}
						}
						if ( '' !== $trr_foot_owner ) :
							?>
							<p class="description trr-sw-foot-owner" style="background:#f0f6fc;border-left:4px solid #72aee6;padding:8px 12px">
								<?php
								printf(
									/* translators: %s: name of the profile at the bottom of every page */
									esc_html__( 'The row of languages at the bottom of every page uses the «%s» profile. Choose «Footer» here to give it this profile instead.', 'translate-rocket' ),
									esc_html( $trr_foot_owner )
								);
								?>
							</p>
						<?php endif; ?>
						<p id="sw-custom-pos">
							<label><?php esc_html_e( 'X (from left)', 'translate-rocket' ); ?> <input type="text" name="sw_float_x" value="<?php echo esc_attr( (string) $g( 'float_x' ) ); ?>" placeholder="10%" class="small-text" /></label>
							&nbsp;
							<label><?php esc_html_e( 'Y (from top)', 'translate-rocket' ); ?> <input type="text" name="sw_float_y" value="<?php echo esc_attr( (string) $g( 'float_y' ) ); ?>" placeholder="20px" class="small-text" /></label>
							<br><span class="description"><?php esc_html_e( 'Use % or px, e.g. 10% / 20px.', 'translate-rocket' ); ?></span>
						</p>
						<div id="sw-menu-pick">
							<?php if ( $trr_menus ) : ?>
								<p><label><?php esc_html_e( 'Which menu', 'translate-rocket' ); ?>
									<select name="sw_menu_location" id="sw_menu_location">
										<?php foreach ( $trr_menus as $v => $l ) : ?>
											<option value="<?php echo esc_attr( $v ); ?>" <?php selected( (string) $g( 'menu_location', 'auto' ), $v ); ?>><?php echo esc_html( $l ); ?></option>
										<?php endforeach; ?>
									</select>
								</label></p>
								<p class="trr-sw-menupos"><span><?php esc_html_e( 'Where in the menu', 'translate-rocket' ); ?></span>
									<label><input type="radio" name="sw_menu_pos" value="end" <?php checked( 'start' !== (string) $g( 'menu_pos', 'end' ) ); ?> /> <?php esc_html_e( 'At the end', 'translate-rocket' ); ?></label>
									<label><input type="radio" name="sw_menu_pos" value="start" <?php checked( 'start', (string) $g( 'menu_pos', 'end' ) ); ?> /> <?php esc_html_e( 'At the start', 'translate-rocket' ); ?></label>
									<?php $trr_labels = self::switcher_menu_labels(); ?>
									<?php if ( $trr_labels ) : // 6/10/2026 (Federico): between the items of the header, not only first or last. ?>
										<label><input type="radio" name="sw_menu_pos" value="after" id="sw_menu_pos_after" <?php checked( 'after', (string) $g( 'menu_pos', 'end' ) ); ?> /> <?php esc_html_e( 'Right after:', 'translate-rocket' ); ?></label>
										<select name="sw_menu_after" id="sw_menu_after" onchange="document.getElementById('sw_menu_pos_after').checked=true;">
											<?php foreach ( $trr_labels as $trr_l ) : ?>
												<option value="<?php echo esc_attr( $trr_l ); ?>" <?php selected( (string) $g( 'menu_after', '' ), $trr_l ); ?>><?php echo esc_html( $trr_l ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php endif; ?>
								</p>
								<?php $trr_tel = \TranslateRocket\Frontend\Switcher::mobile_locations(); ?>
								<?php if ( $trr_tel && ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) : // 23/10/2026: Blocksy «mobile» location with another menu in it. ?>
									<?php $trr_tel_nomi = array_intersect_key( get_registered_nav_menus(), array_flip( $trr_tel ) ); ?>
									<p><input type="hidden" name="sw_menu_phone_shown" value="1" /><label><input type="checkbox" name="sw_menu_phone" value="1" <?php checked( false !== $g( 'menu_phone', true ) ); ?> />
										<?php
										/* translators: %s: the theme's phone menu location(s), e.g. «Mobile Menu». */
										printf( esc_html__( 'Also in the phone menu of your theme (%s)', 'translate-rocket' ), esc_html( implode( ', ', $trr_tel_nomi ) ) );
										?>
									</label> <span class="description"><?php esc_html_e( 'Untick it if that place holds another menu (categories, for example) and the languages appear twice.', 'translate-rocket' ); ?></span></p>
								<?php endif; ?>
								<?php $trr_also = ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ? array() : \TranslateRocket\Frontend\Switcher::also_choices(); ?>
								<?php if ( count( $trr_also ) > 1 ) : // 23/10/2026: a menu for the computer and another one for tablet and phone. ?>
									<input type="hidden" name="sw_menu_also_shown" value="1" />
									<p class="trr-sw-also"><span><?php esc_html_e( 'Also in these menus:', 'translate-rocket' ); ?></span><br>
										<?php foreach ( $trr_also as $trr_k => $trr_l ) : ?>
											<label style="display:inline-block;margin:2px 14px 2px 0"><input type="checkbox" name="sw_menu_also[]" value="<?php echo esc_attr( $trr_k ); ?>" <?php checked( in_array( $trr_k, array_map( 'strval', (array) $g( 'menu_also', array() ) ), true ) ); ?> /> <?php echo esc_html( $trr_l ); ?></label>
										<?php endforeach; ?>
										<br><span class="description"><?php esc_html_e( 'For a site with one menu on the computer and a different one on tablets and phones: tick the other one too.', 'translate-rocket' ); ?></span>
									</p>
								<?php endif; ?>
								<p class="description trr-only-classic"><?php esc_html_e( 'The languages become an item of that menu, drawn by your theme like its other items — in the phone menu too, at the top or at the bottom as chosen. With «Dropdown» the other languages open under the current one. On a page without that menu the switcher floats in the corner, so it is never missing.', 'translate-rocket' ); ?></p>
								<?php SwitcherScreen::burger( $sw, $trr_labels ); // 23/12/2026: the phone menu ?>
							<?php else : ?>
								<p class="description trr-sw-nomenu"><?php esc_html_e( 'Your theme shows no menu yet. Create one in Appearance → Menus (or in the Site Editor) and put it in the header; until then the switcher floats in the corner.', 'translate-rocket' ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( ! $trr_extra ) : ?>
						<div id="sw-spot-pick">
							<input type="hidden" name="sw_spot_selector" id="sw_spot_selector" value="<?php echo esc_attr( (string) $g( 'spot_selector' ) ); ?>" />
							<input type="hidden" name="sw_spot_where" id="sw_spot_where" value="<?php echo esc_attr( (string) $g( 'spot_where', 'end' ) ); ?>" />
							<input type="hidden" name="sw_spot_label" id="sw_spot_label" value="<?php echo esc_attr( (string) $g( 'spot_label' ) ); ?>" />
							<p class="trr-sw-spot-now"><strong><?php esc_html_e( 'Spot:', 'translate-rocket' ); ?></strong>
								<span id="sw-spot-text" data-none="<?php esc_attr_e( 'not chosen yet — until then the switcher floats in the corner', 'translate-rocket' ); ?>" data-start="<?php esc_attr_e( 'at the start', 'translate-rocket' ); ?>" data-end="<?php esc_attr_e( 'at the end', 'translate-rocket' ); ?>"></span></p>
							<p>
								<button type="button" class="button button-primary" id="sw-spot-open" data-url="<?php echo esc_url( add_query_arg( 'trrocket_pick', '1', home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Choose on my page', 'translate-rocket' ); ?></button>
								<a href="<?php echo esc_url( add_query_arg( 'trrocket_pick', '1', home_url( '/' ) ) ); ?>" target="trrocket-pick" id="sw-spot-tab"><?php esc_html_e( 'or open it in a new tab', 'translate-rocket' ); ?></a>
							</p>
							<p class="description"><?php esc_html_e( 'Your home page opens with the header, menu and footer outlined: click where the switcher should go, choose the start or the end of it, and you see it there at once. Where that spot is missing or hidden — another page, or the desktop menu on a phone — the switcher floats in the corner, so it is never lost.', 'translate-rocket' ); ?></p>
						</div>
						<div class="trr-sw-picker" id="sw-picker" hidden>
							<div class="trr-sw-picker-box">
								<div class="trr-sw-picker-head"><strong><?php esc_html_e( 'Choose the spot', 'translate-rocket' ); ?></strong>
									<span class="trr-sw-picker-views"><button type="button" class="button button-small is-on" data-w="100%"><?php esc_html_e( 'Desktop', 'translate-rocket' ); ?></button><button type="button" class="button button-small" data-w="390px"><?php esc_html_e( 'Phone', 'translate-rocket' ); ?></button></span>
									<button type="button" class="button" id="sw-picker-close"><?php esc_html_e( 'Close', 'translate-rocket' ); ?></button></div>
								<iframe id="sw-picker-frame" title="<?php esc_attr_e( 'Choose the spot', 'translate-rocket' ); ?>"></iframe>
							</div>
						</div>
						<?php endif; ?>
						<div class="trr-sw-footer" id="sw-footer-pick">
							<p class="trr-sw-footer-lay">
								<label><input type="radio" name="sw_footer_layout" value="row" <?php checked( 'grid' !== (string) $g( 'footer_layout', 'row' ) ); ?> /> <?php esc_html_e( 'In a line', 'translate-rocket' ); ?></label>
								<label><input type="radio" name="sw_footer_layout" value="grid" <?php checked( 'grid', (string) $g( 'footer_layout', 'row' ) ); ?> /> <?php esc_html_e( 'As a table', 'translate-rocket' ); ?></label>
								<?php // 6/10/2026 (Federico): centred or not, and a table of 2, 3 or 4 columns. ?>
								<select name="sw_footer_cols" aria-label="<?php esc_attr_e( 'Columns', 'translate-rocket' ); ?>">
									<option value="0" <?php selected( 0, (int) $g( 'footer_cols', 0 ) ); ?>><?php esc_html_e( 'Columns: as many as fit', 'translate-rocket' ); ?></option>
									<?php foreach ( array( 2, 3, 4 ) as $trr_c ) : ?>
										<option value="<?php echo (int) $trr_c; ?>" <?php selected( $trr_c, (int) $g( 'footer_cols', 0 ) ); ?>><?php echo esc_html( sprintf( /* translators: %d: number of columns. */ __( '%d columns', 'translate-rocket' ), $trr_c ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p class="trr-sw-footer-align"><span><?php esc_html_e( 'Alignment', 'translate-rocket' ); ?></span>
								<label><input type="radio" name="sw_footer_align" value="left" <?php checked( 'left', (string) $g( 'footer_align', 'center' ) ); ?> /> <?php esc_html_e( 'Left', 'translate-rocket' ); ?></label>
								<label><input type="radio" name="sw_footer_align" value="center" <?php checked( ! in_array( (string) $g( 'footer_align', 'center' ), array( 'left', 'right' ), true ) ); ?> /> <?php esc_html_e( 'Centre', 'translate-rocket' ); ?></label>
								<label><input type="radio" name="sw_footer_align" value="right" <?php checked( 'right', (string) $g( 'footer_align', 'center' ) ); ?> /> <?php esc_html_e( 'Right', 'translate-rocket' ); ?></label>
							</p>
							<p class="description"><?php esc_html_e( 'Flags and names side by side under your footer, as many sites do: handy with many languages, and visitors find them where they look for them.', 'translate-rocket' ); ?></p>
						</div>
						<p id="sw-manual-hint" class="description"><?php echo esc_html( 'default' === $profile ? __( 'Add it where you want with the [translaterocket_switcher] shortcode or the “Language switcher” block.', 'translate-rocket' ) : sprintf( /* translators: %s: the shortcode with this profile's name */ __( 'Add it where you want with %s or the “Language switcher” block.', 'translate-rocket' ), '[translaterocket_switcher id="' . $profile . '"]' ) ); ?></p>
					</div>

					<div class="trrocket-card trr-only-classic">
						<h2><?php esc_html_e( 'Style', 'translate-rocket' ); ?></h2>
						<table class="form-table" role="presentation">
							<tr><th scope="row"><?php esc_html_e( 'Layout', 'translate-rocket' ); ?></th><td>
								<select id="sw_type" name="sw_type">
									<option value="inline" <?php selected( $g( 'type' ), 'inline' ); ?>><?php esc_html_e( 'Inline (horizontal)', 'translate-rocket' ); ?></option>
									<option value="list" <?php selected( $g( 'type' ), 'list' ); ?>><?php esc_html_e( 'List (vertical)', 'translate-rocket' ); ?></option>
									<option value="grid" <?php selected( $g( 'type' ), 'grid' ); ?>><?php esc_html_e( 'Grid (a table of languages)', 'translate-rocket' ); ?></option>
									<option value="dropdown" <?php selected( $g( 'type' ), 'dropdown' ); ?>><?php esc_html_e( 'Dropdown', 'translate-rocket' ); ?></option>
									<option value="scroll" <?php selected( $g( 'type' ), 'scroll' ); ?>><?php esc_html_e( 'Scrollable bar (arrows, for many languages)', 'translate-rocket' ); ?></option>
								</select>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Show', 'translate-rocket' ); ?></th><td>
								<select id="sw_show" name="sw_show">
									<option value="both" <?php selected( $g( 'show' ), 'both' ); ?>><?php esc_html_e( 'Flag + name', 'translate-rocket' ); ?></option>
									<option value="flag" <?php selected( $g( 'show' ), 'flag' ); ?>><?php esc_html_e( 'Flag only', 'translate-rocket' ); ?></option>
									<option value="name" <?php selected( $g( 'show' ), 'name' ); ?>><?php esc_html_e( 'Name only', 'translate-rocket' ); ?></option>
									<option value="flagcode" <?php selected( $g( 'show' ), 'flagcode' ); ?>><?php esc_html_e( 'Flag + code (EN, IT…)', 'translate-rocket' ); ?></option>
									<option value="code" <?php selected( $g( 'show' ), 'code' ); ?>><?php esc_html_e( 'Code only (EN, IT…)', 'translate-rocket' ); ?></option>
								</select>
							</td></tr>
							<tr class="trr-sw-solo-dd"><th scope="row"><?php esc_html_e( 'Dropdown button', 'translate-rocket' ); ?></th><td>
								<select id="sw_dd_label" name="sw_dd_label">
									<option value="current" <?php selected( $g( 'dd_label' ), 'current' ); ?>><?php esc_html_e( 'Shows the current language', 'translate-rocket' ); ?></option>
									<option value="word" <?php selected( $g( 'dd_label' ), 'word' ); ?>><?php esc_html_e( 'Shows the word «Language»', 'translate-rocket' ); ?></option>
								</select>
								<input type="text" id="sw_dd_label_text" name="sw_dd_label_text" maxlength="40" class="regular-text" style="max-width:180px" value="<?php echo esc_attr( (string) $g( 'dd_label_text' ) ); ?>" placeholder="<?php esc_attr_e( 'Language', 'translate-rocket' ); ?>" aria-label="<?php esc_attr_e( 'Your own word for the button', 'translate-rocket' ); ?>" />
								<p class="description"><?php esc_html_e( 'With «Language» you can write your own word in the box: it stays the same in every language.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr class="trr-sw-solo-dd"><th scope="row"><?php esc_html_e( 'Dropdown list', 'translate-rocket' ); ?></th><td>
								<select id="sw_dd_cols" name="sw_dd_cols">
									<option value="1" <?php selected( (int) $g( 'dd_cols' ) <= 1 ); ?>><?php esc_html_e( 'One column, as wide as the button', 'translate-rocket' ); ?></option>
									<?php for ( $trr_c = 2; $trr_c <= 6; $trr_c++ ) : ?>
									<option value="<?php echo (int) $trr_c; ?>" <?php selected( (int) $g( 'dd_cols' ), $trr_c ); ?>><?php echo esc_html( sprintf( /* translators: %d: number of columns */ __( 'Panel with %d columns', 'translate-rocket' ), $trr_c ) ); ?></option>
									<?php endfor; ?>
								</select>
								<p class="description"><?php esc_html_e( 'A panel shows every language side by side, with the current one highlighted: handy when the languages are many. On phones it uses two columns.', 'translate-rocket' ); ?></p>
							</td></tr>
						</table>
					</div>

					<details class="trr-sw-more">
						<summary><?php esc_html_e( 'More style options', 'translate-rocket' ); ?> <span class="description"><?php esc_html_e( 'colours, size, font, mobile…', 'translate-rocket' ); ?></span></summary>
					<div class="trrocket-card">
						<table class="form-table" role="presentation">
							<tr><th scope="row"><?php esc_html_e( 'Current language', 'translate-rocket' ); ?></th><td>
								<select id="sw_current" name="sw_current">
									<option value="show" <?php selected( $g( 'current' ), 'show' ); ?>><?php esc_html_e( 'Show', 'translate-rocket' ); ?></option>
									<option value="hide" <?php selected( $g( 'current' ), 'hide' ); ?>><?php esc_html_e( 'Hide', 'translate-rocket' ); ?></option>
								</select>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Language names', 'translate-rocket' ); ?></th><td>
								<label><input type="checkbox" name="sw_english" value="1" <?php checked( ! empty( $g( 'english_names' ) ) ); ?> /> <?php esc_html_e( 'Show in English (otherwise native)', 'translate-rocket' ); ?></label>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Show on', 'translate-rocket' ); ?></th><td>
								<select id="sw_device" name="sw_device">
									<option value="both" <?php selected( $g( 'device', 'both' ), 'both' ); ?>><?php esc_html_e( 'Desktop and mobile', 'translate-rocket' ); ?></option>
									<option value="desktop" <?php selected( $g( 'device', 'both' ), 'desktop' ); ?>><?php esc_html_e( 'Desktop only', 'translate-rocket' ); ?></option>
									<option value="mobile" <?php selected( $g( 'device', 'both' ), 'mobile' ); ?>><?php esc_html_e( 'Mobile only', 'translate-rocket' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Which screen sizes show this switcher. Make one profile “Desktop only” and another “Mobile only” to design a different language menu for each (breakpoint 783px). The Desktop and Phone buttons of the live preview show both.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'On mobile', 'translate-rocket' ); ?></th><td>
								<select id="sw_mobile" name="sw_mobile">
									<option value="same" <?php selected( $g( 'mobile' ), 'same' ); ?>><?php esc_html_e( 'Same as desktop', 'translate-rocket' ); ?></option>
									<option value="flags" <?php selected( $g( 'mobile' ), 'flags' ); ?>><?php esc_html_e( 'Flags only', 'translate-rocket' ); ?></option>
									<option value="hide" <?php selected( $g( 'mobile' ), 'hide' ); ?>><?php esc_html_e( 'Hidden', 'translate-rocket' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Appearance on small screens (when shown): show only flags, or hide it.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Open dropdown', 'translate-rocket' ); ?></th><td>
								<select id="sw_dd_trigger" name="sw_dd_trigger">
									<option value="click" <?php selected( $g( 'dd_trigger' ), 'click' ); ?>><?php esc_html_e( 'On click', 'translate-rocket' ); ?></option>
									<option value="hover" <?php selected( $g( 'dd_trigger' ), 'hover' ); ?>><?php esc_html_e( 'On mouse over', 'translate-rocket' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Only for the “Dropdown” layout.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Arrow', 'translate-rocket' ); ?></th><td>
								<label><input type="checkbox" id="sw_dd_caret" name="sw_dd_caret" value="1" <?php checked( ! empty( $g( 'dd_caret' ) ) ); ?> /> <?php esc_html_e( 'Show an arrow that flips when the dropdown opens', 'translate-rocket' ); ?></label>
								<p class="description"><?php esc_html_e( 'Only for the “Dropdown” layout.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Flag corners', 'translate-rocket' ); ?></th><td>
								<div class="trr-corner-pad">
									<input type="number" min="0" max="50" class="trr-corner" data-c="tl" id="sw_flag_tl" name="sw_flag_tl" value="<?php echo (int) $g( 'flag_tl' ); ?>" aria-label="<?php esc_attr_e( 'Top-left corner', 'translate-rocket' ); ?>" />
									<input type="number" min="0" max="50" class="trr-corner" data-c="tr" id="sw_flag_tr" name="sw_flag_tr" value="<?php echo (int) $g( 'flag_tr' ); ?>" aria-label="<?php esc_attr_e( 'Top-right corner', 'translate-rocket' ); ?>" />
									<button type="button" class="trr-corner-link is-linked" id="sw_flag_link" aria-pressed="true" title="<?php esc_attr_e( 'Same value for all corners', 'translate-rocket' ); ?>"><span class="dashicons dashicons-admin-links"></span></button>
									<input type="number" min="0" max="50" class="trr-corner" data-c="bl" id="sw_flag_bl" name="sw_flag_bl" value="<?php echo (int) $g( 'flag_bl' ); ?>" aria-label="<?php esc_attr_e( 'Bottom-left corner', 'translate-rocket' ); ?>" />
									<input type="number" min="0" max="50" class="trr-corner" data-c="br" id="sw_flag_br" name="sw_flag_br" value="<?php echo (int) $g( 'flag_br' ); ?>" aria-label="<?php esc_attr_e( 'Bottom-right corner', 'translate-rocket' ); ?>" />
								</div>
								<p class="description"><?php esc_html_e( 'Rounding (px) per corner. The centre link keeps them equal.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Width', 'translate-rocket' ); ?></th><td>
								<select id="sw_width" name="sw_width">
									<option value="auto" <?php selected( $g( 'width' ), 'auto' ); ?>><?php esc_html_e( 'Auto', 'translate-rocket' ); ?></option>
									<option value="small" <?php selected( $g( 'width' ), 'small' ); ?>><?php esc_html_e( 'Small', 'translate-rocket' ); ?></option>
									<option value="medium" <?php selected( $g( 'width' ), 'medium' ); ?>><?php esc_html_e( 'Medium', 'translate-rocket' ); ?></option>
									<option value="large" <?php selected( $g( 'width' ), 'large' ); ?>><?php esc_html_e( 'Large', 'translate-rocket' ); ?></option>
									<option value="custom" <?php selected( $g( 'width' ), 'custom' ); ?>><?php esc_html_e( 'Custom (px)', 'translate-rocket' ); ?></option>
								</select>
								<input type="text" id="sw_width_px" name="sw_width_px" value="<?php echo esc_attr( (string) $g( 'width_px' ) ); ?>" placeholder="200px" class="small-text" />
							</td></tr>
						</table>
					</div>

					<div class="trrocket-card">
						<h2><?php esc_html_e( 'Colours', 'translate-rocket' ); ?></h2>
												<p><strong><?php esc_html_e( 'Presets:', 'translate-rocket' ); ?></strong></p>
						<div class="trr-presets">
							<?php
							$presets = array(
								'default' => array( 'label' => __( 'Default', 'translate-rocket' ), 'text' => '#2271b1', 'bg' => '#ffffff', 'border' => '#e2e2e2', 'hover' => '#135e96', 'hoverbg' => '#f0f0f1', 'radius' => '8', 'shadow' => 'light', 'opacity' => '100' ),
								'minimal' => array( 'label' => __( 'Minimal', 'translate-rocket' ), 'text' => '#333333', 'bg' => '#ffffff', 'border' => '#ffffff', 'hover' => '#000000', 'hoverbg' => '#f2f2f2', 'radius' => '0', 'shadow' => 'none', 'opacity' => '100' ),
								'dark' => array( 'label' => __( 'Dark', 'translate-rocket' ), 'text' => '#ffffff', 'bg' => '#1e1e1e', 'border' => '#111111', 'hover' => '#ffd700', 'hoverbg' => '#333333', 'radius' => '8', 'shadow' => 'medium', 'opacity' => '100' ),
								'gold' => array( 'label' => __( 'Gold', 'translate-rocket' ), 'text' => '#e6c558', 'bg' => '#141414', 'border' => '#c9a227', 'hover' => '#ffffff', 'hoverbg' => '#262017', 'radius' => '8', 'shadow' => 'medium', 'opacity' => '100' ),
								'ocean' => array( 'label' => __( 'Ocean', 'translate-rocket' ), 'text' => '#ffffff', 'bg' => '#1e88e5', 'border' => '#1565c0', 'hover' => '#e3f2fd', 'hoverbg' => '#1976d2', 'radius' => '10', 'shadow' => 'medium', 'opacity' => '100' ),
								'glass' => array( 'label' => __( 'Glass', 'translate-rocket' ), 'text' => '#111111', 'bg' => '#ffffff', 'border' => '#ffffff', 'hover' => '#000000', 'hoverbg' => '#ffffff', 'radius' => '12', 'shadow' => 'light', 'opacity' => '55' ),
								'pill' => array( 'label' => __( 'Pill', 'translate-rocket' ), 'text' => '#ffffff', 'bg' => '#4f46e5', 'border' => '#4338ca', 'hover' => '#ffffff', 'hoverbg' => '#4338ca', 'radius' => '999', 'shadow' => 'medium', 'opacity' => '100' ),
								'soft' => array( 'label' => __( 'Soft', 'translate-rocket' ), 'text' => '#475569', 'bg' => '#f8fafc', 'border' => '#e2e8f0', 'hover' => '#1e293b', 'hoverbg' => '#eef2f7', 'radius' => '999', 'shadow' => 'light', 'opacity' => '100' ),
								'sunset' => array( 'label' => __( 'Sunset', 'translate-rocket' ), 'text' => '#ffffff', 'bg' => '#ff6b6b', 'border' => '#ee5a52', 'hover' => '#ffffff', 'hoverbg' => '#e85d5d', 'radius' => '10', 'shadow' => 'medium', 'opacity' => '100' ),
								'forest' => array( 'label' => __( 'Forest', 'translate-rocket' ), 'text' => '#ffffff', 'bg' => '#2e7d32', 'border' => '#1b5e20', 'hover' => '#c8e6c9', 'hoverbg' => '#388e3c', 'radius' => '8', 'shadow' => 'medium', 'opacity' => '100' ),
								'midnight' => array( 'label' => __( 'Midnight', 'translate-rocket' ), 'text' => '#cbd5e1', 'bg' => '#0f172a', 'border' => '#1e293b', 'hover' => '#ffffff', 'hoverbg' => '#1e293b', 'radius' => '10', 'shadow' => 'medium', 'opacity' => '100' ),
								'candy' => array( 'label' => __( 'Candy', 'translate-rocket' ), 'text' => '#9d174d', 'bg' => '#fce7f3', 'border' => '#fbcfe8', 'hover' => '#831843', 'hoverbg' => '#fbcfe8', 'radius' => '999', 'shadow' => 'light', 'opacity' => '100' ),
								'outline' => array( 'label' => __( 'Outline', 'translate-rocket' ), 'text' => '#111111', 'bg' => '#ffffff', 'border' => '#111111', 'hover' => '#ffffff', 'hoverbg' => '#111111', 'radius' => '6', 'shadow' => 'none', 'opacity' => '100' ),
								'paper' => array( 'label' => __( 'Paper', 'translate-rocket' ), 'text' => '#44403c', 'bg' => '#faf8f3', 'border' => '#e7e2d6', 'hover' => '#1c1917', 'hoverbg' => '#f0ece0', 'radius' => '6', 'shadow' => 'light', 'opacity' => '100' ),
								'neon' => array( 'label' => __( 'Neon', 'translate-rocket' ), 'text' => '#e0f2fe', 'bg' => '#0b1020', 'border' => '#38bdf8', 'hover' => '#ffffff', 'hoverbg' => '#13203b', 'radius' => '10', 'shadow' => 'strong', 'opacity' => '100', 'anim' => 'scale', 'hoverfx' => 'grow' ),
								'frost' => array( 'label' => __( 'Frost', 'translate-rocket' ), 'text' => '#0f172a', 'bg' => '#ffffff', 'border' => '#dbeafe', 'hover' => '#1d4ed8', 'hoverbg' => '#eff6ff', 'radius' => '14', 'shadow' => 'light', 'opacity' => '70', 'anim' => 'fade', 'hoverfx' => 'underline' ),
								'smooth' => array( 'label' => __( 'Smooth', 'translate-rocket' ), 'text' => '#1f2937', 'bg' => '#ffffff', 'border' => '#e5e7eb', 'hover' => '#111827', 'hoverbg' => '#f3f4f6', 'radius' => '10', 'shadow' => 'medium', 'opacity' => '100', 'anim' => 'slide', 'hoverfx' => 'lift' ),
							);
							foreach ( $presets as $pkey => $p ) {
								$palpha   = (int) $p['opacity'] / 100;
								$pchip_bg = $palpha < 1 ? \TranslateRocket\Frontend\Switcher::to_rgba( $p['bg'], $palpha ) : $p['bg'];
								$pchip    = 'background:' . $pchip_bg . ';color:' . $p['text'] . ';border:1px solid ' . $p['border'] . ';border-radius:' . (int) $p['radius'] . 'px;';
								?>
								<button type="button" class="trr-preset" data-preset="<?php echo esc_attr( $pkey ); ?>" data-text="<?php echo esc_attr( $p['text'] ); ?>" data-bg="<?php echo esc_attr( $p['bg'] ); ?>" data-border="<?php echo esc_attr( $p['border'] ); ?>" data-hover="<?php echo esc_attr( $p['hover'] ); ?>" data-hoverbg="<?php echo esc_attr( $p['hoverbg'] ); ?>" data-radius="<?php echo esc_attr( $p['radius'] ); ?>" data-shadow="<?php echo esc_attr( $p['shadow'] ); ?>" data-opacity="<?php echo esc_attr( $p['opacity'] ); ?>" data-anim="<?php echo esc_attr( $p['anim'] ?? '' ); ?>" data-hoverfx="<?php echo esc_attr( $p['hoverfx'] ?? '' ); ?>">
									<span class="trr-preset-chip" style="<?php echo esc_attr( $pchip ); ?>"><?php echo wp_kses( \TranslateRocket\Flags::svg( 'it' ) , \TranslateRocket\Kses::html_rules() ); ?> Italiano</span>
									<span class="trr-preset-label"><?php echo esc_html( $p['label'] ); ?></span>
								</button>
								<?php
							}
							?>
						</div>
						<table class="form-table" role="presentation">
							<?php
							$this->color_row( 'sw_text_color', __( 'Text colour', 'translate-rocket' ), (string) $g( 'text_color' ) );
							$this->color_row( 'sw_hover_color', __( 'Text colour (hover)', 'translate-rocket' ), (string) $g( 'hover_color' ) );
							$this->color_row( 'sw_bg_color', __( 'Background colour', 'translate-rocket' ), (string) $g( 'bg_color' ) );
							$this->color_row( 'sw_menu_bg', __( 'Menu background (dropdown)', 'translate-rocket' ), (string) $g( 'menu_bg' ) );
							$this->color_row( 'sw_hover_bg', __( 'Background colour (hover)', 'translate-rocket' ), (string) $g( 'hover_bg' ) );
							$this->color_row( 'sw_border_color', __( 'Border colour', 'translate-rocket' ), (string) $g( 'border_color' ) );
							?>
							<tr><th scope="row"><?php esc_html_e( 'Border', 'translate-rocket' ); ?></th><td>
								<label><input type="checkbox" id="sw_no_border" name="sw_no_border" value="1" <?php checked( (bool) $g( 'no_border' ) ); ?> /> <?php esc_html_e( 'No border at all', 'translate-rocket' ); ?></label>
								<p class="description"><?php esc_html_e( 'Removes the border instead of colouring it. The colour above is then ignored.', 'translate-rocket' ); ?></p>
							</td></tr>
							<?php
							?>
							<tr><th scope="row"><?php esc_html_e( 'Corner radius', 'translate-rocket' ); ?></th><td><input type="text" id="sw_radius" name="sw_radius" value="<?php echo esc_attr( (string) $g( 'radius' ) ); ?>" placeholder="8px" class="small-text" /></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Shadow', 'translate-rocket' ); ?></th><td>
								<select id="sw_shadow" name="sw_shadow">
									<option value="none" <?php selected( $g( 'shadow' ), 'none' ); ?>><?php esc_html_e( 'None', 'translate-rocket' ); ?></option>
									<option value="light" <?php selected( $g( 'shadow' ), 'light' ); ?>><?php esc_html_e( 'Light', 'translate-rocket' ); ?></option>
									<option value="medium" <?php selected( $g( 'shadow' ), 'medium' ); ?>><?php esc_html_e( 'Medium', 'translate-rocket' ); ?></option>
									<option value="strong" <?php selected( $g( 'shadow' ), 'strong' ); ?>><?php esc_html_e( 'Strong', 'translate-rocket' ); ?></option>
								</select>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Open animation', 'translate-rocket' ); ?> <?php $this->info( __( 'How the dropdown menu appears when opened.', 'translate-rocket' ) ); ?></th><td>
								<select id="sw_animation" name="sw_animation">
									<option value="none" <?php selected( $g( 'animation' ), 'none' ); ?>><?php esc_html_e( 'None', 'translate-rocket' ); ?></option>
									<option value="fade" <?php selected( $g( 'animation' ), 'fade' ); ?>><?php esc_html_e( 'Fade', 'translate-rocket' ); ?></option>
									<option value="slide" <?php selected( $g( 'animation' ), 'slide' ); ?>><?php esc_html_e( 'Slide down', 'translate-rocket' ); ?></option>
									<option value="scale" <?php selected( $g( 'animation' ), 'scale' ); ?>><?php esc_html_e( 'Scale', 'translate-rocket' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Only for the “Dropdown” layout.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Hover effect', 'translate-rocket' ); ?> <?php $this->info( __( 'A subtle effect on each language when the visitor hovers it.', 'translate-rocket' ) ); ?></th><td>
								<select id="sw_hover_fx" name="sw_hover_fx">
									<option value="none" <?php selected( $g( 'hover_fx' ), 'none' ); ?>><?php esc_html_e( 'None', 'translate-rocket' ); ?></option>
									<option value="lift" <?php selected( $g( 'hover_fx' ), 'lift' ); ?>><?php esc_html_e( 'Lift', 'translate-rocket' ); ?></option>
									<option value="grow" <?php selected( $g( 'hover_fx' ), 'grow' ); ?>><?php esc_html_e( 'Grow', 'translate-rocket' ); ?></option>
									<option value="underline" <?php selected( $g( 'hover_fx' ), 'underline' ); ?>><?php esc_html_e( 'Underline', 'translate-rocket' ); ?></option>
								</select>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Font', 'translate-rocket' ); ?></th><td>
								<select id="sw_font_family" name="sw_font_family">
									<option value="" <?php selected( $g( 'font_family' ), '' ); ?>><?php esc_html_e( 'Theme default', 'translate-rocket' ); ?></option>
									<?php
									$font_labels = array(
										'system'    => 'System (sans-serif)',
										'arial'     => 'Arial',
										'helvetica' => 'Helvetica',
										'segoe'     => 'Segoe UI',
										'verdana'   => 'Verdana',
										'tahoma'    => 'Tahoma',
										'trebuchet' => 'Trebuchet MS',
										'lucida'    => 'Lucida Sans',
										'century'   => 'Century Gothic',
										'impact'    => 'Impact',
										'georgia'   => 'Georgia (serif)',
										'times'     => 'Times New Roman (serif)',
										'palatino'  => 'Palatino (serif)',
										'garamond'  => 'Garamond (serif)',
										'courier'   => 'Courier (monospace)',
										'consolas'  => 'Consolas (monospace)',
									);
									$font_stacks = \TranslateRocket\Frontend\Switcher::font_stacks();
									foreach ( $font_labels as $fk => $fl ) {
										printf(
											'<option value="%1$s" %2$s style="font-family:%3$s">%4$s</option>',
											esc_attr( $fk ),
											selected( $g( 'font_family' ), $fk, false ),
											esc_attr( $font_stacks[ $fk ] ?? '' ),
											esc_html( $fl )
										);
									}
									?>
								</select>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Text style', 'translate-rocket' ); ?></th><td>
								<label><input type="checkbox" id="sw_font_weight" name="sw_font_weight" value="bold" <?php checked( 'bold' === $g( 'font_weight' ) ); ?> /> <?php esc_html_e( 'Bold', 'translate-rocket' ); ?></label>
								&nbsp; <label><input type="checkbox" id="sw_uppercase" name="sw_uppercase" value="1" <?php checked( ! empty( $g( 'uppercase' ) ) ); ?> /> <?php esc_html_e( 'UPPERCASE', 'translate-rocket' ); ?></label>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Font size', 'translate-rocket' ); ?></th><td>
								<input type="text" id="sw_font_size" name="sw_font_size" value="<?php echo esc_attr( (string) $g( 'font_size' ) ); ?>" placeholder="14px" class="small-text" />
								<p class="description"><?php esc_html_e( 'e.g. 14px. Leave empty to inherit from your theme.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Flag / text divider', 'translate-rocket' ); ?></th><td>
								<select id="sw_divider" name="sw_divider">
									<option value="none" <?php selected( $g( 'divider' ), 'none' ); ?>><?php esc_html_e( 'None', 'translate-rocket' ); ?></option>
									<option value="pipe" <?php selected( $g( 'divider' ), 'pipe' ); ?>>|</option>
									<option value="bullet" <?php selected( $g( 'divider' ), 'bullet' ); ?>>&#8226;</option>
									<option value="dot" <?php selected( $g( 'divider' ), 'dot' ); ?>>&#183;</option>
									<option value="slash" <?php selected( $g( 'divider' ), 'slash' ); ?>>/</option>
									<option value="dash" <?php selected( $g( 'divider' ), 'dash' ); ?>>&#8211;</option>
								</select>
								<p class="description"><?php esc_html_e( 'Shown only when both flag and name are visible.', 'translate-rocket' ); ?></p>
							</td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Background opacity', 'translate-rocket' ); ?></th><td>
								<input type="range" id="sw_bg_opacity" name="sw_bg_opacity" min="0" max="100" step="5" value="<?php echo esc_attr( (string) $g( 'bg_opacity' ) ); ?>" style="vertical-align:middle;width:160px" />
								<span id="sw_bg_opacity_val" style="margin-left:8px"><?php echo (int) $g( 'bg_opacity' ); ?>%</span>
								<p class="description"><?php esc_html_e( 'Affects only the background — the flag and text stay fully visible.', 'translate-rocket' ); ?></p>
							</td></tr>
						</table>
					</div>

					</details>
					<?php SwitcherScreen::options( $sw ); // 23/12/2026: small groups, Advanced view ?>

					<?php submit_button( __( 'Save switcher', 'translate-rocket' ) ); ?>
				</form>

				<div class="trr-sw-side">
					<div class="trrocket-card trr-sw-sticky">
						<h2><?php esc_html_e( 'Live preview', 'translate-rocket' ); ?></h2>
						<div class="trr-sw-views" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'translate-rocket' ); ?>">
							<button type="button" class="button trr-sw-view is-on" data-view="desktop" aria-pressed="true"><span class="dashicons dashicons-desktop" aria-hidden="true"></span> <?php esc_html_e( 'Desktop', 'translate-rocket' ); ?></button>
							<button type="button" class="button trr-sw-view" data-view="phone" aria-pressed="false"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span> <?php esc_html_e( 'Phone', 'translate-rocket' ); ?></button>
						</div>
						<div id="trr-sw-preview">
							<?php
							// The switcher of the site itself, in a frame of its own: same markup, same
							// CSS, and none of the dashboard's styles leaking into it.
							$trr_doc = \TranslateRocket\Frontend\Switcher::preview_document(
								( new \TranslateRocket\Frontend\Switcher() )->preview_parts( $sw, 'desktop' ),
								__( 'Add target languages to see the preview.', 'translate-rocket' )
							);
							?>
							<iframe id="trr-sw-frame" title="<?php esc_attr_e( 'Live preview', 'translate-rocket' ); ?>" srcdoc="<?php echo esc_attr( $trr_doc ); ?>"></iframe>
						</div>
						<div class="trr-sw-bgrow">
							<span class="description"><?php esc_html_e( 'Preview on:', 'translate-rocket' ); ?></span>
							<button type="button" class="trr-sw-bg is-on" data-bg="#ffffff" style="background:#ffffff" title="<?php esc_attr_e( 'White', 'translate-rocket' ); ?>"></button>
							<button type="button" class="trr-sw-bg" data-bg="#f3f4f6" style="background:#f3f4f6" title="<?php esc_attr_e( 'Light grey', 'translate-rocket' ); ?>"></button>
							<button type="button" class="trr-sw-bg" data-bg="#1f2937" style="background:#1f2937" title="<?php esc_attr_e( 'Dark', 'translate-rocket' ); ?>"></button>
							<button type="button" class="trr-sw-bg" data-bg="#4f46e5" style="background:#4f46e5" title="<?php esc_attr_e( 'Brand', 'translate-rocket' ); ?>"></button>
							<button type="button" class="trr-sw-bg" data-bg="#0f766e" style="background:#0f766e" title="<?php esc_attr_e( 'Teal', 'translate-rocket' ); ?>"></button>
							<button type="button" class="trr-sw-bg trr-sw-bg-img" data-bg="img" title="<?php esc_attr_e( 'Photo', 'translate-rocket' ); ?>"></button>
							<input type="color" class="trr-sw-bg-pick" value="#ffffff" title="<?php esc_attr_e( 'Custom background', 'translate-rocket' ); ?>" />
						</div>
						<p class="description"><?php esc_html_e( 'This is the switcher your visitors will see, drawn by the same code as your site, and it follows every change before you save. Click it to try it. Only the font may differ: on your site it takes the theme’s font, unless you choose one above.', 'translate-rocket' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Redirect back to the editor, preserving language and current page (loc).
	 */
	/**
	 * Translation Memory: every detected string across the whole site in one
	 * searchable place, so a term can be found and fixed everywhere at once.
	 */
	public function render_memory_page(): void {
		$targets = (array) Settings::get()['target_languages'];
		echo '<div class="wrap trrocket-wrap">';
		self::header( 'translate-rocket-memory' );
		echo '<h1 class="trr-page-title">' . esc_html__( 'Translation memory', 'translate-rocket' ) . ' ';
		$this->info( __( 'Every string detected across your whole site, in one place. Search a word to find — and fix — it everywhere at once.', 'translate-rocket' ) );
		echo '</h1>';

		if ( empty( $targets ) ) {
			echo '<p>' . esc_html__( 'Add a target language first in TranslateRocket settings.', 'translate-rocket' ) . '</p></div>';
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$lang = isset( $_GET['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) ) : '';
		if ( ! in_array( $lang, $targets, true ) ) {
			$lang = (string) $targets[0];
		}
		$term = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$only = ! empty( $_GET['onlymiss'] );
		$kept = ! empty( $_GET['kept'] ); // 1.8.8: only the sentences kept as they were
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'translate-rocket' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! empty( $_GET['badparts'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: %d: number of translations that were not saved. */
					_n(
						'%d translation was not saved: the marks that hold the place of a link or a bold word were missing or changed. Open that line again and keep every mark, with its number, anywhere in the sentence.',
						'%d translations were not saved: the marks that hold the place of a link or a bold word were missing or changed. Open those lines again and keep every mark, with its number, anywhere in the sentence.',
						(int) $_GET['badparts'],
						'translate-rocket'
					),
					(int) $_GET['badparts']
				)
			) . '</p></div>';
		}
		if ( isset( $_GET['cleaned'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: %d: number of removed strings. */
					_n( 'Removed %d unused string.', 'Removed %d unused strings.', (int) $_GET['cleaned'], 'translate-rocket' ),
					(int) $_GET['cleaned']
				)
			) . '</p></div>';
		}
		$ancora = isset( $_GET['aimore'] ) && in_array( $_GET['aimore'], array( 'all', 'improve' ), true );
		if ( isset( $_GET['aiimproved'] ) && ! $ancora ) {
			$n = (int) $_GET['aiimproved'];
			if ( $n < 0 ) {
				self::avviso_ai_fallita( '' );
			} else {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
					sprintf(
						/* translators: %d: number of strings. */
						_n( '%d sentence translated by the browser is now translated by the AI.', '%d sentences translated by the browser are now translated by the AI.', $n, 'translate-rocket' ),
						$n
					)
				) . '</p></div>';
			}
		}
		if ( isset( $_GET['aidone'] ) && ! $ancora ) {
			$n = (int) $_GET['aidone'];
			if ( $n < 0 ) {
				self::avviso_ai_fallita( '' );
			} else {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
					sprintf(
						/* translators: %d: number of strings translated. */
						esc_html__( 'AI translated %d strings.', 'translate-rocket' ),
						$n
					)
				) . '</p></div>';
			}
		}
		// Stopped after 25 s with work left: the same button again, from here.
		if ( $ancora ) {
			echo '<div class="notice notice-info"><p>' . esc_html(
				sprintf(
					/* translators: %d: number of strings translated. */
					__( 'AI translated %d strings. There is more to translate: it goes on in short steps, so the server never times out.', 'translate-rocket' ),
					(int) ( $_GET['aidone'] ?? $_GET['aiimproved'] ?? 0 )
				)
			) . ' <button type="submit" form="' . ( 'all' === $_GET['aimore'] ? 'trr-mem-ai' : 'trr-mem-improve' ) . '" class="button button-primary trr-continua">'
				. esc_html__( 'Continue translating', 'translate-rocket' ) . '</button></p></div>';
		}
		// phpcs:enable

		echo '<p class="trr-langbar"><strong>' . esc_html__( 'Language:', 'translate-rocket' ) . '</strong> ';
		foreach ( $targets as $code ) {
			printf(
				'<a class="button %1$s" href="%2$s">%3$s</a> ',
				$code === $lang ? 'button-primary' : '',
				esc_url( add_query_arg( array( 'page' => 'translate-rocket-memory', 'lang' => $code ), admin_url( 'admin.php' ) ) ),
				wp_kses( self::lang_html( (string) $code ), \TranslateRocket\Kses::html_rules() )
			);
		}
		echo '</p>';

		// Clean-up: remove strings that no longer appear on any page.
		$stale = Strings::count_stale( 30 );
		echo '<p>';
		printf(
			'<button type="submit" form="trr-clean-form" name="trr_clean_unused" value="1" class="button" %1$s onclick="return confirm(%2$s)">%3$s</button>',
			$stale > 0 ? '' : 'disabled',
			esc_attr( (string) wp_json_encode( sprintf( /* translators: %d: number of strings. */ __( 'Delete %d strings (and their translations) not seen on any page in the last 30 days? Run “Scan site for text” first so the pages you still have count as seen.', 'translate-rocket' ), $stale ) ) ),
			esc_html( sprintf( /* translators: %d: number of strings. */ __( '🧹 Remove %d unused strings', 'translate-rocket' ), $stale ) )
		);
		$this->info( __( 'Removes strings from pages that no longer exist (deleted or changed). Tip: run the site scan first, otherwise pages you simply haven’t opened recently could be counted as unused.', 'translate-rocket' ) );
		echo '</p>';
		echo '<form id="trr-clean-form" method="post">';
		wp_nonce_field( 'trrocket_save_memory', 'trrocket_memory_nonce' );
		echo '<input type="hidden" name="lang" value="' . esc_attr( $lang ) . '" /></form>';

		echo '<form method="get" class="trr-ptoolbar">';
		echo '<input type="hidden" name="page" value="translate-rocket-memory" />';
		echo '<input type="hidden" name="lang" value="' . esc_attr( $lang ) . '" />';
		echo '<input type="search" name="s" value="' . esc_attr( $term ) . '" placeholder="' . esc_attr__( 'Search source or translation…', 'translate-rocket' ) . '" class="regular-text" />';
		echo ' <label><input type="checkbox" name="onlymiss" value="1" ' . checked( $only, true, false ) . '> ' . esc_html__( 'Only missing', 'translate-rocket' ) . '</label> ';
		echo ' <label><input type="checkbox" name="kept" value="1" ' . checked( $kept, true, false ) . '> ' . esc_html__( 'Only kept as they were', 'translate-rocket' ) . '</label> ';
		submit_button( __( 'Search', 'translate-rocket' ), 'secondary', '', false );
		FindReplacePage::button( $lang, '', $term );
		echo '</form>';

		// 14/10/2026: 50 at a time, with the real total and the pages (it was the first 300, said «300 strings»).
		$per    = 50;
		$totale = Strings::search_count( $lang, $term, $only, $kept );
		$pagine = max( 1, (int) ceil( $totale / $per ) );
		$pg     = isset( $_GET['pg'] ) ? min( $pagine, max( 1, (int) $_GET['pg'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows   = Strings::search( $lang, $term, $per, $only, ( $pg - 1 ) * $per, $kept );
		$pager  = self::memory_pager( $lang, $term, $only, $pg, $pagine, $kept );
		printf(
			'<p class="description">%s</p>',
			esc_html(
				$totale > $per
					/* translators: 1: first shown, 2: last shown, 3: all matching strings. */
					? sprintf( __( '%1$s–%2$s of %3$s strings', 'translate-rocket' ), Formati::number( ( $pg - 1 ) * $per + 1 ), Formati::number( min( $totale, $pg * $per ) ), Formati::number( $totale ) )
					/* translators: %d: number of matching strings. */
					: sprintf( _n( '%d string', '%d strings', $totale, 'translate-rocket' ), $totale )
			)
		);

		// Bulk AI for the missing strings of this language.
		// Non language_stats(): quello conta le righe gia' presenti nella tabella
		// delle traduzioni e ignora le stringhe mai accodate per questa lingua,
		// quindi il totale usciva corto.
		$miss_total = Strings::untranslated_count( $lang, true );
		echo '<p style="margin:8px 0">';
		if ( null !== \TranslateRocket\Providers\Registry::active() ) {
			printf(
				'<button type="submit" form="trr-mem-ai" class="button button-primary" %1$s>%2$s</button> ',
				$miss_total > 0 ? '' : 'disabled',
				esc_html( sprintf( /* translators: %d: number of missing strings. */ __( 'Translate %d missing with AI', 'translate-rocket' ), $miss_total ) )
			);
			$this->info( __( 'Fills every still-missing string for this language using the active AI provider.', 'translate-rocket' ) );
			$dal_browser = Strings::browser_count( $lang );
			if ( $dal_browser > 0 ) {
				printf(
					' <button type="submit" form="trr-mem-improve" class="button">%s</button> ',
					esc_html( sprintf( /* translators: %d: number of sentences translated by the browser. */ _n( 'Improve %d browser translation with AI', 'Improve %d browser translations with AI', $dal_browser, 'translate-rocket' ), $dal_browser ) )
				);
				$this->info( __( 'Sends the sentences the free browser translator translated to the active AI provider, for better quality. Translations you edited yourself are never touched. It uses your AI credit and counts towards the daily character limit.', 'translate-rocket' ) );
			}
		} elseif ( $miss_total > 0 ) {
			echo '<span class="description">' . esc_html__( 'Set up an AI provider on the AI page to bulk-translate the missing strings — or use your browser below, which needs no key.', 'translate-rocket' ) . '</span>';
		} else {
			echo '<span class="description">&#10003; ' . esc_html__( 'Everything is translated in this language.', 'translate-rocket' ) . '</span>';
		}
		echo '</p>';

		// The browser's own translator: no key, no cost, nothing leaves the
		// machine. Prints hidden and shows itself only where it actually works.
		\TranslateRocket\Admin\BrowserEngine::render_panel(
			$lang,
			\TranslateRocket\Plugin::instance()->router()->default_language(),
			$miss_total,
			null === \TranslateRocket\Providers\Registry::active()
		);
		echo '<form id="trr-mem-ai" method="post">';
		wp_nonce_field( 'trrocket_save_memory', 'trrocket_memory_nonce' );
		echo '<input type="hidden" name="lang" value="' . esc_attr( $lang ) . '" /><input type="hidden" name="trr_ai_all" value="1" /><input type="hidden" name="s" value="' . esc_attr( $term ) . '" /><input type="hidden" name="onlymiss" value="' . ( $only ? '1' : '' ) . '" /></form>';
		echo '<form id="trr-mem-improve" method="post">';
		wp_nonce_field( 'trrocket_save_memory', 'trrocket_memory_nonce' );
		echo '<input type="hidden" name="lang" value="' . esc_attr( $lang ) . '" /><input type="hidden" name="trr_ai_improve" value="1" /></form>';

		echo '<form method="post">';
		wp_nonce_field( 'trrocket_save_memory', 'trrocket_memory_nonce' );
		echo '<input type="hidden" name="lang" value="' . esc_attr( $lang ) . '" />';
		echo '<input type="hidden" name="s" value="' . esc_attr( $term ) . '" />';
		echo '<input type="hidden" name="onlymiss" value="' . ( $only ? '1' : '' ) . '" />';
		echo '<input type="hidden" name="pg" value="' . (int) $pg . '" />';
		echo $pager; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in memory_pager().
		echo '<table class="widefat striped trr-mem"><tbody>';
		foreach ( $rows as $row ) {
			$key     = $row->type . ( $row->context ? '/' . $row->context : '' );
			$missing = ! ( (int) $row->status > 0 && null !== $row->translation && '' !== $row->translation );
			echo '<tr class="' . ( $missing ? 'trr-emissing' : '' ) . '">';
			echo '<td style="width:42%">' . ( $missing ? '<span class="trr-edot">&#9679;</span> ' : '' )
				. wp_kses_post( \TranslateRocket\Frontend\InlineText::admin_html( (string) $row->original ) )
				. '<div class="trr-etype">' . esc_html( $key ) . '</div></td>';
			echo wp_kses( '<td class="trr-gt-cell">' . $this->gt_link( (string) $row->original, $lang ) . '</td>' , \TranslateRocket\Kses::html_rules() );
			echo '<td><textarea class="large-text trr-etr" rows="1" name="tr[' . (int) $row->string_id . ']" data-src="' . esc_attr( (string) $row->original ) . '">'
				. esc_textarea( (string) $row->translation ) . '</textarea></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo $pager; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in memory_pager().
		echo '<div class="trr-esavebar"><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'translate-rocket' ) . '</button></div>';
		echo '</form>';

		$gt_data = 'window.TRRocketGT=' . wp_json_encode(
			array(
				'nonce' => wp_create_nonce( 'trrocket_gt' ),
				'lang'  => $lang,
				'err'   => __( 'Google Translate is unavailable right now.', 'translate-rocket' ),
			)
		) . ';';
		wp_add_inline_script( 'trrocket-admin-info', $gt_data . self::memory_editor_js() );
		echo '</div>';
	}

	/**
	 * Behaviour for the translation-memory editor (auto-grow textareas + inline
	 * Google-translate buttons). Reads its config from window.TRRocketGT. Returned
	 * as a string so it can be attached with wp_add_inline_script().
	 */
	private static function memory_editor_js(): string {
		return <<<'JS'
( function () {
	var GT = window.TRRocketGT || {};
	function grow( el ) { if ( ! el || 'TEXTAREA' !== el.tagName ) { return; } el.style.height = 'auto'; el.style.height = ( el.scrollHeight + 2 ) + 'px'; }
	Array.prototype.forEach.call( document.querySelectorAll( 'textarea.trr-etr' ), grow );
	document.addEventListener( 'input', function ( e ) { if ( e.target && e.target.classList && e.target.classList.contains( 'trr-etr' ) ) { grow( e.target ); } } );
	function protectTags( t ) { var i = 0; return String( t == null ? '' : t ).replace( /<[^>]+>/g, function () { i++; return '[' + i + ']'; } ); }
	function restoreTags( tr, src ) { var tags = String( src || '' ).match( /<[^>]+>/g ); if ( ! tags || ! tags.length ) { return tr; } return String( tr || '' ).replace( /[\[\{【]\s*(\d+)\s*[\]\}】]/g, function ( m, n ) { var idx = parseInt( n, 10 ) - 1; return ( idx >= 0 && idx < tags.length ) ? tags[ idx ] : m; } ); }
	document.addEventListener( 'click', function ( e ) {
		var gt = e.target.closest ? e.target.closest( 'button.trr-gt' ) : null;
		if ( ! gt ) { return; }
		e.preventDefault();
		var row = gt.closest( 'tr' );
		var ta = row ? row.querySelector( '.trr-etr' ) : null;
		var src = gt.getAttribute( 'data-src' ) || ( ta && ta.getAttribute( 'data-src' ) ) || '';
		if ( ! ta || ! src ) { return; }
		gt.disabled = true; gt.classList.add( 'trr-gt-busy' );
		var fd = new FormData();
		fd.append( 'action', 'trrocket_gt' ); fd.append( 'nonce', GT.nonce ); fd.append( 'lang', GT.lang ); fd.append( 'text', protectTags( src ) );
		fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				gt.disabled = false; gt.classList.remove( 'trr-gt-busy' );
				if ( r && r.success && r.data && r.data.translation ) { ta.value = restoreTags( r.data.translation, src ); grow( ta ); }
				else { gt.title = ( r && r.data && r.data.error ) ? r.data.error : GT.err; }
			} )
			.catch( function () { gt.disabled = false; gt.classList.remove( 'trr-gt-busy' ); gt.title = GT.err; } );
	} );
}() );
JS;
	}

	/**
	 * Save inline edits from the Translation Memory page.
	 */
	public function maybe_save_memory(): void {
		if ( ! isset( $_POST['trrocket_memory_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_memory_nonce'] ) ), 'trrocket_save_memory' ) ) {
			return;
		}
		$lang    = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( ! in_array( $lang, $targets, true ) ) {
			return;
		}
		// Clean-up: remove strings not seen on any page in the last 30 days.
		if ( isset( $_POST['trr_clean_unused'] ) ) {
			$removed = Strings::delete_stale( 30 );
			\TranslateRocket\Cache::flush();
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'    => 'translate-rocket-memory',
						'lang'    => $lang,
						'cleaned' => $removed,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// «Improve with AI»: send the sentences the browser translated to the AI.
		// 15/10/2026 (time probe, after the 504 ticket): both bulk buttons stop starting new batches after 25 s, so the
		// request ends well before the 60 s of many hosts; the notice then offers «Continue translating».
		if ( ( isset( $_POST['trr_ai_improve'] ) || isset( $_POST['trr_ai_all'] ) ) && function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( isset( $_POST['trr_ai_improve'] ) ) {
			$res = Translator::translate_missing( $lang, '', 0, true, '', microtime( true ) + 25 );
			\TranslateRocket\Cache::flush();
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'translate-rocket-memory',
						'lang'       => $lang,
						'aiimproved' => $res['ok'] ? (int) $res['count'] : -1,
						'aimore'     => ! empty( $res['more'] ) ? 'improve' : false,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// Bulk AI: translate every still-missing string for this language.
		if ( isset( $_POST['trr_ai_all'] ) ) {
			$res = Translator::translate_missing( $lang, '', 0, false, '', microtime( true ) + 25 );
			\TranslateRocket\Cache::flush();
			$args = array(
				'page'   => 'translate-rocket-memory',
				'lang'   => $lang,
				'aidone' => $res['ok'] ? (int) $res['count'] : -1,
			);
			if ( ! empty( $res['more'] ) ) {
				$args['aimore'] = 'all';
			}
			if ( isset( $_POST['s'] ) && '' !== $_POST['s'] ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_POST['s'] ) );
			}
			if ( ! empty( $_POST['onlymiss'] ) ) {
				$args['onlymiss'] = '1';
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}
		$rifiutate = 0;
		if ( isset( $_POST['tr'] ) && is_array( $_POST['tr'] ) ) {
			$scritte = Strings::changed_only( wp_unslash( $_POST['tr'] ), $lang ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in changed_only().
			foreach ( $scritte as $sid => $tr ) {
				if ( ! Strings::save_translation( (int) $sid, $lang, $tr, 2, 'manual' ) ) {
					++$rifiutate;
				}
			}
		}
		\TranslateRocket\Cache::flush();

		$args = array(
			'page'  => 'translate-rocket-memory',
			'lang'  => $lang,
			'saved' => '1',
		);
		if ( $rifiutate > 0 ) {
			$args['badparts'] = $rifiutate;
		}
		if ( ! empty( $_POST['pg'] ) && (int) $_POST['pg'] > 1 ) {
			$args['pg'] = (int) $_POST['pg'];
		}
		if ( isset( $_POST['s'] ) && '' !== $_POST['s'] ) {
			$args['s'] = sanitize_text_field( wp_unslash( $_POST['s'] ) );
		}
		if ( ! empty( $_POST['onlymiss'] ) ) {
			$args['onlymiss'] = '1';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * «‹ Previous · Page 2 of 17 · Next ›» for the Memory list, keeping the search and «Only missing».
	 */
	private static function memory_pager( string $lang, string $term, bool $only, int $pg, int $pagine, bool $kept = false ): string {
		if ( $pagine <= 1 ) {
			return '';
		}
		$url = static function ( int $n ) use ( $lang, $term, $only, $kept ): string {
			$a = array( 'page' => 'translate-rocket-memory', 'lang' => $lang, 'pg' => $n );
			if ( '' !== $term ) {
				$a['s'] = $term;
			}
			if ( $only ) {
				$a['onlymiss'] = '1';
			}
			if ( $kept ) {
				$a['kept'] = '1';
			}
			return esc_url( add_query_arg( $a, admin_url( 'admin.php' ) ) );
		};
		$out  = '<p class="trr-mem-pager" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:10px 0">';
		$out .= $pg > 1 ? '<a class="button" href="' . $url( $pg - 1 ) . '">&lsaquo; ' . esc_html__( 'Previous', 'translate-rocket' ) . '</a>' : '<span class="button disabled" aria-disabled="true">&lsaquo; ' . esc_html__( 'Previous', 'translate-rocket' ) . '</span>';
		/* translators: 1: this page, 2: all pages. */
		$out .= '<span>' . esc_html( sprintf( __( 'Page %1$s of %2$s', 'translate-rocket' ), Formati::number( $pg ), Formati::number( $pagine ) ) ) . '</span>';
		$out .= $pg < $pagine ? '<a class="button" href="' . $url( $pg + 1 ) . '">' . esc_html__( 'Next', 'translate-rocket' ) . ' &rsaquo;</a>' : '<span class="button disabled" aria-disabled="true">' . esc_html__( 'Next', 'translate-rocket' ) . ' &rsaquo;</span>';
		return $out . '</p>';
	}

	private function redirect_editor( string $lang, string $flag, int $rifiutate = 0 ): void {
		// These redirects all follow a write (save / import / reset) — drop the cache.
		\TranslateRocket\Cache::flush();
		$args = array(
			'page' => 'translate-rocket-strings',
			'lang' => $lang,
			$flag  => '1',
		);
		if ( $rifiutate > 0 ) {
			$args['badparts'] = $rifiutate;
		}
		$loc = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $loc ) {
			$args['loc'] = $loc;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Build an editor URL.
	 */
	/**
	 * The setup wizard shows nothing but its three steps.
	 *
	 * On the phone, the «pages changed» notice and the review request filled half the screen
	 * INSIDE the first-run setup (24/9/2026, visual check), and other plugins' notices land
	 * there too. Someone setting up for the first time needs one thing to do, not five.
	 */
	public function quiet_wizard(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'translate-rocket-wizard' ) ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	private function editor_url( string $lang, string $loc = '' ): string {
		$args = array(
			'page' => 'translate-rocket-strings',
			'lang' => $lang,
		);
		if ( '' !== $loc ) {
			$args['loc'] = $loc;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The providers on the AI Translation screen: the built-in ones, plus any another
	 * plugin adds with the trrocket_provider_defs filter ('nokey' => true when it needs
	 * no API key; its provider object comes from trrocket_providers).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function provider_defs(): array {
		$defs = array(
			// Free with the owner's own account (official APIs): first, since they cost nothing.
			'cloudflare' => array(
				'label'  => 'Cloudflare Workers AI',
				'model'  => false,
				'free'   => true,
				'help'   => __( 'Free with your own Cloudflare account: 10,000 «neurons» a day, about 1,900 sentences with Llama 3.3 70B or 11,000 with the plain translation model. No card needed.', 'translate-rocket' ),
				'signup' => 'https://dash.cloudflare.com/sign-up',
				'guide'  => array(
					/* translators: %s: link to Cloudflare */
					sprintf( __( 'Open %s and sign up (a Google account is enough, no card).', 'translate-rocket' ), '<a href="https://dash.cloudflare.com/sign-up" target="_blank" rel="noopener">dash.cloudflare.com</a>' ),
					__( 'In the menu on the left choose <strong>AI → Workers AI</strong>, then <strong>Use REST API</strong>.', 'translate-rocket' ),
					__( 'Press <strong>Create a Workers AI API Token</strong>, then <strong>Create API Token</strong>: copy the token into «API key» below.', 'translate-rocket' ),
					__( 'On the same page copy the <strong>Account ID</strong> (it is also in the address bar, after dash.cloudflare.com/) into «Account ID».', 'translate-rocket' ),
					__( 'Save, then press <strong>Load available models</strong>: if the two models appear, the key works.', 'translate-rocket' ),
				),
				'fields' => array(
					'account' => array( 'text', __( 'Account ID', 'translate-rocket' ), '' ),
					'quality' => array(
						'select',
						__( 'Quality', 'translate-rocket' ),
						array(
							'auto'   => array( __( 'Automatic (recommended)', 'translate-rocket' ), __( 'The best model first; when 80% of the day\'s neurons are used, the volume model finishes the day.', 'translate-rocket' ) ),
							'best'   => array( __( 'Best', 'translate-rocket' ), __( 'Always Llama 3.3 70B: natural sentences, keeps links and bold text, about 1,900 sentences a day.', 'translate-rocket' ) ),
							'volume' => array( __( 'Volume', 'translate-rocket' ), __( 'Always the plain translation model (m2m100): about 11,000 sentences a day, more literal; sentences with links are left to the next provider.', 'translate-rocket' ) ),
						),
					),
				),
			),
			'groq'       => array(
				'label'  => 'Groq',
				'model'  => true,
				'free'   => true,
				'help'   => __( 'Free with your own Groq key: about 1,000 requests a day (twenty sentences each) with gpt-oss-120b, which translates very well.', 'translate-rocket' ),
				'models' => array( 'openai/gpt-oss-120b', 'openai/gpt-oss-20b' ),
				'recommended' => 'openai/gpt-oss-120b',
				'signup' => 'https://console.groq.com/keys',
				'guide'  => array(
					/* translators: %s: link to the Groq console */
					sprintf( __( 'Open %s and sign in (a Google account is enough, no card).', 'translate-rocket' ), '<a href="https://console.groq.com/keys" target="_blank" rel="noopener">console.groq.com/keys</a>' ),
					__( 'Press <strong>Create API Key</strong>, give it a name, copy the key — it starts with <code>gsk_</code> — into «API key» below.', 'translate-rocket' ),
					__( 'Save, then press <strong>Load available models</strong>: if models appear, the key works.', 'translate-rocket' ),
				),
			),
			'openrouter' => array(
				'label'  => 'OpenRouter',
				'model'  => true,
				'free'   => true,
				'help'   => __( 'Its free models (names ending in «:free») cost nothing: about 50 requests a day, often busy. Good as the last provider of your chain.', 'translate-rocket' ),
				'models' => \TranslateRocket\Providers\OpenRouterProvider::FREE_MODELS,
				'recommended' => \TranslateRocket\Providers\OpenRouterProvider::FREE_MODELS[0],
				'signup' => 'https://openrouter.ai/settings/keys',
				'guide'  => array(
					/* translators: %s: link to OpenRouter */
					sprintf( __( 'Open %s and sign in (a Google account is enough).', 'translate-rocket' ), '<a href="https://openrouter.ai/settings/keys" target="_blank" rel="noopener">openrouter.ai/settings/keys</a>' ),
					__( 'Press <strong>Create API Key</strong>, copy it — it starts with <code>sk-or-</code> — into «API key» below. No credit is needed for the free models.', 'translate-rocket' ),
					__( 'Save, then press <strong>Load available models</strong>: the free models appear.', 'translate-rocket' ),
				),
			),
			'zai'        => array(
				'label'  => 'Z.ai',
				'model'  => true,
				'free'   => true,
				'help'   => __( 'With your own Z.ai key. Its model GLM-4.7-Flash is free and takes one request at a time, so a large site needs patience. The other GLM models are paid: TranslateRocket uses one only if you choose it.', 'translate-rocket' ) . ' ' . __( 'Who receives your texts: JINGSHENG HENGXING TECHNOLOGY PTE. LTD., Singapore, which says it generally processes the data in Singapore and does not train its models on texts sent through the API, except to prevent abuse and for safety.', 'translate-rocket' ),
				'models' => \TranslateRocket\Providers\ZaiProvider::FREE_MODELS,
				'recommended' => \TranslateRocket\Providers\ZaiProvider::FREE_MODELS[0],
				'signup' => 'https://z.ai/manage-apikey/apikey-list',
				'guide'  => array(
					/* translators: %s: link to Z.ai */
					sprintf( __( 'Open %s and sign in.', 'translate-rocket' ), '<a href="https://z.ai/manage-apikey/apikey-list" target="_blank" rel="noopener">z.ai</a>' ),
					__( 'Create an API key and copy it into «API key». Not the key of a «Coding Plan»: that one works only in coding programs.', 'translate-rocket' ),
					__( 'Save, then press <strong>Test this text</strong>.', 'translate-rocket' ),
					/* translators: 1: link to the terms, 2: link to the privacy policy */
					sprintf( __( 'Before you start, read their %1$s and %2$s.', 'translate-rocket' ), '<a href="https://docs.z.ai/legal-agreement/terms-of-use" target="_blank" rel="noopener">' . esc_html__( 'terms', 'translate-rocket' ) . '</a>', '<a href="https://docs.z.ai/legal-agreement/privacy-policy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'translate-rocket' ) . '</a>' ),
				),
			),
			'ownai'      => array(
				'label'    => __( 'Your own AI server', 'translate-rocket' ),
				'model'    => false,
				'free'     => true,
				'help'     => '',
				'no_terms' => true,
			),
			'microsoft'  => array(
				'label'  => 'Microsoft Translator',
				'model'  => false,
				'help'   => __( 'The official translator of Microsoft, with your own Azure key. The free plan «F0» gives 2 million characters a month and then stops by itself. Azure asks for a card to check who you are.', 'translate-rocket' ),
				'signup' => 'https://portal.azure.com/#create/Microsoft.CognitiveServicesTextTranslation',
				'guide'  => array(
					/* translators: %s: link to Azure */
					sprintf( __( 'Open %s, sign in with a Microsoft account and create a «Translator» resource.', 'translate-rocket' ), '<a href="https://portal.azure.com/#create/Microsoft.CognitiveServicesTextTranslation" target="_blank" rel="noopener">portal.azure.com</a>' ),
					__( 'As pricing tier choose <strong>Free F0</strong>.', 'translate-rocket' ),
					__( 'Open <strong>Keys and Endpoint</strong> and copy <strong>KEY 1</strong> and the <strong>Location/Region</strong> into the two fields here.', 'translate-rocket' ),
					/* translators: %s: link to the guide */
					sprintf( __( 'Every step with pictures: %s.', 'translate-rocket' ), '<a href="https://translaterocket.com/api-keys/microsoft-translator-api-key/" target="_blank" rel="noopener">' . esc_html__( 'the Microsoft key guide', 'translate-rocket' ) . '</a>' ),
				),
				'fields' => array(
					'region' => array( 'text', __( 'Region of your resource (for example swedencentral)', 'translate-rocket' ), '' ),
					'plan'   => array(
						'select',
						__( 'Azure plan', 'translate-rocket' ),
						array(
							'free' => array( __( 'Free (F0)', 'translate-rocket' ), __( 'TranslateRocket stops a little before 2 million characters a month', 'translate-rocket' ) ),
							'paid' => array( __( 'Paid (S1 or higher)', 'translate-rocket' ), __( 'no monthly stop: Microsoft bills what you use', 'translate-rocket' ) ),
						),
					),
				),
			),
			'deepl'     => array(
				'label'  => 'DeepL',
				'model'  => false,
				'help'   => __( 'A new DeepL developer key gives 1,000,000 characters free, once. Free keys end in “:fx”. With the key saved, the characters used and left show below.', 'translate-rocket' ),
				'signup' => 'https://www.deepl.com/your-account/keys',
			),
			'openai'    => array(
				'label'  => 'OpenAI',
				'model'  => true,
				'help'   => __( 'Pay-as-you-go (needs a few dollars of credit). gpt-6-luna is cheap and good.', 'translate-rocket' ),
				// 23/12/2026: gpt-4o, gpt-4o-mini, gpt-4.1 and gpt-4.1-mini leave the OpenAI API on 14/1/2027.
				'models' => array( 'gpt-6-luna' ),
				'recommended' => 'gpt-6-luna',
				'signup' => 'https://platform.openai.com/api-keys',
			),
			'google'    => array(
				'label'  => 'Google Translate',
				'model'  => false,
				'help'   => __( 'Google Cloud Translation API key (requires a Google Cloud project with billing).', 'translate-rocket' ),
				'signup' => 'https://console.cloud.google.com/apis/credentials',
			),
			'gemini'    => array(
				'label'  => 'Google Gemini',
				'model'  => true,
				'help'   => __( 'Has a free tier with limits: create a key in Google AI Studio. Google does not allow the free tier for sites aimed at the EU, Switzerland or the UK.', 'translate-rocket' ),
				'models' => array( 'gemini-flash-lite-latest', 'gemini-flash-latest', 'gemini-3.5-flash-lite', 'gemini-2.5-flash-lite' ),
				'recommended' => 'gemini-flash-lite-latest',
				'signup' => 'https://aistudio.google.com/apikey',
			),
			'anthropic' => array(
				'label'  => 'Anthropic (Claude)',
				'model'  => true,
				'help'   => __( 'Pay-as-you-go on the Anthropic API (separate from a Claude.ai subscription).', 'translate-rocket' ),
				'models' => array( 'claude-haiku-4-5', 'claude-haiku-5-5', 'claude-sonnet-4-6', 'claude-opus-4-8' ),
				'recommended' => 'claude-haiku-4-5',
				'signup' => 'https://console.anthropic.com/settings/keys',
			),
			// 15/11/2026 (a site owner with «regional restrictions for GPT and Claude»): DeepSeek and Qwen, with the owner's own key.
			'deepseek'  => array(
				'label'  => 'DeepSeek',
				'model'  => true,
				'help'   => __( 'Pay-as-you-go on the DeepSeek platform (China): needs a little credit. deepseek-flash is cheap and quick.', 'translate-rocket' ),
				'models' => \TranslateRocket\Providers\DeepSeekProvider::MODELS,
				'recommended' => \TranslateRocket\Providers\DeepSeekProvider::MODELS[0],
				'signup' => 'https://platform.deepseek.com/api_keys',
			),
			'qwen'      => array(
				'label'  => 'Qwen (Alibaba Cloud)',
				'model'  => true,
				'help'   => __( 'Pay-as-you-go on Alibaba Cloud Model Studio. A key works only in the region where you created it: choose that region below.', 'translate-rocket' ),
				'models' => \TranslateRocket\Providers\QwenProvider::MODELS,
				'recommended' => \TranslateRocket\Providers\QwenProvider::MODELS[0],
				'signup' => 'https://www.alibabacloud.com/help/en/model-studio/get-api-key',
				'fields' => array(
					'region' => array(
						'select',
						__( 'Region of your key', 'translate-rocket' ),
						array(
							'intl' => array( __( 'International (Singapore)', 'translate-rocket' ), \TranslateRocket\Providers\QwenProvider::REGIONS['intl'] ),
							'us'   => array( __( 'United States (Virginia)', 'translate-rocket' ), \TranslateRocket\Providers\QwenProvider::REGIONS['us'] ),
							'cn'   => array( __( 'China (Beijing)', 'translate-rocket' ), \TranslateRocket\Providers\QwenProvider::REGIONS['cn'] ),
						),
					),
				),
			),
			// 5/12/2026 (Federico: «nel plugin normale spiegare esattamente questa funzione»): the agency's own WordPress translates.
			'trrserver' => array(
				'label'     => 'TranslateRocket server',
				'model'     => false,
				'key_label' => __( 'Connection code', 'translate-rocket' ),
				'key_info'  => __( 'The code your agency gave you for this site. Stored on your site only: it signs each request, and its secret part is never sent.', 'translate-rocket' ),
				'help'      => __( 'For a site looked after by a web agency. The agency runs TranslateRocket Premium on its own WordPress site and gives you a connection code: paste it here. Your sentences go to the agency\'s site, which translates them with its own engines and checks, and come back here. The translated pages stay on your site, each with its own address. Nothing is sent to translaterocket.com.', 'translate-rocket' ),
				'signup'    => 'https://translaterocket.com/agencies/',
				'signup_label' => __( 'How it works for agencies ↗', 'translate-rocket' ),
				'no_terms'  => true,
			),
		);
		// 23/12/2026: the key saved in WordPress, only after its button was pressed.
		$wpai = (array) ( Settings::get()['providers']['wpai'] ?? array() );
		if ( ! empty( $wpai['on'] ) ) {
			$defs = array(
				'wpai' => array(
					'label' => \TranslateRocket\Providers\WordPressAiProvider::title( (string) ( $wpai['connector'] ?? '' ) ),
					'model' => true,
					'nokey' => true,
					'help'  => __( 'Translates through WordPress, with the key saved in Settings → Connectors.', 'translate-rocket' ) . ' ' . WordPressKey::terms( (string) ( $wpai['connector'] ?? '' ) ) . ' ' . __( 'The key stays in WordPress: TranslateRocket never reads, copies or shows it.', 'translate-rocket' ),
				),
			) + $defs;
		}
		/**
		 * Extra providers for the AI Translation screen.
		 *
		 * @param array $extra id => array( label, help, model, models, signup, nokey ).
		 */
		$extra = apply_filters( 'trrocket_provider_defs', array() );
		if ( ! \TranslateRocket\Providers\ZaiProvider::offered() ) {
			unset( $defs['zai'] );
		}
		foreach ( (array) $extra as $id => $def ) {
			$id = sanitize_key( (string) $id );
			if ( '' !== $id && ! isset( $defs[ $id ] ) && is_array( $def ) && ! empty( $def['label'] ) ) {
				$defs[ $id ] = array_merge( array( 'model' => false, 'help' => '', 'signup' => '', 'nokey' => false ), $def );
			}
		}
		return $defs;
	}

	/**
	 * Save AI provider settings (keys, models, active provider).
	 */
	public function maybe_save_ai_settings(): void {
		if ( ! isset( $_POST['trrocket_ai_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_ai_nonce'] ) ), 'trrocket_save_ai' ) ) {
			return;
		}

		$settings = Settings::get();
		$ids      = array_keys( self::provider_defs() );

		$active                      = isset( $_POST['active_provider'] ) ? sanitize_text_field( wp_unslash( $_POST['active_provider'] ) ) : '';
		$settings['active_provider'] = in_array( $active, $ids, true ) ? $active : '';

		// Fallback chain: each provider can carry a priority number (1 = first).
		// Build an ordered list of the ones that have one; the Translator tries
		// them in this order and skips to the next when a provider is out of credit.
		$priorities = array();
		$posted_p   = ( isset( $_POST['providers'] ) && is_array( $_POST['providers'] ) ) ? wp_unslash( $_POST['providers'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( $ids as $pid ) {
			$prio = isset( $posted_p[ $pid ]['priority'] ) ? (int) $posted_p[ $pid ]['priority'] : 0;
			if ( $prio > 0 ) {
				$priorities[ $pid ] = $prio;
			}
		}
		asort( $priorities );
		$settings['provider_order'] = array_keys( $priorities );
		$settings['ai_daily_limit']  = isset( $_POST['ai_daily_limit'] ) ? max( 0, (int) $_POST['ai_daily_limit'] ) : 0;
		$settings['ai_batch']        = isset( $_POST['ai_batch'] ) && in_array( (int) $_POST['ai_batch'], array( 5, 10, 20, 50 ), true ) ? (int) $_POST['ai_batch'] : 0;
		$settings['ai_guidance']     = isset( $_POST['ai_guidance'] )
			? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['ai_guidance'] ) ), 0, \TranslateRocket\Providers\LlmProvider::GUIDANCE_MAX )
			: '';
		if ( isset( $_POST['address_form'] ) && is_array( $_POST['address_form'] ) ) {
			$prima = (array) ( $settings['address_form'] ?? array() );
			$forme = array();
			foreach ( array_map( 'sanitize_key', wp_unslash( $_POST['address_form'] ) ) as $code => $forma ) {
				$code = strtolower( sanitize_text_field( (string) $code ) );
				if ( in_array( $code, Languages::ADDRESS_FORMS, true ) && in_array( $forma, array( 'formal', 'informal' ), true ) ) {
					$forme[ $code ] = $forma;
				}
			}
			$settings['address_form'] = $forme;
			if ( $forme !== $prima ) {
				Settings::update( $settings ); // ensure_language_packs() reads the choice.
				\TranslateRocket\Cache::flush();
				if ( ! empty( $settings['translate_interface'] ) ) {
					$this->ensure_language_packs( array_keys( $forme, 'formal', true ) );
				}
			}
		}
		$settings['ai_reset_day']    = isset( $_POST['ai_reset_day'] ) ? max( 0, min( 31, (int) $_POST['ai_reset_day'] ) ) : 0;
		$settings['ai_block_bots']   = ! empty( $_POST['ai_block_bots'] );
		$riuso                       = isset( $_POST['reuse_mode'] ) ? sanitize_key( wp_unslash( $_POST['reuse_mode'] ) ) : 'all';
		$settings['reuse_mode']      = in_array( $riuso, array( 'all', 'no_browser', 'none' ), true ) ? $riuso : 'all';

		if ( ! empty( $_POST['trr_ai_reset'] ) ) {
			\TranslateRocket\AiUsage::reset_usage();
		}

		$posted = ( isset( $_POST['providers'] ) && is_array( $_POST['providers'] ) ) ? wp_unslash( $_POST['providers'] ) : array(); // phpcs:ignore
		foreach ( $ids as $pid ) {
			if ( empty( $settings['providers'][ $pid ] ) || ! is_array( $settings['providers'][ $pid ] ) ) {
				$settings['providers'][ $pid ] = array();
			}
			// 22/10/2026: «Use this engine» (only when the card was on the form, so other forms do not switch engines off).
			if ( ! empty( $posted[ $pid ]['use_shown'] ) ) {
				if ( empty( $posted[ $pid ]['use'] ) ) {
					$settings['providers'][ $pid ]['off'] = 1;
				} else {
					unset( $settings['providers'][ $pid ]['off'] );
				}
			}
			if ( 'wpai' === $pid ) {
				$settings['providers'][ $pid ] = WordPressKey::save( $settings['providers'][ $pid ], (array) ( $posted[ $pid ] ?? array() ) );
				continue; // No key of its own to save: it stays in WordPress.
			}
			if ( 'ownai' === $pid ) {
				$settings['providers'][ $pid ] = OwnServerCard::save( $settings['providers'][ $pid ], (array) ( $posted[ $pid ] ?? array() ) );
				continue;
			}
			if ( ! empty( self::provider_defs()[ $pid ]['nokey'] ) ) {
				continue; // A provider without a key (added by another plugin) has none to save.
			}
			$settings['providers'][ $pid ]['api_key'] = isset( $posted[ $pid ]['api_key'] ) ? sanitize_text_field( $posted[ $pid ]['api_key'] ) : '';
			if ( isset( $posted[ $pid ]['model'] ) ) {
				$settings['providers'][ $pid ]['model'] = sanitize_text_field( $posted[ $pid ]['model'] );
			}
			foreach ( (array) ( self::provider_defs()[ $pid ]['fields'] ?? array() ) as $fk => $fdef ) {
				if ( isset( $posted[ $pid ][ $fk ] ) ) {
					$v = sanitize_text_field( (string) $posted[ $pid ][ $fk ] );
					if ( 'select' === $fdef[0] && ! isset( $fdef[2][ $v ] ) ) {
						continue;
					}
					$settings['providers'][ $pid ][ $fk ] = $v;
				}
			}
			// 9/10/2026: Cloudflare token pasted, Account ID empty or wrong (an e-mail, a name): ask
			// Cloudflare which account the token belongs to, and fill it in.
			if ( 'cloudflare' === $pid && '' !== (string) $settings['providers'][ $pid ]['api_key']
				&& ! \TranslateRocket\Providers\CloudflareProvider::valid_account( (string) ( $settings['providers'][ $pid ]['account'] ?? '' ) ) ) {
				$trovato = \TranslateRocket\Providers\CloudflareProvider::find_account( (string) $settings['providers'][ $pid ]['api_key'] );
				if ( '' !== $trovato ) {
					$settings['providers'][ $pid ]['account'] = $trovato;
				}
			}
		}

		Settings::update( $settings );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'translate-rocket-ai',
					'ai_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * The "it did not work" box, when AI translation fails.
	 *
	 * It used to be a bare one-line WordPress notice with the raw provider
	 * message: easy to miss entirely, and it never said what to do next. This
	 * says what happened, why, and offers the way out that costs nothing.
	 *
	 * @param string $errore The provider's own message.
	 */
	public static function avviso_ai_fallita( string $errore ): void {
		$memoria = admin_url( 'admin.php?page=translate-rocket-memory' );
		$ai      = admin_url( 'admin.php?page=translate-rocket-ai' );
		?>
		<div class="notice notice-error" style="display:flex;gap:13px;align-items:flex-start;padding:14px 16px;border-left-width:4px">
			<span aria-hidden="true" style="font-size:22px;line-height:1.1">&#9888;&#65039;</span>
			<div>
				<p style="margin:0 0 6px;font-weight:600;font-size:14px">
					<?php esc_html_e( 'The AI translation could not run', 'translate-rocket' ); ?>
				</p>
				<?php if ( '' !== trim( $errore ) ) : ?>
					<p style="margin:0 0 9px;color:#50575e"><?php echo esc_html( self::shown_error( $errore ) ); ?></p>
					<?php if ( self::shown_error( $errore ) !== $errore ) : // 13/10/2026: the provider's own answer, for whoever helps ?>
						<details style="margin:0 0 9px"><summary style="cursor:pointer;color:#50575e"><?php esc_html_e( 'Technical details', 'translate-rocket' ); ?></summary><code style="display:block;white-space:pre-wrap;word-break:break-all;margin-top:6px"><?php echo esc_html( $errore ); ?></code></details>
					<?php endif; ?>
				<?php endif; ?>
				<p style="margin:0">
					<a href="<?php echo esc_url( $ai ); ?>"><?php esc_html_e( 'Check your provider and key', 'translate-rocket' ); ?></a>
					<span style="color:#c3c4c7"> &nbsp;&middot;&nbsp; </span>
					<a href="<?php echo esc_url( $memoria ); ?>"><?php esc_html_e( 'or translate in this browser, free and without a key', 'translate-rocket' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * The engine menu on the Translations screen: the acceptance box for a Labs engine that needs one,
	 * the per-page buttons following the choice, «This browser» handing over to the browser panel.
	 * Returned as a string for wp_add_inline_script().
	 */
	private static function engine_js(): string {
		return <<<'JS'
			(function(){
				var f=document.getElementById('trr-engine-form'),s=document.getElementById('trr-engine');if(!f||!s){return;}
				var W=window.TRRocketEngineAck||{},ack=document.getElementById('trr-engine-ack'),nob=document.getElementById('trr-engine-nobrowser');
				var one=document.getElementById('trr-ai-onepage');
				function sync(){
					var v=s.value;
					if(ack){var w=W[v];ack.hidden=!w;var cb=ack.querySelector('input');cb.required=!!w;if(w){ack.querySelector('.trr-engine-ack-lines').textContent=w.join(' ');}}
					if(nob){nob.hidden=true;}
					var ln=document.getElementById('trr-engine-labsnote'),N=window.TRRocketEngineNote||{};if(ln){ln.hidden=!N[v];ln.textContent=N[v]||'';ln.classList.toggle('is-unofficial',/labs:(edge|yandex)/.test(v));}
					var mm=document.getElementById('trr-engine-mm');if(mm){mm.hidden=('labs:mymemory'!==v);}
					// The per-page «AI» buttons follow the choice (the browser works on the whole language: they keep the priority order).
					if(one){var h=one.querySelector('input[name="engine"]');if(!h){h=document.createElement('input');h.type='hidden';h.name='engine';one.appendChild(h);}h.value=('browser'===v||W[v])?'':v;var auto=s.querySelector('option[value=""]'),no=!h.value&&(!auto||auto.disabled);document.querySelectorAll('button[form="trr-ai-onepage"]').forEach(function(x){x.disabled=no&&'browser'!==v;});}
				}
				s.addEventListener('change',sync);sync();
				// 1.8.56 (a user chose «This browser», pressed «Translate» on a row and the page went to her first AI key instead):
				// with «This browser» the row button opens that page's sentences, where the browser translates them. Nothing is sent to another engine.
				document.addEventListener('click',function(ev){var b=ev.target&&ev.target.closest?ev.target.closest('button[form="trr-ai-onepage"]'):null;if(!b||'browser'!==s.value){return;}var u=b.getAttribute('data-trr-editor');if(!u){return;}ev.preventDefault();window.location.href=u+'#trr-browser-engine';},true);
				// 14/10/2026: one menu. The list shows each engine with its tier on the left (FREE in green, FREE with a
				// daily limit in amber, a paid key in blue), the quality on the right and the limit under the name.
				var I=document.getElementById('trr-engine-info'),pk=document.getElementById('trr-epick'),pb=document.getElementById('trr-epick-btn'),pl=document.getElementById('trr-epick-list');
				function a(o,k){return o?(o.getAttribute('data-'+k)||''):'';}
				function el(tag,cls,txt){var e=document.createElement(tag);if(cls){e.className=cls;}if(txt){e.textContent=txt;}return e;}
				function badge(t){return el('span','trr-etier trr-etier-'+(t||'auto'),t?a(I,'t-'+t):'');}
				function riga(o,dove){
					var t=a(o,'tier');dove.appendChild(badge(t));
					var c=el('span','trr-ename');c.appendChild(el('strong','',a(o,'name')||o.textContent));
					var sub=o.disabled?a(o,'why'):a(o,'limit');if(sub){c.appendChild(el('small','',sub));}
					dove.appendChild(c);
					// 16/10/2026 (Federico: «is fair better than good? a bar indicator would be nice»): four bars, filled up to the level.
					if(a(o,'quality')){var lv={'fair':1,'good':2,'very-good':3,'excellent':4}[a(o,'qkey')]||0,q=el('span','trr-equal trr-equal-'+a(o,'qkey'),''),bb=el('span','trr-qbars','');bb.setAttribute('aria-hidden','true');for(var j=1;j<=4;j++){bb.appendChild(el('i',j<=lv?'on':'',''));}q.appendChild(bb);q.appendChild(document.createTextNode(a(o,'quality')));q.title=a(o,'quality')+' ('+lv+'/4)';dove.appendChild(q);}
					if(dove!==pb&&a(o,'setup')){var g=el('a','trr-egear','\u2699');g.href=a(o,'setup');g.title=a(I,'l-setup')||'';g.setAttribute('aria-label',g.title);g.addEventListener('click',function(ev){ev.stopPropagation();});dove.appendChild(g);}
				}
				function info(){
					if(!I){return;}var o=s.options[s.selectedIndex];I.textContent='';
					if(!o||!a(o,'tier')&&!a(o,'needs')){I.hidden=true;return;}
					// 21/10/2026 (Federico: «la formattazione la puoi rendere più leggibile, chiara e gradevole»): one tile per fact,
					// an icon and a small label above, the value larger and dark; the quality with its four bars.
					[['quality','quality','star-filled'],['limit','limit','clock'],['needs','needs','admin-network'],['where','where','desktop'],['goes','goes','migrate']].forEach(function(k){
						var v=a(o,k[1]);if(!v){return;}var r=el('span','trr-einfo-row trr-einfo-'+k[0]);
						var lab=el('span','trr-einfo-lab');lab.appendChild(el('span','dashicons dashicons-'+k[2]));lab.appendChild(document.createTextNode(a(I,'l-'+k[0])||''));r.appendChild(lab);
						var val=el('span','trr-einfo-val');
						if('quality'===k[0]){var lv={'fair':1,'good':2,'very-good':3,'excellent':4}[a(o,'qkey')]||0,bb=el('span','trr-qbars');bb.setAttribute('aria-hidden','true');for(var j=1;j<=4;j++){bb.appendChild(el('i',j<=lv?'on':''));}val.appendChild(bb);}
						val.appendChild(document.createTextNode(v));r.appendChild(val);I.appendChild(r);
					});
					I.className='trr-engine-info trr-engine-info-'+(a(o,'tier')||'auto');I.hidden=!I.firstChild;
					// 1.8.65 (3/12/2026, a Premium customer found the list confusing): in the Simple view only the quality shows,
					// the limit, needs, where and where-it-goes open with «Details».
					if(I.firstChild&&document.body.classList.contains('trr-simple')&&I.querySelector('.trr-einfo-row:not(.trr-einfo-quality)')){var mb=el('button','button-link trr-einfo-more');mb.type='button';mb.setAttribute('aria-expanded','false');mb.appendChild(document.createTextNode(a(I,'l-more')||'Details'));mb.addEventListener('click',function(){var on=I.classList.toggle('is-open');mb.setAttribute('aria-expanded',on?'true':'false');});I.appendChild(mb);}
				}
				function pannello(){
					var bx=document.getElementById('trr-browser-engine'),bg=document.getElementById('trr-browser-go');
					if(bx){bx.style.display=('browser'===s.value)?'':'none';}
					if(bg){bg.style.display='none';}
				}
				function bottone(){if(!pb){return;}pb.textContent='';var o=s.options[s.selectedIndex];if(o){riga(o,pb);}pb.appendChild(el('span','trr-epick-caret','\u25BE'));}
				function chiudi(f){if(!pl||pl.hidden){return;}pl.hidden=true;pb.setAttribute('aria-expanded','false');if(f){pb.focus();}}
				function scegli(v){if(s.value!==v){s.value=v;s.dispatchEvent(new Event('change',{bubbles:true}));}chiudi(true);}
				function apri(){
					pl.textContent='';var gr='';
					Array.prototype.forEach.call(s.options,function(o,i){
						var g=o.parentNode&&'OPTGROUP'===o.parentNode.tagName?o.parentNode.label:'';
						if(g!==gr){gr=g;if(g){pl.appendChild(el('span','trr-epick-group trr-epick-group-'+a(o,'tier'),g));}}
						var it=el('span','trr-epick-item'+(o.disabled?' is-off':'')+(i===s.selectedIndex?' is-on':''));
						it.id='trr-epick-o'+i;it.setAttribute('role','option');it.setAttribute('aria-selected',i===s.selectedIndex?'true':'false');if(o.disabled){it.setAttribute('aria-disabled','true');}
						it.setAttribute('data-v',o.value);riga(o,it);
						it.addEventListener('click',function(){if(!o.disabled){scegli(o.value);}});
						pl.appendChild(it);
					});
					pl.hidden=false;pb.setAttribute('aria-expanded','true');pl.focus();
					var on=pl.querySelector('.is-on');if(on){pl.setAttribute('aria-activedescendant',on.id);on.scrollIntoView({block:'nearest'});}
				}
				function muovi(d){
					var tutti=Array.prototype.slice.call(pl.querySelectorAll('.trr-epick-item:not(.is-off)'));if(!tutti.length){return;}
					var cur=pl.querySelector('.is-focus')||pl.querySelector('.is-on'),i=tutti.indexOf(cur);i=Math.max(0,Math.min(tutti.length-1,(i<0?0:i+d)));
					tutti.forEach(function(x){x.classList.remove('is-focus');});tutti[i].classList.add('is-focus');pl.setAttribute('aria-activedescendant',tutti[i].id);tutti[i].scrollIntoView({block:'nearest'});
				}
				if(pk&&pb&&pl){
					s.classList.add('is-replaced');pk.hidden=false;bottone();
					pb.addEventListener('click',function(){if(pl.hidden){apri();}else{chiudi(true);}});
					pb.addEventListener('keydown',function(e){if('ArrowDown'===e.key||'ArrowUp'===e.key){e.preventDefault();apri();}});
					pl.addEventListener('keydown',function(e){
						if('ArrowDown'===e.key){e.preventDefault();muovi(1);}else if('ArrowUp'===e.key){e.preventDefault();muovi(-1);}
						else if('Enter'===e.key||' '===e.key){e.preventDefault();var x=pl.querySelector('.is-focus');if(x){scegli(x.getAttribute('data-v'));}else{chiudi(true);}}
						else if('Escape'===e.key||'Tab'===e.key){chiudi('Escape'===e.key);}
					});
					document.addEventListener('click',function(e){if(!pk.contains(e.target)){chiudi(false);}});
				}
				s.addEventListener('change',function(){bottone();info();pannello();});info();pannello();
				// browser-engine.js shows its panel after it has asked the browser: hide it again when another engine is chosen.
				window.setTimeout(pannello,0);window.addEventListener('load',pannello);
				// MyMemory's e-mail: the site's address in one click; Enter in the box must not start translating everything.
				var mmb=document.getElementById('trr-engine-mm-site'),mme=document.getElementById('trr-engine-mm-email');
				if(mmb&&mme){mmb.addEventListener('click',function(){mme.value=mmb.getAttribute('data-email')||'';mme.focus();});}
				// 13/10/2026 (Federico: «how is the e-mail saved? there is no send button»): «Save» saves it at once.
				var mms=document.getElementById('trr-engine-mm-save'),mmt=document.getElementById('trr-engine-mm-state');
				// 14/10/2026 (found by the full run, on a slow bench): the answer of an earlier save arrived after a newer
				// action and wrote «Saved» over «not a valid address». Each action has a number; only the last one speaks.
				var mmSeq=0;
				function salvaMm(){
					if(!mme||!mmt||!window.fetch){return;}
					var mio=++mmSeq,v=mme.value.trim();
					if(v&&!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)){mmt.textContent=mmt.getAttribute('data-bad');return;}
					var d=new FormData();d.append('action','trrocket_mm_email');d.append('email',v);d.append('trrocket_auto_nonce',(f.querySelector('[name="trrocket_auto_nonce"]')||{}).value||'');
					mmt.textContent='…';
					fetch(window.ajaxurl,{method:'POST',body:d,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
						if(mio!==mmSeq){return;}
						mmt.textContent=(j&&j.success)?mmt.getAttribute(j.data&&j.data.email?'data-on':'data-off'):mmt.getAttribute('data-err');
						if(j&&j.success&&mme.value.trim()===v){mme.value=j.data.email||'';}
					}).catch(function(){if(mio===mmSeq){mmt.textContent=mmt.getAttribute('data-err');}});
				}
				if(mms){mms.addEventListener('click',salvaMm);}
				if(mme){mme.addEventListener('keydown',function(e){if('Enter'===e.key){e.preventDefault();salvaMm();}});}
				// 13/10/2026: «Translate all missing» in short steps (about 25 s each) with a bar, so no request meets
				// the 100 s of Cloudflare or of the host. Without fetch, the form posts as before.
				var T=window.TRRocketStep||{};
				// 7/11/2026: one id per tab (kept across reloads of the same tab), so the server tells the runs apart.
				function trrTab(){try{var v=sessionStorage.getItem('trrTab');if(!v){v=Math.random().toString(36).slice(2,14);sessionStorage.setItem('trrTab',v);}return v;}catch(e){return window.trrTabId||(window.trrTabId=Math.random().toString(36).slice(2,14));}}
				window.trrTab=trrTab;
				function passi(pagina){
					var go=document.getElementById('trr-engine-go'),box=document.getElementById('trr-step');
					if(!box){box=document.createElement('div');box.id='trr-step';box.className='trr-step';box.setAttribute('role','status');box.innerHTML='<span class="trr-prog-bar"><span class="trr-prog-fill" style="width:0"></span></span> <span class="trr-step-txt"></span>';f.parentNode.insertBefore(box,f.nextSibling);}
					var fill=box.querySelector('.trr-prog-fill'),txt=box.querySelector('.trr-step-txt'),fatte=0,giri=0,tenute=0,riprove=0,rinnovo=0;
					box.hidden=false;box.classList.remove('is-error');if(go){go.disabled=true;}
					function scrivi(left){txt.textContent=(left>=0?(T.busy||'').replace('%1$s',fatte).replace('%2$s',left):(T.busyPage||'').replace('%s',fatte));if(left>=0){fill.style.width=Math.max(3,Math.round(100*fatte/Math.max(1,fatte+left)))+'%';}}
					function ferma(msg){box.classList.add('is-error');txt.textContent=msg;if(go){go.disabled=false;}
							// 16/10/2026 (Federico: «it stopped with the message but the hourglass stays: a bug»): the page is not reloaded
							// on a stop, so the ⏳ drawn at load would stay on; nothing is being translated any more.
							document.querySelectorAll('.trr-busy').forEach(function(b){b.hidden=true;});document.querySelectorAll('.is-busy').forEach(function(b){b.classList.remove('is-busy');});}
					function giro(){
						var d=new FormData(f);d.append('action','trrocket_translate_step');d.append('done',fatte);d.append('kept',tenute);d.append('tab',trrTab());
						// 15/10/2026: the «AI» button of one page goes the same way, in short steps (it was one request: 504).
						if(pagina){d.set('loc',pagina.loc);d.set('engine',pagina.engine);d.delete('engine_main');}
						fetch(window.ajaxurl,{method:'POST',body:d,credentials:'same-origin'}).then(function(r){
							// 17/12/2026 (uhpedrive.com: «HTTP 403» after a day with the page open): the page's security code has
							// expired; a new one is asked once (OneClick::ajax_fresh_nonces) and the step is sent again.
							if(r.status===403&&!rinnovo){rinnovo=1;var q=new FormData();q.append('action','trrocket_fresh_nonces');return fetch(window.ajaxurl,{method:'POST',body:q,credentials:'same-origin'}).then(function(a){return a.ok?a.json():null;}).then(function(n){var h=f.querySelector('input[name="trrocket_auto_nonce"]');if(!n||!n.success||!h){throw new Error('HTTP 403');}h.value=n.data.stepNonce;return 'trr-again';});}
							if(!r.ok){throw new Error('HTTP '+r.status);}return r.json();
						}).then(function(j){
							if('trr-again'===j){giro();return;}
							if(!j||!j.success){throw new Error((j&&j.data&&j.data.error)||'?');}
							var x=j.data;if(x.already||x.stopped){ferma(x.already||x.stopped);return;}riprove=0;rinnovo=0;fatte=x.total;tenute=x.kept||0;giri++;scrivi(x.left);if(x.wait&&giri<2000){txt.textContent=x.waitmsg||T.wait||txt.textContent;setTimeout(giro,x.wait*1000);return;}
							// 1.8.51 (19/11/2026, Matjaž: «why does the translate all stop… until i refresh»): a step that translated
							// something and then met a broken engine reloaded the page as if all were done, without a word.
							// When sentences are left and nothing more is coming, the reason stays on the screen.
							if(x.error&&(!x.count||(!x.more&&x.left>0))){ferma(x.error);return;}
							if(x.more&&x.count>0&&giri<400){giro();return;}
								// 16/10/2026: the engine left sentences behind (often not in the site's language): say so, with
								// the way to them, instead of reloading as if all were done.
								if(x.stuck){box.classList.add('is-warn');txt.textContent=(T.stuck||'').replace('%1$s',fatte).replace('%2$s',x.left)+' ';var lk=document.createElement('a');lk.href=x.stuck;lk.textContent=T.stuckLink||'';txt.appendChild(lk);if(go){go.disabled=false;}document.querySelectorAll('.trr-busy').forEach(function(b){b.hidden=true;});return;}
							fill.style.width='100%';location.reload();
						}).catch(function(err){var m=err&&err.message?err.message:'?';if(riprove<5&&(/^HTTP 5\d\d/.test(m)||/fetch|network|Load failed|JSON|Unexpected token|Unexpected end/i.test(m))){riprove++;var s=10*riprove;txt.textContent=(T.retry||'').replace('%1$s',m).replace('%2$s',s);setTimeout(giro,s*1000);return;}ferma((T.lost||'').replace('%s',m));});
					}
					scrivi(-1);giro();
				}
				if(one){one.addEventListener('submit',function(e){
					if(!(window.fetch&&window.FormData&&window.ajaxurl&&T.busy)||!e.submitter||!e.submitter.value){return;}
					e.preventDefault();var h=one.querySelector('input[name="engine"]');
					document.querySelectorAll('button[form="trr-ai-onepage"]').forEach(function(x){x.disabled=true;});
					f.scrollIntoView({behavior:'smooth',block:'start'});
					passi({loc:e.submitter.value,engine:h?h.value:''});
				});}
				f.addEventListener('submit',function(e){
					if('browser'!==s.value){
						if(window.fetch&&window.FormData&&window.ajaxurl&&T.busy){e.preventDefault();passi();}
						return;
					}
					e.preventDefault();
					var go=document.getElementById('trr-browser-go'),box=document.getElementById('trr-browser-engine');
					if(go&&box&&box.offsetParent!==null&&!go.disabled&&!box.querySelector('#trr-browser-fallback:not([hidden])')){box.scrollIntoView({behavior:'smooth',block:'center'});go.click();}
					else if(nob){nob.hidden=false;}
				});
				// 20/10/2026 (a user on Firefox with a Groq key left after 4 minutes: «It literally did nothing»): the Simple
				// view says «press Translate next to a language», and that button only opened this screen — the translation
				// itself needed a second button. Arriving from it (?trr_go=1) the translation starts by itself with the engine
				// in the menu; when that engine first asks to accept its conditions, the box is shown and the user ticks it.
				try{
					var qs=new URLSearchParams(location.search);
					if('1'===qs.get('trr_go')){
						qs.delete('trr_go');history.replaceState(null,'',location.pathname+(qs.toString()?'?'+qs.toString():'')+location.hash);
						var g0=document.getElementById('trr-engine-go');
						if(g0&&!g0.disabled){
							f.scrollIntoView({behavior:'smooth',block:'start'});
							var cb=ack&&!ack.hidden?ack.querySelector('input'):null;
							if(cb&&!cb.checked){cb.focus();}
							else{setTimeout(function(){if(f.requestSubmit){f.requestSubmit(g0);}else{g0.click();}},400);}
						}
					}
				}catch(e){}
			})();
JS;
	}

	/**
	 * The engines offered on the Translations screen (10/10/2026, Federico: «let people choose which
	 * one translates; with Labs, every engine»). Every engine is listed, the ones not usable here too,
	 * greyed out with the reason: an AI without its key, a Labs engine without Labs.
	 *
	 * @return array<int,array{value:string,label:string,group:string,ok:bool,why:string,provider:string,labs:string,switch_on:bool,warning:array}>
	 */
	public static function engine_choices(): array {
		$defs  = self::provider_defs();
		$catena = Registry::ordered();
		$out   = array(
			array(
				'value'     => '',
				'label'     => __( 'Automatic: your priority order', 'translate-rocket' ),
				'group'     => '',
				'ok'        => ! empty( $catena ),
				'why'       => empty( $catena ) ? __( 'no AI key yet', 'translate-rocket' ) : '',
				'provider'  => '',
				'labs'      => '',
				'switch_on' => false,
				'warning'   => array(),
			),
		);
		// Labs' server engines: their id on the Automatic page => their provider id.
		$labs_ids = array(
			'mymemory' => 'mymemory',
			'edge'     => 'edge-unofficial',
			'ovh'      => 'ovh-ai', // 5/11/2026: OVHcloud AI Endpoints without a key (Labs 0.9.14)
			'yandex'   => 'yandex-unofficial',
		);
		// 11/10/2026 (Federico: «choose the engine, an official endpoint or not, and warn when it is from Labs»).
		$ufficiale = array(
			'mymemory' => true,
			'edge'     => false,
			'ovh'      => false, // documented, but no terms for the keyless access: treated as unofficial (Federico, 5/11/2026)
			'yandex'   => false,
		);
		$per_id = array();
		foreach ( Registry::all() as $p ) {
			$per_id[ $p->id() ] = $p;
		}
		foreach ( $defs as $id => $def ) {
			if ( in_array( $id, $labs_ids, true ) ) {
				continue;
			}
			$p     = $per_id[ $id ] ?? null;
			$resto = ( $p && $p->is_configured() ) ? \TranslateRocket\Providers\FreeUsage::left_note( (string) $id ) : '';
			$out[] = array(
				'value'     => (string) $id,
				'label'     => (string) ( $def['label'] ?? $id ) . ( '' !== $resto ? ' — ' . $resto : '' ),
				'group'     => 'ai',
				'ok'        => $p && $p->is_configured(),
				'why'       => ( $p && $p->is_configured() ) ? '' : ( 'ownai' === $id ? __( 'not set up yet', 'translate-rocket' ) : __( 'no key yet', 'translate-rocket' ) ),
				'provider'  => (string) $id,
				'labs'      => '',
				'switch_on' => false,
				'warning'   => array(),
			);
		}
		$righe   = AutoPage::labs_engines();
		$accende = has_action( 'trrocket_engine_switch_on' );
		$nomi    = array(
			'edge'     => 'Microsoft Edge Translator',
			'mymemory' => 'MyMemory',
			'ovh'      => 'OVHcloud AI (Europe)',
			'yandex'   => 'Yandex Translate',
		);
		foreach ( $labs_ids as $lid => $pid ) {
			$riga = null;
			foreach ( (array) $righe as $r ) {
				if ( ( $r['id'] ?? '' ) === $lid ) {
					$riga = $r;
				}
			}
			// Our own words, in the admin's language (Labs' labels came in English), and said plainly.
			$label = $ufficiale[ $lid ]
				/* translators: %s: name of a free translation service, e.g. MyMemory */
				? sprintf( __( '%s — official service, free daily limit', 'translate-rocket' ), $nomi[ $lid ] )
				/* translators: %s: name of a translator, e.g. Microsoft Edge Translator */
				: sprintf( __( '%s — unofficial endpoint', 'translate-rocket' ), $nomi[ $lid ] );
			if ( null === $righe ) {
				$ok  = false;
				$why = __( 'needs TranslateRocket Labs', 'translate-rocket' );
			} elseif ( ! empty( $riga['on'] ) ) {
				$ok  = isset( $per_id[ $pid ] ) && $per_id[ $pid ]->is_configured();
				$why = $ok ? '' : __( 'not available on this server', 'translate-rocket' );
			} elseif ( $accende && $riga ) {
				$ok  = true;
				$why = __( 'switched on when you use it', 'translate-rocket' );
			} else {
				$ok  = false;
				$why = __( 'off: switch it on in Automatic translation', 'translate-rocket' );
			}
			/**
			 * What is left today of a Labs engine (characters of MyMemory, a pause of Edge or Yandex), said by Labs.
			 *
			 * @param string $note        Words for the menu, '' = nothing.
			 * @param string $provider_id The engine's provider id.
			 */
			$resto = $ok ? (string) apply_filters( 'trrocket_engine_left', '', $pid ) : '';
			$out[] = array(
				'value'     => 'labs:' . $lid,
				'label'     => $label . ( '' !== $resto ? ' — ' . $resto : '' ),
				'group'     => $ufficiale[ $lid ] ? 'labs-ok' : 'labs-no',
				'ok'        => $ok,
				'why'       => $why,
				'provider'  => $pid,
				'labs'      => $lid,
				'switch_on' => $ok && $riga && empty( $riga['on'] ),
				'warning'   => ( $ok && $riga && empty( $riga['on'] ) && empty( $riga['acked'] ) ) ? array_map( 'strval', (array) ( $riga['warning'] ?? array() ) ) : array(),
			);
		}
		// 14/10/2026 (Federico: «one menu, the browser in it as the default, free and unlimited on the left in green,
		// the limits said with full details, and the quality»): every engine with its tier and what it means.
		$out[] = array(
			'value'     => 'browser',
			'label'     => __( 'This browser (Chrome or Edge on a computer)', 'translate-rocket' ),
			'group'     => 'free',
			'ok'        => true,
			'why'       => '',
			'provider'  => '',
			'labs'      => '',
			'switch_on' => false,
			'warning'   => array(),
		);
		$q    = array(
			'fair'      => __( 'Fair', 'translate-rocket' ),
			'good'      => __( 'Good', 'translate-rocket' ),
			'very-good' => __( 'Very good', 'translate-rocket' ),
			'excellent' => __( 'Excellent', 'translate-rocket' ),
		);
		$srv  = __( 'On your server, in the background', 'translate-rocket' );
		$meta = array(
			''              => array( '', '', __( 'Each provider\'s own limit', 'translate-rocket' ), __( 'At least one AI key on AI Translation', 'translate-rocket' ), $srv, __( 'The providers in your priority order', 'translate-rocket' ) ),
			'browser'       => array( 'free', 'good', __( 'No limit', 'translate-rocket' ), __( 'Nothing: Chrome or Edge on a computer (the first time it downloads its language model)', 'translate-rocket' ), __( 'In this browser, while this page is open', 'translate-rocket' ), __( 'Nowhere: the text stays on this computer', 'translate-rocket' ) ),
			'labs:edge'     => array( 'free', 'good', __( 'No fixed daily limit', 'translate-rocket' ), __( 'TranslateRocket Labs (free); you accept its conditions once', 'translate-rocket' ), $srv, __( 'Microsoft, through an unofficial endpoint', 'translate-rocket' ) ),
			'labs:ovh'      => array( 'free', 'good', __( 'About 2 requests a minute for each of its models, no daily limit', 'translate-rocket' ), __( 'TranslateRocket Labs (free); you accept its conditions once', 'translate-rocket' ), $srv, __( 'OVHcloud (EU): AI models, without a key; texts are not stored', 'translate-rocket' ) ),
			'labs:yandex'   => array( 'free', 'fair', __( 'No fixed daily limit', 'translate-rocket' ), __( 'TranslateRocket Labs (free); you accept its conditions once', 'translate-rocket' ), $srv, __( 'Yandex (Russia), through an unofficial endpoint', 'translate-rocket' ) ),
			'groq'          => array( 'limit', 'very-good', __( 'About 1,000 requests a day', 'translate-rocket' ), __( 'A free Groq key: 2 minutes, no card', 'translate-rocket' ), $srv, __( 'Groq (USA)', 'translate-rocket' ) ),
			'cloudflare'    => array( 'limit', 'good', __( '10,000 neurons a day (a few thousand sentences)', 'translate-rocket' ), __( 'A free Cloudflare account and its API token', 'translate-rocket' ), $srv, __( 'Cloudflare', 'translate-rocket' ) ),
			'openrouter'    => array( 'limit', 'very-good', __( '50 requests a day with the free models (1,000 after a one-off $10 of credit)', 'translate-rocket' ), __( 'A free OpenRouter key', 'translate-rocket' ), $srv, __( 'OpenRouter and the provider of the model', 'translate-rocket' ) ),
			'microsoft'     => array( 'limit', 'very-good', '', __( 'A free Azure account and the key of its Translator', 'translate-rocket' ), $srv, __( 'Microsoft (Azure)', 'translate-rocket' ) ),
			'zai'           => array( 'limit', '', '', __( 'A Z.ai key', 'translate-rocket' ), $srv, __( 'Z.ai (Singapore)', 'translate-rocket' ) ),
			'ownai'         => array( 'free', '', '', __( 'An AI program such as Ollama or LM Studio, on a computer your website can reach', 'translate-rocket' ), $srv, __( 'Your own computer', 'translate-rocket' ) ),
			'labs:mymemory' => array( 'limit', 'fair', __( 'About 5,000 characters a day, 50,000 with an e-mail address', 'translate-rocket' ), __( 'TranslateRocket Labs (free)', 'translate-rocket' ), $srv, __( 'MyMemory / Translated (it may keep it in its public translation memory)', 'translate-rocket' ) ),
			'deepl'         => array( 'paid', 'excellent', __( 'Free plan with a monthly character allowance, then paid', 'translate-rocket' ), __( 'A DeepL key', 'translate-rocket' ), $srv, __( 'DeepL (EU)', 'translate-rocket' ) ),
			'openai'        => array( 'paid', 'excellent', __( 'Paid per use', 'translate-rocket' ), __( 'An OpenAI key with credit', 'translate-rocket' ), $srv, __( 'OpenAI', 'translate-rocket' ) ),
			'anthropic'     => array( 'paid', 'excellent', __( 'Paid per use', 'translate-rocket' ), __( 'An Anthropic key with credit', 'translate-rocket' ), $srv, __( 'Anthropic', 'translate-rocket' ) ),
			'deepseek'      => array( 'paid', 'very-good', __( 'Paid per use', 'translate-rocket' ), __( 'A DeepSeek key with credit', 'translate-rocket' ), $srv, __( 'DeepSeek (China)', 'translate-rocket' ) ),
			'qwen'          => array( 'paid', 'very-good', __( 'Paid per use', 'translate-rocket' ), __( 'An Alibaba Cloud Model Studio key', 'translate-rocket' ), $srv, __( 'Alibaba Cloud, in the region of your key (Singapore, United States or China)', 'translate-rocket' ) ),
			'trrserver'     => array( 'paid', '', __( 'What your agency set for this site', 'translate-rocket' ), __( 'A connection code from your agency', 'translate-rocket' ), $srv, __( 'The WordPress site of your agency, and the engines it uses', 'translate-rocket' ) ),
			'gemini'        => array( 'paid', 'excellent', __( 'Free tier with limits (not for sites aimed at the EU, Switzerland or the UK), then paid per use', 'translate-rocket' ), __( 'A Gemini key', 'translate-rocket' ), $srv, __( 'Google', 'translate-rocket' ) ),
			'google'        => array( 'paid', 'very-good', __( 'About 500,000 characters a month free, then paid per use', 'translate-rocket' ), __( 'A Google Cloud key', 'translate-rocket' ), $srv, __( 'Google Cloud', 'translate-rocket' ) ),
		);
		$meta['wpai'] = array( 'paid', \TranslateRocket\Providers\WordPressAiProvider::quality(), __( 'Paid per use', 'translate-rocket' ), __( 'A key saved in WordPress, in Settings → Connectors', 'translate-rocket' ), $srv, \TranslateRocket\Providers\WordPressAiProvider::name( (string) ( Settings::get()['providers']['wpai']['connector'] ?? '' ) ) );
		$ordine = array( 'free' => 1, 'limit' => 2, 'paid' => 3 );
		foreach ( $out as $k => $c ) {
			$m = $meta[ $c['value'] ] ?? array( 'paid', '', __( 'Paid per use', 'translate-rocket' ), __( 'A key', 'translate-rocket' ), $srv, '' );
			$out[ $k ]['labsg']   = in_array( $c['group'], array( 'labs-ok', 'labs-no' ), true ) ? $c['group'] : '';
			$costo = EngineCost::of( (string) $c['value'], (array) ( self::provider_defs()[ $c['provider'] ] ?? array() ) );
			$out[ $k ]['group']   = '' === $c['value'] ? '' : $costo['tier'];
			$out[ $k ]['quality'] = '' !== $m[1] ? $q[ $m[1] ] : '';
			$out[ $k ]['qkey']    = $m[1];
			$out[ $k ]['limit']   = '' === $c['value'] ? $m[2] : $costo['line'];
			$out[ $k ]['needs']   = $m[3];
			$out[ $k ]['where']   = $m[4];
			$out[ $k ]['goes']    = $m[5];
		}
		// Automatic first, then free and unlimited, free with a daily limit, paid; the ready ones first in each.
		$pos = array_flip( array_keys( $meta ) );
		usort(
			$out,
			static function ( $a, $b ) use ( $ordine, $pos ) {
				$ga = '' === $a['value'] ? 0 : ( $ordine[ $a['group'] ] ?? 4 );
				$gb = '' === $b['value'] ? 0 : ( $ordine[ $b['group'] ] ?? 4 );
				if ( $ga !== $gb ) {
					return $ga <=> $gb;
				}
				return ( $pos[ $a['value'] ] ?? 99 ) <=> ( $pos[ $b['value'] ] ?? 99 );
			}
		);
		return $out;
	}

	/**
	 * 7/11/2026: translation quality of an engine — array( key, word, level 1-4 ), or array() if unknown.
	 * Same scale as the engine menu of the Translations screen (keep the two in step).
	 *
	 * @param string $id Provider id (or 'browser', 'labs:<id>').
	 */
	private static function engine_quality( string $id ): array {
		$map = array(
			'browser'       => 'good',
			'labs:edge'     => 'good',
			'labs:ovh'      => 'good',
			'labs:yandex'   => 'fair',
			'labs:mymemory' => 'fair',
			'mymemory-free' => 'fair',
			'groq'          => 'very-good',
			'cloudflare'    => 'good',
			'microsoft'     => 'very-good',
			'openrouter'    => 'very-good',
			'deepl'         => 'excellent',
			'openai'        => 'excellent',
			'anthropic'     => 'excellent',
			'deepseek'      => 'very-good',
			'qwen'          => 'very-good',
			'gemini'        => 'excellent',
			'google'        => 'very-good',
			'wpai'          => \TranslateRocket\Providers\WordPressAiProvider::quality(),
		);
		if ( empty( $map[ $id ] ) ) {
			return array();
		}
		$words = array(
			'fair'      => array( __( 'Fair', 'translate-rocket' ), 1 ),
			'good'      => array( __( 'Good', 'translate-rocket' ), 2 ),
			'very-good' => array( __( 'Very good', 'translate-rocket' ), 3 ),
			'excellent' => array( __( 'Excellent', 'translate-rocket' ), 4 ),
		);
		$k = $map[ $id ];
		return array( $k, $words[ $k ][0], $words[ $k ][1] );
	}

	/**
	 * The provider id for the engine chosen on the Translations screen: '' = the priority order,
	 * null = not ready (no key, or a Labs engine whose conditions were not accepted).
	 *
	 * @param string $motore The menu value.
	 * @param bool   $ack    The conditions box was ticked.
	 */
	private static function solo_engine( string $motore, bool $ack ): ?string {
		if ( '' === $motore || 'browser' === $motore ) {
			return '';
		}
		// 5/11/2026: the one-click translation's last engine, built in (official, free, no key).
		if ( \TranslateRocket\Providers\MyMemoryProvider::ID === $motore ) {
			return $motore;
		}
		// MyMemory's e-mail, written in its box under the menu (13/10/2026): kept in Labs' own setting.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- both callers checked the nonce.
		if ( 'labs:mymemory' === $motore && isset( $_POST['engine_mm_email'] ) && is_callable( array( '\TranslateRocketLabs\Labs', 'save' ) ) ) {
			\TranslateRocketLabs\Labs::save( array( 'mymemory_email' => sanitize_email( wp_unslash( (string) $_POST['engine_mm_email'] ) ) ) );
		}
		foreach ( self::engine_choices() as $c ) {
			if ( $c['value'] !== $motore ) {
				continue;
			}
			if ( ! empty( $c['switch_on'] ) ) {
				// A Labs engine still off: switched on here, the owner chose it by name.
				if ( ! empty( $c['warning'] ) && ! $ack ) {
					return null;
				}
				do_action( 'trrocket_engine_switch_on', (string) $c['labs'] );
			}
			return (string) $c['provider'];
		}
		return null;
	}

	/**
	 * One short step of «Translate all missing» (13/10/2026, ticket from a server behind Cloudflare in China:
	 * one request of 115 s ended in a 524). Each step stops starting new batches after about 25 s, saves, and
	 * says whether there is more: the page calls it again and moves a bar. The notice is kept up to date as
	 * the steps go, so a closed tab still shows what was done.
	 */
	public function ajax_translate_step(): void {
		check_ajax_referer( 'trrocket_auto_translate', 'trrocket_auto_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => __( 'You are not allowed to do this.', 'translate-rocket' ) ), 403 );
		}
		$lang = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		if ( ! in_array( $lang, (array) Settings::get()['target_languages'], true ) ) {
			wp_send_json_error( array( 'error' => __( 'You are not allowed to do this.', 'translate-rocket' ) ) );
		}
		$loc    = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';
		$motore = isset( $_POST['engine'] ) ? sanitize_text_field( wp_unslash( $_POST['engine'] ) ) : '';
		$prima  = isset( $_POST['done'] ) ? max( 0, (int) $_POST['done'] ) : 0;
		// 7/11/2026 (Federico: «se rifaccio start cosa fa?»): one run at a time from the screens. A new run while another
		// tab is translating is not started; a run started before «Stop» ends here, in whatever tab it is.
		$tab   = \TranslateRocket\RunGuard::tab_from_request();
		$altra = '' !== $tab && 0 === $prima && ! isset( \TranslateRocket\RunGuard::runs()[ $tab ] ) ? \TranslateRocket\RunGuard::other( $tab ) : null;
		if ( null !== $altra ) {
			wp_send_json_success( array( 'already' => self::already_msg( $altra ), 'count' => 0, 'total' => 0, 'more' => false ) );
		}
		if ( '' !== $tab && ! \TranslateRocket\RunGuard::beat( $tab, '' !== $loc ? 'page' : 'server', $lang, 0 === $prima ) ) {
			wp_send_json_success( array( 'stopped' => __( 'Stopped. What was translated is saved: press the button again to go on.', 'translate-rocket' ), 'count' => 0, 'total' => $prima, 'more' => false ) );
		}
		if ( ! empty( $_POST['engine_main'] ) && 0 === $prima ) {
			update_user_meta( get_current_user_id(), 'trrocket_strings_engine', $motore );
		}
		$solo = self::solo_engine( $motore, ! empty( $_POST['engine_ack'] ) );
		if ( null === $solo ) {
			$r = array(
				'ok'    => false,
				'count' => 0,
				'error' => __( 'The engine you chose is not ready: check it on the AI Translation screen, or choose another one.', 'translate-rocket' ),
				'more'  => false,
			);
		} else {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			$r = Translator::translate_missing( $lang, $loc, 0, false, $solo, microtime( true ) + 25 );
			if ( ! empty( $r['shrunk'] ) ) {
				$r['more'] = true; // 26/11/2026 (ticket #39): the run goes on — hourglass, heartbeat and caches as for any step
			}
			// 2/11/2026: one page shows at once; the whole site, step after step, empties the site's caches at most every
			// ten minutes and at once on its last step (Cache::bulk_step()).
			if ( '' !== $loc ) {
				\TranslateRocket\Cache::flush_later(); // once at the end of the request (the step booked it already)
			} elseif ( ! empty( $r['more'] ) ) {
				\TranslateRocket\Cache::bulk_step();
			} else {
				\TranslateRocket\Cache::bulk_done();
			}
		}
		$totale = $prima + (int) $r['count'];
		$tenute = ( isset( $_POST['kept'] ) ? max( 0, (int) $_POST['kept'] ) : 0 ) + (int) ( $r['kept'] ?? 0 );
		$resta  = '' === $loc ? Strings::untranslated_count( $lang ) : -1;
		if ( empty( $r['more'] ) ) {
			\TranslateRocket\RunGuard::done( $tab );
			// 16/10/2026 (Federico: «it stopped and the hourglass stayed»): the work is over, the hourglass goes off now
			// (it reads «the count moved in the last minutes», which stayed true after the last step).
			$mosse = (array) get_option( 'trrocket_auto_moved', array() );
			if ( isset( $mosse[ $lang ] ) && is_array( $mosse[ $lang ] ) ) {
				$mosse[ $lang ][1] = 0;
				update_option( 'trrocket_auto_moved', $mosse, false );
			}
			delete_transient( 'trrocket_auto_live' );
		}
		// The notice after the last step: the total, or the error when nothing at all was translated.
		set_transient(
			'trrocket_ai_notice_' . get_current_user_id(),
			array(
				'ok'    => $totale > 0 || $tenute > 0 || ( ! empty( $r['ok'] ) && '' === (string) $r['error'] ),
				'count' => $totale,
				'kept'  => $tenute,
				'error' => (string) $r['error'],
			),
			300
		);
		// 25/10/2026 (sito di prova su Cloudways, Groq gratuito: «Translate all 698 missing» fermo a 58 % senza una parola):
		// Groq's free tier allows 8,000 tokens a minute and answered «try again in 1.1 s»; the engine was set to rest and
		// the step ended as if the work were done. A short rest is waited out here, with a sentence that says so.
		$pausa = ! empty( $r['resting_until'] ) ? (int) $r['resting_until'] - time() : 0;
		$pausa = ( $pausa > 0 && $pausa <= 180 && 0 !== $resta ) ? max( 3, $pausa + 1 ) : 0;
		// 26/11/2026 (ticket #39): a step spent on one request that timed out, now asked again in halves — nothing translated
		// in it, nothing broken. Before, «nothing translated» stopped the run with the timeout as an error; now the next
		// step starts at once, with a sentence that says why the bar waited.
		$ridotto = empty( $pausa ) && ! empty( $r['shrunk'] ) && 0 !== $resta;
		// 5/12/2026 (Federico: a busy «TranslateRocket server» is not an error): the bar waits as long as the server asked
		// (up to ten minutes) and says so; the cron goes on anyway if this page is closed.
		$server_occupato = \TranslateRocket\Providers\ServerProvider::$busy_until > time() && 0 !== $resta && ( ! empty( $r['resting_until'] ) || 0 === (int) $r['count'] );
		if ( $server_occupato ) {
			$pausa      = max( 5, min( 600, \TranslateRocket\Providers\ServerProvider::$busy_until - time() + 2 ) );
			$r['error'] = '';
		}
		if ( $ridotto ) {
			$r['error'] = '';
		}
		wp_send_json_success(
			array(
				'count' => (int) $r['count'],
				'total' => $totale,
				'kept'  => $tenute,
				'more'  => ! empty( $r['more'] ) || $pausa > 0 || $ridotto,
				// 26/11/2026 (ticket #39): an AI with the owner's key (OpenAI) is not «the free engine».
				'waitmsg' => $server_occupato ? __( 'The translation server is busy: nothing is lost, the translation goes on by itself. You can close this page: it continues in the background.', 'translate-rocket' ) : ( $pausa > 0 ? sprintf(
					! empty( $r['rate_rest'] )
						/* translators: %d: seconds. */
						? __( 'The engine asked for a short pause (its limit of requests per minute): the translation goes on by itself in %d seconds. Keep this page open.', 'translate-rocket' )
						/* translators: %d: seconds. */
						: __( 'The free engine asked for a short pause (its limit per minute): the translation goes on by itself in %d seconds. Keep this page open.', 'translate-rocket' ),
					$pausa
				) : ( $ridotto ? __( 'The AI took too long to answer a large request: the translation goes on by itself with smaller requests. Keep this page open.', 'translate-rocket' ) : '' ) ),
				'wait'  => $pausa > 0 ? $pausa : ( $ridotto ? 1 : ( ! empty( $r['busy'] ) ? 8 : 0 ) ), // 1.8.14: another process is translating — come back in 8 s
				'left'  => $resta,
				'error' => '' !== (string) $r['error'] ? self::shown_error( (string) $r['error'] ) : '',
				// 5/12/2026: a limit (the engine rests until a given time) is not the same as an engine that cannot be reached.
				// 1.8.77 (7/12/2026, seen on the bench with MyMemory's day used up): when another engine of the chain failed in the
				// same step, «every engine resting» was false and the card said «It is not a daily limit… the hosting blocks the
				// connection» right under «MyMemory's free daily limit is reached». MyMemory's own day counts as a rest.
				'rest'  => ! empty( $r['resting_until'] ) || ( 0 === (int) $r['count'] && \TranslateRocket\Providers\MyMemoryProvider::used_up() ),
				// Sentences the engine gave nothing back for (often not in the site's language): where to see them.
				'stuck' => empty( $r['more'] ) && 0 === (int) $r['count'] && 0 === $tenute && $resta > 0 ? admin_url( 'admin.php?page=translate-rocket-memory&lang=' . rawurlencode( $lang ) . '&onlymiss=1' ) : '',
			)
		);
	}

	/**
	 * «Interrompi» (7/11/2026): stops every run — this tab, the others, server steps, the browser, Labs' job (paused).
	 */
	public function ajax_stop_all(): void {
		check_ajax_referer( 'trrocket_stop_all', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		\TranslateRocket\RunGuard::stop_all();
		wp_send_json_success( array( 'msg' => __( 'Stopped. What was translated is saved.', 'translate-rocket' ) ) );
	}

	/**
	 * «Already running elsewhere», with which language.
	 *
	 * @param array<string,mixed>|null $r A heartbeat from RunGuard::runs().
	 */
	public static function already_msg( ?array $r ): string {
		$lingua = is_array( $r ) && ! empty( $r['lang'] ) ? Languages::label( (string) $r['lang'] ) : '';
		/* translators: %s: language name. */
		return sprintf( __( 'A translation is already running in another tab (%s). Stop it with «Stop» next to the hourglass, or wait for it to end: a second one would translate the same sentences twice.', 'translate-rocket' ), $lingua );
	}

	/**
	 * MyMemory's e-mail from its box under «Translate with», saved at once with «Save» (13/10/2026): kept in Labs'
	 * own setting, the same one Labs → Automatic translation shows.
	 */
	public function ajax_mm_email(): void {
		check_ajax_referer( 'trrocket_auto_translate', 'trrocket_auto_nonce' );
		if ( ! current_user_can( 'manage_options' ) || ! is_callable( array( '\TranslateRocketLabs\Labs', 'save' ) ) ) {
			wp_send_json_error( null, 403 );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		\TranslateRocketLabs\Labs::save( array( 'mymemory_email' => $email ) );
		wp_send_json_success( array( 'email' => (string) ( \TranslateRocketLabs\Labs::settings()['mymemory_email'] ?? '' ) ) );
	}

	/**
	 * A provider's raw error («HTTP 403: …», «cURL error 28: …») in plain words with its code; our own
	 * messages (limit reached, no key yet) stay as they are.
	 */
	public static function shown_error( string $errore ): string {
		return preg_match( '/HTTP \d{3}\b|curl error|unreadable answer|safety filter|could not match \d+ items|item count mismatch|\[own-[a-z]+\]/i', $errore ) ? self::plain_provider_error( $errore ) : $errore;
	}

	/**
	 * The readable name of what translated a sentence, from the provider id saved with it.
	 */
	public static function engine_name( string $id ): string {
		$fissi = array(
			'browser'           => __( 'This browser', 'translate-rocket' ),
			'visual'            => __( 'Visual editor', 'translate-rocket' ),
			'manual'            => __( 'By hand', 'translate-rocket' ),
			'import'            => __( 'Imported', 'translate-rocket' ),
			'reuse'             => __( 'Reused', 'translate-rocket' ),
			'kept'              => __( 'Kept as it was', 'translate-rocket' ), // a name, or text in another language, the engine could not translate (16/10/2026)
			'pieces'            => __( 'Put together from translated parts', 'translate-rocket' ),
			'external'          => __( 'Chat AI, through a file', 'translate-rocket' ), // 1.8.21: ChatGPT, Gemini, Claude… (ExternalAi)
			'glossary'          => __( 'Glossary', 'translate-rocket' ),
			'unknown'           => __( 'Not recorded', 'translate-rocket' ),
			'wpai'              => \TranslateRocket\Providers\WordPressAiProvider::title( (string) ( Settings::get()['providers']['wpai']['connector'] ?? '' ) ),
			'mymemory'          => 'MyMemory (Labs)',
			'edge-unofficial'   => 'Microsoft Edge (Labs)',
			'yandex-unofficial' => 'Yandex (Labs)',
			'ovh-ai'            => 'OVHcloud AI (Labs)',
			'mymemory-free'     => 'MyMemory',
			'google-unofficial' => 'Google (Labs)',
		);
		if ( isset( $fissi[ $id ] ) ) {
			return $fissi[ $id ];
		}
		$defs = self::provider_defs();
		return isset( $defs[ $id ]['label'] ) ? (string) $defs[ $id ]['label'] : ucfirst( str_replace( array( '-', '_' ), ' ', $id ) );
	}

	/**
	 * 1.8.65 (3/12/2026, a Premium customer: «not easy to see if a slug is translated in the listing overview»): under
	 * the original address, the one this language uses — «→ /it/stanze/» — or, while «Page addresses» is on and this
	 * page has none yet, «Address not translated yet». Nothing for addresses that are not a page or post.
	 *
	 * @param string $url  The page's address as filed (base-relative path).
	 * @param string $lang Language.
	 */
	private static function address_line( string $url, string $lang ): string {
		$router = \TranslateRocket\Plugin::instance()->router();
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( $router->is_default( $lang ) || '' === $path || '/' === $path ) {
			return '';
		}
		$id = (int) url_to_postid( home_url( $path ) );
		if ( $id <= 0 ) {
			return '';
		}
		if ( '' !== Slugs::active( $id, $lang ) ) {
			$base = $router->language_base( $lang );
			$home = rtrim( (string) get_option( 'home' ), '/' );
			$pre  = 0 === strpos( $base, $home ) ? substr( $base, strlen( $home ) ) : $base;
			$to   = $pre . $router->translated_link_path( $path, $lang );
			return '<span class="trr-addr-line is-done">&rarr; ' . esc_html( $to ) . '</span>';
		}
		if ( \TranslateRocket\AutoSlugs::enabled( $lang ) && ! Slugs::keeps_original( $id, $lang ) ) {
			return '<span class="trr-addr-line is-wait">' . esc_html__( 'Address not translated yet', 'translate-rocket' ) . '</span>';
		}
		return '';
	}

	/**
	 * The labels under a page's name: who translated it, and how many sentences each.
	 *
	 * @param array<string,int> $per provider id => sentences.
	 */
	private static function engine_tags( array $per ): string {
		if ( empty( $per ) ) {
			return '';
		}
		$out = '<span class="trr-etags">';
		foreach ( $per as $id => $n ) {
			$nome = self::engine_name( (string) $id );
			/* translators: 1: who translated (e.g. DeepL), 2: number of sentences. */
			$tit  = sprintf( _n( 'Translated by %1$s: %2$s sentence', 'Translated by %1$s: %2$s sentences', (int) $n, 'translate-rocket' ), $nome, Formati::number( (int) $n ) );
			$out .= '<span class="trr-etag trr-etag-' . esc_attr( sanitize_html_class( (string) $id ) ) . '" title="' . esc_attr( $tit ) . '">' . esc_html( $nome ) . ' <b>' . esc_html( Formati::number( (int) $n ) ) . '</b></span>';
		}
		return $out . '</span>';
	}

	/**
	 * Run AI auto-translation for a language (optionally a single page).
	 */
	public function maybe_auto_translate(): void {
		// admin_init runs inside admin-ajax.php too: the short steps (same fields) are ajax_translate_step's.
		if ( ! isset( $_POST['trrocket_auto_nonce'] ) || wp_doing_ajax() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_auto_nonce'] ) ), 'trrocket_auto_translate' ) ) {
			return;
		}

		$lang    = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( ! in_array( $lang, $targets, true ) ) {
			return;
		}
		$loc = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';

		// The engine chosen on the Translations screen (empty = the priority order).
		$motore = isset( $_POST['engine'] ) ? sanitize_text_field( wp_unslash( $_POST['engine'] ) ) : '';
		if ( isset( $_POST['engine_main'] ) ) { // the menu itself, not a per-page button: remembered
			update_user_meta( get_current_user_id(), 'trrocket_strings_engine', $motore );
		}
		$solo = self::solo_engine( $motore, ! empty( $_POST['engine_ack'] ) );
		if ( null === $solo ) {
			set_transient(
				'trrocket_ai_notice_' . get_current_user_id(),
				array(
					'ok'    => false,
					'count' => 0,
					'error' => __( 'The engine you chose is not ready: check it on the AI Translation screen, or choose another one.', 'translate-rocket' ),
				),
				60
			);
			wp_safe_redirect( add_query_arg( array( 'page' => 'translate-rocket-strings', 'lang' => $lang ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 15/10/2026 (ticket, 5,600 pages: «take a long time to load and return a 504 Gateway Timeout»): this plain form —
		// the «AI» button of each page, «Translate N missing» on AI Translation — translated everything in one request,
		// 118 s for a language on the bench. Now it stops starting new batches after about 25 s like the short steps,
		// saves, and the notice offers to continue. With JavaScript the page goes on by itself (engine_js).
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$result = Translator::translate_missing( $lang, $loc, 0, false, $solo, microtime( true ) + 25 );
		$result['more']   = ! empty( $result['more'] );
		$result['again']  = array( 'lang' => $lang, 'loc' => $loc, 'engine' => $motore, 'engine_ack' => ! empty( $_POST['engine_ack'] ) ? '1' : '' );
		$result['left']   = '' === $loc ? Strings::untranslated_count( $lang ) : -1;
		if ( 0 === (int) $result['count'] && '' !== (string) $result['error'] ) {
			$result['ok'] = false; // nothing done and an error: say the error, not «AI translated 0 strings» (13/10/2026)
		}
		set_transient( 'trrocket_ai_notice_' . get_current_user_id(), $result, 60 );
		\TranslateRocket\Cache::flush();

		$args = array(
			'page' => 'translate-rocket-strings',
			'lang' => $lang,
		);
		if ( '' !== $loc ) {
			$args['loc'] = $loc;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * "Translate this page with AI" button.
	 */
	private function render_ai_button( string $lang, string $loc ): void {
		$active = Registry::active();
		?>
		<form method="post" action="" style="margin:12px 0">
			<?php wp_nonce_field( 'trrocket_auto_translate', 'trrocket_auto_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
			<input type="hidden" name="loc" value="<?php echo esc_attr( $loc ); ?>" />
			<button type="submit" class="button button-primary" <?php disabled( null === $active ); ?>>
				&#10024; <?php esc_html_e( 'Translate this page with AI', 'translate-rocket' ); ?>
			</button>
			<?php if ( null === $active ) : ?>
				<span class="description" style="margin-left:8px">
					<?php
					printf(
						/* translators: %s: link to the AI settings page. */
						esc_html__( 'Configure an AI provider first in %s.', 'translate-rocket' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-ai' ) ) . '">' . esc_html__( 'AI Translation', 'translate-rocket' ) . '</a>'
					);
					?>
				</span>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * AI provider settings + bulk auto-translate page.
	 */
	/**
	 * «Translate again the kept ones» (16/10/2026): the sentences of a page kept as they were go back to «missing».
	 */
	private function rekept_page(): void {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_rekept_nonce'] ?? '' ) ), 'trrocket_rekept_page' ) ) {
			return;
		}
		$lang = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$loc  = isset( $_POST['loc'] ) ? sanitize_text_field( wp_unslash( $_POST['loc'] ) ) : '';
		if ( '' === $loc || ! in_array( $lang, (array) Settings::get()['target_languages'], true ) ) {
			return;
		}
		global $wpdb;
		$tt = \TranslateRocket\Database::translations_table();
		$oc = \TranslateRocket\Database::occurrences_table();
		Strings::deleting( "tr.language = %s AND tr.provider = 'kept' AND tr.string_id IN (SELECT o.string_id FROM {$oc} o WHERE o.url_hash = %s)", array( $lang, $loc ), 'rekept' );
		$n = (int) $wpdb->query( $wpdb->prepare( "DELETE tr FROM {$tt} tr INNER JOIN {$oc} o ON o.string_id = tr.string_id WHERE o.url_hash = %s AND tr.language = %s AND tr.provider = 'kept'", $loc, $lang ) ); // phpcs:ignore WordPress.DB
		Strings::flush_maps( $lang );
		\TranslateRocket\Cache::flush();
		wp_safe_redirect( add_query_arg( array( 'page' => 'translate-rocket-strings', 'lang' => $lang, 'rekept' => $n ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Branded header with pill navigation, shared by every plugin screen.
	 */
	/**
	 * 1.8.92: do the language addresses answer, seen from a browser like a visitor's? A server rule or a firewall in
	 * front of the site can stop /it/ before WordPress sees it, and the owner finds out from a customer. The check
	 * runs in the administrator's browser (same road as a visitor, no cookies), once every ten minutes at most, and
	 * shows a box only when the answer is clearly wrong; the box proposes «Translate without changing addresses».
	 */
	private static function address_check(): void {
		if ( ! current_user_can( 'manage_options' ) || 'off' !== \TranslateRocket\Frontend\InPlace::mode() ) {
			return;
		}
		$s      = Settings::get();
		$router = \TranslateRocket\Plugin::instance()->router();
		$source = strtolower( (string) $router->default_language() );
		$on     = array_values(
			array_diff(
				array_map( 'strtolower', (array) ( $s['target_languages'] ?? array() ) ),
				array_map( 'strtolower', (array) ( $s['offline_languages'] ?? array() ) ),
				array( $source )
			)
		);
		if ( empty( $on ) ) {
			return;
		}
		$plain = '' === (string) get_option( 'permalink_structure' );
		$url   = $plain ? '' : (string) $router->home_for_language( $on[0] );
		$set   = admin_url( 'admin.php?page=translate-rocket#trr-set-inplace' );
		echo '<div id="trr-addr-check" class="notice notice-warning inline" style="margin:12px 0;padding:10px 14px"' . ( $plain ? '' : ' hidden' )
			. ' data-url="' . esc_url( $url ) . '" data-lang="' . esc_attr( $on[0] ) . '" data-source="' . esc_attr( $source ) . '"'
			/* translators: %s: what the address answered, for example 404. */
			. ' data-code="' . esc_attr__( 'It answered: %s.', 'translate-rocket' ) . '"'
			. ' data-original="' . esc_attr__( 'It shows the page in the original language.', 'translate-rocket' ) . '">';
		echo '<p style="margin:0 0 6px"><strong>';
		if ( $plain ) {
			esc_html_e( 'Plain permalinks are on: the language addresses (/it/, /de/…) cannot work.', 'translate-rocket' );
		} else {
			/* translators: %s: a language address of the site, for example https://example.com/it/ */
			printf( esc_html__( 'The address %s does not work on this site.', 'translate-rocket' ), '<code>' . esc_html( $url ) . '</code>' );
		}
		echo '</strong> <span class="trr-addr-why"></span></p>';
		echo '<p style="margin:0">';
		if ( $plain ) {
			esc_html_e( 'Choose another structure in Settings → Permalinks. If you cannot, the languages can still be shown on the same address: search engines will index the original language only.', 'translate-rocket' );
		} else {
			esc_html_e( 'Something in front of WordPress (a server rule, a firewall, a cache) stops it, so visitors cannot open the languages. If you cannot change that, the languages can still be shown on the same address: search engines will index the original language only.', 'translate-rocket' );
		}
		echo ' <a href="' . esc_url( $set ) . '">' . esc_html__( 'Turn on «Translate without changing addresses»', 'translate-rocket' ) . '</a>';
		echo ' · <a href="#" class="trr-addr-hide">' . esc_html__( 'Hide', 'translate-rocket' ) . '</a></p></div>';
		if ( $plain ) {
			return;
		}
		echo "<script>(function(){var b=document.getElementById('trr-addr-check');if(!b||!window.fetch){return;}var u=b.getAttribute('data-url'),l=b.getAttribute('data-lang').slice(0,2),s=b.getAttribute('data-source').slice(0,2),k='trrAddrCheck';"
			. "function bad(w){var t=/^[0-9]+$/.test(w)?b.getAttribute('data-code').replace('%s',w):b.getAttribute('data-original');b.querySelector('.trr-addr-why').textContent=t;b.hidden=false;}"
			. "b.querySelector('.trr-addr-hide').addEventListener('click',function(e){e.preventDefault();b.hidden=true;try{localStorage.setItem(k+'Hide',u);}catch(x){}});"
			. "try{if(localStorage.getItem(k+'Hide')===u||new URL(u).origin!==location.origin||l===s){return;}var c=JSON.parse(sessionStorage.getItem(k)||'null');if(c&&c.u===u&&Date.now()-c.t<6e5){if(c.w){bad(c.w);}return;}}catch(x){return;}"
			. "fetch(u,{credentials:'omit',cache:'no-store'}).then(function(r){if(403===r.status||404===r.status||410===r.status||r.status>=500){return String(r.status);}if(!r.ok){return '';}return r.text().then(function(h){var m=/<html[^>]*\\slang=[\"']([a-zA-Z]{2})/.exec(h);return m&&m[1].toLowerCase()===s&&m[1].toLowerCase()!==l?'original':'';});})"
			. ".catch(function(){return '';}).then(function(w){try{sessionStorage.setItem(k,JSON.stringify({u:u,t:Date.now(),w:w}));}catch(x){}if(w){bad(w);}});})();</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no data in it.
	}

	public static function header( string $current ): void {
		// 14/10/2026 (Federico, 11/10: «in order, at the top: Languages, Translations, Automatic, AI, Switcher,
		// Memory, then the rest»): the pages used every day first; the rest under «More», which on a phone (one
		// row that scrolls sideways, where a drop-down would be cut off) stays as plain buttons at the end.
		$pages = array(
			'translate-rocket'            => array( __( 'Languages', 'translate-rocket' ), 'dashicons-translation' ),
			'translate-rocket-strings'    => array( __( 'Translations', 'translate-rocket' ), 'dashicons-edit' ),
			'translate-rocket-auto'       => array( __( 'Automatic', 'translate-rocket' ), 'dashicons-controls-play' ),
			'translate-rocket-ai'         => array( __( 'AI', 'translate-rocket' ), 'dashicons-superhero' ),
			'translate-rocket-switcher'   => array( __( 'Switcher', 'translate-rocket' ), 'dashicons-flag' ),
			'translate-rocket-search'     => array( __( 'Search', 'translate-rocket' ), 'dashicons-search' ), // 1.8.8: the search box, its own screen
			'translate-rocket-chat'       => array( __( 'Chat', 'translate-rocket' ), 'dashicons-format-chat' ), // 1.8.80: chat with visitors in one foreign language
			'translate-rocket-memory'     => array( __( 'Memory', 'translate-rocket' ), 'dashicons-database' ),
		);
		$altre = array(
			'translate-rocket-next'        => array( __( 'Next steps', 'translate-rocket' ), 'dashicons-yes-alt' ), // 1.8.8: among the others, the drawer already says what is left
			'translate-rocket-explanations' => array( __( 'Word explanations', 'translate-rocket' ), 'dashicons-editor-help' ),
			FindReplacePage::SLUG          => array( __( 'Find and replace', 'translate-rocket' ), 'dashicons-search' ),
			CountdownPage::SLUG            => array( __( 'Countdown', 'translate-rocket' ), 'dashicons-clock' ),
			SuggestionsPage::SLUG          => array( __( 'Visitor suggestions', 'translate-rocket' ), 'dashicons-testimonial' ),
			QrPage::SLUG                   => array( __( 'QR code', 'translate-rocket' ), 'dashicons-smartphone' ),
			'translate-rocket-import'      => array( __( 'Import', 'translate-rocket' ), 'dashicons-download' ),
			'translate-rocket-exclusions'  => array( __( 'Exclusions', 'translate-rocket' ), 'dashicons-shield' ),
			'translate-rocket-copies'      => array( __( 'Copies', 'translate-rocket' ), 'dashicons-admin-page' ),
			'translate-rocket-diagnostics' => array( __( 'Diagnostics', 'translate-rocket' ), 'dashicons-heart' ),
			'translate-rocket-help'        => array( __( 'Help', 'translate-rocket' ), 'dashicons-sos' ),
		);

		// 1.8.8 (Federico, 16/10: «what is free, immediate and fast at first sight, the rest in the advanced
		// interface»): the Simple view shows three screens; Advanced shows them all. Nothing is lost: a click away.
		$semplice = View::simple();
		if ( $semplice ) {
			$pages = array(
				'translate-rocket'          => array( __( 'Start', 'translate-rocket' ), 'dashicons-translation' ),
				'translate-rocket-strings'  => array( __( 'Translations', 'translate-rocket' ), 'dashicons-edit' ),
				'translate-rocket-switcher' => array( __( 'Switcher', 'translate-rocket' ), 'dashicons-flag' ),
			);
			$altre = array_intersect_key( $altre, array_flip( View::SIMPLE_PAGES ) ); // 24/12/2026: the tools under «More», three buttons stay three
		}

		$unseen = \TranslateRocket\Logger::count_unseen();
		// Il numero dei passi in attesa si vede da OGNI schermata del plugin, sulla
		// scheda «Next steps»: la guida e' raggiungibile da ovunque senza ripetere lo
		// stesso elenco in dieci pagine. Ripetuto ovunque diventerebbe carta da parati
		// e smetterebbe di essere letto, che e' quello che e' successo con gli avvisi sparsi.
		$in_attesa = \TranslateRocket\Admin\NextSteps::pending();

		echo '<div class="trr-hero">';
		echo '<img class="trr-hero-full" src="' . esc_url( TRROCKET_URL . 'assets/img/logo-white.png' ) . '" alt="TranslateRocket™" width="1200" height="226" />';
		echo '<div class="trr-hero-info">';
		echo '<div class="trr-hero-tag">' . esc_html__( 'Free, AI-powered translation for WordPress', 'translate-rocket' ) . '</div>';
		echo '<div class="trr-hero-sub">' . esc_html__( 'Unlimited languages · Visual editor · SEO-ready', 'translate-rocket' ) . ' · <span class="trr-hero-ver">v' . esc_html( TRROCKET_VERSION ) . '</span>' . UpdateNotice::pill() . '</div>';
		\TranslateRocket\Admin\PluginLanguage::render();
		echo '</div>';
		echo '</div>';
		self::address_check();

		echo '<nav class="trr-nav">';
		$pillola = static function ( string $slug, array $p, string $extra = '' ) use ( $current, $unseen, $in_attesa ): string {
			$cls   = ( $slug === $current ) ? 'trr-nav-item is-active' : 'trr-nav-item';
			$badge = '';
			if ( 'translate-rocket-diagnostics' === $slug && $unseen > 0 ) {
				$cls  .= ' has-issues';
				$badge = ' <span class="trr-nav-badge">' . esc_html( (string) $unseen ) . '</span>';
			}
			if ( 'translate-rocket-next' === $slug && $in_attesa > 0 ) {
				$cls  .= ' has-steps';
				$badge = ' <span class="trr-nav-badge trr-nav-steps">' . esc_html( (string) $in_attesa ) . '</span>';
			}
			if ( SuggestionsPage::SLUG === $slug && \TranslateRocket\Suggestions::count() > 0 ) {
				$cls  .= ' has-steps';
				$badge = ' <span class="trr-nav-badge trr-nav-steps">' . esc_html( number_format_i18n( \TranslateRocket\Suggestions::count() ) ) . '</span>';
			}
			return '<a class="' . esc_attr( $cls . $extra ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">'
				. '<span class="dashicons ' . esc_attr( $p[1] ) . '"></span> ' . esc_html( $p[0] )
				. $badge
				. '</a>';
		};
		foreach ( $pages as $slug => $p ) {
			echo wp_kses( $pillola( $slug, $p ), \TranslateRocket\Kses::html_rules() );
		}
		if ( $semplice && ! isset( $pages[ $current ] ) && ! isset( $altre[ $current ] ) && 0 === strpos( $current, 'translate-rocket' ) && ! in_array( $current, array( \TranslateRocket\Admin\PremiumNote::SLUG, \TranslateRocket\Admin\LabsPromo::slug() ), true ) ) {
			// A screen of Advanced opened from a link (a notice, Diagnostics with an error): its button, so the bar says where you are.
			echo '<span class="trr-nav-item is-active">' . esc_html( (string) get_admin_page_title() ) . '</span>';
		}
		if ( $altre ) :
		// «More ▾»: on a computer a drop-down; it shows which page is open in it, and the problems badge of Diagnostics.
		$dentro = isset( $altre[ $current ] );
		$guai   = isset( $altre['translate-rocket-diagnostics'] ) ? $unseen : 0;
		$menu   = '';
		foreach ( $altre as $slug => $p ) {
			$menu .= $pillola( $slug, $p );
		}
		echo wp_kses(
			'<details class="trr-nav-more' . ( $dentro ? ' is-current' : '' ) . '"><summary class="trr-nav-item' . ( $dentro ? ' is-active' : '' ) . ( $guai > 0 ? ' has-issues' : '' ) . '">'
			. '<span class="dashicons dashicons-ellipsis"></span> ' . esc_html( $dentro ? sprintf( /* translators: %s: name of the open page, e.g. Diagnostics. */ __( 'More: %s', 'translate-rocket' ), $altre[ $current ][0] ) : __( 'More', 'translate-rocket' ) )
			. ( $guai > 0 ? ' <span class="trr-nav-badge">' . esc_html( (string) $guai ) . '</span>' : '' )
			. ' <span aria-hidden="true">&#9662;</span></summary><div class="trr-nav-more-menu">' . $menu . '</div></details>',
			\TranslateRocket\Kses::html_rules()
		);
		foreach ( $altre as $slug => $p ) {
			echo wp_kses( $pillola( $slug, $p, ' trr-nav-phone' ), \TranslateRocket\Kses::html_rules() );
		}
		endif;
		// «Labs ✨»: what the free add-on adds (or Labs itself, once installed). Opens only when clicked.
		// 7/11/2026 (Federico: «nella versione semplice non c'è una sezione Labs»): in Simple too.
		$labs = \TranslateRocket\Admin\LabsPromo::slug();
		echo '<a class="trr-nav-item trr-nav-labs' . ( $labs === $current ? ' is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $labs ) ) . '">'
			. '<span class="dashicons dashicons-star-filled"></span> ' . esc_html__( 'Labs ✨', 'translate-rocket' )
			. ' <span class="trr-free-badge">FREE</span>' // 14/10/2026 (Federico: «in green FREE, make it clear it is really free»)
			. '</a>';
		// 1.8.67 (4/12/2026, Federico: «fai sì che spuntino le caratteristiche del premium»): what Premium adds, one click away.
		if ( \TranslateRocket\Admin\PremiumNote::shown() ) {
			$prem = \TranslateRocket\Admin\PremiumNote::SLUG;
			echo '<a class="trr-nav-item trr-nav-premium' . ( $prem === $current ? ' is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $prem ) ) . '">'
				. '<span class="dashicons dashicons-awards"></span> Premium</a>';
		}
		if ( ! $semplice ) :
		// Optional donation link: keeps the plugin free + supporters get priority help.
		echo '<a class="trr-nav-item trr-nav-support" href="https://translaterocket.com/donate/" target="_blank" rel="noopener" title="'
			. esc_attr__( 'TranslateRocket is 100% free. Support development to keep it free — supporters get priority support & custom help.', 'translate-rocket' ) . '">'
			. '<span class="dashicons dashicons-heart"></span> ' . esc_html__( 'Support the project', 'translate-rocket' )
			. '</a>';
		endif;
		echo View::toggle( $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in toggle().
		echo '</nav>';
		Guides::link( $current ); // 23/12/2026: every screen has its guide
		// On a phone the buttons are one row that scrolls sideways: bring the current one into view.
		echo '<script>(function(){var n=document.querySelector(".trr-nav"),a=n&&n.querySelector(":scope > a.is-active:not(.trr-nav-phone),:scope > a.trr-nav-phone.is-active");if(a&&n.scrollWidth>n.clientWidth){var q=a.getBoundingClientRect(),w=n.getBoundingClientRect();n.scrollLeft+="rtl"===getComputedStyle(n).direction?q.right-w.right+16:q.left-w.left-16;}'
			. 'var m=n&&n.querySelector(".trr-nav-more");if(m){document.addEventListener("click",function(e){if(m.open&&!m.contains(e.target)){m.open=false;}});document.addEventListener("keydown",function(e){if("Escape"===e.key){m.open=false;}});}})();</script>';

		// Gli avvisi (nostri e di altri plugin) WordPress li stampa SOPRA la schermata, e il
		// suo common.js li sposta qui sotto solo a caricamento finito: su un sito lento anche
		// dopo 2-3 secondi, e tutta la pagina saltava di 170-300 px a ogni clic su una scheda
		// (Federico, 24/9/2026). Si fa lo stesso spostamento subito, mentre la pagina si
		// disegna: common.js poi li trova gia' al loro posto e non si muove piu' niente.
		echo '<hr class="wp-header-end">';
		$sposta = '(function(){var e=document.currentScript&&document.currentScript.previousElementSibling;var c=document.getElementById("wpbody-content");if(!e||!c){return;}'
			. 'Array.prototype.slice.call(c.children).forEach(function(n){if(n.matches&&n.matches("div.updated,div.error,div.notice")&&!n.matches(".inline,.below-h2")){e.parentNode.insertBefore(n,e.nextSibling);e=n;}});})();';
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( $sposta );
		} else {
			echo '<script>' . $sposta . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string.
		}

		// Il cassetto: da qualunque schermata si vede cosa manca senza perdere la
		// pagina su cui si sta lavorando. Non sulla schermata dedicata, che ha gia'
		// l'elenco per intero.
		if ( 'translate-rocket-next' !== $current && ! View::simple() ) { // 1.8.8: the Simple home has its three steps already
			try {
				\TranslateRocket\Admin\NextSteps::drawer();
			} catch ( \Throwable $e ) {
				unset( $e );   // la barra delle schede non salta mai per colpa del cassetto.
			}
		}
	}

	/**
	 * Original inline rocket logo for the header.
	 */
	private static function logo_svg(): string {
		// TranslateRocket mark: white rocket, "A あ" window, rainbow-gradient flame/fins.
		return '<svg class="trr-hero-logo" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
			. '<defs><linearGradient id="trrHeroFlame" gradientUnits="userSpaceOnUse" x1="24" y1="29" x2="24" y2="46">'
			. '<stop offset="0" stop-color="#ec4899"/><stop offset=".4" stop-color="#8b5cf6"/>'
			. '<stop offset=".72" stop-color="#3b82f6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>'
			. '<path d="M15 30 L9 35 L15 33 Z" fill="url(#trrHeroFlame)"/>'
			. '<path d="M33 30 L39 35 L33 33 Z" fill="url(#trrHeroFlame)"/>'
			. '<path d="M20 33 C19 37 21 41 24 45 C27 41 29 37 28 33 C26 35 22 35 20 33 Z" fill="url(#trrHeroFlame)"/>'
			. '<path d="M24 4 C30 8 33 15 33 22 L33 29 C33 31 31 32 29 32 L19 32 C17 32 15 31 15 29 L15 22 C15 15 18 8 24 4 Z" fill="#ffffff"/>'
			. '<circle cx="24" cy="17" r="5" fill="#1e1b4b"/>'
			. '<text x="24" y="19.1" text-anchor="middle" font-family="-apple-system,Segoe UI,sans-serif" font-weight="700" font-size="5.7" letter-spacing="-0.25" fill="#ffffff">Aあ</text>'
			. '</svg>';
	}

	/**
	 * Public post types eligible for independent copies.
	 *
	 * @return string[]
	 */
	private function copy_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	/**
	 * Bulk-manage independent page copies: per target language, create copies, reattach
	 * (back to strings, kept paused) or delete — for the pages you select.
	 */
	public function render_copies_page(): void {
		$targets = (array) Settings::get()['target_languages'];
		echo '<div class="wrap trrocket-wrap">';
		self::header( 'translate-rocket-copies' );
		echo '<h1 class="trr-page-title">' . esc_html__( 'Independent copies', 'translate-rocket' ) . '</h1>';

		if ( empty( $targets ) ) {
			echo '<div class="trrocket-card"><p>' . esc_html__( 'Add at least one target language first.', 'translate-rocket' ) . '</p></div></div>';
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lang = isset( $_GET['trr_lang'] ) ? sanitize_text_field( wp_unslash( $_GET['trr_lang'] ) ) : (string) reset( $targets );
		if ( ! in_array( $lang, $targets, true ) ) {
			$lang = (string) reset( $targets );
		}

		// Process a bulk action.
		$done = -1;
		if ( isset( $_POST['trr_copies_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trr_copies_nonce'] ) ), 'trr_copies' ) && current_user_can( 'manage_options' ) ) {
			$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
			$plang  = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : $lang;
			if ( in_array( $plang, $targets, true ) ) {
				$lang = $plang;
			}
			$ids  = ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) ? array_map( 'intval', wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$done = 0;
			foreach ( $ids as $pid ) {
				if ( $pid <= 0 || ! current_user_can( 'edit_post', $pid ) ) {
					continue;
				}
				if ( 'create' === $action ) {
					\TranslateRocket\Copies::create( $pid, $lang );
				} elseif ( 'pause' === $action ) {
					\TranslateRocket\Copies::pause( $pid, $lang );
				} elseif ( 'delete' === $action ) {
					\TranslateRocket\Copies::delete( $pid, $lang );
				} else {
					continue;
				}
				++$done;
			}
		}
		if ( $done >= 0 ) {
			/* translators: %d: number of pages. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d page updated.', '%d pages updated.', $done, 'translate-rocket' ), $done ) ) . '</p></div>';
		}

		echo '<div class="trrocket-card">';
		echo '<p class="description" style="margin-top:0">' . esc_html__( 'Detaching a page makes a fast, independent copy (a real, cache-friendly page you edit in WordPress). “Back to strings” reattaches it to the source — the copy is kept (paused), not deleted — so you can re-detach later and keep your edits.', 'translate-rocket' ) . '</p>';

		echo '<div style="margin:10px 0">';
		foreach ( $targets as $code ) {
			$url = add_query_arg(
				array(
					'page'     => 'translate-rocket-copies',
					'trr_lang' => $code,
				),
				admin_url( 'admin.php' )
			);
			$cls = ( $code === $lang ) ? 'button button-primary' : 'button';
			echo '<a class="' . esc_attr( $cls ) . '" style="margin-right:6px" href="' . esc_url( $url ) . '">' . wp_kses( self::lang_html( (string) $code ), \TranslateRocket\Kses::html_rules() ) . '</a>';
		}
		echo '</div>';

		// 17/12/2026 (Federico: «when there is a list of many things it lists them all: show 100 and then Load more»):
		// it drew up to 500 pages at once (and never the 501st); now 100, «Load more» and the search box ask the server
		// for the next ones (ajax_more_rows → copies_block()).
		$blocco = $this->copies_block( $lang, '', 0 );
		?>
		<form method="post">
			<?php wp_nonce_field( 'trr_copies', 'trr_copies_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
			<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0 12px">
				<select name="bulk_action" style="max-width:100%" data-sure="<?php esc_attr_e( 'Delete the selected copies for good? This cannot be undone. The original pages stay.', 'translate-rocket' ); ?>">
					<option value="create"><?php esc_html_e( 'Create independent copy', 'translate-rocket' ); ?></option>
					<option value="pause"><?php esc_html_e( 'Back to strings (reattach)', 'translate-rocket' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete copy', 'translate-rocket' ); ?></option>
				</select>
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Apply to selected', 'translate-rocket' ); ?></button>
				<input type="search" class="regular-text trr-more-search" id="trr-copies-s" data-for="trr-copies-rows" autocomplete="off" style="max-width:100%" placeholder="<?php esc_attr_e( 'Search…', 'translate-rocket' ); ?>" aria-label="<?php esc_attr_e( 'Search…', 'translate-rocket' ); ?>" />
			</div>
			<table class="widefat striped">
				<thead><tr>
					<td class="check-column"><input type="checkbox" id="trr-copies-all" /></td>
					<th><?php esc_html_e( 'Page', 'translate-rocket' ); ?></th>
					<th>
						<?php
						/* translators: %s: language name. */
						echo esc_html( sprintf( __( 'Status (%s)', 'translate-rocket' ), \TranslateRocket\Languages::label( $lang ) ) );
						?>
					</th>
				</tr></thead>
				<tbody id="trr-copies-rows"<?php echo self::more_attrs( 'copies', array( 'lang' => $lang ), $blocco ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_attrs(). ?>>
				<?php echo $blocco['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in copies_row(). ?>
				</tbody>
			</table>
			<?php echo self::more_bar( 'trr-copies-rows' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_bar(). ?>
		</form>
		</div>
		</div>
		<?php
		wp_add_inline_script(
			'trrocket-admin-info',
			<<<'JS'
( function () {
	var all = document.getElementById( 'trr-copies-all' );
	if ( ! all ) { return; }
	// 23/12/2026: «Delete copy» deletes for good, and it did so without asking.
	all.form.addEventListener( 'submit', function ( e ) {
		var a = all.form.querySelector( '[name="bulk_action"]' );
		if ( a && 'delete' === a.value && ! window.confirm( a.getAttribute( 'data-sure' ) ) ) { e.preventDefault(); }
	} );
	all.addEventListener( 'change', function () {
		Array.prototype.forEach.call( document.querySelectorAll( 'input[name="ids[]"]' ), function ( c ) { c.checked = all.checked; } );
	} );
}() );
JS
		);
	}

	/** 17/12/2026: rows drawn at a time in the long lists, before «Load more» (Federico: «metterne tipo 100 e poi load more»). */
	const MORE_BLOCK = 100;

	/**
	 * The attributes that make a tbody or ul a list with «Load more» (assets/js/admin-info.js, TRRMore).
	 * Without a list name the rows are all in the page and only shown 100 at a time; with one, the next
	 * block comes from ajax_more_rows().
	 *
	 * @param string              $list   Which list ajax_more_rows() serves ('' = rows already in the page).
	 * @param array<string,mixed> $args   Extra fields sent back with every request (language, search…).
	 * @param array<string,mixed> $blocco The first block: next, total (-1 = unknown), more.
	 */
	public static function more_attrs( string $list = '', array $args = array(), array $blocco = array() ): string {
		$out = ' data-trr-more="' . (int) self::MORE_BLOCK . '"';
		if ( '' === $list ) {
			return $out;
		}
		return $out . ' data-trr-more-ajax="1" data-list="' . esc_attr( $list ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'trrocket_more_rows' ) ) . '"'
			. ' data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-args="' . esc_attr( (string) wp_json_encode( (object) $args ) ) . '"'
			. ' data-next="' . (int) ( $blocco['next'] ?? 0 ) . '" data-total="' . (int) ( $blocco['total'] ?? -1 ) . '" data-has-more="' . ( empty( $blocco['more'] ) ? '0' : '1' ) . '"';
	}

	/**
	 * The «Load more» bar under a list marked by more_attrs(); hidden until the script says there is more.
	 *
	 * @param string $for Id of the tbody or ul.
	 */
	public static function more_bar( string $for ): string {
		return '<p class="trr-morebar" data-for="' . esc_attr( $for ) . '" hidden><button type="button" class="button trr-more-btn">'
			. esc_html__( 'Load more', 'translate-rocket' ) . '</button> <span class="trr-more-count" aria-live="polite" data-label="'
			/* translators: 1: rows shown, 2: all rows. */
			. esc_attr__( 'Showing %1$s of %2$s', 'translate-rocket' ) . '"></span> <span class="spinner"></span></p>';
	}

	/**
	 * AJAX: the next 100 rows of a long list (17/12/2026). Each list checks its own arguments; the rows are drawn by
	 * the same function that drew the first block.
	 */
	public function ajax_more_rows(): void {
		check_ajax_referer( 'trrocket_more_rows' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$list    = isset( $_POST['list'] ) ? sanitize_key( wp_unslash( $_POST['list'] ) ) : '';
		$offset  = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		$targets = (array) Settings::get()['target_languages'];
		if ( 'copies' === $list ) {
			$lang = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
			if ( ! in_array( $lang, $targets, true ) ) {
				wp_send_json_error( array( 'error' => 'bad-language' ) );
			}
			$s = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';
			wp_send_json_success( $this->copies_block( $lang, $s, $offset ) );
		}
		if ( 'missing' === $list || 'kept' === $list ) {
			wp_send_json_success( self::keep_block( $list, $targets, $offset ) );
		}
		if ( 'chat' === $list ) {
			wp_send_json_success( \TranslateRocket\Chat::admin_block( $offset, isset( $_POST['open'] ) ? absint( $_POST['open'] ) : 0 ) );
		}
		// phpcs:enable
		wp_send_json_error( array( 'error' => 'bad-list' ) );
	}

	/**
	 * One block of the Independent copies table: 100 published pages by title, from $offset, optionally searched.
	 *
	 * @return array{html:string,next:int,total:int,more:bool}
	 */
	private function copies_block( string $lang, string $s, int $offset ): array {
		$args = array(
			'post_type'           => $this->copy_post_types(),
			'post_status'         => 'publish',
			'posts_per_page'      => self::MORE_BLOCK,
			'offset'              => $offset,
			'orderby'             => 'title',
			'order'               => 'ASC',
			'ignore_sticky_posts' => true,
		);
		if ( '' !== $s ) {
			$args['s']              = $s;
			$args['search_columns'] = array( 'post_title' ); // WordPress 6.2+; older ones also search the content
		}
		$q    = new \WP_Query( $args );
		$html = '';
		foreach ( $q->posts as $pg ) {
			$html .= $this->copies_row( $pg, $lang );
		}
		$next = $offset + count( $q->posts );
		return array(
			'html'  => $html,
			'next'  => $next,
			'total' => (int) $q->found_posts,
			'more'  => $next < (int) $q->found_posts,
		);
	}

	/**
	 * One row of the Independent copies table (its meta comes from the cache WP_Query filled for the block).
	 */
	private function copies_row( \WP_Post $pg, string $lang ): string {
		$pid = (int) $pg->ID;
		$cid = \TranslateRocket\Copies::copy_id( $pid, $lang );
		if ( $cid > 0 && ! ( get_post( $cid ) instanceof \WP_Post ) ) {
			$cid = 0;
		}
		$active = $cid > 0 && \TranslateRocket\Copies::is_active( $pid, $lang );
		if ( $active ) {
			$stato = '<span style="color:#1a7f37;font-weight:600">&#9679; ' . esc_html__( 'Independent copy active', 'translate-rocket' ) . '</span>'
				. ' &middot; <a href="' . esc_url( admin_url( 'post.php?post=' . $cid . '&action=edit' ) ) . '">' . esc_html__( 'Edit copy', 'translate-rocket' ) . '</a>';
		} elseif ( $cid > 0 ) {
			$stato = '<span style="color:#996800;font-weight:600">&#9675; ' . esc_html__( 'Copy paused (reattached)', 'translate-rocket' ) . '</span>';
		} else {
			$stato = '<span style="color:#646970">&mdash; ' . esc_html__( 'String translation', 'translate-rocket' ) . '</span>';
		}
		return '<tr><th class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $pid ) . '" /></th>'
			. '<td><strong>' . esc_html( '' !== $pg->post_title ? $pg->post_title : __( '(no title)', 'translate-rocket' ) ) . '</strong></td>'
			. '<td>' . $stato . '</td></tr>';
	}

	public function render_ai_page(): void {
		$settings  = Settings::get();
		$providers = (array) $settings['providers'];
		$active    = (string) $settings['active_provider'];
		$targets   = (array) $settings['target_languages'];
		// Saved fallback order → provider id => priority number (1-based), to
		// pre-select each card's priority picker.
		$order_prio = array();
		foreach ( array_values( (array) ( $settings['provider_order'] ?? array() ) ) as $i => $pid ) {
			$order_prio[ (string) $pid ] = $i + 1;
		}

		$defs = self::provider_defs();
		?>
		<div class="wrap trrocket-wrap">
			<?php self::header( 'translate-rocket-ai' ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'AI Translation', 'translate-rocket' ); ?></h1>

			<?php if ( isset( $_GET['ai_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'AI settings saved.', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>

			<?php \TranslateRocket\Admin\LabsPromo::banner( 'ai' ); ?>
			<?php \TranslateRocket\Admin\PremiumNote::render( 'ai' ); // 24/11/2026: what Premium is, where one chooses how to translate. ?>

			<?php WordPressKey::box(); // 23/12/2026: «Use the WordPress key», when there is one ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'trrocket_save_ai', 'trrocket_ai_nonce' ); ?>
				<div class="trrocket-card">
					<h2><?php esc_html_e( 'Provider &amp; keys', 'translate-rocket' ); ?> <?php $this->info( __( 'Choose which AI service does the translating and paste its API key. You pay the provider directly — TranslateRocket takes nothing.', 'translate-rocket' ) ); ?></h2>
					<p class="description"><?php esc_html_e( 'You bring your own API key. Text is sent only to the provider you choose, only when you ask to translate.', 'translate-rocket' ); ?></p>
					<p class="description trr-reach-intro" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trrocket_models' ) ); ?>" data-fail="<?php esc_attr_e( 'The check did not finish. Reload the page to try again.', 'translate-rocket' ); ?>" data-wait="<?php esc_attr_e( 'Checking whether your server reaches this engine…', 'translate-rocket' ); ?>"><?php esc_html_e( 'Each engine below says whether your hosting can use it: your server asks the engine a small question, with no key and no text. This does not check your account: some engines refuse sign-ups from some countries, and you see that when you create the key.', 'translate-rocket' ); ?> <button type="button" class="button-link trr-reach-again"><?php esc_html_e( 'Check again', 'translate-rocket' ); ?></button></p>
					<div class="trr-ai-activerow">
						<label for="trrocket-active"><?php esc_html_e( 'Active provider', 'translate-rocket' ); ?></label>
						<?php $this->info( __( 'The service used when you click “Translate with AI”. Leave on “None” to translate only by hand or copy-paste.', 'translate-rocket' ) ); ?>
						<select id="trrocket-active" name="active_provider">
							<option value="" <?php selected( '', $active ); ?>><?php esc_html_e( '— None —', 'translate-rocket' ); ?></option>
							<?php foreach ( EngineCost::TIERS as $trr_t ) : ?>
								<?php $trr_g = array_filter( $defs, static fn( $d, $i ) => EngineCost::of( (string) $i, $d )['tier'] === $trr_t, ARRAY_FILTER_USE_BOTH ); ?>
								<?php if ( ! $trr_g ) { continue; } ?>
								<optgroup label="<?php echo esc_attr( EngineCost::word( $trr_t ) ); ?>">
							<?php foreach ( $trr_g as $pid => $def ) : ?>
								<?php $trr_q = self::engine_quality( (string) $pid ); ?>
								<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $pid, $active ); ?>><?php echo esc_html( $def['label'] . ( $trr_q ? '   ' . str_repeat( '★', $trr_q[2] ) . str_repeat( '☆', 4 - $trr_q[2] ) . ' ' . $trr_q[1] : '' ) ); ?></option>
							<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
					</div>

					<?php
					EngineCost::filter( $defs );
					wp_add_inline_script( 'trrocket-admin-info', EngineCost::js() );
					?>
					<div class="trr-ai-providers">
					<?php
					foreach ( $defs as $pid => $def ) :
						$is_active = ( $pid === $active );
						$has_key   = '' !== (string) ( $providers[ $pid ]['api_key'] ?? '' );
						$senza_chiave = ! empty( $def['nokey'] );
						if ( $senza_chiave || 'ownai' === $pid ) {
							$trr_p   = \TranslateRocket\Providers\Registry::get( $pid );
							$has_key = $trr_p && $trr_p->is_configured();
						}
						?>
						<?php
						// 5/10/2026: dieci riquadri aperti erano un muro di campi. Aperti solo quello attivo e
						// quelli nella catena di riserva; gli altri su una riga, «Show» li apre.
						$aperto = $is_active || ! empty( $order_prio[ $pid ] );
						?>
						<?php $trr_costo = EngineCost::of( (string) $pid, $def ); ?>
						<div data-costo="<?php echo 'paid' === $trr_costo['tier'] ? 'paid' : 'free'; ?>" class="trr-ai-provider<?php echo $is_active ? ' is-active' : ''; ?><?php echo $aperto ? '' : ' is-folded'; ?>" data-provider="<?php echo esc_attr( $pid ); ?>" id="trr-prov-<?php echo esc_attr( $pid ); ?>">
							<div class="trr-ai-phead">
								<strong class="trr-ai-pname"><?php echo esc_html( $def['label'] ); ?></strong>
								<?php
								// 7/11/2026 (Federico): the translation quality, in the menu and on every card (same scale as the Translations screen).
								$trr_q = self::engine_quality( (string) $pid );
								if ( $trr_q ) :
									?>
									<span class="trr-equal trr-equal-<?php echo esc_attr( $trr_q[0] ); ?> trr-ai-quality" title="<?php echo esc_attr( sprintf( /* translators: 1: quality word, 2: level out of 4. */ __( 'Translation quality: %1$s (%2$d/4)', 'translate-rocket' ), $trr_q[1], $trr_q[2] ) ); ?>"><span class="trr-qbars" aria-hidden="true"><?php for ( $trr_j = 1; $trr_j <= 4; $trr_j++ ) : ?><i<?php echo $trr_j <= $trr_q[2] ? ' class="on"' : ''; ?>></i><?php endfor; ?></span><?php echo esc_html( sprintf( /* translators: %s: quality word (Fair, Good, Very good, Excellent). */ __( 'Quality: %s', 'translate-rocket' ), $trr_q[1] ) ); ?></span>
								<?php endif; ?>
								<?php echo wp_kses_post( EngineCost::flag( $trr_costo['tier'] ) ); // 23/12/2026: free or paid, on every card ?>
								<?php $provato = self::provider_tested( (string) $pid ); ?>
								<span class="trr-ai-badge trr-ai-tested" <?php echo $provato ? '' : 'hidden'; ?> title="<?php echo esc_attr( $provato ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $provato ) : '' ); ?>">&#10003; <?php esc_html_e( 'Tested', 'translate-rocket' ); ?></span>
								<?php
								// 15/11/2026: an engine this server cannot use says so on the folded card too.
								$trr_reach   = isset( \TranslateRocket\Providers\Reach::urls()[ $pid ] ) ? \TranslateRocket\Providers\Reach::known( (string) $pid ) : null;
								$trr_reach_b = $trr_reach ? \TranslateRocket\Providers\Reach::badge( $trr_reach ) : '';
								?>
								<span class="trr-ai-badge trr-reach-badge" data-provider="<?php echo esc_attr( $pid ); ?>" style="background:#b32d2e;color:#fff;border:0" <?php echo '' !== $trr_reach_b ? '' : 'hidden'; ?>>&#9888; <span><?php echo esc_html( $trr_reach_b ); ?></span></span>
								<?php if ( $is_active ) : ?><span class="trr-ai-badge is-on"><?php esc_html_e( 'Active', 'translate-rocket' ); ?></span><?php elseif ( $has_key ) : ?><span class="trr-ai-badge"><?php echo $senza_chiave || 'ownai' === $pid ? esc_html__( 'Ready', 'translate-rocket' ) : esc_html__( 'Key set', 'translate-rocket' ); ?></span><?php endif; ?>
								<button type="button" class="button-link trr-ai-fold" aria-expanded="<?php echo $aperto ? 'true' : 'false'; ?>" data-show="<?php esc_attr_e( 'Show', 'translate-rocket' ); ?>" data-hide="<?php esc_attr_e( 'Hide', 'translate-rocket' ); ?>"><?php echo $aperto ? esc_html__( 'Hide', 'translate-rocket' ) : esc_html__( 'Show', 'translate-rocket' ); ?></button>
							</div>
							<?php if ( '' !== $trr_costo['line'] ) : ?>
								<p class="trr-ecosto-riga"><?php echo esc_html( $trr_costo['line'] ); ?></p>
							<?php endif; ?>
							<div class="trr-ai-pbody">
						<table class="form-table" role="presentation">
							<?php if ( 'ownai' === $pid ) : ?>
								<?php OwnServerCard::rows( (array) ( $providers[ $pid ] ?? array() ) ); ?>
							<?php elseif ( $senza_chiave ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'How it works', 'translate-rocket' ); ?></th>
								<td>
									<p class="description"><?php echo esc_html( (string) $def['help'] ); ?></p>
									<?php if ( ! empty( $def['settings_url'] ) ) : ?>
										<p><a class="button button-small" href="<?php echo esc_url( (string) $def['settings_url'] ); ?>"><?php esc_html_e( 'Settings', 'translate-rocket' ); ?></a></p>
									<?php endif; ?>
									<?php
									if ( 'wpai' === $pid ) {
										WordPressKey::card_rows( (array) ( $providers[ $pid ] ?? array() ) );
									}
									?>
								</td>
							</tr>
							<?php else : ?>
							<tr>
								<th scope="row"><?php echo esc_html( ! empty( $def['key_label'] ) ? (string) $def['key_label'] : __( 'API key', 'translate-rocket' ) ); ?> <?php $this->info( ! empty( $def['key_info'] ) ? (string) $def['key_info'] : __( 'Your secret key from this provider. Stored on your site only, and sent to the provider when translating.', 'translate-rocket' ) ); ?></th>
								<td>
									<input type="password" class="regular-text" autocomplete="off"
										name="providers[<?php echo esc_attr( $pid ); ?>][api_key]"
										value="<?php echo esc_attr( (string) ( $providers[ $pid ]['api_key'] ?? '' ) ); ?>" />
									<?php if ( '' !== $def['help'] ) : ?>
										<p class="description"><?php echo esc_html( $def['help'] ); ?></p>
									<?php endif; ?>
									<?php // 15/11/2026 (Federico: the engine's terms are the user's, who picks the engine): DeepL §8.3.3, Google Cloud Translation Service Terms §25. ?>
									<?php if ( empty( $def['no_terms'] ) ) : ?>
									<p class="description trr-engine-terms"><?php esc_html_e( 'Some engines ask you to show visitors that a page was machine-translated or to credit them. Check your engine\'s terms.', 'translate-rocket' ); ?></p>
									<?php endif; ?>
									<?php if ( isset( \TranslateRocket\Providers\Reach::urls()[ $pid ] ) ) : ?>
										<p class="description trr-reach is-<?php echo esc_attr( $trr_reach ? (string) $trr_reach['state'] : 'pending' ); ?>" data-provider="<?php echo esc_attr( $pid ); ?>" role="status"><span class="trr-reach-text"><?php echo esc_html( $trr_reach ? ( 'ok' === $trr_reach['state'] ? '✓ ' : '⚠ ' ) . \TranslateRocket\Providers\Reach::sentence( $trr_reach, (string) $def['label'] ) : __( 'Checking whether your server reaches this engine…', 'translate-rocket' ) ); ?></span></p>
									<?php endif; ?>
									<?php Guides::engine( (string) $pid ); ?>
									<?php if ( ! empty( $def['guide'] ) ) : ?>
										<details class="trr-ai-guide" style="margin:8px 0;padding:6px 10px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px"<?php echo $has_key ? '' : ' open'; ?>>
											<summary style="cursor:pointer;font-weight:600">&#128273; <?php esc_html_e( 'Get your free key in 2 minutes', 'translate-rocket' ); ?></summary>
											<ol style="margin:6px 0 4px;margin-inline-start:20px">
												<?php foreach ( (array) $def['guide'] as $passo ) : ?>
													<li><?php echo wp_kses( (string) $passo, array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ), 'strong' => array(), 'code' => array() ) ); ?></li>
												<?php endforeach; ?>
											</ol>
										</details>
									<?php endif; ?>
									<?php foreach ( (array) ( $def['fields'] ?? array() ) as $fk => $fdef ) : ?>
										<?php $fval = (string) ( $providers[ $pid ][ $fk ] ?? '' ); ?>
										<?php if ( 'text' === $fdef[0] ) : ?>
											<p style="margin:8px 0 0"><label style="display:block;font-weight:600"><?php echo esc_html( $fdef[1] ); ?></label>
											<input type="text" class="regular-text code" autocomplete="off" name="providers[<?php echo esc_attr( $pid ); ?>][<?php echo esc_attr( $fk ); ?>]" value="<?php echo esc_attr( $fval ); ?>" /></p>
										<?php else : ?>
											<fieldset style="margin:10px 0 0"><legend style="font-weight:600"><?php echo esc_html( $fdef[1] ); ?></legend>
												<?php $fval = '' !== $fval ? $fval : (string) array_key_first( $fdef[2] ); ?>
												<?php foreach ( $fdef[2] as $ov => $ot ) : ?>
													<label style="display:block;margin:4px 0"><input type="radio" name="providers[<?php echo esc_attr( $pid ); ?>][<?php echo esc_attr( $fk ); ?>]" value="<?php echo esc_attr( $ov ); ?>" <?php checked( $fval, $ov ); ?> /> <strong><?php echo esc_html( $ot[0] ); ?></strong> <span class="description">— <?php echo esc_html( $ot[1] ); ?></span></label>
												<?php endforeach; ?>
											</fieldset>
										<?php endif; ?>
									<?php endforeach; ?>
									<?php $trr_ms = 'microsoft' === $pid ? \TranslateRocket\Providers\Registry::get( 'microsoft' ) : null; ?>
									<?php if ( $trr_ms instanceof \TranslateRocket\Providers\MicrosoftProvider ) : ?>
										<p class="description trr-ai-usage" data-provider="microsoft" style="margin-top:8px">&#128202; <?php echo esc_html( $trr_ms->line() ); ?></p>
									<?php endif; ?>
									<?php if ( ! empty( $def['free'] ) ) : ?>
										<p class="description trr-ai-usage" data-provider="<?php echo esc_attr( $pid ); ?>" style="margin-top:8px">&#128202; <?php echo esc_html( \TranslateRocket\Providers\FreeUsage::line( $pid ) ); ?></p>
									<?php endif; ?>
									<?php
									// DeepL exposes its character quota: show a live meter under the key.
									if ( 'deepl' === $pid && $has_key ) :
										$deepl_usage = \TranslateRocket\Providers\DeepLProvider::usage( (string) ( $providers['deepl']['api_key'] ?? '' ) );
										if ( null !== $deepl_usage && $deepl_usage['limit'] > 0 ) :
											$deepl_pct = min( 100, (int) round( $deepl_usage['count'] / $deepl_usage['limit'] * 100 ) );
											?>
											<p class="description" style="margin-top:8px">
												<?php
												/* translators: 1: characters used, 2: character limit, 3: percentage. */
												$deepl_meter = esc_html__( 'Quota this cycle: %1$s of %2$s characters (%3$d%%).', 'translate-rocket' );
												printf(
													$deepl_meter, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- format string escaped above; args escaped below.
													esc_html( Formati::number( $deepl_usage['count'] ) ),
													esc_html( Formati::number( $deepl_usage['limit'] ) ),
													(int) $deepl_pct
												);
												if ( $deepl_pct >= 100 ) {
													echo ' <strong style="color:#b32d2e">' . esc_html__( 'Exhausted — translations fall back to the next provider in your chain.', 'translate-rocket' ) . '</strong>';
												} elseif ( $deepl_pct >= 90 ) {
													echo ' <strong style="color:#996800">' . esc_html__( 'Almost used up.', 'translate-rocket' ) . '</strong>';
												}
												?>
											</p>
											<div style="max-width:340px;height:6px;border-radius:3px;background:#e2e4ee;overflow:hidden">
												<div style="height:100%;width:<?php echo (int) max( 2, $deepl_pct ); ?>%;background:<?php echo esc_attr( $deepl_pct >= 100 ? '#b32d2e' : ( $deepl_pct >= 90 ? '#dba617' : '#4f8dff' ) ); ?>"></div>
											</div>
											<?php
										endif;
									endif;
									?>
									<?php if ( ! empty( $def['signup'] ) ) : ?>
										<p>
											<a class="button button-small" href="<?php echo esc_url( $def['signup'] ); ?>" target="_blank" rel="noopener">
												&#128273;
												<?php
												if ( ! empty( $def['signup_label'] ) ) {
													echo esc_html( (string) $def['signup_label'] );
												} else {
													/* translators: %s: provider name (e.g. OpenAI). */
													printf( esc_html__( 'Get your %s API key ↗', 'translate-rocket' ), esc_html( $def['label'] ) );
												}
												?>
											</a>
										</p>
									<?php endif; ?>
								</td>
							</tr>
							<?php endif; ?>
							<tr>
									<th scope="row"><?php esc_html_e( 'Use this engine', 'translate-rocket' ); ?></th>
									<td>
										<input type="hidden" name="providers[<?php echo esc_attr( $pid ); ?>][use_shown]" value="1" />
										<label><input type="checkbox" name="providers[<?php echo esc_attr( $pid ); ?>][use]" value="1" <?php checked( empty( $settings['providers'][ $pid ]['off'] ) ); ?> /> <?php esc_html_e( 'On', 'translate-rocket' ); ?></label>
										<p class="description"><?php esc_html_e( 'Off: this engine is never used, not even as a fallback, and your key stays saved for later (for example when the account has no credit left).', 'translate-rocket' ); ?></p>
									</td>
								</tr>
							<tr>
									<th scope="row"><?php esc_html_e( 'Fallback priority', 'translate-rocket' ); ?> <?php $this->info( __( 'Optional. Give two or more providers a priority to build a fallback chain: bulk and automatic translation try priority 1 first, and switch to priority 2, 3… whenever one runs out of credit or its key is refused. Providers left on “—” still help: they come after the numbered ones.', 'translate-rocket' ), self::doc( '/features/engine-order/' ) ); ?></th>
									<td>
										<?php $cur_prio = (int) ( $order_prio[ $pid ] ?? 0 ); ?>
										<select name="providers[<?php echo esc_attr( $pid ); ?>][priority]">
											<option value="0" <?php selected( 0, $cur_prio ); ?>><?php esc_html_e( '—', 'translate-rocket' ); ?></option>
											<?php for ( $p = 1; $p <= 5; $p++ ) : ?>
												<option value="<?php echo (int) $p; ?>" <?php selected( $p, $cur_prio ); ?>><?php echo (int) $p; ?></option>
											<?php endfor; ?>
										</select>
										<p class="description"><?php esc_html_e( '1 = try first. Providers with no priority are used only as the active one above.', 'translate-rocket' ); ?></p>
									</td>
								</tr>
							<?php if ( $def['model'] ) : ?>
								<tr<?php echo 'wpai' === $pid ? ' class="trr-adv"' : ''; ?>>
									<th scope="row"><?php esc_html_e( 'Model', 'translate-rocket' ); ?> <?php $this->info( __( 'Optional. The specific AI model to use (e.g. gpt-6-luna). Leave empty for a sensible default.', 'translate-rocket' ) ); ?></th>
									<td>
										<input type="text" class="regular-text" list="trrocket-models-<?php echo esc_attr( $pid ); ?>"
											name="providers[<?php echo esc_attr( $pid ); ?>][model]"
											value="<?php echo esc_attr( (string) ( $providers[ $pid ]['model'] ?? '' ) ); ?>" />
										<?php
										// 22/10/2026 (Federico: «per chi non ne capisce è difficile, nella lista dei modelli metti quale
										// consigli di selezionare»): the recommended model first, marked, with a button that fills it in.
										$rec_model = (string) ( $def['recommended'] ?? '' );
										?>
										<?php if ( '' !== $rec_model ) : ?>
											<p class="trr-consigliato trr-model-rec">
												<?php
												printf(
													/* translators: %s: the recommended AI model, e.g. openai/gpt-oss-120b. */
													esc_html__( 'Recommended: %s', 'translate-rocket' ),
													'<strong><code>' . esc_html( $rec_model ) . '</code></strong>'
												);
												?>
												<button type="button" class="button button-small trr-use-model" data-provider="<?php echo esc_attr( $pid ); ?>" data-model="<?php echo esc_attr( $rec_model ); ?>"><?php esc_html_e( 'Use it', 'translate-rocket' ); ?></button>
											</p>
										<?php endif; ?>
										<?php if ( ! empty( $def['models'] ) ) : ?>
											<datalist id="trrocket-models-<?php echo esc_attr( $pid ); ?>">
												<?php foreach ( array_values( array_unique( array_merge( '' !== $rec_model ? array( $rec_model ) : array(), (array) $def['models'] ) ) ) as $suggested ) : ?>
													<option value="<?php echo esc_attr( $suggested ); ?>"<?php echo $suggested === $rec_model ? ' label="' . esc_attr__( 'recommended', 'translate-rocket' ) . '"' : ''; ?>></option>
												<?php endforeach; ?>
											</datalist>
											<p class="description"><?php esc_html_e( 'Pick a suggested model or type your own. Empty field = the recommended one.', 'translate-rocket' ); ?></p>
										<?php endif; ?>
										<p style="margin-top:6px">
											<button type="button" class="button trr-load-models" data-provider="<?php echo esc_attr( $pid ); ?>">&#8635; <?php esc_html_e( 'Load available models', 'translate-rocket' ); ?></button>
											<select class="trr-models-select" data-provider="<?php echo esc_attr( $pid ); ?>" data-recommended="<?php echo esc_attr( $rec_model ); ?>" style="display:none;margin-left:6px;max-width:280px"></select>
										</p>
										<p class="trr-models-msg" data-provider="<?php echo esc_attr( $pid ); ?>" role="status" aria-live="polite" hidden></p>
										<p class="description"><?php esc_html_e( 'Queries this provider with your key and lists the exact models it can use right now.', 'translate-rocket' ); ?></p>
									</td>
								</tr>
							<?php endif; ?>
						</table>
							<?php // 9/10/2026 (Federico: «per ogni AI un test, senza consumare crediti o pochissimi»): one word, with the saved key. ?>
							<p class="trr-ai-pfoot trr-ai-try-row">
								<input type="text" class="regular-text trr-ai-try-text" maxlength="200" value="<?php echo esc_attr( self::test_sentence( (string) Settings::get()['source_language'] ) ); ?>" aria-label="<?php esc_attr_e( 'Test text', 'translate-rocket' ); ?>">
								<?php
								// 22/10/2026 (Federico: «non capisco da quale lingua a quale lingua lo traduce, si dovrebbe selezionare»).
								$try_src = (string) Settings::get()['source_language'];
								$try_tgt = array_values( array_diff( array_map( 'strval', (array) Settings::get()['target_languages'] ), array( $try_src ) ) );
								?>
								<span class="trr-ai-try-lang"><?php echo esc_html( \TranslateRocket\Languages::label( $try_src ) ); ?> &rarr;
									<select class="trr-ai-try-target" aria-label="<?php esc_attr_e( 'Translate into', 'translate-rocket' ); ?>">
										<?php foreach ( ( $try_tgt ? $try_tgt : array( 'en' === $try_src ? 'it' : 'en' ) ) as $tl ) : ?>
											<option value="<?php echo esc_attr( $tl ); ?>"><?php echo esc_html( \TranslateRocket\Languages::label( $tl ) ); ?></option>
										<?php endforeach; ?>
									</select>
								</span>
								<button type="button" class="button button-small trr-ai-try" data-provider="<?php echo esc_attr( $pid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trrocket_models' ) ); ?>">&#9654; <?php esc_html_e( 'Test this text', 'translate-rocket' ); ?></button>
								<span class="trr-ai-try-out" role="status" aria-live="polite"></span>
								<span class="description trr-ai-try-tip"><?php esc_html_e( 'Uses the saved key and translates only this short text: it costs almost nothing. Save first if you just pasted the key. When it works, the provider gets a green «Tested» tick.', 'translate-rocket' ); ?></span>
							</p>
							<?php if ( 'deepl' === $pid ) : ?>
								<p class="trr-ai-pfoot"><button type="button" class="button button-small trr-deepl-usage">&#128202; <?php esc_html_e( 'Check usage', 'translate-rocket' ); ?></button> <span class="trr-deepl-usage-out description"></span></p>
							<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
					</div>
					<style>.trr-reach.is-ok{color:#1a7f37}.trr-reach.is-region,.trr-reach.is-blocked,.trr-reach.is-net{color:#b32d2e;font-weight:600}.trr-reach.is-down{color:#996800}.trr-reach.is-pending{opacity:.7}</style>
					<script>
					// 15/11/2026: «can my hosting use this engine?», one engine at a time, after the page is drawn.
					( function () {
						var intro = document.querySelector( '.trr-reach-intro' );
						if ( ! intro || ! window.fetch ) { return; }
						var stati = [ 'ok', 'region', 'blocked', 'net', 'down', 'pending' ];
						function metti( riga, stato, testo, dettaglio ) {
							stati.forEach( function ( s ) { riga.classList.remove( 'is-' + s ); } );
							riga.classList.add( 'is-' + stato );
							var vecchi = riga.querySelectorAll( 'details' );
							for ( var k = 0; k < vecchi.length; k++ ) { vecchi[ k ].parentNode.removeChild( vecchi[ k ] ); }
							riga.querySelector( '.trr-reach-text' ).textContent = testo;
							if ( dettaglio && 'ok' !== stato && window.TRRocketDettagli ) { window.TRRocketDettagli( riga, dettaglio ); }
						}
						function chiedi( righe, fresco ) {
							var riga = righe.shift();
							if ( ! riga ) { return; }
							var id = riga.getAttribute( 'data-provider' );
							var corpo = 'action=trrocket_reach&_wpnonce=' + encodeURIComponent( intro.getAttribute( 'data-nonce' ) ) + '&provider=' + encodeURIComponent( id ) + ( fresco ? '&fresh=1' : '' );
							fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo } )
								.then( function ( r ) { if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status ); } return r.json(); } )
								.then( function ( res ) {
									if ( ! res || ! res.success || ! res.data ) { throw new Error( 'no data' ); }
									metti( riga, res.data.state, ( 'ok' === res.data.state ? '✓ ' : '⚠ ' ) + res.data.text, res.data.detail );
									var segno = document.querySelector( '.trr-reach-badge[data-provider="' + id + '"]' );
									if ( segno ) { segno.hidden = ! res.data.badge; segno.querySelector( 'span' ).textContent = res.data.badge || ''; }
								} )
								.catch( function () { metti( riga, 'down', intro.getAttribute( 'data-fail' ), '' ); } )
								.then( function () { chiedi( righe, fresco ); } );
						}
						function parti( selettore, fresco ) {
							var righe = Array.prototype.slice.call( document.querySelectorAll( selettore ) );
							if ( fresco ) { righe.forEach( function ( r ) { metti( r, 'pending', intro.getAttribute( 'data-wait' ), '' ); } ); }
							// two at a time: quick enough, and gentle on a small hosting
							var a = righe.filter( function ( r, i ) { return 0 === i % 2; } ), b = righe.filter( function ( r, i ) { return 1 === i % 2; } );
							chiedi( a, fresco ); chiedi( b, fresco );
						}
						parti( '.trr-reach.is-pending', false );
						intro.querySelector( '.trr-reach-again' ).addEventListener( 'click', function () { parti( '.trr-reach', true ); } );
					} )();
					</script>
					<script>
					( function () {
						// One-word test for each provider (the same check as Diagnostics, where nobody found it).
						document.addEventListener( 'click', function ( ev ) {
							var btn = ev.target.closest ? ev.target.closest( '.trr-ai-try' ) : null;
							if ( ! btn ) { return; }
							var out = btn.parentNode.querySelector( '.trr-ai-try-out' );
							btn.disabled = true;
							out.className = 'trr-ai-try-out is-pending';
							out.textContent = <?php echo wp_json_encode( __( 'Testing…', 'translate-rocket' ) ); ?>;
							var body = 'action=trrocket_test_provider&_wpnonce=' + encodeURIComponent( btn.getAttribute( 'data-nonce' ) ) + '&provider=' + encodeURIComponent( btn.getAttribute( 'data-provider' ) ) + '&text=' + encodeURIComponent( ( btn.parentNode.querySelector( '.trr-ai-try-text' ) || {} ).value || '' ) + '&target=' + encodeURIComponent( ( btn.parentNode.querySelector( '.trr-ai-try-target' ) || {} ).value || '' );
							var spunta = btn.closest( '.trr-ai-provider' ) ? btn.closest( '.trr-ai-provider' ).querySelector( '.trr-ai-tested' ) : null;
							fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body } )
								.then( function ( r ) { if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status ); } return r.json(); } )
								.then( function ( res ) {
									btn.disabled = false;
									var uso = document.querySelector( '.trr-ai-usage[data-provider="' + btn.getAttribute( 'data-provider' ) + '"]' );
									if ( uso && res && res.data && res.data.usage ) { uso.textContent = '📊 ' + res.data.usage; }
									if ( res && res.success && res.data && res.data.sample && res.data.warn ) {
										out.className = 'trr-ai-try-out is-fail';
										if ( spunta ) { spunta.hidden = true; }
										out.textContent = '⚠ «' + ( res.data.source || 'Hello' ) + '» → «' + res.data.sample + '» (' + ( res.data.target || '' ) + ') — ' + res.data.warn;
									} else if ( res && res.success && res.data && res.data.sample ) {
										out.className = 'trr-ai-try-out is-ok';
										if ( spunta ) { spunta.hidden = false; spunta.title = res.data.when || ''; }
										out.textContent = '✓ «' + ( res.data.source || 'Hello' ) + '» → «' + res.data.sample + '» (' + ( res.data.target || '' ) + ')';
									} else {
										out.className = 'trr-ai-try-out is-fail';
										out.textContent = '✗ ' + ( res && res.data && res.data.error ? res.data.error : 'Error' );
										window.TRRocketDettagli( out, res && res.data ? res.data.detail : '' );
										if ( spunta ) { spunta.hidden = true; }
									}
								} )
								.catch( function ( err ) { btn.disabled = false; out.className = 'trr-ai-try-out is-fail'; out.textContent = '✗ ' + window.TRRocketSito.replace( '%s', err && err.message ? err.message : '?' ); } );
						} );
						function apri( card, si ) {
							card.classList.toggle( 'is-folded', ! si );
							var b = card.querySelector( '.trr-ai-fold' );
							if ( b ) { b.setAttribute( 'aria-expanded', si ? 'true' : 'false' ); b.textContent = b.getAttribute( si ? 'data-hide' : 'data-show' ); }
						}
						document.querySelectorAll( '.trr-ai-provider' ).forEach( function ( card ) {
							var b = card.querySelector( '.trr-ai-fold' );
							if ( b ) { b.addEventListener( 'click', function () { apri( card, card.classList.contains( 'is-folded' ) ); } ); }
						} );
						// the gear beside an engine on Translations lands here: its card open, in view (16/10/2026)
						if ( /^#trr-prov-/.test( location.hash ) ) {
							var mia = document.getElementById( location.hash.slice( 1 ) );
							if ( mia ) { apri( mia, true ); setTimeout( function () { mia.scrollIntoView( { block: 'start' } ); }, 150 ); }
						}
						// choosing a provider in «Active provider» opens its card, where its key goes
						var sel = document.getElementById( 'trrocket-active' );
						if ( sel ) {
							sel.addEventListener( 'change', function () {
								var card = document.querySelector( '.trr-ai-provider[data-provider="' + sel.value + '"]' );
								if ( card ) { apri( card, true ); card.scrollIntoView( { block: 'nearest', behavior: 'smooth' } ); }
							} );
						}
					} )();
					</script>

					<h3><?php esc_html_e( 'House style', 'translate-rocket' ); ?> <?php $this->info( __( 'An extra instruction sent with every AI translation, so the wording sounds like you rather than like a dictionary. Tone, formality, words to keep in the original — anything the model should know about your brand.', 'translate-rocket' ) ); ?></h3>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="trr-ai-guidance"><?php esc_html_e( 'Extra instruction for the AI', 'translate-rocket' ); ?></label></th>
								<td>
									<textarea id="trr-ai-guidance" name="ai_guidance" rows="4" class="large-text" maxlength="<?php echo (int) \TranslateRocket\Providers\LlmProvider::GUIDANCE_MAX; ?>" placeholder="<?php esc_attr_e( 'e.g. We are a family-run guesthouse. Keep it warm and informal, use "tu" in Italian, and never translate the name Villa Aurora.', 'translate-rocket' ); ?>"><?php echo esc_textarea( (string) ( $settings['ai_guidance'] ?? '' ) ); ?></textarea>
									<p class="description"><?php
										printf(
											/* translators: %d: maximum number of characters. */
											esc_html__( 'Optional, up to %d characters. Sent with every batch, so keep it short. It never overrides the rules that keep translations lined up with your text.', 'translate-rocket' ),
											(int) \TranslateRocket\Providers\LlmProvider::GUIDANCE_MAX
										);
									?></p>
									<p class="description"><?php esc_html_e( 'Only the AI models can follow this: OpenAI, Claude and Gemini. DeepL and Google Translate are translation APIs with no prompt of their own, so they ignore it.', 'translate-rocket' ); ?></p>
									<?php
									// Better to say it here than to let someone write a house style
									// for DeepL and wonder for a week why nothing changed. The whole
									// fallback chain counts, not just the active provider: with DeepL
									// in front and an AI model behind it, the instruction still gets
									// used on the legs that model handles, so warning would be wrong.
									$attivo = \TranslateRocket\Providers\Registry::active();
									$con_llm = false;
									foreach ( \TranslateRocket\Providers\Registry::ordered() as $uno ) {
										if ( $uno instanceof \TranslateRocket\Providers\LlmProvider ) {
											$con_llm = true;
											break;
										}
									}
									if ( null !== $attivo && ! $con_llm ) {
										?>
										<p class="description" style="color:#8a6100;"><strong><?php
											printf(
												/* translators: %s: name of the translation service in use, e.g. DeepL. */
												esc_html__( 'Your provider right now is %s, so this instruction will be ignored until you switch to one of those.', 'translate-rocket' ),
												esc_html( $attivo->label() )
											);
										?></strong></p>
										<?php
									}
									?>
								</td>
							</tr>
							<?php
							$con_forma = array_values( array_intersect( array_map( 'strtolower', (array) $settings['target_languages'] ), Languages::ADDRESS_FORMS ) );
							if ( $con_forma ) :
								$nomi_lingue = Languages::all();
								?>
							<tr id="trr-address-form">
								<th scope="row"><?php esc_html_e( 'Addressing visitors', 'translate-rocket' ); ?> <?php $this->info( __( 'Some languages have a formal and an informal «you» (German Sie or du, Dutch u or je, Italian Lei or tu). Choose one for each language, or leave the choice to the engine.', 'translate-rocket' ) ); ?></th>
								<td>
									<?php foreach ( $con_forma as $code ) : ?>
										<p><label><span style="display:inline-block;min-width:150px"><?php echo esc_html( (string) ( $nomi_lingue[ $code ][0] ?? $code ) ); ?></span>
										<select name="address_form[<?php echo esc_attr( $code ); ?>]">
											<option value=""><?php esc_html_e( 'As the engine decides', 'translate-rocket' ); ?></option>
											<option value="formal" <?php selected( Languages::address_form( $code ), 'formal' ); ?>><?php esc_html_e( 'formal', 'translate-rocket' ); ?></option>
											<option value="informal" <?php selected( Languages::address_form( $code ), 'informal' ); ?>><?php esc_html_e( 'informal', 'translate-rocket' ); ?></option>
										</select></label></p>
									<?php endforeach; ?>
									<p class="description"><?php esc_html_e( 'Followed by DeepL and the AI models; the free machine translators ignore it. In German and Dutch, WordPress\' own texts use the formal language pack too. Translations already done stay as they are.', 'translate-rocket' ); ?></p>
								</td>
							</tr>
							<?php endif; ?>
						</table>

					<h3><?php esc_html_e( 'Translation memory', 'translate-rocket' ); ?> <?php $this->info( __( 'Every translation is kept. Before sending a sentence to the AI, TranslateRocket looks for the same sentence already translated elsewhere on your site and reuses it for free. Here you choose which of those saved translations the AI may reuse.', 'translate-rocket' ) ); ?></h3>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Reuse saved translations', 'translate-rocket' ); ?></th>
								<td>
									<?php
									$riuso = \TranslateRocket\Translator::reuse_mode();
									$scelte = array(
										'all'        => array( __( 'All of them', 'translate-rocket' ), __( 'The cheapest: a sentence already translated is never paid for twice.', 'translate-rocket' ) ),
										'no_browser' => array( __( 'All except free machine translations (browser translator and free engines)', 'translate-rocket' ), __( 'Recommended when you move from free machine translation (the Chrome/Edge translator, or the free engines of TranslateRocket Labs) to an AI: repeated sentences (menus, footer, buttons) get the AI quality too. Your own edits and imported translations are still reused.', 'translate-rocket' ) ),
										'none'       => array( __( 'None', 'translate-rocket' ), __( 'The AI translates every sentence it is asked for. Glossary terms still apply.', 'translate-rocket' ) ),
									);
									foreach ( $scelte as $val => $testi ) :
										?>
										<p><label><input type="radio" name="reuse_mode" value="<?php echo esc_attr( $val ); ?>" <?php checked( $riuso, $val ); ?> /> <strong><?php echo esc_html( $testi[0] ); ?></strong></label><br /><span class="description"><?php echo esc_html( $testi[1] ); ?></span></p>
										<?php
									endforeach;
									?>
									<p class="description"><?php esc_html_e( 'This only decides what the AI may copy instead of translating. Translations already on your pages stay as they are, and the free browser translator always reuses everything.', 'translate-rocket' ); ?></p>
								</td>
							</tr>
						</table>

					<h3><?php esc_html_e( 'Usage &amp; limits', 'translate-rocket' ); ?> <?php $this->info( __( 'Protect your API spend: cap how many characters are sent to the AI each day, and keep crawlers from triggering paid translation.', 'translate-rocket' ), self::doc( '/features/bot-shield/' ) ); ?></h3>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="trr-ai-limit"><?php esc_html_e( 'Daily character limit', 'translate-rocket' ); ?></label> <?php $this->info( __( 'A safety cap on how many characters can be sent to the AI per day. When the cap is reached, AI translation stops until tomorrow (manual and copy-paste still work). 0 means no limit.', 'translate-rocket' ), self::doc( '/features/bot-shield/' ) ); ?></th>
								<td>
									<input type="number" min="0" step="1000" id="trr-ai-limit" name="ai_daily_limit" value="<?php echo (int) ( $settings['ai_daily_limit'] ?? 0 ); ?>" class="regular-text" />
									<p class="description">
										<?php
										printf(
											/* translators: %s: number of characters used today. */
											esc_html__( '0 = unlimited. Used today: %s characters.', 'translate-rocket' ),
											'<strong>' . esc_html( Formati::number( \TranslateRocket\AiUsage::used_today() ) ) . '</strong>'
										);
										?>
									</p>
									<?php $this->consigliato( __( '0 with the free engines; with a paid key, a cap that fits your plan', 'translate-rocket' ) ); ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="trr-ai-batch"><?php esc_html_e( 'Sentences per request', 'translate-rocket' ); ?></label> <?php $this->info( __( 'How many sentences go to the AI in one request. Automatic uses the size that suits each provider. Choose fewer when the provider is slow or far from your server, or when you see timeouts or gateway errors (502, 504, 524): each request is then shorter. More sentences per request is faster on a quick connection.', 'translate-rocket' ) ); ?></th>
								<td>
									<select id="trr-ai-batch" name="ai_batch">
										<option value="0" <?php selected( (int) ( $settings['ai_batch'] ?? 0 ), 0 ); ?>><?php esc_html_e( 'Automatic', 'translate-rocket' ); ?></option>
										<?php foreach ( array( 5, 10, 20, 50 ) as $trr_n ) : ?>
											<option value="<?php echo (int) $trr_n; ?>" <?php selected( (int) ( $settings['ai_batch'] ?? 0 ), $trr_n ); ?>><?php echo (int) $trr_n; ?></option>
										<?php endforeach; ?>
									</select>
									<?php $this->consigliato( __( 'Automatic', 'translate-rocket' ) ); ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Usage this period', 'translate-rocket' ); ?> <?php $this->info( __( 'How much AI translation you’ve used since the counter started — to keep an eye on your provider spend. Reset it whenever you like, or set a monthly reset day below to match your billing.', 'translate-rocket' ) ); ?></th>
								<td>
									<?php $u = \TranslateRocket\AiUsage::usage(); ?>
									<p style="margin:0 0 8px;font-size:14px">
										<strong><?php echo esc_html( Formati::number( (int) $u['chars'] ) ); ?></strong> <?php esc_html_e( 'characters', 'translate-rocket' ); ?>
										&nbsp;·&nbsp; <strong><?php echo esc_html( Formati::number( (int) $u['requests'] ) ); ?></strong> <?php esc_html_e( 'requests', 'translate-rocket' ); ?>
										&nbsp;<span class="description"><?php
										printf(
											/* translators: %s: start date of the current usage period. */
											esc_html__( '(since %s)', 'translate-rocket' ),
											esc_html( Formati::date( (int) strtotime( $u['since'] . ' UTC' ) ) )
										);
										?></span>
									</p>
									<button type="submit" name="trr_ai_reset" value="1" class="button" onclick="return confirm(<?php echo esc_attr( (string) wp_json_encode( __( 'Reset the usage counter to zero?', 'translate-rocket' ) ) ); ?>)"><?php esc_html_e( 'Reset counter', 'translate-rocket' ); ?></button>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Saved by reuse', 'translate-rocket' ); ?> <?php $this->info( __( 'When the same text appears again — on another page, as an image alt, as an interface string, or as a glossary term — TranslateRocket copies the translation you already have instead of paying the AI to translate it again. This is what that translation memory has kept in your pocket.', 'translate-rocket' ) ); ?></th>
								<td>
									<?php
									$sv  = \TranslateRocket\Savings::totals();
									$est = \TranslateRocket\Savings::estimate( (int) $sv['chars'] );
									?>
									<p style="margin:0;font-size:14px">
										<strong style="color:#1a7a33">&asymp; <?php echo esc_html( Formati::euro( (float) $est['eur'] ) ); ?></strong>
										&nbsp;·&nbsp; <strong><?php echo esc_html( Formati::number( (int) $sv['chars'] ) ); ?></strong> <?php esc_html_e( 'characters', 'translate-rocket' ); ?>
										&nbsp;·&nbsp; <strong><?php echo esc_html( Formati::number( (int) $sv['strings'] ) ); ?></strong> <?php esc_html_e( 'strings translated for free', 'translate-rocket' ); ?>
									</p>
									<p class="description">
										<?php
										printf(
											/* translators: %s: AI provider name the price estimate refers to. */
											esc_html__( 'Estimate at %s list prices — your real saving depends on your plan.', 'translate-rocket' ),
											esc_html( $est['provider'] )
										);
										?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="trr-ai-reset-day"><?php esc_html_e( 'Monthly reset day', 'translate-rocket' ); ?></label> <?php $this->info( __( 'Day of the month the usage counter restarts on its own (e.g. your provider’s billing date). 0 = never reset automatically.', 'translate-rocket' ) ); ?></th>
								<td>
									<input type="number" min="0" max="31" id="trr-ai-reset-day" name="ai_reset_day" value="<?php echo (int) ( $settings['ai_reset_day'] ?? 0 ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( '0 = manual only. 1–31 = reset on that day each month (shorter months use their last day).', 'translate-rocket' ); ?></p>
									<?php $this->consigliato( __( 'the day your plan renews; 0 if you use only free engines', 'translate-rocket' ) ); ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Crawlers', 'translate-rocket' ); ?> <?php $this->info( __( 'Search engines and other bots visit your pages all the time. Their visits never start an AI translation, so they never cost you anything.', 'translate-rocket' ), self::doc( '/features/bot-shield/' ) ); ?></th>
								<td>
									<?php
									// 21/10/2026: the checkbox was saved but read by nothing — a visit, from a person or a bot, never
									// starts an AI translation (only an administrator's button, or Labs on its own schedule). A switch
									// that does nothing is a promise we do not keep: now it says what is true. The setting is kept
									// (hidden) so nothing changes for whoever reads it.
									?>
									<input type="hidden" name="ai_block_bots" value="1" />
									<p style="margin:0"><span class="dashicons dashicons-yes" style="color:#00a32a" aria-hidden="true"></span> <?php esc_html_e( 'Always protected: a visit, from a person or a bot, never starts an AI translation. Only your buttons, or Labs on its own schedule, send text to an engine.', 'translate-rocket' ); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Save AI settings', 'translate-rocket' ) ); ?>
				</div>
			</form>

			<?php
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only which message to show.
			$trr_tone = isset( $_GET['tone'] ) ? sanitize_key( wp_unslash( $_GET['tone'] ) ) : '';
			if ( 'error' === $trr_tone ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'The site could not be read:', 'translate-rocket' ) . ' ' . esc_html( isset( $_GET['tone_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( (string) $_GET['tone_msg'] ) ) ) : '' ) . '</p></div>'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			} elseif ( 'applied' === $trr_tone ) {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'The new style is in use: it is in House style above, the names in Exclusions.', 'translate-rocket' ) . '</p></div>';
			}
			// phpcs:enable
			?>
			<div class="trrocket-card" style="max-width:none">
				<?php \TranslateRocket\ToneAdvisor::render( current_user_can( 'manage_options' ) ); ?>
			</div>

			<?php if ( ! empty( $targets ) ) : ?>
				<div class="trrocket-card" style="max-width:none">
					<h2><?php esc_html_e( 'Bulk auto-translate', 'translate-rocket' ); ?> <?php $this->info( __( 'Fill in every missing string for a language at once with the active AI provider. You can refine any result by hand afterwards.', 'translate-rocket' ) ); ?></h2>
					<p class="description"><?php esc_html_e( 'Translate every missing string for a language with the active provider.', 'translate-rocket' ); ?></p>
					<table class="widefat striped trr-progress-table" style="margin-top:8px">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Language', 'translate-rocket' ); ?></th>
								<th style="width:45%"><?php esc_html_e( 'Progress', 'translate-rocket' ); ?></th>
								<th><?php esc_html_e( 'Missing', 'translate-rocket' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $targets as $code ) :
								$stats = Strings::language_stats( $code );
								$det   = (int) $stats['detected'];
								$miss  = (int) $stats['missing'];
								$done  = $det - $miss;
								?>
								<tr>
									<td><?php echo wp_kses( self::lang_html( (string) $code ), \TranslateRocket\Kses::html_rules() ); ?></td>
									<td><?php echo wp_kses( $this->progress_bar( $done, $det, true ) , \TranslateRocket\Kses::html_rules() ); ?></td>
									<td data-label="<?php esc_attr_e( 'Missing', 'translate-rocket' ); ?>"><strong><?php echo (int) $miss; ?></strong></td>
									<td>
										<form method="post" action="" style="margin:0">
											<?php wp_nonce_field( 'trrocket_auto_translate', 'trrocket_auto_nonce' ); ?>
											<input type="hidden" name="lang" value="<?php echo esc_attr( $code ); ?>" />
											<button type="submit" class="button button-primary" <?php disabled( 0 === $miss ); ?>>
												<?php
												printf(
													/* translators: %d: missing count. */
													esc_html__( 'Translate %d missing', 'translate-rocket' ),
													(int) $miss
												);
												?>
											</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php $this->render_keep_as_is( $targets ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 4/11/2026 (Federico: «show everything not translated, and at some point accept it as it is»): what is still
	 * missing, sentence by sentence, with «Keep as it is». A kept sentence shows its original in every language and
	 * stops counting as missing; «Translate again» undoes it.
	 *
	 * @param string[] $targets Languages.
	 */
	private function render_keep_as_is( array $targets ): void {
		// 17/12/2026 (Federico: «metterne tipo 100 e poi load more»): both lists drew 300 rows at once and never the
		// 301st; now 100, and «Load more» asks the server for the next 100 (ajax_more_rows → keep_block()).
		$b_manca  = self::keep_block( 'missing', $targets, 0 );
		$n_tenute = Strings::kept_count();
		$b_tenute = $n_tenute > 0 ? self::keep_block( 'kept', $targets, 0 ) : array();
		if ( '' === $b_manca['html'] && 0 === $n_tenute ) {
			return;
		}
		?>
		<div class="trrocket-card" id="trr-keep" style="max-width:none">
			<h2><?php esc_html_e( 'Still to translate', 'translate-rocket' ); ?> <?php $this->info( __( 'Every sentence that is still without a translation, with the languages it misses. Some are better left as they are: a code sample, a product code, a name, an address. «Keep as they are» shows the original in those languages and stops counting it as missing, so the progress can reach 100%. Translations already made are never touched. «Translate the selected again» undoes it.', 'translate-rocket' ) ); ?></h2>
			<?php if ( isset( $_GET['kept'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: number of sentences. */
					printf( esc_html__( 'Kept as they are: %d.', 'translate-rocket' ), absint( $_GET['kept'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['unkept'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: number of sentences. */
					printf( esc_html__( 'Back to translate: %d.', 'translate-rocket' ), absint( $_GET['unkept'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( '' === $b_manca['html'] ) : ?>
				<p><?php esc_html_e( 'Nothing is missing: every sentence has a translation or is kept as it is.', 'translate-rocket' ); ?></p>
			<?php else : ?>
				<details>
					<summary style="cursor:pointer">
						<?php
						if ( $b_manca['more'] ) {
							/* translators: %d: number of sentences shown. */
							printf( esc_html__( 'See the first %d sentences still to translate', 'translate-rocket' ), (int) self::MORE_BLOCK );
						} else {
							/* translators: %d: number of sentences. */
							printf( esc_html__( 'Sentences still to translate: %d — see the list', 'translate-rocket' ), (int) $b_manca['next'] );
						}
						?>
					</summary>
					<form method="post" action="">
						<?php wp_nonce_field( 'trrocket_keep_as_is', 'trrocket_keep_nonce' ); ?>
						<table class="widefat striped" style="margin-top:8px">
							<thead><tr>
								<td class="check-column"><input type="checkbox" onclick="var c=this.checked;this.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(function(x){x.checked=c;});" aria-label="<?php esc_attr_e( 'Select all', 'translate-rocket' ); ?>" /></td>
								<th><?php esc_html_e( 'Sentence', 'translate-rocket' ); ?></th>
								<th><?php esc_html_e( 'Missing in', 'translate-rocket' ); ?></th>
							</tr></thead>
							<tbody id="trr-keep-missing"<?php echo self::more_attrs( 'missing', array(), $b_manca ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_attrs(). ?>>
								<?php echo $b_manca['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in keep_row(). ?>
							</tbody>
						</table>
						<?php echo self::more_bar( 'trr-keep-missing' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_bar(). ?>
						<p>
							<button type="submit" name="keep" value="selected" class="button"><?php esc_html_e( 'Keep the selected as they are', 'translate-rocket' ); ?></button>
							<button type="submit" name="keep" value="all" class="button" onclick="return confirm(this.getAttribute('data-q'));" data-q="<?php esc_attr_e( 'Keep every sentence still missing as it is, in every language? You can undo it below.', 'translate-rocket' ); ?>"><?php esc_html_e( 'Keep all as they are', 'translate-rocket' ); ?></button>
						</p>
					</form>
				</details>
			<?php endif; ?>

			<?php if ( $n_tenute > 0 ) : ?>
				<details style="margin-top:10px">
					<summary style="cursor:pointer">
						<?php
						/* translators: %d: number of sentences. */
						printf( esc_html__( 'Sentences kept as they are: %d — see the list', 'translate-rocket' ), (int) $n_tenute );
						?>
					</summary>
					<form method="post" action="">
						<?php wp_nonce_field( 'trrocket_keep_as_is', 'trrocket_keep_nonce' ); ?>
						<table class="widefat striped" style="margin-top:8px">
							<thead><tr>
								<td class="check-column"><input type="checkbox" onclick="var c=this.checked;this.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(function(x){x.checked=c;});" aria-label="<?php esc_attr_e( 'Select all', 'translate-rocket' ); ?>" /></td>
								<th><?php esc_html_e( 'Sentence', 'translate-rocket' ); ?></th>
								<th><?php esc_html_e( 'Kept in', 'translate-rocket' ); ?></th>
							</tr></thead>
							<tbody id="trr-keep-kept"<?php echo self::more_attrs( 'kept', array(), $b_tenute ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_attrs(). ?>>
								<?php echo $b_tenute['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in keep_row(). ?>
							</tbody>
						</table>
						<?php echo self::more_bar( 'trr-keep-kept' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_bar(). ?>
						<p><button type="submit" name="keep" value="undo" class="button"><?php esc_html_e( 'Translate the selected again', 'translate-rocket' ); ?></button></p>
					</form>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One block of «Still to translate» (missing) or «Sentences kept as they are» (kept): 100 rows from $offset.
	 *
	 * @param string   $list    'missing' or 'kept'.
	 * @param string[] $targets Languages.
	 * @return array{html:string,next:int,total:int,more:bool}
	 */
	private static function keep_block( string $list, array $targets, int $offset ): array {
		if ( 'kept' === $list ) {
			$righe = Strings::kept_as_is( self::MORE_BLOCK, $offset );
			$total = Strings::kept_count();
			$more  = $offset + count( $righe ) < $total;
		} else {
			// One more than shown says whether there is a next block, without counting every missing sentence.
			$righe = Strings::missing_anywhere( $targets, self::MORE_BLOCK + 1, $offset );
			$more  = count( $righe ) > self::MORE_BLOCK;
			$righe = array_slice( $righe, 0, self::MORE_BLOCK );
			$total = $more ? -1 : $offset + count( $righe );
		}
		$html = '';
		foreach ( $righe as $r ) {
			$html .= self::keep_row( $r, $targets, 'kept' === $list );
		}
		return array(
			'html'  => $html,
			'next'  => $offset + count( $righe ),
			'total' => $total,
			'more'  => $more,
		);
	}

	/**
	 * One row of the two lists above.
	 *
	 * @param array{id:int,original:string,langs:string[]} $r       The sentence.
	 * @param string[]                                       $targets Languages.
	 */
	private static function keep_row( array $r, array $targets, bool $kept ): string {
		// Shown as text, tags included (a code sample must be seen to be judged); only the numbered marks of links go.
		$t   = trim( (string) preg_replace( '#</?\d{1,3}/?>#', '', (string) $r['original'] ) );
		$t   = mb_strlen( $t ) > 220 ? mb_substr( $t, 0, 220 ) . '…' : $t;
		$all = $kept ? count( $r['langs'] ) >= count( $targets ) : count( $r['langs'] ) === count( $targets );
		return '<tr><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $r['id'] . '" /></th>'
			. '<td><code style="white-space:pre-wrap;word-break:break-word">' . esc_html( $t ) . '</code></td>'
			. '<td>' . esc_html( $all ? __( 'all languages', 'translate-rocket' ) : strtoupper( implode( ', ', $r['langs'] ) ) ) . '</td></tr>';
	}

	/**
	 * The «Keep as it is» / «Translate again» buttons.
	 */
	public function maybe_keep_as_is(): void {
		if ( ! isset( $_POST['trrocket_keep_nonce'], $_POST['keep'] ) || wp_doing_ajax() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_keep_nonce'] ) ), 'trrocket_keep_as_is' ) ) {
			return;
		}
		$targets = (array) Settings::get()['target_languages'];
		$cosa    = sanitize_key( wp_unslash( $_POST['keep'] ) );
		$ids     = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$args    = array( 'page' => 'translate-rocket-ai' );
		if ( 'undo' === $cosa ) {
			Strings::unkeep( $ids );
			$args['unkept'] = count( array_filter( $ids ) );
		} else {
			$manca = Strings::missing_anywhere( $targets, 100000 );
			if ( 'all' !== $cosa ) {
				$scelte = array_flip( $ids );
				$manca  = array_filter( $manca, static function ( $r ) use ( $scelte ) {
					return isset( $scelte[ $r['id'] ] );
				} );
			}
			Strings::keep_as_is( wp_list_pluck( $manca, 'id' ), $targets );
			$args['kept'] = count( $manca );
		}
		\TranslateRocket\Cache::flush();
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) . '#trr-keep' );
		exit;
	}

	/**
	 * Save the exclusion rules (paths, selectors, strings).
	 */
	public function maybe_save_exclusions(): void {
		if ( ! isset( $_POST['trrocket_exclusions_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_exclusions_nonce'] ) ), 'trrocket_save_exclusions' ) ) {
			return;
		}

		\TranslateRocket\Cache::flush(); // Exclusions change what gets translated.

		$lines = static function ( string $field ): array {
			$raw = isset( $_POST[ $field ] ) ? (string) wp_unslash( $_POST[ $field ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; each line sanitized below.
			$out = array();
			foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
				$line = trim( sanitize_text_field( $line ) );
				if ( '' !== $line ) {
					$out[] = $line;
				}
			}
			return array_values( array_unique( $out ) );
		};

		$settings                      = Settings::get();
		$settings['exclude_paths']     = $lines( 'exclude_paths' );
		$settings['exclude_selectors'] = $lines( 'exclude_selectors' );
		$settings['exclude_strings']   = $lines( 'exclude_strings' );
		$settings['review_note']       = ! empty( $_POST['review_note'] );

		// Glossary: one "source = translation" list per target language.
		$glossary = array();
		foreach ( (array) ( $settings['target_languages'] ?? array() ) as $lang ) {
			$lang = sanitize_key( $lang );
			$raw  = isset( $_POST[ 'glossary_' . $lang ] ) ? (string) wp_unslash( $_POST[ 'glossary_' . $lang ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$terms = array();
			foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
				$line = trim( $line );
				$pos  = strpos( $line, '=' );
				if ( '' === $line || false === $pos ) {
					continue;
				}
				$src = trim( sanitize_text_field( substr( $line, 0, $pos ) ) );
				$trg = trim( sanitize_text_field( substr( $line, $pos + 1 ) ) );
				if ( '' !== $src && '' !== $trg ) {
					$terms[ $src ] = $trg;
				}
			}
			if ( ! empty( $terms ) ) {
				$glossary[ $lang ] = $terms;
			}
			delete_transient( 'trrocket_map_' . $lang ); // refresh the cached map.
		}
		$settings['glossary'] = $glossary;
		Settings::update( $settings );
		\TranslateRocket\Cache::flush();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'translate-rocket-exclusions',
					'saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * 1.8.20: «Translate again the sentences that contain them» (Words & phrases, Glossary), and its undo.
	 */
	public function maybe_retranslate_terms(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// 23/10/2026 (piflarnakupuje.top, 14 languages, ~10,000 pages: «Request Timeout»): the work goes in steps of a few
		// seconds; between them a light page shows how far it got and goes on by itself.
		if ( isset( $_GET['trrocket_terms_undo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below.
			$b = sanitize_key( wp_unslash( $_GET['trrocket_terms_undo'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'trrocket_terms_undo_' . $b );
			$r = \TranslateRocket\TermRetranslate::undo_step( $b );
			if ( ! $r['done'] ) {
				// 24/10/2026: not wp_nonce_url() — it returns the address escaped for HTML («&amp;»): used as the next address,
				// the step lost «trrocket_terms_undo» and Undo stopped after the first step (12,754 of 42,000 left on the bench).
				self::terms_progress( add_query_arg( array( 'page' => 'translate-rocket-exclusions', 'trrocket_terms_undo' => $b, '_wpnonce' => wp_create_nonce( 'trrocket_terms_undo_' . $b ) ), admin_url( 'admin.php' ) ), $r['percent'], $r['restored'] );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'translate-rocket-exclusions', 'terms_undone' => (string) $r['restored'] ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$go = isset( $_POST['trrocket_terms_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_terms_nonce'] ) ), 'trrocket_retranslate_terms' );
		if ( $go ) {
			\TranslateRocket\TermRetranslate::start();
		} elseif ( ! ( isset( $_GET['trrocket_terms_step'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['trrocket_terms_step'] ) ), 'trrocket_terms_step' ) ) ) {
			return;
		}
		$r = \TranslateRocket\TermRetranslate::step();
		if ( ! $r['done'] ) {
			self::terms_progress( add_query_arg( array( 'page' => 'translate-rocket-exclusions', 'trrocket_terms_step' => wp_create_nonce( 'trrocket_terms_step' ) ), admin_url( 'admin.php' ) ), $r['percent'], $r['sentences'] );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'translate-rocket-exclusions', 'terms_reset' => (string) $r['sentences'], 'terms_langs' => (string) $r['languages'], 'terms_batch' => $r['batch'] ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Between two steps of «Translate again»: a light page with the progress, which goes on by itself.
	 *
	 * @param string $next    Address of the next step.
	 * @param int    $percent How far.
	 * @param int    $count   Sentences so far.
	 */
	public static function terms_progress( string $next, int $percent, int $count ): void { // public: also the import of ExternalAiPage (1.8.21)
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		$url = esc_url( $next );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta http-equiv="refresh" content="1;url=' . $url . '"><title>TranslateRocket</title>'
			. '<style>body{font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f0f0f1;color:#1d2327;display:flex;align-items:center;justify-content:center;min-height:90vh;margin:0}'
			. '.b{background:#fff;padding:28px 32px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.1);max-width:440px;width:90%}.t{height:10px;background:#dcdcde;border-radius:5px;overflow:hidden;margin:14px 0}.t i{display:block;height:100%;background:#2271b1}</style></head><body><div class="b">'
			. '<strong>' . esc_html__( 'Working through your translations…', 'translate-rocket' ) . '</strong>'
			. '<div class="t"><i style="width:' . (int) $percent . '%"></i></div>'
			/* translators: 1: percent done, 2: number of sentences. */
			. '<p>' . esc_html( sprintf( __( '%1$d%% — %2$d sentences so far. Keep this page open: it goes on by itself.', 'translate-rocket' ), $percent, $count ) ) . '</p>'
			. '<p><a href="' . $url . '">' . esc_html__( 'Continue', 'translate-rocket' ) . '</a></p>'
			. '</div><script>setTimeout(function(){location.replace(' . wp_json_encode( $next ) . ');},300);</script></body></html>';
		exit;
	}

	/**
	 * Render the Exclusions page.
	 */
	public function render_exclusions_page(): void {
		$settings = Settings::get();
		$box      = static function ( $list ): string {
			return implode( "\n", (array) $list );
		};
		?>
		<div class="wrap trrocket-wrap">
			<?php self::header( 'translate-rocket-exclusions' ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Exclusions', 'translate-rocket' ); ?></h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Exclusions saved.', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>
			<?php
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
			if ( isset( $_GET['terms_reset'] ) ) :
				$trr_n = (int) $_GET['terms_reset'];
				$trr_b = isset( $_GET['terms_batch'] ) ? sanitize_key( wp_unslash( $_GET['terms_batch'] ) ) : '';
				?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					if ( $trr_n > 0 ) {
						printf(
							/* translators: 1: number of sentences, 2: number of languages. */
							esc_html__( '%1$d sentences in %2$d languages are back to «missing»: translate them with «Translate all missing» on the Translations screen, or let Labs do it.', 'translate-rocket' ),
							(int) $trr_n,
							isset( $_GET['terms_langs'] ) ? (int) $_GET['terms_langs'] : 0
						);
						echo ' <a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-strings' ) ) . '">' . esc_html__( 'Open Translations', 'translate-rocket' ) . '</a>';
						if ( '' !== $trr_b ) {
							echo ' · <a href="' . esc_url( wp_nonce_url( add_query_arg( 'trrocket_terms_undo', $trr_b, admin_url( 'admin.php?page=translate-rocket-exclusions' ) ), 'trrocket_terms_undo_' . $trr_b ) ) . '">' . esc_html__( 'Undo', 'translate-rocket' ) . '</a>';
						}
					} else {
						esc_html_e( 'Every translated sentence already respects your names and glossary: nothing to translate again.', 'translate-rocket' );
					}
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['terms_undone'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: translations put back. */
					printf( esc_html__( 'Undone: %d translations are back as they were.', 'translate-rocket' ), (int) $_GET['terms_undone'] );
					?>
				</p></div>
			<?php endif; ?>
			<?php // phpcs:enable ?>
			<p class="trrocket-tagline"><?php esc_html_e( 'Keep parts of your site in the original language. One entry per line.', 'translate-rocket' ); ?></p>

			<form method="post" action="">
				<?php wp_nonce_field( 'trrocket_save_exclusions', 'trrocket_exclusions_nonce' ); ?>

				<div class="trrocket-card">
					<h2><?php esc_html_e( 'Pages (URL paths)', 'translate-rocket' ); ?> <?php $this->info( __( 'Paths that are never translated. Use * as a wildcard, e.g. /checkout/* or /my-account/*.', 'translate-rocket' ) ); ?></h2>
					<textarea name="exclude_paths" rows="5" class="large-text code" placeholder="/checkout/*&#10;/cart/&#10;/my-account/*"><?php echo esc_textarea( $box( $settings['exclude_paths'] ?? array() ) ); ?></textarea>
				</div>

				<div class="trrocket-card">
					<h2><?php esc_html_e( 'Elements (CSS selectors)', 'translate-rocket' ); ?> <?php $this->info( __( 'Elements left untranslated. Simple selectors only: a tag (code), a class (.notranslate) or an id (#brand).', 'translate-rocket' ) ); ?></h2>
					<textarea name="exclude_selectors" rows="5" class="large-text code" placeholder=".notranslate&#10;#site-title&#10;code"><?php echo esc_textarea( $box( $settings['exclude_selectors'] ?? array() ) ); ?></textarea>
				</div>

				<div class="trrocket-card">
					<h2><?php esc_html_e( 'Words &amp; phrases', 'translate-rocket' ); ?> <?php $this->info( __( 'Names that must stay as they are, such as your brand or product names. A text that is only the name is never translated; inside a sentence, DeepL, Google Cloud and the AI models are told to leave the name unchanged.', 'translate-rocket' ) ); ?></h2>
					<textarea name="exclude_strings" rows="6" class="large-text code" placeholder="TranslateRocket&#10;WordPress&#10;WooCommerce"><?php echo esc_textarea( $box( $settings['exclude_strings'] ?? array() ) ); ?></textarea>
					<?php $trr_dom = \TranslateRocket\NoTranslate::site_names(); ?>
					<?php if ( ! empty( $trr_dom ) ) : ?>
						<p class="description" id="trr-keep-domain">
							<?php
							/* translators: %s: the site's address, such as example.com. */
							printf( esc_html__( 'Kept as it is automatically, no need to write it: your site\'s address (%s).', 'translate-rocket' ), '<code>' . esc_html( $trr_dom[0] ) . '</code>' );
							?>
						</p>
					<?php endif; ?>
				</div>

				<div class="trrocket-card" id="trr-review-note">
					<h2><?php esc_html_e( 'Reviews and comments', 'translate-rocket' ); ?> <?php $this->info( __( 'The names of the people who write reviews and comments are never translated. With this option, a small line under each translated review says that it was translated automatically, and a button shows the original words. A translation you corrected yourself only gets the button. It works with WordPress comments, WooCommerce, Site Reviews and Customer Reviews for WooCommerce.', 'translate-rocket' ) ); ?></h2>
					<label><input type="checkbox" name="review_note" value="1" <?php checked( ! empty( $settings['review_note'] ) ); ?> /> <?php esc_html_e( 'Show “Translated automatically” and “Show original” under translated reviews', 'translate-rocket' ); ?></label>
				</div>

				<?php
				$gloss   = (array) ( $settings['glossary'] ?? array() );
				$targets = array_values( array_filter( (array) ( $settings['target_languages'] ?? array() ), static function ( $t ) use ( $settings ) {
					return (string) $t !== (string) ( $settings['source_language'] ?? '' );
				} ) );
				?>
				<div class="trrocket-card">
					<h2><?php esc_html_e( 'Glossary', 'translate-rocket' ); ?> <?php $this->info( __( 'Force a fixed translation for a term, everywhere it appears. One “source = translation” per line. Overrides AI/manual translations for an exact match — great for brand wording, product names or terms that must read the same across the whole site.', 'translate-rocket' ) ); ?></h2>
					<?php if ( empty( $targets ) ) : ?>
						<p class="description"><?php esc_html_e( 'Add a target language first (Languages tab) to define glossary terms.', 'translate-rocket' ); ?></p>
					<?php else : ?>
						<?php foreach ( $targets as $lang ) :
							$one = ( isset( $gloss[ $lang ] ) && is_array( $gloss[ $lang ] ) ) ? $gloss[ $lang ] : array();
							$txt = '';
							foreach ( $one as $src => $trg ) {
								$txt .= $src . ' = ' . $trg . "\n";
							}
							?>
							<p class="trr-gloss-lang"><strong><?php echo esc_html( \TranslateRocket\Languages::label( (string) $lang ) ); ?></strong> <code>/<?php echo esc_html( (string) $lang ); ?>/</code></p>
							<textarea name="glossary_<?php echo esc_attr( (string) $lang ); ?>" rows="4" class="large-text code" placeholder="Book now = <?php echo esc_attr( 'it' === $lang ? 'Prenota ora' : '…' ); ?>&#10;Checkout = <?php echo esc_attr( 'it' === $lang ? 'Cassa' : '…' ); ?>"><?php echo esc_textarea( rtrim( $txt ) ); ?></textarea>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<?php submit_button( __( 'Save exclusions', 'translate-rocket' ) ); ?>
			</form>
			<form method="post" action="" class="trrocket-card" id="trr-terms-again">
				<?php wp_nonce_field( 'trrocket_retranslate_terms', 'trrocket_terms_nonce' ); ?>
				<h2><?php esc_html_e( 'Apply them to the sentences already translated', 'translate-rocket' ); ?> <?php $this->info( __( 'New names and glossary terms are used for the sentences translated from now on. Sentences already translated keep their translation, and scanning the pages again does not change them. This finds, in every language, only the translated sentences where a name was translated or a glossary term does not use its fixed translation, and puts them back to «missing» — then «Translate all missing» (or Labs) translates them again with the new rules. Save the lists first. One link undoes it.', 'translate-rocket' ) ); ?></h2>
				<p class="description"><?php esc_html_e( 'Only the sentences that disagree with the names and the glossary above are translated again — not whole pages.', 'translate-rocket' ); ?></p>
				<?php
				// 9/11/2026 (piflarnakupuje.top: «is glossary not working? not changing words but taking out whole sentences
				// already translated»): a glossary term inside a sentence is followed only by an AI engine (it gets the terms
				// with the text). Google, DeepL and the browser's translator get the sentence alone, so the sentences put back
				// to «missing» came back without the terms. Said here, before the click.
				$trr_gl = array_filter( (array) ( $settings['glossary'] ?? array() ) );
				$trr_en = \TranslateRocket\Providers\Registry::active();
				if ( $trr_gl && ! ( $trr_en instanceof \TranslateRocket\Providers\LlmProvider ) ) :
					?>
					<div class="notice notice-warning inline" id="trr-terms-engine"><p>
						<?php
						printf(
							/* translators: %s: name of the translation engine. */
							esc_html__( 'Your engine (%s) does not follow glossary terms inside a sentence: only AI engines do (OpenAI, Claude, Gemini, Groq, OpenRouter, Cloudflare). The sentences put back to «missing» would come back without your terms. Choose an AI engine first, or correct single sentences in the visual editor. A text that is exactly a glossary term (a button, a menu item) uses your translation with any engine.', 'translate-rocket' ),
							esc_html( $trr_en ? $trr_en->label() : __( 'the browser\'s translator', 'translate-rocket' ) )
						);
						?>
					</p></div>
				<?php endif; ?>
				<?php submit_button( __( 'Translate again the sentences that contain them', 'translate-rocket' ), 'secondary', 'submit', false ); ?>
				<?php
				// 9/11/2026: the Undo link was only in the notice right after the run: leave the page and there was no way
				// back, although the last five runs are kept. The latest one stays here, with its Undo.
				$trr_all = (array) get_option( \TranslateRocket\TermRetranslate::BATCHES, array() );
				$trr_id  = (string) key( $trr_all );
				$trr_one = $trr_all ? (array) reset( $trr_all ) : array();
				if ( '' !== $trr_id && ! empty( $trr_one['sentences'] ) && ! get_option( \TranslateRocket\TermRetranslate::JOB ) ) :
					?>
					<p class="description" id="trr-terms-last">
						<?php
						printf(
							/* translators: 1: date and time, 2: number of sentences, 3: number of languages. */
							esc_html__( 'Last time (%1$s): %2$d sentences in %3$d languages were put back to «missing».', 'translate-rocket' ),
							esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $trr_one['when'] ?? 0 ) ) ),
							(int) $trr_one['sentences'],
							(int) ( $trr_one['languages'] ?? 0 )
						);
						echo ' <a href="' . esc_url( wp_nonce_url( add_query_arg( 'trrocket_terms_undo', $trr_id, admin_url( 'admin.php?page=translate-rocket-exclusions' ) ), 'trrocket_terms_undo_' . $trr_id ) ) . '">' . esc_html__( 'Undo: put their translations back', 'translate-rocket' ) . '</a>';
						?>
					</p>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Clear the diagnostics log (its own tiny form on the Diagnostics page).
	 */
	public function maybe_clear_log(): void {
		if ( ! isset( $_POST['trrocket_clearlog_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_clearlog_nonce'] ) ), 'trrocket_clear_log' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		\TranslateRocket\Logger::clear();
		wp_safe_redirect( add_query_arg( 'cleared', '1', admin_url( 'admin.php?page=translate-rocket-diagnostics' ) ) );
		exit;
	}

	/**
	 * Diagnostics: system health checks, per-provider connection test, and the
	 * recent issue log — so nothing fails silently.
	 */
	public function render_diagnostics_page(): void {
		\TranslateRocket\Logger::mark_seen();
		$settings = Settings::get();
		global $wp_version;

		$checks = array();

		$checks[] = array(
			version_compare( PHP_VERSION, '7.4', '>=' ) ? 'ok' : 'fail',
			__( 'PHP version', 'translate-rocket' ),
			/* translators: %s: PHP version. */
			sprintf( __( 'Running PHP %s (7.4 or newer required).', 'translate-rocket' ), PHP_VERSION ),
		);

		$ext_missing = array_values( array_filter( array( 'dom', 'mbstring', 'libxml', 'json' ), static function ( $e ) {
			return ! extension_loaded( $e );
		} ) );
		$checks[] = array(
			empty( $ext_missing ) ? 'ok' : 'fail',
			__( 'PHP extensions', 'translate-rocket' ),
			empty( $ext_missing )
				? __( 'All required extensions are present (dom, mbstring, libxml, json).', 'translate-rocket' )
				/* translators: %s: list of missing extensions. */
				: sprintf( __( 'Missing extensions: %s. Ask your host to enable them.', 'translate-rocket' ), implode( ', ', $ext_missing ) ),
		);

		$checks[] = array(
			version_compare( (string) $wp_version, '5.6', '>=' ) ? 'ok' : 'warn',
			__( 'WordPress version', 'translate-rocket' ),
			/* translators: %s: WordPress version. */
			sprintf( __( 'Running WordPress %s.', 'translate-rocket' ), $wp_version ),
		);

		$missing_t = \TranslateRocket\Database::missing_tables();
		$checks[]  = array(
			empty( $missing_t ) ? 'ok' : 'fail',
			__( 'Database tables', 'translate-rocket' ),
			empty( $missing_t )
				? __( 'All TranslateRocket tables exist.', 'translate-rocket' )
				/* translators: %s: list of missing tables. */
				: sprintf( __( 'Missing: %s. Deactivate and reactivate TranslateRocket to recreate them.', 'translate-rocket' ), implode( ', ', $missing_t ) ),
		);

		$src = (string) $settings['source_language'];
		$tgs = array_values( array_filter( (array) $settings['target_languages'], static function ( $t ) use ( $src ) {
			return (string) $t !== $src;
		} ) );
		$checks[] = array(
			! empty( $tgs ) ? 'ok' : 'warn',
			__( 'Languages', 'translate-rocket' ),
			! empty( $tgs )
				/* translators: 1: source language code, 2: number of target languages. */
				? sprintf( __( 'Source: %1$s · %2$d target language(s) configured.', 'translate-rocket' ), $src, count( $tgs ) )
				: __( 'No target languages yet. Add at least one on the Languages tab.', 'translate-rocket' ),
		);

		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$checks[] = array(
			$pretty ? 'ok' : 'fail',
			__( 'Permalinks', 'translate-rocket' ),
			$pretty
				? __( 'Pretty permalinks are on — language URLs like /it/ will work.', 'translate-rocket' )
				: __( 'Plain permalinks are on. Language URLs like /it/ need pretty permalinks: go to Settings → Permalinks and choose anything but “Plain”.', 'translate-rocket' ),
		);

		$active   = Registry::active();
		$checks[] = array(
			( null !== $active ) ? 'ok' : 'warn',
			__( 'AI provider', 'translate-rocket' ),
			( null !== $active )
				/* translators: %s: provider name. */
				? sprintf( __( 'Active provider: %s.', 'translate-rocket' ), $active->label() )
				: __( 'No AI provider configured (optional — you can still translate by hand or with the Google links). Add a key on the AI tab.', 'translate-rocket' ),
		);

		$icons = array(
			'ok'   => '<span class="dashicons dashicons-yes-alt"></span>',
			'warn' => '<span class="dashicons dashicons-warning"></span>',
			'fail' => '<span class="dashicons dashicons-dismiss"></span>',
		);

		// Configured providers, for the connection test.
		// Every provider with a key, from the registry: the list written here by hand stopped at the
		// five paid ones, and Groq, Cloudflare and OpenRouter — the free ones the setup wizard
		// recommends — had no «Test connection» (5/10/2026).
		$configured = array();
		foreach ( \TranslateRocket\Providers\Registry::all() as $prov ) {
			if ( $prov->is_configured() ) {
				$configured[ $prov->id() ] = $prov->label();
			}
		}

		$log = \TranslateRocket\Logger::all();
		?>
		<div class="wrap trrocket-wrap">
			<?php self::header( 'translate-rocket-diagnostics' ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Diagnostics', 'translate-rocket' ); ?></h1>
			<?php \TranslateRocket\Admin\PremiumNote::hint( 'diagnostics' ); ?>
			<?php if ( isset( $_GET['cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Log cleared.', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>
			<p class="trrocket-tagline"><?php esc_html_e( 'A quick health check of your setup, plus anything TranslateRocket has flagged — so nothing fails silently.', 'translate-rocket' ); ?></p>

			<div class="trrocket-card">
				<h2><?php esc_html_e( 'System checks', 'translate-rocket' ); ?></h2>
				<ul class="trr-diag-list">
					<?php foreach ( $checks as $c ) : ?>
						<li class="trr-diag trr-diag-<?php echo esc_attr( $c[0] ); ?>">
							<?php echo wp_kses( $icons[ $c[0] ] , \TranslateRocket\Kses::html_rules() ); ?>
							<span class="trr-diag-body"><strong><?php echo esc_html( $c[1] ); ?></strong><span class="trr-diag-detail"><?php echo esc_html( $c[2] ); ?></span></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<div class="trrocket-card">
				<h2><?php esc_html_e( 'Provider connection test', 'translate-rocket' ); ?> <?php $this->info( __( 'Sends one short word to each configured provider to confirm the key works right now.', 'translate-rocket' ) ); ?></h2>
				<?php if ( empty( $configured ) ) : ?>
					<p class="description"><?php esc_html_e( 'No provider keys saved yet. Add one on the AI tab.', 'translate-rocket' ); ?></p>
				<?php else : ?>
					<ul class="trr-diag-tests" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trrocket_models' ) ); ?>">
						<?php foreach ( $configured as $pid => $plabel ) : ?>
							<li>
								<span class="trr-test-name"><?php echo esc_html( $plabel ); ?></span>
								<button type="button" class="button trr-test-btn" data-provider="<?php echo esc_attr( $pid ); ?>"><?php esc_html_e( 'Test connection', 'translate-rocket' ); ?></button>
								<span class="trr-test-result" aria-live="polite"></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<div class="trrocket-card">
				<h2><?php esc_html_e( 'Recent issues', 'translate-rocket' ); ?> <?php $this->info( __( 'Errors and warnings TranslateRocket recorded, including ones from background tasks.', 'translate-rocket' ) ); ?></h2>
				<?php if ( empty( $log ) ) : ?>
					<p class="trr-diag-empty"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Nothing to report — no issues logged.', 'translate-rocket' ); ?></p>
				<?php else : ?>
					<table class="widefat striped trr-log-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'When', 'translate-rocket' ); ?></th>
								<th><?php esc_html_e( 'Level', 'translate-rocket' ); ?></th>
								<th><?php esc_html_e( 'Area', 'translate-rocket' ); ?></th>
								<th><?php esc_html_e( 'Message', 'translate-rocket' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $log as $e ) : ?>
								<tr>
									<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) ( $e['t'] ?? 0 ) ) ); ?></td>
									<td><span class="trr-log-level trr-log-<?php echo esc_attr( (string) ( $e['level'] ?? 'info' ) ); ?>"><?php echo esc_html( (string) ( $e['level'] ?? 'info' ) ); ?></span></td>
									<td><code><?php echo esc_html( (string) ( $e['ctx'] ?? '' ) ); ?></code></td>
									<td><?php echo esc_html( (string) ( $e['msg'] ?? '' ) ); ?><?php if ( '' !== (string) ( $e['detail'] ?? '' ) ) : ?><br><span class="trr-log-detail"><?php echo esc_html( (string) $e['detail'] ); ?></span><?php endif; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<form method="post" action="" class="trr-log-clear">
						<?php wp_nonce_field( 'trrocket_clear_log', 'trrocket_clearlog_nonce' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Clear log', 'translate-rocket' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="trrocket-card">
				<h2><?php esc_html_e( 'Ask for help', 'translate-rocket' ); ?></h2>
				<p class="description" style="margin-bottom:10px">
					<?php esc_html_e( 'Copy the report below and paste it into your message: it says which versions you are on and what these checks found. Nothing is sent anywhere on its own — you copy it, you decide where it goes. It never contains your API keys.', 'translate-rocket' ); ?>
				</p>
				<textarea id="trr-diag-report" readonly rows="9" class="large-text code" style="font-size:12px;line-height:1.5"><?php echo esc_textarea( self::rapporto_supporto( $checks ) ); ?></textarea>
				<p style="margin-top:10px">
					<button type="button" class="button button-primary" id="trr-diag-copy"><?php esc_html_e( 'Copy the report', 'translate-rocket' ); ?></button>
					<span id="trr-diag-copied" class="description" style="margin-left:8px" aria-live="polite"></span>
				</p>
				<details class="trr-diag-piu" style="margin-top:14px">
					<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'Three more things that turn days into hours', 'translate-rocket' ); ?></summary>
					<p class="description" style="margin-top:8px">
						<?php esc_html_e( 'The report above says what your site is running. It cannot say what you are seeing. Send what you can, a screenshot on its own is already a lot, but when a message has these, the answer is usually a fix instead of a question.', 'translate-rocket' ); ?>
					</p>
					<ol class="description" style="margin-inline-start:18px">
						<li><?php esc_html_e( 'The address of a page where it happens. A test or staging site is perfect. If the site is not public, a screenshot instead.', 'translate-rocket' ); ?></li>
						<li><?php esc_html_e( 'The exact words that stay untranslated or come back wrong, copied and pasted. Two words are enough to find them.', 'translate-rocket' ); ?></li>
						<li>
							<?php esc_html_e( 'The piece of the page that misbehaves, as code. In Chrome, Edge or Firefox: right-click the text, choose Inspect, then right-click the highlighted line in the panel and pick Copy, then Copy outer HTML. It looks cryptic and it is the single most useful thing you can send: it shows exactly what your theme or plugin builds, which cannot be guessed from another site.', 'translate-rocket' ); ?>
						</li>
					</ol>
					<p class="description">
						<?php esc_html_e( 'If a "Fatal error" line appeared anywhere, copy that whole line too, with the file name and the number at the end.', 'translate-rocket' ); ?>
					</p>
				</details>
				<p style="margin:12px 0 0;display:flex;flex-wrap:wrap;gap:6px">
					<a class="button" href="https://wordpress.org/support/plugin/translate-rocket/" target="_blank" rel="noopener">
						<?php esc_html_e( 'Open a topic on WordPress.org', 'translate-rocket' ); ?> &#8599;
					</a>
					<a class="button" href="https://translaterocket.com/support/" target="_blank" rel="noopener">
						<?php esc_html_e( 'Or open the support site', 'translate-rocket' ); ?> &#8599;
					</a>
				</p>
				<?php if ( \TranslateRocket\Admin\PremiumNote::shown() ) : ?>
					<p class="description" style="margin:10px 0 0"><?php esc_html_e( 'Need an answer sooner? TranslateRocket Premium includes priority support.', 'translate-rocket' ); ?>
						<a href="<?php echo esc_url( \TranslateRocket\Admin\PremiumNote::URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Premium', 'translate-rocket' ); ?> &#8599;</a></p>
				<?php endif; ?>
				<hr style="margin:20px 0;border:0;border-top:1px solid #e0e0e6">
				<?php \TranslateRocket\Admin\Ticket::render_form( self::rapporto_supporto( $checks ) ); ?>
			</div>
		</div>
		<?php
		$diag_data = 'window.TRRocketDiag=' . wp_json_encode( array(
			'testing' => __( 'Testing…', 'translate-rocket' ),
			'copied'  => __( 'Copied — now paste it into your message.', 'translate-rocket' ),
		) ) . ';';
		wp_add_inline_script( 'trrocket-admin-info', $diag_data . self::diagnostics_js() );
		wp_add_inline_script( 'trrocket-ticket-shots', self::ticket_js() ); // printed only with the form
	}

	/**
	 * A plain-text report to paste into a support message.
	 *
	 * Deliberately built here and shown in full rather than posted anywhere:
	 * the person sees exactly what they are sharing before they share it. API
	 * keys are never included — only whether one is present.
	 *
	 * @param array<int,array<int,string>> $checks The system checks already computed.
	 */
	private static function rapporto_supporto( array $checks ): string {
		global $wp_version, $wpdb;
		$s = Settings::get();

		$r   = array();
		$r[] = '--- TranslateRocket support report ---';
		$r[] = 'Plugin: ' . TRROCKET_VERSION;
		$r[] = 'WordPress: ' . $wp_version . ' | PHP: ' . PHP_VERSION . ' | MySQL: ' . $wpdb->db_version();
		$tema = wp_get_theme();
		$r[] = 'Theme: ' . $tema->get( 'Name' ) . ' ' . $tema->get( 'Version' );
		$r[] = 'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ) . ' | HTTPS: ' . ( is_ssl() ? 'yes' : 'no' );
		$r[] = 'Permalinks: ' . ( get_option( 'permalink_structure' ) ? 'pretty' : 'PLAIN (language URLs need pretty permalinks)' );
		$r[] = '';
		$r[] = 'Source language: ' . (string) ( $s['source_language'] ?? '?' );
		$r[] = 'Target languages: ' . ( implode( ', ', (array) ( $s['target_languages'] ?? array() ) ) ?: '(none)' );
		$r[] = '';
		$r[] = 'Providers (keys are never included):';
		foreach ( (array) ( $s['providers'] ?? array() ) as $id => $cfg ) {
			if ( 'wpai' === $id ) {
				$r[] = '  wpai (key saved in WordPress): ' . ( empty( $cfg['on'] ) ? 'off' : ( $cfg['connector'] ?? '?' ) . ', ' . ( \TranslateRocket\Providers\WordPressAiProvider::problem( (string) ( $cfg['connector'] ?? '' ) ) ?: 'ready' ) );
				continue;
			}
			if ( 'ownai' === $id ) {
				$r[] = '  ownai (own AI server): ' . ( '' !== (string) ( $cfg['address'] ?? '' ) ? 'address set, model ' . ( $cfg['model'] ?? '' ) : 'off' );
				continue;
			}
			$r[] = '  ' . $id . ': ' . ( '' !== (string) ( $cfg['api_key'] ?? '' ) ? 'key present' : 'no key' );
		}
		$attivo = Registry::active();
		$r[] = '  active: ' . ( $attivo ? $attivo->id() : 'none configured' );
		$r[] = '';
		$r[] = 'Checks:';
		foreach ( $checks as $c ) {
			$r[] = '  [' . strtoupper( (string) $c[0] ) . '] ' . (string) $c[1] . ' — ' . (string) $c[2];
		}

		// Logger::all() torna tutto: per il rapporto bastano le ultime voci.
		$righe = array_slice( (array) \TranslateRocket\Logger::all(), 0, 8 );
		if ( ! empty( $righe ) ) {
			$r[] = '';
			$r[] = 'Recent log:';
			foreach ( (array) $righe as $l ) {
				if ( ! is_array( $l ) ) {
					continue;
				}
				$r[] = sprintf(
					'  %s [%s/%s] %s',
					wp_date( 'Y-m-d H:i', (int) ( $l['t'] ?? 0 ) ), // 1.8.74 (ticket #41): the site's time, as in the messages themselves
					(string) ( $l['level'] ?? '?' ),
					(string) ( $l['ctx'] ?? '' ),
					(string) ( $l['msg'] ?? '' )
				);
			}
		}
		$r[] = '--- end of report ---';

		$testo = implode( "
", $r );

		// Rete di sicurezza: nel registro finiscono i corpi di errore grezzi dei
		// provider, e l'interfaccia promette che le chiavi non ci sono. Quindi
		// tolgo le chiavi vere e qualunque cosa somigli a una.
		foreach ( (array) ( $s['providers'] ?? array() ) as $cfg ) {
			$k = (string) ( $cfg['api_key'] ?? '' );
			if ( strlen( $k ) > 7 ) {
				$testo = str_replace( $k, '[key removed]', $testo );
			}
		}
		$testo = (string) preg_replace( '/\b(sk|rk|xai|gsk)-[A-Za-z0-9_\-]{12,}/', '[key removed]', $testo );
		$testo = (string) preg_replace( '/\bAIza[A-Za-z0-9_\-]{20,}/', '[key removed]', $testo );
		$testo = (string) preg_replace( '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}:fx\b/i', '[key removed]', $testo );

		return $testo;
	}

	/**
	 * Behaviour for the "open a ticket" form. Config from window.TRRocketTicket.
	 */
	private static function ticket_js(): string {
		return <<<'JS'
( function () {
	var C = window.TRRocketTicket;
	var invia = document.getElementById( 'trr-tk-send' );
	if ( ! C || ! invia ) { return; }

	var nome    = document.getElementById( 'trr-tk-name' );
	var email   = document.getElementById( 'trr-tk-email' );
	var oggetto = document.getElementById( 'trr-tk-subject' );
	var testo   = document.getElementById( 'trr-tk-message' );
	var allega  = document.getElementById( 'trr-tk-report' );
	var fonte   = document.getElementById( 'trr-tk-report-src' );
	var trappola = document.getElementById( 'trr-tk-hp' );
	var stato   = document.getElementById( 'trr-tk-status' );
	var posto   = document.getElementById( 'trr-tk-shots' );
	var foto    = posto && window.TRRocketShots ? window.TRRocketShots.init( posto, { max: C.max, i18n: Object.assign( {}, C.i18n, { done: C.i18n.done_ed } ) } ) : null;

	function blob( dato ) {
		var b = atob( dato.split( ',' )[ 1 ] ), a = new Uint8Array( b.length ), i;
		for ( i = 0; i < b.length; i++ ) { a[ i ] = b.charCodeAt( i ); }
		return new Blob( [ a ], { type: dato.slice( 5, dato.indexOf( ';' ) ) } );
	}

	function di( t, classe ) {
		stato.textContent = t;
		stato.className = 'description trr-tk-' + ( classe || 'info' );
	}

	invia.addEventListener( 'click', function () {
		// I robot riempiono tutto, compreso il campo che nessuno vede.
		if ( trappola && trappola.value ) { return; }

		if ( ! email.value || email.value.indexOf( '@' ) === -1 ) { di( C.i18n.noemail, 'bad' ); email.focus(); return; }
		if ( oggetto.value.trim().length < 3 ) { di( C.i18n.nosubj, 'bad' ); oggetto.focus(); return; }
		if ( testo.value.trim().length < 20 ) { di( C.i18n.nomsg, 'bad' ); testo.focus(); return; }

		var immagini = foto ? foto.list().map( blob ) : [];
		var peso = immagini.reduce( function ( n, b ) { return n + b.size; }, 0 );
		// Oltre post_max_size PHP butta via tutto il messaggio senza dire perche': meglio dirlo prima.
		if ( peso && C.post > 0 && peso + 60000 > C.post ) { di( C.i18n.heavy, 'bad' ); return; }

		invia.disabled = true;
		di( C.i18n.sending );

		var body = new FormData(), codice = 0;
		body.append( 'action', 'trrocket_ticket' );
		body.append( 'shots_n', immagini.length );
		immagini.forEach( function ( b, i ) { body.append( 'shots[]', b, 'screenshot-' + ( i + 1 ) + ( 'image/png' === b.type ? '.png' : '.jpg' ) ); } );
		body.append( 'nonce', C.nonce );
		body.append( 'name', nome ? nome.value : '' );
		body.append( 'email', email.value );
		body.append( 'subject', oggetto.value );
		body.append( 'message', testo.value );
		body.append( 'report', ( allega && allega.checked && fonte ) ? fonte.value : '' );

		fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { codice = r.status; return r.json(); } )
			.then( function ( j ) {
				invia.disabled = false;
				if ( j && j.success ) {
					var m1 = String( C.i18n.done ).replace( '%d', j.data.ticket );
					if ( j.data.saved < j.data.sent ) { m1 += ' ' + String( C.i18n.some ).replace( '%1$d', j.data.saved ).replace( '%2$d', j.data.sent ); }
					di( m1, 'ok' );
					testo.value = '';
					oggetto.value = '';
					if ( foto ) { foto.clear(); }
					return;
				}
				var m = ( j && j.data && j.data.message ) || C.i18n.failed;
				di( m, 'bad' );
			} )
			.catch( function () { invia.disabled = false; di( 413 === codice && peso ? C.i18n.heavy : C.i18n.failed, 'bad' ); } );
	} );
}() );
JS;
	}

	/**
	 * Behaviour for the Diagnostics page provider tests. Config from
	 * window.TRRocketDiag. Returned as a string for wp_add_inline_script().
	 */
	private static function diagnostics_js(): string {
		return <<<'JS'
/* Copia del rapporto: sta in un blocco suo perche' il codice delle prove piu'
   sotto esce subito se non ci sono provider configurati, e il rapporto deve
   restare copiabile comunque. */
( function () {
	var bottone = document.getElementById( 'trr-diag-copy' );
	var campo = document.getElementById( 'trr-diag-report' );
	var esito = document.getElementById( 'trr-diag-copied' );
	if ( ! bottone || ! campo ) { return; }
	bottone.addEventListener( 'click', function () {
		var fatto = function () {
			if ( esito ) { esito.textContent = ( window.TRRocketDiag && window.TRRocketDiag.copied ) || 'Copied'; }
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( campo.value ).then( fatto, function () {
				campo.select(); document.execCommand( 'copy' ); fatto();
			} );
		} else {
			campo.select(); document.execCommand( 'copy' ); fatto();
		}
	} );
}() );

( function () {
	var wrap = document.querySelector( '.trr-diag-tests' );
	if ( ! wrap ) { return; }
	var nonce = wrap.getAttribute( 'data-nonce' );
	wrap.addEventListener( 'click', function ( ev ) {
		var btn = ev.target.closest ? ev.target.closest( '.trr-test-btn' ) : null;
		if ( ! btn ) { return; }
		var out = btn.parentNode.querySelector( '.trr-test-result' );
		btn.disabled = true;
		out.className = 'trr-test-result is-pending';
		out.textContent = ( window.TRRocketDiag || {} ).testing || 'Testing…';
		var body = 'action=trrocket_test_provider&_wpnonce=' + encodeURIComponent( nonce ) + '&provider=' + encodeURIComponent( btn.getAttribute( 'data-provider' ) );
		fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body } )
			.then( function ( r ) { if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status ); } return r.json(); } )
			.then( function ( res ) {
				btn.disabled = false;
				if ( res && res.success ) {
					out.className = 'trr-test-result is-ok';
					out.textContent = ( res.data && res.data.sample ? ( '✓ “' + ( res.data.source || 'Hello' ) + '” → “' + res.data.sample + '”' ) : '✓ OK' );
				} else {
					out.className = 'trr-test-result is-fail';
					out.textContent = '✗ ' + ( res && res.data && res.data.error ? res.data.error : 'Error' );
					if ( window.TRRocketDettagli ) { window.TRRocketDettagli( out, res && res.data ? res.data.detail : '' ); }
				}
			} )
			.catch( function ( err ) { btn.disabled = false; out.className = 'trr-test-result is-fail'; out.textContent = '✗ ' + ( window.TRRocketSito || '%s' ).replace( '%s', err && err.message ? err.message : '?' ); } );
	} );
}() );
JS;
	}

	/**
	 * Save the setup wizard (languages, optional AI key, switcher placement),
	 * then send the admin to the "done" step.
	 */
	/**
	 * Setup wizard, «Try the key»: asks Groq for its models with the key just pasted (nothing is saved).
	 */
	public function ajax_try_free_key(): void {
		check_ajax_referer( 'trrocket_try_free_key', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'translate-rocket' ) );
		}
		$key = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';
		if ( '' === $key ) {
			wp_send_json_error( __( 'Paste the key first.', 'translate-rocket' ) );
		}
		$modelli = ( new \TranslateRocket\Providers\GroqProvider( array( 'api_key' => $key ) ) )->list_models();
		if ( empty( $modelli ) ) {
			wp_send_json_error( __( 'Groq did not accept this key: copy it again, whole.', 'translate-rocket' ) );
		}
		wp_send_json_success( __( 'The key works. Press Next.', 'translate-rocket' ) );
	}

	public function maybe_save_wizard(): void {
		if ( ! isset( $_POST['trrocket_wizard_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trrocket_wizard_nonce'] ) ), 'trrocket_wizard' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Settings::get();

		if ( isset( $_POST['source_language'] ) ) {
			$src = strtolower( sanitize_text_field( wp_unslash( $_POST['source_language'] ) ) );
			if ( Languages::exists( $src ) ) {
				$settings['source_language'] = $src;
			}
		}
		$source  = (string) ( $settings['source_language'] ?? 'en' );
		$prima   = (array) ( $settings['target_languages'] ?? array() );
		$targets = array();
		if ( isset( $_POST['target_languages'] ) && is_array( $_POST['target_languages'] ) ) {
			foreach ( wp_unslash( $_POST['target_languages'] ) as $t ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$t = strtolower( sanitize_text_field( $t ) );
				if ( Languages::exists( $t ) && $t !== $source ) {
					$targets[] = $t;
				}
			}
		}
		$settings['target_languages'] = array_values( array_unique( $targets ) );

		// Come nella pagina Lingue (assets/js/lang-online.js): una lingua aggiunta
		// adesso parte OFFLINE, altrimenti appena salvato una lingua ancora tutta da
		// tradurre e' gia' nel selettore, nella sitemap e negli hreflang. Una lingua
		// che c'era gia' tiene lo stato che aveva; una lingua tolta smette di essere
		// offline.
		$offline = array();
		foreach ( (array) ( $settings['offline_languages'] ?? array() ) as $code ) {
			if ( in_array( (string) $code, $settings['target_languages'], true ) ) {
				$offline[] = (string) $code;
			}
		}
		foreach ( $settings['target_languages'] as $code ) {
			if ( ! in_array( $code, $prima, true ) ) {
				$offline[] = $code;
			}
		}
		$settings['offline_languages'] = array_values( array_unique( $offline ) );

		if ( 'ai' === ( isset( $_POST['trr_method'] ) ? sanitize_key( $_POST['trr_method'] ) : 'manual' ) ) {
			$pid = isset( $_POST['wiz_provider'] ) ? sanitize_key( $_POST['wiz_provider'] ) : '';
			$key = isset( $_POST['wiz_key'] ) ? sanitize_text_field( wp_unslash( $_POST['wiz_key'] ) ) : '';
			if ( in_array( $pid, array( 'deepl', 'openai', 'anthropic', 'gemini', 'google', 'deepseek', 'qwen' ), true ) && '' !== $key ) {
				if ( ! isset( $settings['providers'][ $pid ] ) || ! is_array( $settings['providers'][ $pid ] ) ) {
					$settings['providers'][ $pid ] = array();
				}
				$settings['providers'][ $pid ]['api_key'] = $key;
				$settings['active_provider']               = $pid;
			}
		}

		// 23/12/2026: the key already saved in WordPress, chosen here by name.
		if ( 'wpai' === ( isset( $_POST['trr_method'] ) ? sanitize_key( $_POST['trr_method'] ) : '' ) ) {
			$wpk = (string) array_key_first( WordPressKey::offers() );
			if ( '' !== $wpk ) {
				$settings = WordPressKey::switch_on( $settings, $wpk );
			}
		}

		// Free AI with the owner's own free account (Groq): the recommended way in, works in any browser.
		if ( 'free' === ( isset( $_POST['trr_method'] ) ? sanitize_key( $_POST['trr_method'] ) : '' ) ) {
			$gsk = isset( $_POST['wiz_free_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wiz_free_key'] ) ) ) : '';
			// 25/10/2026: also with the field left empty when a Groq key is already saved (wizard opened again): «Free AI»
			// chosen means Groq is the engine, not «no engine» (the editor then fell back to the browser's translator).
			if ( '' !== $gsk || '' !== (string) ( $settings['providers']['groq']['api_key'] ?? '' ) ) {
				if ( '' !== $gsk ) {
					$settings['providers']['groq'] = array_merge( (array) ( $settings['providers']['groq'] ?? array() ), array( 'api_key' => $gsk ) );
				}
				$settings['active_provider']              = 'groq';
				$settings['provider_order']               = array_values( array_unique( array_merge( array( 'groq' ), (array) ( $settings['provider_order'] ?? array() ) ) ) );
			}
		}

		$place                          = isset( $_POST['wiz_switcher'] ) ? sanitize_key( $_POST['wiz_switcher'] ) : 'floating';
		$settings['switcher']['floating'] = ( 'floating' === $place );
		$settings['switcher']['in_menu']  = ( 'menu' === $place );
		if ( 'menu' === $place ) {
			$settings['switcher']['menu_location'] = 'auto';
		}

		Settings::update( $settings );
		update_option( 'trrocket_wizard_done', 1 );
		// 23/10/2026 (who left: «I couldn't make it work», Groq key set, nothing translated): the key is tried now, with
		// one word, so a key Groq refuses is said here — not discovered later as an empty page.
		delete_option( 'trrocket_wizard_keycheck' );
		if ( 'free' === ( isset( $_POST['trr_method'] ) ? sanitize_key( $_POST['trr_method'] ) : '' ) && '' !== (string) ( $settings['providers']['groq']['api_key'] ?? '' ) ) {
			$wp = \TranslateRocket\Providers\Registry::build( 'groq', (array) $settings['providers']['groq'] );
			if ( $wp && method_exists( $wp, 'quick' ) ) {
				$wp->quick();
			}
			$wt = '';
			foreach ( (array) $settings['target_languages'] as $t ) {
				if ( (string) $t !== (string) ( $settings['source_language'] ?? '' ) ) {
					$wt = (string) $t;
					break;
				}
			}
			$wr = $wp ? $wp->translate( array( 'Hello' ), (string) ( $settings['source_language'] ?? 'en' ), '' !== $wt ? $wt : 'it' ) : null;
			if ( $wr && ! $wr->success ) {
				update_option( 'trrocket_wizard_keycheck', \TranslateRocket\Frontend\VisualEditor::ai_error( (string) $wr->error ), false );
			}
		}
		\TranslateRocket\Cache::flush();
		// 5/11/2026 (Federico: «one click and it translates»): straight to the «Translate my site» button, the whole site
		// in one go. The «done» screen (homepage first, then the editor) stays for whoever gave a key in the wizard —
		// its whole path, errors included, is the proven one — and for the Advanced view.
		// 12/11/2026 (two uninstalls the same day, «provider: none», 1 sentence translated out of 799, one from Safari):
		// in a browser with no translator of its own the wizard preselects «free AI key»; who pressed «Finish» without
		// pasting one landed on the copy-paste editor instead of «Translate my site», where MyMemory works in any browser.
		$wiz_method = isset( $_POST['trr_method'] ) ? sanitize_key( $_POST['trr_method'] ) : 'manual';
		if ( 'free' === $wiz_method && '' === (string) ( $settings['providers']['groq']['api_key'] ?? '' ) ) {
			$wiz_method = 'manual';
		}
		if ( 'manual' === $wiz_method && ! get_option( 'trrocket_wizard_keycheck' ) && View::simple() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=translate-rocket#trr-oneclick' ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'done', '1', admin_url( 'admin.php?page=translate-rocket-wizard' ) ) );
		exit;
	}

	/**
	 * First-run setup wizard: a guided, 3-step path to a translated site.
	 */
	public function render_wizard_page(): void {
		$settings = Settings::get();
		$source   = (string) ( $settings['source_language'] ?? 'en' );
		$targets  = (array) ( $settings['target_languages'] ?? array() );
		$builtins = Languages::all();

		// "Done" screen, shown after saving.
		if ( isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$router    = \TranslateRocket\Plugin::instance()->router();
			$first     = '';
			foreach ( (array) $settings['target_languages'] as $t ) {
				if ( (string) $t !== $source ) {
					$first = (string) $t;
					break;
				}
			}
			if ( '' === $first ) {
				$edit_url = home_url( '/' );
			} elseif ( \TranslateRocket\Coexistence::on() ) {
				// Side by side: /xx/ belongs to the other plugin — preview on the source address.
				$edit_url = add_query_arg( \TranslateRocket\Coexistence::PARAM, $first, home_url( '/' ) );
				$edit_url = add_query_arg( \TranslateRocket\Frontend\VisualEditor::PARAM, '1', $edit_url );
			} else {
				$edit_url = add_query_arg( \TranslateRocket\Frontend\VisualEditor::PARAM, '1', $router->home_for_language( $first ) );
			}
			// 23/10/2026: from here the translation starts by itself on that page (visual-editor.js, «trr-first»).
			$edit_url = add_query_arg( 'trr-first', '1', $edit_url );
			?>
			<?php
			$trr_kc = get_option( 'trrocket_wizard_keycheck' );
			// only a key Groq refuses: a day's limit or a busy service is not the key's fault
			if ( is_array( $trr_kc ) && preg_match( '/HTTP 40[13]\b|invalid[_ ]?api[_ ]?key|incorrect api key/i', (string) ( $trr_kc['detail'] ?? '' ) ) ) :
				?>
				<div class="wrap trrocket-wrap trrocket-wizard">
					<div class="trr-wiz-card trr-wiz-done">
						<div class="trr-wiz-check" style="background:#b32d2e">!</div>
						<h1><?php esc_html_e( 'Almost there: the Groq key does not work', 'translate-rocket' ); ?></h1>
						<p class="trr-wiz-lead"><?php echo esc_html( (string) $trr_kc['message'] ); ?></p>
						<p><?php esc_html_e( 'Your languages are saved. Copy the key again from console.groq.com/keys (it starts with gsk_), paste it in the Groq card and press «Test this text».', 'translate-rocket' ); ?></p>
						<div class="trr-wiz-actions">
							<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket-ai#trr-prov-groq' ) ); ?>"><?php esc_html_e( 'Fix the Groq key', 'translate-rocket' ); ?></a>
							<a class="button button-hero" href="https://console.groq.com/keys" target="_blank" rel="noopener"><?php esc_html_e( 'Open console.groq.com/keys ↗', 'translate-rocket' ); ?></a>
						</div>
						<p><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Or translate in this browser, without a key', 'translate-rocket' ); ?></a></p>
					</div>
				</div>
				<?php
				return;
			endif;
			?>
			<div class="wrap trrocket-wrap trrocket-wizard">
				<div class="trr-wiz-card trr-wiz-done">
					<div class="trr-wiz-check">✓</div>
					<h1><?php esc_html_e( 'You’re all set!', 'translate-rocket' ); ?></h1>
					<p class="trr-wiz-lead"><?php esc_html_e( 'Your languages are configured. Now translate your first page — it takes a minute.', 'translate-rocket' ); ?></p>
					<?php if ( ! empty( $router->offline_languages() ) ) : ?>
						<p><?php esc_html_e( 'New languages start offline: only you see them while you translate. When a language is ready, switch it online on the Languages page.', 'translate-rocket' ); ?></p>
					<?php endif; ?>
					<div class="trr-wiz-actions">
						<a class="button button-primary button-hero" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Translate my homepage now', 'translate-rocket' ); ?></a>
						<a class="button button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket-strings' ) ); ?>"><?php esc_html_e( 'Open the translations list', 'translate-rocket' ); ?></a>
					</div>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket' ) ); ?>"><?php esc_html_e( 'Go to settings', 'translate-rocket' ); ?></a> · <a href="<?php echo esc_url( self::doc( '/getting-started/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Step-by-step setup guide ↗', 'translate-rocket' ); ?></a></p>
				</div>
			</div>
			<?php
			return;
		}

		$prov = array(
			'deepl'     => 'DeepL',
			'openai'    => 'OpenAI',
			'anthropic' => 'Anthropic (Claude)',
			'gemini'    => 'Google Gemini',
			'google'    => 'Google Translate',
			'deepseek'  => 'DeepSeek',
			'qwen'      => 'Qwen (Alibaba Cloud)',
		);
		?>
		<div class="wrap trrocket-wrap trrocket-wizard">
			<form method="post" action="" class="trr-wiz">
				<?php wp_nonce_field( 'trrocket_wizard', 'trrocket_wizard_nonce' ); ?>
				<div class="trr-wiz-head">
					<div class="trr-wiz-brand"><?php /* 13/11/2026: the starry banner with the lockup, as on the other screens */ ?><img class="trr-wiz-logo" src="<?php echo esc_url( TRROCKET_URL . 'assets/img/logo-white.png' ); ?>" alt="" width="1200" height="226" /><span class="screen-reader-text"><?php esc_html_e( 'TranslateRocket™ setup', 'translate-rocket' ); ?></span><?php /* 21/10/2026: la guida passo passo del sito */ ?><a class="trr-wiz-guide" href="<?php echo esc_url( self::doc( '/getting-started/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Step-by-step setup guide ↗', 'translate-rocket' ); ?></a></div>
					<ol class="trr-wiz-steps">
						<li class="is-current" data-dot="1"><?php esc_html_e( 'Languages', 'translate-rocket' ); ?></li>
						<li data-dot="2"><?php esc_html_e( 'Translation', 'translate-rocket' ); ?></li>
						<li data-dot="3"><?php esc_html_e( 'Switcher', 'translate-rocket' ); ?></li>
					</ol>
				</div>

				<!-- Step 1: languages -->
				<section class="trr-wiz-step is-current" data-step="1">
					<h2><?php esc_html_e( 'What languages?', 'translate-rocket' ); ?></h2>
					<p class="trr-wiz-lead"><?php esc_html_e( 'Pick the language your site is written in, then the languages to translate it into.', 'translate-rocket' ); ?></p>
					<?php
					// d1054 (26/11/2026): with Polylang (or WPML…) running the languages, the setup said «your homepage is translated
					// in front of you» and nothing went online. Say it here, with the two ways out.
					if ( \TranslateRocket\Coexistence::on() ) :
						$trr_coex  = \TranslateRocket\Coexistence::active_names();
						$trr_other = \TranslateRocket\Coexistence::other_languages();
						?>
						<div class="trr-wiz-coexist" style="margin:0 0 18px;padding:12px 16px;border-left:4px solid #dba617;background:#fcf9e8;border-radius:6px;font-size:14px;line-height:1.55">
							<p style="margin:0 0 6px"><strong>
							<?php
							/* translators: %s: the other translation plugin, e.g. "Polylang". */
							echo esc_html( sprintf( __( '%s already runs the languages of this site.', 'translate-rocket' ), $trr_coex ) );
							?>
							</strong>
							<?php
							/* translators: %s: the other translation plugin, e.g. "Polylang". */
							echo esc_html( sprintf( __( 'While it is active, TranslateRocket works side by side: it translates, but only you see the result, with Preview. Your visitors keep seeing %s.', 'translate-rocket' ), $trr_coex ) );
							if ( '' !== $trr_other ) {
								echo ' ';
								/* translators: %s: languages, e.g. "Français, Deutsch". */
								echo esc_html( sprintf( __( 'Its languages now: %s.', 'translate-rocket' ), $trr_other ) );
							}
							?>
							</p>
							<p style="margin:0">
							<?php
							if ( \TranslateRocket\Coexistence::nothing_to_import() ) :
								/* translators: %s: the other translation plugin, e.g. "GTranslate". */
								echo esc_html( sprintf( __( 'Translate your site and look at the preview, then deactivate %s: you can put TranslateRocket online with one click.', 'translate-rocket' ), $trr_coex ) );
							else :
							/* translators: %s: the other translation plugin, e.g. "Polylang". */
							echo esc_html( sprintf( __( 'Two ways: import its translations into TranslateRocket, or deactivate %s and let TranslateRocket put your languages online.', 'translate-rocket' ), $trr_coex ) );
							?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket-import' ) ); ?>"><?php esc_html_e( 'Import translations', 'translate-rocket' ); ?></a>
							<?php endif; ?></p>
						</div>
					<?php endif; ?>
					<?php // 3/11/2026 (Federico: «tutto in 2 colonne, testo a sinistra e select e input a destra»): a form, label | control. ?>
					<div class="trr-wiz-form">
						<label class="trr-wiz-lab" for="trr-wiz-source"><?php esc_html_e( 'My site is written in:', 'translate-rocket' ); ?></label>
						<div class="trr-wiz-ctl">
							<select name="source_language" id="trr-wiz-source">
								<?php foreach ( $builtins as $code => $info ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, $source ); ?>><?php echo esc_html( self::lang_option_label( $info ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="trr-wiz-lab"><?php esc_html_e( 'Translate into:', 'translate-rocket' ); ?></div>
						<div class="trr-wiz-ctl">
					<?php self::lang_search_box(); ?>
					<?php
					// 3/11/2026 (on a phone the 100 languages made the one screen 7,000 px, the button at the very bottom): the most
					// used languages, the site's and the owner's own and those already chosen; the rest behind one button (the search
					// box still finds them all). Same words as the Languages page, already translated.
					$trr_pop = array( 'en', 'it', 'es', 'fr', 'de', 'pt', 'pt-br', 'nl', 'ru', 'pl', 'tr', 'ar', 'ja', 'ko', 'zh' );
					foreach ( array( get_locale(), get_user_locale() ) as $trr_loc ) {
						$trr_loc = strtolower( str_replace( '_', '-', (string) $trr_loc ) );
						foreach ( array( $trr_loc, (string) strtok( $trr_loc, '-' ) ) as $trr_c ) {
							if ( isset( $builtins[ $trr_c ] ) ) {
								$trr_pop[] = $trr_c;
								break;
							}
						}
					}
					$trr_pop = array_merge( $trr_pop, array_map( 'strval', $targets ) );
					?>
					<?php // :has() keeps a ticked language in view even before the scripts load; a browser without :has() drops the rule and shows them all ?>
					<style>.trr-wiz-grid.trr-wiz-folded:not(.is-searching) .trr-wiz-target:not(.trr-wiz-pop):not(.is-chosen):not(:has(input:checked)){display:none}</style>
					<div class="trrocket-lang-grid trr-wiz-grid trr-wiz-folded">
						<?php foreach ( $builtins as $code => $info ) : ?>
							<label class="trrocket-lang-item trr-wiz-target<?php echo in_array( (string) $code, $trr_pop, true ) ? ' trr-wiz-pop' : ''; ?><?php echo in_array( $code, $targets, true ) ? ' is-chosen' : ''; ?>" data-code="<?php echo esc_attr( $code ); ?>" data-cerca="<?php echo esc_attr( self::lang_search_text( (string) $code, $info ) ); ?>"<?php echo ( $code === $source ) ? ' style="display:none"' : ''; ?>>
								<input type="checkbox" name="target_languages[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $targets, true ) ); ?> />
								<span class="trrocket-flag"><?php echo wp_kses( \TranslateRocket\Flags::html( (string) $code, (string) ( $info[2] ?? '' ) ) , \TranslateRocket\Kses::html_rules() ); ?></span>
								<span><?php echo esc_html( $info[0] ); ?><?php self::lang_english( $info ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="trr-wiz-allp" style="margin:10px 0 0"><button type="button" class="button button-small" id="trr-wiz-all"><?php echo esc_html( sprintf( /* translators: %d: how many languages there are. */ __( 'Show all languages (%d)', 'translate-rocket' ), count( $builtins ) - 1 ) ); ?></button></p>
						</div>
					</div>
					<?php
					// 3/11/2026 (who left after 12 hours, Chrome, wizard never finished: «too many settings, the AI keys,
					// where to start»): in Chrome and Edge the site translates for free with no key — then the languages
					// are the only question, engine and switcher wait behind «More options».
					?>
					<?php if ( ! defined( 'TRRLABS_VERSION' ) ) : ?>
					<p class="trr-wiz-nolang" id="trr-wiz-nolang" style="margin:22px 0 0;padding:12px 16px;border-left:4px solid #dba617;background:#fcf9e8;border-radius:6px;font-size:14px;line-height:1.55" hidden><?php esc_html_e( 'The translator built into this browser does not know one of the languages you chose. Without any key: ask for TranslateRocket Labs, free — it translates from your server, in every language. Or add a free AI key in «More options».', 'translate-rocket' ); ?> <a href="https://translaterocket.com/labs/?utm_source=plugin&amp;utm_medium=wizard" target="_blank" rel="noopener"><?php esc_html_e( 'About Labs ↗', 'translate-rocket' ); ?></a></p>
					<?php endif; ?>
					<?php
					// 3/11/2026 (second «too complicated» of the day: Chrome, 8 minutes, no language saved — the wall was the key in
					// step 2): ONE screen for everybody. Where this browser cannot translate by itself, it says how to go on anyway.
					?>
					<p class="trr-wiz-slow" id="trr-wiz-slow" style="margin:22px 0 0;padding:12px 16px;border-left:4px solid #2271b1;background:#f0f6fc;border-radius:6px;font-size:14px;line-height:1.55" hidden><?php esc_html_e( 'Press «Finish & start translating»: your languages are saved and one button translates your whole site for free with MyMemory, with no key, in any browser. For more words a day and better quality, add a free AI key now in «More options», or later in AI Translation.', 'translate-rocket' ); ?><?php echo self::wiz_big_note(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?></p>
					<?php if ( ! \TranslateRocket\Coexistence::on() ) : // d1054: side by side the homepage is not translated in front of you (see the box above). ?>
					<p class="trr-wiz-quick" id="trr-wiz-quick" style="margin:22px 0 0;padding:12px 16px;border-left:4px solid #00a32a;background:#edfaef;border-radius:6px;font-size:14px;line-height:1.55" hidden><strong><?php esc_html_e( 'Nothing else to set up: this browser translates your site for free, with no key.', 'translate-rocket' ); ?></strong> <?php esc_html_e( 'Press «Finish & start translating» and your homepage is translated in front of you. The switcher goes in your menu (or floats in a corner).', 'translate-rocket' ); ?><?php echo self::wiz_big_note(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?></p>
					<?php endif; ?>
					<?php
					// 9/12/2026 (uninstall: 7 languages ticked here, 1,561 sentences, no key — 35 sentences in 5 days): how long
					// the free engine alone takes for the languages ticked, said while they are ticked (estimate.js, live).
					\TranslateRocket\Estimate::box( 'wizard' );
					?>
				</section>

				<!-- Step 2: translation method -->
				<section class="trr-wiz-step" data-step="2" hidden>
					<h2><?php esc_html_e( 'How do you want to translate?', 'translate-rocket' ); ?></h2>
					<p class="trr-wiz-lead"><?php esc_html_e( 'You can let an AI do a first pass automatically, or translate by hand — you can always change this later.', 'translate-rocket' ); ?></p>
					<?php
					// 30/9/2026: the answers of people who left the plugin on day one — «too complicated», «I use
					// Firefox» — none with an AI key. A free AI with a free account works in any browser: first here.
					?>
					<label class="trr-wiz-radio">
						<input type="radio" name="trr_method" value="free" checked />
						<span><strong><?php esc_html_e( 'Free AI, with your own free account (recommended)', 'translate-rocket' ); ?></strong><br><?php esc_html_e( 'A Groq key: 2 minutes with a Google account, no card. About 1,000 translations a day, good quality, in any browser — phones and Firefox included.', 'translate-rocket' ); ?></span>
					</label>
					<div class="trr-wiz-free">
						<ol style="margin:6px 0 8px;margin-inline-start:22px">
							<li><?php echo wp_kses( sprintf( /* translators: %s: link to the Groq console */ __( 'Open %s and sign in with Google.', 'translate-rocket' ), '<a href="https://console.groq.com/keys" target="_blank" rel="noopener">console.groq.com/keys ↗</a>' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ); ?></li>
							<li><?php echo wp_kses( __( 'Press <strong>Create API Key</strong>, give it any name, and copy the key (it starts with <code>gsk_</code>).', 'translate-rocket' ), array( 'strong' => array(), 'code' => array() ) ); ?></li>
							<li><?php esc_html_e( 'Paste it here:', 'translate-rocket' ); ?></li>
						</ol>
						<input type="password" name="wiz_free_key" id="trr-wiz-free-key" class="regular-text" placeholder="gsk_…" autocomplete="new-password" data-lpignore="true" data-1p-ignore />
						<button type="button" class="button" id="trr-wiz-free-try" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trrocket_try_free_key' ) ); ?>"><?php esc_html_e( 'Try the key', 'translate-rocket' ); ?></button>
						<span id="trr-wiz-free-out" aria-live="polite" style="margin-left:6px"></span>
						<p class="description" style="margin:6px 0 0"><?php esc_html_e( 'More translations a day with Cloudflare Workers AI, also free: set it up later in AI Translation.', 'translate-rocket' ); ?></p>
					</div>
					<?php $trr_wpk = WordPressKey::offers(); ?>
					<?php if ( $trr_wpk ) : ?>
					<label class="trr-wiz-radio">
						<input type="radio" name="trr_method" value="wpai" />
						<span><strong><?php echo esc_html( sprintf( /* translators: %s: AI provider name, e.g. OpenAI. */ __( 'Use the %s key already saved in WordPress', 'translate-rocket' ), reset( $trr_wpk ) ) ); ?></strong><br><?php echo esc_html( WordPressKey::terms( (string) array_key_first( $trr_wpk ) ) ); ?></span>
					</label>
					<?php endif; ?>
					<label class="trr-wiz-radio">
						<input type="radio" name="trr_method" value="ai" />
						<span><strong><?php esc_html_e( 'Use an AI provider', 'translate-rocket' ); ?></strong><br><?php esc_html_e( 'Paste your own API key. You pay the provider directly — TranslateRocket takes nothing.', 'translate-rocket' ); ?></span>
					</label>
					<div class="trr-wiz-ai" hidden>
						<?php
						// Where to get each key, one click away (a user's suggestion on the support forum, 4/10/2026).
						$wiz_defs = self::provider_defs();
						/* translators: %s: provider name (e.g. OpenAI). */
						$wiz_get = __( 'Get your %s API key ↗', 'translate-rocket' );
						?>
						<select name="wiz_provider" id="trr-wiz-provider">
							<?php foreach ( $prov as $pid => $plabel ) : ?>
								<option value="<?php echo esc_attr( $pid ); ?>" data-signup="<?php echo esc_url( (string) ( $wiz_defs[ $pid ]['signup'] ?? '' ) ); ?>" data-get="<?php echo esc_attr( sprintf( $wiz_get, $plabel ) ); ?>"><?php echo esc_html( $plabel ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="password" name="wiz_key" id="trr-wiz-key" class="regular-text" placeholder="<?php esc_attr_e( 'Paste your API key', 'translate-rocket' ); ?>" autocomplete="new-password" data-lpignore="true" data-1p-ignore />
						<?php $wiz_first = (string) array_key_first( $prov ); ?>
						<p class="trr-wiz-keylink"><a id="trr-wiz-keylink" class="button button-small" href="<?php echo esc_url( (string) ( $wiz_defs[ $wiz_first ]['signup'] ?? '' ) ); ?>" target="_blank" rel="noopener">&#128273; <span><?php echo esc_html( sprintf( $wiz_get, $prov[ $wiz_first ] ) ); ?></span></a></p>
					</div>
					<label class="trr-wiz-radio">
						<input type="radio" name="trr_method" value="manual" />
						<span><strong><?php esc_html_e( 'No API key for now', 'translate-rocket' ); ?></strong><br><?php esc_html_e( 'Translate by hand, or let Chrome and Edge translate the whole site for free from the Translations page — the text never leaves your computer. You can add a key later at any time.', 'translate-rocket' ); ?></span>
					</label>
					<?php // Se questo browser non ha il traduttore integrato, la strada «senza chiave» qui non funziona: lo si dice subito (prova «WordPress nuovo», 24/9/2026). ?>
					<div class="trr-wiz-nobr notice notice-warning inline" id="trr-wiz-nobr" hidden>
						<p><strong><?php esc_html_e( 'This browser cannot translate by itself.', 'translate-rocket' ); ?></strong> <?php esc_html_e( 'The browser translator runs only in recent Chrome and Edge on a computer. From here, choose «Free AI, with your own free account» above: it works in this browser too.', 'translate-rocket' ); ?></p>
						<?php if ( ! defined( 'TRRLABS_VERSION' ) ) : ?>
							<p id="trr-wiz-labs"><?php esc_html_e( 'Or ask for TranslateRocket Labs, free: an add-on that translates from your server with no key, in any browser — phones included.', 'translate-rocket' ); ?>
							<a href="https://translaterocket.com/labs/?utm_source=plugin" target="_blank" rel="noopener"><?php esc_html_e( 'About Labs ↗', 'translate-rocket' ); ?></a></p>
						<?php endif; ?>
					</div>
				</section>

				<!-- Step 3: switcher -->
				<section class="trr-wiz-step" data-step="3" hidden>
					<h2><?php esc_html_e( 'Show the language switcher', 'translate-rocket' ); ?></h2>
					<p class="trr-wiz-lead"><?php esc_html_e( 'How should visitors switch language? You can fine-tune the look later on the Switcher tab.', 'translate-rocket' ); ?></p>
					<?php $trr_ha_menu = array() !== self::switcher_menu_choices(); ?>
					<?php if ( $trr_ha_menu ) : ?>
					<label class="trr-wiz-radio">
						<input type="radio" name="wiz_switcher" value="menu" checked />
						<span><strong><?php esc_html_e( 'In my header menu', 'translate-rocket' ); ?></strong><br><?php esc_html_e( 'The languages become the last item of your theme\'s menu, in its own style — on phones too. Recommended.', 'translate-rocket' ); ?></span>
					</label>
					<?php endif; ?>
					<label class="trr-wiz-radio">
						<input type="radio" name="wiz_switcher" value="floating" <?php checked( ! $trr_ha_menu ); ?> />
						<span><strong><?php esc_html_e( 'Floating button', 'translate-rocket' ); ?></strong><br><?php esc_html_e( 'A small switcher that floats in a corner on every page. Easiest — nothing else to do.', 'translate-rocket' ); ?></span>
					</label>
					<label class="trr-wiz-radio">
						<input type="radio" name="wiz_switcher" value="shortcode" />
						<span><strong><?php esc_html_e( 'I’ll place it myself', 'translate-rocket' ); ?></strong><br><?php
						/* translators: %s: shortcode. */
						echo esc_html( sprintf( __( 'Use the block “Language Switcher”, or the shortcode %s, wherever you like.', 'translate-rocket' ), '[translaterocket_switcher]' ) ); ?></span>
					</label>
				</section>

				<div class="trr-wiz-nav">
					<button type="button" class="button trr-wiz-back" hidden><?php esc_html_e( '← Back', 'translate-rocket' ); ?></button>
					<span class="trr-wiz-spacer"></span>
					<button type="button" class="button trr-wiz-more" hidden><?php esc_html_e( 'More options →', 'translate-rocket' ); ?></button>
					<button type="button" class="button button-primary trr-wiz-next"><?php esc_html_e( 'Next →', 'translate-rocket' ); ?></button>
					<button type="submit" class="button button-primary trr-wiz-finish" hidden><?php esc_html_e( 'Finish & start translating', 'translate-rocket' ); ?></button>
				</div>
			</form>
		</div>
		<?php
		wp_add_inline_script( 'trrocket-admin-info', self::wizard_js() );
	}

	/**
	 * Behaviour for the setup wizard (step navigation + conditional fields).
	 * Returned as a string for wp_add_inline_script().
	 */
	private static function wizard_js(): string {
		return <<<'JS'
( function () {
	var steps = Array.prototype.slice.call( document.querySelectorAll( '.trr-wiz-step' ) );
	var dots  = Array.prototype.slice.call( document.querySelectorAll( '.trr-wiz-steps li' ) );
	var back  = document.querySelector( '.trr-wiz-back' );
	var next  = document.querySelector( '.trr-wiz-next' );
	var finish = document.querySelector( '.trr-wiz-finish' );
	var i = 0;
	function show( n ) {
		i = Math.max( 0, Math.min( steps.length - 1, n ) );
		steps.forEach( function ( s, k ) { s.hidden = ( k !== i ); s.classList.toggle( 'is-current', k === i ); } );
		dots.forEach( function ( d, k ) { d.classList.toggle( 'is-current', k === i ); d.classList.toggle( 'is-done', k < i ); } );
		back.hidden = ( i === 0 );
		next.hidden = ( i === steps.length - 1 );
		finish.hidden = ( i !== steps.length - 1 );
		// The languages are the only question, in every browser (3/11/2026); engine and switcher wait behind «More options».
		if ( more ) { more.hidden = ( 0 !== i ); }
		if ( 0 === i ) { next.hidden = true; finish.hidden = false; }
		// no language ticked: nothing to finish (who left after 8 minutes had saved none)
		finish.disabled = ! document.querySelector( '.trr-wiz-target input:checked' );
		var lista = document.querySelector( '.trr-wiz-steps' );
		if ( lista ) { lista.style.visibility = ( 0 === i ) ? 'hidden' : ''; }
	}
	var more = document.querySelector( '.trr-wiz-more' );
	var quick = false;
	var toccato = false; // the owner picked an engine by hand: never overridden
	document.querySelectorAll( 'input[name="trr_method"]' ).forEach( function ( r ) { r.addEventListener( 'change', function ( e ) { if ( e.isTrusted ) { toccato = true; } } ); } );
	var quickBox = document.getElementById( 'trr-wiz-quick' );
	function puoTradurre( fatto ) {
		var uad = navigator.userAgentData;
		var telefono = ( uad && typeof uad.mobile === 'boolean' ) ? uad.mobile : /Android|iPhone|iPad|iPod|Mobile/i.test( navigator.userAgent || '' );
		if ( telefono || typeof Translator === 'undefined' || ! Translator.availability || ! window.isSecureContext ) { fatto( false ); return; }
		// 3/11/2026: EVERY language chosen, not the first one (Chrome's translator knows Finnish but not Estonian); and
		// only the latest answer counts — two ticks in a row answered in the wrong order showed the long wizard.
		var da = ( ( document.getElementById( 'trr-wiz-source' ) || {} ).value || 'en' ).split( '-' )[ 0 ];
		var verso = Array.prototype.map.call( document.querySelectorAll( '.trr-wiz-target input:checked' ), function ( x ) { return x.value.split( '-' )[ 0 ]; } );
		if ( ! verso.length ) { verso = [ 'en' === da ? 'fr' : 'en' ]; }
		var mio = ++giro;
		Promise.all( verso.map( function ( v ) {
			return Translator.availability( { sourceLanguage: da, targetLanguage: v } ).then( function ( st ) { return !! st && 'unavailable' !== st; } ).catch( function () { return false; } );
		} ) ).then( function ( tutte ) {
			if ( mio === giro ) { fatto( tutte.every( Boolean ) ); }
		} );
	}
	var giro = 0;
	function rapido() {
		puoTradurre( function ( si ) {
			quick = si;
			var scelta = !! document.querySelector( '.trr-wiz-target input:checked' );
			if ( quickBox ) { quickBox.hidden = ! si; }
			var slowBox = document.getElementById( 'trr-wiz-slow' );
			if ( slowBox ) { slowBox.hidden = si || ! scelta; }
			// 3/11/2026: Chrome has no Estonian, no Latvian…: the way without a key for those is Labs — said here.
			var nolang = document.getElementById( 'trr-wiz-nolang' );
			// 10/12/2026 (who left after 4 minutes, site in Catalan, Chrome: «no traduce del catalan a otras lenguas»): this
			// line (ask for Labs or add a key) showed together with the blue one above it, which says the truth since 1.8.32 —
			// one button translates for free with MyMemory, Catalan included. It read as «cannot translate»: no longer shown.
			if ( nolang ) { nolang.hidden = true; }
			if ( si ) {
				// the no-key way becomes the first and chosen one in «How do you want to translate?»
				var man = document.querySelector( 'input[name="trr_method"][value="manual"]' );
				var primo = document.querySelector( '.trr-wiz-step[data-step="2"] .trr-wiz-radio' );
				if ( man ) {
					var lab = man.closest( 'label' );
					if ( lab && primo && lab !== primo ) { primo.parentNode.insertBefore( lab, primo ); }
					if ( ! toccato ) { man.checked = true; }
					man.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
			}
			show( i );
		} );
	}
	if ( more ) { more.addEventListener( 'click', function () { show( 1 ); controllaBrowser(); } ); }
	// Il traduttore del browser c'e'? Solo sui computer, in Chrome ed Edge recenti. Se no, la
	// nota sotto «No API key for now» dice subito che qui quella strada non funziona.
	var nobr = document.getElementById( 'trr-wiz-nobr' );
	function controllaBrowser() {
		if ( ! nobr ) { return; }
		var uad = navigator.userAgentData;
		var telefono = ( uad && typeof uad.mobile === 'boolean' ) ? uad.mobile : /Android|iPhone|iPad|iPod|Mobile/i.test( navigator.userAgent || '' );
		if ( telefono || typeof Translator === 'undefined' || ! Translator.availability || ! window.isSecureContext ) { nobr.hidden = false; return; }
		var da = ( document.getElementById( 'trr-wiz-source' ) || {} ).value || 'en';
		var a = document.querySelector( '.trr-wiz-target input:checked' );
		Translator.availability( { sourceLanguage: da.split( '-' )[ 0 ], targetLanguage: ( a ? a.value : 'it' ).split( '-' )[ 0 ] } )
			.then( function ( st ) { nobr.hidden = !! st && 'unavailable' !== st; } )
			.catch( function () { nobr.hidden = false; } );
	}
	next.addEventListener( 'click', function () { show( i + 1 ); if ( 1 === i ) { controllaBrowser(); } } );
	back.addEventListener( 'click', function () { show( i - 1 ); } );
	// Hide the chosen source language from the targets grid.
	var src = document.getElementById( 'trr-wiz-source' );
	function syncTargets() {
		document.querySelectorAll( '.trr-wiz-target' ).forEach( function ( el ) {
			var isSrc = ( el.getAttribute( 'data-code' ) === src.value );
			el.style.display = isSrc ? 'none' : '';
			if ( isSrc ) { var cb = el.querySelector( 'input' ); if ( cb ) { cb.checked = false; } }
		} );
	}
	if ( src ) { src.addEventListener( 'change', syncTargets ); src.addEventListener( 'change', rapido ); }
	document.querySelectorAll( '.trr-wiz-target input' ).forEach( function ( cb ) { cb.addEventListener( 'change', rapido ); } );
	// the folded list: a ticked language stays in view; one button opens them all (searching: lang_search_box)
	var wizGrid = document.querySelector( '.trr-wiz-grid' );
	var wizAll = document.getElementById( 'trr-wiz-all' );
	document.querySelectorAll( '.trr-wiz-target input' ).forEach( function ( cb ) { cb.addEventListener( 'change', function () { cb.closest( '.trr-wiz-target' ).classList.toggle( 'is-chosen', cb.checked ); } ); } );
	if ( wizAll && wizGrid ) { wizAll.addEventListener( 'click', function () { wizGrid.classList.remove( 'trr-wiz-folded' ); wizAll.parentNode.hidden = true; } ); }
	rapido();
	// Reveal the AI key fields only when "Use an AI provider" is chosen.
	var aiBox = document.querySelector( '.trr-wiz-ai' );
	var freeBox = document.querySelector( '.trr-wiz-free' );
	document.querySelectorAll( 'input[name="trr_method"]' ).forEach( function ( r ) {
		r.addEventListener( 'change', function () {
			var v = document.querySelector( 'input[name=trr_method]:checked' ).value;
			if ( aiBox ) { aiBox.hidden = ( v !== 'ai' ); }
			if ( freeBox ) { freeBox.hidden = ( v !== 'free' ); }
		} );
	} );
	// The «Get your … API key» link follows the provider chosen.
	var wizProv = document.getElementById( 'trr-wiz-provider' );
	var wizLink = document.getElementById( 'trr-wiz-keylink' );
	if ( wizProv && wizLink ) {
		wizProv.addEventListener( 'change', function () {
			var o = wizProv.options[ wizProv.selectedIndex ];
			var url = o ? o.getAttribute( 'data-signup' ) : '';
			wizLink.parentNode.hidden = ! url;
			if ( url ) {
				wizLink.href = url;
				wizLink.querySelector( 'span' ).textContent = o.getAttribute( 'data-get' );
			}
		} );
	}
	// «Try the key»: the server asks Groq for its models with the key just pasted.
	var tryBtn = document.getElementById( 'trr-wiz-free-try' );
	if ( tryBtn ) {
		tryBtn.addEventListener( 'click', function () {
			var out = document.getElementById( 'trr-wiz-free-out' );
			var d = new FormData();
			d.append( 'action', 'trrocket_try_free_key' );
			d.append( 'nonce', tryBtn.getAttribute( 'data-nonce' ) );
			d.append( 'key', document.getElementById( 'trr-wiz-free-key' ).value );
			tryBtn.disabled = true; out.textContent = '…';
			fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: d } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
				out.style.color = j && j.success ? '#00a32a' : '#b32d2e';
				out.textContent = ( j && j.success ? '✓ ' : '✗ ' ) + ( j && j.data ? j.data : '' );
			} ).catch( function () { out.textContent = '✗'; } ).then( function () { tryBtn.disabled = false; } );
		} );
	}
	show( 0 );
}() );
JS;
	}

	/**
	 * Behaviour for the custom-flag picker on the Languages page (palette toggle +
	 * wp.media upload). Config from window.TRRocketFlag. Returned as a string for
	 * wp_add_inline_script().
	 */
	private static function flag_picker_js(): string {
		return <<<'JS'
( function () {
	var btn  = document.querySelector( '.trr-flagpick-btn' );
	var pal  = document.querySelector( '.trr-flagpick' );
	var inp  = document.getElementById( 'trr-custom-flag' );
	var prev = document.querySelector( '.trr-flagpick-preview' );
	if ( ! btn || ! pal || ! inp ) { return; }
	btn.addEventListener( 'click', function ( e ) { e.preventDefault(); pal.hidden = ! pal.hidden; } );
	pal.addEventListener( 'click', function ( e ) {
		var t = e.target.closest ? e.target.closest( '.trr-flagpick-item' ) : null;
		if ( ! t ) { return; }
		e.preventDefault();
		inp.value = t.getAttribute( 'data-val' ) || '';
		if ( prev ) { prev.innerHTML = t.innerHTML; }
		pal.hidden = true;
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest || ! e.target.closest( '.trr-flagpick-wrap' ) ) { pal.hidden = true; }
	} );
	// 7/11/2026: Esc closes the open palette too (it stayed open over the «i» of the next setting).
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! pal.hidden ) { pal.hidden = true; btn.focus(); }
	} );
	// Upload a custom flag image (for languages with no matching country flag).
	var up = pal.querySelector( '.trr-flagpick-upload' );
	if ( up ) {
		var frame;
		var cfg = window.TRRocketFlag || {};
		up.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			if ( ! ( window.wp && wp.media ) ) { return; }
			if ( ! frame ) {
				frame = wp.media( { title: cfg.title, library: { type: 'image' }, multiple: false, button: { text: cfg.useBtn } } );
				frame.on( 'select', function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					if ( att && att.url ) {
						inp.value = 'url:' + att.url;
						if ( prev ) { prev.innerHTML = '<img src="' + att.url + '" style="width:18px;height:12px;object-fit:cover;border-radius:2px;vertical-align:middle" alt="" />'; }
						pal.hidden = true;
					}
				} );
			}
			frame.open();
		} );
	}
}() );
JS;
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page(): void {
		$settings = Settings::get();
		$source   = $settings['source_language'];
		$targets  = (array) $settings['target_languages'];
		?>
		<div class="wrap trrocket-wrap">
			<?php self::header( 'translate-rocket' ); ?>
			<?php if ( View::simple() ) : ?>
				<?php
				// 1.8.8, Simple view: three steps, all free and immediate, the rest under Advanced.
				$prima = '';
				foreach ( $targets as $t ) {
					if ( (string) $t !== (string) $source ) {
						$prima = (string) $t;
						break;
					}
				}
				$guarda = '' !== $prima ? \TranslateRocket\Plugin::instance()->router()->home_for_language( $prima ) : '';
				?>
				<?php
				// 5/11/2026 (Federico: «one click and it translates, stop»): one button that does everything, engine
				// chosen by the plugin. Without languages yet, a single line pointing at the list below.
				$uno = array_values( array_diff( array_map( 'strval', $targets ), array( (string) $source ) ) );
				?>
				<h1 class="trr-page-title"><?php esc_html_e( 'Translate your site', 'translate-rocket' ); ?></h1>
				<?php if ( ! empty( $uno ) ) : ?>
					<?php \TranslateRocket\Admin\OneClick::render(); ?>
				<?php else : ?>
					<p class="trr-oneclick-first"><?php esc_html_e( 'Tick the languages you want below and save: then one button translates the whole site.', 'translate-rocket' ); ?></p>
				<?php endif; ?>
				<?php $guarda = ''; // the one-click card shows its own links at the end ?>
				<ol class="trr-steps3" hidden>
					<li class="<?php echo empty( $targets ) ? 'is-now' : 'is-done'; ?>"><strong><?php esc_html_e( 'Choose the languages', 'translate-rocket' ); ?></strong><span><?php esc_html_e( 'Tick them below and save.', 'translate-rocket' ); ?></span></li>
					<li class="<?php echo empty( $targets ) ? '' : 'is-now'; ?>"><strong><?php esc_html_e( 'Translate, for free', 'translate-rocket' ); ?></strong><span><?php esc_html_e( 'Press «Translate» next to a language: no key, no account.', 'translate-rocket' ); ?></span></li>
					<li><strong><?php esc_html_e( 'Put it online', 'translate-rocket' ); ?></strong><span><?php esc_html_e( 'Flip its switch to Online when you like it.', 'translate-rocket' ); ?></span></li>
				</ol>
				<?php if ( '' !== $guarda ) : ?>
					<p class="trr-steps3-look"><a class="button button-primary" href="<?php echo esc_url( $guarda ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Look at your translated site', 'translate-rocket' ); ?> ↗</a></p>
				<?php endif; ?>
			<?php else : ?>
				<h1 class="trr-page-title"><?php esc_html_e( 'Languages &amp; general', 'translate-rocket' ); ?></h1>
				<?php
				// 1.8.65 (3/12/2026, a Premium customer: «I was missing the BIG TRANSLATE ALL button in advanced view and
				// switched to simple»): the one-button card in the Advanced view too, above the settings.
				if ( array_diff( array_map( 'strval', $targets ), array( (string) $source ) ) ) {
					\TranslateRocket\Admin\OneClick::render();
				}
				?>
			<?php endif; ?>
			<?php // 9/10/2026: the map of what is free (core and Labs) replaces the one-line Labs banner here. ?>
			<div class="trr-adv"><?php \TranslateRocket\Admin\Overview::render(); ?></div>


			<?php if ( empty( $targets ) && ! View::simple() ) : ?>
				<div class="trrocket-card" style="border-left:4px solid #4f46e5">
					<h2>🚀 <?php esc_html_e( 'Quick start', 'translate-rocket' ); ?></h2>
					<ol style="margin:0 0 4px;margin-inline-start:18px;line-height:1.9">
						<li><?php esc_html_e( 'Choose your site language and the languages to translate into — right below.', 'translate-rocket' ); ?></li>
						<li>
							<?php
							printf(
								/* translators: %s: AI Translation page link. */
								esc_html__( 'Translate: add an AI key in %s for one-click translation, or translate by hand on each page.', 'translate-rocket' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-ai' ) ) . '">' . esc_html__( 'AI Translation', 'translate-rocket' ) . '</a>'
							);
							?>
						</li>
						<li>
							<?php
							printf(
								/* translators: %s: Switcher page link. */
								esc_html__( 'Add a language switcher: place the [translaterocket_switcher] shortcode or block, or enable the floating one in %s.', 'translate-rocket' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-switcher' ) ) . '">' . esc_html__( 'Switcher', 'translate-rocket' ) . '</a>'
							);
							?>
						</li>
					</ol>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $targets ) && \TranslateRocket\Coexistence::on() && \TranslateRocket\Coexistence::can_preview() ) : ?>
				<div class="trrocket-card trr-coex-preview" style="border-left:4px solid #0ea5e9">
					<h2>👁 <?php esc_html_e( 'Preview', 'translate-rocket' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: the other translation plugin(s), e.g. "Polylang". */
							esc_html__( '%s is still serving your public site. Open it in a language to see the translations TranslateRocket will show when it goes online: only administrators see these previews, while visitors and search engines keep the site as it is.', 'translate-rocket' ),
							esc_html( \TranslateRocket\Coexistence::active_names() )
						);
						?>
					</p>
					<p style="display:flex;flex-wrap:wrap;gap:8px">
						<?php foreach ( \TranslateRocket\Coexistence::preview_targets() as $code ) : ?>
							<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( \TranslateRocket\Coexistence::preview_url( $code ) ); ?>">
								<?php echo wp_kses( self::lang_html( (string) $code ), \TranslateRocket\Kses::html_rules() ); ?> ↗
							</a>
						<?php endforeach; ?>
					</p>
					<p class="description"><?php esc_html_e( 'To preview a specific page, open it on your site and use Preview in the admin bar, or the Preview link under each page in Pages and Posts.', 'translate-rocket' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'translate-rocket' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'trrocket_save_settings', 'trrocket_settings_nonce' ); ?>
				<div class="trrocket-card trr-card-langs" id="trr-languages">
					<h2><?php esc_html_e( 'Languages', 'translate-rocket' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="trrocket-source"><?php esc_html_e( 'Site language (source)', 'translate-rocket' ); ?></label> <?php $this->info( __( 'The language your existing content is written in. It stays at the site root with no URL prefix and is never translated.', 'translate-rocket' ) ); ?>
							</th>
							<td>
								<select id="trrocket-source" name="source_language">
									<?php foreach ( Languages::all() as $code => $info ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $source, $code ); ?>>
											<?php echo esc_html( self::lang_option_label( $info ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'The language your content is written in. It stays at the site root (no URL prefix).', 'translate-rocket' ); ?></p>
							</td>
						</tr>
					</table>

					<?php // 14/10/2026 (Federico: «può essere allineato in una maniera più efficace»): the same two columns as «Site language» above. ?>
					<div class="trr-into-row">
						<h3 class="trr-into-th"><?php esc_html_e( 'Translate into', 'translate-rocket' ); ?>
							<?php
							$this->info(
								sprintf(
									/* translators: 1: the source language name, 2: the name of the field above, e.g. Site language (source). */
									__( 'The languages visitors can switch to. Each gets its own URL prefix (e.g. /it/) and its own set of translations. Your source language (%1$s) is not in this list: it is the language you translate from — change it in «%2$s» above.', 'translate-rocket' ),
									Languages::label( $source ),
									__( 'Site language (source)', 'translate-rocket' )
								)
							);
							?>
						</h3>
					</div>

					<?php
					// Ogni lingua scelta si porta accanto il suo interruttore: verde
					// quando i visitatori la vedono, grigio finche' la si traduce.
					$offline_ora = (array) ( $settings['offline_languages'] ?? array() );
					$testo_on    = __( 'Online: your visitors see this language. Click to hide it while you work on it.', 'translate-rocket' );
					$testo_off   = __( 'Offline: only you see this language. Click to publish it.', 'translate-rocket' );
					?>
					<?php
					self::lang_search_box();
					?>
						<p class="description trr-into-td trr-under-search trr-offline-hint"><?php esc_html_e( 'A language you add starts offline: only you see it while you translate it. Flip its switch to green when it is ready.', 'translate-rocket' ); ?></p>
					<?php
					// 14/10/2026 (visual check: 80 languages always open made the page 3,900 px, 7,400 on a phone): with
					// languages chosen, only those show; typing in the search box shows every match; one button opens all.
					$trr_chiusa = ! empty( array_diff( (array) $targets, array( $source ) ) );
					$trr_tutte  = count( Languages::all() ) - 1;
					if ( $trr_chiusa ) :
						?>
						<p class="trr-lang-allp" style="margin:-4px 0 10px"><button type="button" class="button button-small" id="trr-lang-all"
							data-open="<?php echo esc_attr( sprintf( /* translators: %d: how many languages there are. */ __( 'Show all languages (%d)', 'translate-rocket' ), $trr_tutte ) ); ?>"
							data-close="<?php esc_attr_e( 'Show only my languages', 'translate-rocket' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: how many languages there are. */ __( 'Show all languages (%d)', 'translate-rocket' ), $trr_tutte ) ); ?></button></p>
						<script>
						// The grid comes after this script: wait for the page (found by collaudo-cerca-lingue, 14/10/2026).
						document.addEventListener( 'DOMContentLoaded', function () {
							var b = document.getElementById( 'trr-lang-all' ), g = document.querySelector( '.trr-lang-grid' ), q = document.querySelector( '.trr-lang-cerca-in' );
							if ( ! b || ! g ) { return; }
							b.addEventListener( 'click', function () {
								var chiusa = g.classList.toggle( 'is-folded' );
								b.textContent = b.getAttribute( chiusa ? 'data-open' : 'data-close' );
							} );
							if ( q ) { q.addEventListener( 'input', function () { g.classList.toggle( 'is-searching', '' !== q.value.trim() ); } ); }
							// a language ticked while searching stays in view after the search is cleared
							g.addEventListener( 'change', function ( e ) {
								var it = e.target.closest && e.target.closest( '.trrocket-lang-item' );
								if ( it && 'target_languages[]' === e.target.name ) { it.classList.toggle( 'is-chosen', e.target.checked ); }
							} );
						} );
						</script>
					<?php endif; ?>
					<div class="trrocket-lang-grid trr-lang-grid<?php echo $trr_chiusa ? ' is-folded' : ''; ?>">
						<?php
						foreach ( Languages::all() as $code => $info ) :
							if ( $code === $source ) {
								continue;
							}
							$scelta = in_array( $code, $targets, true );
							$spenta = in_array( (string) $code, $offline_ora, true );
							?>
							<div class="trrocket-lang-item<?php echo $scelta ? ' is-chosen' : ''; ?><?php echo $spenta ? ' is-offline' : ''; ?>" data-code="<?php echo esc_attr( (string) $code ); ?>" data-cerca="<?php echo esc_attr( self::lang_search_text( (string) $code, $info ) ); ?>"<?php echo $scelta ? ' data-era-scelta="1"' : ''; ?> data-era-spenta="<?php echo $spenta ? '1' : '0'; ?>">
								<label class="trrocket-lang-pick">
									<input type="checkbox" name="target_languages[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( $scelta ); ?> />
									<span class="trrocket-flag"><?php echo wp_kses( \TranslateRocket\Flags::html( (string) $code, (string) ( $info[2] ?? '' ) ) , \TranslateRocket\Kses::html_rules() ); ?></span>
									<span class="trrocket-lang-name"><?php echo esc_html( $info[0] ); ?><?php self::lang_english( $info ); ?></span>
								</label>
								<label class="trr-onoff" data-on="<?php echo esc_attr( $testo_on ); ?>" data-off="<?php echo esc_attr( $testo_off ); ?>" title="<?php echo esc_attr( $spenta ? $testo_off : $testo_on ); ?>">
									<input type="checkbox" class="trr-onoff-in" name="offline_languages[]" value="<?php echo esc_attr( (string) $code ); ?>" <?php checked( $spenta ); ?> />
									<span class="trr-onoff-track" aria-hidden="true"><span class="trr-onoff-dot"></span></span>
									<span class="trr-onoff-tag trr-onoff-yes"><?php esc_html_e( 'online', 'translate-rocket' ); ?></span>
									<span class="trr-onoff-tag trr-onoff-no"><?php esc_html_e( 'offline', 'translate-rocket' ); ?></span>
								</label>
							</div>
						<?php endforeach; ?>
					</div>
					<?php
					// 15/11/2026 (ticket #16, Alain: «even simple sentences weren't being translated»): he switched French online
					// with a third of the sentences still untranslated, and nothing told him visitors would read them in English.
					// Switching a language online now says, right here, how many sentences are still missing (lang-online.js).
					?>
					<div class="notice notice-warning inline trr-online-warn" hidden
						data-line="<?php echo esc_attr( sprintf( /* translators: 1: language name, 2: sentences still untranslated, 3: all sentences, 4: the site language. */ __( '%1$s: %2$s of %3$s sentences are not translated yet. If you save now, visitors will read them in %4$s.', 'translate-rocket' ), '%1$s', '%2$s', '%3$s', Languages::label( (string) $source ) ) ); ?>"
						data-button="<?php esc_attr_e( 'Translate them first', 'translate-rocket' ); ?>"></div>
					<?php
					// 9/12/2026 (uninstall: 7 languages × 1,561 sentences, no key — 35 sentences in 5 days): under the list, how
					// long the free engine alone takes for the languages ticked right now (estimate.js; it stays quiet while
					// the ticks are the saved ones and the card above already says it).
					\TranslateRocket\Estimate::box( 'languages' );
					?>

					<?php
					// Quali fra le lingue scelte sono ancora in lavorazione.
					// La sezione compare solo se una lingua c'e' davvero: su un
					// sito appena installato non serve a niente. L'interruttore vero
					// sta sopra, accanto alla lingua: qui si legge soltanto com'e'
					// messo, insieme a quanto manca da tradurre.
					$scelte = array_values( array_filter( (array) $targets, static function ( $c ) use ( $source ) {
						return $c !== $source;
					} ) );
					if ( ! empty( $scelte ) ) :
						?>
					<div class="trr-lang-state">
						<h3><?php esc_html_e( 'Published, or still being translated?', 'translate-rocket' ); ?>
							<?php $this->info( __( 'A language kept offline is invisible to visitors: it is left out of the language switcher, out of your sitemap and out of the hreflang tags, and anyone landing on one of its URLs is sent to your default language. You keep working on it normally — and you can see it on the real pages, because whoever can preview still sees everything. Put it online when you are happy with it.', 'translate-rocket' ) ); ?>
						</h3>
						<p class="description"><?php esc_html_e( 'Add a language today, publish it when it is ready. While it is offline, nothing half-translated reaches your visitors or Google.', 'translate-rocket' ); ?></p>
						<?php $trr_live_now = AutoPage::live(); // the hourglass is right from the first paint ?>
						<table class="trr-lang-state-table">
							<tbody>
							<?php
							foreach ( $scelte as $code ) :
								$nome    = Languages::label( (string) $code );
								$manca   = \TranslateRocket\Strings::untranslated_count( (string) $code, true );
								$fatte   = \TranslateRocket\Strings::translated_count( (string) $code, true );
								$totale  = $manca + $fatte;
								$perc    = $totale > 0 ? (int) floor( 100 * $fatte / $totale ) : 0; // floor: 99.6% is not «100%»
								$is_off  = in_array( (string) $code, $offline_ora, true );
								?>
								<tr class="<?php echo $is_off ? 'is-offline' : ''; ?>" data-era-spenta="<?php echo $is_off ? '1' : '0'; ?>" data-code="<?php echo esc_attr( (string) $code ); ?>" data-trr-live="<?php echo esc_attr( (string) $code ); ?>" data-manca="<?php echo (int) $manca; ?>" data-totale="<?php echo (int) $totale; ?>" data-nome="<?php echo esc_attr( $nome ); ?>" data-vai="<?php echo esc_url( add_query_arg( 'trr_go', '1', $this->editor_url( (string) $code ) ) ); ?>">
									<th scope="row">
										<span class="trrocket-flag"><?php echo wp_kses( \TranslateRocket\Flags::html( (string) $code, '' ), \TranslateRocket\Kses::html_rules() ); ?></span>
										<strong><?php echo esc_html( $nome ); ?></strong>
										<code>/<?php echo esc_html( (string) $code ); ?>/</code>
									</th>
									<td class="trr-lang-state-prog">
										<?php
											// 9/10/2026 (Federico: «cliccando ti porta alla pagina traduzioni della corrispondente lingua»):
											// the bar and the percentage open the Strings page of that language, and a button beside them says so.
											$vai = $this->editor_url( (string) $code );
											?>
											<?php if ( $totale > 0 ) : ?>
											<a class="trr-lang-state-link" href="<?php echo esc_url( $vai ); ?>">
											<div class="trr-prog" title="<?php echo esc_attr( sprintf( /* translators: 1: translated strings, 2: total strings. */ __( '%1$d of %2$d translated', 'translate-rocket' ), $fatte, $totale ) ); ?>">
												<?php
												// Il colore va scritto qui: .trr-prog-fill non ne ha uno suo, e
												// senza questo la barra restava una vaschetta grigia vuota anche
												// al 98%. Rosso -> giallo -> verde, come le altre barre.
												$tinta = self::hsl_to_hex( (int) round( $perc * 1.2 ), 72, 45 );
												?>
												<div class="trr-prog-bar"><div class="trr-prog-fill" style="width:<?php echo (int) $perc; ?>%;background:<?php echo esc_attr( $tinta ); ?>"></div></div>
											</div>
											<span class="trr-busy" <?php echo empty( $trr_live_now[ (string) $code ]['busy'] ) ? 'hidden' : ''; ?> aria-label="<?php esc_attr_e( 'Being translated now', 'translate-rocket' ); ?>">⏳</span><span class="trr-lang-state-pc"><?php echo (int) $perc; ?>%</span>
												<span class="trr-auto-n description"><?php echo (int) $fatte . ' / ' . (int) $totale; ?></span>
											</a>
										<?php else : ?>
											<span class="description"><?php esc_html_e( 'nothing collected yet', 'translate-rocket' ); ?></span>
										<?php endif; ?>
									</td>
									<td class="trr-lang-state-go">
										<?php // 20/10/2026: «Translate» translates — the Translations screen starts by itself (trr_go, see engine_js()). ?>
										<a class="button button-small<?php echo $manca > 0 ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $manca > 0 ? add_query_arg( 'trr_go', '1', $vai ) : $vai ); ?>"><?php esc_html_e( 'Translate', 'translate-rocket' ); ?></a>
									</td>
									<td class="trr-lang-state-switch">
										<span class="trr-state-pill trr-state-yes"><?php esc_html_e( 'online', 'translate-rocket' ); ?></span>
										<span class="trr-state-pill trr-state-no"><?php esc_html_e( 'offline', 'translate-rocket' ); ?></span>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<script><?php echo AutoPage::live_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
					</div>
					<?php endif; ?>

					<?php
					$customs = ( isset( $settings['custom_languages'] ) && is_array( $settings['custom_languages'] ) ) ? $settings['custom_languages'] : array();
					?>
					<div class="trr-custom-langs trr-adv">
						<h3><?php esc_html_e( 'Custom language', 'translate-rocket' ); ?> <?php $this->info( __( 'Not in the list? Add your own: a short code (used in the URL, e.g. /la/), a name, and a flag picked from the list. After saving it appears among the languages above — tick it to enable.', 'translate-rocket' ) ); ?></h3>
						<?php if ( ! empty( $customs ) ) : ?>
							<ul class="trr-custom-list">
								<?php foreach ( $customs as $code => $info ) : ?>
									<li>
										<span class="trrocket-flag"><?php echo wp_kses( \TranslateRocket\Flags::html( (string) $code, (string) ( $info[2] ?? '' ) ) , \TranslateRocket\Kses::html_rules() ); ?></span>
										<strong><?php echo esc_html( (string) ( $info[0] ?? $code ) ); ?></strong>
										<code>/<?php echo esc_html( (string) $code ); ?>/</code>
										<label class="trr-custom-remove"><input type="checkbox" name="remove_custom[]" value="<?php echo esc_attr( (string) $code ); ?>"> <?php esc_html_e( 'remove', 'translate-rocket' ); ?></label>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php $flag_codes = \TranslateRocket\Flags::codes(); ?>
						<div class="trr-custom-add">
							<label class="trr-custom-field">
								<span class="trr-custom-flabel"><?php esc_html_e( 'Code', 'translate-rocket' ); ?></span>
								<input type="text" name="custom_lang_code" value="" placeholder="<?php esc_attr_e( 'e.g. la', 'translate-rocket' ); ?>" size="8" maxlength="8" />
							</label>
							<label class="trr-custom-field">
								<span class="trr-custom-flabel"><?php esc_html_e( 'Name', 'translate-rocket' ); ?></span>
								<input type="text" name="custom_lang_name" value="" placeholder="<?php esc_attr_e( 'e.g. Latina', 'translate-rocket' ); ?>" />
							</label>
							<span class="trr-custom-field trr-flagpick-wrap">
								<span class="trr-custom-flabel"><?php esc_html_e( 'Flag', 'translate-rocket' ); ?></span>
								<input type="hidden" name="custom_lang_flag" id="trr-custom-flag" value="" />
								<button type="button" class="button trr-flagpick-btn"><span class="trr-flagpick-preview" aria-hidden="true">&#127760;</span> <?php esc_html_e( 'Choose…', 'translate-rocket' ); ?> &#9662;</button>
								<span class="trr-flagpick" hidden>
									<button type="button" class="trr-flagpick-item" data-val="" title="<?php esc_attr_e( 'No flag (globe)', 'translate-rocket' ); ?>"><span class="trr-flagpick-globe">&#127760;</span></button>
									<?php foreach ( $flag_codes as $fc ) : ?>
										<button type="button" class="trr-flagpick-item" data-val="svg:<?php echo esc_attr( $fc ); ?>" title="<?php echo esc_attr( strtoupper( (string) preg_replace( '/^c-|-lang$/', '', (string) $fc ) ) ); ?>"><?php echo wp_kses( \TranslateRocket\Flags::svg( (string) $fc ) , \TranslateRocket\Kses::html_rules() ); ?></button>
									<?php endforeach; ?>
									<button type="button" class="trr-flagpick-upload"><span class="dashicons dashicons-upload"></span> <?php esc_html_e( 'Upload your own…', 'translate-rocket' ); ?></button>
								</span>
							</span>
							<button type="submit" class="button button-secondary trr-custom-addbtn"><?php esc_html_e( '+ Add language', 'translate-rocket' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Enter a code (it becomes the URL prefix, e.g. /la/) and a name, then pick a flag: choose one from the list, upload your own image (for a region or language with no country flag), or leave the 🌐 globe.', 'translate-rocket' ); ?></p>
						<?php
						$flag_data = 'window.TRRocketFlag=' . wp_json_encode(
							array(
								'title'  => __( 'Choose a flag image', 'translate-rocket' ),
								'useBtn' => __( 'Use this image', 'translate-rocket' ),
							)
						) . ';';
						wp_add_inline_script( 'trrocket-admin-info', $flag_data . self::flag_picker_js() );
						?>
					</div>

					<?php
					// 1.8.36: Serbian is written in two alphabets; the engines mixed them on the same page.
					if ( in_array( 'sr', (array) ( $settings['target_languages'] ?? array() ), true ) ) :
						$alfabeto = \TranslateRocket\Script::choice( 'sr' );
						$avanzo   = \TranslateRocket\Script::progress( 'sr' );
						?>
					<table class="form-table trr-script-sr" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Serbian alphabet', 'translate-rocket' ); ?> <?php $this->info( __( 'Serbian is written in Latin and in Cyrillic letters. Without a choice each engine picks its own, and both can end up on the same page. Choose one: the AI is told to use it, every new translation is converted to it when it is saved (whatever engine made it), the Serbian translations already saved are converted in the background, and WordPress\'s and WooCommerce\'s own Serbian texts follow too. From Cyrillic to Latin the conversion is exact, letter by letter. From Latin to Cyrillic, words that are also in your original text (brand and model names), codes and short acronyms stay in Latin.', 'translate-rocket' ) ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;"><input type="radio" name="script_sr" value="latn" <?php checked( \TranslateRocket\Script::LATIN, $alfabeto ); ?> /> <?php esc_html_e( 'Latin (latinica) — Srpski', 'translate-rocket' ); ?></label>
								<label style="display:block;margin-bottom:6px;"><input type="radio" name="script_sr" value="cyrl" <?php checked( \TranslateRocket\Script::CYRILLIC, $alfabeto ); ?> /> <?php esc_html_e( 'Cyrillic (ћирилица) — Српски', 'translate-rocket' ); ?></label>
								<label style="display:block;margin-bottom:6px;"><input type="radio" name="script_sr" value="" <?php checked( '', $alfabeto ); ?> /> <?php esc_html_e( 'No choice — as each engine writes it (the two alphabets can mix)', 'translate-rocket' ); ?></label>
								<?php if ( '' !== $alfabeto && ! $avanzo['done'] ) : ?>
									<p class="description"><?php echo esc_html( sprintf( /* translators: %s: number of translations */ __( 'Converting the Serbian translations already saved, in the background… %s changed so far.', 'translate-rocket' ), number_format_i18n( $avanzo['changed'] ) ) ); ?></p>
								<?php elseif ( '' !== $alfabeto && $avanzo['changed'] > 0 ) : ?>
									<p class="description">&#10003; <?php echo esc_html( sprintf( /* translators: %s: number of translations */ __( 'Done: %s Serbian translations converted.', 'translate-rocket' ), number_format_i18n( $avanzo['changed'] ) ) ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					</table>
					<?php endif; ?>

					<?php
					// 1.8.49 (Tom, Austria: «statt der deutschen Flagge eine österreichische»): the flag of each language of the
					// site that is spoken in several countries — the original language too.
					$trr_va    = \TranslateRocket\Flags::variants();
					$trr_flang = array_values( array_unique( array_merge( array( (string) ( $settings['source_language'] ?? '' ) ), (array) ( $settings['target_languages'] ?? array() ) ) ) );
					$trr_flang = array_values( array_filter( $trr_flang, static function ( $c ) use ( $trr_va ) { return isset( $trr_va[ $c ] ); } ) );
					if ( ! empty( $trr_flang ) ) :
						$trr_fsel = (array) ( $settings['flag_choice'] ?? array() );
						?>
					<table class="form-table trr-adv trr-flag-choice" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Flags', 'translate-rocket' ); ?> <?php $this->info( __( 'A language spoken in several countries can show the flag of your country in the language switcher: German with the Austrian or Swiss flag, English with the American one, Spanish with the Mexican one, and so on. Only the flag changes: the language, its address (/de/) and the translations stay the same.', 'translate-rocket' ) ); ?></th>
							<td>
								<?php foreach ( $trr_flang as $trr_l ) : ?>
									<fieldset class="trr-flag-row" style="margin-bottom:10px;text-align:start;">
										<legend style="font-weight:600;margin-bottom:4px;text-align:start;"><?php echo esc_html( Languages::label( $trr_l ) ); ?></legend>
										<?php
										$trr_ora = (string) ( $trr_fsel[ $trr_l ] ?? '' );
										$trr_ora = isset( $trr_va[ $trr_l ][ $trr_ora ] ) ? $trr_ora : (string) array_key_first( $trr_va[ $trr_l ] );
										foreach ( $trr_va[ $trr_l ] as $trr_c => $trr_nome ) :
											?>
											<label style="display:inline-flex;align-items:center;gap:5px;margin:0 0 6px;margin-inline-end:14px;">
												<input type="radio" name="flag_choice[<?php echo esc_attr( $trr_l ); ?>]" value="<?php echo esc_attr( $trr_c ); ?>" <?php checked( $trr_ora, $trr_c ); ?> />
												<span class="trrocket-flag"><?php echo wp_kses( \TranslateRocket\Flags::country( $trr_c ), \TranslateRocket\Kses::html_rules() ); ?></span>
												<?php echo esc_html( $trr_nome ); ?>
											</label>
										<?php endforeach; ?>
									</fieldset>
								<?php endforeach; ?>
							</td>
						</tr>
					</table>
					<?php endif; ?>

					<table class="form-table trr-adv" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Who sees the translations', 'translate-rocket' ); ?> <?php $this->info( __( 'Preview mode: keep the translated site visible to administrators only, e.g. to review an import from another plugin on the real pages before going live. Visitors keep seeing the default language (language URLs redirect, the switcher is hidden and no hreflang/sitemap signals are sent). Switch back to "Everyone" to publish instantly.', 'translate-rocket' ) ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;">
									<input type="radio" name="serve_mode" value="everyone" <?php checked( 'admins' !== ( $settings['serve_mode'] ?? 'everyone' ) ); ?> />
									<?php esc_html_e( 'Everyone — translations are live', 'translate-rocket' ); ?>
								</label>
								<label style="display:block;">
									<input type="radio" name="serve_mode" value="admins" <?php checked( 'admins' === ( $settings['serve_mode'] ?? 'everyone' ) ); ?> />
									<?php esc_html_e( 'Administrators only — preview mode, visitors keep seeing the default language', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'Everyone', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr id="trr-set-seo">
							<th scope="row"><?php esc_html_e( 'SEO meta', 'translate-rocket' ); ?> <?php $this->info( __( 'Also translate the SEO title and meta description — the text shown in Google results and the browser tab.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="translate_meta" value="1" <?php checked( ! empty( $settings['translate_meta'] ) ); ?> />
									<?php esc_html_e( 'Translate SEO title and meta description tags', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr id="trr-set-page-slugs">
							<th scope="row"><?php esc_html_e( 'Page addresses', 'translate-rocket' ); ?> <?php $this->info( __( 'On: each page, post and product gets in every language the address made from its translated title, for example /it/chi-siamo/ instead of /it/about-us/. Visitors and search engines that open the original address are sent to the new one (301). An address you typed in the editor is never changed, and once made an address stays the same even if you edit the translation later. Off: every language uses your own address again, also for the addresses already made (they are kept, and come back if you switch this on again); visitors who open one of them are sent to the original address with a 301. An address you typed in the editor stays in use.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="translate_slugs" value="1" <?php checked( ! empty( $settings['translate_slugs'] ) ); ?> />
									<?php esc_html_e( 'Translate the addresses of pages and posts', 'translate-rocket' ); ?>
								</label>
								<?php
								// 1.8.65 (3/12/2026, a Premium customer: «optimize the text… it runs with wp-cron in the next
								// hour»): when the work happens, said plainly, as AutoSlugs does it.
								echo '<p class="description">' . esc_html__( 'It works in the background with WP-Cron: it starts about a minute after you switch this on and save, makes the addresses a few seconds at a time until every page is done, then looks again every hour for pages translated since. A page gets its address once its title is translated; a title that stays the same in a language (a name) keeps the original address. WP-Cron runs when someone opens the site. The Translations list shows each page\'s address.', 'translate-rocket' ) . '</p>';
								if ( ! empty( $settings['translate_slugs'] ) ) {
									global $wpdb;
									$trr_fatti = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_trrocket\_slug\_auto\_%'" ); // phpcs:ignore WordPress.DB
									/* translators: %d: number of addresses made so far. */
									echo '<p class="description">' . esc_html( sprintf( __( 'Translated addresses made so far: %d. New translations get theirs within the hour.', 'translate-rocket' ), $trr_fatti ) ) . '</p>';
									// 1.8.65: WP-Cron switched off, or the next pass long overdue: said here, where one waits for it.
									$trr_next = wp_next_scheduled( \TranslateRocket\AutoSlugs::HOOK );
									if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
										echo '<p class="description trr-addr-cron">' . esc_html__( 'WP-Cron is switched off on this site (DISABLE_WP_CRON): the addresses are made only when your server runs wp-cron.php.', 'translate-rocket' ) . '</p>';
									} elseif ( $trr_next && $trr_next < time() - 2 * HOUR_IN_SECONDS ) {
										echo '<p class="description trr-addr-cron">' . esc_html__( 'The last pass is more than two hours late: WP-Cron does not seem to run on this site.', 'translate-rocket' ) . '</p>';
									}
								}
								?>
								<?php \TranslateRocket\Admin\PremiumNote::hint( 'addresses' ); ?>
							</td>
						</tr>
						<?php
						$trr_so_langs = array_values( array_map( 'strtolower', (array) ( $settings['target_languages'] ?? array() ) ) );
						if ( $trr_so_langs ) :
							?>
						<tr id="trr-set-slugs-original">
							<th scope="row"><?php esc_html_e( 'Languages that keep the original addresses', 'translate-rocket' ); ?> <?php $this->info( __( 'For the languages you tick, pages, categories and fixed words keep your own address, for example /ja/about-us/. Useful for Japanese, Chinese, Korean and other scripts, whose translated addresses turn into a long code such as %e6%9c%80 when copied. Translated addresses already made move to the original one with a 301; an address you typed by hand stays in use.', 'translate-rocket' ) ); ?></th>
							<td>
								<input type="hidden" name="slugs_original_shown" value="1" />
								<?php foreach ( $trr_so_langs as $trr_l ) : ?>
									<label style="display:inline-flex;align-items:center;gap:5px;margin:0 0 6px;margin-inline-end:14px;">
										<input type="checkbox" name="slugs_original[]" value="<?php echo esc_attr( $trr_l ); ?>" <?php checked( in_array( $trr_l, array_map( 'strtolower', (array) ( $settings['slugs_original'] ?? array() ) ), true ) ); ?> />
										<?php echo esc_html( Languages::label( $trr_l ) ); ?>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'None ticked: every language follows the choices above and below.', 'translate-rocket' ); ?></p>
							</td>
						</tr>
						<?php endif; ?>
						<tr id="trr-set-term-slugs">
							<th scope="row"><?php esc_html_e( 'Category and tag addresses', 'translate-rocket' ); ?> <?php $this->info( __( 'On: the address of a category or tag uses its translated name in each language, for example /de/product-category/drucker/. Off: every language keeps your own slug, for example /de/product-category/printers/ — useful if search engines already know those addresses. Translated addresses already visited keep working: with this off they move to the plain address with a 301.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="translate_term_slugs" value="1" <?php checked( ! isset( $settings['translate_term_slugs'] ) || ! empty( $settings['translate_term_slugs'] ) ); ?> />
									<?php esc_html_e( 'Translate the addresses of categories and tags', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr id="trr-set-url-bases">
							<th scope="row"><?php esc_html_e( 'Fixed words in addresses', 'translate-rocket' ); ?> <?php $this->info( __( 'On: the fixed first word of archive and product addresses is translated too, for example /it/prodotto/borsa/ and /de/kategorie/reisen/ instead of /it/product/borsa/ and /de/category/reisen/. Links, hreflang, the language switcher and the sitemap follow, and the address with the original word moves to the translated one with a 301. Common words (category, tag, product, product category, product tag) are built in for 33 languages; you can type your own below. Off: the addresses keep your words, and translated ones already visited move back with a 301.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="translate_url_bases" value="1" <?php checked( ! empty( $settings['translate_url_bases'] ) ); ?> />
									<?php esc_html_e( 'Translate /category/, /tag/, /product/ and the other fixed words', 'translate-rocket' ); ?>
								</label>
								<?php
								$trr_bases = ! empty( $settings['translate_url_bases'] ) ? \TranslateRocket\UrlBases::bases() : array();
								$trr_langs = array_values( array_map( 'strtolower', (array) ( $settings['target_languages'] ?? array() ) ) );
								if ( $trr_bases && $trr_langs ) {
									$trr_custom = isset( $settings['url_bases_custom'] ) && is_array( $settings['url_bases_custom'] ) ? $settings['url_bases_custom'] : array();
									$trr_map    = \TranslateRocket\UrlBases::map();
									echo '<details style="margin-top:10px"><summary>' . esc_html__( 'See or change the words', 'translate-rocket' ) . '</summary>';
									echo '<p class="description">' . esc_html__( 'Leave a box empty to use the suggested word. A word the site already uses elsewhere is skipped.', 'translate-rocket' ) . '</p>';
									echo '<div style="overflow-x:auto;max-width:100%"><table class="widefat striped" style="margin-top:8px;width:auto"><thead><tr><th>' . esc_html__( 'Language', 'translate-rocket' ) . '</th>';
									foreach ( $trr_bases as $trr_b => $trr_i ) {
										echo '<th><code>/' . esc_html( $trr_b ) . '/</code></th>';
									}
									echo '</tr></thead><tbody>';
									foreach ( $trr_langs as $trr_l ) {
										echo '<tr><td><strong>' . esc_html( strtoupper( $trr_l ) ) . '</strong></td>';
										foreach ( $trr_bases as $trr_b => $trr_i ) {
											$trr_val = (string) ( $trr_custom[ $trr_l ][ $trr_b ] ?? '' );
											$trr_ph  = rawurldecode( (string) ( $trr_map[ $trr_l ][ $trr_b ] ?? \TranslateRocket\UrlBases::suggestion( $trr_b, $trr_i, $trr_l ) ) );
											echo '<td><input type="text" class="regular-text" style="width:11em" name="url_bases_custom[' . esc_attr( $trr_l ) . '][' . esc_attr( $trr_b ) . ']" value="' . esc_attr( rawurldecode( $trr_val ) ) . '" placeholder="' . esc_attr( '' !== $trr_ph ? $trr_ph : $trr_b ) . '" /></td>';
										}
										echo '</tr>';
									}
									echo '</tbody></table></div></details>';
								}
								?>
							</td>
						</tr>
						<tr id="trr-set-inplace">
							<th scope="row"><?php esc_html_e( 'Translate without changing addresses', 'translate-rocket' ); ?> <?php $this->info( __( 'For a site that cannot serve the language addresses (/it/, /de/…): a server rule or a firewall answers them, or the permalinks are plain. The visitor stays on the same address and the language changes on the page, with the same translations, engines and memory as always. The choice is kept in the visitor\'s browser only. Search engines see one address, so they index the original language only: when the language addresses work, leave this off. «Only these pages» is for a page that the usual translation breaks: that page changes language on the spot, the rest of the site keeps its addresses.', 'translate-rocket' ), self::doc( '/features/translate-without-changing-addresses/' ) ); ?></th>
							<td>
								<?php $trr_ip = \TranslateRocket\Frontend\InPlace::settings(); ?>
								<fieldset class="trr-inplace">
									<label><input type="radio" name="inplace_mode" value="off" <?php checked( 'off', $trr_ip['mode'] ); ?> /> <?php esc_html_e( 'Off: every language has its own address', 'translate-rocket' ); ?></label><br />
									<label><input type="radio" name="inplace_mode" value="pages" <?php checked( 'pages', $trr_ip['mode'] ); ?> /> <?php esc_html_e( 'Only these pages', 'translate-rocket' ); ?></label><br />
									<label><input type="radio" name="inplace_mode" value="site" <?php checked( 'site', $trr_ip['mode'] ); ?> /> <?php esc_html_e( 'The whole site', 'translate-rocket' ); ?></label>
								</fieldset>
								<p style="margin:8px 0 2px"><label for="trr-inplace-pages"><?php esc_html_e( 'Pages translated on the spot, one address per line:', 'translate-rocket' ); ?></label></p>
								<textarea id="trr-inplace-pages" name="inplace_pages" rows="3" class="large-text code" placeholder="/booking/&#10;/contact/"><?php echo esc_textarea( implode( "\n", (array) ( $settings['inplace']['pages'] ?? array() ) ) ); ?></textarea>
								<p class="description"><?php esc_html_e( 'With «The whole site» the languages have no address of their own: search engines index your original language only.', 'translate-rocket' ); ?></p>
								<?php $this->consigliato( __( 'off', 'translate-rocket' ) ); ?>
								<?php // The box «this address does not work» leads here: in the Simple view this table is hidden, so the link opens it. ?>
								<script>(function(){function go(){if('#trr-set-inplace'!==location.hash){return;}var r=document.getElementById('trr-set-inplace'),t=r&&r.closest('.trr-adv');if(t){t.classList.remove('trr-adv');}if(r){r.scrollIntoView({block:'center'});r.style.outline='2px solid #4f46e5';}}go();window.addEventListener('hashchange',go);})();</script>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Interface language', 'translate-rocket' ); ?> <?php $this->info( __( 'Show menus, buttons and theme/plugin labels in the visitor\'s language using WordPress\' own official translations — no AI, nothing to manage. The needed language packs are downloaded automatically. Turn off to leave the interface in the site language.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="translate_interface" value="1" <?php checked( ! empty( $settings['translate_interface'] ) ); ?> />
									<?php esc_html_e( 'Use WordPress\' own translations for the interface', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Text added by scripts', 'translate-rocket' ); ?> <?php $this->info( __( 'A pop-up, a message after a click, a booking widget: some text is written by JavaScript only for visitors, so you never see it and it stays untranslated. With this on, the browser of a visitor reports such text from the pages in the language of your site, and it joins the sentences to translate once two different visitors reported the same one. Nothing with a number, an «@» or a link is taken, never from someone who is logged in, never on the cart, the checkout or the account. No translation engine is called.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="collect_from_visitors" value="1" <?php checked( ! array_key_exists( 'collect_from_visitors', $settings ) || ! empty( $settings['collect_from_visitors'] ) ); ?> />
									<?php esc_html_e( 'Also collect the text that scripts show only to visitors', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Auto-redirect', 'translate-rocket' ); ?> <?php $this->info( __( 'On their first visit, send visitors to the version matching their browser language (remembered with a cookie, only once). Never redirects search engines or logged-in users.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="auto_redirect" value="1" <?php checked( ! empty( $settings['auto_redirect'] ) ); ?> />
									<?php esc_html_e( 'Redirect new visitors to their browser language', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'off (better for search engines)', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Search in every language', 'translate-rocket' ); ?> <?php $this->info( __( 'Without this, the search box of a translated page finds nothing: WordPress searches the text in your site\'s own language. With it, a visitor on /it/ who types «colazione» finds your page about breakfast. Only the text you wrote for each page counts — its title, excerpt and content — never menus, buttons, footers or cookie banners, which are on every page. Every word must be on the page, the title weighs most, and the theme\'s own search box, Elementor\'s search widget and the Search block work as they are. The index builds by itself in the background and follows every change.', 'translate-rocket' ), self::doc( '/features/search-every-language/' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="translated_search" value="1" <?php checked( ! isset( $settings['translated_search'] ) || ! empty( $settings['translated_search'] ) ); ?> />
									<?php esc_html_e( 'The site search finds pages by their translated text', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<?php
						// 1.8.8: only where iubenda is in use (or was set up here): one line per language.
						$iub = \TranslateRocket\Integrations\ConsentBanners::policies();
						if ( $iub || defined( 'IUB_CS_VERSION' ) || class_exists( 'iubenda_Cookie_Law_Solution' ) || is_plugin_active( 'iubenda-cookie-law-solution/iubenda_cookie_solution.php' ) ) :
							$righe_iub = '';
							foreach ( $iub as $l => $id ) {
								$righe_iub .= $l . '=' . $id . "\n";
							}
							?>
						<tr>
							<th scope="row"><?php esc_html_e( 'iubenda policy per language', 'translate-rocket' ); ?> <?php $this->info( __( 'The iubenda cookie banner already speaks the language of each page: TranslateRocket tells it which one, and never translates its legal text. If you have a privacy policy in each language on iubenda, write its number here, one per line (for example en=12345678): on the English pages the banner and its links open the English policy. With the new iubenda multilingual snippet you need nothing here.', 'translate-rocket' ) ); ?></th>
							<td>
								<textarea name="iubenda_policies" rows="3" cols="30" class="code" placeholder="en=12345678&#10;de=23456789"><?php echo esc_textarea( $righe_iub ); ?></textarea>
							</td>
						</tr>
						<?php endif; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Visits per language', 'translate-rocket' ); ?> <?php $this->info( __( 'How many visits each language gets, its most read pages, and the languages your visitors\' browsers speak — so you see which language is worth adding next. Counted by a small signal the browser sends after the page has loaded (it works with page caches and CDNs too): no cookie, no IP address, nothing personal, so no consent banner is needed for it. Robots, search engines and administrators are not counted. The numbers appear on this screen, below.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="stats" value="1" <?php checked( ! empty( $settings['stats'] ) ); ?> />
									<?php esc_html_e( 'Count the visits of each language (no cookies)', 'translate-rocket' ); ?>
								</label>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'A different menu per language', 'translate-rocket' ); ?> <?php $this->info( __( 'Usually each language shows your menu, translated. Here a language can have a whole menu of its own instead: other pages, another order, written in that language (it is not translated). How: 1) in Appearance → Menus (block themes: in the Site Editor) create the menu and name it, for example «Menu DE»; 2) come back here and choose it next to that language; 3) save. Each column is one of the places your theme has for menus (header, footer…): choose, for that place, the menu to show in that language.', 'translate-rocket' ) ); ?></th>
							<td><?php \TranslateRocket\MenuPerLanguage::render_rows(); ?><p class="description"><?php printf( /* translators: %s: link to Appearance → Menus. */ wp_kses( __( 'The menus are created and edited in %s. The columns are the places your theme has for menus; «The same, translated» keeps your usual menu, translated.', 'translate-rocket' ), array( 'a' => array( 'href' => array() ) ) ), '<a href="' . esc_url( admin_url( 'nav-menus.php' ) ) . '">' . esc_html__( 'Appearance → Menus', 'translate-rocket' ) . '</a>' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Page cache', 'translate-rocket' ); ?> <?php $this->info( __( 'Store the finished translated HTML of each page so repeat visits skip the on-the-fly translation — about 2× faster on repeat visits (e.g. ~0.55s → ~0.29s in our test). Only anonymous visitors are served from the cache, it skips dynamic pages (cart, checkout, account), and it clears automatically whenever you change a translation, edit a page, or update settings. On by default — turn it off only if you already use a page-cache plugin (e.g. WP Rocket), which already caches each language’s URL.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="cache_pages" value="1" <?php checked( ! empty( $settings['cache_pages'] ) ); ?> />
									<?php esc_html_e( 'Cache translated pages for anonymous visitors', 'translate-rocket' ); ?>
								</label>
								<?php
								// 1.8.6: another page cache is already there — ours steps aside by itself, and says so.
								$trr_altre = \TranslateRocket\Conflicts::page_caches();
								if ( $trr_altre && ! empty( $settings['cache_pages'] ) ) :
									?>
									<p class="trr-conflict-note">
										<?php
										printf(
											/* translators: %s: names of the page caches found on the site. */
											esc_html__( 'Off by itself: %s already caches your pages. Two caches on top of each other keep showing an old translation even after you clear them; translated pages stay fast, served by that cache, and when you change a translation TranslateRocket clears it too.', 'translate-rocket' ),
											'<strong>' . esc_html( implode( ', ', $trr_altre ) ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
										);
										?>
									</p>
								<?php endif; ?>
								<?php $this->consigliato( \TranslateRocket\Conflicts::page_caches() ? __( 'off: another page cache is already active on this site', 'translate-rocket' ) : __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr id="trr-set-warmup">
							<th scope="row"><?php esc_html_e( 'Cache warm-up', 'translate-rocket' ); ?> <?php $this->info( __( 'Each time TranslateRocket clears the caches (a translation saved, an import, a change of settings), the first visitor of every page waits while the page is built again. With this on, a minute later the home and the most visited pages of every language are visited again in the background, one at a time, so the next visitor finds them ready. The pages come from the visit statistics, or from your menu when the statistics are off. It works only when a page cache is active (ours, or a plugin such as WP Rocket, LiteSpeed or Breeze).', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="cache_warmup" value="1" <?php checked( ! isset( $settings['cache_warmup'] ) || ! empty( $settings['cache_warmup'] ) ); ?> />
									<?php esc_html_e( 'Visit the most visited pages again after the caches are cleared', 'translate-rocket' ); ?>
								</label>
								<?php
								$trr_warm = \TranslateRocket\CacheWarmup::status_line();
								if ( '' !== $trr_warm ) :
									?>
									<p class="description"><?php echo esc_html( $trr_warm ); ?></p>
								<?php elseif ( ! \TranslateRocket\CacheWarmup::has_page_cache() ) : ?>
									<p class="description"><?php esc_html_e( 'No page cache is active on this site, so there is nothing to warm up.', 'translate-rocket' ); ?></p>
								<?php endif; ?>
								<?php $this->consigliato( __( 'on', 'translate-rocket' ) ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Powered by badge', 'translate-rocket' ); ?> <?php $this->info( __( 'Show a small "Powered by TranslateRocket" badge with the logo at the bottom of your site. Off by default and entirely optional — a nice way to support the free plugin. You can also place it anywhere with the [translaterocket_poweredby] shortcode.', 'translate-rocket' ) ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="show_poweredby" value="1" <?php checked( ! empty( $settings['show_poweredby'] ) ); ?> />
									<?php esc_html_e( 'Show a "Powered by TranslateRocket" badge in the footer', 'translate-rocket' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save changes', 'translate-rocket' ) ); ?>
				</div>
			</form>

			<?php // 9/10/2026: «Progress» removed — the same numbers are in «Published, or still being translated?», live. ?>
			<div class="trr-adv"><?php \TranslateRocket\Admin\StatsCard::render(); // 1.8.6: visits per language, when switched on ?></div>
			<?php
			// 1.8.6 (Federico: «rilevare i plugin che fanno lo stesso lavoro»): two JavaScript optimizers at once.
			$trr_js = \TranslateRocket\Conflicts::js_optimizers();
			if ( count( $trr_js ) >= 2 ) :
				?>
				<div class="notice notice-warning inline trr-conflict-js"><p>
					<?php
					printf(
						/* translators: %s: names of two or more plugins that optimize JavaScript. */
						esc_html__( '%s all optimize JavaScript (combine, defer or delay it). Together they can break menus, forms and the language switcher: keep these features on in only one of them.', 'translate-rocket' ),
						'<strong>' . esc_html( implode( ', ', $trr_js ) ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
					);
					?>
				</p></div>
			<?php endif; ?>

			<div class="trrocket-card trr-adv">
				<h2>🚀 <?php esc_html_e( 'Need a hand?', 'translate-rocket' ); ?></h2>
				<p><?php esc_html_e( 'Want a professional multilingual setup, reviewed translations or a custom feature? I can help — as a service.', 'translate-rocket' ); ?></p>
				<a class="button" href="https://translaterocket.com/support/" target="_blank" rel="noopener"><?php esc_html_e( 'Get expert help', 'translate-rocket' ); ?></a>
			</div>

			<div class="trrocket-card trrocket-donate trr-adv">
				<h2>❤️ <?php esc_html_e( 'Support the project', 'translate-rocket' ); ?></h2>
				<p><?php esc_html_e( 'TranslateRocket is 100% free. If it helps you, a small donation keeps it alive and updated.', 'translate-rocket' ); ?></p>
				<a class="button button-primary" href="https://translaterocket.com/donate" target="_blank" rel="noopener"><?php esc_html_e( 'Make a donation', 'translate-rocket' ); ?></a>
				<a class="button" href="https://github.com/sponsors/federcap" target="_blank" rel="noopener">💜 <?php esc_html_e( 'Sponsor on GitHub', 'translate-rocket' ); ?></a>
				<?php
				// One line, not a screen of its own: everyone who helps - a bug report,
				// a translation, a donation - is named on the site. A whole admin page
				// for this would cost every user a menu entry forever, and the list
				// would either be frozen in the code until the next release or fetched
				// from a server nobody asked us to call.
				?>
				<p class="description trr-thanks-line">
					<?php esc_html_e( 'Everyone who helps out is named on the Contributors page.', 'translate-rocket' ); ?>
					<a href="https://translaterocket.com/contributors/" target="_blank" rel="noopener"><?php esc_html_e( 'See who they are', 'translate-rocket' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Translation editor: a list of pages, or a single page's strings.
	 */
	public function render_editor(): void {
		$targets = (array) Settings::get()['target_languages'];

		echo '<div class="wrap trrocket-wrap">';
		self::header( 'translate-rocket-strings' );
		echo '<h1 class="trr-page-title">' . esc_html__( 'Translations', 'translate-rocket' ) . '</h1>';
		\TranslateRocket\Admin\PremiumNote::hint( 'list' );
		// Chiesto da chi migra: i testi che il JavaScript aggiunge (banner dei cookie, pop-up,
		// menu dentro un pop-up) non esistono finche' non si aprono, quindi qui non compaiono
		// e sembra che il plugin non li veda.
		echo '<p class="trrocket-tagline">' . esc_html__( 'Text inside pop-ups and cookie banners appears here once you have opened it yourself, as an administrator, on a page in your source language.', 'translate-rocket' ) . '</p>';

		if ( empty( $targets ) ) {
			echo '<p>' . esc_html__( 'Add a target language first in TranslateRocket settings.', 'translate-rocket' ) . '</p></div>';
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification
		$lang = isset( $_GET['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) ) : '';
		if ( ! in_array( $lang, $targets, true ) ) {
			$lang = $targets[0];
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$loc = isset( $_GET['loc'] ) ? sanitize_text_field( wp_unslash( $_GET['loc'] ) ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Translations saved.', 'translate-rocket' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! empty( $_GET['badparts'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: %d: number of translations that were not saved. */
					_n(
						'%d translation was not saved: the marks that hold the place of a link or a bold word were missing or changed. Open that line again and keep every mark, with its number, anywhere in the sentence.',
						'%d translations were not saved: the marks that hold the place of a link or a bold word were missing or changed. Open those lines again and keep every mark, with its number, anywhere in the sentence.',
						(int) $_GET['badparts'],
						'translate-rocket'
					),
					(int) $_GET['badparts']
				)
			) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['imported'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Pasted translations imported.', 'translate-rocket' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['noimport'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Nothing imported — the paste box was empty, so existing translations were kept.', 'translate-rocket' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['reset'] ) ) {
			$loc_r  = isset( $_GET['loc'] ) ? sanitize_text_field( wp_unslash( $_GET['loc'] ) ) : '';
			$lang_r = isset( $_GET['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) ) : '';
			$ultimo = '' !== $loc_r ? \TranslateRocket\PageReset::latest( $loc_r, $lang_r ) : null;
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( "This page's translations and translated address were removed: translate it again below, with AI, in your browser or by hand.", 'translate-rocket' );
			if ( $ultimo && (int) ( $ultimo['kept'] ?? 0 ) > 0 ) {
				echo ' ' . esc_html( sprintf(
					/* translators: %d: number of sentences. */
					_n( '%d sentence also used on other pages kept its translation.', '%d sentences also used on other pages kept their translation.', (int) $ultimo['kept'], 'translate-rocket' ),
					(int) $ultimo['kept']
				) );
			}
			if ( $ultimo ) {
				$undo = wp_nonce_url( add_query_arg( array( 'page' => 'translate-rocket-strings', 'lang' => $lang_r, 'loc' => $loc_r, 'trrocket_undo' => $ultimo['id'] ), admin_url( 'admin.php' ) ), 'trrocket_undo_' . $ultimo['id'] );
				echo ' <a href="' . esc_url( $undo ) . '"><strong>' . esc_html__( 'Undo', 'translate-rocket' ) . '</strong></a> <span class="description">' . esc_html__( '(puts back the translations you just removed)', 'translate-rocket' ) . '</span>';
			}
			echo '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['undone'] ) ) {
			$n_u = (int) $_GET['undone']; // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf(
				/* translators: %d: number of translations put back. */
				_n( 'Put back: %d translation, and the translated address.', 'Put back: %d translations, and the translated address.', $n_u, 'translate-rocket' ),
				$n_u
			) ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['forgotten'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Page removed from the list.', 'translate-rocket' ) . '</p></div>';
		}
		$ai_notice = get_transient( 'trrocket_ai_notice_' . get_current_user_id() );
		if ( is_array( $ai_notice ) ) {
			delete_transient( 'trrocket_ai_notice_' . get_current_user_id() );
			if ( ! empty( $ai_notice['ok'] ) && ! empty( $ai_notice['more'] ) && ! empty( $ai_notice['again'] ) ) {
				// 15/10/2026: stopped after ~25 s with more to do — one click goes on (without JavaScript too).
				$ag = (array) $ai_notice['again'];
				echo '<div class="notice notice-info"><form method="post" action="" style="margin:.5em 0"><p style="margin:0 0 .5em">'
					. sprintf(
						/* translators: %d: number of strings translated. */
						esc_html__( 'AI translated %d strings. There is more to translate: it goes on in short steps, so the server never times out.', 'translate-rocket' ),
						(int) $ai_notice['count']
					) . ( isset( $ai_notice['left'] ) && (int) $ai_notice['left'] > 0 ? ' ' . sprintf(
						/* translators: %d: sentences still missing in this language. */
						esc_html__( 'Still missing: %d.', 'translate-rocket' ),
						(int) $ai_notice['left']
					) : '' ) . '</p>';
				wp_nonce_field( 'trrocket_auto_translate', 'trrocket_auto_nonce' );
				foreach ( array( 'lang', 'loc', 'engine', 'engine_ack' ) as $k ) {
					echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) ( $ag[ $k ] ?? '' ) ) . '" />';
				}
				echo '<button type="submit" class="button button-primary trr-continua">' . esc_html__( 'Continue translating', 'translate-rocket' ) . '</button></form></div>';
			} elseif ( ! empty( $ai_notice['ok'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>'
					. sprintf(
						/* translators: %d: number of strings translated. */
						esc_html__( 'AI translated %d strings.', 'translate-rocket' ),
						(int) $ai_notice['count']
					) . ( ! empty( $ai_notice['kept'] ) ? ' ' . sprintf( /* translators: %d: sentences kept as they were. */ esc_html( _n( '%d sentence was kept as it was: a name, or text not in the site\'s language, that the engine cannot translate. The page counts as complete; «Translate again the kept ones» in a page\'s «⋯» menu tries them with another engine.', '%d sentences were kept as they were: names, or text not in the site\'s language, that the engine cannot translate. The page counts as complete; «Translate again the kept ones» in a page\'s «⋯» menu tries them with another engine.', (int) $ai_notice['kept'], 'translate-rocket' ) ), (int) $ai_notice['kept'] ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-memory&lang=' . rawurlencode( $lang ) . '&kept=1' ) ) . '">' . esc_html__( 'See them in Translation memory', 'translate-rocket' ) . '</a>' : '' ) . '</p></div>';
			} else {
				self::avviso_ai_fallita( (string) $ai_notice['error'] );
			}
		}

		// Language switcher (keeps the current page when set).
		// 9/10/2026 (Federico: «sotto la bandiera la barra con la percentuale tradotta, così a vista si
		// vede»; «se c'è un processo su quella lingua fallo capire»): bar, percentage and hourglass in
		// each button, moving by themselves.
		$trr_live = AutoPage::live();
		echo '<p class="trr-langbar trr-langbar-live"><strong>' . esc_html__( 'Language:', 'translate-rocket' ) . '</strong> ';
		foreach ( $targets as $code ) {
			$d = $trr_live[ (string) $code ] ?? array( 'pct' => 0, 'busy' => false, 'detected' => 0 );
			printf(
				'<a class="button trr-langbtn %1$s%5$s" href="%2$s" data-trr-live="%6$s"><span class="trr-langbtn-top">%3$s</span><span class="trr-langbtn-prog"><span class="trr-prog"><span class="trr-prog-bar"><span class="trr-prog-fill" style="width:%4$d%%"></span></span></span><span class="trr-busy" %7$s>⏳</span><span class="trr-auto-pc">%4$d%%</span></span></a> ',
				$code === $lang ? 'button-primary' : '',
				esc_url( $this->editor_url( $code, $loc ) ),
				wp_kses( self::lang_html( (string) $code ), \TranslateRocket\Kses::html_rules() ),
				(int) $d['pct'],
				! empty( $d['busy'] ) ? ' is-busy' : '',
				esc_attr( (string) $code ),
				! empty( $d['busy'] ) ? '' : 'hidden'
			);
		}
		echo '</p>';
		echo '<script>' . AutoPage::live_script() . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( '' !== $loc ) {
			$this->render_page_editor( $lang, $loc );
		} else {
			$this->render_pages_list( $lang );
		}

		echo '</div>';
	}


	/**
	 * List of pages with per-language progress.
	 */
	/**
	 * A translation-progress bar whose fill runs red -> yellow -> green with the %.
	 */
	private function progress_bar( int $done, int $total, bool $show_count = false ): string {
		// 9/10/2026 (a customer's site, 13 languages and nothing collected yet): 0 of 0 showed a green
		// «100%», as if it was all done. Nothing collected is not finished.
		if ( $total <= 0 ) {
			return '<div class="trr-prog"><span class="description">' . esc_html__( 'nothing collected yet', 'translate-rocket' ) . '</span></div>';
		}
		$pct   = (int) floor( $done / $total * 100 ); // as the language buttons: 525/693 is 75%, and 99.6% is not «100%»
		$hue   = (int) round( $pct * 1.2 ); // 0% = red(0), 100% = green(120).
		$color = self::hsl_to_hex( $hue, 72, 45 ); // wp_kses (safecss) drops hsl() from inline styles — emit hex.
		$label = $show_count ? $pct . '% · ' . $done . '/' . $total : $pct . '%';
		return '<div class="trr-prog">'
			. '<div class="trr-prog-bar"><div class="trr-prog-fill" style="width:' . $pct . '%;background:' . $color . '"></div></div>'
			. '<div class="trr-prog-label">' . esc_html( $label ) . '</div></div>';
	}

	/**
	 * HSL to #rrggbb. wp_kses's safecss_filter_attr() drops hsl()/rgb() from inline
	 * styles, so the progress bar emits a hex colour instead.
	 */
	private static function hsl_to_hex( int $h, int $s, int $l ): string {
		$sf = $s / 100;
		$lf = $l / 100;
		$c  = ( 1 - abs( 2 * $lf - 1 ) ) * $sf;
		$x  = $c * ( 1 - abs( fmod( $h / 60, 2 ) - 1 ) );
		$m  = $lf - $c / 2;
		$r  = 0;
		$g  = 0;
		$b  = 0;
		if ( $h < 60 ) {
			$r = $c;
			$g = $x;
		} elseif ( $h < 120 ) {
			$r = $x;
			$g = $c;
		} elseif ( $h < 180 ) {
			$g = $c;
			$b = $x;
		} elseif ( $h < 240 ) {
			$g = $x;
			$b = $c;
		} elseif ( $h < 300 ) {
			$r = $x;
			$b = $c;
		} else {
			$r = $c;
			$b = $x;
		}
		return sprintf(
			'#%02x%02x%02x',
			(int) round( ( $r + $m ) * 255 ),
			(int) round( ( $g + $m ) * 255 ),
			(int) round( ( $b + $m ) * 255 )
		);
	}

	private function render_pages_list( string $lang ): void {
		$pages      = Strings::pages_with_stats( $lang );
		$per_motore = Strings::engines_by_page( $lang ); // who translated each page: the labels under its name
		$stats = Strings::language_stats( $lang );

		// 7/11/2026 (Federico: «le percentuali sono discordanti»): the language button moved by itself every few seconds
		// (53%) while this line and bar stayed at the page-load figure (38%). Same numbers, now both live (AutoPage::live()).
		$detected_total = (int) $stats['detected'];
		$trr_fatte      = $detected_total - (int) $stats['missing'];
		$trr_pct        = $detected_total > 0 ? (int) floor( $trr_fatte / $detected_total * 100 ) : 0;
		echo '<div class="trr-lang-live" data-trr-live="' . esc_attr( $lang ) . '">';
		printf(
			'<p class="description trr-lang-live-txt">%s</p>',
			sprintf(
				// the translated sentence keeps its %d (23 languages already have it); here the numbers go in spans
				str_replace(
					array( '%1$d', '%2$d' ),
					array( '%1$s', '%2$s' ),
					/* translators: 1: missing count, 2: total count. */
					esc_html__( '%1$d strings still to translate out of %2$d detected.', 'translate-rocket' )
				),
				'<span class="trr-auto-miss">' . (int) $stats['missing'] . '</span>',
				'<span class="trr-auto-det">' . (int) $detected_total . '</span>'
			)
		);
		if ( $detected_total > 0 ) {
			echo '<div class="trr-lang-live-bar"><div class="trr-prog">'
				. '<div class="trr-prog-bar"><div class="trr-prog-fill" style="width:' . (int) $trr_pct . '%;background:' . esc_attr( self::hsl_to_hex( (int) round( $trr_pct * 1.2 ), 72, 45 ) ) . '"></div></div>'
				. '<div class="trr-prog-label"><span class="trr-auto-pc">' . (int) $trr_pct . '%</span> · <span class="trr-auto-n">' . (int) $trr_fatte . ' / ' . (int) $detected_total . '</span></div></div></div>';
		} else {
			echo wp_kses( '<div style="max-width:360px;margin:10px 0 16px">' . $this->progress_bar( 0, 0, true ) . '</div>', \TranslateRocket\Kses::html_rules() );
		}
		echo '</div>';
		?>
		<?php
		// Le tre strade per tradurre, una accanto all'altra: a mano (il pulsante
		// "Translate" di ogni riga), tutto in una volta con l'AI, oppure con il
		// traduttore del browser, che non chiede nessuna chiave.
		$miss_lingua = Strings::untranslated_count( $lang, true );
		$fornitore   = Registry::active();
		?>
		<div class="trr-actionbar">
			<button type="button" class="button button-secondary" id="trr-scan-btn">&#128269; <?php esc_html_e( 'Scan site for text', 'translate-rocket' ); ?></button>
			<?php $this->info( __( 'Automatically visits every published page to detect translatable text — no need to open them one by one.', 'translate-rocket' ) ); ?>
			<?php FindReplacePage::button( $lang ); ?>

			<span class="trr-actionbar-sep" aria-hidden="true"></span>

			<?php
			// Which engine translates: the priority order, one AI, a Labs engine, or this browser.
			$scelte  = self::engine_choices();
			// 1.8.1: the per-page «AI» buttons are there when any engine of the menu works (a Labs engine, no AI key, too).
			$riga_ok = (bool) array_filter( $scelte, static function ( $c ) { return $c['ok']; } );
			$scelto  = (string) get_user_meta( get_current_user_id(), 'trrocket_strings_engine', true );
			// Nothing chosen and no AI key: the browser, free and with no limit, is the default (14/10/2026).
			if ( '' === $scelto && empty( Registry::ordered() ) ) {
				$scelto = 'browser';
			}
			$valido  = false;
			foreach ( $scelte as $c ) {
				$valido = $valido || ( $c['ok'] && $c['value'] === $scelto );
			}
			if ( ! $valido ) {
				$scelto = '';
				if ( empty( $scelte[0]['ok'] ) ) {
					foreach ( $scelte as $c ) {
						if ( $c['ok'] ) {
							$scelto = $c['value'];
							break;
						}
					}
					if ( '' === $scelto ) {
						$scelto = 'browser';
					}
				}
			}
			$gruppi = array(
				'free'  => __( 'FREE — no limits', 'translate-rocket' ),
				'limit' => __( 'FREE — with a daily limit', 'translate-rocket' ),
				'paid'  => __( 'With your paid key', 'translate-rocket' ),
			);
			// The note shown under the menu when a Labs engine is chosen, on or off.
			$note_labs = array(
				'labs-ok' => __( 'An engine of TranslateRocket Labs: an official, free service with a daily limit. When the limit is used up, go on tomorrow or choose another engine. These are machine translations: review your important pages.', 'translate-rocket' ),
				'labs-no' => __( 'An engine of TranslateRocket Labs: an unofficial endpoint, not a public service of its owner. It can change or stop working at any time, and using it is your choice and your responsibility. These are machine translations: review your important pages.', 'translate-rocket' ),
			);
			$per_note = array();
			$avvisi = array();
			?>
			<form method="post" action="" id="trr-engine-form">
				<?php wp_nonce_field( 'trrocket_auto_translate', 'trrocket_auto_nonce' ); ?>
				<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
				<input type="hidden" name="loc" value="" />
				<input type="hidden" name="engine_main" value="1" />
				<label for="trr-engine" class="trr-engine-label" id="trr-engine-label-txt"><?php esc_html_e( 'Translate with', 'translate-rocket' ); ?></label>
				<?php $this->info( __( 'Automatic uses your AI providers in the order set on AI Translation: when one reaches its daily limit, the next one continues. Choose one engine to use only that one — also for the «AI» button of each page. The free engines of Labs need no key: each one is switched on the first time you use it, after you accept its conditions. «This browser» uses the translator built into Chrome or Edge on this computer. Greyed-out engines show what they still need.', 'translate-rocket' ), self::doc( '/features/engine-order/' ) ); ?>
				<select name="engine" id="trr-engine" class="trr-engine trr-engine-native">
					<?php
					$aperto = '';
					foreach ( $scelte as $c ) {
						if ( $c['group'] !== $aperto ) {
							if ( '' !== $aperto ) {
								echo '</optgroup>';
							}
							$aperto = $c['group'];
							if ( '' !== $aperto ) {
								echo '<optgroup label="' . esc_attr( $gruppi[ $aperto ] ?? $aperto ) . '">';
							}
						}
						if ( $c['warning'] ) {
							$avvisi[ $c['value'] ] = $c['warning'];
						}
						if ( isset( $note_labs[ $c['labsg'] ] ) ) {
							$per_note[ $c['value'] ] = $note_labs[ $c['labsg'] ];
						}
						// 16/10/2026 (Federico): a gear beside each engine, to where it is set up.
						$setup = '';
						if ( '' !== (string) ( $c['labs'] ?? '' ) ) {
							$setup = admin_url( 'admin.php?page=' . \TranslateRocket\Admin\LabsPromo::slug() );
						} elseif ( '' !== (string) ( $c['provider'] ?? '' ) ) {
							$setup = admin_url( 'admin.php?page=translate-rocket-ai#trr-prov-' . rawurlencode( (string) $c['provider'] ) );
						} elseif ( '' === (string) $c['value'] ) {
							$setup = admin_url( 'admin.php?page=translate-rocket-ai' );
						}
						printf(
							'<option value="%1$s"%2$s%3$s data-tier="%5$s" data-quality="%6$s" data-qkey="%7$s" data-limit="%8$s" data-needs="%9$s" data-where="%10$s" data-goes="%11$s" data-why="%12$s" data-name="%13$s" data-setup="%14$s">%4$s</option>',
							esc_attr( $c['value'] ),
							selected( $scelto, $c['value'], false ),
							$c['ok'] ? '' : ' disabled',
							esc_html( $c['label'] . ( '' !== $c['why'] ? ' — ' . $c['why'] : '' ) ),
							esc_attr( (string) $c['group'] ),
							esc_attr( (string) $c['quality'] ),
							esc_attr( (string) $c['qkey'] ),
							esc_attr( (string) $c['limit'] ),
							esc_attr( (string) $c['needs'] ),
							esc_attr( (string) $c['where'] ),
							esc_attr( (string) $c['goes'] ),
							esc_attr( (string) $c['why'] ),
							esc_attr( (string) $c['label'] ),
							esc_url( $setup )
						);
					}
					if ( '' !== $aperto ) {
						echo '</optgroup>';
					}
					?>
				</select>
				<?php // 14/10/2026 (Federico: «one menu, the browser in it as the default, free on the left in green, the limits and the quality»): drawn by the script from the menu above. ?>
				<span class="trr-epick" id="trr-epick" hidden>
					<button type="button" class="trr-epick-btn" id="trr-epick-btn" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="trr-engine-label-txt trr-epick-btn"></button>
					<span class="trr-epick-list" id="trr-epick-list" role="listbox" tabindex="-1" hidden aria-labelledby="trr-engine-label-txt"></span>
				</span>
				<button type="submit" class="button button-primary" id="trr-engine-go" <?php disabled( 0 === $miss_lingua ); ?>>
					&#10024;
					<?php
					if ( $miss_lingua > 0 ) {
						printf(
							/* translators: %d: number of strings still missing. */
							esc_html__( 'Translate all %d missing', 'translate-rocket' ),
							(int) $miss_lingua
						);
					} elseif ( 0 === (int) $detected_total ) {
						// 25/10/2026 (sito di prova su Cloudways): with nothing found yet, «Everything is translated» was false.
						esc_html_e( 'Nothing found yet: scan the site first', 'translate-rocket' );
					} else {
						esc_html_e( 'Everything is translated', 'translate-rocket' );
					}
					?>
				</button>
				<?php if ( $avvisi ) : ?>
					<span class="trr-engine-ack" id="trr-engine-ack" hidden>
						<span class="trr-engine-ack-lines"></span>
						<label><input type="checkbox" name="engine_ack" value="1" /> <?php esc_html_e( 'I have read this and accept it.', 'translate-rocket' ); ?></label>
					</span>
				<?php endif; ?>
				<span class="trr-engine-info" id="trr-engine-info" role="note" hidden
					data-l-quality="<?php esc_attr_e( 'Quality', 'translate-rocket' ); ?>"
					data-l-limit="<?php esc_attr_e( 'Limit', 'translate-rocket' ); ?>"
					data-l-needs="<?php esc_attr_e( 'Needs', 'translate-rocket' ); ?>"
					data-l-where="<?php esc_attr_e( 'Runs', 'translate-rocket' ); ?>"
					data-l-goes="<?php esc_attr_e( 'Your text goes to', 'translate-rocket' ); ?>"
					data-l-setup="<?php esc_attr_e( 'Set up this engine', 'translate-rocket' ); ?>"
					data-t-free="<?php esc_attr_e( 'FREE', 'translate-rocket' ); ?>"
					data-t-limit="<?php esc_attr_e( 'FREE · with a limit', 'translate-rocket' ); ?>"
					data-t-paid="<?php echo esc_attr( EngineCost::word( 'paid' ) ); ?>"
					data-l-more="<?php esc_attr_e( 'Details', 'translate-rocket' ); ?>"></span>
				<span class="trr-engine-labsnote" id="trr-engine-labsnote" role="note" hidden></span>
				<?php
				// 13/10/2026 (Federico: «50,000 with an e-mail address… and how is the e-mail entered?»): the box
				// is here, where MyMemory is chosen, not only on Labs' own page.
				if ( is_callable( array( '\TranslateRocketLabs\Labs', 'settings' ) ) ) :
					$trr_mm = (string) ( \TranslateRocketLabs\Labs::settings()['mymemory_email'] ?? '' );
					?>
					<span class="trr-engine-labsnote trr-engine-mmbox" id="trr-engine-mm" hidden>
						<strong><?php esc_html_e( 'MyMemory: raise the free limit', 'translate-rocket' ); ?></strong><br />
						<?php esc_html_e( 'Without an e-mail address MyMemory translates about 5,000 characters a day from your server; with one, about 50,000. Write an address you read (yours or the site\'s): it goes to MyMemory (Translated) with each request, so they can reach you about your use. Nothing else is needed: no account, no key. Press Save; you can also change it on Labs → Automatic translation.', 'translate-rocket' ); ?>
						<span class="trr-engine-mm">
							<label for="trr-engine-mm-email" class="screen-reader-text"><?php esc_html_e( 'E-mail for MyMemory', 'translate-rocket' ); ?></label>
							<input type="email" id="trr-engine-mm-email" name="engine_mm_email" value="<?php echo esc_attr( $trr_mm ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" autocomplete="email" />
							<button type="button" class="button button-small" id="trr-engine-mm-site" data-email="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"><?php esc_html_e( 'Use the site\'s e-mail', 'translate-rocket' ); ?></button>
							<button type="button" class="button button-primary button-small" id="trr-engine-mm-save"><?php esc_html_e( 'Save', 'translate-rocket' ); ?></button>
							<span class="description" id="trr-engine-mm-state" role="status"
								data-on="<?php esc_attr_e( 'Saved: the higher limit is on.', 'translate-rocket' ); ?>"
								data-off="<?php esc_attr_e( 'Empty: the lower limit.', 'translate-rocket' ); ?>"
								data-bad="<?php esc_attr_e( 'This is not a valid e-mail address.', 'translate-rocket' ); ?>"
								data-err="<?php esc_attr_e( 'Not saved: reload the page and try again.', 'translate-rocket' ); ?>"><?php echo '' !== $trr_mm ? esc_html__( 'Saved: the higher limit is on.', 'translate-rocket' ) : esc_html__( 'Empty: the lower limit.', 'translate-rocket' ); ?></span>
						</span>
					</span>
				<?php endif; ?>
				<span class="description" id="trr-engine-nobrowser" hidden><?php esc_html_e( 'This browser cannot translate by itself: choose another engine.', 'translate-rocket' ); ?></span>
			</form>
			<?php
			$trr_step = array(
				/* translators: 1: sentences translated so far, 2: sentences still missing. Keep %1$s and %2$s. */
				'busy'     => __( 'Translating… %1$s done, %2$s still missing. Keep this page open.', 'translate-rocket' ),
				/* translators: %s: sentences translated so far. */
				'busyPage' => __( 'Translating… %s done. Keep this page open.', 'translate-rocket' ),
				/* translators: %s: the technical reason, e.g. HTTP 524. */
				'lost'     => __( 'The connection to your site dropped (%s). What was translated is saved: press the button again to continue.', 'translate-rocket' ),
				// 1.8.14 (ticket #22): the step comes back by itself after a server error, and waits while another process translates.
				/* translators: 1: the technical reason, e.g. HTTP 504; 2: seconds. Keep %1$s and %2$s. */
				'retry'    => __( 'Your server did not answer in time (%1$s). What was translated is saved; trying again in %2$s seconds…', 'translate-rocket' ),
				'wait'     => __( 'Another translation is running on this site (another tab, or Labs in the background): waiting for it, then this one goes on.', 'translate-rocket' ),
				/* translators: 1: sentences translated, 2: sentences the engine did not translate. Keep %1$s and %2$s. */
				'stuck'    => __( '%1$s translated. %2$s sentences were not translated by this engine: often they are not written in the site\'s language. You can translate them by hand or with another engine.', 'translate-rocket' ),
				'stuckLink' => __( 'See them in Translation memory', 'translate-rocket' ),
			);
			wp_add_inline_script( 'trrocket-admin-info', 'window.TRRocketEngineAck=' . wp_json_encode( (object) $avvisi ) . ';window.TRRocketEngineNote=' . wp_json_encode( (object) $per_note ) . ';window.TRRocketStep=' . wp_json_encode( $trr_step ) . ';' . self::engine_js() );
			?>
			<?php if ( null === $fornitore && ! $riga_ok ) : // 11/10/2026: not when a Labs engine works without a key ?>
				<span class="description">
					<?php
					printf(
						/* translators: %s: link to the AI settings page. */
						wp_kses( __( 'Needs an API key — set one up in %s, or use your browser below (free).', 'translate-rocket' ), array( 'a' => array( 'href' => array() ) ) ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=translate-rocket-ai' ) ) . '">' . esc_html__( 'AI Translation', 'translate-rocket' ) . '</a>'
					);
					?>
				</span>
			<?php endif; ?>

			<span id="trr-scan-label" class="description"></span>
		</div>
		<div id="trr-scan-prog" class="trr-prog" style="display:none;max-width:360px;margin:0 0 12px"><div class="trr-prog-bar"><div class="trr-prog-fill" id="trr-scan-fill" style="width:0;background:#4f46e5"></div></div></div>
		<?php
		// Si mostra da solo se il browser sa davvero farlo: la risposta esiste
		// solo a video, non qui.
		\TranslateRocket\Admin\BrowserEngine::render_panel(
			$lang,
			\TranslateRocket\Plugin::instance()->router()->default_language(),
			$miss_lingua,
			null === $fornitore
		);
		?>
		<?php

		if ( empty( $pages ) ) {
			echo '<p>' . esc_html__( 'No pages detected yet. Click “Scan site for text” above, or just browse your site as administrator.', 'translate-rocket' ) . '</p>';
			return;
		}
		$count = count( $pages );
		// 18/10/2026 (Federico, translaterocket.com: «the search is slow here too»): each letter typed asked the server, and on a
		// shared host every answer waits for WordPress and the other plugins to start (1,5–2,5 s). Up to PAGES_LOCAL pages
		// every row is drawn at once and the box, the «still to translate» tick and the sort work in the browser, with no
		// request at all; beyond that (2,000-page sites, 14/10/2026) the server keeps serving 50 rows at a time.
		$locale = $count <= (int) apply_filters( 'trrocket_pages_local', self::PAGES_LOCAL );
		?>
		<div class="trr-ptoolbar">
			<input type="search" id="trr-psearch" class="regular-text" autocomplete="off"
				placeholder="<?php esc_attr_e( 'Search pages by name or slug… (spaces count as hyphens)', 'translate-rocket' ); ?>" />
			<label class="trr-ptodo"><input type="checkbox" id="trr-ptodo" autocomplete="off" /> <?php esc_html_e( 'Only pages still to translate', 'translate-rocket' ); ?> <span class="trr-ptodo-wait" aria-live="polite"><?php esc_html_e( 'Loading…', 'translate-rocket' ); ?></span></label>
			<span class="description">
				<?php
				printf(
					/* translators: 1: number of visible pages, 2: total pages. */
					esc_html__( 'Showing %1$s of %2$s pages', 'translate-rocket' ),
					'<strong id="trr-pcount">' . (int) min( $count, self::PAGES_BLOCK ) . '</strong>',
					'<strong id="trr-ptotal">' . (int) $count . '</strong>'
				);
				?>
			</span>
		</div>
		<form id="trr-ai-onepage" method="post" action="" style="display:none">
			<?php wp_nonce_field( 'trrocket_auto_translate', 'trrocket_auto_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
		</form>
		<?php // «Translate again» e «Remove from the list» per ogni riga: due moduli per tutta la tabella, il pulsante porta il «loc». ?>
		<form id="trr-reset-onepage" method="post" action="" style="display:none">
			<?php wp_nonce_field( 'trrocket_delete_page', 'trrocket_delete_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
		</form>
		<form id="trr-forget-onepage" method="post" action="" style="display:none">
			<?php wp_nonce_field( 'trrocket_forget_page', 'trrocket_forget_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
		</form>
		<form id="trr-rekept-onepage" method="post" action="" style="display:none">
			<?php wp_nonce_field( 'trrocket_rekept_page', 'trrocket_rekept_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
		</form>
		<table class="widefat striped" id="trr-ptable" data-lang="<?php echo esc_attr( $lang ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trrocket_pages_rows' ) ); ?>" data-total="<?php echo (int) $count; ?>" data-block="<?php echo (int) self::PAGES_BLOCK; ?>" data-local="<?php echo $locale ? '1' : '0'; ?>">
			<thead>
				<tr>
					<th class="trr-sortable" data-key="title" data-type="text"><?php esc_html_e( 'Page', 'translate-rocket' ); ?><span class="trr-arrow"></span></th>
					<th class="trr-sortable" data-key="strings" data-type="num"><?php esc_html_e( 'Strings', 'translate-rocket' ); ?><span class="trr-arrow"></span></th>
					<th class="trr-sortable" data-key="translated" data-type="num"><?php esc_html_e( 'Translated', 'translate-rocket' ); ?><span class="trr-arrow"></span> <?php $this->info( __( 'Under each page, small labels say who translated it in this language and how many sentences each: an AI provider, a free engine of Labs, this browser, the visual editor, by hand, an import, or a copy of a sentence already translated elsewhere (reuse). A page translated in several ways shows several labels, the largest first. Hover a label for the full name.', 'translate-rocket' ) ); ?></th>
					<th class="trr-sortable" data-key="missing" data-type="num"><?php esc_html_e( 'Missing', 'translate-rocket' ); ?><span class="trr-arrow"></span></th>
					<th class="trr-sortable" data-key="pct" data-type="num"><?php esc_html_e( 'Progress', 'translate-rocket' ); ?><span class="trr-arrow"></span></th>
					<th><?php esc_html_e( 'Actions', 'translate-rocket' ); ?> <?php $this->info( __( 'Translate: open the page and translate it sentence by sentence. AI: translate what is missing on this page with your AI provider. Start over: remove this page’s translations and translated address in this language to translate it again from scratch — sentences also used on other pages keep their translation, and an Undo link puts everything back. Hide: take the page off this list (for old or deleted pages); nothing is deleted, and the page comes back if it is visited again.', 'translate-rocket' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				// 14/10/2026 (Federico: «2,051 pages make the screen very heavy»): the first block only; search, filter,
				// sort and «Show more» ask the server for the next ones (ajax_pages_rows).
				// 7/11/2026 (Federico: «carichi tutte le pagine… ne carichi meno con load more»): up to PAGES_LOCAL the rows
				// are still all in the page (instant search, 18/10), but only the first block is shown; «Show more» opens the next.
				$riga_n = 0;
				foreach ( ( $locale ? $pages : array_slice( $pages, 0, self::PAGES_BLOCK ) ) as $page ) {
					$riga = $this->page_row( $page, $lang, $per_motore, $riga_ok );
					if ( $locale && $riga_n >= self::PAGES_BLOCK ) {
						$riga = preg_replace( '/^(\s*<tr)\b/', '$1 hidden', $riga, 1 );
					}
					++$riga_n;
					echo $riga; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_* in page_row().
				}
				?>
			</tbody>
		</table>
		<p class="trr-pmore-wrap"<?php echo ( $count > self::PAGES_BLOCK ) ? '' : ' hidden'; ?>><button type="button" class="button" id="trr-pmore"><?php echo esc_html( sprintf( /* translators: %d: how many more pages are shown. */ __( 'Show %d more', 'translate-rocket' ), self::PAGES_BLOCK ) ); ?></button> <span class="spinner" id="trr-pspin"></span></p>

		<?php
		wp_add_inline_script( 'trrocket-admin-info', self::pages_list_js() );
	}


	/** Pages drawn at a time on the Translations screen. */
	const PAGES_BLOCK = 50;

	/** Up to this many pages the whole list is drawn at once and searched in the browser (1.8.11). */
	const PAGES_LOCAL = 200;

	/**
	 * One row of the pages table (also drawn for «Show more», search and sort, through ajax_pages_rows()).
	 *
	 * @param object $page       Row of Strings::pages_with_stats().
	 * @param string $lang       Language.
	 * @param array  $per_motore Strings::engines_by_page().
	 * @param bool   $riga_ok    An engine works, so the per-page «AI» button is there.
	 */
	private function page_row( $page, string $lang, array $per_motore, bool $riga_ok ): string {
		ob_start();
		?>
				<?php
					$total      = (int) $page->total;
					$translated = (int) $page->translated;
					$missing    = max( 0, $total - $translated );
					$pct        = $total > 0 ? (int) round( $translated / $total * 100 ) : 100;
					$label      = \TranslateRocket\Strings::heading_name( (string) $page->url, (string) $page->title );
					?>
					<tr
						data-title="<?php echo esc_attr( self::lower( $label ) ); ?>"
						data-strings="<?php echo (int) $total; ?>"
						data-translated="<?php echo (int) $translated; ?>"
						data-missing="<?php echo (int) $missing; ?>"
						data-pct="<?php echo (int) $pct; ?>"
						data-search="<?php echo esc_attr( self::lower( $label . ' ' . $page->url ) ); ?>">
						<td>
							<strong><?php echo esc_html( $label ); ?></strong><br>
							<span class="description"><?php echo esc_html( $page->url ); ?></span>
							<?php echo wp_kses_post( self::address_line( (string) $page->url, $lang ) ); ?>
							<?php echo wp_kses_post( self::engine_tags( $per_motore[ (string) $page->url_hash ] ?? array() ) ); ?>
						</td>
						<td data-label="<?php esc_attr_e( 'Strings', 'translate-rocket' ); ?>"><?php echo (int) $total; ?></td>
						<td data-label="<?php esc_attr_e( 'Translated', 'translate-rocket' ); ?>"><?php echo (int) $translated; ?></td>
						<td data-label="<?php esc_attr_e( 'Missing', 'translate-rocket' ); ?>"><strong><?php echo (int) $missing; ?></strong></td>
						<td class="trr-pcell"><?php echo wp_kses( $this->progress_bar( $translated, $total ) , \TranslateRocket\Kses::html_rules() ); ?></td>
						<td class="trr-rowactions">
							<?php
							// 16/10/2026 (Federico: «Translate / AI / ⋯ is confusing; Translate should use the method chosen above, the rest in the dots»):
							// one «Translate» that goes with the engine chosen in «Translate with» (the per-page steps), the same on every row;
							// at 100 % it becomes «Review». Opening the list, the visual editor, start over and hide are in «⋯».
							$tenute_qui = (int) ( $per_motore[ (string) $page->url_hash ]['kept'] ?? 0 );
							?>
							<?php if ( $missing > 0 && $riga_ok ) : ?>
								<?php // Il valore del pulsante e' il "loc" che finisce nel POST: un solo modulo per tutta la tabella invece di uno per riga. ?>
								<button type="submit" form="trr-ai-onepage" class="button button-small button-primary" name="loc"
									value="<?php echo esc_attr( $page->url_hash ); ?>"
									data-trr-editor="<?php echo esc_url( $this->editor_url( $lang, $page->url_hash ) ); ?>"
									title="<?php esc_attr_e( 'Translate this page with the engine chosen above', 'translate-rocket' ); ?>"><?php esc_html_e( 'Translate', 'translate-rocket' ); ?></button>
							<?php elseif ( $missing > 0 ) : ?>
								<a class="button button-small button-primary" href="<?php echo esc_url( $this->editor_url( $lang, $page->url_hash ) ); ?>" title="<?php esc_attr_e( 'No engine is ready: translate by hand or with your browser', 'translate-rocket' ); ?>"><?php esc_html_e( 'Translate', 'translate-rocket' ); ?></a>
							<?php else : ?>
								<a class="button button-small" href="<?php echo esc_url( $this->editor_url( $lang, $page->url_hash ) ); ?>"><?php esc_html_e( 'Review', 'translate-rocket' ); ?></a>
							<?php endif; ?>
							<details class="trr-more">
								<summary class="button button-small" title="<?php esc_attr_e( 'More actions', 'translate-rocket' ); ?>" aria-label="<?php esc_attr_e( 'More actions', 'translate-rocket' ); ?>">&#8943;</summary>
								<div class="trr-more-menu">
							<a class="button button-small" href="<?php echo esc_url( $this->editor_url( $lang, $page->url_hash ) ); ?>"><span class="dashicons dashicons-editor-ul" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom"></span> <?php esc_html_e( 'Open the sentences', 'translate-rocket' ); ?></a>
							<?php if ( '[' !== substr( (string) $page->url, 0, 1 ) ) : ?>
								<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'trr-edit', '1', rtrim( (string) \TranslateRocket\Plugin::instance()->router()->home_for_language( $lang ), '/' ) . '/' . ltrim( (string) $page->url, '/' ) ) ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-visibility" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom"></span> <?php esc_html_e( 'Visual editor', 'translate-rocket' ); ?></a>
							<?php endif; ?>
							<?php if ( $tenute_qui > 0 ) : ?>
								<button type="submit" form="trr-rekept-onepage" class="button button-small" name="loc"
									value="<?php echo esc_attr( $page->url_hash ); ?>"
									title="<?php esc_attr_e( 'The sentences kept as they were go back to «missing», to try them with another engine or by hand', 'translate-rocket' ); ?>"><span class="dashicons dashicons-update" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom"></span> <?php printf( /* translators: %d: sentences kept as they were. */ esc_html__( 'Translate again the %d kept ones', 'translate-rocket' ), $tenute_qui ); ?></button>
							<?php endif; ?>
							<?php if ( $translated > 0 ) : ?>
								<button type="submit" form="trr-reset-onepage" class="button button-small" name="loc"
									value="<?php echo esc_attr( $page->url_hash ); ?>"
									onclick="return confirm(<?php echo esc_attr( (string) wp_json_encode( __( 'Translate this page again? Its translations and translated address for this language are removed, so it can be translated from scratch. You can undo this.', 'translate-rocket' ) ) ); ?>);"
									title="<?php esc_attr_e( 'Start over: remove the translations and the translated address of this page, to translate it again from scratch (you can undo this)', 'translate-rocket' ); ?>">&#8635; <?php esc_html_e( 'Start over', 'translate-rocket' ); ?></button>
							<?php endif; ?>
							<button type="submit" form="trr-forget-onepage" class="button button-small" name="loc"
								value="<?php echo esc_attr( $page->url_hash ); ?>"
								onclick="return confirm(<?php echo esc_attr( (string) wp_json_encode( __( 'Remove this page from the list? Its translations stay in the database; the page comes back the next time it is read.', 'translate-rocket' ) ) ); ?>);"
								title="<?php esc_attr_e( 'Hide this page from the list: nothing is deleted, and it comes back if the page is visited again', 'translate-rocket' ); ?>"><span class="dashicons dashicons-hidden" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom"></span> <?php esc_html_e( 'Hide', 'translate-rocket' ); ?></button>
								</div>
							</details>
						</td>
					</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The pages that match the search and the filter, in the order asked.
	 *
	 * @param object[] $pages Strings::pages_with_stats().
	 * @param string   $q     Search (name or address; spaces count as hyphens).
	 * @param bool     $todo  Only the pages with something missing.
	 * @param string   $key   title|strings|translated|missing|pct, or '' for the list's own order.
	 * @param string   $dir   asc|desc.
	 * @return object[]
	 */
	private static function pages_filtered( array $pages, string $q, bool $todo, string $key, string $dir ): array {
		$q   = str_replace( ' ', '-', self::lower( trim( $q ) ) );
		$out = array();
		foreach ( $pages as $page ) {
			$total   = (int) $page->total;
			$missing = max( 0, $total - (int) $page->translated );
			if ( $todo && $missing < 1 ) {
				continue;
			}
			if ( '' !== $q ) {
				$label = \TranslateRocket\Strings::heading_name( (string) $page->url, (string) $page->title );
				if ( false === strpos( str_replace( ' ', '-', self::lower( $label . ' ' . $page->url ) ), $q ) ) {
					continue;
				}
			}
			$out[] = $page;
		}
		if ( in_array( $key, array( 'title', 'strings', 'translated', 'missing', 'pct' ), true ) ) {
			$val = static function ( $p ) use ( $key ) {
				$t = (int) $p->total;
				$d = (int) $p->translated;
				switch ( $key ) {
					case 'title':
						return self::lower( \TranslateRocket\Strings::heading_name( (string) $p->url, (string) $p->title ) );
					case 'strings':
						return $t;
					case 'translated':
						return $d;
					case 'missing':
						return max( 0, $t - $d );
					default:
						return $t > 0 ? (int) round( $d / $t * 100 ) : 100;
				}
			};
			usort(
				$out,
				static function ( $a, $b ) use ( $val, $dir ) {
					$r = $val( $a ) <=> $val( $b );
					return 'desc' === $dir ? -$r : $r;
				}
			);
		}
		return $out;
	}

	/**
	 * AJAX: the next block of the pages table — for «Show more», the search box, the filter and the sort.
	 */
	public function ajax_pages_rows(): void {
		check_ajax_referer( 'trrocket_pages_rows' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$lang = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		if ( ! in_array( $lang, (array) Settings::get()['target_languages'], true ) ) {
			wp_send_json_error( array( 'error' => 'bad-language' ) );
		}
		$q      = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$todo   = ! empty( $_POST['todo'] );
		$key    = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$dir    = ( isset( $_POST['dir'] ) && 'desc' === $_POST['dir'] ) ? 'desc' : 'asc';
		$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		// phpcs:enable
		$pages   = self::pages_filtered( Strings::pages_with_stats( $lang ), $q, $todo, $key, $dir );
		$scelte  = self::engine_choices();
		$riga_ok = (bool) array_filter( $scelte, static function ( $c ) { return $c['ok']; } );
		$html    = '';
		$per     = Strings::engines_by_page( $lang );
		foreach ( array_slice( $pages, $offset, self::PAGES_BLOCK ) as $page ) {
			$html .= $this->page_row( $page, $lang, $per, $riga_ok );
		}
		wp_send_json_success(
			array(
				'html'  => $html,
				'total' => count( $pages ),
				'next'  => min( count( $pages ), $offset + self::PAGES_BLOCK ),
			)
		);
	}

	/**
	 * Behaviour for the pages list (client-side search + column sort). Returned as
	 * a string for wp_add_inline_script().
	 */
	private static function pages_list_js(): string {
		return <<<'JS'
( function () {
	var input   = document.getElementById( 'trr-psearch' );
	var table   = document.getElementById( 'trr-ptable' );
	if ( ! input || ! table ) { return; }
	var tbody   = table.tBodies[0];
	var counter = document.getElementById( 'trr-pcount' );
	var totale  = document.getElementById( 'trr-ptotal' );
	var todo    = document.getElementById( 'trr-ptodo' );
	var more    = document.getElementById( 'trr-pmore' );
	var spin    = document.getElementById( 'trr-pspin' );
	var block   = parseInt( table.getAttribute( 'data-block' ), 10 ) || 50;
	var locale  = '1' === table.getAttribute( 'data-local' );
	var stato   = { key: '', dir: 'asc', next: Math.min( block, parseInt( table.getAttribute( 'data-total' ), 10 ) || 0 ), seq: 0 };

	// 18/10/2026 (Federico: «the search is slow here too»): with every row already on the page, the box, the tick and
	// the sort act on the rows themselves — nothing is asked of the server, so nothing waits for WordPress to start.
	// Same rules as pages_filtered(): spaces count as hyphens, name and address both searched.
	var attributi = { title: 'data-title', strings: 'data-strings', translated: 'data-translated', missing: 'data-missing', pct: 'data-pct' };
	// 7/11/2026 (Federico: «ne carichi meno con load more»): even with every row in the page, only `mostra` are shown.
	var mostra = block;
	function filtraQui() {
		var q = input.value.trim().toLowerCase().replace( / /g, '-' );
		var soloDaFare = todo && todo.checked;
		var righe = Array.prototype.slice.call( tbody.rows );
		if ( stato.key && attributi[ stato.key ] ) {
			var attr = attributi[ stato.key ], num = 'title' !== stato.key;
			righe.sort( function ( a, b ) {
				var x = a.getAttribute( attr ) || '', y = b.getAttribute( attr ) || '';
				var c = num ? ( parseFloat( x ) || 0 ) - ( parseFloat( y ) || 0 ) : x.localeCompare( y );
				return 'desc' === stato.dir ? -c : c;
			} );
			righe.forEach( function ( r ) { tbody.appendChild( r ); } );
		}
		var trovate = 0, viste = 0;
		righe.forEach( function ( r ) {
			var ok = ( ! soloDaFare || parseInt( r.getAttribute( 'data-missing' ), 10 ) > 0 )
				&& ( ! q || ( r.getAttribute( 'data-search' ) || '' ).replace( / /g, '-' ).indexOf( q ) !== -1 );
			if ( ok ) { trovate++; }
			var vedi = ok && trovate <= mostra;
			r.hidden = ! vedi;
			if ( vedi ) { viste++; }
		} );
		if ( counter ) { counter.textContent = viste; }
		if ( totale ) { totale.textContent = trovate; }
		if ( more ) { more.parentNode.hidden = trovate <= mostra; }
	}

	// 14/10/2026 (Federico: «with every page loaded the screen gets very heavy»): the server sends 50 rows at a
	// time; the search box, «Only pages still to translate» and the column sort ask it again from the start.
	function carica( daCapo ) {
		if ( locale ) { mostra = daCapo ? block : mostra + block; filtraQui(); return; }
		var mio = ++stato.seq;
		var body = new URLSearchParams();
		body.append( 'action', 'trrocket_pages_rows' );
		body.append( '_ajax_nonce', table.getAttribute( 'data-nonce' ) );
		body.append( 'lang', table.getAttribute( 'data-lang' ) );
		body.append( 'q', input.value.trim() );
		body.append( 'todo', todo && todo.checked ? '1' : '' );
		body.append( 'key', stato.key );
		body.append( 'dir', stato.dir );
		body.append( 'offset', daCapo ? '0' : String( stato.next ) );
		if ( spin ) { spin.classList.add( 'is-active' ); }
		// 16/10/2026 (Federico: «when I click it it is very slow, it should show a loading»): the table fades with a spinner, the box says it is working.
		table.classList.add( 'trr-loading' );
		if ( todo && todo.parentNode ) { todo.parentNode.classList.add( 'is-loading' ); }
		fetch( table.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				if ( mio !== stato.seq || ! j || ! j.success ) { return; }
				if ( daCapo ) { tbody.innerHTML = ''; }
				tbody.insertAdjacentHTML( 'beforeend', j.data.html );
				stato.next = j.data.next;
				if ( counter ) { counter.textContent = tbody.rows.length; }
				if ( totale ) { totale.textContent = j.data.total; }
				if ( more ) { more.parentNode.hidden = stato.next >= j.data.total; }
			} )
			.catch( function () {} )
			.then( function () {
				if ( mio !== stato.seq ) { return; }
				if ( spin ) { spin.classList.remove( 'is-active' ); }
				table.classList.remove( 'trr-loading' );
				if ( todo && todo.parentNode ) { todo.parentNode.classList.remove( 'is-loading' ); }
			} );
	}
	var attesa;
	input.addEventListener( 'input', function () { clearTimeout( attesa ); if ( locale ) { carica( true ); return; } attesa = setTimeout( function () { carica( true ); }, 300 ); } );
	input.addEventListener( 'keydown', function ( e ) { if ( 'Enter' === e.key ) { e.preventDefault(); clearTimeout( attesa ); carica( true ); } } );
	if ( todo ) { todo.addEventListener( 'change', function () { carica( true ); } ); }
	// 16/10/2026 (Federico: «coming back from a page it stays ticked but with every page»): back from the cache, the
	// list follows the box.
	window.addEventListener( 'pageshow', function ( e ) { if ( e.persisted && todo && todo.checked ) { carica( true ); } } );
	if ( more ) { more.addEventListener( 'click', function () { carica( false ); } ); }
	document.addEventListener( 'click', function ( ev ) {
		Array.prototype.forEach.call( table.querySelectorAll( 'details.trr-more[open]' ), function ( d ) {
			if ( ! d.contains( ev.target ) ) { d.removeAttribute( 'open' ); }
		} );
	} );

	var ths = table.querySelectorAll( 'th.trr-sortable' );
	Array.prototype.forEach.call( ths, function ( th ) {
		var a0 = th.querySelector( '.trr-arrow' );
		if ( a0 ) { a0.textContent = ' ↕'; }
		th.addEventListener( 'click', function ( ev ) {
			if ( ev.target.closest && ev.target.closest( '.trr-info, .trr-tip' ) ) { return; } // its ⓘ opens, it does not sort
			var dir = 'asc' === th.getAttribute( 'data-dir' ) ? 'desc' : 'asc';
			Array.prototype.forEach.call( ths, function ( o ) {
				o.removeAttribute( 'data-dir' );
				var a = o.querySelector( '.trr-arrow' );
				if ( a ) { a.textContent = ' ↕'; a.classList.remove( 'is-active' ); }
			} );
			th.setAttribute( 'data-dir', dir );
			var arrow = th.querySelector( '.trr-arrow' );
			if ( arrow ) { arrow.textContent = 'asc' === dir ? ' ▲' : ' ▼'; arrow.classList.add( 'is-active' ); }
			stato.key = th.getAttribute( 'data-key' );
			stato.dir = dir;
			carica( true );
		} );
	} );
}() );
JS;
	}

	/**
	 * Editor for a single page: copy-paste tool + manual table.
	 */
	private function render_page_editor( string $lang, string $loc ): void {
		$info = Strings::page_info( $loc );
		$back = $this->editor_url( $lang );

		printf(
			'<p style="margin:6px 0 14px"><a class="button button-small trr-back" href="%s"><span class="dashicons dashicons-arrow-left-alt2"></span> %s</a></p>',
			esc_url( $back ),
			esc_html__( 'Back to all pages', 'translate-rocket' )
		);

		if ( $info ) {
			echo '<h2>' . esc_html( \TranslateRocket\Strings::heading_name( (string) $info->url, (string) $info->title ) ) . '</h2>';
			echo '<p class="description">' . esc_html( $info->url ) . '</p>';
		}
		FindReplacePage::button( $lang, $loc );

		\TranslateRocket\Admin\PremiumNote::hint( 'check' );
		$post_id = ( $info && $info->url ) ? (int) url_to_postid( home_url( $info->url ) ) : 0;

		// If this page is set to anything other than "Translate" for this
		// language, hide the whole editor — there is nothing to translate here.
		if ( $post_id > 0 && \TranslateRocket\Exclusions::is_excluded( $post_id, $lang ) ) {
			$rule   = \TranslateRocket\Exclusions::get( $post_id, $lang );
			$labels = array(
				'home'    => __( 'redirect to the homepage', 'translate-rocket' ),
				'url'     => __( 'redirect to a custom URL', 'translate-rocket' ),
				'message' => __( 'show a custom message', 'translate-rocket' ),
				'404'     => __( 'show a 404 (not found)', 'translate-rocket' ),
			);
			$what = isset( $labels[ $rule['mode'] ] ) ? $labels[ $rule['mode'] ] : $rule['mode'];
			$edit = get_edit_post_link( $post_id );
			echo '<div class="notice notice-info inline" style="margin:12px 0"><p>';
			printf(
				/* translators: 1: language name, 2: chosen behaviour. */
				esc_html__( 'This page is set to %2$s in %1$s, so it is not translated and the editor is hidden.', 'translate-rocket' ),
				'<strong>' . esc_html( Languages::label( $lang ) ) . '</strong>',
				'<strong>' . esc_html( $what ) . '</strong>'
			);
			if ( $edit ) {
				printf(
					' <a href="%s">%s</a>',
					esc_url( $edit ),
					esc_html__( 'Change it in the page’s “Language visibility” box.', 'translate-rocket' )
				);
			}
			echo '</p></div>';
			return;
		}

		$this->render_ai_button( $lang, $loc );

		$untranslated = Strings::untranslated_for_page_language( $loc, $lang );
		$all_rows     = Strings::for_page_language( $loc, $lang );

		// Copy-paste defaults to the untranslated strings, but always lets you
		// redo everything (cp=all, or automatically when nothing is missing).
		// phpcs:ignore WordPress.Security.NonceVerification
		$show_all = ( isset( $_GET['cp'] ) && 'all' === $_GET['cp'] ) || empty( $untranslated );
		$cp_rows  = $show_all ? $all_rows : $untranslated;
		// The browser's own translator for this page too: no key needed (6/10/2026, Federico).
		\TranslateRocket\Admin\BrowserEngine::render_panel(
			$lang,
			\TranslateRocket\Plugin::instance()->router()->default_language(),
			count( $untranslated ),
			null === Registry::active(),
			$loc
		);
		$this->render_copy_paste( $lang, $cp_rows, $loc, $show_all ? 'all' : 'missing', count( $untranslated ) );

		$this->render_string_table( $lang, $all_rows, $loc, $post_id );
		?>
		<form method="post" action="" style="margin-top:18px"
			onsubmit="return confirm('<?php echo esc_js( __( 'Translate this page again? Its translations and translated address for this language are removed, so it can be translated from scratch. You can undo this.', 'translate-rocket' ) ); ?>');">
			<?php wp_nonce_field( 'trrocket_delete_page', 'trrocket_delete_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
			<input type="hidden" name="loc" value="<?php echo esc_attr( $loc ); ?>" />
			<button type="submit" class="button button-link-delete" style="color:#b32d2e">
				&#8635; <?php esc_html_e( "Translate again: remove this page's translations and translated address (undo available)", 'translate-rocket' ); ?>
			</button>
		</form>
		<form method="post" action="" style="margin-top:6px"
			onsubmit="return confirm('<?php echo esc_js( __( 'Remove this page from the list? Useful for stale or 404 pages — its translations stay in the database.', 'translate-rocket' ) ); ?>');">
			<?php wp_nonce_field( 'trrocket_forget_page', 'trrocket_forget_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
			<input type="hidden" name="loc" value="<?php echo esc_attr( $loc ); ?>" />
			<button type="submit" class="button">
				&#10006; <?php esc_html_e( 'Remove this page from the list', 'translate-rocket' ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Copy-paste (Google Translate) tool for a set of untranslated strings.
	 *
	 * @param string            $lang         Target language.
	 * @param array<int,object> $untranslated Rows with string_id + original.
	 * @param string            $loc          Current page hash (to return to).
	 */
	private function render_copy_paste( string $lang, array $rows, string $loc = '', string $mode = 'missing', int $missing = 0 ): void {
		$ids    = array();
		$export = '';
		$i      = 1;
		foreach ( $rows as $row ) {
			$ids[]   = (int) $row->string_id;
			$export .= $i . '. ' . preg_replace( '/\s*[\r\n]+\s*/', ' ', (string) $row->original ) . "\n"; // one line per item
			++$i;
		}

		$base = $this->editor_url( $lang, $loc );
		?>
		<div class="trrocket-card">
			<h2>✂️ <?php esc_html_e( 'Copy &amp; paste with Google Translate (free)', 'translate-rocket' ); ?></h2>

			<?php if ( empty( $ids ) ) : ?>
				<p><?php esc_html_e( 'No strings on this page yet. Browse it on the front end (as admin) first.', 'translate-rocket' ); ?></p>
			<?php else : ?>
				<p class="description">
					<?php esc_html_e( '1) Copy the list. 2) Paste it into Google Translate. 3) Paste the result back below — keep the numbers, one item per line.', 'translate-rocket' ); ?>
				</p>
				<?php $src_lang = (string) ( Settings::get()['source_language'] ?? 'en' ); ?>
				<p>
					<a class="button button-secondary trr-gopen" href="<?php echo esc_url( \TranslateRocket\GoogleFree::link( '', $src_lang, $lang ) ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-translation"></span> <?php esc_html_e( 'Open Google Translate', 'translate-rocket' ); ?>
					</a>
				</p>

				<?php if ( 'all' === $mode ) : ?>
					<p class="description"><em>
						<?php
						if ( 0 === $missing ) {
							esc_html_e( '✅ Everything here is translated — paste a new list below to redo it.', 'translate-rocket' );
						} else {
							esc_html_e( 'Showing ALL strings — importing will overwrite existing translations.', 'translate-rocket' );
						}
						?>
						<?php if ( $missing > 0 ) : ?>
							&nbsp;<a href="<?php echo esc_url( $base ); ?>"><?php
								/* translators: %d: number of untranslated strings. */
								printf( esc_html__( 'Show only the %d untranslated', 'translate-rocket' ), (int) $missing );
							?></a>
						<?php endif; ?>
					</em></p>
				<?php else : ?>
					<p class="description">
						<a href="<?php echo esc_url( add_query_arg( 'cp', 'all', $base ) ); ?>">↻ <?php esc_html_e( 'Re-translate everything (include already translated)', 'translate-rocket' ); ?></a>
					</p>
				<?php endif; ?>

				<p><strong><?php esc_html_e( 'Strings to copy:', 'translate-rocket' ); ?></strong></p>
				<textarea class="large-text code" rows="8" readonly onclick="this.select()"><?php echo esc_textarea( $export ); ?></textarea>
				<form method="post" action="">
					<?php wp_nonce_field( 'trrocket_import_translations', 'trrocket_import_nonce' ); ?>
					<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
					<input type="hidden" name="loc" value="<?php echo esc_attr( $loc ); ?>" />
					<input type="hidden" name="cp_ids" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>" />
					<p style="margin-top:12px"><strong><?php esc_html_e( 'Paste the translated list here:', 'translate-rocket' ); ?></strong></p>
					<textarea class="large-text code" rows="8" name="cp_import" placeholder="1. ...&#10;2. ..."></textarea>
					<?php submit_button( __( 'Import pasted translations', 'translate-rocket' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Manual translation table for a set of strings.
	 *
	 * @param string            $lang Target language.
	 * @param array<int,object> $rows Strings joined with their translation.
	 * @param string            $loc  Current page hash (to return to).
	 */
	private function render_string_table( string $lang, array $rows, string $loc = '', int $post_id = 0 ): void {
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No strings detected for this page yet.', 'translate-rocket' ) . '</p>';
			return;
		}

		$seo  = array();
		$body = array();
		foreach ( $rows as $row ) {
			if ( 'meta' === $row->type ) {
				$seo[] = $row;
			} else {
				$body[] = $row;
			}
		}
		$types = array();
		foreach ( $body as $row ) {
			$types[ $row->type . ( $row->context ? '/' . $row->context : '' ) ] = true;
		}
		?>
		<h2><?php esc_html_e( 'Manual editor', 'translate-rocket' ); ?></h2>

		<p>
			<label><?php esc_html_e( 'Filter by type:', 'translate-rocket' ); ?> <?php $this->info( __( 'Narrow the list to one kind of string — visible text, link titles, image alt text, ARIA labels, etc.', 'translate-rocket' ) ); ?>
				<select id="trr-efilter">
					<option value=""><?php esc_html_e( 'All types', 'translate-rocket' ); ?></option>
					<?php foreach ( array_keys( $types ) as $key ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $key ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			&nbsp;
			<label style="display:inline-block"><input type="checkbox" id="trr-eonlymiss" /> <?php esc_html_e( 'Show only missing strings', 'translate-rocket' ); ?></label> <?php $this->info( __( 'Hide strings that already have a translation, so you can focus on what is left.', 'translate-rocket' ) ); ?>
		</p>

		<form method="post" action="">
			<?php wp_nonce_field( 'trrocket_save_translations', 'trrocket_translations_nonce' ); ?>
			<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
			<input type="hidden" name="loc" value="<?php echo esc_attr( $loc ); ?>" />
			<?php
			if ( $post_id > 0 ) {
				echo '<input type="hidden" name="post_id" value="' . (int) $post_id . '" />';
			}
			$this->render_seo_section( $lang, $seo, $post_id );
			$this->render_block( __( 'Page content', 'translate-rocket' ), $body, $lang );
			?>
			<div class="trr-esavebar">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save translations', 'translate-rocket' ); ?></button>
			</div>
		</form>

		<?php
		$gt_data = 'window.TRRocketGT=' . wp_json_encode(
			array(
				'nonce' => wp_create_nonce( 'trrocket_gt' ),
				'err'   => __( 'Google Translate is unavailable right now.', 'translate-rocket' ),
			)
		) . ';';
		wp_add_inline_script( 'trrocket-admin-info', $gt_data . self::page_editor_js() );
	}

	/**
	 * Behaviour for the per-page manual editor (type filter, auto-grow textareas,
	 * tag restore, inline Google-translate). Config from window.TRRocketGT.
	 * Returned as a string for wp_add_inline_script().
	 */
	private static function page_editor_js(): string {
		return <<<'JS'
( function () {
	var f = document.getElementById( 'trr-efilter' );
	var m = document.getElementById( 'trr-eonlymiss' );
	function apply() {
		var v    = f ? f.value : '';
		var only = m ? m.checked : false;
		Array.prototype.forEach.call( document.querySelectorAll( '.trr-eblockwrap' ), function ( wrap ) {
			var any = false;
			Array.prototype.forEach.call( wrap.querySelectorAll( 'tr.trr-erow' ), function ( tr ) {
				var t    = tr.getAttribute( 'data-type' );
				var show = ( ! v || t === v ) && ( ! only || tr.className.indexOf( 'trr-emissing' ) !== -1 );
				// 17/12/2026: the rows left out are marked, and TRRMore shows the first 100 of the others (and «Load more»).
				if ( show ) { tr.removeAttribute( 'data-trr-out' ); any = true; } else { tr.setAttribute( 'data-trr-out', '1' ); }
			} );
			Array.prototype.forEach.call( wrap.querySelectorAll( '[data-trr-more]' ), function ( box ) {
				box._trrLimite = 0;
				if ( window.TRRMore ) { window.TRRMore.apply( box ); }
			} );
			wrap.style.display = any ? '' : 'none';
		} );
	}
	if ( f ) { f.addEventListener( 'change', apply ); }
	if ( m ) { m.addEventListener( 'change', apply ); }

	// Turn the numbered markers [1],[2]… back into the original HTML tags when
	// a Google-translated phrase is pasted in (or just before saving).
	function restoreTags( translated, source ) {
		var tags = String( source || '' ).match( /<[^>]+>/g );
		if ( ! tags || ! tags.length ) { return translated; }
		return String( translated || '' ).replace( /[\[\{【]\s*(\d+)\s*[\]\}】]/g, function ( mm, n ) {
			var idx = parseInt( n, 10 ) - 1;
			return ( idx >= 0 && idx < tags.length ) ? tags[ idx ] : mm;
		} );
	}
	// Grow each translation textarea to fit its content.
	function autoGrow( el ) {
		if ( ! el || 'TEXTAREA' !== el.tagName ) { return; }
		el.style.height = 'auto';
		el.style.height = ( el.scrollHeight + 2 ) + 'px';
	}
	Array.prototype.forEach.call( document.querySelectorAll( 'textarea.trr-etr' ), autoGrow );

	document.addEventListener( 'paste', function ( e ) {
		var inp = e.target;
		if ( ! inp || ! inp.classList || ! inp.classList.contains( 'trr-etr' ) ) { return; }
		var src = inp.getAttribute( 'data-src' ) || '';
		if ( ! /<[^>]+>/.test( src ) ) { return; }
		setTimeout( function () { inp.value = restoreTags( inp.value, src ); autoGrow( inp ); }, 0 );
	} );
	document.addEventListener( 'input', function ( e ) {
		if ( e.target && e.target.classList && e.target.classList.contains( 'trr-etr' ) ) { autoGrow( e.target ); }
	} );
	document.addEventListener( 'submit', function ( e ) {
		if ( ! e.target || ! e.target.querySelectorAll ) { return; }
		Array.prototype.forEach.call( e.target.querySelectorAll( '.trr-etr' ), function ( inp ) {
			inp.value = restoreTags( inp.value, inp.getAttribute( 'data-src' ) || '' );
		} );
	}, true );

	// Google icon -> fill this row's field inline (free, server-side, same page).
	var GT = window.TRRocketGT || {};
	function protectTags( text ) {
		var i = 0;
		return String( text == null ? '' : text ).replace( /<[^>]+>/g, function () { i++; return '[' + i + ']'; } );
	}
	var langInput = document.querySelector( 'input[name="lang"]' );
	document.addEventListener( 'click', function ( e ) {
		var gt = e.target.closest ? e.target.closest( 'button.trr-gt' ) : null;
		if ( ! gt ) { return; }
		e.preventDefault();
		var row = gt.closest( 'tr' );
		var ta  = row ? row.querySelector( '.trr-etr' ) : null;
		var src = gt.getAttribute( 'data-src' ) || '';
		if ( ! ta || ! src ) { return; }
		gt.disabled = true;
		gt.classList.add( 'trr-gt-busy' );
		var fd = new FormData();
		fd.append( 'action', 'trrocket_gt' );
		fd.append( 'nonce', GT.nonce );
		fd.append( 'lang', langInput ? langInput.value : '' );
		fd.append( 'text', protectTags( src ) );
		fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				gt.disabled = false;
				gt.classList.remove( 'trr-gt-busy' );
				if ( r && r.success && r.data && r.data.translation ) {
					ta.value = restoreTags( r.data.translation, src );
					autoGrow( ta );
				} else {
					gt.title = ( r && r.data && r.data.error ) ? r.data.error : GT.err;
				}
			} )
			.catch( function () {
				gt.disabled = false;
				gt.classList.remove( 'trr-gt-busy' );
				gt.title = GT.err;
			} );
	} );
}() );
JS;
	}

	/**
	 * A per-phrase Google Translate button that fills the row's field inline with
	 * the free Google translation (no new tab). The target language is read from
	 * the editor's hidden field when clicked.
	 *
	 * @param string $original Source string.
	 * @param string $lang     Target language (unused here; kept for the call site).
	 */
	private function gt_link( string $original, string $lang ): string {
		if ( \TranslateRocket\GoogleFree::auto_enabled() ) {
			return '<button type="button" class="trr-gt" data-src="' . esc_attr( $original ) . '" title="'
				. esc_attr__( 'Translate this phrase with Google (free)', 'translate-rocket' )
				. '"><span class="dashicons dashicons-translation"></span></button>';
		}
		$src = (string) ( Settings::get()['source_language'] ?? 'en' );
		$url = \TranslateRocket\GoogleFree::link( $original, $src, $lang );
		return '<a class="trr-gt" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" title="'
			. esc_attr__( 'Open this phrase in Google Translate ↗', 'translate-rocket' )
			. '"><span class="dashicons dashicons-translation"></span></a>';
	}

	/**
	 * The narrow middle column holding the Google Translate icon (kept aligned).
	 */
	private function gt_cell( string $original, string $lang ): string {
		return '<td class="trr-gt-cell">' . $this->gt_link( $original, $lang ) . '</td>';
	}

	/**
	 * Render one titled block (table) of strings in the editor.
	 *
	 * @param string            $title Block title.
	 * @param array<int,object> $rows  Strings.
	 * @param string            $lang  Target language (for the Google Translate link).
	 */
	private function render_block( string $title, array $rows, string $lang = '' ): void {
		if ( empty( $rows ) ) {
			return;
		}
		// 6/10/2026: «the plugin changed my footer link into <1>ALP Web Design</1>» (a user, looking at this
		// screen). The marks were explained only in a tooltip: one visible line, where they appear.
		$con_segni = false;
		foreach ( $rows as $r ) {
			if ( \TranslateRocket\Frontend\InlineText::has_parts( (string) $r->original ) ) {
				$con_segni = true;
				break;
			}
		}
		?>
		<div class="trr-eblockwrap">
			<h3><?php echo esc_html( $title ); ?></h3>
			<?php if ( $con_segni ) : ?>
				<p class="description trr-ph-hint"><span class="trr-ph">&lt;1&gt;</span>…<span class="trr-ph">&lt;/1&gt;</span> <?php esc_html_e( 'marks a link or formatted words. On your site they stay as they are — same link, same address. Keep the marks, with their numbers, around the words that belong to them.', 'translate-rocket' ); ?></p>
			<?php endif; ?>
			<?php
			// 17/12/2026 (Federico: «metterne tipo 100 e poi load more»): a long page drew every sentence at once. The rows are
			// all still in the form (Save sends them, the type filter looks at all of them), but 100 are shown at a time.
			$trr_more_id = 'trr-ebody-' . substr( md5( $title ), 0, 8 );
			?>
			<table class="widefat striped">
				<tbody id="<?php echo esc_attr( $trr_more_id ); ?>"<?php echo self::more_attrs(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_attrs(). ?>>
					<?php
					foreach ( $rows as $row ) :
						$key     = $row->type . ( $row->context ? '/' . $row->context : '' );
						$missing = ! ( (int) $row->status > 0 && null !== $row->translation && '' !== $row->translation );
						?>
						<tr class="trr-erow<?php echo $missing ? ' trr-emissing' : ''; ?>" data-type="<?php echo esc_attr( $key ); ?>">
							<td style="width:50%">
								<?php if ( $missing ) : ?><span class="trr-edot">&#9679;</span> <?php endif; ?>
								<?php echo wp_kses_post( \TranslateRocket\Frontend\InlineText::admin_html( (string) $row->original ) ); ?>
								<div class="trr-etype"><?php echo esc_html( $key ); ?></div>
							</td>
							<?php echo wp_kses( $this->gt_cell( (string) $row->original, $lang ) , \TranslateRocket\Kses::html_rules() ); ?>
							<td>
								<textarea class="large-text trr-etr" rows="1" name="tr[<?php echo (int) $row->string_id; ?>]" data-src="<?php echo esc_attr( (string) $row->original ); ?>"><?php echo esc_textarea( (string) $row->translation ); ?></textarea>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php echo self::more_bar( $trr_more_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in more_bar(). ?>
		</div>
		<?php
	}

	/**
	 * Render the structured SEO/indexing block: slug, title, description.
	 *
	 * @param string            $lang    Language.
	 * @param array<int,object> $rows    Meta-type strings for the page.
	 * @param int               $post_id Post id (0 if not a single post/page).
	 */
	private function render_seo_section( string $lang, array $rows, int $post_id ): void {
		$title = null;
		$desc  = null;
		foreach ( $rows as $row ) {
			if ( 'title' === $row->context ) {
				$title = $row;
			} elseif ( 'description' === $row->context ) {
				$desc = $row;
			}
		}
		?>
		<div class="trr-eblockwrap">
			<h3><?php esc_html_e( 'SEO & indexing', 'translate-rocket' ); ?></h3>
			<table class="widefat striped">
				<tbody>
					<tr>
						<td style="width:50%">
							<strong><?php esc_html_e( 'Slug (URL)', 'translate-rocket' ); ?></strong>
							<?php $this->info( __( 'The page web address in this language, e.g. /it/chi-siamo/. Leave empty to keep the original.', 'translate-rocket' ) ); ?>
							<div class="trr-etype">/<?php echo esc_html( $lang ); ?>/…</div>
						</td>
						<td class="trr-gt-cell"></td>
						<td>
							<?php if ( $post_id > 0 ) : ?>
								<input type="text" class="large-text" name="slug" value="<?php echo esc_attr( Slugs::get( $post_id, $lang ) ); ?>" />
							<?php else : ?>
								<span class="description"><?php esc_html_e( 'Available only on single pages and posts (not the home or archives).', 'translate-rocket' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<?php
					$this->seo_row( __( 'SEO title', 'translate-rocket' ), __( 'Shown in the browser tab and as the clickable title in Google results.', 'translate-rocket' ), $title, $lang );
					$this->seo_row( __( 'Meta description', 'translate-rocket' ), __( 'The short summary under the title in Google results (only if your theme or SEO plugin outputs one).', 'translate-rocket' ), $desc, $lang );
					?>
				</tbody>
			</table>
			<p class="description">
				<?php esc_html_e( 'Meta keywords are intentionally not shown.', 'translate-rocket' ); ?>
				<?php $this->info( __( 'Search engines (Google included) dropped meta keywords as a ranking signal years ago, so a keywords field would only add clutter.', 'translate-rocket' ) ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * One labelled SEO row (title / description).
	 *
	 * @param string      $label Field label.
	 * @param string      $info  Tooltip text.
	 * @param object|null $row   The detected string row, or null.
	 * @param string      $lang  Target language (for the Google Translate link).
	 */
	private function seo_row( string $label, string $info, $row, string $lang = '' ): void {
		$missing = ! $row || ! ( (int) $row->status > 0 && null !== $row->translation && '' !== $row->translation );
		?>
		<tr class="<?php echo $missing && $row ? 'trr-emissing' : ''; ?>">
			<td style="width:50%">
				<?php if ( $missing && $row ) : ?><span class="trr-edot">&#9679;</span> <?php endif; ?>
				<strong><?php echo esc_html( $label ); ?></strong>
				<?php $this->info( $info ); ?>
				<?php if ( $row ) : ?><div class="trr-etype"><?php echo esc_html( $row->original ); ?></div><?php endif; ?>
			</td>
			<?php if ( $row ) : ?>
				<?php echo wp_kses( $this->gt_cell( (string) $row->original, $lang ) , \TranslateRocket\Kses::html_rules() ); ?>
				<td>
					<textarea class="large-text trr-etr" rows="1" name="tr[<?php echo (int) $row->string_id; ?>]" data-src="<?php echo esc_attr( (string) $row->original ); ?>"><?php echo esc_textarea( (string) $row->translation ); ?></textarea>
				</td>
			<?php else : ?>
				<td class="trr-gt-cell"></td>
				<td>
					<span class="description"><?php esc_html_e( 'Not detected on this page.', 'translate-rocket' ); ?></span>
				</td>
			<?php endif; ?>
		</tr>
		<?php
	}

	/**
	 * A small "i" info icon. Click to open a popover that stays open (handled by
	 * assets/js/admin-info.js) — easier to read than a hover tooltip.
	 */
	private function info( string $text, string $more = '' ): void {
		self::info_static( $text, $more );
	}

	/**
	 * The page of translaterocket.com that explains a feature, in the language of this admin when the site has it
	 * (21/10/2026, Federico: «nel tasto info c'è un more che ti porta alla pagina del sito con la descrizione»).
	 *
	 * @param string $path Path on translaterocket.com, such as «/features/engine-order/».
	 */
	public static function doc( string $path ): string {
		$site = array( 'it', 'es', 'fr', 'de', 'pt', 'pt-br', 'nl', 'pl', 'ru', 'uk', 'tr', 'ro', 'id', 'el', 'ar', 'ja', 'ko', 'zh', 'hi', 'th', 'vi' );
		$loc  = strtolower( str_replace( '_', '-', (string) get_user_locale() ) );
		$lang = 'pt-br' === $loc ? 'pt-br' : substr( $loc, 0, 2 );
		$pre  = in_array( $lang, $site, true ) ? '/' . $lang : '';
		return 'https://translaterocket.com' . $pre . $path;
	}

	/**
	 * «Recommended: …» under an option (1.8.8, Federico: «for every option, where it applies, write
	 * recommended: manual, recommended 0, to make things simple»).
	 *
	 * @param string $value What to choose, in words.
	 */
	private function consigliato( string $value ): void {
		echo '<p class="trr-consigliato">' . sprintf(
			/* translators: %s: the value to choose, e.g. «Automatic» or «on». */
			esc_html__( 'Recommended: %s', 'translate-rocket' ),
			'<strong>' . esc_html( $value ) . '</strong>'
		) . '</p>';
	}

	/**
	 * The same «i», for the screens drawn by other classes (StatsCard, 1.8.6).
	 *
	 * @param string $text What the popover says.
	 */
	public static function info_static( string $text, string $more = '' ): void {
		$link = '' === $more ? '' : '" data-more="' . esc_url( $more ) . '" data-more-label="' . esc_attr__( 'Read more on translaterocket.com ↗', 'translate-rocket' );
		echo '<button type="button" class="trr-info" aria-label="' . esc_attr__( 'More info', 'translate-rocket' )
			. '" data-info="' . esc_attr( $text ) . $link . '"><span class="dashicons dashicons-info-outline"></span></button>';
	}
}
