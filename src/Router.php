<?php
/**
 * Language routing.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the current language from the URL, rewrites links and outputs
 * hreflang tags.
 *
 * Strategy: the default (source) language lives at the site root, every other
 * language sits under a sub-directory prefix, e.g. /en/, /de/. We detect the
 * prefix early and strip it from REQUEST_URI before WordPress parses the
 * request, then re-add it to generated links via the home_url filter.
 */
class Router {

	/**
	 * Resolved current language code.
	 *
	 * @var string
	 */
	private $current = '';

	/**
	 * Request path relative to the WordPress base, language prefix removed.
	 *
	 * @var string
	 */
	private $clean_path = '/';

	/**
	 * Current request query string (without the leading '?').
	 *
	 * @var string
	 */
	private $query = '';

	/**
	 * A renamed term reached through one of its old translated slugs: array( term_id, taxonomy ), or null.
	 *
	 * @var array|null
	 */
	private $old_term = null;

	/**
	 * A page reached through an address made from its title while «translate slugs» is off: its id, or 0 (31/10/2026).
	 *
	 * @var int
	 */
	private $old_post = 0;

	/**
	 * 1.8.37, translated URL bases: how the first word of the address was found ('translated', 'original', 'old' or
	 * '' — see UrlBases::to_original), and the path as visited, before that word went back to the original.
	 *
	 * @var string
	 */
	private $base_how = '';

	/** @var string */
	private $visited_path = '';

	/**
	 * 1.8.38, term archives: the slug of a term in a language, kept per request («term_id|lang» → slug); the fixed
	 * start of each taxonomy's archive addresses («/k/» → product_cat), built once; and the term addresses our own
	 * term-link filter has already written, which need no second look.
	 *
	 * @var array
	 */
	private $term_targets = array();

	/** @var array|null */
	private $term_bases = null;

	/** @var array */
	private $term_out = array();

	/**
	 * The request address as the visitor sent it, language prefix included (1.8.26: Themify's page cache keys its
	 * files on $_SERVER['REQUEST_URI'] and needs the one with the language, see Integrations\Themify).
	 *
	 * @var string
	 */
	private $original_uri = '/';

	/**
	 * The address as the visitor sent it (/de/, /de/team/…), before the language was stripped for WordPress.
	 */
	/** 1.8.92: this request is the script of «Translate without changing addresses» reading a page (?trr-view=xx). */
	private $in_place = false;

	public function in_place(): bool {
		return $this->in_place;
	}

	public function original_request_uri(): string {
		return $this->original_uri;
	}

	/**
	 * 1.8.59: the path as the visitor wrote it, without the language prefix and before a translated first word
	 * (/prodotto/) went back to the original one (/product/). Starts with «/».
	 */
	public function visited_path(): string {
		return '' !== $this->visited_path ? $this->visited_path : $this->clean_path;
	}

	/**
	 * 1.8.59: the query string of the request, without «?».
	 */
	public function request_query(): string {
		return $this->query;
	}

	/**
	 * 1.8.59: the path of a term archive with the term's own slugs and the original first word, whatever the language
	 * of the request (as canonical_path() does for a post). '' when the term has no address of its own.
	 *
	 * @param \WP_Term $term Term.
	 */
	public function original_term_path( \WP_Term $term ): string {
		$home = false !== has_filter( 'home_url', array( $this, 'filter_home_url' ) );
		$link = false !== has_filter( 'term_link', array( $this, 'filter_term_link' ) );
		if ( $home ) {
			remove_filter( 'home_url', array( $this, 'filter_home_url' ), 10 );
		}
		if ( $link ) {
			remove_filter( 'term_link', array( $this, 'filter_term_link' ), 20 );
		}
		$url = get_term_link( $term );
		if ( $home ) {
			add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
		}
		if ( $link ) {
			add_filter( 'term_link', array( $this, 'filter_term_link' ), 20, 3 );
		}
		if ( ! is_string( $url ) || '' === $url || false !== strpos( $url, '?' ) ) {
			return '';
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = (string) substr( $path, strlen( $base ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	/**
	 * Hook into WordPress.
	 */
	public function boot(): void {
		// Side by side with another translation plugin: that plugin owns the
		// language addresses (/it/…). Nothing is read from the path and nothing is
		// added to links; an administrator previews a language with ?trr-preview=xx.
		if ( Coexistence::on() ) {
			$this->detect_preview();
			return;
		}
		$this->detect_and_strip();
		add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
		// 23/10/2026 (Apache test server: the whole site in 500, «10 internal redirects»): the rules WordPress writes
		// in .htaccess are built from home_url(), which on a translated page carries /it/ — «RewriteBase /it/» and
		// «RewriteRule . /it/index.php» broke every address. They are always built from the address without language.
		add_filter( 'mod_rewrite_rules', array( $this, 'rewrite_rules_without_language' ), PHP_INT_MAX );
		// 7/10/2026 (Redirection: a visitor on /it/old-page/ was sent to /new-page/ in English): a redirect
		// to one of our own pages keeps the language of the address it started from.
		// Priority 0: Redirection hooks the same filter at 1 and, on nginx + php-cgi, sends the Location
		// header and exits right there — whoever comes later never runs.
		add_filter( 'wp_redirect', array( $this, 'keep_language_on_redirect' ), 0 );
		// 23/12/2026 (301 Redirects by WebFactory, CMP): a redirect sent with a bare header() passes no filter at all.
		add_filter( 'wp_redirect', array( $this, 'note_redirect' ), -1 );
		add_action( 'shutdown', array( $this, 'keep_language_on_bare_redirect' ), 0 );
		add_filter( 'rank_math/redirection/add_query_string', array( $this, 'watch_rank_math' ) );
		if ( ! $this->is_default( $this->current_language() ) ) {
			add_filter( 'pre_get_ready_cron_jobs', array( $this, 'leave_for_cron' ) );
			add_action( 'init', array( $this, 'login_without_language' ), 0 );
			foreach ( array( 'login_url', 'logout_url', 'lostpassword_url', 'register_url' ) as $hook ) {
				add_filter( $hook, array( $this, 'login_url_without_language' ), PHP_INT_MAX );
			}
		}

		if ( ! is_admin() ) {
			add_action( 'wp_head', array( $this, 'hreflang_tags' ) );
			add_action( 'wp_head', array( $this, 'og_locale_tags' ), 6 );
			// 1.8.57 (24/11/2026, translaterocket.com at load 30): on a translated address WordPress announces three
			// technical addresses of its own — the short link (/it/?p=12), the oEmbed preview and the REST address of the
			// content — and with the language in home_url() each of them exists once per language. With 23 languages a
			// crawler found tens of thousands of uncached addresses to walk. They are announced on the original address
			// only, where they were before TranslateRocket.
			if ( ! $this->is_default( $this->current_language() ) ) {
				add_action( 'init', array( $this, 'no_technical_links' ), 20 );
			}
			// 1.8.57 (a site with pages written in French and in English): a page kept in its own language by
			// «Pages (URL paths)» has one real address. Under /es/ it is the same text, so the search engines are told
			// where the original is (see hreflang_tags() and Sitemap::core_url_list() too).
			add_filter( 'get_canonical_url', array( $this, 'canonical_of_untranslated_path' ), 20 );
			add_filter( 'page_link', array( $this, 'filter_page_link' ), 20, 2 );
			add_filter( 'post_link', array( $this, 'filter_post_link' ), 20, 2 );
			add_filter( 'post_type_link', array( $this, 'filter_post_link' ), 20, 2 );
			add_filter( 'term_link', array( $this, 'filter_term_link' ), 20, 3 );
			add_filter( 'request', array( $this, 'resolve_request' ) );
			add_filter( 'redirect_canonical', array( $this, 'filter_canonical' ) );
			add_action( 'template_redirect', array( $this, 'redirect_source_slug' ), 1 );

			// While WP core parses the request it strips the home-URL path from the
			// requested path with an UNANCHORED-to-segment regex (preg_replace
			// '|^de|i'). With our /de prefix in home_url, a slug that merely STARTS
			// with the language code lost those letters too: /de/demo/ became "mo"
			// and 404ed (same for /it/items/, /es/estimate/, …). detect_and_strip()
			// has already removed the prefix from REQUEST_URI, so during parsing
			// home_url must stay unprefixed; the filter goes back on right after.
			add_filter(
				'do_parse_request',
				function ( $do ) {
					remove_filter( 'home_url', array( $this, 'filter_home_url' ), 10 );
					return $do;
				}
			);
			add_action(
				'parse_request',
				function () {
					add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
				},
				0
			);
		}
	}

	/**
	 * Default (source) language code.
	 */
	public function default_language(): string {
		return strtolower( Settings::get()['source_language'] );
	}

	/**
	 * Secondary languages (targets minus the default).
	 *
	 * @return string[]
	 */
	public function secondary_languages(): array {
		$default = $this->default_language();
		$out     = array();
		foreach ( (array) Settings::get()['target_languages'] as $code ) {
			$code = strtolower( $code );
			if ( $code !== $default && Languages::exists( $code ) ) {
				$out[] = $code;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Languages the owner has added but not published yet.
	 *
	 * A language can be switched off while it is being translated: it stays
	 * fully usable in the admin (so you can work on it and preview it on the
	 * real pages) but visitors never see it.
	 *
	 * @return string[]
	 */
	public function offline_languages(): array {
		$default = $this->default_language();
		$out     = array();
		foreach ( (array) ( Settings::get()['offline_languages'] ?? array() ) as $code ) {
			$code = strtolower( (string) $code );
			// The source language can never be offline: it is the site itself.
			if ( $code !== $default && in_array( $code, $this->secondary_languages(), true ) ) {
				$out[] = $code;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Is this language still being worked on, and therefore hidden?
	 *
	 * @param string $code Language code.
	 */
	public function is_offline( string $code ): bool {
		return in_array( strtolower( $code ), $this->offline_languages(), true );
	}

	/**
	 * The languages visitors are allowed to see (default first).
	 *
	 * Everything public goes through this one - the switcher, the sitemap,
	 * hreflang and og:locale - so a language that is still being translated is
	 * never advertised anywhere. Whoever can preview (administrators by
	 * default) keeps seeing them all, otherwise there would be no way to check
	 * the work before publishing it.
	 *
	 * @return string[]
	 */
	public function public_languages(): array {
		$tutte = $this->active_languages();
		$giu   = $this->offline_languages();
		if ( empty( $giu ) ) {
			return $tutte;
		}
		/** This filter is documented in src/Frontend/Preview.php */
		$cap = apply_filters( 'trrocket_preview_capability', 'manage_options' );
		if ( function_exists( 'current_user_can' ) && current_user_can( $cap ) ) {
			return $tutte;
		}
		return array_values( array_diff( $tutte, $giu ) );
	}

	/**
	 * All active languages (default first).
	 *
	 * @return string[]
	 */
	public function active_languages(): array {
		return array_merge( array( $this->default_language() ), $this->secondary_languages() );
	}

	/**
	 * The language for the current request.
	 */
	/**
	 * A redirect issued while serving /it/…: an internal target without a language prefix gets
	 * /it/ (Redirection, Safe Redirect Manager, a theme's own redirects…). Admin, login and REST
	 * addresses, files and external hosts are left alone; so is the source language.
	 *
	 * @param string $location Target of the redirect.
	 * @return string
	 */
	public function keep_language_on_redirect( $location ) {
		if ( ! is_string( $location ) || '' === $location || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $location;
		}
		$lang = $this->request_language();
		if ( '' === $lang || $this->is_default( $lang ) || ! in_array( $lang, $this->secondary_languages(), true ) ) {
			return $location;
		}
		if ( preg_match( '#/(wp-admin|wp-login\.php|wp-json|xmlrpc\.php)(/|$|\?)#', $location ) ) {
			return $location;
		}
		// The login screen moved to its own address by another plugin has no language either (ticket 61).
		if ( '' !== $this->login_path() ) {
			$there = (string) wp_parse_url( $location, PHP_URL_PATH );
			$root  = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
			if ( '' !== $root && 0 === strpos( $there, $root . '/' ) ) {
				$there = (string) substr( $there, strlen( $root ) );
			}
			if ( $this->is_login_path( $there ) ) {
				return $location;
			}
		}
		// 15/10/2026 (found by a full check, since 1.7.11): a language kept offline, or preview mode, sends the
		// visitor to the default-language page — and this filter put «/de/» back in front of it: a 302 to the
		// same address, for ever («too many redirects» for people, a redirect loop for Google). A language the
		// viewer may not see is exactly the one a redirect must leave.
		if ( \TranslateRocket\Frontend\Preview::language_blocked() ) {
			return $location;
		}
		$home = (string) get_option( 'home' ); // unfiltered: home_url() already carries the language here
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$path = rtrim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' );
		return \TranslateRocket\Frontend\Engine::localize_link( $location, $host, $path, $lang, $this->secondary_languages() );
	}

	/** @var string|null The address of a login screen that is not wp-login.php, without language ('' when there is none). */
	private $login_path = null;

	/** @var bool wp_login_url() is being asked for the address without language. */
	private $finding_login = false;

	/**
	 * Ticket 61 (30/12/2026, reproduced with WPS Hide Login): a plugin that moves the login screen to its own address
	 * (/login/) builds it with home_url(), so on a translated page it became /it/login/. Logging out from there was a
	 * 404 and logging in «too many redirects». That address is the login screen, not a page: it has no language.
	 * A real page used for logging in (WooCommerce «My account», a page with a login form) is left alone.
	 *
	 * @return string The path after the home address («/login»), or '' when the login screen is wp-login.php or a page.
	 */
	public function login_path(): string {
		if ( null !== $this->login_path ) {
			return $this->login_path;
		}
		if ( $this->finding_login || ! did_action( 'init' ) ) {
			return ''; // too early: the other plugin may not be there yet. Asked again later.
		}
		$this->finding_login = true;
		$url                 = (string) wp_login_url();
		$this->finding_login = false;
		$home                = (string) get_option( 'home' );
		$base                = rtrim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' );
		$path                = (string) wp_parse_url( $url, PHP_URL_PATH );
		$found               = '';
		if ( 0 === strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ), (string) wp_parse_url( $home, PHP_URL_HOST ) ) ) {
			if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
				$path = (string) substr( $path, strlen( $base ) );
			}
			$path = '/' . trim( $path, '/' );
			if ( '/' !== $path && 0 !== strpos( $path, '/wp-' ) && ! preg_match( '/\.[a-z0-9]{2,5}$/i', $path ) && null === get_page_by_path( trim( $path, '/' ) ) ) {
				$found = $path;
			}
		}
		$this->login_path = $found;
		return $found;
	}

	/**
	 * Whether a path (after the home address, with or without a query) is the moved login screen.
	 *
	 * @param string $rest Path such as «/login/?action=logout».
	 */
	public function is_login_path( string $rest ): bool {
		$login = $this->login_path();
		return '' !== $login && '/' . trim( (string) strtok( $rest, '?#' ), '/' ) === $login;
	}

	/**
	 * /it/login/?action=logout → /login/?action=logout, when /login is the moved login screen. Anything else comes
	 * back as it was. The plugin that moved it joins home_url( '/' ) and its own word, so home_url() cannot tell.
	 *
	 * @param mixed $url A login, logout, lost password or registration address.
	 * @return mixed
	 */
	public function login_url_without_language( $url ) {
		if ( ! is_string( $url ) || '' === $url || $this->finding_login || '' === $this->login_path() ) {
			return $url;
		}
		$lang = $this->current_language();
		$root = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$from = preg_match( '#^https?://[^/]+#i', $url, $m ) ? $m[0] : '';
		$tail = (string) substr( $url, strlen( $from ) );
		$pre  = $root . '/' . $lang . '/';
		if ( $this->is_default( $lang ) || 0 !== strpos( $tail, $pre ) ) {
			return $url;
		}
		$rest = '/' . (string) substr( $tail, strlen( $pre ) );
		return $this->is_login_path( $rest ) ? $from . $root . $rest : $url;
	}

	/**
	 * /it/login/ asked by a visitor (an old link, a menu item written by hand): on to the login screen itself.
	 */
	public function login_without_language(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || is_admin() || wp_doing_ajax() || ! $this->is_login_path( $this->clean_path ) ) {
			return;
		}
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$to    = rtrim( (string) get_option( 'home' ), '/' ) . $this->clean_path . ( '' !== $query ? '?' . $query : '' );
		nocache_headers();
		if ( wp_safe_redirect( $to, 302, 'TranslateRocket' ) ) {
			exit;
		}
	}

	/** @var bool This request's redirect is settled: it went through wp_redirect(), or it must leave as it was written. */
	private $redirect_settled = false;

	/**
	 * The redirect of this request is not to be touched at the end.
	 *
	 * @param mixed $location Target, returned as it is.
	 * @return mixed
	 */
	public function note_redirect( $location = '' ) {
		$this->redirect_settled = true;
		return $location;
	}

	/**
	 * A Location header written by hand (header() + exit, headers still to be sent): the same rule as wp_redirect().
	 * Left as it is when the language would lead to the very address being served.
	 */
	public function keep_language_on_bare_redirect(): void {
		$code = (int) http_response_code();
		if ( $this->redirect_settled || headers_sent() || $code < 300 || $code > 399 ) {
			return;
		}
		$to = '';
		foreach ( headers_list() as $line ) {
			if ( 0 === stripos( $line, 'Location:' ) ) {
				$to = trim( substr( $line, 9 ) );
			}
		}
		$new = '' !== $to ? $this->keep_language_on_redirect( $to ) : '';
		if ( is_string( $new ) && '' !== $new && $new !== $to && false === strpbrk( $new, "\r\n" ) && false !== $this->stop_redirect_to_itself( $new ) ) {
			header( 'Location: ' . $new, true, $code );
		}
	}

	/**
	 * 30/11/2026 (compatibility pass, reproduced): Rank Math's Redirections read the address without its language, so
	 * the rule «about-us → /it/about-us/» also matched /it/about-us/ and sent it to itself for ever. Rank Math calls
	 * this just before it redirects: the redirect that follows is checked once.
	 *
	 * @param mixed $keep Whether Rank Math adds the query string (returned as it is).
	 * @return mixed
	 */
	public function watch_rank_math( $keep ) {
		add_filter( 'wp_redirect', array( $this, 'stop_redirect_to_itself' ), 1 );
		return $keep;
	}

	/**
	 * No redirect to the very address being served (false: wp_redirect() does nothing and the page is shown).
	 *
	 * @param mixed $location Target of the redirect.
	 * @return mixed
	 */
	public function stop_redirect_to_itself( $location ) {
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect_to_itself' ), 1 );
		$lang = $this->request_language();
		if ( ! is_string( $location ) || '' === $lang || $this->is_default( $lang ) ) {
			return $location;
		}
		$there = wp_parse_url( $location );
		if ( ! is_array( $there ) ) {
			return $location;
		}
		$here = (string) wp_parse_url( 'https://host.invalid/' . ltrim( $this->original_uri, '/' ), PHP_URL_PATH );
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
		$to   = strtolower( (string) ( $there['host'] ?? '' ) . ( isset( $there['port'] ) ? ':' . $there['port'] : '' ) );
		if ( ( '' !== $to && $to !== $host ) || ( isset( $there['scheme'] ) && is_ssl() !== ( 'https' === strtolower( $there['scheme'] ) ) ) ) {
			return $location; // Another address: another host, or http to https.
		}
		return rawurldecode( untrailingslashit( (string) ( $there['path'] ?? '/' ) ) ) === rawurldecode( untrailingslashit( $here ) ) ? false : $location;
	}

	/**
	 * The .htaccess rules, built again with the home address of the site when this request is in another language.
	 *
	 * @param mixed $rules Rules built by WP_Rewrite::mod_rewrite_rules().
	 * @return mixed
	 */
	public function rewrite_rules_without_language( $rules ) {
		static $inside = false;
		global $wp_rewrite;
		if ( $inside || ! is_string( $rules ) || ! ( $wp_rewrite instanceof \WP_Rewrite ) ) {
			return $rules;
		}
		if ( untrailingslashit( home_url() ) === untrailingslashit( (string) get_option( 'home' ) ) ) {
			return $rules;
		}
		$inside = true;
		$had    = remove_filter( 'home_url', array( $this, 'filter_home_url' ), 10 );
		$clean  = $wp_rewrite->mod_rewrite_rules();
		if ( $had ) {
			add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
		}
		$inside = false;
		return is_string( $clean ) && '' !== $clean ? $clean : $rules;
	}

	public function current_language(): string {
		return '' !== $this->current ? $this->current : $this->default_language();
	}

	/**
	 * 24/12/2026 (ALTERNATE_WP_CRON, reproduced): there WordPress runs the scheduled jobs inside a visitor's page. On
	 * /de/ they worked in German: product feeds, e-mails and sitemaps written with /de/ addresses and German words. They are
	 * the site's jobs: as soon as they start, the request goes back to the site's language.
	 *
	 * @param array|null $jobs Left as it is.
	 * @return array|null
	 */
	public function leave_for_cron( $jobs ) {
		if ( wp_doing_cron() && ! $this->is_default( $this->current_language() ) ) {
			$visited       = $this->current;
			$this->current = $this->default_language();
			$locale        = determine_locale();
			$this->current = $visited; // switch_to_locale() does nothing when the locale already looks like the right one.
			switch_to_locale( $locale );
			$this->current = $this->default_language();
		}
		return $jobs;
	}

	/**
	 * Whether a code is the default language.
	 */
	public function is_default( string $code ): bool {
		return strtolower( $code ) === $this->default_language();
	}

	/**
	 * Current request path with the language prefix removed (relative to base).
	 * Used to key a page across languages (/it/about and /about share it).
	 */
	public function current_clean_path(): string {
		return $this->clean_path;
	}

	/**
	 * The address the current page's sentences are filed under: the canonical path of a
	 * single post or page, the clean path otherwise (the same key Engine collects with).
	 */
	public function current_page_key(): string {
		$qid = ( function_exists( 'is_singular' ) && is_singular() ) ? (int) get_queried_object_id() : 0;
		return $qid > 0 ? $this->canonical_path( $qid ) : $this->current_clean_path();
	}

	/**
	 * Canonical (default-language, real-slug) path of a post, base-relative.
	 * Used so a page is keyed the same however it was reached (/it/chi-siamo/
	 * and /it/about-us/ both map to /about-us/).
	 */
	public function canonical_path( int $post_id ): string {
		remove_filter( 'home_url', array( $this, 'filter_home_url' ), 10 );
		remove_filter( 'page_link', array( $this, 'filter_page_link' ), 20 );
		remove_filter( 'post_link', array( $this, 'filter_post_link' ), 20 );
		// 15/11/2026 (ticket #33, WooCommerce + Rank Math): products and the other post types kept their translated slug
		// here (/produkt/annual-license/ instead of /produkt/jahreslizenz/), so on a translated product the visual editor's
		// SEO panel looked under the wrong address and said «Not detected on this page yet». Pages and posts were fine.
		$cpt = false !== has_filter( 'post_type_link', array( $this, 'filter_post_link' ) );
		if ( $cpt ) {
			remove_filter( 'post_type_link', array( $this, 'filter_post_link' ), 20 );
		}

		$permalink = (string) get_permalink( $post_id );

		add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
		add_filter( 'page_link', array( $this, 'filter_page_link' ), 20, 2 );
		add_filter( 'post_link', array( $this, 'filter_post_link' ), 20, 2 );
		if ( $cpt ) {
			add_filter( 'post_type_link', array( $this, 'filter_post_link' ), 20, 2 );
		}

		$path = wp_parse_url( $permalink, PHP_URL_PATH );
		$path = is_string( $path ) ? $path : '/';

		$base = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$base = is_string( $base ) ? rtrim( $base, '/' ) : '';
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return '/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Where a language lives: «https://site.com» for the source language, «https://site.com/de» for
	 * the others — or, when an add-on maps a language to a domain of its own (8/10/2026, a user asked
	 * for mywebsite.de and mywebsite.fr), «https://mywebsite.de». No trailing slash.
	 *
	 * @param string $lang Language code.
	 */
	public function language_base( string $lang ): string {
		$lang = strtolower( $lang );
		$home = rtrim( (string) get_option( 'home' ), '/' );
		if ( $this->is_default( $lang ) ) {
			return $home;
		}
		$base = $home . '/' . $lang;
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * The base address of a secondary language (no trailing slash).
			 *
			 * @param string $base Default: home + '/' + code.
			 * @param string $lang Language code.
			 * @param string $home The site's home address.
			 */
			$f = (string) apply_filters( 'trrocket_language_base', $base, $lang, $home );
			if ( '' !== $f && preg_match( '#^https?://#i', $f ) ) {
				$base = rtrim( $f, '/' );
			}
		}
		return $base;
	}

	/**
	 * Whether a secondary language lives on a domain of its own (no /xx/ prefix there).
	 *
	 * @param string $lang Language code.
	 */
	public function has_own_domain( string $lang ): bool {
		return ! $this->is_default( $lang ) && $this->language_base( $lang ) !== rtrim( (string) get_option( 'home' ), '/' ) . '/' . strtolower( $lang );
	}

	/**
	 * The secondary language a host belongs to ('' when it is the site's own host).
	 *
	 * @param string $host Host name, without port.
	 */
	public function language_of_host( string $host ): string {
		$host = strtolower( trim( $host ) );
		if ( '' === $host || ! function_exists( 'apply_filters' ) ) {
			return '';
		}
		/**
		 * The language served on a host other than the site's own (a domain per language).
		 *
		 * @param string $lang '' by default.
		 * @param string $host Host of the request or of a URL.
		 */
		$lang = strtolower( (string) apply_filters( 'trrocket_language_from_host', '', $host ) );
		return ( '' !== $lang && in_array( $lang, $this->secondary_languages(), true ) ) ? $lang : '';
	}

	/**
	 * Build the URL of the current page in a given language.
	 */
	public function url_for_language( string $lang, bool $with_query = true ): string {
		$lang   = strtolower( $lang );
		if ( Coexistence::on() ) {
			// Side by side, a language is a preview of the same address.
			$url = rtrim( (string) get_option( 'home' ), '/' ) . ( '' === $this->clean_path ? '/' : $this->clean_path );
			if ( $with_query && '' !== $this->query ) {
				$url .= '?' . $this->query;
			}
			$url = remove_query_arg( Coexistence::PARAM, $url );
			return $this->is_default( $lang ) ? $url : add_query_arg( Coexistence::PARAM, $lang, $url );
		}
		$base   = $this->language_base( $lang ); // home, home/xx, or the language's own domain
		$prefix = '';
		$path   = '' === $this->clean_path ? '/' : $this->clean_path;
		// 25/10/2026 (translaterocket.com logs: AhrefsBot walking /id/οδηγοί/…, /pl/інструкції/… — 404s in 23 languages): on a
		// page that does not exist, «the same address in another language» does not exist either. The switcher of a 404
		// leads to each language's home, so neither people nor crawlers walk from one 404 to the next.
		if ( function_exists( 'is_404' ) && did_action( 'wp' ) && is_404() ) {
			return $base . '/';
		}
		// 12/11/2026 (Search Console of translaterocket.com: 2,677 pages «Not found», /it/特長/, /cs/ダウンロード/): browsers and
		// Google ask for /ja/%E7%89%B9%E9%95%B7/, the slug is saved as WordPress writes it, %e7%89%b9%e9%95%b7. The swaps below
		// found nothing, so hreflang and the switcher sent every language to the Japanese address. Same case as the slugs.
		if ( false !== strpos( $path, '%' ) ) {
			$path = (string) preg_replace_callback(
				'/%[0-9A-F]{2}/i',
				function ( $m ) {
					return strtolower( $m[0] );
				},
				$path
			);
		}
		// On a page reached through a translated slug (/it/albergo-aurora/) the request path
		// carries THAT language's slug: every other language needs its own, or hreflang and the
		// switcher point at addresses that don't exist (/albergo-aurora/, /es/albergo-aurora/).
		$path = $this->maybe_translate_post_path( $path, $lang );
		// On a term archive, use that language's translated term slug so the switcher,
		// hreflang and canonical all agree on the same URL.
		$path = $this->maybe_translate_term_path( $path, $lang );
		// The fixed first word (/category/, /product/) in that language's word (1.8.37).
		$path = UrlBases::to_translated( $path, $lang );

		$url = $base . $prefix . $path;
		// hreflang must name the canonical address of each version: a query string from
		// this request (?utm_source=…) does not belong there. The switcher keeps it.
		if ( $with_query && '' !== $this->query ) {
			$url .= '?' . $this->query;
		}
		return $url;
	}

	/**
	 * Homepage URL for a language (built directly, bypassing the home_url filter).
	 */
	public function home_for_language( string $lang ): string {
		return $this->language_base( $lang ) . '/';
	}

	/**
	 * Side by side: the language comes only from ?trr-preview=xx, for an
	 * administrator. REQUEST_URI is left exactly as it is — the other plugin routes
	 * the request.
	 */
	private function detect_preview(): void {
		$this->current = $this->default_language();

		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$request_path = is_string( $request_path ) ? $request_path : '/';
		$query        = wp_parse_url( $request_uri, PHP_URL_QUERY );
		$this->query  = is_string( $query ) ? $query : '';

		$base_path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$base_path = is_string( $base_path ) ? rtrim( $base_path, '/' ) : '';
		$relative  = $request_path;
		if ( '' !== $base_path && 0 === strpos( $request_path, $base_path ) ) {
			$relative = substr( $request_path, strlen( $base_path ) );
		}
		$this->clean_path = '/' . ltrim( (string) $relative, '/' );

		$lang = Coexistence::preview_language();
		if ( '' !== $lang ) {
			$this->current = $lang;
		}
	}

	/**
	 * Detect the language prefix on the front end and strip it from REQUEST_URI.
	 */
	private function detect_and_strip(): void {
		// Front-end AJAX (WooCommerce cart fragments, wc-ajax, etc.) carries no
		// language prefix in its own URL — take the language from the page that
		// triggered it (the referer), so the locale/translations still apply.
		if ( self::is_frontend_ajax() ) {
			$this->current    = $this->referer_language();
			$this->clean_path = '/';
			return;
		}
		if ( is_admin() ) {
			$this->current = $this->default_language();
			return;
		}

		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		$this->original_uri = (string) $request_uri;
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$request_path = is_string( $request_path ) ? $request_path : '/';

		$query       = wp_parse_url( $request_uri, PHP_URL_QUERY );
		$this->query = is_string( $query ) ? $query : '';

		// Path WordPress is installed under (e.g. '' for root, '/blog' for a sub-dir).
		$base_path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$base_path = is_string( $base_path ) ? rtrim( $base_path, '/' ) : '';

		// Path relative to the WordPress base.
		$relative = $request_path;
		if ( '' !== $base_path && 0 === strpos( $request_path, $base_path ) ) {
			$relative = substr( $request_path, strlen( $base_path ) );
		}
		$relative = '/' . ltrim( (string) $relative, '/' );

		// 1.8.92 «Translate without changing addresses»: the script asked this very address in a language
		// (?trr-view=xx). The page is translated as on /xx/, the address is read as it is.
		$view = \TranslateRocket\Frontend\InPlace::view_language();
		if ( '' !== $view ) {
			$this->current      = $view;
			$this->in_place     = true;
			$this->visited_path = $relative;
			$this->clean_path   = $relative;
			return;
		}

		// A language on a domain of its own (mywebsite.de): the whole address is that language,
		// with no prefix to strip.
		$host      = (string) wp_parse_url( 'http://' . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ), PHP_URL_HOST );
		$host_lang = $this->language_of_host( $host );
		if ( '' !== $host_lang ) {
			$this->current      = $host_lang;
			$this->visited_path = $relative;
			$this->clean_path   = UrlBases::to_original( $relative, $host_lang, $this->base_how );
			if ( $this->clean_path !== $relative ) {
				$_SERVER['REQUEST_URI'] = $base_path . $this->clean_path . ( $this->query ? '?' . $this->query : '' );
			}
			return;
		}

		// First path segment as a secondary language code?
		$secondary = $this->secondary_languages();
		if ( ! empty( $secondary ) && preg_match( '#^/([a-z]{2}(?:-[a-z]{2})?)(/|$)#i', $relative, $m ) ) {
			$candidate = strtolower( $m[1] );
			if ( in_array( $candidate, $secondary, true ) ) {
				$this->current = $candidate;

				$stripped         = substr( $relative, strlen( '/' . $candidate ) );
				$stripped           = '' === $stripped ? '/' : $stripped;
				$this->visited_path = $stripped;
				// /it/prodotto/borsa/ is read by WordPress as /product/borsa/ (1.8.37, translated URL bases).
				$stripped         = UrlBases::to_original( $stripped, $candidate, $this->base_how );
				$this->clean_path = $stripped;

				$_SERVER['REQUEST_URI'] = $base_path . $stripped . ( $this->query ? '?' . $this->query : '' );
				return;
			}
		}

		$this->current    = $this->default_language();
		$this->clean_path = $relative;
	}

	/**
	 * Is this a front-end-originated AJAX request (e.g. a WooCommerce cart
	 * fragment), as opposed to a genuine wp-admin AJAX call? Such requests have no
	 * language prefix in their URL, so we read the language from the referer — but
	 * only when the referer is a front-end page, never for wp-admin AJAX.
	 */
	public static function is_frontend_ajax(): bool {
		$is_ajax = ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
			|| ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			|| isset( $_GET['wc-ajax'] ) // phpcs:ignore WordPress.Security.NonceVerification
			|| self::is_ajax_endpoint();
		if ( ! $is_ajax ) {
			return false;
		}
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $ref ) {
			return false;
		}
		$path = (string) wp_parse_url( $ref, PHP_URL_PATH );
		return false === strpos( $path, '/wp-admin/' );
	}

	/**
	 * Plugins that answer their front-end AJAX on an address of their own, not admin-ajax.php.
	 * They define DOING_AJAX only at template_redirect, long after the language of the request
	 * was settled: WP Job Manager's job list (/jm-ajax/get_listings/) came back in English on
	 * every /it/ page, content and plugin words alike (4/10/2026). Query argument or path segment.
	 */
	const AJAX_ENDPOINTS = array( 'jm-ajax', 'lp-ajax-handle', 'bbp-ajax' );

	/**
	 * Whether the request goes to one of AJAX_ENDPOINTS (filter: trrocket_ajax_endpoints).
	 */
	public static function is_ajax_endpoint(): bool {
		$names = function_exists( 'apply_filters' ) ? (array) apply_filters( 'trrocket_ajax_endpoints', self::AJAX_ENDPOINTS ) : self::AJAX_ENDPOINTS;
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		foreach ( $names as $name ) {
			$name = (string) $name;
			if ( '' === $name ) {
				continue;
			}
			if ( isset( $_GET[ $name ] ) || preg_match( '#/' . preg_quote( $name, '#' ) . '(/|$)#', $path ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				return true;
			}
		}
		return false;
	}

	/**
	 * Best guess of the visitor's language for the current request: the URL prefix
	 * if present, otherwise the referer (covers AJAX and Store-API/REST checkout,
	 * whose own URL carries no prefix). Used to tag orders with their language.
	 */
	public function request_language(): string {
		$lang = $this->current_language();
		if ( $this->is_default( $lang ) ) {
			$ref = $this->referer_language();
			if ( ! $this->is_default( $ref ) ) {
				$lang = $ref;
			}
		}
		return $lang;
	}

	/**
	 * The secondary language of the referring page, or the default language.
	 */
	private function referer_language(): string {
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return $this->language_of_url( $ref );
	}

	/**
	 * The secondary language a front-end URL belongs to (its /xx/ prefix), or the
	 * default language. Used where a request carries the address of the page it
	 * came from — a referer, or a form's "current page" field.
	 *
	 * @param string $url Absolute or root-relative URL.
	 */
	public function language_of_url( string $url ): string {
		if ( '' === $url ) {
			return $this->default_language();
		}
		$host_lang = $this->language_of_host( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' !== $host_lang ) {
			return $host_lang;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		$base_path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$base_path = is_string( $base_path ) ? rtrim( $base_path, '/' ) : '';

		$relative = $path;
		if ( '' !== $base_path && 0 === strpos( $path, $base_path ) ) {
			$relative = substr( $path, strlen( $base_path ) );
		}
		$relative = '/' . ltrim( (string) $relative, '/' );

		$secondary = $this->secondary_languages();
		if ( ! empty( $secondary ) && preg_match( '#^/([a-z]{2}(?:-[a-z]{2})?)(/|$)#i', $relative, $m ) ) {
			$candidate = strtolower( $m[1] );
			if ( in_array( $candidate, $secondary, true ) ) {
				return $candidate;
			}
		}
		return $this->default_language();
	}

	/**
	 * Add the language prefix to internal links generated via home_url().
	 *
	 * @param string $url  The complete home URL.
	 * @param string $path Path relative to the home URL.
	 * @return string
	 */
	public function filter_home_url( $url, $path ) {
		// Never touch admin, AJAX or REST URLs.
		if ( $this->finding_login || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $url;
		}

		$lang = $this->current_language();
		if ( $this->is_default( $lang ) ) {
			return $url;
		}

		// 13/12/2026 (TranslatePress 3.4.2 changelog; reproduced with Formidable Forms 7.2): Formidable signs every request
		// to its payments server (Stripe, PayPal, Square) with home_url(). On /it/ that was «example.com/it/», not the site
		// the account was connected with, so the server refused it and the payment field did not appear on translated
		// pages. Formidable removes WPML's language by itself; for that one call the site goes without the language.
		if ( ( null === $path || '' === $path || '/' === $path ) && class_exists( 'FrmAppHelper', false ) && self::from_formidable_connect() ) {
			return $url;
		}

		$base = get_option( 'home' );
		if ( ! is_string( $base ) || 0 !== strpos( $url, $base ) ) {
			return $url;
		}

		$rest = substr( $url, strlen( $base ) ); // e.g. '/about/' or ''.
		$rest = '/' . ltrim( (string) $rest, '/' );

		// 27/10/2026 (Brizy: every photo of a translated page at /it//wp-content/… — a 404; the same in Beaver Builder
		// add-ons, WP Fastest Cache's minified CSS, Everest Forms, ShortPixel, which build file addresses with
		// home_url()): a file is the same file in every language. TranslatePress (url_is_file) and Polylang do the same.
		if ( preg_match( '#^/+(wp-content|wp-includes|wp-admin)(/|$)#i', $rest ) ) {
			return $url;
		}
		// The login screen another plugin moved to its own address is one for every language (ticket 61).
		if ( '/' !== $rest && $this->is_login_path( $rest ) ) {
			return $url;
		}

		if ( $this->has_own_domain( $lang ) ) {
			return $this->language_base( $lang ) . UrlBases::to_translated( $rest, $lang );
		}

		// Re-entrancy guard: canonical/oEmbed/feed builders often pass an
		// already-localized URL through home_url() again. If the path already
		// carries our language prefix, adding it twice would yield /it/it/.
		if ( '/' . $lang === $rest || 0 === strpos( $rest, '/' . $lang . '/' ) ) {
			return $url;
		}

		// /product/borsa/ → /it/prodotto/borsa/ (1.8.37, translated URL bases; nothing when the setting is off).
		return rtrim( $base, '/' ) . '/' . $lang . UrlBases::to_translated( $rest, $lang );
	}

	/**
	 * Whether home_url() is being called while Formidable builds the signature for its payments server
	 * (FrmStrpLiteConnectHelper, FrmPayPalLiteConnectHelper, FrmSquareLiteConnectHelper::build_headers_for_post).
	 */
	private static function from_formidable_connect(): bool {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 ) as $f ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			if ( isset( $f['function'], $f['class'] ) && 'build_headers_for_post' === $f['function'] && 0 === strpos( (string) $f['class'], 'Frm' ) && 'ConnectHelper' === substr( (string) $f['class'], -13 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Output hreflang alternate links in <head> for SEO.
	 */
	/**
	 * On a translated address: WordPress' short link, oEmbed discovery links and REST link are not announced
	 * (in the page and in the HTTP headers). See boot().
	 */
	public function no_technical_links(): void {
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	}

	/**
	 * Whether the page being served is kept in its original language by «Pages (URL paths)».
	 */
	private function untranslated_path(): bool {
		return NoTranslate::path_excluded( $this->current_clean_path() );
	}

	/**
	 * A page kept in its original language, opened under a language prefix: its canonical address is the original one.
	 *
	 * @param string $canonical The canonical URL WordPress worked out.
	 * @return string
	 */
	public function canonical_of_untranslated_path( $canonical ) {
		if ( $this->is_default( $this->current_language() ) || ! $this->untranslated_path() ) {
			return $canonical;
		}
		$original = (string) $this->url_for_language( $this->default_language(), false );
		return '' !== $original ? $original : $canonical;
	}

	public function hreflang_tags(): void {
		// While translations are in admin-only preview, don't advertise the
		// language URLs to crawlers — they redirect to the default language.
		if ( \TranslateRocket\Frontend\Preview::hidden() ) {
			return;
		}
		// 1.8.57: a page kept in its original language by «Pages (URL paths)» has no versions in other languages.
		// Announcing them told search engines that the same French text was also the Spanish page.
		if ( $this->untranslated_path() ) {
			return;
		}
		// A page that doesn't exist has no versions in other languages: alternates on a 404
		// point search engines at more 404s.
		if ( function_exists( 'is_404' ) && is_404() ) {
			return;
		}
		// Solo le lingue pubblicate: una lingua ancora in lavorazione non va
		// annunciata ai motori di ricerca, se no la indicizzano mezza tradotta.
		$langs = $this->public_languages();
		if ( count( $langs ) < 2 ) {
			return;
		}

		$post_id = ( function_exists( 'is_singular' ) && is_singular() ) ? (int) get_queried_object_id() : 0;

		$out = '';
		foreach ( $langs as $code ) {
			// Don't advertise a language where this page is not a real translation
			// (excluded, redirected or 404) — that would be a broken hreflang.
			if ( $post_id > 0 && ! $this->is_default( $code ) && Exclusions::is_excluded( $post_id, $code ) ) {
				continue;
			}
			$out .= sprintf(
				'<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
				esc_attr( self::hreflang_code( $code ) ),
				esc_url( $this->url_for_language( $code, false ) )
			);
		}
		$out .= sprintf(
			'<link rel="alternate" hreflang="x-default" href="%s" />' . "\n",
			esc_url( $this->url_for_language( $this->default_language(), false ) )
		);

		echo wp_kses( $out , \TranslateRocket\Kses::head_rules() );
	}

	/**
	 * Format a language code as a valid hreflang value: lowercase language with an
	 * uppercase region (e.g. "pt-br" -> "pt-BR", "zh-tw" -> "zh-TW", "it" -> "it").
	 */
	private static function hreflang_code( string $code ): string {
		$code = strtolower( $code );
		if ( false === strpos( $code, '-' ) ) {
			return $code;
		}
		list( $lang, $region ) = explode( '-', $code, 2 );
		return $lang . '-' . strtoupper( $region );
	}

	/**
	 * Open Graph locale tags (og:locale + og:locale:alternate) for social sharing,
	 * unless a major SEO plugin already outputs them.
	 */
	public function og_locale_tags(): void {
		if ( \TranslateRocket\Frontend\Preview::hidden() ) {
			return;
		}
		$langs = $this->public_languages();
		if ( count( $langs ) < 2 ) {
			return;
		}
		$current = $this->current_language();
		$out     = '';
		// og:locale is output by SEO plugins (correctly, thanks to our per-request
		// locale); only add it ourselves when none is present.
		if ( ! self::seo_plugin_active() ) {
			$out .= '<meta property="og:locale" content="' . esc_attr( Languages::locale( $current ) ) . '" />' . "\n";
		}
		// og:locale:alternate (the multilingual part) is rarely output by SEO
		// plugins, so we always add one per other language.
		foreach ( $langs as $code ) {
			if ( $code === $current ) {
				continue;
			}
			$out .= '<meta property="og:locale:alternate" content="' . esc_attr( Languages::locale( $code ) ) . '" />' . "\n";
		}
		echo wp_kses( $out , \TranslateRocket\Kses::head_rules() );
	}

	/**
	 * Whether a major SEO plugin is active, so we don't duplicate its OG tags.
	 */
	private static function seo_plugin_active(): bool {
		// 21/10/2026: The SEO Framework printed its og:locale and we added a second one (banco, collaudo-seo). The page
		// engine now also drops repeated og:locale tags on translated pages, for SEO plugins not listed here.
		return defined( 'WPSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' ) || class_exists( 'RankMath' ) || class_exists( 'RankMath\Helper' )
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' );
	}

	/**
	 * Swap a page's real slug for its translated one in permalinks.
	 *
	 * @param string $link    Permalink.
	 * @param int    $post_id Post id.
	 */
	public function filter_page_link( $link, $post_id ) {
		return $this->swap_slug( (string) $link, (int) $post_id );
	}

	/**
	 * Swap a post's real slug for its translated one in permalinks.
	 *
	 * @param string       $permalink Permalink.
	 * @param \WP_Post|int  $post      Post or id.
	 */
	public function filter_post_link( $permalink, $post ) {
		$id = is_object( $post ) ? (int) $post->ID : (int) $post;
		return $this->swap_slug( (string) $permalink, $id );
	}

	/**
	 * Replace the post's real slug segment with the translated slug in a URL.
	 */
	private function swap_slug( string $url, int $post_id ): string {
		if ( $post_id <= 0 || $this->is_default( $this->current_language() ) ) {
			return $url;
		}
		return $this->swap_hierarchy( $url, $post_id, $this->current_language() );
	}

	/**
	 * 24/10/2026 (1.8.21, page addresses from translated titles): the post's own segment AND those of its parent pages,
	 * each with its translated slug when it has one — /it/chi-siamo/conosci-la-squadra/, not /it/about-us/conosci-la-squadra/.
	 * Only published posts, and only a slug different from the post's own.
	 *
	 * @param string $url     URL or path (no query).
	 * @param int    $post_id Post.
	 * @param string $lang    Language.
	 */
	public function swap_hierarchy( string $url, int $post_id, string $lang ): string { // public: the sitemap (1.8.21)
		$chain = array( $post_id );
		if ( is_post_type_hierarchical( (string) get_post_type( $post_id ) ) ) {
			$chain = array_merge( $chain, array_map( 'intval', get_post_ancestors( $post_id ) ) );
		}
		$slash = '/' === substr( $url, -1 );
		$work  = $slash ? $url : $url . '/';
		foreach ( $chain as $pid ) {
			$post = get_post( $pid );
			$tr   = sanitize_title( Slugs::active( $pid, $lang ) );
			if ( ! $post || 'publish' !== $post->post_status || '' === (string) $post->post_name || '' === $tr || $tr === $post->post_name ) {
				continue;
			}
			$needle = '/' . $post->post_name . '/';
			$pos    = strrpos( $work, $needle );
			if ( false !== $pos ) {
				$work = substr( $work, 0, $pos ) . '/' . $tr . '/' . substr( $work, $pos + strlen( $needle ) );
			}
		}
		return $slash ? $work : substr( $work, 0, -1 );
	}

	/**
	 * Swap a taxonomy term's slug for its translated one in archive links (the home_url
	 * filter has already added the /xx/ prefix). Auto-derived from the term's translated
	 * name; falls back to the source slug when there's no name translation.
	 *
	 * @param string $url      Term archive URL.
	 * @param object $term     Term object.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function filter_term_link( $url, $term, $taxonomy ) {
		if ( $this->is_default( $this->current_language() ) || ! is_object( $term ) || empty( $term->slug ) || ! TermSlugs::enabled( (string) $taxonomy, $this->current_language() ) ) {
			return $url;
		}
		if ( $term instanceof \WP_Term ) {
			// 1.8.38: the parents too (/it/k/laboratorio-nerd/stampanti-3d/, not /it/k/102/stampanti-3d/).
			$out  = $this->swap_term_chain( (string) $url, $term, $this->current_language() );
			$base = (string) wp_parse_url( $this->language_base( $this->current_language() ), PHP_URL_PATH );
			$p    = (string) wp_parse_url( $out, PHP_URL_PATH );
			if ( '' !== $base && 0 === strpos( $p, $base . '/' ) ) {
				$p = (string) substr( $p, strlen( $base ) );
			}
			$this->term_out[ $p ] = true;
			return $out;
		}
		$tslug = TermSlugs::ensure( (int) $term->term_id, (string) $term->name, $this->current_language() );
		if ( '' === $tslug || $tslug === $term->slug ) {
			return $url;
		}
		return $this->replace_last_segment( (string) $url, (string) $term->slug, $tslug );
	}

	/**
	 * The slug a term has in the addresses of a language: its own for the main language (or when the taxonomy's
	 * addresses are not translated), the translated one otherwise. Kept per request.
	 *
	 * @param \WP_Term $term Term.
	 * @param string   $lang Language.
	 */
	private function term_target( \WP_Term $term, string $lang ): string {
		$k = (int) $term->term_id . '|' . $lang;
		if ( ! isset( $this->term_targets[ $k ] ) ) {
			$slug = (string) $term->slug;
			if ( ! $this->is_default( $lang ) && TermSlugs::enabled( (string) $term->taxonomy, $lang ) ) {
				$t = TermSlugs::ensure( (int) $term->term_id, (string) $term->name, $lang );
				if ( '' !== $t ) {
					$slug = $t;
				}
			}
			$this->term_targets[ $k ] = $slug;
		}
		return $this->term_targets[ $k ];
	}

	/**
	 * A slug as it is compared inside an address: decoded, lower case.
	 *
	 * @param string $slug Slug or path segment.
	 */
	public static function fold( string $slug ): string { // public: NotFound (1.8.59)
		$slug = rawurldecode( $slug );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $slug, 'UTF-8' ) : strtolower( $slug );
	}

	/**
	 * A term archive's address (URL or path, query allowed) with the slug of the term AND of each parent term set
	 * for a language. 10/11/2026 (piflarnakupuje.top, «stil not all the url are translated»): a shop whose product
	 * categories have numeric slugs, one inside the other, got /en/k/1022/3d-printers/ — only the last word was
	 * translated. Each segment is recognised whichever form it has now (the term's own slug, or its translated slug
	 * in the language of the request or in the target one), going up from the term to its parents; /page/2/ at the
	 * end is left alone. A segment that is none of them stops the walk and the rest stays as written.
	 *
	 * @param string   $path Address.
	 * @param \WP_Term $term The archive's term.
	 * @param string   $lang Target language.
	 */
	private function swap_term_chain( string $path, \WP_Term $term, string $lang ): string {
		$tax   = (string) $term->taxonomy;
		$chain = array( $term );
		if ( is_taxonomy_hierarchical( $tax ) ) {
			foreach ( get_ancestors( (int) $term->term_id, $tax, 'taxonomy' ) as $aid ) {
				$a = get_term( (int) $aid, $tax );
				if ( $a instanceof \WP_Term ) {
					$chain[] = $a;
				}
			}
		}
		$cut  = strcspn( $path, '?#' );
		$tail = (string) substr( $path, $cut );
		$segs = explode( '/', (string) substr( $path, 0, $cut ) );
		$i    = count( $segs ) - 1;
		while ( $i > 0 && '' === $segs[ $i ] ) {
			$i--;
		}
		global $wp_rewrite;
		$pag = ( is_object( $wp_rewrite ) && '' !== (string) $wp_rewrite->pagination_base ) ? (string) $wp_rewrite->pagination_base : 'page';
		if ( $i > 1 && ctype_digit( $segs[ $i ] ) && $segs[ $i - 1 ] === $pag ) {
			$i -= 2;
		}
		$cur = $this->current_language();
		foreach ( $chain as $n => $t ) {
			$target = $this->term_target( $t, $lang );
			$known  = array( self::fold( (string) $t->slug ), self::fold( $target ) );
			foreach ( array_unique( array( $cur, $lang ) ) as $l ) {
				$x = $this->is_default( $l ) ? '' : TermSlugs::get( (int) $t->term_id, $l );
				if ( '' !== $x ) {
					$known[] = self::fold( $x );
				}
			}
			if ( 0 === $n ) {
				// the term itself: the last segment that is one of its slugs
				while ( $i > 0 && ! in_array( self::fold( $segs[ $i ] ), $known, true ) ) {
					$i--;
				}
				if ( $i <= 0 ) {
					return $path;
				}
			} elseif ( $i <= 0 || ! in_array( self::fold( $segs[ $i ] ), $known, true ) ) {
				break;
			}
			$segs[ $i ] = $target;
			$i--;
		}
		return implode( '/', $segs ) . $tail;
	}

	/**
	 * The term whose archive a path of this site is (no language prefix, no query), or null. Only for taxonomies
	 * whose addresses start with a fixed word (/category/, /k/): without one a path cannot be told from a page.
	 *
	 * @param string $solo Path.
	 * @param string $lang Language whose translated slugs may be in the path.
	 */
	private function term_of_path( string $solo, string $lang ): ?\WP_Term {
		global $wp_rewrite;
		if ( null === $this->term_bases ) {
			$this->term_bases = array();
			if ( is_object( $wp_rewrite ) && $wp_rewrite->using_permalinks() ) {
				foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tx ) {
					$st = 'post_format' === $tx->name ? '' : (string) $wp_rewrite->get_extra_permastruct( $tx->name );
					$at = '' !== $st ? strpos( $st, '%' . $tx->name . '%' ) : false;
					if ( false === $at ) {
						continue;
					}
					$base = '/' . trim( (string) substr( $st, 0, $at ), '/' ) . '/';
					if ( '//' !== $base && ! isset( $this->term_bases[ $base ] ) ) {
						$this->term_bases[ $base ] = (string) $tx->name;
					}
				}
			}
		}
		foreach ( $this->term_bases as $base => $tax ) {
			if ( 0 !== strpos( $solo, $base ) ) {
				continue;
			}
			$rest = trim( (string) substr( $solo, strlen( $base ) ), '/' );
			$pag  = ( is_object( $wp_rewrite ) && '' !== (string) $wp_rewrite->pagination_base ) ? (string) $wp_rewrite->pagination_base : 'page';
			$rest = (string) preg_replace( '#(^|/)' . preg_quote( $pag, '#' ) . '/\d+$#', '', $rest );
			if ( '' === $rest ) {
				return null;
			}
			$cut  = strrpos( $rest, '/' );
			$last = false !== $cut ? (string) substr( $rest, $cut + 1 ) : $rest;
			// As the request is read (resolve_request): a translated slug first, then the term's own.
			$real = TermSlugs::resolve( $last, $lang, $tax );
			$t    = get_term_by( 'slug', '' !== $real ? $real : $last, $tax );
			return $t instanceof \WP_Term ? $t : null;
		}
		return null;
	}

	/**
	 * On a single post or page, rebuild the post's own slug for the target language: the
	 * translated slug for a secondary language that has one, the real slug otherwise. The
	 * request path can hold either the real slug or the current language's translated one,
	 * so whichever is there is replaced — parents and /page/2/ stay as they are.
	 */
	private function maybe_translate_post_path( string $path, string $lang ): string {
		if ( ! function_exists( 'is_singular' ) || ! is_singular() ) {
			return $path;
		}
		$post_id = (int) get_queried_object_id();
		// An independent copy is served in place of its source: the slugs belong to the source.
		if ( $post_id > 0 && Copies::is_copy( $post_id ) ) {
			$post_id = Copies::source_of( $post_id );
		}
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! ( $post instanceof \WP_Post ) || '' === (string) $post->post_name ) {
			return $path;
		}
		// 26/10/2026 (SEO audit of translaterocket.com: /de/nachrichten/x/ announced /ja/nachrichten/x/ — a 404 — and
		// /nachrichten/x/ for English): only the post's own slug was swapped, the PARENT pages' slugs stayed in the
		// language of the request. Now the path goes back to the original slugs of the whole chain, then each one is
		// translated for the target language — the same way the sitemap builds its alternates (swap_hierarchy).
		if ( is_post_type_hierarchical( (string) $post->post_type ) && get_post_ancestors( $post_id ) ) {
			$work = '/' === substr( $path, -1 ) ? $path : $path . '/';
			if ( ! $this->is_default( $this->current_language() ) ) {
				foreach ( array_merge( array( $post_id ), array_map( 'intval', get_post_ancestors( $post_id ) ) ) as $pid ) {
					$p   = get_post( $pid );
					$cur = sanitize_title( Slugs::get( $pid, $this->current_language() ) );
					if ( ! $p || '' === $cur || '' === (string) $p->post_name || $cur === $p->post_name ) {
						continue;
					}
					$pos = strrpos( $work, '/' . $cur . '/' );
					if ( false !== $pos ) {
						$work = substr( $work, 0, $pos ) . '/' . $p->post_name . '/' . substr( $work, $pos + strlen( $cur ) + 2 );
					}
				}
			}
			if ( ! $this->is_default( $lang ) ) {
				$work = $this->swap_hierarchy( $work, $post_id, $lang );
			}
			return '/' === substr( $path, -1 ) ? $work : substr( $work, 0, -1 );
		}
		$real   = (string) $post->post_name;
		$target = $real;
		if ( ! $this->is_default( $lang ) ) {
			$t = Slugs::active( $post_id, $lang );
			if ( '' !== $t ) {
				$target = $t;
			}
		}
		$from = array();
		if ( ! $this->is_default( $this->current_language() ) ) {
			$from[] = Slugs::get( $post_id, $this->current_language() );
		}
		$from[] = $real;
		foreach ( array_unique( array_filter( $from, 'strlen' ) ) as $slug ) {
			$swapped = $this->replace_last_segment( $path, $slug, $target );
			if ( $swapped !== $path || $slug === $target ) {
				return $swapped;
			}
		}
		return $path;
	}

	/**
	 * On a term archive, swap the queried term's slug for its translation in a path, so
	 * url_for_language() (hreflang, switcher) matches the translated links.
	 */
	private function maybe_translate_term_path( string $path, string $lang ): string {
		if ( ! function_exists( 'is_category' ) || ! ( is_category() || is_tag() || is_tax() ) ) {
			return $path;
		}
		$term = get_queried_object();
		if ( ! ( $term instanceof \WP_Term ) || empty( $term->slug ) ) {
			return $path;
		}
		// Target slugs for this language: the source slugs for the default language, the translated ones for a
		// secondary one — the term and its parents (1.8.38). The path holds whichever slugs the request used;
		// /page/2/ after them stays (it used to be taken for the term's slug).
		return $this->swap_term_chain( $path, $term, $lang );
	}

	/**
	 * Replace the last "/from/" (or trailing "/from") path segment with "/to/".
	 */
	private function replace_last_segment( string $url, string $from, string $to ): string {
		$needle = '/' . $from . '/';
		$pos    = strrpos( $url, $needle );
		if ( false !== $pos ) {
			return substr( $url, 0, $pos ) . '/' . $to . '/' . substr( $url, $pos + strlen( $needle ) );
		}
		$tail = '/' . $from;
		if ( strlen( $url ) >= strlen( $tail ) && substr( $url, -strlen( $tail ) ) === $tail ) {
			return substr( $url, 0, -strlen( $tail ) ) . '/' . $to;
		}
		return $url;
	}

	/**
	 * Disable WordPress canonical redirects on secondary languages, where our
	 * own prefix/slug routing owns the URL.
	 *
	 * @param string|false $redirect_url Proposed redirect URL.
	 * @return string|false
	 */
	public function filter_canonical( $redirect_url ) {
		if ( $this->in_place ) {
			return false; // ?trr-view=xx answers where it is asked
		}
		// On secondary languages our prefix/slug routing owns the URL.
		$lang = $this->current_language();
		if ( $this->is_default( $lang ) ) {
			return $redirect_url;
		}
		// 16/10/2026 (competitors' code, ×4): with the canonical redirect off, /it/pagina and /it/pagina/ both
		// answered 200. Only the trailing slash is put right here, on a plain GET without a query, with the
		// language already in front (keep_language_on_redirect has nothing to add: no loop possible).
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
		if ( '' !== $this->query || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || \TranslateRocket\Frontend\Preview::language_blocked() ) {
			return false;
		}
		$path = (string) $this->clean_path;
		if ( '' === $path || '/' === $path || false !== strpos( basename( $path ), '.' ) ) {
			return false; // the language home, or a file
		}
		// 20/10/2026 (a user, with a button linking «/inizia-da-qui»: «an English visitor ends up on
		// /en/inizia-da-qui»): a page with a translated slug answered on its source slug too, with a canonical
		// pointing at the translated one and an hreflang at the source one. A plain visit to the source slug
		// now moves, 301, to the translated address — the one the switcher, the sitemap and canonical give.
		$tradotto = $this->source_slug_target();
		if ( '' !== $tradotto ) {
			return $tradotto;
		}
		$wants_slash = '/' === substr( (string) get_option( 'permalink_structure' ), -1 );
		$has_slash   = '/' === substr( $path, -1 );
		if ( $wants_slash === $has_slash ) {
			return false;
		}
		return $this->language_base( $lang ) . ( $wants_slash ? $path . '/' : rtrim( $path, '/' ) );
	}

	/**
	 * Post id of each path translated_link_path() looked up in this request.
	 *
	 * @var array<string,int>
	 */
	private $link_ids = array();

	/**
	 * Translated path of each «lang|path» looked up in this request (translated_link_path(), prime_links()).
	 *
	 * @var array<string,string>
	 */
	private $link_cache = array();

	/**
	 * Every page linked from a page, resolved at once (1.8.30, 29/10/2026: a translated page of a 5.000-page site
	 * whose menu lists every page took 14 s against 4 s for the original — 15.000 queries, two or three for each link:
	 * url_to_postid(), then get_post_meta() loading ALL the meta of the linked page, Elementor's included). Here: one
	 * query for the pages whose names appear in the links, one for their translated slugs. A path that is not exactly a
	 * published page (a post, a product, an archive, a paged list) is left to translated_link_path() as before.
	 *
	 * @param string[] $hrefs     Links as written in the page.
	 * @param string   $lang      Language of the page.
	 * @param string   $home_host Host of the raw home URL.
	 * @param string   $home_path Path prefix of the raw home URL ('' at the root).
	 */
	public function prime_links( array $hrefs, string $lang, string $home_host, string $home_path ): void {
		global $wpdb;
		if ( $this->is_default( $lang ) || ! function_exists( 'get_option' ) ) {
			return;
		}
		$paths = array();
		$nomi  = array();
		foreach ( $hrefs as $href ) {
			$href = (string) $href;
			if ( '' === $href || '#' === $href[0] || '?' === $href[0] || 0 === strpos( $href, '//' ) ) {
				continue;
			}
			if ( '/' !== $href[0] ) {
				if ( ! preg_match( '#^https?://#i', $href ) || 0 !== strcasecmp( (string) wp_parse_url( $href, PHP_URL_HOST ), $home_host ) ) {
					continue;
				}
			}
			$p = (string) wp_parse_url( $href, PHP_URL_PATH );
			if ( '' !== $home_path && 0 === strpos( $p, $home_path ) ) {
				$p = (string) substr( $p, strlen( $home_path ) );
			}
			if ( 0 === strpos( $p, '/' . $lang . '/' ) ) {
				$p = (string) substr( $p, strlen( '/' . $lang ) );
			}
			if ( '' === $p || '/' === $p || '/' !== $p[0] || 0 === strpos( $p, '/wp-' ) || preg_match( '/\.[a-z0-9]{2,5}$/i', $p ) || isset( $this->link_cache[ $lang . '|' . $p ] ) ) {
				continue;
			}
			$seg = array_values( array_filter( explode( '/', strtolower( $p ) ), 'strlen' ) );
			if ( empty( $seg ) || count( $seg ) > 6 ) {
				continue;
			}
			$paths[ $p ] = $seg;
			foreach ( $seg as $s ) {
				$nomi[ $s ] = true;
			}
		}
		if ( count( $paths ) < 5 ) {
			return; // a few links: one by one is as fast
		}
		// The pages with those names (and their parents, whose names are in the same paths).
		$righe = array();
		// Many names: every published page at once (three small columns, the type/status index) costs less than
		// blocks of «post_name IN (…)» — 0,25 s each for 500 names on a 5.000-page site.
		$blocchi = count( $nomi ) > 300 ? array() : array_chunk( array_keys( $nomi ), 500 );
		if ( empty( $blocchi ) ) {
			foreach ( (array) $wpdb->get_results( "SELECT ID, post_name, post_parent FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish'" ) as $r ) { // phpcs:ignore WordPress.DB
				if ( isset( $nomi[ strtolower( (string) $r->post_name ) ] ) ) {
					$righe[ (int) $r->ID ] = $r;
				}
			}
		}
		foreach ( $blocchi as $blocco ) {
			$segnaposto = implode( ',', array_fill( 0, count( $blocco ), '%s' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_parent FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_name IN ({$segnaposto})", $blocco ) ) as $r ) { // phpcs:ignore WordPress.DB
				$righe[ (int) $r->ID ] = $r;
			}
		}
		if ( empty( $righe ) ) {
			return;
		}
		$per_nome = array();
		foreach ( $righe as $r ) {
			$per_nome[ strtolower( (string) $r->post_name ) ][] = $r;
		}
		// Each path → the page whose own name and ancestors' names are exactly its segments, from the top.
		$trovati = array();
		foreach ( $paths as $p => $seg ) {
			$ultimo = end( $seg );
			$scelto = 0;
			foreach ( $per_nome[ $ultimo ] ?? array() as $r ) {
				$catena = array( (int) $r->ID );
				$su     = (int) $r->post_parent;
				$ok     = true;
				for ( $i = count( $seg ) - 2; $i >= 0; $i-- ) {
					if ( ! isset( $righe[ $su ] ) || strtolower( (string) $righe[ $su ]->post_name ) !== $seg[ $i ] ) {
						$ok = false;
						break;
					}
					$catena[] = $su;
					$su       = (int) $righe[ $su ]->post_parent;
				}
				if ( $ok && 0 === $su ) {
					$scelto = (int) $r->ID;
					break;
				}
			}
			if ( $scelto > 0 ) {
				$trovati[ $p ] = $catena;
			}
		}
		if ( empty( $trovati ) ) {
			return;
		}
		// Their translated slugs in this language, in one query (not get_post_meta(): it loads every meta of each page).
		$ids = array();
		foreach ( $trovati as $catena ) {
			foreach ( $catena as $id ) {
				$ids[ $id ] = true;
			}
		}
		$slug = array();
		foreach ( array_chunk( array_keys( $ids ), 500 ) as $blocco ) {
			$segnaposto = implode( ',', array_fill( 0, count( $blocco ), '%d' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ({$segnaposto})", array_merge( array( Slugs::META_PREFIX . $lang ), $blocco ) ) ) as $r ) { // phpcs:ignore WordPress.DB
				if ( ! AutoSlugs::enabled( $lang ) && Slugs::is_auto( (int) $r->post_id, $lang ) ) {
					continue; // 31/10/2026: made from the title, «translate slugs» switched off (Slugs::active)
				}
				$slug[ (int) $r->post_id ] = sanitize_title( (string) $r->meta_value );
			}
		}
		// The same swap as swap_hierarchy(): each published page of the chain with a translated slug of its own.
		foreach ( $trovati as $p => $catena ) {
			$seg    = array_values( array_filter( explode( '/', $p ), 'strlen' ) ); // as written (case kept)
			$n      = count( $seg );
			$nuovi  = $seg;
			$cambio = false;
			foreach ( $catena as $pos => $id ) {
				$t = $slug[ $id ] ?? '';
				if ( '' !== $t && $t !== strtolower( (string) $righe[ $id ]->post_name ) ) {
					$nuovi[ $n - 1 - $pos ] = $t;
					$cambio                 = true;
				}
			}
			$fine = '/' === substr( $p, -1 ) ? '/' : '';
			$this->link_cache[ $lang . '|' . $p ] = $cambio ? '/' . implode( '/', $nuovi ) . $fine : $p;
			$this->link_ids[ $p ]                 = (int) $catena[0];
		}
	}

	/**
	 * Where a page reached through its source slug in a secondary language belongs (its translated
	 * address), or '' when it is already there. Only for a plain GET without a query, outside previews.
	 */
	public function source_slug_target(): string {
		$lang = $this->current_language();
		if ( $this->is_default( $lang ) || '' !== $this->query || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || \TranslateRocket\Frontend\Preview::language_blocked() ) {
			return '';
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
		$qid    = ( function_exists( 'is_singular' ) && is_singular() ) ? (int) get_queried_object_id() : 0;
		$path   = (string) $this->clean_path;
		if ( $qid <= 0 || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || '' === $path || '/' === $path ) {
			return '';
		}
		$tradotto = $this->translated_link_path( $path, $lang );
		// Only when the address visited IS the source slug of the page being shown. When a translated slug of
		// another page equals it (page A translated to «prezzi», page B whose own slug is «prezzi»), the request was
		// resolved to that other page and must stay where it is (20/10/2026, found reading WPML 5.0.2's fix).
		$solo = (string) preg_replace( '/[?#].*$/', '', $path );
		if ( $tradotto === $path || (int) ( $this->link_ids[ $solo ] ?? 0 ) !== $qid ) {
			return '';
		}
		// 1.8.37: the path above has the original base (/product/x/) even when the visitor came through the
		// translated one (/prodotto/x/) — that address is already the right one.
		if ( '' !== $this->visited_path && self::same_path( $tradotto, $this->visited_path ) ) {
			return '';
		}
		$wants_slash = '/' === substr( (string) get_option( 'permalink_structure' ), -1 );
		$tradotto    = $wants_slash ? rtrim( $tradotto, '/' ) . '/' : rtrim( $tradotto, '/' );
		return $this->language_base( $lang ) . $tradotto;
	}

	/**
	 * The redirect itself (template_redirect): WordPress calls redirect_canonical's filter only when it
	 * wants to move the page anyway, so a source-slug address that is already «canonical» for it needs its own.
	 */
	public function redirect_source_slug(): void {
		if ( $this->in_place ) {
			return; // the script reads the page on its own address: nowhere to send it
		}
		if ( is_admin() || is_preview() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
			return;
		}
		if ( $this->old_term ) {
			$link = get_term_link( (int) $this->old_term[0], (string) $this->old_term[1] );
			if ( is_string( $link ) && '' !== $link ) {
				wp_safe_redirect( '' !== $this->query ? $link . ( false === strpos( $link, '?' ) ? '?' : '&' ) . $this->query : $link, 301, 'TranslateRocket' );
				exit;
			}
		}
		if ( $this->old_post ) {
			$link = (string) get_permalink( $this->old_post );
			if ( '' !== $link ) {
				$paged = (int) get_query_var( 'paged' );
				if ( $paged > 1 ) {
					$link = trailingslashit( $link ) . 'page/' . $paged . '/';
				}
				$coda = $this->endpoint_tail();
				if ( '' !== $coda ) {
					$link = user_trailingslashit( trailingslashit( $link ) . rtrim( $coda, '/' ) );
				}
				wp_safe_redirect( '' !== $this->query ? $link . ( false === strpos( $link, '?' ) ? '?' : '&' ) . $this->query : $link, 301, 'TranslateRocket' );
				exit;
			}
		}
		$dove = $this->source_slug_target();
		if ( '' !== $dove ) {
			wp_safe_redirect( $dove, 301, 'TranslateRocket' );
			exit;
		}
		// 1.8.37: /it/product/borsa/ (or a word used before) → /it/prodotto/borsa/, archives included.
		// 1.8.38: a term archive reached through an address that is not the one its links use — the original slugs
		// (/it/k/102/103/), or the mix the plugin wrote until 1.8.37 (/it/k/102/stampanti-3d/) — moves there too.
		$termine = null;
		if ( ! $this->is_default( $this->current_language() ) && ! Coexistence::on() && '' !== $this->visited_path && ( is_category() || is_tag() || is_tax() ) ) {
			$termine = get_queried_object();
			// Only when the address it would move to leads back to this very term (two terms with the same translated name).
			if ( $termine instanceof \WP_Term ) {
				$slug = $this->term_target( $termine, $this->current_language() );
				if ( $slug !== (string) $termine->slug && TermSlugs::resolve( $slug, $this->current_language(), (string) $termine->taxonomy ) !== (string) $termine->slug ) {
					$termine = null;
				}
			} else {
				$termine = null;
			}
		}
		if ( ( null !== $termine || in_array( $this->base_how, array( 'original', 'old' ), true ) ) && ! is_404() && ! is_feed() && ! \TranslateRocket\Frontend\Preview::language_blocked() ) {
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
			$to     = $this->url_for_language( $this->current_language(), true );
			$to_p   = (string) wp_parse_url( $to, PHP_URL_PATH );
			$here   = (string) wp_parse_url( $this->language_base( $this->current_language() ) . $this->visited_path, PHP_URL_PATH );
			if ( in_array( $method, array( 'GET', 'HEAD' ), true ) && '' !== $to_p && ! self::same_path( $to_p, $here ) ) {
				wp_safe_redirect( $to, 301, 'TranslateRocket' );
				exit;
			}
		}
	}

	/**
	 * Two paths are the same address: one may carry a word encoded (%d0%ba…) and the other not, or a final slash.
	 *
	 * @param string $a Path.
	 * @param string $b Path.
	 */
	public static function same_path( string $a, string $b ): bool { // public: NotFound (1.8.59)
		$a = rtrim( rawurldecode( $a ), '/' );
		$b = rtrim( rawurldecode( $b ), '/' );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $a, 'UTF-8' ) === mb_strtolower( $b, 'UTF-8' ) : strtolower( $a ) === strtolower( $b );
	}

	/**
	 * A path of this site (no language prefix) with the target post's own slug swapped for its translated slug in
	 * a language — «/inizia-da-qui/» becomes «/start-here/» in English — or unchanged when the path is not a
	 * post or page, or the page has no translated slug there. Used for the links inside translated pages and
	 * for the redirect of a source-slug address. Kept per request: a page can link the same page many times.
	 *
	 * @param string $path Path, starting with «/», with no language prefix (query and fragment allowed).
	 * @param string $lang Language.
	 */
	public function translated_link_path( string $path, string $lang ): string {
		$fatti = &$this->link_cache;
		if ( $this->is_default( $lang ) || '' === $path || '/' === $path ) {
			return $path;
		}
		$solo  = (string) preg_replace( '/[?#].*$/', '', $path );
		$resto = (string) substr( $path, strlen( $solo ) );
		$k     = $lang . '|' . $solo;
		if ( ! isset( $fatti[ $k ] ) ) {
			$fatti[ $k ] = $solo;
			$id          = 0;
			remove_filter( 'home_url', array( $this, 'filter_home_url' ), 10 );
			if ( function_exists( 'url_to_postid' ) ) {
				$id = (int) url_to_postid( rtrim( (string) get_option( 'home' ), '/' ) . $solo );
			}
			add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
			$this->link_ids[ $solo ] = $id;
			if ( $id > 0 ) {
				// Sanitized again on the way out (it ends up in an href and a Location header), and only for a published
				// page: a link to a draft, a private or a trashed page keeps the address it was written with.
				$fatti[ $k ] = $this->swap_hierarchy( $solo, $id, $lang );
			} elseif ( ! isset( $this->term_out[ $solo ] ) ) {
				// 10/11/2026 (piflarnakupuje.top): a link to a category written by hand in a menu or in the text
				// (/k/1022/) kept the original address, which is not the one hreflang and the canonical declare.
				$termine = $this->term_of_path( $solo, $lang );
				if ( null !== $termine ) {
					$fatti[ $k ] = $this->swap_term_chain( $solo, $termine, $lang );
				}
			}
			$fatti[ $k ] = UrlBases::to_translated( $fatti[ $k ], $lang ); // 1.8.37: /product/x/ → /prodotto/x/
		}
		return $fatti[ $k ] . $resto;
	}

	/**
	 * 28/12/2026 (defendrocket.com, permalinks «/blog/%postname%/»: /it/funzionalita/ → 404): when the structure starts
	 * with a name, a category, a tag or an author, WordPress checks that a page exists before it accepts a page address.
	 * A translated address is no page it knows, so the request arrives as «error 404», or as a category or an author
	 * that does not exist. The path becomes a page name again, only if a page of the site is behind it.
	 *
	 * @param array $query_vars Parsed query vars.
	 * @return array
	 */
	private function page_behind_verbose_rules( array $query_vars ): array {
		global $wp, $wp_rewrite;
		if ( ! is_object( $wp ) || ! is_object( $wp_rewrite ) || empty( $wp_rewrite->use_verbose_page_rules ) ) {
			return $query_vars;
		}
		$persa = '404' === (string) ( $query_vars['error'] ?? '' );
		if ( ! $persa && empty( $query_vars['pagename'] ) && empty( $query_vars['attachment'] ) ) {
			if ( ! empty( $query_vars['category_name'] ) ) {
				$persa = ! term_exists( basename( (string) $query_vars['category_name'] ), 'category' );
			} elseif ( ! empty( $query_vars['tag'] ) ) {
				$persa = ! term_exists( (string) $query_vars['tag'], 'post_tag' );
			} elseif ( ! empty( $query_vars['author_name'] ) ) {
				$persa = ! get_user_by( 'slug', (string) $query_vars['author_name'] );
			}
		}
		if ( ! $persa || $this->old_term ) {
			return $query_vars;
		}
		// /funktionen/brandmauer/ read as the post «brandmauer» of the category «funktionen»: a post called so comes first
		$articolo = empty( $query_vars['name'] ) ? 0 : Slugs::resolve( (string) $query_vars['name'], $this->current_language(), array( 'post' ) );
		if ( $articolo && 'post' === get_post_type( $articolo ) ) {
			return $query_vars;
		}
		$lingua   = $this->current_language();
		$percorso = trim( (string) preg_replace( '#^' . preg_quote( $lingua, '#' ) . '/#', '', trim( (string) $wp->request, '/' ) . '/' ), '/' );
		$in_piu   = array();
		// the second page of a list, or of a text split in pages
		if ( preg_match( '#^(.+?)/' . preg_quote( (string) $wp_rewrite->pagination_base, '#' ) . '/(\d+)$#', $percorso, $m ) ) {
			$percorso = $m[1];
			$in_piu   = array( 'paged' => $m[2] );
		} elseif ( preg_match( '#^(.+?)/(\d+)$#', $percorso, $m ) ) {
			$percorso = $m[1];
			$in_piu   = array( 'page' => $m[2] );
		}
		if ( ! $this->translated_page_exists( $percorso, $lingua ) ) {
			return $query_vars;
		}
		unset( $query_vars['error'], $query_vars['name'], $query_vars['category_name'], $query_vars['tag'], $query_vars['author_name'], $query_vars['paged'], $query_vars['page'] );
		$query_vars['pagename'] = $percorso;
		return array_merge( $query_vars, $in_piu );
	}

	/**
	 * Is there a page of the site behind this translated path (its own address translated, or only a parent's)?
	 *
	 * @param string $percorso Path without the language prefix.
	 * @param string $lingua   Language.
	 */
	private function translated_page_exists( string $percorso, string $lingua ): bool {
		$segs = explode( '/', $percorso );
		if ( '' === $percorso || count( $segs ) > 10 ) {
			return false;
		}
		$ultimo = (string) end( $segs );
		$id     = Slugs::resolve( $ultimo, $lingua, array( 'page' ) );
		$id     = $id ? $id : Slugs::resolve_old( $ultimo, $lingua );
		if ( $id && 'page' === get_post_type( $id ) ) {
			return true;
		}
		// the page keeps its own address but a parent is translated
		$veri = array();
		foreach ( $segs as $seg ) {
			$pid    = Slugs::resolve( $seg, $lingua, array( 'page' ) );
			$veri[] = $pid && 'page' === get_post_type( $pid ) ? (string) get_post_field( 'post_name', $pid ) : $seg;
		}
		return $veri !== $segs && (bool) get_page_by_path( implode( '/', $veri ) );
	}

	/**
	 * 1/1/2027 (ticket 60): the checkout page had a translated address and the order confirmation behind it
	 * (/nl/afrekenen/order-received/123/) answered 404, like every section of «My account». WordPress gives such an
	 * address to the page only when it knows the page's path, and a translated one it does not know. The words after
	 * the page (WooCommerce's and any other plugin's «endpoints») are read here, only if a page is behind them.
	 *
	 * @param array $query_vars Parsed query vars.
	 * @return array
	 */
	private function page_behind_endpoint( array $query_vars ): array {
		global $wp, $wp_rewrite;
		if ( ! is_object( $wp ) || ! is_object( $wp_rewrite ) || empty( $wp_rewrite->use_verbose_page_rules ) || empty( $wp_rewrite->endpoints ) || ! empty( $query_vars['pagename'] ) ) {
			return $query_vars;
		}
		$lingua   = $this->current_language();
		$percorso = trim( (string) preg_replace( '#^' . preg_quote( $lingua, '#' ) . '/#', '', trim( (string) $wp->request, '/' ) . '/' ), '/' );
		foreach ( (array) $wp_rewrite->endpoints as $e ) {
			if ( ! is_array( $e ) || ! isset( $e[0], $e[1], $e[2] ) || ! ( (int) $e[0] & EP_PAGES ) || '' === (string) $e[1] || ! is_string( $e[2] ) || '' === $e[2] ) {
				continue;
			}
			// the same form as WordPress's own rule: page/endpoint/ or page/endpoint/value/
			if ( ! preg_match( '#^(.+?)/' . preg_quote( (string) $e[1], '#' ) . '(?:/(.*))?$#', $percorso, $m ) || ! $this->translated_page_exists( $m[1], $lingua ) ) {
				continue;
			}
			// a post or a file really called like that keeps its address
			if ( ( ! empty( $query_vars['name'] ) && get_page_by_path( (string) $query_vars['name'], OBJECT, 'post' ) ) || ( ! empty( $query_vars['attachment'] ) && get_page_by_path( (string) $query_vars['attachment'], OBJECT, 'attachment' ) ) ) {
				return $query_vars;
			}
			unset( $query_vars['error'], $query_vars['name'], $query_vars['category_name'], $query_vars['tag'], $query_vars['author_name'], $query_vars['attachment'], $query_vars['paged'], $query_vars['page'] );
			$query_vars['pagename'] = $m[1];
			$query_vars[ $e[2] ]    = (string) ( $m[2] ?? '' );
			return $query_vars;
		}
		return $query_vars;
	}

	/**
	 * The words after a page in the address being shown («order-received/123/»), or '': a redirect to the page's
	 * present address must keep them.
	 */
	private function endpoint_tail(): string {
		global $wp, $wp_rewrite;
		if ( ! is_object( $wp ) || ! is_object( $wp_rewrite ) || ! is_page() ) {
			return '';
		}
		foreach ( (array) $wp_rewrite->endpoints as $e ) {
			if ( ! is_array( $e ) || ! isset( $e[0], $e[1], $e[2] ) || ! ( (int) $e[0] & EP_PAGES ) || ! is_string( $e[2] ) || ! isset( $wp->query_vars[ $e[2] ] ) || ! is_scalar( $wp->query_vars[ $e[2] ] ) ) {
				continue;
			}
			// only when it is in the path, not in the query string (kept apart by the caller)
			if ( ! preg_match( '#/' . preg_quote( (string) $e[1], '#' ) . '(?:/|$)#', (string) $wp->request ) ) {
				continue;
			}
			$valore = trim( (string) $wp->query_vars[ $e[2] ], '/' );
			return $e[1] . '/' . ( '' !== $valore ? implode( '/', array_map( 'rawurlencode', explode( '/', $valore ) ) ) . '/' : '' );
		}
		return '';
	}

	/**
	 * Resolve an incoming translated slug back to the real post.
	 *
	 * @param array $query_vars Parsed query vars.
	 * @return array
	 */
	public function resolve_request( $query_vars ) {
		if ( ! is_array( $query_vars ) || $this->is_default( $this->current_language() ) ) {
			return $query_vars;
		}

		// Term archives: map a translated category/tag slug back to the real one (the
		// source slug still resolves on its own, so no URL ever 404s).
		// 22/10/2026 (piflarnakupuje.top, «WooCommerce … only 404 error and archives not showing»): filter_term_link
		// translates the slug of EVERY taxonomy, but only category and post_tag came back here, so each translated
		// product category (/en/k/102/3d-printers/), product tag or custom taxonomy archive answered 404.
		$tassonomie = array(
			'category_name' => 'category',
			'tag'           => 'post_tag',
		);
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tx ) {
			if ( ! empty( $tx->query_var ) && ! isset( $tassonomie[ $tx->query_var ] ) && ! in_array( $tx->name, $tassonomie, true ) ) {
				$tassonomie[ (string) $tx->query_var ] = (string) $tx->name;
			}
		}
		foreach ( $tassonomie as $qv => $tax ) {
			if ( empty( $query_vars[ $qv ] ) ) {
				continue;
			}
			$val  = (string) $query_vars[ $qv ];
			// 1.8.38: the parents' translated slugs go back to the real ones too (/it/k/laboratorio-nerd/stampanti-3d/).
			if ( false !== strpos( $val, '/' ) ) {
				$pezzi = explode( '/', $val );
				for ( $n = count( $pezzi ) - 2; $n >= 0; $n-- ) {
					$vero = '' !== $pezzi[ $n ] ? TermSlugs::resolve( $pezzi[ $n ], $this->current_language(), $tax ) : '';
					if ( '' !== $vero ) {
						$pezzi[ $n ] = $vero;
					}
				}
				$val               = implode( '/', $pezzi );
				$query_vars[ $qv ] = $val;
			}
			$cut  = strrpos( $val, '/' );
			$last = ( false !== $cut ) ? substr( $val, $cut + 1 ) : $val;
			$real = TermSlugs::resolve( $last, $this->current_language(), $tax );
			if ( '' !== $real && $real !== $last ) {
				$query_vars[ $qv ] = ( false !== $cut ) ? substr( $val, 0, $cut + 1 ) . $real : $real;
				if ( ! TermSlugs::enabled( $tax, $this->current_language() ) ) {
					// translated addresses switched off: the one already indexed moves to the plain address
					$t = get_term_by( 'slug', $real, $tax );
					if ( $t instanceof \WP_Term ) {
						$this->old_term = array( (int) $t->term_id, $tax );
					}
				}
			} elseif ( '' === $real && ! term_exists( $last, $tax ) ) {
				// 22/10/2026: a slug the term had before it was renamed → 301 to today's address (template_redirect).
				$vecchio = TermSlugs::resolve_old( $last, $this->current_language(), $tax );
				if ( $vecchio ) {
					$this->old_term = array( $vecchio, $tax );
				}
			}
		}

		$query_vars = $this->page_behind_verbose_rules( $this->page_behind_endpoint( $query_vars ) );

		$slug = '';
		if ( ! empty( $query_vars['pagename'] ) ) {
			$slug = basename( (string) $query_vars['pagename'] );
		} elseif ( ! empty( $query_vars['name'] ) ) {
			$slug = (string) $query_vars['name'];
		} elseif ( ! empty( $query_vars['attachment'] ) ) {
			// 24/10/2026: /it/chi-siamo/conosci-la-squadra/ — a child page with translated slugs is no page path WordPress
			// knows, so its rules read it as an attachment of «chi-siamo». Only when that slug is a translated one.
			$slug = (string) $query_vars['attachment'];
		}
		if ( '' === $slug ) {
			return $query_vars;
		}

		// 13/12/2026: the content type the address names (a custom type's own query var sets post_type; a page path is a
		// page; a bare name is a post), so two types sharing a translated address each open their own.
		$tipi = array();
		if ( ! empty( $query_vars['post_type'] ) && is_string( $query_vars['post_type'] ) ) {
			$tipi = array( $query_vars['post_type'] );
		} elseif ( ! empty( $query_vars['pagename'] ) ) {
			$tipi = array( 'page' );
		} elseif ( ! empty( $query_vars['name'] ) ) {
			$tipi = array( 'post' );
		}
		$id = Slugs::resolve( $slug, $this->current_language(), $tipi );
		if ( ! $id ) {
			// 1.8.38: an address this page had before in this language (changed by hand, or made again): the page
			// answers, then template_redirect sends the visitor to the present address with a 301.
			$id = Slugs::resolve_old( $slug, $this->current_language() );
			if ( $id ) {
				$this->old_post = $id;
			}
		}
		if ( ! $id ) {
			// 25/10/2026 (translaterocket.com, /ja/特長/block-theme-menus/ → 404): the page itself has no translated slug
			// in this language but a parent does, so the address mixes a translated parent and an original child.
			// Each segment goes back to its real slug; the address is used only if that page exists.
			// WordPress reads such an address as an attachment of the parent and passes only the last segment: the whole
			// path comes from the request then.
			$percorso = ! empty( $query_vars['pagename'] ) ? (string) $query_vars['pagename'] : ( ! empty( $query_vars['attachment'] ) && isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) ? (string) $GLOBALS['wp']->request : '' );
			$percorso = trim( (string) preg_replace( '#^' . preg_quote( $this->current_language(), '#' ) . '/#', '', trim( $percorso, '/' ) . '/' ), '/' );
			if ( '' !== $percorso && false !== strpos( $percorso, '/' ) ) {
				$segs  = explode( '/', $percorso );
				$veri  = array();
				$cambi = false;
				foreach ( $segs as $seg ) {
					$pid  = Slugs::resolve( $seg, $this->current_language() );
					$p    = $pid ? get_post( $pid ) : null;
					$nome = ( $p && '' !== (string) $p->post_name ) ? (string) $p->post_name : $seg;
					$cambi = $cambi || $nome !== $seg;
					$veri[] = $nome;
				}
				if ( $cambi && get_page_by_path( implode( '/', $veri ) ) ) {
					$query_vars['pagename'] = implode( '/', $veri );
					unset( $query_vars['attachment'] );
				}
			}
			return $query_vars;
		}
		unset( $query_vars['attachment'] );
		$post = get_post( $id );
		if ( ! $post ) {
			return $query_vars;
		}

		// 31/10/2026 (Garlen): an address made from the title while «translate slugs» was on, reached after it was
		// switched off (search engines, shared links): the page answers, then template_redirect sends it on with a 301
		// to the original address the site's links use now.
		if ( ! AutoSlugs::enabled( $this->current_language() ) && Slugs::is_auto( $id, $this->current_language() ) ) {
			$this->old_post = $id;
		}

		// Point the query at the real post, using the right var for its type.
		if ( 'page' === $post->post_type && function_exists( 'wc_get_page_id' ) && $id === (int) wc_get_page_id( 'shop' ) && $id !== (int) get_option( 'page_on_front' ) ) {
			// 31/10/2026 (Garlen, /fr/produits/ → 404): the WooCommerce shop page is not shown as a page but as the
			// products' archive — WordPress reaches it at /products/ through post_type=product, never pagename.
			// As a page it answered empty (no products) or 404, depending on the theme.
			unset( $query_vars['pagename'], $query_vars['name'], $query_vars['page'] );
			$query_vars['post_type'] = 'product';
		} elseif ( 'page' === $post->post_type ) {
			$query_vars['pagename'] = get_page_uri( $id );
			unset( $query_vars['name'] );
		} else {
			$query_vars['name']      = $post->post_name;
			$query_vars['post_type'] = $post->post_type;
			unset( $query_vars['pagename'] );
			// Custom post types (WooCommerce products, portfolios, events…) also carry their
			// own query var — /it/product/colazione/ parses to product=colazione as well as
			// name=colazione. Left holding the translated slug, it still sent the visitor to
			// a 404.
			$type = get_post_type_object( $post->post_type );
			if ( $type && is_string( $type->query_var ) && '' !== $type->query_var && ! empty( $query_vars[ $type->query_var ] ) ) {
				$query_vars[ $type->query_var ] = is_post_type_hierarchical( $post->post_type ) ? get_page_uri( $id ) : $post->post_name;
			}
		}
		return $query_vars;
	}
}
