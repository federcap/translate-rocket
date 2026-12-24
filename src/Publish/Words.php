<?php
/**
 * «Publish when translated»: what is said to people.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Publish;

use TranslateRocket\Languages;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Every reason a page is still waiting, in plain words and with the next step: the same in the panel, in the notice and
 * in the e-mail.
 */
class Words {

	/** The guide. */
	const GUIDE = 'https://translaterocket.com/features/publish-when-translated/';

	/**
	 * «Waiting for translations: 3 of 5 languages ready».
	 *
	 * @param int $post_id Post.
	 */
	public static function line( int $post_id ): string {
		$r = Wait::ready( $post_id );
		/* translators: 1: languages ready, 2: languages needed. */
		return sprintf( __( 'Waiting for translations: %1$d of %2$d languages ready', 'translate-rocket' ), $r['ready'], $r['count'] );
	}

	/**
	 * Where the unpublished text goes.
	 */
	public static function engine(): string {
		$e = Worker::engine();
		if ( 'none' === $e['kind'] ) {
			return __( 'No engine on this site can translate by itself yet. The translator inside Chrome and Edge needs an open page, so the publication would wait for you.', 'translate-rocket' );
		}
		/* translators: %s: name of the translation engine, or several. */
		$t = sprintf( __( 'Your unpublished text is sent only to the engine you already use: %s.', 'translate-rocket' ), implode( ', ', $e['names'] ) );
		if ( 'mymemory' === $e['kind'] ) {
			$t .= ' ' . __( 'MyMemory is a public service and may keep the sentences it translates.', 'translate-rocket' );
		}
		return $t;
	}

	/**
	 * Why the button was refused.
	 *
	 * @param string $code From Wait::press().
	 */
	public static function refused( string $code ): string {
		switch ( $code ) {
			case 'publish':
				return __( 'This page is already online, so there is nothing to hold back. Nothing was changed: new or edited sentences are translated as usual.', 'translate-rocket' );
			case 'private':
				return __( 'This page is private: visitors never see it, so there is nothing to wait for.', 'translate-rocket' );
			case 'auto-draft':
				return __( 'Write something and save the page first.', 'translate-rocket' );
			case 'trash':
				return __( 'This page is in the Trash.', 'translate-rocket' );
			case 'rights':
				return __( 'Only someone who may publish this page can do this. Send it for review: the editor who approves it finds this button too.', 'translate-rocket' );
			case 'admins':
				return __( 'On this site only administrators can use this button. You can still publish as usual.', 'translate-rocket' );
			case 'door_date':
				return __( 'To open the page with a countdown, choose a day and a time still to come under «Not before».', 'translate-rocket' );
			case 'no_langs':
				return __( 'No language is online yet: choose at least one language to wait for.', 'translate-rocket' );
		}
		return __( 'This kind of page cannot wait for its translations.', 'translate-rocket' );
	}

	/**
	 * Why a page is still waiting, and what to do.
	 *
	 * @param int $post_id Post.
	 * @return array{text:string,level:string,links:array<int,array{0:string,1:string}>} level: ok | wait | act.
	 */
	public static function why( int $post_id ): array {
		$record = Wait::record( $post_id );
		$post   = get_post( $post_id );
		if ( ! $record || ! $post ) {
			return array( 'text' => '', 'level' => 'ok', 'links' => array() );
		}
		$run   = Worker::run( $post_id );
		$hold  = Worker::hold( $record, $post );
		$why   = '' !== $hold ? $hold : (string) $run['why'];
		$admin = current_user_can( 'manage_options' );
		$keys  = $admin ? array( array( __( 'Add a free AI key', 'translate-rocket' ), admin_url( 'admin.php?page=translate-rocket-ai' ) ) ) : array();
		$ask   = $admin ? '' : ' ' . __( 'Ask the administrator of the site.', 'translate-rocket' );
		$said  = '' !== $run['detail'] ? ' (' . rtrim( $run['detail'], '. ' ) . ')' : '';
		$level = 'act';
		$links = array();
		switch ( $why ) {
			case 'paused':
				$text = __( 'TranslateRocket was switched off while this page was waiting, so nothing was published. Press «Keep waiting» to go on.', 'translate-rocket' );
				break;
			case 'rights':
				$text = __( 'The person who pressed the button can no longer publish this page. Someone who can must press «Keep waiting».', 'translate-rocket' );
				break;
			case 'admins':
				$text = __( 'This button is now for administrators only. An administrator can press «Keep waiting» to go on.', 'translate-rocket' );
				break;
			case 'changed':
				$text = __( 'The page was changed by someone who may not publish it. Read it again, then press «Keep waiting» to accept the changes.', 'translate-rocket' );
				break;
			case 'no_langs':
				$text = __( 'The languages this page was waiting for are no longer on the site, or none is online. Choose the languages again.', 'translate-rocket' );
				break;
			case 'read':
				/* translators: %s: what happened, in brackets. */
				$text = sprintf( __( 'The page could not be read as a visitor sees it%s. It is tried again by itself.', 'translate-rocket' ), $said );
				break;
			case 'refused':
				$text = __( 'Everything is ready, but WordPress did not publish the page: another plugin may have stopped it. It is tried again by itself; you can also press «Publish now anyway».', 'translate-rocket' );
				break;
			case 'none':
				$text  = __( 'No engine on this site can translate without an open browser. Translate this page yourself in Chrome or Edge, or add a free AI key: then it goes on by itself.', 'translate-rocket' ) . $ask;
				$links = array_merge( $keys, self::pages( $post_id ) );
				break;
			case 'quota':
				$text = $run['until'] > time()
					/* translators: %s: date and time. */
					? sprintf( __( 'Today\'s limit of your engine is used up. It goes on by itself after %s. To finish sooner, add another engine.', 'translate-rocket' ), self::when( (int) $run['until'] ) )
					: __( 'Today\'s limit of your engine is used up. It goes on by itself tomorrow. To finish sooner, add another engine.', 'translate-rocket' );
				$links = $keys;
				break;
			case 'engine':
				/* translators: %s: error of the engine, in brackets. */
				$text  = sprintf( __( 'Your engine is not answering%s. It is tried again every ten minutes. Check the engine, or add another one.', 'translate-rocket' ), $said ) . $ask;
				$links = $admin ? array( array( __( 'Check the engines', 'translate-rocket' ), admin_url( 'admin.php?page=translate-rocket-ai' ) ) ) : array();
				break;
			case 'stuck':
				$text  = __( 'Your engine could not translate the sentences below. Write them by hand, or mark them «keep as they are»: then it goes on by itself.', 'translate-rocket' ) . $ask;
				$links = self::pages( $post_id );
				break;
			case 'review':
				$text = __( 'Everything is translated. Read the translations and approve each language: the page is published after the last one.', 'translate-rocket' );
				break;
			case 'date':
				$text = Door::up( $post_id )
					/* translators: %s: date and time. */
					? __( 'Everything is ready. Visitors see the title and the countdown; the page opens in every language on %s.', 'translate-rocket' )
					/* translators: %s: date and time. */
					: __( 'Everything is ready. The page goes online on %s, as you asked.', 'translate-rocket' );
				$text  = sprintf( $text, self::when( (int) $record['not_before'] ) );
				$level = 'ok';
				break;
			case 'busy':
				$text  = __( 'Another translation is running on this site: this page is next.', 'translate-rocket' );
				$level = 'wait';
				break;
			case 'working':
				$text  = __( 'Translating in the background. You can close this page: it is published by itself when the last language is ready.', 'translate-rocket' );
				$level = 'wait';
				break;
			default:
				$text  = __( 'Reading the page and preparing the translations. You can close this page.', 'translate-rocket' );
				$level = 'wait';
		}
		if ( 'date' !== $why && Door::up( $post_id ) ) {
			$text = ( $record['not_before'] > time()
				? __( 'The countdown is online, but the page has changed and is not complete in every language.', 'translate-rocket' )
				: __( 'The countdown has ended, but the page is not complete in every language, so it has not opened.', 'translate-rocket' ) ) . ' ' . $text;
		}
		if ( 'act' !== $level && ! ( 'date' === $why && Door::up( $post_id ) ) && self::cron_asleep() ) {
			$text  = __( 'The scheduled tasks of WordPress are not running on this site, so the work goes on only while this page is open. Keep it open, or ask your hosting to call wp-cron.php every few minutes.', 'translate-rocket' );
			$level = 'act';
		}
		return array( 'text' => $text, 'level' => $level, 'links' => $links );
	}

	/**
	 * Date and time as the site writes them.
	 *
	 * @param int $at Unix time.
	 */
	public static function when( int $at ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at );
	}

	/**
	 * WordPress' scheduled tasks look asleep: something was due more than ten minutes ago.
	 */
	public static function cron_asleep(): bool {
		$crons = _get_cron_array();
		$first = is_array( $crons ) && $crons ? (int) min( array_filter( array_keys( $crons ), 'is_numeric' ) ) : 0;
		return $first > 0 && $first < time() - 10 * MINUTE_IN_SECONDS;
	}

	/**
	 * The page's sentences on the Translations screen, for each language still missing some.
	 *
	 * @param int $post_id Post.
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function pages( int $post_id ): array {
		$out = array();
		if ( ! current_user_can( 'manage_options' ) ) {
			return $out;
		}
		foreach ( Wait::ready( $post_id )['langs'] as $lang => $l ) {
			if ( ! $l['ready'] ) {
				/* translators: %s: language name. */
				$out[] = array( sprintf( __( 'Translate into %s', 'translate-rocket' ), Languages::label( $lang ) ), self::sentences( $post_id, $lang ) );
			}
		}
		return $out;
	}

	/**
	 * Address of a waiting page's sentences in a language.
	 *
	 * @param int    $post_id Post.
	 * @param string $lang    Language.
	 */
	public static function sentences( int $post_id, string $lang ): string {
		return add_query_arg( array( 'page' => 'translate-rocket-strings', 'lang' => $lang, 'loc' => Strings::url_hash( Ready::key( $post_id ) ) ), admin_url( 'admin.php' ) );
	}

	/**
	 * The e-mail when the time given has run out: [ subject, text ], in the reader's language.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_User $user    Reader.
	 * @param bool     $stopped The wait ends here.
	 * @return string[]
	 */
	public static function mail( int $post_id, \WP_User $user, bool $stopped ): array {
		$switched = switch_to_locale( get_user_locale( $user ) );
		$before   = get_current_user_id();
		wp_set_current_user( $user->ID ); // the next step depends on what this person may do
		$title = wp_specialchars_decode( wp_strip_all_tags( (string) get_the_title( $post_id ) ), ENT_QUOTES );
		$site  = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$why   = self::why( $post_id );
		$rows  = array();
		foreach ( Wait::ready( $post_id )['langs'] as $lang => $l ) {
			if ( ! $l['ready'] ) {
				/* translators: 1: language, 2: sentences translated, 3: sentences of the page. */
				$rows[] = '- ' . sprintf( __( '%1$s: %2$d of %3$d sentences', 'translate-rocket' ), Languages::label( $lang ), $l['done'], $l['total'] );
			}
		}
		$subject = $stopped
			/* translators: 1: site name, 2: page title. */
			? __( '[%1$s] «%2$s» was not published: its translations are not ready', 'translate-rocket' )
			/* translators: 1: site name, 2: page title. */
			: __( '[%1$s] «%2$s» is still waiting for its translations', 'translate-rocket' );
		$end = $stopped
			? __( 'As you asked, the page stopped waiting. It is still unpublished and nothing was lost: you can press «Publish when translated» again.', 'translate-rocket' )
			: __( 'The page is still unpublished and keeps waiting. Open it to see what is missing, publish it anyway or stop waiting:', 'translate-rocket' );
		$text = self::line( $post_id ) . ".\n\n" . implode( "\n", $rows ) . "\n\n" . $why['text'] . "\n\n" . $end . "\n" . admin_url( 'post.php?post=' . $post_id . '&action=edit' ) . "\n";
		wp_set_current_user( $before );
		if ( $switched ) {
			restore_previous_locale();
		}
		return array( sprintf( $subject, $site, $title ), $text );
	}
}
