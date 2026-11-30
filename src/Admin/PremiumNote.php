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
			<p class="trr-premium-note-free"><?php esc_html_e( 'Nothing is taken away from this plugin: it stays free, with everything it has today.', 'translate-rocket' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( self::URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Premium', 'translate-rocket' ); ?> ↗</a></p>
		</div>
		<?php
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_trrocket_premium_hint', array( $this, 'hide_hint' ) );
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
		if ( 'switcher' !== $where && LabsPromo::installed() ) {
			return;
		}
		if ( in_array( $where, (array) get_user_meta( get_current_user_id(), 'trrocket_premium_hints', true ), true ) ) {
			return;
		}
		$lines = array(
			'list'        => __( 'Working with a translator or an agency? With Premium you send them a secret link: no account, only the pages you choose, and nothing goes online before you approve it.', 'translate-rocket' ),
			'switcher'    => __( 'With Premium each language can have its own domain: mysite.de instead of mysite.com/de/.', 'translate-rocket' ),
			'diagnostics' => __( 'With Premium you can give support a temporary access that opens only the translation tools and keeps a log of every visit: no password to share.', 'translate-rocket' ),
		);
		if ( ! isset( $lines[ $where ] ) ) {
			return;
		}
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=trrocket_premium_hint&hint=' . $where ), 'trrocket_premium_hint' );
		echo '<p class="trr-premium-hint"><span>' . esc_html( $lines[ $where ] ) . ' <a href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Premium', 'translate-rocket' ) . ' ↗</a></span>';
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
		if ( in_array( $hint, array( 'list', 'switcher', 'diagnostics' ), true ) ) {
			$seen   = array_filter( (array) get_user_meta( get_current_user_id(), 'trrocket_premium_hints', true ) );
			$seen[] = $hint;
			update_user_meta( get_current_user_id(), 'trrocket_premium_hints', array_values( array_unique( $seen ) ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=translate-rocket' ) );
		exit;
	}
}
