<?php
/**
 * Free AI providers that speak the OpenAI chat format (Groq, OpenRouter).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Chat completions at {base}/chat/completions, models at {base}/models.
 */
abstract class OpenAiCompatProvider extends FreeAiProvider {

	abstract protected function base(): string;

	abstract protected function default_model(): string;

	/**
	 * Extra body fields for a model (e.g. short reasoning for a reasoning model).
	 *
	 * @return array<string,mixed>
	 */
	protected function extra( string $model ): array {
		return array();
	}

	/**
	 * @return array<string,string>
	 */
	protected function headers(): array {
		return array( 'Authorization' => 'Bearer ' . $this->api_key() );
	}

	/**
	 * The models to try, the chosen one first.
	 *
	 * @return string[]
	 */
	protected function models_to_try(): array {
		return array( $this->model() ?: $this->default_model() );
	}

	/**
	 * The answer without the reasoning some models write before it (<think>…</think>, now and then without the
	 * opening mark). Only at the start: a translation that talks about such marks stays whole.
	 */
	protected static function without_thinking( string $text ): string {
		$end = stripos( $text, '</think' );
		if ( ! preg_match( '/^\s*(<think|[^\s\[{`"])/i', $text ) || ( false === $end && ! preg_match( '/^\s*<think(ing)?>/i', $text ) ) ) {
			return $text;
		}
		// Never closed: the model ran out of room while thinking, there is no answer.
		return false === $end ? '' : (string) preg_replace( '/^<\/think(ing)?>/i', '', substr( $text, $end ) );
	}

	private function ask( array $messages, int $max_tokens ): array {
		$ultimo = array( 'error' => $this->label() . ': no model answered.' );
		foreach ( $this->models_to_try() as $model ) {
			$r = $this->post_patient(
				$this->base() . '/chat/completions',
				array_merge( array( 'model' => $model, 'messages' => $messages, 'temperature' => 0.2, 'max_tokens' => $max_tokens ), $this->extra( $model ) ),
				$this->headers()
			);
			if ( isset( $r['error'] ) ) {
				$ultimo = array( 'error' => $this->label() . ': ' . $r['error'] );
				// 1.8.95 (ticket #50): «free-models-per-day» is for every free model of the account: a rest until
				// tomorrow, and no other model asked.
				if ( 429 === (int) $r['code'] && FreeUsage::used_up( $this->id(), (string) $r['raw'] ) ) {
					$ultimo['rest'] = FreeUsage::tomorrow();
					break;
				}
				// 2/11/2026 (a shop on Hostinger left «could not make it work»; the same day Groq answered «Rate limit
				// reached … tokens per minute» in bursts): a 429 that says when to come back is a short rest, not a
				// failure — the step ends now and says «goes on by itself in N seconds», instead of sleeping and
				// retrying sentence by sentence inside the request (one step took 63 s: a proxy cuts it at 60).
				if ( 429 === (int) $r['code'] && (int) $r['retry'] > 0 && false === stripos( (string) $r['raw'], 'insufficient_quota' ) ) {
					$ultimo['rest'] = time() + min( 180, max( 3, (int) $r['retry'] + 1 ) );
				}
				if ( ! empty( $r['until'] ) ) {
					$ultimo['rest'] = (int) $r['until']; // the engine knows when it is worth asking again
				}
				if ( in_array( $r['code'], array( 401, 403 ), true ) ) {
					break; // the key: another model would not help
				}
				continue;
			}
			FreeUsage::add( $this->id(), (float) ( $r['data']['usage']['total_tokens'] ?? 0 ), 0 );
			$testo = $r['data']['choices'][0]['message']['content'] ?? '';
			return array( 'text' => is_string( $testo ) ? self::without_thinking( $testo ) : '', 'finish' => (string) ( $r['data']['choices'][0]['finish_reason'] ?? '' ), 'raw' => (string) ( $r['raw'] ?? '' ) );
		}
		return $ultimo;
	}

	protected function chat( string $prompt ): TranslationResult {
		$r = $this->ask( array( array( 'role' => 'user', 'content' => $prompt ) ), 4000 );
		if ( isset( $r['error'] ) ) {
			return ! empty( $r['rest'] ) ? TranslationResult::rest( $r['error'], (int) $r['rest'] ) : TranslationResult::fail( $r['error'] );
		}
		if ( '' === trim( $r['text'] ) ) {
			if ( in_array( $r['finish'] ?? '', array( 'content_filter', 'sensitive' ), true ) ) {
				return TranslationResult::fail( $this->label() . ': blocked by the safety filter (content_filter).' );
			}
			return TranslationResult::fail( $this->unreadable( (string) ( $r['raw'] ?? '' ) ) );
		}
		return TranslationResult::ok( array( $r['text'] ) );
	}

	public function translate( array $texts, string $source, string $target ): TranslationResult {
		$res = parent::translate( $texts, $source, $target );
		if ( $res->success ) {
			FreeUsage::sentences( $this->id(), count( $texts ) );
		}
		return $res;
	}

	public function complete( string $system, string $user, int $max_tokens = 900 ): array {
		return $this->ask( array( array( 'role' => 'system', 'content' => $system ), array( 'role' => 'user', 'content' => $user ) ), $max_tokens );
	}

	public function list_models(): array {
		if ( '' === $this->api_key() ) {
			return array();
		}
		$res = $this->get( $this->base() . '/models', $this->headers() );
		if ( isset( $res['error'] ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) ( json_decode( $res['body'] ?? '', true )['data'] ?? array() ) as $m ) {
			$id = (string) ( $m['id'] ?? '' );
			if ( '' !== $id && $this->model_ok( $id ) ) {
				$out[] = $id;
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * Which listed models to offer.
	 */
	protected function model_ok( string $id ): bool {
		return true;
	}
}
