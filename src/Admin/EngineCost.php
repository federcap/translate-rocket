<?php
/**
 * «Free» or «paid», said the same way on every engine.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: «a flag that says free or paid, to make it simpler still»). One list, read by the engine
 * menu of the Translations screen and by the cards of AI Translation. The rule: an engine is «free» only when it
 * cannot send a bill; one that gives a free share and then charges is «paid», and the line says how much is free.
 */
class EngineCost {

	/** The tiers, in the order the owner sees them. */
	const TIERS = array( 'free', 'limit', 'paid' );

	/**
	 * The tier of an engine and one line on what it costs.
	 *
	 * @param string              $id  Provider id, 'browser' or 'labs:<id>'.
	 * @param array<string,mixed> $def Its definition: an engine another plugin adds can say 'tier' and 'cost' itself.
	 * @return array{tier:string,line:string}
	 */
	public static function of( string $id, array $def = array() ): array {
		$map = array(
			'browser'       => array( 'free', __( 'No limit', 'translate-rocket' ) ),
			'labs:edge'     => array( 'free', __( 'No fixed daily limit', 'translate-rocket' ) ),
			'labs:ovh'      => array( 'free', __( 'About 2 requests a minute for each of its models, no daily limit', 'translate-rocket' ) ),
			'labs:yandex'   => array( 'free', __( 'No fixed daily limit', 'translate-rocket' ) ),
			'labs:mymemory' => array( 'limit', __( 'About 5,000 characters a day, 50,000 with an e-mail address', 'translate-rocket' ) ),
			'groq'          => array( 'limit', __( 'About 1,000 requests a day', 'translate-rocket' ) ),
			'cloudflare'    => array( 'limit', __( '10,000 neurons a day (a few thousand sentences)', 'translate-rocket' ) ),
			'openrouter'    => array( 'limit', __( '50 requests a day with the free models (1,000 after a one-off $10 of credit)', 'translate-rocket' ) ),
			'microsoft'     => array( 'limit', __( '2,000,000 characters a month with the free Azure plan «F0», then it stops until the next month', 'translate-rocket' ) ),
			'zai'           => array( 'limit', __( 'Free models GLM-4.7-Flash and GLM-4.5-Flash, one request at a time; the other GLM models are paid', 'translate-rocket' ) ),
			'ownai'         => array( 'free', __( 'Runs on your own computer: no bill and no daily limit', 'translate-rocket' ) ),
			// DeepL closed «API Free» (500,000 a month) to new customers: a new key gets 1,000,000 characters once.
			'deepl'         => array( 'paid', __( '1,000,000 characters free, once, then paid (older «API Free» keys: 500,000 a month)', 'translate-rocket' ) ),
			'google'        => array( 'paid', __( 'About 500,000 characters a month free, then paid per use', 'translate-rocket' ) ),
			'gemini'        => array( 'paid', __( 'Free tier with limits (not for sites aimed at the EU, Switzerland or the UK), then paid per use', 'translate-rocket' ) ),
			'trrserver'     => array( 'paid', __( 'What your agency set for this site', 'translate-rocket' ) ),
		);
		$c   = $map[ $id ] ?? array( ! empty( $def['free'] ) ? 'limit' : 'paid', ! empty( $def['free'] ) ? '' : __( 'Paid per use', 'translate-rocket' ) );
		if ( 'microsoft' === $id && 'paid' === ( Settings::get()['providers']['microsoft']['plan'] ?? '' ) && empty( $def['nokey'] ) ) {
			$c = array( 'paid', __( 'Paid per use', 'translate-rocket' ) ); // the owner said it is a paid plan
		}
		if ( 'zai' === $id && ! \TranslateRocket\Providers\ZaiProvider::is_free( (string) ( Settings::get()['providers']['zai']['model'] ?? '' ) ) ) {
			$c = array( 'paid', __( 'You chose a paid model: Z.ai bills what you use', 'translate-rocket' ) );
		}
		if ( in_array( $def['tier'] ?? '', self::TIERS, true ) ) {
			$c = array( (string) $def['tier'], (string) ( $def['cost'] ?? '' ) );
		}
		return array( 'tier' => $c[0], 'line' => $c[1] );
	}

	/** The word on the flag. */
	public static function word( string $tier ): string {
		$w = array(
			'free'  => __( 'FREE', 'translate-rocket' ),
			'limit' => __( 'FREE · with a limit', 'translate-rocket' ),
			'paid'  => __( 'PAID', 'translate-rocket' ),
		);
		return $w[ $tier ] ?? $w['paid'];
	}

	/** The flag itself. */
	public static function flag( string $tier ): string {
		$tier = in_array( $tier, self::TIERS, true ) ? $tier : 'paid';
		return '<span class="trr-etier trr-etier-' . $tier . '">' . esc_html( self::word( $tier ) ) . '</span>';
	}

	/**
	 * «All · Free · Paid» above the cards.
	 *
	 * @param array<string,array<string,mixed>> $defs The engines shown.
	 */
	public static function filter( array $defs ): void {
		$n = array( 'all' => count( $defs ), 'free' => 0, 'paid' => 0 );
		foreach ( $defs as $id => $def ) {
			++$n[ 'paid' === self::of( (string) $id, $def )['tier'] ? 'paid' : 'free' ];
		}
		if ( ! $n['free'] || ! $n['paid'] ) {
			return; // nothing to choose between
		}
		$parole = array(
			'all'  => __( 'All', 'translate-rocket' ),
			'free' => __( 'Free', 'translate-rocket' ),
			'paid' => __( 'Paid', 'translate-rocket' ),
		);
		echo '<div class="trr-ecosto" role="group" aria-label="' . esc_attr__( 'Show the engines by cost', 'translate-rocket' ) . '">';
		foreach ( $parole as $k => $t ) {
			echo '<button type="button" class="trr-ecosto-b" data-costo="' . esc_attr( $k ) . '" aria-pressed="' . ( 'all' === $k ? 'true' : 'false' ) . '">' . esc_html( $t ) . ' <span>' . esc_html( number_format_i18n( $n[ $k ] ) ) . '</span></button>';
		}
		echo '</div>';
	}

	/** The script of the filter: it hides cards, it never changes a setting. */
	public static function js(): string {
		return "document.addEventListener('click',function(e){var b=e.target&&e.target.closest?e.target.closest('.trr-ecosto-b'):null;if(!b){return;}var v=b.getAttribute('data-costo');"
			. "document.querySelectorAll('.trr-ecosto-b').forEach(function(x){x.setAttribute('aria-pressed',x===b?'true':'false');});"
			. "document.querySelectorAll('.trr-ai-provider[data-costo]').forEach(function(c){c.classList.toggle('trr-ecosto-no',v!=='all'&&c.getAttribute('data-costo')!==v);});});";
	}
}
