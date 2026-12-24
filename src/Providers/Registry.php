<?php
/**
 * Provider registry.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds providers from settings and resolves the active one.
 */
class Registry {

	/**
	 * All providers, configured from settings.
	 *
	 * @return ProviderInterface[]
	 */
	public static function all(): array {
		$cfg = (array) ( Settings::get()['providers'] ?? array() );

		$list = array(
			new DeepLProvider( (array) ( $cfg['deepl'] ?? array() ) ),
			new OpenAIProvider( (array) ( $cfg['openai'] ?? array() ) ),
			new GoogleProvider( (array) ( $cfg['google'] ?? array() ) ),
			new GeminiProvider( (array) ( $cfg['gemini'] ?? array() ) ),
			new AnthropicProvider( (array) ( $cfg['anthropic'] ?? array() ) ),
			new CloudflareProvider( (array) ( $cfg['cloudflare'] ?? array() ) ),
			new GroqProvider( (array) ( $cfg['groq'] ?? array() ) ),
			new OpenRouterProvider( (array) ( $cfg['openrouter'] ?? array() ) ),
			new DeepSeekProvider( (array) ( $cfg['deepseek'] ?? array() ) ),
			new QwenProvider( (array) ( $cfg['qwen'] ?? array() ) ),
			new OwnServerProvider( (array) ( $cfg['ownai'] ?? array() ) ),
			new ServerProvider( (array) ( $cfg['trrserver'] ?? array() ) ),
			new WordPressAiProvider( (array) ( $cfg['wpai'] ?? array() ) ),
		);
		if ( ZaiProvider::offered() ) {
			array_splice( $list, 10, 0, array( new ZaiProvider( (array) ( $cfg['zai'] ?? array() ) ) ) ); // after Qwen
		}
		$ids = array( 'deepl' => true, 'openai' => true, 'google' => true, 'gemini' => true, 'anthropic' => true, 'cloudflare' => true, 'groq' => true, 'openrouter' => true, 'deepseek' => true, 'qwen' => true, 'zai' => true, 'ownai' => true, 'trrserver' => true, 'wpai' => true );

		/**
		 * Extra translation providers from another plugin. Each one must implement
		 * ProviderInterface and have its own id; it then works everywhere the built-in
		 * ones do: bulk translation, the fallback chain, the visual editor.
		 * Its card on the AI Translation screen comes from trrocket_provider_defs.
		 *
		 * @param ProviderInterface[] $extra Providers to add.
		 * @param array<string,mixed> $cfg   Saved provider settings, by id.
		 */
		$extra = apply_filters( 'trrocket_providers', array(), $cfg );
		foreach ( (array) $extra as $provider ) {
			if ( $provider instanceof ProviderInterface && ! isset( $ids[ $provider->id() ] ) ) {
				$ids[ $provider->id() ] = true;
				$list[]                 = $provider;
			}
		}
		// Microsoft comes last: Premium brings its own «microsoft», with the key saved there, and that one stays.
		if ( ! isset( $ids[ MicrosoftProvider::ID ] ) ) {
			$list[] = new MicrosoftProvider( (array) ( $cfg[ MicrosoftProvider::ID ] ?? array() ) );
		}
		return $list;
	}

	/**
	 * A provider by id, or null.
	 */
	public static function get( string $id ): ?ProviderInterface {
		// 5/11/2026: MyMemory is asked for by id by the one-click translation only, never part of the chain.
		if ( MyMemoryProvider::ID === $id ) {
			return new MyMemoryProvider();
		}
		foreach ( self::all() as $provider ) {
			if ( $provider->id() === $id ) {
				return $provider;
			}
		}
		return null;
	}

	/**
	 * Build a provider by id with an explicit config (e.g. a key just typed in
	 * the admin, not yet saved). Returns null for an unknown id.
	 *
	 * @param array<string,mixed> $config Provider config slice.
	 */
	public static function build( string $id, array $config ): ?ProviderInterface {
		$map = array(
			'deepl'     => DeepLProvider::class,
			'openai'    => OpenAIProvider::class,
			'google'    => GoogleProvider::class,
			'gemini'    => GeminiProvider::class,
			'anthropic' => AnthropicProvider::class,
			'cloudflare' => CloudflareProvider::class,
			'groq'       => GroqProvider::class,
			'openrouter' => OpenRouterProvider::class,
			'deepseek'   => DeepSeekProvider::class,
			'qwen'       => QwenProvider::class,
			'zai'        => ZaiProvider::class,
			'ownai'      => OwnServerProvider::class,
			'trrserver'  => ServerProvider::class,
			'wpai'       => WordPressAiProvider::class,
		);
		if ( ! ZaiProvider::offered() ) {
			unset( $map[ ZaiProvider::ID ] );
		}
		if ( ! isset( $map[ $id ] ) ) {
			// A provider added by another plugin: the one it registered.
			return self::get( $id );
		}
		$class = $map[ $id ];
		return new $class( $config );
	}

	/**
	 * The active, configured provider, or null.
	 */
	public static function active(): ?ProviderInterface {
		$id = (string) ( Settings::get()['active_provider'] ?? '' );
		if ( '' !== $id && ! self::switched_off( $id ) ) {
			$provider = self::get( $id );
			if ( $provider && $provider->is_configured() ) {
				return $provider;
			}
		}
		// 25/10/2026 (sito di prova su Cloudways, Groq vero: «0 translated · 16 could not be translated»): a Groq key saved
		// but no engine marked active, so the editor fell back to the browser's translator — missing in Firefox, Safari,
		// on phones — while «Translate all» used the key. The first configured engine of the chain, as «Translate all» does.
		$chain = self::ordered();
		return $chain ? $chain[0] : null;
	}

	/**
	 * Configured providers in the user's preferred order — the fallback chain used
	 * for bulk / automatic translation. If one runs out of credit (or its key is
	 * rejected) the next one in the list takes over, so a big translation job can
	 * span several accounts without stopping.
	 *
	 * Order: the saved provider_order first (only ids that are configured), then
	 * the active provider, then any other configured provider not yet listed — so
	 * an existing single-provider setup keeps working with no configuration.
	 *
	 * @return ProviderInterface[]
	 */
	public static function ordered(): array {
		$settings = Settings::get();
		$by_id    = array();
		foreach ( self::all() as $provider ) {
			$by_id[ $provider->id() ] = $provider;
		}

		$queue  = (array) ( $settings['provider_order'] ?? array() );
		$active = (string) ( $settings['active_provider'] ?? '' );
		if ( '' !== $active ) {
			array_unshift( $queue, $active );
		}

		$ordered = array();
		$seen    = array();
		foreach ( $queue as $id ) {
			$id = (string) $id;
			if ( isset( $by_id[ $id ] ) && empty( $seen[ $id ] ) && $by_id[ $id ]->is_configured() && ! self::switched_off( $id ) ) {
				$ordered[]   = $by_id[ $id ];
				$seen[ $id ] = true;
			}
		}
		// Any remaining configured providers become fallbacks in their natural order.
		foreach ( self::all() as $provider ) {
			if ( empty( $seen[ $provider->id() ] ) && $provider->is_configured() && ! self::switched_off( $provider->id() ) ) {
				$ordered[]                 = $provider;
				$seen[ $provider->id() ]   = true;
			}
		}
		return $ordered;
	}

	/**
	 * 22/10/2026 (Federico: «DeepL disabilitalo visto che non ho crediti… c'è il pulsante disabilita mantenendo le
	 * credenziali?»): a provider with a saved key was always used, at least as a fallback; the only way to stop it was to
	 * delete the key. «Use this engine» off: never asked, the key stays for when the account is in order again.
	 *
	 * @param string $id Provider id.
	 */
	public static function switched_off( string $id ): bool {
		$p = Settings::get()['providers'][ $id ] ?? array();
		return is_array( $p ) && ! empty( $p['off'] );
	}
}
