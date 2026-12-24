<?php
/**
 * The card of «Your own AI server» on AI Translation.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Providers\OwnServerProvider as Engine;
use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Address, optional key, model from the server's own list, how long to wait, «Test the connection». On a network of
 * sites only a network administrator sees and changes them: the address is asked from the server of the whole network.
 */
class OwnServerCard {

	const ACTION = 'trrocket_own_test';

	public static function boot(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'test' ) );
	}

	/** Where the reason of a refused address waits for the next page. */
	private static function note_key(): string {
		return 'trrocket_own_no_' . get_current_user_id();
	}

	/**
	 * Save what the card sent.
	 *
	 * @param array<string,mixed> $conf   Saved settings of the engine.
	 * @param array<string,mixed> $posted What the form sent for it (unslashed).
	 * @return array<string,mixed>
	 */
	public static function save( array $conf, array $posted ): array {
		if ( ! Engine::can_manage() || ! isset( $posted['address'] ) || ! is_string( $posted['address'] ) ) {
			return $conf;
		}
		$text  = static function ( string $k ) use ( $posted ): string {
			return isset( $posted[ $k ] ) && is_string( $posted[ $k ] ) ? sanitize_text_field( $posted[ $k ] ) : '';
		};
		$clean = Engine::clean_address( $text( 'address' ) );
		if ( in_array( $clean['error'], array( 'address', 'forbidden' ), true ) ) {
			// Refused: the address saved before stays, and the card says why.
			set_transient( self::note_key(), $clean['error'], 5 * MINUTE_IN_SECONDS );
		} else {
			$conf['address'] = $clean['url'];
		}
		$conf['api_key'] = $text( 'api_key' );
		$conf['model']   = $text( 'model' );
		$wait            = (int) $text( 'wait' );
		$conf['wait']    = in_array( $wait, Engine::WAITS, true ) ? $wait : Engine::WAITS[1];
		// The owner has just looked after it: an old «unavailable» notice says nothing any more.
		delete_transient( 'trrocket_provider_down_' . Engine::ID );
		delete_transient( 'trrocket_provider_down_ack_' . Engine::ID );
		return $conf;
	}

	/** «Test the connection»: the saved address, never one from the request. */
	public static function test(): void {
		check_ajax_referer( 'trrocket_models' );
		if ( ! Engine::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'translate-rocket' ) ), 403 );
		}
		$conf = (array) ( Settings::get()['providers'][ Engine::ID ] ?? array() );
		if ( '' === (string) ( $conf['address'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'Write the address of the server and save first.', 'translate-rocket' ) ) );
		}
		$engine = new Engine( $conf );
		$look   = $engine->look();
		if ( '' !== $look['error'] ) {
			wp_send_json_error( array( 'message' => Engine::plain( $look['error'] ), 'detail' => trim( (string) preg_replace( '/\s*\[(own-[a-z]+|engine-stop)\]/', '', $look['error'] ) ) ) );
		}
		if ( empty( $look['models'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The server answers, but it has no model for text yet. Download one in the AI program (Ollama: «ollama pull» and the name; LM Studio: the search page), then test again.', 'translate-rocket' ) ) );
		}
		$n     = count( $look['models'] );
		$model = $engine->chosen_model();
		$ok    = in_array( $model, $look['models'], true );
		if ( '' === $model ) {
			/* translators: %d: number of AI models. */
			$say = sprintf( _n( 'The server answers and has %d model. Choose it below and save.', 'The server answers and has %d models. Choose one below and save.', $n, 'translate-rocket' ), $n );
		} elseif ( ! $ok ) {
			/* translators: %s: AI model name. */
			$say = sprintf( __( 'The server answers, but it does not have the model %s any more. Choose another one below and save.', 'translate-rocket' ), $model );
		} else {
			/* translators: %s: AI model name. */
			$say = sprintf( __( 'The server answers and has the model %s. Press «Test this text» to try a translation: the first one can take a minute, while the model is loaded.', 'translate-rocket' ), $model );
		}
		wp_send_json_success(
			array(
				'message' => $say,
				'ready'   => $ok,
				'models'  => $look['models'],
				'warn'    => $engine->in_the_clear() ? __( 'Careful: this address is on the Internet and starts with http, so your texts and your key travel without encryption. Use https.', 'translate-rocket' ) : '',
			)
		);
	}

	/**
	 * The rows of the card.
	 *
	 * @param array<string,mixed> $conf Saved settings of the engine.
	 */
	public static function rows( array $conf ): void {
		$name = 'providers[' . Engine::ID . ']';
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'How it works', 'translate-rocket' ); ?></th>
			<td>
				<p class="description"><?php esc_html_e( 'Translates with an AI program on a computer of yours: Ollama, LM Studio, vLLM, llama.cpp or another one that speaks the OpenAI format. Your texts go to that computer and nowhere else.', 'translate-rocket' ); ?></p>
				<p class="description trr-own-reach"><strong><?php esc_html_e( 'Your website must be able to reach that computer.', 'translate-rocket' ); ?></strong> <?php esc_html_e( 'It works when both are on the same machine or on the same network. If your website is at a hosting company and the AI is on your computer at home, it does not work without extra setup.', 'translate-rocket' ); ?></p>
				<?php Guides::engine( Engine::ID ); ?>
			</td>
		</tr>
		<?php if ( ! Engine::can_manage() ) : ?>
			<tr><th scope="row"><?php esc_html_e( 'Address of the server', 'translate-rocket' ); ?></th>
			<td><p class="description trr-own-locked"><?php echo esc_html( '' !== (string) ( $conf['address'] ?? '' ) ? __( 'Set by the administrator of the network. Only they can change it.', 'translate-rocket' ) : __( 'Not set. On a network of sites only the administrator of the network can set it.', 'translate-rocket' ) ); ?></p></td></tr>
			<?php
			return;
		endif;
		$refused = (string) get_transient( self::note_key() );
		if ( '' !== $refused ) {
			delete_transient( self::note_key() );
		}
		$model = (string) ( $conf['model'] ?? '' );
		$wait  = (int) ( $conf['wait'] ?? Engine::WAITS[1] );
		?>
		<tr>
			<th scope="row"><label for="trr-own-address"><?php esc_html_e( 'Address of the server', 'translate-rocket' ); ?></label></th>
			<td>
				<input type="text" inputmode="url" id="trr-own-address" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="http://localhost:11434/v1" name="<?php echo esc_attr( $name ); ?>[address]" value="<?php echo esc_attr( (string) ( $conf['address'] ?? '' ) ); ?>" />
				<?php if ( '' !== $refused ) : ?>
					<p class="trr-own-msg is-bad" role="alert"><?php echo esc_html( __( 'The address was not saved.', 'translate-rocket' ) . ' ' . Engine::plain( '[own-' . $refused . ']' ) ); ?></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'On the same machine as the website:', 'translate-rocket' ); ?> Ollama <code>http://localhost:11434/v1</code>, LM Studio <code>http://localhost:1234/v1</code>.<br><?php esc_html_e( 'On another computer of the same network, its address in place of «localhost»:', 'translate-rocket' ); ?> <code>http://192.168.1.20:11434/v1</code></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="trr-own-key"><?php esc_html_e( 'Key (only if the server asks for one)', 'translate-rocket' ); ?></label></th>
			<td>
				<input type="password" id="trr-own-key" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $name ); ?>[api_key]" value="<?php echo esc_attr( (string) ( $conf['api_key'] ?? '' ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Ollama and LM Studio normally have none: leave it empty.', 'translate-rocket' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="trr-own-model"><?php esc_html_e( 'Model', 'translate-rocket' ); ?></label></th>
			<td>
				<p class="trr-own-try"><button type="button" class="button trr-own-test" data-nonce="<?php echo esc_attr( wp_create_nonce( 'trrocket_models' ) ); ?>" data-wait="<?php esc_attr_e( 'Asking the server…', 'translate-rocket' ); ?>" data-save="<?php esc_attr_e( 'The address or the key changed: save first, the test uses what is saved.', 'translate-rocket' ); ?>" data-fail="<?php esc_attr_e( 'The test did not finish. Reload the page and try again.', 'translate-rocket' ); ?>" data-details="<?php esc_attr_e( 'Technical details', 'translate-rocket' ); ?>"><?php esc_html_e( 'Test the connection', 'translate-rocket' ); ?></button></p>
				<p class="trr-own-msg" role="status" aria-live="polite" hidden></p>
				<select id="trr-own-model" name="<?php echo esc_attr( $name ); ?>[model]" data-pick="<?php esc_attr_e( '— pick a model —', 'translate-rocket' ); ?>">
					<option value=""><?php esc_html_e( '— pick a model —', 'translate-rocket' ); ?></option>
					<?php if ( '' !== $model ) : ?>
						<option value="<?php echo esc_attr( $model ); ?>" selected><?php echo esc_html( $model ); ?></option>
					<?php endif; ?>
				</select>
				<p class="description"><?php esc_html_e( 'The list comes from the server: save the address, press «Test the connection», choose a model and save again.', 'translate-rocket' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="trr-own-wait"><?php esc_html_e( 'Longest wait for an answer', 'translate-rocket' ); ?></label></th>
			<td>
				<select id="trr-own-wait" name="<?php echo esc_attr( $name ); ?>[wait]">
					<?php foreach ( Engine::WAITS as $s ) : ?>
						<option value="<?php echo (int) $s; ?>" <?php selected( $s, $wait ); ?>><?php /* translators: %d: number of minutes. */ echo esc_html( sprintf( _n( '%d minute', '%d minutes', (int) ( $s / 60 ), 'translate-rocket' ), (int) ( $s / 60 ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'A computer without a powerful graphics card needs time. TranslateRocket sends five sentences at a time.', 'translate-rocket' ); ?></p>
			</td>
		</tr>
		<?php
	}
}
