<?php
/**
 * «Publish when translated»: the background work.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Publish;

use TranslateRocket\AiUsage;
use TranslateRocket\GoogleFree;
use TranslateRocket\Providers\FreeAiProvider;
use TranslateRocket\Providers\MyMemoryProvider;
use TranslateRocket\Providers\Registry;
use TranslateRocket\Strings;
use TranslateRocket\Translator;

defined( 'ABSPATH' ) || exit;

/**
 * One short step at a time: read the page if it changed, translate what is missing with the engine the site already
 * uses, publish when everything is there. WP-Cron calls it, and so does the panel while somebody looks at it — so a
 * site whose WP-Cron is switched off still gets there with the page open, and is told so.
 */
class Worker {

	const LOCK = 'trrocket_wait_lock';

	/** A reading older than this is made again before publishing: menus and widgets change too. */
	const FRESH = 1800;

	/**
	 * Book the next round (WordPress refuses two single events of the same name within ten minutes: the old one goes).
	 *
	 * @param int $at Unix time.
	 */
	public static function schedule( int $at ): void {
		$next = wp_next_scheduled( Wait::EVENT );
		if ( $next && $next <= $at ) {
			return;
		}
		wp_clear_scheduled_hook( Wait::EVENT );
		wp_schedule_single_event( $at, Wait::EVENT );
	}

	/**
	 * WP-Cron: every page whose turn it is, for at most 40 seconds.
	 */
	public static function cron(): void {
		$ids = Wait::all();
		if ( ! $ids ) {
			return;
		}
		self::schedule( time() + 5 * MINUTE_IN_SECONDS ); // before anything else: a round killed half way must not be the last
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		// The page looked at longest ago goes first: a slow one must not keep the others from their turn.
		usort(
			$ids,
			static function ( $a, $b ) {
				return self::run( $a )['last'] <=> self::run( $b )['last'];
			}
		);
		$end = microtime( true ) + 40;
		foreach ( $ids as $id ) {
			if ( microtime( true ) >= $end - 5 ) {
				break;
			}
			if ( self::due( $id ) ) {
				self::step( $id, $end );
			}
		}
		$next = 0;
		foreach ( Wait::all() as $id ) {
			$at   = max( time() + 10, (int) self::run( $id )['next'] );
			$next = $next ? min( $next, $at ) : $at;
		}
		wp_clear_scheduled_hook( Wait::EVENT );
		if ( $next ) {
			self::schedule( $next );
		}
	}

	/**
	 * How the work on a post is going.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed>
	 */
	public static function run( int $post_id ): array {
		$r = get_post_meta( $post_id, Wait::RUN, true );
		return ( is_array( $r ) ? $r : array() ) + array( 'why' => 'start', 'detail' => '', 'until' => 0, 'next' => 0, 'last' => 0, 'tries' => 0, 'told' => 0, 'langs' => array(), 'stuck' => array() );
	}

	/**
	 * Is it this post's turn? When its time has come, or when something it was waiting for has happened (a sentence
	 * translated by hand, an approval, a change to the text).
	 *
	 * @param int $post_id Post.
	 */
	public static function due( int $post_id ): bool {
		$record = Wait::record( $post_id );
		$post   = get_post( $post_id );
		if ( ! $record || ! $post ) {
			return '' !== (string) get_post_meta( $post_id, Wait::ON, true ); // leftovers: step() tidies up
		}
		$run = self::run( $post_id );
		if ( $run['next'] <= time() ) {
			return true;
		}
		if ( '' !== self::hold( $record, $post ) ) {
			return ! in_array( $run['why'], array( 'paused', 'rights', 'changed', 'no_langs' ), true );
		}
		if ( self::must_read( $post ) ) {
			return 'read' !== $run['why'];
		}
		return ! in_array( $run['why'], array( 'date', 'refused' ), true ) && Wait::ready( $post_id )['all'];
	}

	/**
	 * What stops a wait until a person does something ('' = nothing).
	 *
	 * @param array<string,mixed> $record Record.
	 * @param \WP_Post            $post   Post.
	 */
	public static function hold( array $record, \WP_Post $post ): string {
		if ( $record['paused'] ) {
			return 'paused';
		}
		if ( ! Wait::may( (int) $record['user'], $post->ID ) ) {
			return 'rights';
		}
		if ( ! Wait::allowed( (int) $record['user'] ) ) {
			return 'admins';
		}
		if ( Wait::snapshot( $post )['sig'] !== $record['sig'] ) {
			return 'changed';
		}
		return Wait::available() && Wait::langs( $record ) ? '' : 'no_langs';
	}

	/**
	 * Has the page changed since it was read (or was it never read)?
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function must_read( \WP_Post $post ): bool {
		$read = get_post_meta( $post->ID, Wait::READ, true );
		if ( ! is_array( $read ) ) {
			return true;
		}
		$now = Wait::snapshot( $post );
		if ( $now['sig'] !== $read['sig'] || $now['mod'] !== $read['mod'] || $now['door'] !== ( $read['door'] ?? md5( '' ) ) ) {
			return true;
		}
		$record = $now['day'] !== $read['day'] ? Wait::record( $post->ID ) : null;
		return $record && Door::wanted( $record ); // it was read with another date on it: see Door::dated()
	}

	/**
	 * Can this post go online at this very moment? The text it has now was read, and every language has it.
	 *
	 * @param \WP_Post            $post   Post.
	 * @param array<string,mixed> $record Record.
	 */
	public static function is_ready( \WP_Post $post, array $record ): bool {
		return ! self::must_read( $post ) && Ready::of( $post->ID, Wait::langs( $record ), $record['review'] )['all'];
	}

	/**
	 * One step on one post.
	 *
	 * @param int   $post_id  Post.
	 * @param float $deadline microtime(true) after which nothing new is started.
	 */
	public static function step( int $post_id, float $deadline ): void {
		if ( ! self::lock() ) {
			return;
		}
		try {
			$run = self::one( $post_id, $deadline );
			if ( null !== $run && Wait::record( $post_id ) ) {
				$run['last'] = time();
				update_post_meta( $post_id, Wait::RUN, wp_slash( $run ) );
				self::limit( $post_id );
			}
		} finally {
			delete_option( self::LOCK );
			self::$locked = false;
		}
	}

	/**
	 * The step itself.
	 *
	 * @param int   $post_id  Post.
	 * @param float $deadline Deadline.
	 * @return array<string,mixed>|null How it is going now; null when there is nothing left to follow.
	 */
	private static function one( int $post_id, float $deadline ): ?array {
		self::fresh( $post_id );
		$post   = get_post( $post_id );
		$record = Wait::record( $post_id );
		if ( ! $post || ! $record || ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			Wait::forget( $post_id );
			return null;
		}
		$run  = self::run( $post_id );
		$hold = self::hold( $record, $post );
		if ( '' !== $hold ) {
			return self::said( $run, $hold, HOUR_IN_SECONDS );
		}
		$dated = Door::dated( $post, $record );
		if ( $dated ) {
			$post = get_post( $post_id );
		}
		if ( $dated || self::must_read( $post ) ) {
			$run = self::read( $post, $run );
			if ( 'read' === $run['why'] ) {
				return $run;
			}
		}

		$langs = Wait::langs( $record );
		$run   = self::translate( $post_id, Ready::of( $post_id, $langs, $record['review'] ), $run, $deadline );
		if ( ! Ready::of( $post_id, $langs, $record['review'] )['all'] ) {
			return $run;
		}
		if ( $record['not_before'] > time() ) {
			$run         = self::said( $run, 'date', 0 );
			$run['next'] = (int) $record['not_before'];
			if ( Door::wanted( $record ) ) {
				Door::raise( $post_id, $record );
				$run['told'] = 0; // whatever was wrong is over: the next trouble is told too
				// The menu and the footer change as well: one more look a quarter of an hour before, because at the hour
				// there is no time for it.
				$look = (int) $record['not_before'] - 15 * MINUTE_IN_SECONDS;
				$read = (array) get_post_meta( $post_id, Wait::READ, true );
				if ( $look > time() ) {
					$run['next'] = $look;
				} elseif ( (int) ( $read['at'] ?? 0 ) < $look - self::FRESH ) {
					return self::read( $post, $run );
				}
			}
			return $run;
		}

		// Everything is there and the time has come. One last look, so that what goes online is what was translated.
		self::fresh( $post_id );
		$post   = get_post( $post_id );
		$record = Wait::record( $post_id );
		if ( ! $post || ! $record ) {
			return null; // cancelled, or deleted, in the meantime
		}
		if ( '' !== self::hold( $record, $post ) || self::must_read( $post ) ) {
			return self::said( $run, 'working', 5 );
		}
		$read = (array) get_post_meta( $post_id, Wait::READ, true );
		$old  = $read['at'] < time() - self::FRESH && ! Door::up( $post_id ); // a door opens at its hour, read already (see above)
		// A page shows its date: a draft written yesterday goes online with today's.
		if ( Wait::undated( $post, $record ) && current_time( 'Y-m-d' ) !== $read['day'] ) {
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_date' => current_time( 'mysql' ) ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB -- as WordPress does at every save of a draft
			clean_post_cache( $post_id );
			$post = get_post( $post_id );
			$old  = true;
		}
		if ( $old ) {
			$run = self::read( $post, $run );
			if ( 'read' === $run['why'] || ! Ready::of( $post_id, $langs, $record['review'] )['all'] ) {
				return $run;
			}
		}
		return Wait::publish( $post_id, 'complete' ) ? null : self::said( $run, 'refused', 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Read the page; a failure is tried again after 2, 4, 8… minutes, at most an hour.
	 *
	 * @param \WP_Post            $post Post.
	 * @param array<string,mixed> $run  State.
	 * @return array<string,mixed>
	 */
	private static function read( \WP_Post $post, array $run ): array {
		$error = Reader::read( $post );
		if ( '' === $error ) {
			$run['tries'] = 0;
			$run['stuck'] = array();
			return self::said( $run, 'working', 5 );
		}
		$run['tries'] = min( 10, $run['tries'] + 1 );
		return self::said( $run, 'read', min( HOUR_IN_SECONDS, 60 * 2 ** $run['tries'] ), $error );
	}

	/**
	 * The engine this site already uses, among those that work without an open browser.
	 *
	 * @return array{kind:string,names:string[]} kind: chain | google | mymemory | none.
	 */
	public static function engine(): array {
		$names = array();
		foreach ( Registry::ordered() as $p ) {
			$names[] = $p->label();
		}
		if ( ! $names ) { // an engine that has used up today's free share is still the site's engine
			foreach ( Registry::all() as $p ) {
				if ( $p instanceof FreeAiProvider && $p->resting_for_today() && ! Registry::switched_off( $p->id() ) ) {
					$names[] = $p->label();
				}
			}
		}
		if ( $names ) {
			return array( 'kind' => 'chain', 'names' => $names );
		}
		if ( GoogleFree::auto_enabled() ) {
			return array( 'kind' => 'google', 'names' => array( 'Google Translate' ) );
		}
		// Only where the owner has already translated with it: this feature never brings in a new recipient of the texts.
		if ( false !== get_option( MyMemoryProvider::TODAY, false ) ) {
			return array( 'kind' => 'mymemory', 'names' => array( 'MyMemory' ) );
		}
		return array( 'kind' => 'none', 'names' => array() );
	}

	/**
	 * Translate what is missing, language by language, until the deadline.
	 *
	 * @param int                 $post_id  Post.
	 * @param array<string,mixed> $ready    Where it stands.
	 * @param array<string,mixed> $run      State.
	 * @param float               $deadline Deadline.
	 * @return array<string,mixed>
	 */
	private static function translate( int $post_id, array $ready, array $run, float $deadline ): array {
		$hash   = Strings::url_hash( Ready::key( $post_id ) );
		$engine = self::engine()['kind'];
		$whys   = array(); // language => [ why, detail, until ]
		foreach ( $ready['langs'] as $lang => $l ) {
			if ( $l['ready'] ) {
				continue;
			}
			if ( $l['done'] >= $l['total'] ) {
				$whys[ $lang ] = array( 'review', '', 0 );
				continue;
			}
			if ( microtime( true ) >= $deadline ) {
				$whys[ $lang ] = array( 'working', '', 0 );
				continue;
			}
			if ( 'none' === $engine ) {
				Translator::pending_for_browser( $lang, $hash ); // what the site already knows, and what is never translated, costs no engine
				$whys[ $lang ] = array( 'none', '', 0 );
				continue;
			}
			Translator::$ask_first = true;
			$r     = 'google' === $engine ? Translator::google_missing( $lang, $hash, $deadline ) : Translator::translate_missing( $lang, $hash, 0, false, 'mymemory' === $engine ? MyMemoryProvider::ID : '', $deadline );
			Translator::$ask_first = false;
			$left  = count( Strings::untranslated_for_page_language( $hash, $lang ) );
			$error = (string) ( $r['error'] ?? '' );
			if ( 0 === $left ) {
				unset( $run['stuck'][ $lang ] );
				$whys[ $lang ] = array( $ready['langs'][ $lang ]['total'] > 0 && Wait::record( $post_id )['review'] ? 'review' : 'working', '', 0 );
			} elseif ( ! empty( $r['busy'] ) ) {
				$whys[ $lang ] = array( 'busy', '', 0 );
			} elseif ( ! empty( $r['resting_until'] ) || ( 'chain' === $engine && AiUsage::over_limit() ) || ( 'mymemory' === $engine && MyMemoryProvider::used_up() ) ) {
				$whys[ $lang ] = array( 'quota', $error, (int) ( $r['resting_until'] ?? 0 ) );
			} elseif ( ! empty( $r['more'] ) || ! empty( $r['shrunk'] ) || microtime( true ) >= $deadline ) {
				$whys[ $lang ] = array( 'working', '', 0 );
			} elseif ( '' !== $error && 0 === (int) $r['count'] ) {
				$whys[ $lang ] = array( 'engine', $error, 0 );
			} else {
				// The engine answered and something is still missing: three rounds without a step forward, and it is said.
				$n                     = (int) ( $run['stuck'][ $lang ][0] ?? 0 ) === $left ? (int) $run['stuck'][ $lang ][1] + 1 : 1;
				$run['stuck'][ $lang ] = array( $left, $n );
				$whys[ $lang ]         = array( $n >= 3 ? 'stuck' : 'working', $error, 0 );
			}
		}
		$run['langs'] = array_map( static function ( $w ) { return $w[0]; }, $whys );
		foreach ( array( 'working' => 10, 'busy' => 20, 'quota' => HOUR_IN_SECONDS, 'engine' => 10 * MINUTE_IN_SECONDS, 'stuck' => 10 * MINUTE_IN_SECONDS, 'none' => 10 * MINUTE_IN_SECONDS, 'review' => 10 * MINUTE_IN_SECONDS ) as $why => $wait ) {
			foreach ( $whys as $w ) {
				if ( $why === $w[0] ) {
					$run          = self::said( $run, $why, $wait, $w[1] );
					$run['until'] = $w[2];
					if ( $w[2] > time() ) {
						$run['next'] = min( $w[2] + 30, time() + HOUR_IN_SECONDS );
					}
					return $run;
				}
			}
		}
		return $run;
	}

	/**
	 * Note why the page is still waiting, and when to look again.
	 *
	 * @param array<string,mixed> $run    State.
	 * @param string              $why    Reason (see Words::why).
	 * @param int                 $wait   Seconds.
	 * @param string              $detail What the engine or the server said.
	 * @return array<string,mixed>
	 */
	private static function said( array $run, string $why, int $wait, string $detail = '' ): array {
		$run['why']    = $why;
		$run['detail'] = mb_substr( wp_strip_all_tags( $detail ), 0, 400 );
		$run['until']  = 0;
		$run['next']   = time() + $wait;
		return $run;
	}

	/**
	 * The time the owner gave has run out: tell them once, and keep waiting — or stop, if that is what they chose.
	 * Never publish.
	 *
	 * @param int $post_id Post.
	 */
	private static function limit( int $post_id ): void {
		$record = Wait::record( $post_id );
		$run    = self::run( $post_id );
		if ( ! $record || $run['told'] || $record['paused'] || 'date' === $run['why'] ) {
			return;
		}
		// The countdown is online and its page is not ready any more: the owner is told at once if it takes a person, or
		// if the hour has come. The hours of the options are for the wait before the countdown.
		$door = Door::up( $post_id );
		if ( $door ? time() < (int) $record['not_before'] && ( in_array( $run['why'], array( 'start', 'working', 'busy' ), true ) || ( 'read' === $run['why'] && $run['tries'] < 3 ) ) : time() < (int) $record['since'] + $record['hours'] * HOUR_IN_SECONDS ) {
			return;
		}
		$run['told'] = time();
		update_post_meta( $post_id, Wait::RUN, wp_slash( $run ) );
		$stop = 'stop' === $record['then'] && ! $door;
		$user = get_userdata( (int) $record['user'] );
		$mail = $user ? Words::mail( $post_id, $user, $stop ) : null; // written before the wait, and its numbers, go away
		if ( $stop && ! Wait::cancel( $post_id, 'stopped' ) ) {
			return;
		}
		if ( $mail ) {
			wp_mail( $user->user_email, $mail[0], $mail[1] );
		}
	}

	/**
	 * Forget what this process remembers of a post: another one may have saved it meanwhile.
	 *
	 * @param int $post_id Post.
	 */
	private static function fresh( int $post_id ): void {
		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );
	}

	/** @var bool This process holds the lock. */
	private static $locked = false;

	/**
	 * One step at a time on the site. A lock older than three minutes belongs to a process that was killed.
	 */
	private static function lock(): bool {
		if ( ! add_option( self::LOCK, time(), '', 'no' ) ) {
			global $wpdb;
			$old = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB
			if ( (int) $old > time() - 180 || 1 !== (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) time(), self::LOCK, $old ) ) ) { // phpcs:ignore WordPress.DB -- only one takes it over
				return false;
			}
		}
		self::$locked = true;
		static $guard = false;
		if ( ! $guard ) {
			$guard = true;
			register_shutdown_function(
				static function () {
					if ( self::$locked ) {
						delete_option( self::LOCK );
					}
				}
			);
		}
		return true;
	}
}
