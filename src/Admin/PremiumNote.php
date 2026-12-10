<?php
/**
 * A short card that says what TranslateRocket Premium is.
 *
 * 24/11/2026 (Federico: «è importantissima, la devi mettere nel plugin… dicendo che è nel premium questa funzione»).
 * Premium is a separate plugin: this card only describes it and links to its page. Nothing in this plugin is locked,
 * limited or waiting for a licence, and the card is not shown where Premium is already installed.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * The Premium card (AI Translation page and the overview).
 */
class PremiumNote {

	const URL = 'https://translaterocket.com/premium/';

	/**
	 * The 14-day trial of Premium (1.8.81, 10/12/2026): Freemius's checkout, where the visitor starts the trial and
	 * gets Premium from Freemius. Nothing is downloaded or installed from this plugin.
	 */
	const TRIAL = 'https://checkout.freemius.com/plugin/44363/plan/78184/?trial=paid&licenses=1&billing_cycle=annual&currency=eur';

	/**
	 * The «Try Premium free for 14 days» button, already escaped; empty where Premium is active.
	 *
	 * @param string $class CSS classes of the link.
	 * @param bool   $note  Whether the line that says how the trial works follows.
	 */
	public static function trial( string $class = 'button button-primary', bool $note = true ): string {
		if ( ! self::shown() ) {
			return '';
		}
		$out = '<a class="' . esc_attr( $class ) . ' trr-premium-trial" href="' . esc_url( self::TRIAL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Try Premium free for 14 days', 'translate-rocket' ) . ' ↗</a>';
		if ( $note ) {
			$out .= ' <span class="description trr-premium-trial-note">' . esc_html__( 'Everything in Premium, for 14 days. A card is asked at the start; cancel before the end and you pay nothing. Your translations stay on your site either way.', 'translate-rocket' ) . '</span>';
		}
		return $out;
	}

	/**
	 * The page that lists what Premium adds (1.8.67), only while Premium is not active.
	 */
	const SLUG = 'translate-rocket-premium-info';

	/**
	 * Whether the Premium page and its button are shown.
	 */
	public static function shown(): bool {
		return ! defined( 'TRRPREM_VERSION' );
	}

	/**
	 * Prints the card, unless Premium is already active on this site.
	 *
	 * @param string $where Where it is shown: «ai» or «overview» (only a CSS hook).
	 */
	public static function render( string $where = 'ai' ): void {
		if ( defined( 'TRRPREM_VERSION' ) ) {
			return;
		}
		?>
		<div class="trr-premium-note trr-premium-note-<?php echo esc_attr( sanitize_html_class( $where ) ); ?>">
			<p class="trr-premium-note-tit"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'New: TranslateRocket Premium — double-checked translation', 'translate-rocket' ); ?></p>
			<p><?php esc_html_e( 'Two or three engines translate every sentence, automatic checks compare numbers, prices, links and names, an AI judge settles only the sentences in doubt, and you have the last word. It also translates a page by itself when you publish it, with the double check. It is a separate plugin that works with your own keys.', 'translate-rocket' ); ?></p>
			<p><?php esc_html_e( 'For companies and agencies: a history of every change with the way back, external collaborators without an account, a temporary support access with a log, a domain for each language, and OVHcloud AI, hosted in Europe, with no key.', 'translate-rocket' ); ?></p>
			<p><strong><?php esc_html_e( 'Priority support: TranslateRocket Premium customers are answered first, by the developer who builds TranslateRocket.', 'translate-rocket' ); ?></strong></p>
			<p class="trr-premium-note-free"><?php esc_html_e( 'Nothing is taken away from this plugin: it stays free, with everything it has today.', 'translate-rocket' ); ?></p>
			<p><?php echo self::trial( 'button button-primary', false ) . ' <a class="button" href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Premium', 'translate-rocket' ) . ' ↗</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trial() ?></p>
		</div>
		<?php
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_trrocket_premium_hint', array( $this, 'hide_hint' ) );
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
	}

	/**
	 * Submenu «Premium», last (4/12/2026, Federico: «nel plugin fai sì che spuntino le caratteristiche del premium»).
	 */
	public function menu(): void {
		if ( ! self::shown() ) {
			return;
		}
		add_submenu_page( 'translate-rocket', 'TranslateRocket Premium', 'Premium', 'manage_options', self::SLUG, array( $this, 'page' ) );
	}

	/**
	 * The page: what Premium adds, grouped, with the link to its page. Nothing here is locked or asks for a licence.
	 */
	public function page(): void {
		$groups = array(
			// 8/12/2026, Federico: «assistenza prioritaria», per l'azienda è importante.
			array(
				'dashicons-sos',
				__( 'Priority support', 'translate-rocket' ),
				array(
					__( 'Premium customers are answered first, by the developer who builds TranslateRocket', 'translate-rocket' ),
				),
			),
			array(
				'dashicons-yes-alt',
				__( 'Double-checked translation', 'translate-rocket' ),
				array(
					__( 'Two or three translators of different families on every sentence, with your own keys', 'translate-rocket' ),
					__( 'Free checks on every version: numbers, prices, opening times, links, e-mail addresses, HTML, protected names, glossary, form of address', 'translate-rocket' ),
					__( 'An AI judge only for the sentences where the translators disagree, with the reason', 'translate-rocket' ),
					__( 'A confidence score for every sentence: the doubtful ones wait for you in a «To review» list', 'translate-rocket' ),
					__( 'The engine each language starts with: DeepL for German, an AI for Japanese, your choice', 'translate-rocket' ),
				),
			),
			array(
				'dashicons-update',
				__( 'The site translated by itself', 'translate-rocket' ),
				array(
					__( 'A page translated in the background as soon as you publish or update it', 'translate-rocket' ),
					__( 'The whole site kept translated, with a weekly report', 'translate-rocket' ),
					__( 'The cost shown before you translate, and a recheck of what is already translated', 'translate-rocket' ),
					__( 'A monthly spending limit: when it is reached the paid engines stop until the 1st, the free ones go on', 'translate-rocket' ),
				),
			),
			array(
				'dashicons-google',
				__( 'The AI built into Chrome, with no key', 'translate-rocket' ),
				array(
					__( 'It weighs the sentences in «To review» and helps you choose', 'translate-rocket' ),
					__( 'If you turn it on, it puts the best version on the site by itself, and every change can be undone with one click', 'translate-rocket' ),
					__( 'It points out typos in your original texts', 'translate-rocket' ),
					__( 'It shortens SEO titles and descriptions that are too long for Google; nothing is saved until you click', 'translate-rocket' ),
					__( 'Languages your site does not have, translated in the browser of the visitor who asks for them: off until you turn it on', 'translate-rocket' ),
					__( 'It runs on your computer: the texts do not leave it', 'translate-rocket' ),
				),
			),
			array(
				'dashicons-chart-line',
				__( 'SEO and addresses', 'translate-rocket' ),
				array(
					__( 'Addresses not found, per language: a similar page proposed, and a 301 in one click', 'translate-rocket' ),
					__( 'A domain for each language: mysite.de instead of mysite.com/de/', 'translate-rocket' ),
				),
			),
			array(
				'dashicons-groups',
				__( 'For companies and agencies', 'translate-rocket' ),
				array(
					__( 'A history of every change, with «Put back»', 'translate-rocket' ),
					__( 'External translators with a secret link: no account, only the pages you choose', 'translate-rocket' ),
					__( 'A temporary access for support, with a log of every visit', 'translate-rocket' ),
					__( 'Work files for professional translators (XLIFF, for Trados, memoQ, Phrase, OmegaT): download a language, upload it back', 'translate-rocket' ),
					__( 'AI assistants (WordPress abilities, MCP) can read what is missing in each language and, if you allow it, save translations', 'translate-rocket' ),
					__( 'A one-line snippet for sites that are not WordPress (Shopify, Wix, static pages): this site translates them, with a daily cap and your spending limit', 'translate-rocket' ),
					__( 'OVHcloud AI, hosted in Europe, with no key', 'translate-rocket' ),
				),
			),
		);
		echo '<div class="wrap trrocket-wrap">';
		Admin::header( self::SLUG );
		echo '<h1 class="trr-page-title">' . esc_html__( 'What TranslateRocket Premium adds', 'translate-rocket' ) . '</h1>';
		echo '<p class="trrocket-tagline">' . esc_html__( 'Premium is a separate plugin that works next to this one, with your own keys. Nothing is taken away from the free plugin: it stays free, with everything it has today.', 'translate-rocket' ) . '</p>';
		echo '<p class="trr-prem-cta trr-prem-cta-top">' . self::trial( 'button button-primary button-hero' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trial()
		echo '<div class="trr-prem-grid">';
		foreach ( $groups as $g ) {
			echo '<div class="trr-prem-card"><h2><span class="dashicons ' . esc_attr( $g[0] ) . '" aria-hidden="true"></span> ' . esc_html( $g[1] ) . '</h2><ul>';
			foreach ( $g[2] as $li ) {
				echo '<li>' . esc_html( $li ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '</div>';
		echo '<p class="trr-prem-cta">' . self::trial( 'button button-primary button-hero', false ) . ' <a class="button button-hero" href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Premium', 'translate-rocket' ) . ' ↗</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trial()
		echo '</div>';
	}

	/**
	 * One line about Premium where it is useful (30/11/2026). Closed with the ×, it never comes back for that user. Not
	 * shown with Premium active; nor where Labs already does the same thing.
	 *
	 * @param string $where «list», «switcher» or «diagnostics».
	 */
	public static function hint( string $where ): void {
		if ( defined( 'TRRPREM_VERSION' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Labs (installed) already has these two: no line about them.
		if ( in_array( $where, array( 'list', 'diagnostics' ), true ) && LabsPromo::installed() ) {
			return;
		}
		if ( in_array( $where, (array) get_user_meta( get_current_user_id(), 'trrocket_premium_hints', true ), true ) ) {
			return;
		}
		$lines = array(
			'list'        => __( 'Working with a translator or an agency? With Premium you send them a secret link: no account, only the pages you choose, and nothing goes online before you approve it.', 'translate-rocket' ),
			'switcher'    => __( 'With Premium each language can have its own domain: mysite.de instead of mysite.com/de/.', 'translate-rocket' ),
			'diagnostics' => __( 'With Premium you can give support a temporary access that opens only the translation tools and keeps a log of every visit: no password to share.', 'translate-rocket' ),
			// 1.8.67 (4/12/2026): where the free plugin does the same job by hand.
			'addresses'   => __( 'With Premium, the translated addresses that answered «not found» are listed for each language, with a similar page proposed: one click and the address leads there with a 301.', 'translate-rocket' ),
			'check'       => __( 'With Premium, two or three translators translate every sentence, free checks compare numbers, prices, links and names, and only the sentences in doubt wait for you in a «To review» list.', 'translate-rocket' ),
		);
		if ( ! isset( $lines[ $where ] ) ) {
			return;
		}
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=trrocket_premium_hint&hint=' . $where ), 'trrocket_premium_hint' );
		echo '<p class="trr-premium-hint"><span>' . esc_html( $lines[ $where ] ) . ' <a href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Premium', 'translate-rocket' ) . ' ↗</a> · ' . self::trial( '', false ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trial()
		echo '<a class="trr-premium-hint-x" href="' . esc_url( $hide ) . '" aria-label="' . esc_attr__( 'Hide', 'translate-rocket' ) . '" title="' . esc_attr__( 'Hide', 'translate-rocket' ) . '">×</a></p>';
	}

	/**
	 * The × of a line: remembered for this user.
	 */
	public function hide_hint(): void {
		check_admin_referer( 'trrocket_premium_hint' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'translate-rocket' ) );
		}
		$hint = isset( $_GET['hint'] ) ? sanitize_key( wp_unslash( $_GET['hint'] ) ) : '';
		if ( in_array( $hint, array( 'list', 'switcher', 'diagnostics', 'addresses', 'check' ), true ) ) {
			$seen   = array_filter( (array) get_user_meta( get_current_user_id(), 'trrocket_premium_hints', true ) );
			$seen[] = $hint;
			update_user_meta( get_current_user_id(), 'trrocket_premium_hints', array_values( array_unique( $seen ) ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=translate-rocket' ) );
		exit;
	}
}
