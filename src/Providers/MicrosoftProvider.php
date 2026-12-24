<?php
/**
 * Microsoft Translator (Azure), with the owner's own key.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

use TranslateRocket\Frontend\InlineText;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (D16, Federico): the official engine, until now only in Premium, in the free plugin too. The free plan
 * of Azure, «F0», gives 2 million characters a month and then stops: it never becomes a paid plan by itself.
 *
 * Text Translation v3: POST {endpoint}/translate, a JSON list of {"Text": …}, the key in «Ocp-Apim-Subscription-Key»
 * and the region of the resource in «Ocp-Apim-Subscription-Region». The characters are counted here and the engine
 * steps aside a little before the end of the month's share. Where Premium brings its own «microsoft» engine, that
 * one is used and this one stays out (see Registry::all()).
 */
class MicrosoftProvider extends AbstractProvider {

	const ID       = 'microsoft';
	const MONTH    = 'trrocket_uso_microsoft_mese';
	const FREE     = 2000000;
	const STOP_AT  = 0.95;
	const ENDPOINT = 'https://api.cognitive.microsofttranslator.com';
	/** One request carries at most 50,000 characters (Microsoft's limit). */
	const MAX_CHARS = 40000;

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'Microsoft Translator';
	}

	public function batch_size(): int {
		return 25;
	}

	/** The plan the owner said: 'free' (F0) or 'paid' (S1 and above: no monthly stop). */
	private function paid(): bool {
		return 'paid' === ( $this->config['plan'] ?? 'free' );
	}

	/**
	 * The characters sent this month (the month of Microsoft is UTC).
	 *
	 * @return array{month:string,chars:int,full:int}
	 */
	public static function month(): array {
		$t = get_option( self::MONTH );
		if ( ! is_array( $t ) || (string) ( $t['month'] ?? '' ) !== gmdate( 'Ym' ) ) {
			return array( 'month' => gmdate( 'Ym' ), 'chars' => 0, 'full' => 0 );
		}
		return array( 'month' => (string) $t['month'], 'chars' => (int) ( $t['chars'] ?? 0 ), 'full' => (int) ( $t['full'] ?? 0 ) );
	}

	private static function count( int $chars, bool $full = false ): void {
		$t           = self::month();
		$t['chars'] += max( 0, $chars );
		if ( $full ) {
			$t['full'] = 1;
		}
		update_option( self::MONTH, $t, false );
	}

	/** The free share of the month is over: by our count, or because Microsoft said so. */
	public function used_up(): bool {
		$t = self::month();
		return ! $this->paid() && ( $t['full'] > 0 || $t['chars'] >= self::FREE * self::STOP_AT );
	}

	public function is_configured(): bool {
		return parent::is_configured() && ! $this->used_up();
	}

	/** «12,400 of 2,000,000 free characters this month». */
	public function line(): string {
		$n = static fn( int $x ): string => \TranslateRocket\Admin\Formati::number( $x );
		if ( $this->paid() ) {
			/* translators: %s: number of characters */
			return sprintf( __( '%s characters this month', 'translate-rocket' ), $n( self::month()['chars'] ) );
		}
		/* translators: 1: characters used, 2: characters a month */
		$r = sprintf( __( '%1$s of %2$s free characters this month', 'translate-rocket' ), $n( self::month()['chars'] ), $n( self::FREE ) );
		return $this->used_up() ? $r . ' · ' . __( 'this month\'s free share is used: the next provider in your chain carries on', 'translate-rocket' ) : $r;
	}

	/** Microsoft's language codes: mostly the two letters, a few with a region or a script. */
	public static function code( string $code ): string {
		$code = strtolower( str_replace( '_', '-', $code ) );
		$map  = array(
			'pt'    => 'pt-pt',
			'pt-br' => 'pt',
			'zh'    => 'zh-Hans',
			'zh-cn' => 'zh-Hans',
			'zh-tw' => 'zh-Hant',
			'zh-hk' => 'zh-Hant',
			'no'    => 'nb',
			'sr'    => 'sr-Cyrl',
			'fr-ca' => 'fr-ca',
		);
		return $map[ $code ] ?? substr( $code, 0, 2 );
	}

	private static function length( string $t ): int {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $t, 'UTF-8' ) : strlen( $t );
	}

	public function translate( array $texts, string $source, string $target ): TranslationResult {
		$texts = array_values( array_map( 'strval', $texts ) );
		if ( empty( $texts ) ) {
			return TranslationResult::ok( array() );
		}
		if ( '' === $this->api_key() ) {
			return TranslationResult::fail( 'Microsoft Translator: no key.' );
		}
		$next = (int) gmmktime( 0, 5, 0, (int) gmdate( 'n' ) + 1, 1, (int) gmdate( 'Y' ) );
		if ( $this->used_up() ) {
			return TranslationResult::rest( 'Microsoft Translator: this month\'s free share is used up.', $next );
		}
		// Always as HTML: links and bold parts travel as tags, protected names as class="notranslate".
		$keep  = KeepTerms::in( $texts );
		$body  = array();
		$chars = 0;
		foreach ( $texts as $text ) {
			$h = InlineText::has_parts( $text ) ? InlineText::to_tags( $text ) : KeepTerms::escape( $text );
			if ( ! empty( $keep ) ) {
				$h = KeepTerms::wrap_escaped( $h, $keep, '<span class="notranslate">', '</span>' );
			}
			if ( $body && $chars + self::length( $h ) > self::MAX_CHARS ) {
				break; // the rest on the next step
			}
			$chars += self::length( $h );
			$body[] = array( 'Text' => $h );
		}
		$headers = array(
			'Content-Type'              => 'application/json; charset=UTF-8',
			'Ocp-Apim-Subscription-Key' => $this->api_key(),
		);
		$region  = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $this->config['region'] ?? '' ) ) );
		if ( '' !== $region && 'global' !== $region ) {
			$headers['Ocp-Apim-Subscription-Region'] = $region;
		}
		$url = add_query_arg(
			array( 'api-version' => '3.0', 'from' => self::code( $source ), 'to' => self::code( $target ), 'textType' => 'html' ),
			self::ENDPOINT . '/translate'
		);
		$r   = $this->post( $url, $headers, (string) wp_json_encode( $body ) );
		if ( isset( $r['error'] ) ) {
			$e = (string) $r['error'];
			// 403001: the free share of the plan is over. 429: too fast, a short rest. 401: key or region.
			if ( ! $this->paid() && false !== strpos( $e, '403001' ) || ( ! $this->paid() && false !== strpos( $e, 'HTTP 403' ) && false !== stripos( $e, 'quota' ) ) ) {
				self::count( 0, true );
				return TranslationResult::rest( 'Microsoft Translator: this month\'s free share is used up.', $next );
			}
			if ( false !== strpos( $e, 'HTTP 429' ) ) {
				return TranslationResult::rest( 'Microsoft Translator: too many requests, a short rest.', time() + 90 );
			}
			if ( false !== strpos( $e, 'HTTP 401' ) ) {
				return TranslationResult::fail( 'Microsoft Translator: ' . $e . ' — ' . __( 'the key or the region is not right. Copy both from «Keys and Endpoint» in Azure.', 'translate-rocket' ) );
			}
			return TranslationResult::fail( 'Microsoft Translator: ' . $e );
		}
		$data = json_decode( (string) ( $r['body'] ?? '' ), true );
		if ( ! is_array( $data ) || count( $data ) !== count( $body ) ) {
			return TranslationResult::fail( $this->unreadable( (string) ( $r['body'] ?? '' ) ) );
		}
		self::count( $chars );
		$out = array();
		foreach ( array_keys( $body ) as $i ) {
			$t = (string) ( $data[ $i ]['translations'][0]['text'] ?? '' );
			if ( ! empty( $keep ) ) {
				$t = KeepTerms::strip_tag( $t, 'span' );
			}
			if ( InlineText::has_parts( $texts[ $i ] ) ) {
				$t = InlineText::from_tags( $t );
				if ( ! InlineText::parts_ok( $texts[ $i ], $t ) ) {
					$t = ''; // links that did not come back as they left: not saved
				}
			} else {
				$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			$out[] = $t;
		}
		// Sentences not reached in this step stay empty: they are still missing and come back in the next one.
		return TranslationResult::ok( array_pad( $out, count( $texts ), '' ) );
	}
}
