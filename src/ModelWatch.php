<?php
/**
 * Model watch: the AI models of the engines that run on the owner's own key.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Providers\AbstractProvider;
use TranslateRocket\Providers\Registry;
use TranslateRocket\Providers\TranslationResult;

defined( 'ABSPATH' ) || exit;

/**
 * 9/12/2026 (the owner, after two uninstall surveys: «prevent errors with the AI APIs, always see whether there are
 * model updates; if it cannot be solved automatically, give a way to open a feedback ticket»). The providers retire
 * models a few times a year, and a site that saved one by name then failed on every sentence until somebody opened
 * the AI screen. Three things here:
 *
 * - rescue(): a translation request answered «this model does not exist any more» moves to a model that does, in
 *   the same request, and the job goes on;
 * - daily(): once a day the list of models of each key in use is read (a free call on every provider) and compared
 *   with the saved model, so the move usually happens before any request fails;
 * - notice(): one line on the plugin's own screens saying what was done, with a way back, or — when nothing could
 *   be done — a way to choose a model and to send the provider's answer to the developer.
 *
 * A model that still exists is never replaced, whoever chose it.
 */
class ModelWatch {

	/** State: events to show, notes about newer models, what was recommended last time. Autoload off. */
	const OPTION = 'trrocket_model_watch';

	/** The daily WP-Cron event. */
	const EVENT = 'trrocket_model_watch';

	/** Transient prefix: the list of models of a key, by provider id. */
	const LISTS = 'trrocket_mw_list_';

	/** How long a list is kept: under a day, so the daily check reads a fresh one. */
	const KEEP = 72000;

	/**
	 * Providers already looked after in this request: one rescue each, never a loop.
	 *
	 * @var array<string,bool>
	 */
	private static $tried = array();

	public function register(): void {
		add_action( self::EVENT, array( __CLASS__, 'daily' ) );
		if ( ! wp_installing() && ! wp_next_scheduled( self::EVENT ) && self::has_any() ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENT );
		}
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_act' ) );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/**
	 * The model the plugin recommends for a provider ('' when it has none). The same model each provider falls
	 * back to when the «Model» field is empty.
	 *
	 * @param string $id Provider id.
	 */
	public static function recommended( string $id ): string {
		$all = array(
			'groq'       => 'openai/gpt-oss-120b',
			'openrouter' => \TranslateRocket\Providers\OpenRouterProvider::FREE_MODELS[0],
			'openai'     => 'gpt-6-luna',
			'gemini'     => 'gemini-flash-lite-latest',
			'anthropic'  => 'claude-haiku-4-5',
			'deepseek'   => \TranslateRocket\Providers\DeepSeekProvider::MODELS[0],
			'qwen'       => \TranslateRocket\Providers\QwenProvider::MODELS[0],
			'zai'        => Providers\ZaiProvider::FREE_MODELS[0],
		);
		return $all[ $id ] ?? '';
	}

	/**
	 * Does the provider's answer say that the model itself is gone (retired, renamed, not open to this key)?
	 *
	 * The shapes, from each provider's API: OpenAI, Groq and Qwen «HTTP 404 … The model `x` does not exist or you do
	 * not have access to it» (code model_not_found); Groq «HTTP 400 … has been decommissioned and is no longer
	 * supported» (model_decommissioned); Anthropic «HTTP 404 … not_found_error … model: x»; Gemini «HTTP 404 …
	 * models/x is not found for API version v1beta, or is not supported for generateContent»; OpenRouter «HTTP 404 …
	 * No endpoints found for x» and «HTTP 400 … is not a valid model ID»; DeepSeek «HTTP 400 … Model Not Exist».
	 *
	 * @param string $error The error as the provider class reports it («Groq: HTTP 404: …»).
	 */
	public static function model_gone( string $error ): bool {
		if ( ! preg_match( '/\bHTTP (400|404|410)\b/', $error ) ) {
			return false;
		}
		return (bool) preg_match(
			'/model_not_found|model_decommissioned|not_found_error|no endpoints found|not a valid model|is not found for api version'
			. '|model[^.]{0,80}(does not exist|not exist|not found|decommissioned|deprecated|retired|no longer (supported|available))'
			. '|(unknown|invalid) model/i',
			$error
		);
	}

	/**
	 * A request failed. When the reason is the model, move to one that exists and ask again.
	 *
	 * @param mixed             $provider The provider that failed.
	 * @param TranslationResult $result   What it answered.
	 * @param callable          $again    Asks the same provider again; returns a TranslationResult.
	 * @return TranslationResult The new answer after a move, or $result untouched.
	 */
	public static function rescue( $provider, TranslationResult $result, callable $again ): TranslationResult {
		if ( ! $provider instanceof AbstractProvider || $result->success || ! empty( $result->resting ) || ! self::model_gone( (string) $result->error ) ) {
			return $result;
		}
		$id = $provider->id();
		if ( isset( self::$tried[ $id ] ) || '' === self::recommended( $id ) ) {
			return $result;
		}
		self::$tried[ $id ] = true;

		$saved = self::saved_model( $id );
		// A model being tried from the settings screen with a key or a model not saved yet: nothing of ours to change.
		if ( $provider->chosen_model() !== $saved ) {
			return $result;
		}
		$old    = '' !== $saved ? $saved : self::recommended( $id );
		$answer = self::clean( (string) $result->error, $id );
		$state  = self::state();
		$event  = $state['events'][ $id ] ?? null;
		// Already known and nothing found less than an hour ago: a job of 200 steps does not ask the list 200 times.
		if ( is_array( $event ) && 'stuck' === ( $event['state'] ?? '' ) && $old === ( $event['model'] ?? '' ) && time() - (int) ( $event['t'] ?? 0 ) < HOUR_IN_SECONDS ) {
			return $result;
		}

		// A fresh list: yesterday's would still show a model retired this morning.
		$lists = self::lists( $provider, true );
		// 23/12/2026: OpenAI lists the short names too. A key that lists only a dated copy (gpt-4o-2024-05-13) has lost
		// «gpt-4o», and the provider has just said so: there, the name must be in the list as it is.
		$there = 'openai' === $id ? in_array( $old, (array) $lists['all'], true ) : self::present( $old, (array) $lists['all'] );
		if ( ! empty( $lists['all'] ) && $there ) {
			// The provider still lists it: the 400 was about something else, and a model that exists is never replaced.
			return $result;
		}

		foreach ( array_slice( self::pick( $id, $old, $lists ), 0, 2 ) as $new ) {
			$provider->use_model( $new );
			$second = $again();
			if ( ! $second instanceof TranslationResult ) {
				break;
			}
			// Saved when it answered; or when the list vouches for it and what went wrong is not the model (a rate
			// limit, a sentence too long): the job deals with those as it always did.
			if ( $second->success || ( ! empty( $lists['all'] ) && ! self::model_gone( (string) $second->error ) ) ) {
				self::switched( $provider, $old, $saved, $new, $answer );
				return $second;
			}
		}
		$provider->use_model( $saved );
		self::stuck( $provider, $old, $answer );
		return $result;
	}

	/**
	 * The daily check: the list of models of every key in use, against the saved model.
	 */
	public static function daily(): void {
		if ( ! self::has_any() ) {
			wp_clear_scheduled_hook( self::EVENT ); // no key left to watch: it is scheduled again when one is saved
			return;
		}
		foreach ( self::watched() as $id => $provider ) {
			$saved = self::saved_model( $id );
			$rec   = self::recommended( $id );
			$old   = '' !== $saved ? $saved : $rec;
			$lists = self::lists( $provider, false );
			$state = self::state();

			if ( ! empty( $lists['all'] ) && ! self::present( $old, $lists['all'] ) ) {
				// The owner pressed «Undo» for this very model: the list alone does not move it again.
				if ( $old === ( $state['hold'][ $id ] ?? '' ) ) {
					continue;
				}
				if ( $provider instanceof Providers\ZaiProvider ) {
					// Its list may leave out the free models: the model itself is asked before anything is said or changed.
					if ( ! $provider->gone( $old ) ) {
						continue;
					}
					$lists['answers'] = array_values( array_filter( self::pick( $id, $old, $lists ), static function ( $m ) use ( $provider ) { return ! $provider->gone( $m ); } ) );
				}
				$answer = 'Not in the list of models this key can use (' . count( $lists['all'] ) . ' listed).';
				$new    = $lists['answers'] ?? self::pick( $id, $old, $lists );
				if ( ! empty( $new ) ) {
					self::switched( $provider, $old, $saved, $new[0], $answer );
				} else {
					self::stuck( $provider, $old, $answer );
				}
				continue;
			}

			// The plugin recommends another model than last time (an update brought it), and the owner is on the old
			// recommended one, saved by name: said, never changed by itself — the old one still works.
			$seen = (string) ( $state['rec'][ $id ] ?? '' );
			if ( $seen !== $rec ) {
				if ( '' !== $seen && $saved === $seen && ! empty( $lists['all'] ) && self::present( $rec, $lists['all'] ) ) {
					$state['newer'][ $id ] = array(
						'label' => $provider->label(),
						'from'  => $saved,
						'to'    => $rec,
						't'     => time(),
					);
				}
				$state['rec'][ $id ] = $rec;
				self::save( $state );
			}
		}
		$state        = self::state();
		$state['ran'] = time();
		self::save( $state );
	}

	/**
	 * The models of a provider's key: those worth offering ('list') and every id the provider sent ('all').
	 *
	 * @param AbstractProvider $provider Provider, with its saved key.
	 * @param bool             $fresh    Ask the provider even when a list is kept.
	 * @return array{k:string,list:string[],all:string[],t:int}
	 */
	public static function lists( AbstractProvider $provider, bool $fresh = false ): array {
		$id   = $provider->id();
		// Kept for this key only: another key may see other models. The key itself is never stored here.
		$sign = substr( hash( 'sha256', self::key( $id ) ), 0, 12 );
		$kept = get_transient( self::LISTS . $id );
		if ( ! $fresh && is_array( $kept ) && $sign === ( $kept['k'] ?? '' ) && ! empty( $kept['all'] ) ) {
			return $kept;
		}
		$list = array_values( array_map( 'strval', (array) $provider->list_models() ) );
		$out  = array(
			'k'    => $sign,
			'list' => $list,
			'all'  => $provider->listed_ids(),
			't'    => time(),
		);
		// A list that could not be read is not kept: «no answer» must never read as «no models».
		if ( ! empty( $out['all'] ) ) {
			set_transient( self::LISTS . $id, $out, self::KEEP );
		}
		return $out;
	}

	/**
	 * Is the model in the list? Exactly, or as the name without its date: Anthropic lists
	 * «claude-haiku-4-5-20251001» for «claude-haiku-4-5», OpenAI «gpt-4o-mini-2024-07-18».
	 *
	 * @param string   $model Model id.
	 * @param string[] $all   Every id the provider listed.
	 */
	public static function present( string $model, array $all ): bool {
		if ( in_array( $model, $all, true ) ) {
			return true;
		}
		$dated = '/^' . preg_quote( $model, '/' ) . '-(\d{6,8}|\d{4}-\d{2}-\d{2})$/';
		foreach ( $all as $one ) {
			if ( preg_match( $dated, (string) $one ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The models to move to, best first: the recommended one; then the closest relative of the retired model (the
	 * longest common start of the name, the highest version); then the first one the provider offers.
	 *
	 * @param string $id    Provider id.
	 * @param string $old   The model that is gone.
	 * @param array  $lists What lists() returned.
	 * @return string[]
	 */
	public static function pick( string $id, string $old, array $lists ): array {
		if ( Providers\ZaiProvider::ID === $id ) {
			// Its other models are billed: only a free one ever takes the place of another by itself.
			return array_values( array_diff( Providers\ZaiProvider::FREE_MODELS, array( $old ) ) );
		}
		$rec   = self::recommended( $id );
		$all   = (array) ( $lists['all'] ?? array() );
		$offer = array_values( array_diff( (array) ( $lists['list'] ?? array() ), array( $old ) ) );
		$out   = array();
		// Without a list (the provider did not answer) only the recommended model is worth one try.
		if ( '' !== $rec && $rec !== $old && ( empty( $all ) || self::present( $rec, $all ) ) ) {
			$out[] = $rec;
		}
		// 23/12/2026: OpenAI closes the gpt-4o and gpt-4.1 families on 14/1/2027. A key that does not list the
		// recommended model must not land, by likeness of name, on another model of a closing family or on one made for
		// something else (search, code): the small models first, the newest version first.
		if ( 'openai' === $id ) {
			$fit = array_values(
				array_filter(
					$offer,
					static function ( $one ) {
						return ! preg_match( '/^(gpt-3|gpt-4|chatgpt|ft:)|search|codex|instruct|research|-pro\b/i', (string) $one );
					}
				)
			);
			if ( ! empty( $fit ) ) {
				usort(
					$fit,
					static function ( $a, $b ) {
						$small = static function ( $m ) {
							return preg_match( '/luna|nano|mini/i', (string) $m ) ? 1 : 0;
						};
						return $small( $b ) <=> $small( $a ) ?: strnatcmp( (string) $b, (string) $a );
					}
				);
				$offer = $fit;
			}
		}
		$best = '';
		$long = 5; // at least six characters in common: «gpt-4o», «gemini», «qwen3.»
		foreach ( $offer as $one ) {
			$n   = 0;
			$max = min( strlen( $one ), strlen( $old ) );
			while ( $n < $max && $one[ $n ] === $old[ $n ] ) {
				++$n;
			}
			if ( $n > $long || ( $n === $long && '' !== $best && strnatcmp( $one, $best ) > 0 ) ) {
				$long = $n;
				$best = $one;
			}
		}
		if ( '' !== $best ) {
			$out[] = $best;
		}
		if ( ! empty( $offer ) ) {
			$out[] = $offer[0];
		}
		/**
		 * The successor of a retired model (9/12/2026: one choice shared with TranslateRocket Premium, which
		 * asks the same question). Returning a model puts it first; '' leaves the plugin's own order.
		 *
		 * @param string   $best First choice of the plugin ('' when none).
		 * @param string   $id   Provider id.
		 * @param string   $old  The model that is gone.
		 * @param string[] $all  Every model the provider lists for this key (empty when it did not answer).
		 */
		$hint = (string) apply_filters( 'trrocket_model_successor', $out[0] ?? '', $id, $old, $all );
		if ( '' !== $hint && $hint !== $old && ( empty( $all ) || self::present( $hint, $all ) ) ) {
			array_unshift( $out, $hint );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The state, with every part present.
	 *
	 * @return array<string,mixed>
	 */
	public static function state(): array {
		$s = get_option( self::OPTION );
		$s = is_array( $s ) ? $s : array();
		foreach ( array( 'events', 'newer', 'rec', 'ours', 'hold' ) as $part ) {
			if ( empty( $s[ $part ] ) || ! is_array( $s[ $part ] ) ) {
				$s[ $part ] = array();
			}
		}
		return $s;
	}

	/**
	 * For the tests: a new request, as far as rescue() is concerned.
	 */
	public static function forget(): void {
		self::$tried = array();
	}

	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Is there a key to watch? Read from the settings alone: this runs on every request until the event is scheduled.
	 */
	private static function has_any(): bool {
		foreach ( (array) ( Settings::get()['providers'] ?? array() ) as $id => $conf ) {
			if ( is_array( $conf ) && '' !== self::recommended( (string) $id ) && '' !== trim( (string) ( $conf['api_key'] ?? '' ) ) && empty( $conf['off'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The engines to watch: a model chosen by name, a saved key, «Use this engine» on.
	 *
	 * @return array<string,AbstractProvider>
	 */
	private static function watched(): array {
		$out = array();
		foreach ( Registry::all() as $provider ) {
			$id = $provider->id();
			if ( $provider instanceof AbstractProvider && '' !== self::recommended( $id ) && '' !== self::key( $id ) && ! Registry::switched_off( $id ) ) {
				$out[ $id ] = $provider;
			}
		}
		return $out;
	}

	private static function key( string $id ): string {
		return trim( (string) ( Settings::get()['providers'][ $id ]['api_key'] ?? '' ) );
	}

	private static function saved_model( string $id ): string {
		return trim( (string) ( Settings::get()['providers'][ $id ]['model'] ?? '' ) );
	}

	/**
	 * Save a model as the AI Translation screen does: the «model» of the provider, in the plugin's settings.
	 */
	private static function set_model( string $id, string $model ): void {
		$settings = Settings::get();
		if ( empty( $settings['providers'][ $id ] ) || ! is_array( $settings['providers'][ $id ] ) ) {
			$settings['providers'][ $id ] = array();
		}
		$old                                   = (string) ( $settings['providers'][ $id ]['model'] ?? '' );
		$settings['providers'][ $id ]['model'] = sanitize_text_field( $model );
		Settings::update( $settings );
		if ( $old !== $model ) {
			/**
			 * The model of an engine was changed by the model watch (also fired by TranslateRocket Premium).
			 *
			 * @param string $id  Provider id.
			 * @param string $old The model before ('' = the engine's default).
			 * @param string $new The model now.
			 */
			do_action( 'trrocket_model_replaced', $id, $old, $model );
		}
	}

	/**
	 * The provider's answer, short and safe to show and to send: no key, no tags, 300 characters.
	 */
	private static function clean( string $answer, string $id ): string {
		$key = self::key( $id );
		if ( '' !== $key ) {
			$answer = str_replace( $key, '[key]', $answer );
		}
		$answer = trim( wp_strip_all_tags( $answer ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $answer, 0, 300 ) : substr( $answer, 0, 300 );
	}

	/**
	 * The model was replaced: saved, remembered as «was X, now Y», written in the log.
	 *
	 * @param AbstractProvider $provider Provider.
	 * @param string           $old      The model that is gone.
	 * @param string           $saved    What the «Model» field held ('' = the default): what «Undo» puts back.
	 * @param string           $new      The model used from now on.
	 * @param string           $answer   The provider's answer, already cleaned.
	 */
	private static function switched( AbstractProvider $provider, string $old, string $saved, string $new, string $answer ): void {
		$id = $provider->id();
		self::set_model( $id, $new );
		$state                  = self::state();
		$state['events'][ $id ] = array(
			'state'  => 'switched',
			'label'  => $provider->label(),
			'model'  => $old,
			'prev'   => $saved,
			'to'     => $new,
			'answer' => $answer,
			't'      => time(),
		);
		$state['ours'][ $id ]   = $new;
		unset( $state['hold'][ $id ], $state['newer'][ $id ] );
		self::save( $state );
		Logger::warning(
			'ai',
			/* translators: 1: provider name, 2: the retired AI model, 3: the model used instead. */
			sprintf( __( 'Model watch: %1$s no longer offers %2$s, now using %3$s.', 'translate-rocket' ), $provider->label(), $old, $new ),
			$answer
		);
	}

	/**
	 * The model is gone and nothing could take its place: remembered for the notice, written in the log.
	 */
	private static function stuck( AbstractProvider $provider, string $old, string $answer ): void {
		$id    = $provider->id();
		$state = self::state();
		$event = $state['events'][ $id ] ?? null;
		// The same case seen again the next day: the notice, and whether it was sent, stay as they are.
		if ( is_array( $event ) && 'stuck' === ( $event['state'] ?? '' ) && $old === ( $event['model'] ?? '' ) ) {
			$state['events'][ $id ]['t'] = time();
			self::save( $state );
			return;
		}
		$state['events'][ $id ] = array(
			'state'  => 'stuck',
			'label'  => $provider->label(),
			'model'  => $old,
			'answer' => $answer,
			't'      => time(),
		);
		self::save( $state );
		Logger::error(
			'ai',
			/* translators: 1: provider name, 2: the retired AI model. */
			sprintf( __( 'Model watch: %1$s no longer offers %2$s and no replacement was found.', 'translate-rocket' ), $provider->label(), $old ),
			$answer
		);
	}

	/**
	 * The address of one of the notice's buttons.
	 */
	private static function action_url( string $act, string $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'trrocket_mw' => $act,
					'trr_p'       => $id,
				)
			),
			'trrocket_mw_' . $act . '_' . $id
		);
	}

	/**
	 * A button of the notice was pressed: Keep, Undo, Dismiss, Send the error, Use it (the newer model), Keep (the old one).
	 */
	public static function maybe_act(): void {
		if ( ! isset( $_GET['trrocket_mw'], $_GET['trr_p'], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$act = sanitize_key( wp_unslash( $_GET['trrocket_mw'] ) );
		$id  = sanitize_key( wp_unslash( $_GET['trr_p'] ) );
		if ( ! in_array( $act, array( 'keep', 'undo', 'dismiss', 'report', 'use', 'later' ), true )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'trrocket_mw_' . $act . '_' . $id ) ) {
			return;
		}
		$state = self::state();
		$event = isset( $state['events'][ $id ] ) && is_array( $state['events'][ $id ] ) ? $state['events'][ $id ] : null;
		$newer = isset( $state['newer'][ $id ] ) && is_array( $state['newer'][ $id ] ) ? $state['newer'][ $id ] : null;

		if ( 'undo' === $act && $event && 'switched' === ( $event['state'] ?? '' ) ) {
			self::set_model( $id, (string) ( $event['prev'] ?? '' ) );
			// The owner wants that model: the daily list does not move it again. A request the provider refuses still does.
			$state['hold'][ $id ] = (string) ( $event['model'] ?? '' );
			unset( $state['events'][ $id ], $state['ours'][ $id ] );
		} elseif ( in_array( $act, array( 'keep', 'dismiss' ), true ) && $event ) {
			unset( $state['events'][ $id ] );
		} elseif ( 'report' === $act && $event ) {
			$state['events'][ $id ]['sent'] = self::send_report( $event, $id ) ? 1 : -1;
		} elseif ( 'use' === $act && $newer ) {
			self::set_model( $id, (string) ( $newer['to'] ?? '' ) );
			$state['ours'][ $id ] = (string) ( $newer['to'] ?? '' );
			unset( $state['newer'][ $id ] );
		} elseif ( 'later' === $act && $newer ) {
			unset( $state['newer'][ $id ] );
		}
		self::save( $state );
		wp_safe_redirect( remove_query_arg( array( 'trrocket_mw', 'trr_p', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * «Send the error»: the same report, to the same address and under the same switch (trrocket_report_send), as the
	 * one under a failed «Translate my site» — engine, model and the provider's answer, with the plugin, WordPress and
	 * PHP versions. No key, no site address, no e-mail. Only on the owner's click.
	 *
	 * @param array<string,mixed> $event The remembered case.
	 * @param string              $id    Provider id.
	 */
	private static function send_report( array $event, string $id ): bool {
		/** This filter is documented in src/Admin/OneClick.php */
		if ( ! apply_filters( 'trrocket_report_send', true ) ) {
			return false;
		}
		$detail = 'Model watch. Engine: ' . $id . '. Model: ' . (string) ( $event['model'] ?? '' ) . '. Answer: ' . self::clean( (string) ( $event['answer'] ?? '' ), $id );
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $host ) {
			$detail = str_ireplace( $host, '[site]', $detail );
		}
		$detail = (string) preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[e-mail]', $detail );
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$r      = wp_remote_post(
			\TranslateRocket\Admin\OneClick::REPORT,
			array(
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'kind'    => 'error',
						'detail'  => function_exists( 'mb_substr' ) ? mb_substr( $detail, 0, 500 ) : substr( $detail, 0, 500 ),
						'reach'   => '',
						'context' => \TranslateRocket\Admin\Farewell::context(),
						'browser' => \TranslateRocket\Admin\Farewell::browser( $ua ),
					)
				),
			)
		);
		return ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r );
	}

	/**
	 * One line for each case, on the plugin's own screens only.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! \TranslateRocket\Admin\NoticeTidy::ours() ) {
			return;
		}
		$state = self::state();
		if ( empty( $state['events'] ) && empty( $state['newer'] ) ) {
			return;
		}
		$ai_page = admin_url( 'admin.php?page=translate-rocket-ai' );
		$code    = static function ( string $model ): string {
			// A model id can be 40 characters with no space: on a phone it breaks instead of widening the page.
			return '<code style="overflow-wrap:anywhere">' . esc_html( $model ) . '</code>';
		};
		$button  = static function ( string $url, string $label, bool $primary = false ): string {
			return '<a class="button button-small' . ( $primary ? ' button-primary' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		};
		$info    = static function (): void {
			\TranslateRocket\Admin\Admin::info_static( __( 'Model watch: once a day, and whenever a translation fails because of the model, TranslateRocket asks each AI engine you use which models your key can still use. If the model you chose was retired, it moves to the recommended one, so translations do not stop, and tells you here. A model that still exists is never replaced. «Send the error» sends only the engine, the model and the engine\'s answer: never your API key.', 'translate-rocket' ) );
		};
		$row     = 'display:flex;flex-wrap:wrap;gap:6px;align-items:center';

		foreach ( $state['events'] as $id => $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$id     = sanitize_key( (string) $id );
			$label  = (string) ( $event['label'] ?? $id );
			$answer = (string) ( $event['answer'] ?? '' );
			$gone   = 'stuck' === ( $event['state'] ?? '' );
			echo '<div class="notice ' . ( $gone ? 'notice-error' : 'notice-warning' ) . '" data-trrocket="model-watch" data-state="' . esc_attr( $gone ? 'stuck' : 'switched' ) . '" data-provider="' . esc_attr( $id ) . '"><p>';
			if ( $gone ) {
				printf(
					/* translators: 1: provider name (e.g. Groq), 2: the retired AI model. */
					esc_html__( '%1$s retired the model %2$s. TranslateRocket could not find a replacement by itself.', 'translate-rocket' ),
					'<strong>' . esc_html( $label ) . '</strong>',
					$code( (string) ( $event['model'] ?? '' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $code.
				);
				if ( Providers\ZaiProvider::ID === $id ) {
					echo ' ' . esc_html__( 'The other models of Z.ai are paid, so none was chosen for you.', 'translate-rocket' );
				}
			} else {
				printf(
					/* translators: 1: provider name (e.g. Groq), 2: the retired AI model, 3: the model used instead. */
					esc_html__( '%1$s retired the model %2$s: TranslateRocket now uses %3$s.', 'translate-rocket' ),
					'<strong>' . esc_html( $label ) . '</strong>',
					$code( (string) ( $event['model'] ?? '' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $code.
					$code( (string) ( $event['to'] ?? '' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $code.
				);
			}
			echo ' ';
			$info();
			echo '</p><p style="' . esc_attr( $row ) . '">';
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- every piece is escaped in $button.
			if ( $gone ) {
				echo $button( $ai_page, __( 'Choose a model', 'translate-rocket' ), true );
				$sent = (int) ( $event['sent'] ?? 0 );
				if ( 1 === $sent ) {
					echo '<span>' . esc_html__( 'Sent, thank you. We read every report.', 'translate-rocket' ) . '</span>';
				} elseif ( apply_filters( 'trrocket_report_send', true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- documented in OneClick.
					echo $button( self::action_url( 'report', $id ), __( 'Send the error', 'translate-rocket' ) );
					if ( -1 === $sent ) {
						echo '<span>' . esc_html__( 'It could not be sent. You can write to us with «Help».', 'translate-rocket' ) . '</span>';
					}
				}
				echo $button( self::action_url( 'dismiss', $id ), __( 'Dismiss', 'translate-rocket' ) );
			} else {
				echo $button( self::action_url( 'keep', $id ), __( 'Keep', 'translate-rocket' ), true );
				echo $button( $ai_page, __( 'Choose another', 'translate-rocket' ) );
				echo $button( self::action_url( 'undo', $id ), __( 'Undo', 'translate-rocket' ) );
			}
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</p>';
			if ( '' !== $answer ) {
				echo '<details class="trr-err-details"><summary>' . esc_html__( 'Technical details', 'translate-rocket' ) . '</summary><code style="word-break:break-word">' . esc_html( $answer ) . '</code>';
				if ( $gone ) {
					// What «Send the error» sends, said before the click, in the words of the same button elsewhere.
					echo '<p class="description">' . esc_html__( 'Only the error, the plugin, WordPress and PHP versions, the theme and the names of the other active plugins are sent. No site address, no content, no e-mail.', 'translate-rocket' ) . '</p>';
				}
				echo '</details>';
			}
			echo '</div>';
		}

		foreach ( $state['newer'] as $id => $note ) {
			if ( ! is_array( $note ) ) {
				continue;
			}
			$id = sanitize_key( (string) $id );
			echo '<div class="notice notice-info" data-trrocket="model-watch" data-state="newer" data-provider="' . esc_attr( $id ) . '"><p>';
			printf(
				/* translators: 1: provider name (e.g. Groq), 2: the newer AI model, 3: the model in use. */
				esc_html__( '%1$s: a newer model is available, %2$s (you use %3$s).', 'translate-rocket' ),
				'<strong>' . esc_html( (string) ( $note['label'] ?? $id ) ) . '</strong>',
				$code( (string) ( $note['to'] ?? '' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $code.
				$code( (string) ( $note['from'] ?? '' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $code.
			);
			echo ' ';
			$info();
			echo '</p><p style="' . esc_attr( $row ) . '">';
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- every piece is escaped in $button.
			echo $button( self::action_url( 'use', $id ), __( 'Use it', 'translate-rocket' ), true );
			echo $button( self::action_url( 'later', $id ), __( 'Keep', 'translate-rocket' ) );
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</p></div>';
		}
	}
}
