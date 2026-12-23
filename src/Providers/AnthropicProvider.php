<?php
/**
 * Anthropic (Claude) provider.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Anthropic Messages API.
 */
class AnthropicProvider extends LlmProvider {

	public function id(): string {
		return 'anthropic';
	}

	public function label(): string {
		return 'Anthropic (Claude)';
	}

	protected function chat( string $prompt ): TranslationResult {
		$model = $this->model() ?: 'claude-haiku-4-5';
		$req   = array(
			'model'      => $model,
			'max_tokens' => 4096,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
		);
		// 23/12/2026: Haiku 5.5 thinks by default, and what it thinks is paid and counts in max_tokens: off, a
		// translation does not need it.
		if ( preg_match( '/^claude-haiku-5/i', $model ) ) {
			$req['thinking'] = array( 'type' => 'disabled' );
		}
		$body = wp_json_encode( $req );

		$result = $this->post(
			'https://api.anthropic.com/v1/messages',
			array(
				'x-api-key'         => $this->api_key(),
				'anthropic-version' => '2023-06-01',
				'Content-Type'      => 'application/json',
			),
			$body,
			60
		);
		if ( isset( $result['error'] ) ) {
			return TranslationResult::fail( 'Anthropic: ' . $result['error'] );
		}

		$data = json_decode( $result['body'] ?? '', true );
		// The newer models can put a «thinking» block before the answer: the text is the first block of type «text».
		$text = '';
		foreach ( (array) ( $data['content'] ?? array() ) as $block ) {
			if ( is_array( $block ) && isset( $block['text'] ) && 'text' === ( $block['type'] ?? 'text' ) ) {
				$text = (string) $block['text'];
				break;
			}
		}
		if ( '' === $text ) {
			if ( 'refusal' === ( $data['stop_reason'] ?? '' ) ) {
				return TranslationResult::fail( 'Anthropic: blocked by the safety filter (refusal).' );
			}
			return TranslationResult::fail( $this->unreadable( (string) ( $result['body'] ?? '' ) ) );
		}
		return TranslationResult::ok( array( (string) $text ) );
	}

	public function list_models(): array {
		if ( '' === $this->api_key() ) {
			return array();
		}
		$res = $this->get(
			'https://api.anthropic.com/v1/models?limit=100',
			array(
				'x-api-key'         => $this->api_key(),
				'anthropic-version' => '2023-06-01',
			)
		);
		if ( isset( $res['error'] ) ) {
			return array();
		}
		$data = json_decode( $res['body'] ?? '', true );
		$out  = array();
		foreach ( (array) ( $data['data'] ?? array() ) as $m ) {
			$id = (string) ( $m['id'] ?? '' );
			if ( '' !== $id ) {
				$out[] = $id;
			}
		}
		return $out;
	}
}
