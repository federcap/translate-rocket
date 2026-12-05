<?php
/**
 * «TranslateRocket server» is busy: the work waits and goes on by itself.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Providers\Registry;
use TranslateRocket\Providers\ServerProvider;

defined( 'ABSPATH' ) || exit;

/**
 * 5/12/2026 (Federico: if the agency's server is busy, no error and no timeout — the site waits and goes on by itself).
 * When the server answers «not yet» (or does not answer), the translation that was running is written down here: which
 * language, which page. WordPress' own cron picks it up again when the server said to come back, also with the page
 * closed. Asking again for the same sentences costs nothing: the server answers from its memory.
 */
class ServerQueue {

	const EVENT  = 'trrocket_server_resume';
	const OPTION = 'trrocket_server_queue';

	/**
	 * How many jobs are remembered, and for how long.
	 */
	const MAX_JOBS = 60;
	const MAX_AGE  = DAY_IN_SECONDS;

	/**
	 * The translation running now: language, page (hash, '' = whole site), filter. Null outside a translation, and
	 * for «improve» runs, which are never taken up again by themselves.
	 *
	 * @var array{0:string,1:string,2:string}|null
	 */
	public static $scope = null;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( self::EVENT, array( __CLASS__, 'run' ) );
	}

	/**
	 * The server is busy: remember the running translation and come back in $seconds.
	 */
	public static function later( int $seconds ): void {
		if ( is_array( self::$scope ) ) {
			$q   = self::jobs();
			$key = md5( implode( '|', self::$scope ) );
			if ( ! isset( $q[ $key ] ) ) {
				$q[ $key ] = array( 'lang' => self::$scope[0], 'page' => self::$scope[1], 'only' => self::$scope[2], 'since' => time() );
				update_option( self::OPTION, array_slice( $q, -self::MAX_JOBS, null, true ), false );
			}
		}
		if ( empty( self::jobs() ) ) {
			return;
		}
		$at   = time() + max( 5, $seconds );
		$next = wp_next_scheduled( self::EVENT );
		if ( $next && $next <= $at + 30 ) {
			return; // one is already on its way
		}
		if ( $next ) {
			wp_unschedule_event( $next, self::EVENT );
		}
		wp_schedule_single_event( $at, self::EVENT );
	}

	/**
	 * The jobs waiting, oldest first; the ones too old are dropped.
	 *
	 * @return array<string,array{lang:string,page:string,only:string,since:int}>
	 */
	public static function jobs(): array {
		$q   = get_option( self::OPTION, array() );
		$out = array();
		foreach ( is_array( $q ) ? $q : array() as $k => $j ) {
			if ( is_array( $j ) && isset( $j['lang'], $j['page'], $j['only'], $j['since'] ) && (int) $j['since'] > time() - self::MAX_AGE ) {
				$out[ (string) $k ] = $j;
			}
		}
		return $out;
	}

	/**
	 * Cron: go on with what was waiting. Stops at the first «busy» (the engine has already asked to be called back).
	 */
	public static function run(): void {
		$q = self::jobs();
		if ( empty( $q ) ) {
			delete_option( self::OPTION );
			return;
		}
		$p = Registry::get( ServerProvider::ID );
		if ( ! $p || ! $p->is_configured() || Registry::switched_off( ServerProvider::ID ) ) {
			delete_option( self::OPTION ); // the connection was removed: nothing to go on with
			return;
		}
		$end   = microtime( true ) + 40;
		$again = 0;
		foreach ( $q as $k => $j ) {
			if ( microtime( true ) >= $end ) {
				$again = 60;
				break;
			}
			ServerProvider::$busy_until = 0;
			$r = Translator::translate_missing( (string) $j['lang'], (string) $j['page'], 0, false, (string) $j['only'], min( $end, microtime( true ) + 25 ) );
			if ( ServerProvider::$busy_until > time() ) {
				$again = 0; // later() has been called by the engine, with the wait the server asked for
				break;
			}
			if ( ! empty( $r['busy'] ) || ! empty( $r['more'] ) ) {
				$again = 20; // another translation is running on this site, or the step ran out of time
				break;
			}
			unset( $q[ $k ] ); // done, or stopped for a reason waiting does not cure (shown where the owner translates)
		}
		if ( empty( $q ) ) {
			delete_option( self::OPTION );
			return;
		}
		update_option( self::OPTION, $q, false );
		if ( $again > 0 && ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_single_event( time() + $again, self::EVENT );
		}
	}
}
