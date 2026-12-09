<?php
/**
 * «Convert to another language», on the screen of a page.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Convert;
use TranslateRocket\Languages;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The box that writes a page's translation in place of its original (see Convert).
 *
 * 9/12/2026: an Advanced function — it changes the page itself — so it shows in the Advanced
 * view only; a page already converted keeps the box in every view, because «Put the original
 * back» must always be one click away. Three steps, none of them hidden: check (nothing is
 * written), convert (asked twice), put the original back.
 */
class ConvertBox {

	const NONCE = 'trrocket_convert';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_trrocket_convert', array( $this, 'ajax' ) );
	}

	/**
	 * Whether the box belongs on this page's screen.
	 *
	 * @param mixed $post Post.
	 */
	private function wanted( $post ): bool {
		if ( ! ( $post instanceof \WP_Post ) || 'auto-draft' === $post->post_status || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( empty( Settings::get()['target_languages'] ) || \TranslateRocket\Copies::is_copy( (int) $post->ID ) ) {
			return false;
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || empty( $type->public ) || 'attachment' === $post->post_type ) {
			return false;
		}
		return ! View::simple() || null !== Convert::backup_of( (int) $post->ID );
	}

	/**
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 */
	public function add( $post_type, $post = null ): void {
		if ( ! $this->wanted( $post ) ) {
			return;
		}
		add_meta_box(
			'trrocket-convert',
			__( 'Convert to another language', 'translate-rocket' ),
			array( $this, 'render' ),
			$post_type,
			'side',
			'low'
		);
	}

	/**
	 * @param string $hook Admin page.
	 */
	public function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $this->wanted( get_post() ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'trrocket-metabox', TRROCKET_URL . 'assets/css/metabox.css', array( 'dashicons' ), \TranslateRocket\Plugin::asset_ver( 'assets/css/metabox.css' ) );
		wp_enqueue_script( 'trrocket-admin-info', TRROCKET_URL . 'assets/js/admin-info.js', array(), \TranslateRocket\Plugin::asset_ver( 'assets/js/admin-info.js' ), true );
		wp_enqueue_script( 'trrocket-convert', TRROCKET_URL . 'assets/js/convert.js', array(), \TranslateRocket\Plugin::asset_ver( 'assets/js/convert.js' ), true );
		wp_localize_script(
			'trrocket-convert',
			'TRRocketConvert',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'working'   => __( 'Working…', 'translate-rocket' ),
					'error'     => __( 'Something went wrong.', 'translate-rocket' ),
					'nothing'   => __( 'Nothing to replace yet: this page has no saved translation in this language. Translate it first, then come back.', 'translate-rocket' ),
					'kept'      => __( 'The content has markup this function cannot rewrite safely: it will stay as it is.', 'translate-rocket' ),
					'first'     => __( 'Tip: translate the page first, so nothing is left behind.', 'translate-rocket' ),
					'dirty'     => __( 'Save or discard your changes first: the editor would write the old text back.', 'translate-rocket' ),
					'sure'      => __( 'Replace the original text of this page? A copy of the original is kept.', 'translate-rocket' ),
					'yes'       => __( 'Yes, replace the text', 'translate-rocket' ),
					'no'        => __( 'Cancel', 'translate-rocket' ),
					'undo_sure' => __( 'Put the original text back? What was written by the conversion is removed.', 'translate-rocket' ),
					'undo_yes'  => __( 'Yes, put the original back', 'translate-rocket' ),
					'undone'    => __( 'The original is back. Reloading the editor…', 'translate-rocket' ),
				),
			)
		);
	}

	/**
	 * @param \WP_Post $post Page.
	 */
	public function render( $post ): void {
		$targets = (array) Settings::get()['target_languages'];
		$backup  = Convert::backup_of( (int) $post->ID );

		echo '<div id="trr-convert" data-post="' . (int) $post->ID . '">';
		echo '<p class="description" style="margin-top:0">' . esc_html__( 'For a site that must be in ONE language: the translation is written into the page itself, in place of the original text.', 'translate-rocket' ) . ' ';
		Admin::info_static(
			__( 'Useful when you imported a template or products in another language and want this page to be in yours — not a second version of it. Only translations already saved are used (nothing is sent to a translation service now), your tags, links and images stay as they are, and a copy of the original is kept on the page: «Put the original back» restores it exactly. Texts that come from the theme, the menus or the widgets are not part of the page and are not changed here.', 'translate-rocket' ),
			Admin::doc( '/features/convert-page/' )
		);
		echo '</p>';

		if ( null !== $backup ) {
			echo '<p class="trr-convert-state" id="trr-convert-state"><span class="dashicons dashicons-yes-alt" aria-hidden="true" style="color:#00a32a"></span> ';
			printf(
				/* translators: 1: language name, 2: date. */
				esc_html__( 'Converted to %1$s on %2$s.', 'translate-rocket' ),
				'<strong>' . esc_html( Languages::label( $backup['lang'] ) ) . '</strong>',
				esc_html( wp_date( (string) get_option( 'date_format' ), $backup['time'] ) )
			);
			echo '</p>';
			echo '<p><button type="button" class="button" id="trr-convert-undo">' . esc_html__( 'Put the original back', 'translate-rocket' ) . '</button></p>';
		}

		echo '<p style="margin-bottom:6px"><label for="trr-convert-lang"><strong>' . esc_html__( 'Language to write', 'translate-rocket' ) . '</strong></label></p>';
		echo '<select id="trr-convert-lang" class="widefat">';
		foreach ( $targets as $code ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( null !== $backup && $backup['lang'] === $code, true, false ) . '>' . esc_html( Languages::label( $code ) ) . '</option>';
		}
		echo '</select>';
		echo '<p class="trr-convert-buttons" style="display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 6px">';
		echo '<button type="button" class="button" id="trr-convert-preview">' . esc_html__( 'Check what would change', 'translate-rocket' ) . '</button>';
		echo '<button type="button" class="button button-primary" id="trr-convert-go" disabled>' . esc_html__( 'Convert this page', 'translate-rocket' ) . '</button>';
		echo '</p>';
		echo '<div id="trr-convert-out" role="status" aria-live="polite" style="overflow-wrap:anywhere"></div>';

		if ( ! defined( 'TRRPREM_VERSION' ) ) {
			echo '<p class="description" style="margin-bottom:0">' . esc_html__( 'One page at a time here. The whole site in one go — products, categories, menus, widgets — is in TranslateRocket Premium.', 'translate-rocket' )
				. ' <a href="' . esc_url( Admin::doc( '/premium/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Premium', 'translate-rocket' ) . ' ↗</a></p>';
		}

		/**
		 * After the «Convert to another language» box (Premium adds its whole-site link here).
		 *
		 * @param \WP_Post $post Page.
		 */
		do_action( 'trrocket_convert_box_after', $post );
		echo '</div>';
	}

	/**
	 * Check, convert, put back.
	 */
	public function ajax(): void {
		check_ajax_referer( self::NONCE );
		$post_id = isset( $_POST['post'] ) ? (int) $_POST['post'] : 0;
		// It overwrites what is published: the site's owner only, and only on a page they may edit.
		if ( $post_id <= 0 || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'error' => __( 'Only an administrator can do this.', 'translate-rocket' ) ) );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'preview';
		$lang = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';

		if ( 'undo' === $do ) {
			$res = Convert::undo( $post_id );
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( array( 'error' => $res->get_error_message() ) );
			}
			wp_send_json_success( array( 'undone' => true ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$res = 'convert' === $do ? Convert::convert( $post_id, $lang ) : Convert::preview( $post_id, $lang );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'error' => $res->get_error_message() ) );
		}
		$n_changed = (int) $res['changed'];
		$n_missing = count( (array) $res['missing'] );
		// The sentences with their number are made here, where each language has its own plural forms.
		$words = array(
			/* translators: %d: number of texts. */
			'will'    => sprintf( _n( '%d text of this page has a translation and will be replaced.', '%d texts of this page have a translation and will be replaced.', $n_changed, 'translate-rocket' ), $n_changed ),
			/* translators: %d: number of texts. */
			'missing' => sprintf( _n( '%d text has no translation yet and will stay as it is:', '%d texts have no translation yet and will stay as they are:', $n_missing, 'translate-rocket' ), $n_missing ),
			/* translators: %d: number of texts. */
			'done'    => sprintf( _n( 'Done: %d text replaced. Reloading the editor…', 'Done: %d texts replaced. Reloading the editor…', $n_changed, 'translate-rocket' ), $n_changed ),
		);
		wp_send_json_success(
			array(
				'do'      => 'convert' === $do ? 'convert' : 'preview',
				'changed' => (int) $res['changed'],
				'missing' => array_slice( array_map( 'strval', (array) $res['missing'] ), 0, 8 ),
				'more'    => max( 0, count( (array) $res['missing'] ) - 8 ),
				'kept'    => array_values( (array) $res['kept'] ),
				'words'   => $words,
			)
		);
	}
}
