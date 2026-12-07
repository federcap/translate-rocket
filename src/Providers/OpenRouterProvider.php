<?php
/**
 * OpenRouter — the free models, with the owner's own key.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Models whose name ends in «:free» cost nothing (about 50 requests a day without credit)
 * and are often busy: the chosen one is tried first, then a few others.
 */
class OpenRouterProvider extends OpenAiCompatProvider {

	// 22/10/2026 (prova con 12 frasi in it/de/ja): minimax flash risponde in 6-24 s e traduce bene; nemotron ultra è il
	// migliore ma lento (20-60 s); nemotron super dava 404 dal fornitore, llama 3.3 :free non c'è più.
	// 5/11/2026: minimax-m3.1-flash:free is gone from OpenRouter (every step first met a 404). Gemma 4 first; the live
	// catalogue (live_free()) now drops any model OpenRouter removes, so the next removal does not cost a request.
	const FREE_MODELS = array( 'google/gemma-4-31b-it:free', 'nvidia/nemotron-3-ultra-550b-a55b:free', 'google/gemma-4-26b-a4b-it:free' );

	public function id(): string {
		return 'openrouter';
	}

	public function label(): string {
		return 'OpenRouter';
	}

	protected function base(): string {
		return 'https://openrouter.ai/api/v1';
	}

	protected function default_model(): string {
		return self::FREE_MODELS[0];
	}

	protected function headers(): array {
		return array( 'Authorization' => 'Bearer ' . $this->api_key(), 'HTTP-Referer' => 'https://translaterocket.com', 'X-Title' => 'TranslateRocket' );
	}

	protected function models_to_try(): array {
		$scelto = $this->model();
		$tutti  = array_values( array_unique( array_merge( '' !== $scelto ? array( $scelto ) : array(), self::FREE_MODELS ) ) );
		$vivi   = self::live_free();
		if ( empty( $vivi ) ) {
			return $tutti; // the catalogue did not answer: try them all, as before
		}
		$restano = array_values( array_filter( $tutti, static fn( $m ) => ':free' !== substr( $m, -5 ) || in_array( $m, $vivi, true ) ) );
		return $restano ? $restano : $tutti;
	}

	/**
	 * Today's ceiling of free-model requests for the saved key (1.8.75, ticket #42). OpenRouter gives 50 a day to an
	 * account that never bought 10 credits and 1,000 to one that did; GET /api/v1/key tells which, in
	 * free_model_daily_requests.limit. Asked at most every 12 hours (every hour after a failure), only from the
	 * dashboard, cron, AJAX or the command line — never while a visitor's page is built. Anything unexpected keeps $base.
	 *
	 * @param int $base The ceiling to use when OpenRouter does not say.
	 */
	public static function daily_limit( int $base ): int {
		$key = trim( (string) ( \TranslateRocket\Settings::get()['providers']['openrouter']['api_key'] ?? '' ) );
		if ( '' === $key ) {
			return $base;
		}
		$segno = substr( hash( 'sha256', $key ), 0, 12 ); // a new key is asked again; the key itself is never stored here
		$c     = get_transient( 'trrocket_or_limit' );
		if ( is_array( $c ) && ( $c['k'] ?? '' ) === $segno ) {
			return (int) ( $c['n'] ?? 0 ) > 0 ? (int) $c['n'] : $base;
		}
		if ( ! ( is_admin() || wp_doing_cron() || wp_doing_ajax() || 'cli' === PHP_SAPI ) ) {
			return $base;
		}
		$r = wp_remote_get(
			'https://openrouter.ai/api/v1/key',
			array(
				'timeout'    => 6,
				'headers'    => array( 'Authorization' => 'Bearer ' . $key ),
				'user-agent' => 'TranslateRocket (+https://translaterocket.com)',
			)
		);
		$n = 0;
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
			$n = (int) ( $j['data']['free_model_daily_requests']['limit'] ?? 0 );
		}
		set_transient( 'trrocket_or_limit', array( 'k' => $segno, 'n' => $n ), $n > 0 ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $n > 0 ? $n : $base;
	}

	/**
	 * The free models OpenRouter lists today (public catalogue, no key), kept for a day; [] when it cannot be read.
	 *
	 * @return string[]
	 */
	public static function live_free(): array {
		$c = get_transient( 'trrocket_or_free' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$c = array();
		$r = wp_remote_get( 'https://openrouter.ai/api/v1/models', array( 'timeout' => 8, 'user-agent' => 'TranslateRocket (+https://translaterocket.com)' ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
			foreach ( (array) ( $d['data'] ?? array() ) as $m ) {
				$id = is_array( $m ) ? (string) ( $m['id'] ?? '' ) : '';
				if ( ':free' === substr( $id, -5 ) ) {
					$c[] = $id;
				}
			}
		}
		set_transient( 'trrocket_or_free', $c, $c ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		return $c;
	}

	protected function model_ok( string $id ): bool {
		return ':free' === substr( $id, -5 );
	}
}
