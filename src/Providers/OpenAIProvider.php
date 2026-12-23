<?php
/**
 * OpenAI chat-completions provider.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI Chat Completions API.
 */
class OpenAIProvider extends LlmProvider {

	/**
	 * Models that refused «reasoning_effort» in this request: asked without it from then on.
	 *
	 * @var array<string,bool>
	 */
	private static $no_effort = array();

	public function id(): string {
		return 'openai';
	}

	public function label(): string {
		return 'OpenAI';
	}

	protected function chat( string $prompt ): TranslationResult {
		$model = $this->model() ?: 'gpt-6-luna';
		// temperature 0 keeps the translation steady from one call to the next, but
		// the reasoning models (o1, o3, o4-mini, gpt-5…) refuse any value but the
		// default and answer 400 «Unsupported value: 'temperature'»: whoever picked
		// one of them from the list saw every page fail. Sent only to the models
		// known to take it; and if a model we do not know yet refuses it too, one
		// more try without it.
		$temperatura = (bool) preg_match( '/^(gpt-4|gpt-3\.5|chatgpt)/i', $model );
		// 23/12/2026: gpt-6 models think before answering unless told not to: slower and dearer, and a translation does
		// not need it. Not every gpt-6 model takes «none»: one that refuses it is asked again without the setting.
		$effort = (bool) preg_match( '/^gpt-6/i', $model ) && ! isset( self::$no_effort[ $model ] );
		$result = $this->post_chat( $model, $prompt, $temperatura, $effort );
		if ( $effort && isset( $result['error'] ) && preg_match( '/reasoning[_. ]?effort/i', $result['error'] ) ) {
			self::$no_effort[ $model ] = true;
			$result                    = $this->post_chat( $model, $prompt, $temperatura );
		}
		if ( $temperatura && isset( $result['error'] ) && false !== stripos( $result['error'], 'temperature' ) ) {
			$result = $this->post_chat( $model, $prompt, false );
		}
		if ( isset( $result['error'] ) ) {
			return TranslationResult::fail( 'OpenAI: ' . $result['error'] );
		}

		$data = json_decode( $result['body'] ?? '', true );
		$text = $data['choices'][0]['message']['content'] ?? '';
		if ( '' === $text ) {
			if ( 'content_filter' === ( $data['choices'][0]['finish_reason'] ?? '' ) || ! empty( $data['choices'][0]['message']['refusal'] ) ) {
				return TranslationResult::fail( 'OpenAI: blocked by the safety filter (content_filter).' );
			}
			return TranslationResult::fail( $this->unreadable( (string) ( $result['body'] ?? '' ) ) );
		}
		return TranslationResult::ok( array( (string) $text ) );
	}

	/**
	 * One call to Chat Completions.
	 *
	 * @return array{body?:string,error?:string}
	 */
	private function post_chat( string $model, string $prompt, bool $temperatura, bool $effort = false ): array {
		$req = array(
			'model'    => $model,
			'messages' => array(
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
		);
		if ( $temperatura ) {
			$req['temperature'] = 0;
		}
		if ( $effort ) {
			$req['reasoning_effort'] = 'none';
		}
		return $this->post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'Authorization' => 'Bearer ' . $this->api_key(),
				'Content-Type'  => 'application/json',
			),
			wp_json_encode( $req ),
			60
		);
	}

	public function list_models(): array {
		if ( '' === $this->api_key() ) {
			return array();
		}
		$res = $this->get( 'https://api.openai.com/v1/models', array( 'Authorization' => 'Bearer ' . $this->api_key() ) );
		if ( isset( $res['error'] ) ) {
			return array();
		}
		$data = json_decode( $res['body'] ?? '', true );
		$out  = array();
		foreach ( (array) ( $data['data'] ?? array() ) as $m ) {
			$id = (string) ( $m['id'] ?? '' );
			// Keep chat/reasoning models; skip embeddings, audio, image, moderation.
			if ( '' !== $id && preg_match( '/^(gpt|o\d|chatgpt)/i', $id ) && ! preg_match( '/(embedding|audio|tts|whisper|image|moderation|realtime|transcribe)/i', $id ) ) {
				$out[] = $id;
			}
		}
		sort( $out );
		return $out;
	}
}
