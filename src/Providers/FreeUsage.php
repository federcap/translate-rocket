<?php
/**
 * Daily counters of the free AI engines (free share of the owner's own account).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Cloudflare Workers AI gives 10,000 «neurons» a day, Groq about 1,000 requests, OpenRouter's
 * free models about 50 requests. The services reset at midnight UTC. The counter is read from
 * the answers themselves; a little before the share is gone the engine steps aside for the day,
 * so the next provider of the fallback chain carries on without waiting for a refusal.
 */
final class FreeUsage {

	/** Provider id => the day's free share and its unit. */
	const LIMITS = array(
		'cloudflare' => array( 10000, 'neurons' ),
		'groq'       => array( 1000, 'requests' ),
		'openrouter' => array( 50, 'requests' ),
	);

	const STOP_AT = 0.95;

	private static function key( string $id ): string {
		return 'trrocket_uso_' . sanitize_key( $id );
	}

	/**
	 * Today's counter.
	 *
	 * @return array{day:string,requests:int,units:float,sentences:int}
	 */
	public static function today( string $id ): array {
		$u = get_option( self::key( $id ) );
		$u = is_array( $u ) ? $u : array();
		if ( (string) ( $u['day'] ?? '' ) !== gmdate( 'Ymd' ) ) {
			return array( 'day' => gmdate( 'Ymd' ), 'requests' => 0, 'units' => 0.0, 'sentences' => 0 );
		}
		return array( 'day' => (string) $u['day'], 'requests' => (int) $u['requests'], 'units' => (float) $u['units'], 'sentences' => (int) $u['sentences'] );
	}

	public static function add( string $id, float $units, int $sentences ): void {
		$u = self::today( $id );
		++$u['requests'];
		$u['units']     += max( 0, $units );
		$u['sentences'] += max( 0, $sentences );
		update_option( self::key( $id ), $u, false );
	}

	/**
	 * Sentences translated (the request itself was counted by add()).
	 */
	public static function sentences( string $id, int $n ): void {
		$u               = self::today( $id );
		$u['sentences'] += max( 0, $n );
		update_option( self::key( $id ), $u, false );
	}

	public static function limit( string $id ): int {
		$base = (int) ( self::LIMITS[ $id ][0] ?? 0 );
		// 1.8.75 (ticket #42, «paid plan api but showing issue 50/day limit»): an account that bought credit gets
		// 1,000 free-model requests a day, not 50. OpenRouter says which, for the key itself.
		if ( 'openrouter' === $id ) {
			$base = OpenRouterProvider::daily_limit( $base );
		}
		return (int) apply_filters( 'trrocket_free_daily_limit', $base, $id );
	}

	public static function used( string $id ): float {
		$u = self::today( $id );
		return 'neurons' === ( self::LIMITS[ $id ][1] ?? '' ) ? $u['units'] : (float) $u['requests'];
	}

	public static function share( string $id ): float {
		$l = self::limit( $id );
		return $l > 0 ? min( 1, self::used( $id ) / $l ) : 0;
	}

	/**
	 * What is left of today's free share, in words for the engine menu (14/10/2026, Federico: «show the limits
	 * left here»). '' for a provider without a free daily share.
	 *
	 * @param string $id Provider id.
	 */
	public static function left_note( string $id ): string {
		if ( self::limit( $id ) <= 0 ) {
			return '';
		}
		if ( self::exhausted( $id ) ) {
			return __( 'today\'s free limit used up — back tomorrow', 'translate-rocket' );
		}
		/* translators: %d: percentage of today's free share still available. */
		return sprintf( __( '%d%% of today\'s free limit left', 'translate-rocket' ), (int) max( 0, round( 100 * ( 1 - self::share( $id ) ) ) ) );
	}

	/**
	 * 1.8.95 (ticket #50, a shop in 16 languages: 22 «AI translation failed» in a night, Site status «not working»):
	 * the engine itself said today's free share is gone — «free-models-per-day» (OpenRouter), «daily free allocation of
	 * 10,000 neurons» (Cloudflare). Our count may not know it (the same account used elsewhere, requests that failed):
	 * the engine now steps aside until tomorrow (UTC, when the share comes back), as when our own count reaches the end.
	 *
	 * @param string $id  Provider id.
	 * @param string $raw What the engine answered.
	 */
	public static function used_up( string $id, string $raw ): bool {
		$l = (float) self::limit( $id );
		if ( $l <= 0 || ! preg_match( '/free-models-per-day|daily free allocation/i', $raw ) ) {
			return false;
		}
		$u = self::today( $id );
		if ( 'neurons' === ( self::LIMITS[ $id ][1] ?? '' ) ) {
			$u['units'] = max( $u['units'], $l );
		} else {
			$u['requests'] = max( $u['requests'], (int) ceil( $l ) );
		}
		update_option( self::key( $id ), $u, false );
		return true;
	}

	/**
	 * When the free shares come back: the next midnight UTC (and a minute).
	 */
	public static function tomorrow(): int {
		return (int) gmmktime( 0, 1, 0, (int) gmdate( 'n' ), (int) gmdate( 'j' ) + 1, (int) gmdate( 'Y' ) );
	}

	public static function exhausted( string $id ): bool {
		return self::limit( $id ) > 0 && self::share( $id ) >= self::STOP_AT;
	}

	/**
	 * «1,240 of 10,000 neurons today (230 sentences)».
	 */
	public static function line( string $id ): string {
		$u = self::today( $id );
		if ( self::limit( $id ) <= 0 ) {
			/* translators: 1: requests made, 2: sentences */
			return sprintf( __( 'Requests today: %1$s (sentences: %2$s)', 'translate-rocket' ), \TranslateRocket\Admin\Formati::number( $u['requests'] ), \TranslateRocket\Admin\Formati::number( $u['sentences'] ) );
		}
		if ( 'neurons' === ( self::LIMITS[ $id ][1] ?? '' ) ) {
			/* translators: 1: neurons used, 2: neurons a day, 3: sentences */
			$r = sprintf( __( '%1$s of %2$s free neurons today (%3$s sentences)', 'translate-rocket' ), \TranslateRocket\Admin\Formati::number( self::used( $id ) ), \TranslateRocket\Admin\Formati::number( self::limit( $id ) ), \TranslateRocket\Admin\Formati::number( $u['sentences'] ) );
		} else {
			/* translators: 1: requests used, 2: requests a day, 3: sentences */
			$r = sprintf( __( '%1$s of %2$s free requests today (%3$s sentences)', 'translate-rocket' ), \TranslateRocket\Admin\Formati::number( self::used( $id ) ), \TranslateRocket\Admin\Formati::number( self::limit( $id ) ), \TranslateRocket\Admin\Formati::number( $u['sentences'] ) );
		}
		if ( self::exhausted( $id ) ) {
			$r .= ' · ' . __( 'today\'s free share is used: the next provider in your chain carries on until tomorrow', 'translate-rocket' );
		}
		return $r;
	}
}
