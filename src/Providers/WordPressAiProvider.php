<?php
/**
 * The AI key the owner already saved in WordPress (7.0+, Settings → Connectors).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (1.9.1): translates through WordPress' own AI client, wp_ai_client_prompt(). WordPress adds the key to the
 * request by itself: this class never reads it, and only asks whether there is one. It works only after the owner
 * presses «Use the WordPress key» (providers['wpai']['on']); until then it is not configured and never used.
 */
class WordPressAiProvider extends LlmProvider {

	const ID = 'wpai';

	/** Our own engine for the same provider, by connector id: for the default model and to avoid a useless offer. */
	const SAME_AS = array(
		'openai'    => 'openai',
		'anthropic' => 'anthropic',
		'google'    => 'gemini',
	);

	/**
	 * Models that refused the «do not think first» setting, for this request.
	 *
	 * @var array<string,bool>
	 */
	private static $no_extra = array();

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return self::title( $this->connector() );
	}

	/** The connector chosen by the owner ('' = none). */
	public function connector(): string {
		return empty( $this->config['on'] ) ? '' : (string) ( $this->config['connector'] ?? '' );
	}

	/**
	 * Not the key: a word that says there is one, for the code that asks whether the engine is ready.
	 */
	protected function api_key(): string {
		return '' !== $this->connector() && '' === self::problem( $this->connector() ) ? 'wordpress' : '';
	}

	/**
	 * «WordPress key (OpenAI)».
	 *
	 * @param string $connector Connector id.
	 */
	public static function title( string $connector ): string {
		/* translators: %s: AI provider name, e.g. OpenAI. */
		return sprintf( __( 'WordPress key (%s)', 'translate-rocket' ), '' !== $connector ? self::name( $connector ) : 'AI' );
	}

	/**
	 * The provider's name as WordPress shows it.
	 *
	 * @param string $connector Connector id.
	 */
	public static function name( string $connector ): string {
		$known = array(
			'openai'    => 'OpenAI',
			'anthropic' => 'Anthropic',
			'google'    => 'Google',
		);
		if ( isset( $known[ $connector ] ) ) {
			return $known[ $connector ];
		}
		$all  = self::connectors();
		$name = isset( $all[ $connector ]['name'] ) ? trim( wp_strip_all_tags( (string) $all[ $connector ]['name'] ) ) : '';
		return '' !== $name ? $name : ucfirst( str_replace( array( '-', '_' ), ' ', $connector ) );
	}

	/**
	 * The AI connectors of WordPress that work with a key.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function connectors(): array {
		if ( ! function_exists( 'wp_get_connectors' ) || ! did_action( 'init' ) ) {
			return array();
		}
		try {
			$out = array();
			foreach ( (array) wp_get_connectors() as $id => $c ) {
				if ( is_array( $c ) && 'ai_provider' === ( $c['type'] ?? '' ) && 'api_key' === ( $c['authentication']['method'] ?? '' ) ) {
					$out[ (string) $id ] = $c;
				}
			}
			return $out;
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Why a connector cannot be used now: '' (it can), 'old' (WordPress before 7.0), 'off' (AI switched off), 'plugin'
	 * (its provider plugin is not active), 'key' (no key). No request is made and the key is not read.
	 *
	 * @param string $connector Connector id.
	 */
	public static function problem( string $connector ): string {
		if ( ! function_exists( 'wp_ai_client_prompt' ) || ! function_exists( 'wp_get_connectors' ) || ! class_exists( '\WordPress\AiClient\AiClient' ) ) {
			return 'old';
		}
		try {
			if ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) {
				return 'off';
			}
			$all      = self::connectors();
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();
			if ( ! isset( $all[ $connector ] ) || ! $registry->hasProvider( $connector ) ) {
				return 'plugin';
			}
			$active = $all[ $connector ]['plugin']['is_active'] ?? null;
			if ( is_callable( $active ) && ! call_user_func( $active ) ) {
				return 'plugin';
			}
			return null === $registry->getProviderRequestAuthentication( $connector ) ? 'key' : '';
		} catch ( \Throwable $e ) {
			return 'plugin';
		}
	}

	/**
	 * The connectors ready to translate, best known first: id => name.
	 *
	 * @return array<string,string>
	 */
	public static function available(): array {
		$out = array();
		$ids = array_keys( self::connectors() );
		foreach ( array_unique( array_merge( array_intersect( array_keys( self::SAME_AS ), $ids ), $ids ) ) as $id ) {
			if ( '' === self::problem( (string) $id ) ) {
				$out[ (string) $id ] = self::name( (string) $id );
			}
		}
		return $out;
	}

	/** Quality of the engine, on the scale of the engine menu ('' = not known). */
	public static function quality(): string {
		$c = (string) ( \TranslateRocket\Settings::get()['providers'][ self::ID ]['connector'] ?? '' );
		return isset( self::SAME_AS[ $c ] ) ? 'excellent' : '';
	}

	protected function chat( string $prompt ): TranslationResult {
		$connector = $this->connector();
		$ours      = self::SAME_AS[ $connector ] ?? '';
		$model     = $this->model();
		$model     = '' !== $model ? $model : ( '' !== $ours ? \TranslateRocket\ModelWatch::recommended( $ours ) : '' );
		// Same as our own OpenAI and Claude engines: a model that thinks first is slower and dearer, and a translation
		// does not need it.
		$extra = array();
		if ( 'openai' === $connector && preg_match( '/^gpt-6/i', $model ) ) {
			$extra = array( 'reasoning' => array( 'effort' => 'none' ) );
		} elseif ( 'anthropic' === $connector && preg_match( '/^claude-haiku-5/i', $model ) ) {
			$extra = array( 'thinking' => array( 'type' => 'disabled' ) );
		}
		if ( isset( self::$no_extra[ $model ] ) ) {
			$extra = array();
		}

		$attempts = $this->quick ? 1 : 3;
		for ( $i = 1; $i <= $attempts; $i++ ) {
			$text = $this->ask( $prompt, $connector, $model, $extra );
			if ( is_wp_error( $text ) && $extra && 'prompt_client_error' === $text->get_error_code() && preg_match( '/reasoning|thinking|effort/i', $text->get_error_message() ) ) {
				self::$no_extra[ $model ] = true;
				$extra                    = array();
				$text                     = $this->ask( $prompt, $connector, $model, $extra );
			}
			if ( ! is_wp_error( $text ) ) {
				return '' !== trim( $text ) ? TranslationResult::ok( array( $text ) ) : TranslationResult::fail( $this->unreadable( '' ) );
			}
			$message = self::clean( $text->get_error_message() );
			$status  = (int) ( ( (array) $text->get_error_data() )['status'] ?? 0 );
			$wait    = $i;
			switch ( $text->get_error_code() ) {
				case 'prompt_prevented':
					return TranslationResult::fail( __( 'WordPress blocked this AI request: its AI features are switched off, or another plugin does not allow it.', 'translate-rocket' ) );
				case 'prompt_token_limit_reached':
					return TranslationResult::fail( $this->label() . ': HTTP 413: request too large: ' . $message );
				case 'prompt_invalid_argument':
					// WordPress answers «no models found» also when the provider refused the key or did not answer.
					return TranslationResult::fail( $this->label() . ': ' . $this->list_error( $connector, $message ) );
				case 'prompt_network_error':
					$error = $message;
					$again = ! preg_match( '/curl error 28|timed out/i', $message );
					break;
				case 'prompt_client_error':
				case 'prompt_upstream_server_error':
					$error = 'HTTP ' . $status . ': ' . $message;
					$again = in_array( $status, array( 429, 500, 502, 503, 504, 520, 522, 524 ), true ) && ! preg_match( '/insufficient_quota|exceeded your current quota/i', $message );
					if ( 429 === $status && preg_match( '/try again in\s+(?:(\d+)m)?\s*(\d+(?:\.\d+)?)(ms|s)\b/i', $message, $m ) ) {
						$secs = (float) $m[2] / ( 'ms' === strtolower( $m[3] ) ? 1000 : 1 ) + 60 * (int) $m[1];
						$wait = $secs > 0 && $secs <= 12 ? $secs + 0.3 : $i;
					}
					break;
				default:
					return TranslationResult::fail( $this->unreadable( $message ) );
			}
			if ( ! $again || $i === $attempts ) {
				return TranslationResult::fail( $this->label() . ': ' . $error );
			}
			usleep( (int) ( $wait * 1000000 ) );
		}
		return TranslationResult::fail( $this->unreadable( '' ) );
	}

	/**
	 * One request through WordPress.
	 *
	 * @param array<string,mixed> $extra Settings of the provider sent with the request.
	 * @return string|\WP_Error
	 */
	private function ask( string $prompt, string $connector, string $model, array $extra ) {
		try {
			$b = wp_ai_client_prompt( $prompt )->using_provider( $connector );
			if ( '' !== $model ) {
				$b = $b->using_model_preference( $model ); // a preference: a model that is gone does not stop the job
			}
			if ( $extra && class_exists( '\WordPress\AiClient\Providers\Models\DTO\ModelConfig' ) ) {
				$b = $b->using_model_config( \WordPress\AiClient\Providers\Models\DTO\ModelConfig::fromArray( array( 'customOptions' => $extra ) ) );
			}
			if ( class_exists( '\WordPress\AiClient\Providers\Http\DTO\RequestOptions' ) ) {
				$b = $b->using_request_options( \WordPress\AiClient\Providers\Http\DTO\RequestOptions::fromArray( array( 'timeout' => $this->quick ? 25.0 : 60.0 ) ) );
			}
			$r = $b->generate_text();
			return is_wp_error( $r ) ? $r : (string) $r;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'prompt_builder_error', $e->getMessage() );
		}
	}

	/**
	 * The model list of the provider, asked through WordPress. Throws what the provider answered when it is not a list.
	 *
	 * @return array<int,object>
	 */
	private static function directory( string $connector ): array {
		$class = \WordPress\AiClient\AiClient::defaultRegistry()->getProviderClassName( $connector );
		return (array) $class::modelMetadataDirectory()->listModelMetadata();
	}

	/** What is behind «no models found»: the real answer of the provider, when there is one. */
	private function list_error( string $connector, string $message ): string {
		try {
			self::directory( $connector );
		} catch ( \Throwable $e ) {
			return self::thrown( $e );
		}
		return 'HTTP 404: model not found: ' . $message;
	}

	private static function thrown( \Throwable $e ): string {
		$code = (int) $e->getCode();
		return ( $code >= 300 && $code < 600 ? 'HTTP ' . $code . ': ' : '' ) . self::clean( $e->getMessage() );
	}

	/**
	 * @return string[]
	 */
	public function list_models(): array {
		$this->models_error = '';
		$this->models_raw   = '';
		$out                = array();
		if ( ! $this->is_configured() ) {
			return $out;
		}
		try {
			foreach ( self::directory( $this->connector() ) as $m ) {
				$text = false;
				foreach ( $m->getSupportedCapabilities() as $cap ) {
					$text = $text || $cap->isTextGeneration();
				}
				if ( $text && ! preg_match( '/image|tts|audio|realtime|transcribe|embedding|moderation/i', $m->getId() ) ) {
					$out[] = (string) $m->getId();
				}
			}
		} catch ( \Throwable $e ) {
			$this->models_raw   = self::thrown( $e );
			$this->models_error = preg_match( '/^HTTP (\d{3})/', $this->models_raw, $c ) ? 'http-' . $c[1] : 'net';
		}
		return $out;
	}

	/**
	 * Some providers quote part of the key in their errors: nothing that looks like one is shown or logged.
	 */
	private static function clean( string $message ): string {
		$message = (string) preg_replace( '/\b(?:sk|rk|pk|xai|gsk)-[^\s"\',]{4,}|\bAIza[^\s"\',]{4,}|\b[A-Za-z0-9_\-]{32,}\b/', '[key removed]', $message );
		$message = (string) preg_replace( '/([?&](?:key|api_key|token)=)[^&\s"\']+/i', '$1[key removed]', $message );
		return substr( trim( $message ), 0, 300 );
	}
}
