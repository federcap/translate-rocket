<?php
/**
 * «Use the WordPress key»: the offer, the button behind it and the notice when that key goes away.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Providers\WordPressAiProvider as Engine;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (1.9.1): nothing is switched on without a press of the button.
 */
class WordPressKey {

	const ACTION = 'trrocket_wpai';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	public static function on(): bool {
		return ! empty( Settings::get()['providers'][ Engine::ID ]['on'] );
	}

	/** Who pays and where the texts go, in one sentence. */
	public static function terms( string $connector ): string {
		/* translators: %1$s: AI provider name, e.g. OpenAI. */
		return sprintf( __( 'Your texts go to %1$s, only when a translation is made, and your account at %1$s pays for them.', 'translate-rocket' ), Engine::name( $connector ) );
	}

	/**
	 * The keys worth offering: those of a provider that is not already set up here with its own key.
	 *
	 * @return array<string,string>
	 */
	public static function offers(): array {
		if ( self::on() ) {
			return array();
		}
		$p   = (array) ( Settings::get()['providers'] ?? array() );
		$out = Engine::available();
		foreach ( $out as $id => $name ) {
			$ours = Engine::SAME_AS[ $id ] ?? '';
			if ( '' !== $ours && '' !== trim( (string) ( $p[ $ours ]['api_key'] ?? '' ) ) ) {
				unset( $out[ $id ] );
			}
		}
		return $out;
	}

	/**
	 * Settings with the engine switched on, first in the order. The engines already set up stay as a fallback.
	 *
	 * @param array<string,mixed> $settings  Settings.
	 * @param string              $connector Connector id.
	 * @return array<string,mixed>
	 */
	public static function switch_on( array $settings, string $connector ): array {
		$settings['providers'][ Engine::ID ] = array(
			'on'        => 1,
			'connector' => $connector,
			'model'     => '',
		);
		$settings['active_provider']         = Engine::ID;
		if ( ! empty( $settings['provider_order'] ) ) {
			$settings['provider_order'] = array_values( array_unique( array_merge( array( Engine::ID ), (array) $settings['provider_order'] ) ) );
		}
		delete_transient( 'trrocket_provider_down_' . Engine::ID );
		delete_transient( 'trrocket_provider_down_ack_' . Engine::ID );
		return $settings;
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'translate-rocket' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$settings  = Settings::get();
		$connector = isset( $_POST['connector'] ) ? sanitize_text_field( wp_unslash( $_POST['connector'] ) ) : '';
		if ( ! empty( $_POST['stop'] ) ) {
			unset( $settings['providers'][ Engine::ID ] );
			$settings['provider_order'] = array_values( array_diff( (array) ( $settings['provider_order'] ?? array() ), array( Engine::ID ) ) );
			if ( Engine::ID === ( $settings['active_provider'] ?? '' ) ) {
				$settings['active_provider'] = (string) ( $settings['provider_order'][0] ?? '' );
			}
			Settings::update( $settings );
			delete_transient( 'trrocket_provider_down_' . Engine::ID );
			$say = 'stop';
		} elseif ( isset( Engine::available()[ $connector ] ) ) {
			Settings::update( self::switch_on( $settings, $connector ) );
			$say = 'on';
		} else {
			$say = 'none';
		}
		wp_safe_redirect( admin_url( 'admin.php?page=translate-rocket-ai&trr_wpai=' . $say . ( 'on' === $say ? '#trr-prov-' . Engine::ID : '' ) ) );
		exit;
	}

	/** What just happened, then the offer when there is one. Outside the settings form: it has its own. */
	public static function box(): void {
		$said = isset( $_GET['trr_wpai'] ) ? sanitize_key( $_GET['trr_wpai'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$say  = array(
			'on'   => array( 'success', __( 'Done: TranslateRocket now translates with the key saved in WordPress. Press «Test this text» below to try it.', 'translate-rocket' ) ),
			'stop' => array( 'success', __( 'TranslateRocket no longer uses the WordPress key. The key is still saved in WordPress.', 'translate-rocket' ) ),
			'none' => array( 'error', __( 'No key ready to use was found in WordPress. Add one in Settings → Connectors.', 'translate-rocket' ) ),
		);
		if ( isset( $say[ $said ] ) && ( 'on' === $said ) === self::on() ) {
			echo '<div class="notice notice-' . esc_attr( $say[ $said ][0] ) . ' is-dismissible"><p>' . esc_html( $say[ $said ][1] ) . '</p></div>';
		}
		if ( self::on() ) {
			// The «Stop» button of the engine's card belongs to this form: the card is inside the settings form.
			?>
			<form method="post" id="trr-wpai-stop" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="stop" value="1">
				<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
			</form>
			<?php
			return;
		}
		$offers = self::offers();
		if ( ! $offers ) {
			return;
		}
		$first = (string) array_key_first( $offers );
		$name  = array_shift( $offers );
		?>
		<div class="trrocket-card trr-wpai" id="trr-wpai">
			<h2><?php esc_html_e( 'You already have an AI key in WordPress', 'translate-rocket' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
				<p>
				<?php
				/* translators: %s: AI provider name, e.g. OpenAI. */
				echo esc_html( sprintf( __( 'TranslateRocket can translate with the %s key saved in Settings → Connectors. There is nothing to copy.', 'translate-rocket' ), $name ) );
				?>
				</p>
				<p class="trr-wpai-terms"><?php echo esc_html( self::terms( $first ) ); ?></p>
				<p><button type="submit" class="button button-primary trr-wpai-go" name="connector" value="<?php echo esc_attr( $first ); ?>"><?php esc_html_e( 'Use the WordPress key', 'translate-rocket' ); ?></button></p>
				<?php if ( $offers ) : ?>
					<div class="trr-adv trr-wpai-more">
						<p class="description"><?php esc_html_e( 'Or use another key saved in WordPress. Your texts then go to that provider, and your account there pays.', 'translate-rocket' ); ?></p>
						<p class="trr-wpai-others">
							<?php foreach ( $offers as $id => $other ) : ?>
								<button type="submit" class="button" name="connector" value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $other ); ?></button>
							<?php endforeach; ?>
						</p>
					</div>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'The key stays in WordPress: TranslateRocket never reads, copies or shows it.', 'translate-rocket' ); ?></p>
			</form>
		</div>
		<?php
	}

	/** The key was there and is not any more: said on our own screens, with the two ways out. */
	public function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'translate-rocket' ) || ! current_user_can( 'manage_options' ) || ! self::on() || \TranslateRocket\Providers\Registry::switched_off( Engine::ID ) ) {
			return;
		}
		$connector = (string) ( Settings::get()['providers'][ Engine::ID ]['connector'] ?? '' );
		$why       = Engine::problem( $connector );
		if ( '' === $why ) {
			return;
		}
		$words = array(
			'old'    => __( 'This version of WordPress has no saved AI keys: they need WordPress 7.0 or later.', 'translate-rocket' ),
			'off'    => __( 'The AI features of WordPress are switched off on this site.', 'translate-rocket' ),
			'plugin' => __( 'The plugin that connects WordPress to this provider is switched off or was removed.', 'translate-rocket' ),
			'key'    => __( 'The key is no longer in Settings → Connectors.', 'translate-rocket' ),
		);
		?>
		<div class="notice notice-warning trr-wpai-notice" data-trrocket="wpai">
			<p><strong>
			<?php
			/* translators: %s: AI provider name, e.g. OpenAI. */
			echo esc_html( sprintf( __( 'TranslateRocket cannot use the %s key of WordPress.', 'translate-rocket' ), Engine::name( $connector ) ) );
			?>
			</strong> <?php echo esc_html( $words[ $why ] ); ?><br>
			<?php esc_html_e( 'Your other engines carry on, if you have any.', 'translate-rocket' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trr-wpai-ways">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="stop" value="1">
				<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
				<?php if ( 'plugin' === $why ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Open Plugins', 'translate-rocket' ); ?></a>
				<?php elseif ( 'key' === $why ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>"><?php esc_html_e( 'Open Connectors', 'translate-rocket' ); ?></a>
				<?php endif; ?>
				<button type="submit" class="button"><?php esc_html_e( 'Stop using the WordPress key', 'translate-rocket' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * The card of the engine on AI Translation: the way out and, in the Advanced view, which key.
	 *
	 * @param array<string,mixed> $conf Saved settings of the engine.
	 */
	public static function card_rows( array $conf ): void {
		$cur  = (string) ( $conf['connector'] ?? '' );
		$keys = Engine::available() + array( $cur => Engine::name( $cur ) );
		?>
		<p class="trr-wpai-stop"><button type="submit" class="button button-small" form="trr-wpai-stop"><?php esc_html_e( 'Stop using the WordPress key', 'translate-rocket' ); ?></button></p>
		<?php if ( count( $keys ) > 1 ) : ?>
			<p class="trr-adv trr-wpai-key"><label><strong><?php esc_html_e( 'Key to use', 'translate-rocket' ); ?></strong><br>
				<select name="providers[<?php echo esc_attr( Engine::ID ); ?>][connector]">
					<?php foreach ( $keys as $id => $name ) : ?>
						<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( (string) $id, $cur ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select></label></p>
			<?php
		endif;
	}

	/**
	 * Save the key and the model chosen in the card.
	 *
	 * @param array<string,mixed> $conf   Saved settings of the engine.
	 * @param array<string,mixed> $posted What the form sent for it (unslashed).
	 * @return array<string,mixed>
	 */
	public static function save( array $conf, array $posted ): array {
		if ( isset( $posted['model'] ) && is_string( $posted['model'] ) ) {
			$conf['model'] = sanitize_text_field( $posted['model'] );
		}
		$new = isset( $posted['connector'] ) && is_string( $posted['connector'] ) ? sanitize_text_field( $posted['connector'] ) : '';
		if ( '' !== $new && $new !== (string) ( $conf['connector'] ?? '' ) && isset( Engine::available()[ $new ] ) ) {
			$conf['connector'] = $new;
			$conf['model']     = ''; // the model of one provider does not exist at another
		}
		return $conf;
	}
}
