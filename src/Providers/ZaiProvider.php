<?php
/**
 * Z.ai (GLM models), with the owner's own key.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * 24/12/2026: OpenAI-compatible chat completions (docs.z.ai). GLM-4.7-Flash is on the price list as «Free»; the free
 * models take one request at a time, so the requests of this site queue behind a database lock. When Z.ai asks to slow
 * down, one short wait and one more try, then a rest: never a loop. A paid model is used only when the owner chose it
 * (see ModelWatch::pick()). The thinking of the model, on by default, is switched off: a translation does not need it.
 */
class ZaiProvider extends OpenAiCompatProvider {

	const ID   = 'zai';
	const BASE = 'https://api.z.ai/api/paas/v4';

	/** The models the price list gives as free. The first one is the default. */
	const FREE_MODELS = array( 'glm-4.7-flash', 'glm-4.5-flash' );

	/** Seconds a request waits for the one before it. */
	const QUEUE = 8;

	/** Seconds of rest after a second «slow down». */
	const REST = 30;

	/** Their codes for a share of time already used: asked again after an hour. */
	const USED_UP = array( '1308', '1310', '1316', '1317', '1318', '1319', '1320', '1321' );

	/** Their codes for a key or a plan that will not work until the owner does something. */
	const ACCOUNT = array( '1113', '1220', '1309', '1311', '1313', '1314', '1315' );

	/**
	 * Is this engine offered? Not yet: it waits for a trial with a real key. Until then it is in no list, no menu and
	 * no request leaves for Z.ai, unless the site sets TRROCKET_ZAI to true in wp-config.php.
	 */
	public static function offered(): bool {
		return defined( 'TRROCKET_ZAI' ) && TRROCKET_ZAI;
	}

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Z.ai';
	}

	protected function base(): string {
		return self::BASE;
	}

	protected function default_model(): string {
		return self::FREE_MODELS[0];
	}

	/** Is this model free on their price list? An empty name is the default one. */
	public static function is_free( string $model ): bool {
		return '' === trim( $model ) || in_array( strtolower( trim( $model ) ), self::FREE_MODELS, true );
	}

	/** The owner chose a model that is billed. */
	public function paid(): bool {
		return ! self::is_free( $this->model() );
	}

	protected function extra( string $model ): array {
		return array( 'thinking' => array( 'type' => 'disabled' ) );
	}

	protected function model_ok( string $id ): bool {
		// Text models only: no pictures, video, speech or documents.
		return (bool) preg_match( '/^glm-/i', $id ) && ! preg_match( '/^glm-[\d.]+v|image|video|audio|asr|tts|ocr|voice|embedding|rerank/i', $id );
	}

	/** The free models first. */
	public function list_models(): array {
		$list = parent::list_models();
		return array_values( array_merge( array_intersect( self::FREE_MODELS, $list ), array_diff( $list, self::FREE_MODELS ) ) );
	}

	/**
	 * Has this model been withdrawn? Their list does not say which models are free and may leave some out, so the model
	 * itself is asked, with one word: true only when Z.ai answers that it does not exist.
	 */
	public function gone( string $model ): bool {
		$r = $this->post_patient(
			$this->base() . '/chat/completions',
			array_merge( array( 'model' => $model, 'messages' => array( array( 'role' => 'user', 'content' => 'Hi' ) ), 'max_tokens' => 5 ), $this->extra( $model ) ),
			$this->headers()
		);
		return isset( $r['error'] ) && \TranslateRocket\ModelWatch::model_gone( (string) $r['error'] );
	}

	/**
	 * One request at a time, whoever asks: a page, the background, another tab.
	 */
	protected function post_patient( string $url, array $body, array $headers ): array {
		global $wpdb;
		$lock = 'trrocket_zai_' . substr( hash( 'sha256', $this->api_key() ), 0, 24 );
		$free = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, self::QUEUE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '0' === (string) $free ) {
			return array( 'code' => 429, 'data' => array(), 'raw' => '', 'retry' => 15, 'error' => 'HTTP 429: [busy] another request of this site is still running' );
		}
		// null: a database without locks. The request goes out all the same, and Z.ai itself says if it is one too many.
		try {
			$r    = $this->send( $url, $body, $headers );
			$code = self::code( $r );
			if ( ! $this->quick && isset( $r['error'] ) ) {
				$slow = 429 === $r['code'] && ! in_array( $code, array_merge( self::USED_UP, self::ACCOUNT ), true );
				$sick = ( 0 === $r['code'] && ! preg_match( '/timed? ?out/i', $r['error'] ) ) || in_array( $r['code'], array( 500, 502, 503, 504, 520, 522, 524 ), true );
				if ( $slow || $sick ) {
					sleep( $slow ? min( 6, max( 4, (int) $r['retry'] ) ) : 2 );
					$r = $this->send( $url, $body, $headers );
				}
			}
		} finally {
			if ( '1' === (string) $free ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return self::refusal( $r );
	}

	/** Models that cannot stop thinking refuse the switch: once more without it. */
	private function send( string $url, array $body, array $headers ): array {
		$r = $this->post_json( $url, $body, $headers );
		if ( 400 === $r['code'] && isset( $body['thinking'] ) && in_array( self::code( $r ), array( '1210', '1214' ), true ) ) {
			unset( $body['thinking'] );
			$r = $this->post_json( $url, $body, $headers );
		}
		return $r;
	}

	/** Their own error code, or ''. */
	private static function code( array $r ): string {
		$e = $r['data']['error'] ?? null;
		return is_array( $e ) && isset( $e['code'] ) && is_scalar( $e['code'] ) ? (string) preg_replace( '/\D/', '', (string) $e['code'] ) : '';
	}

	/** What a refusal means for the run: a short rest, an hour, or nothing to do until the owner acts. */
	private static function refusal( array $r ): array {
		if ( ! isset( $r['error'] ) ) {
			return $r;
		}
		$code = self::code( $r );
		if ( '' !== $code ) {
			$r['error'] = (string) preg_replace( '/^HTTP (\d+): /', 'HTTP $1: [' . $code . '] ', $r['error'] );
		}
		if ( in_array( $code, self::ACCOUNT, true ) ) {
			$r['retry']  = 0;
			$r['error'] .= ' [engine-stop]';
		} elseif ( in_array( $code, self::USED_UP, true ) ) {
			$r['until'] = time() + HOUR_IN_SECONDS;
		} elseif ( 429 === $r['code'] ) {
			$r['retry'] = max( (int) $r['retry'], self::REST );
		} elseif ( '1301' === $code ) {
			$r['error'] .= ' (safety filter)';
		}
		return $r;
	}

	/**
	 * Their refusals in plain words, or '' when the usual sentences are right.
	 *
	 * @param string $raw The error as this class reports it.
	 */
	public static function plain( string $raw ): string {
		if ( ! preg_match( '/^Z\.ai: HTTP \d{3}: \[(busy|\d+)\]/', $raw, $m ) ) {
			return '';
		}
		if ( 'busy' === $m[1] ) {
			return __( 'Z.ai takes one request at a time, and another translation of this site is using it now. Wait a minute and try again.', 'translate-rocket' );
		}
		if ( '1113' === $m[1] ) {
			/* translators: %s: AI model name. */
			return sprintf( __( 'This Z.ai model is paid and your account has no balance. Choose the free model %s, or add credit on Z.ai.', 'translate-rocket' ), self::FREE_MODELS[0] );
		}
		if ( '1211' === $m[1] ) {
			return __( 'Z.ai does not offer this model any more, or your key cannot use it. TranslateRocket never moves you to a paid model by itself: choose a model on AI Translation.', 'translate-rocket' );
		}
		if ( in_array( $m[1], self::ACCOUNT, true ) ) {
			return __( 'Z.ai does not accept this key for this model. Use a normal API key, not one of a coding plan, and check your account on Z.ai.', 'translate-rocket' );
		}
		if ( in_array( $m[1], self::USED_UP, true ) ) {
			return __( 'The usage limit of your Z.ai account is reached. TranslateRocket asks again in an hour; meanwhile the next engine in your chain carries on, if there is one.', 'translate-rocket' );
		}
		if ( 0 === strpos( $raw, 'Z.ai: HTTP 429' ) ) {
			return __( 'Z.ai asks to slow down: its free models take one request at a time, and at busy hours it can be full. Try again in a minute; a translation already running goes on by itself after a short pause.', 'translate-rocket' );
		}
		return '';
	}
}
