<?php
/**
 * «Publish when translated»: the button, wherever a page can be published from.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Publish\Door;
use TranslateRocket\Publish\Reader;
use TranslateRocket\Publish\Ready;
use TranslateRocket\Publish\Wait;
use TranslateRocket\Publish\Words;
use TranslateRocket\Publish\Worker;

defined( 'ABSPATH' ) || exit;

/**
 * The same panel (assets/js/publish-wait.js) in the block editor, in the classic one and over the lists. Everything it
 * shows comes from state(), so the numbers are the same everywhere. WordPress' own Publish is not touched.
 */
class PublishWait {

	const NONCE = 'trrocket_publish_wait';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'classic_box' ) );
		add_filter( 'redirect_post_location', array( $this, 'classic_press' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( $this, 'keep_published' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 20, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 20, 2 );
		add_filter( 'display_post_states', array( $this, 'post_state' ), 10, 2 );
		add_action( 'admin_action_trrocket_wait', array( $this, 'link' ) );
		add_action( 'wp_ajax_trrocket_publish_wait', array( $this, 'ajax' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row' ), 10, 2 );
	}

	/**
	 * Is there anything to show for this post?
	 *
	 * @param mixed $post Post.
	 */
	private static function shown( $post ): bool {
		return $post instanceof \WP_Post && Wait::available() && Wait::supports( $post ) && current_user_can( 'edit_post', $post->ID )
			&& ( Wait::allowed( get_current_user_id() ) || Wait::record( $post->ID ) ); // a page already waiting can still be stopped
	}

	/**
	 * Script and style on the editors and on the lists of posts.
	 *
	 * @param string $hook Admin page.
	 */
	public function assets( $hook ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true ) || ! $screen || ! Wait::available() ) {
			return;
		}
		$type = get_post_type_object( (string) $screen->post_type );
		if ( ! $type || ! $type->public || ( 'edit.php' !== $hook && ! self::shown( get_post() ) ) ) {
			return;
		}
		$this->enqueue();
	}

	/**
	 * The panel.
	 */
	private function enqueue(): void {
		if ( wp_script_is( 'trrocket-publish-wait', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'trrocket-publish-wait', TRROCKET_URL . 'assets/css/publish-wait.css', array( 'dashicons' ), Plugin::asset_ver( 'assets/css/publish-wait.css' ) );
		wp_enqueue_script( 'trrocket-publish-wait', TRROCKET_URL . 'assets/js/publish-wait.js', array(), Plugin::asset_ver( 'assets/js/publish-wait.js' ), true );
		$router  = Plugin::instance()->router();
		$offline = $router->offline_languages();
		$langs   = array();
		foreach ( $router->secondary_languages() as $code ) {
			$langs[] = array(
				'code'   => $code,
				'label'  => Languages::label( $code ),
				'online' => ! in_array( $code, $offline, true ),
			);
		}
		$hours = array();
		foreach ( Wait::HOURS as $h ) {
			$hours[] = array(
				$h,
				$h < 48
					/* translators: %d: number of hours. */
					? sprintf( _n( '%d hour', '%d hours', $h, 'translate-rocket' ), $h )
					/* translators: %d: number of days. */
					: sprintf( _n( '%d day', '%d days', (int) ( $h / 24 ), 'translate-rocket' ), $h / 24 ),
			);
		}
		wp_localize_script(
			'trrocket-publish-wait',
			'trrocketWait',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( self::NONCE ),
				'langs'  => $langs,
				'hours'  => $hours,
				'styles' => array_map( null, array_keys( CountdownPage::styles() ), array_values( CountdownPage::styles() ) ),
				'engine' => Words::engine(),
				'guide'  => Words::GUIDE,
				'report' => current_user_can( 'manage_options' ) ? Guides::report_url( 'publish' ) : '',
				'i18n'   => array(
					'button'     => __( 'Publish when translated', 'translate-rocket' ),
					'what'       => __( 'The page stays unpublished until every language is ready, then it goes online by itself.', 'translate-rocket' ),
					'info'       => __( 'TranslateRocket reads the page as a visitor will see it, translates it in the background and publishes it only when every language is complete. Until then nobody can open it, in any language. Sentences marked «keep as they are» and images without a translated version never hold it back. If something stops the work you are told why and what to do; the page is never published half translated unless you press «Publish now anyway».', 'translate-rocket' ),
					'moreInfo'   => __( 'More info', 'translate-rocket' ),
					'guide'      => __( 'Guide', 'translate-rocket' ),
					'report'     => __( 'Report a problem', 'translate-rocket' ),
					'options'    => __( 'Options', 'translate-rocket' ),
					'which'      => __( 'Languages to wait for', 'translate-rocket' ),
					'offline'    => __( 'not online yet', 'translate-rocket' ),
					'notBefore'  => __( 'Not before (optional)', 'translate-rocket' ),
					/* translators: %s: time zone, e.g. Europe/Rome. */
					'zone'       => sprintf( __( 'Time of the site: %s', 'translate-rocket' ), wp_timezone_string() ),
					'door'       => __( 'Until then, show the title and a countdown', 'translate-rocket' ),
					'doorHelp'   => __( 'The countdown starts when every translation is ready. At the hour the page opens in all the languages together; until then nobody can read it.', 'translate-rocket' ),
					'doorText'   => __( 'Sentence above the countdown (optional)', 'translate-rocket' ),
					'doorHint'   => __( 'The sale starts in', 'translate-rocket' ),
					'doorStyle'  => __( 'Style of the countdown', 'translate-rocket' ),
					'doorDate'   => __( 'Choose the day and the time under «Not before»: the countdown needs them.', 'translate-rocket' ),
					'doorSee'    => __( 'See what visitors see now', 'translate-rocket' ),
					'doorAddr'   => __( 'Address to share', 'translate-rocket' ),
					'review'     => __( 'Wait for my review', 'translate-rocket' ),
					'reviewHelp' => __( 'Machine translations must be approved, language by language, before the page goes online.', 'translate-rocket' ),
					'after'      => __( 'If it is still waiting after', 'translate-rocket' ),
					'then'       => __( 'What to do then', 'translate-rocket' ),
					'tell'       => __( 'Tell me, keep waiting', 'translate-rocket' ),
					'stop'       => __( 'Tell me, stop waiting', 'translate-rocket' ),
					'thenHelp'   => __( 'You get one e-mail, and a notice in WordPress. The page is never published only because time ran out.', 'translate-rocket' ),
					'oneLang'    => __( 'Choose at least one language.', 'translate-rocket' ),
					'saving'     => __( 'Saving the page…', 'translate-rocket' ),
					'notSaved'   => __( 'The page could not be saved, so nothing was started. Save it first, then try again.', 'translate-rocket' ),
					'working'    => __( 'One moment…', 'translate-rocket' ),
					'error'      => __( 'The site did not answer. Try again; if it goes on, reload the page.', 'translate-rocket' ),
					'anyway'     => __( 'Publish now anyway', 'translate-rocket' ),
					'anywayAsk'  => __( 'Publish now? Visitors will see the original text where a translation is missing.', 'translate-rocket' ),
					'yes'        => __( 'Yes, publish', 'translate-rocket' ),
					'no'         => __( 'No, keep waiting', 'translate-rocket' ),
					'cancel'     => __( 'Cancel', 'translate-rocket' ),
					'cancelHelp' => __( '«Cancel» stops waiting: the page stays unpublished and the translations made so far are kept.', 'translate-rocket' ),
					'keep'       => __( 'Keep waiting', 'translate-rocket' ),
					'readyOne'   => __( 'Ready', 'translate-rocket' ),
					'read'       => __( 'Read the translations', 'translate-rocket' ),
					'correct'    => __( 'Correct them', 'translate-rocket' ),
					'approve'    => __( 'Approve', 'translate-rocket' ),
					'missing'    => __( 'Still missing', 'translate-rocket' ),
					'view'       => __( 'View the page', 'translate-rocket' ),
					'close'      => __( 'Close', 'translate-rocket' ),
					/* translators: 1: languages ready, 2: languages needed. Very short: it stands on a button. */
					'short'      => __( 'Waiting: %1$s of %2$s', 'translate-rocket' ),
				),
			)
		);
	}

	/**
	 * Block editor: a button next to «Publish», a panel in the page settings, one in the checks before publishing.
	 */
	public function block_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || 'post' !== $screen->base || ! self::shown( $post ) ) {
			return;
		}
		$this->enqueue();
		wp_enqueue_script(
			'trrocket-publish-wait-editor',
			TRROCKET_URL . 'assets/js/publish-wait-editor.js',
			array( 'trrocket-publish-wait', 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-data' ),
			Plugin::asset_ver( 'assets/js/publish-wait-editor.js' ),
			true
		);
		wp_localize_script( 'trrocket-publish-wait-editor', 'trrocketWaitPost', array( 'state' => self::state( $post->ID ) ) );
	}

	/**
	 * Classic editor: the panel in the Publish box. The button is a real submit of the page's own form, so the text is
	 * saved first and it works without JavaScript too.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function classic_box( $post ): void {
		if ( ! self::shown( $post ) ) {
			return;
		}
		$state = self::state( $post->ID );
		echo '<div class="misc-pub-section trr-pw-classic">';
		wp_nonce_field( self::NONCE, 'trr_pw_nonce', false );
		if ( $state['waiting'] ) {
			echo '<input type="hidden" name="trr_pw_was" value="1">';
		}
		$said = isset( $_GET['trr_pw_no'] ) ? sanitize_key( wp_unslash( $_GET['trr_pw_no'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only chooses a sentence
		if ( '' !== $said && ! $state['waiting'] && ! $state['no'] ) {
			echo '<p class="trr-pw-alert" role="alert">' . esc_html( Words::refused( $said ) ) . '</p>';
		}
		echo '<div class="trr-pw" data-post="' . (int) $post->ID . '" data-form="1" data-state="' . esc_attr( (string) wp_json_encode( $state ) ) . '"></div>';
		echo '<noscript><p>' . esc_html( $state['waiting'] ? $state['line'] . '. ' . $state['why']['text'] : ( $state['no'] ? $state['no'] : Words::engine() ) ) . '</p>';
		if ( $state['waiting'] && $state['can'] ) {
			echo '<p><a class="button" href="' . esc_url( self::href( $post->ID, 'anyway' ) ) . '">' . esc_html__( 'Publish now anyway', 'translate-rocket' ) . '</a> <a class="button" href="' . esc_url( self::href( $post->ID, 'cancel' ) ) . '">' . esc_html__( 'Cancel', 'translate-rocket' ) . '</a></p>';
		} elseif ( ! $state['waiting'] && ! $state['no'] ) {
			echo '<p><button type="submit" class="button" name="trr_pw_press" value="1">' . esc_html__( 'Publish when translated', 'translate-rocket' ) . '</button></p>';
		}
		echo '</noscript></div>';
	}

	/**
	 * Classic editor: the page has just been saved; if our button did it, start waiting. Here, and not in save_post, so
	 * that every other plugin has written its part of the page.
	 *
	 * @param string $location Where WordPress goes next.
	 * @param int    $post_id  Post.
	 */
	public function classic_press( $location, $post_id ) {
		if ( empty( $_POST['trr_pw_press'] ) || ! isset( $_POST['trr_pw_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['trr_pw_nonce'] ) ), self::NONCE ) ) {
			return $location;
		}
		$no = Wait::press( (int) $post_id, get_current_user_id(), self::given() );
		return '' === $no ? remove_query_arg( 'trr_pw_no', $location ) : add_query_arg( 'trr_pw_no', $no, $location );
	}

	/**
	 * A classic editor left open while the page went online by itself still says «draft»: its «Save Draft» must not
	 * take the page offline.
	 *
	 * @param array<string,mixed> $data Post about to be saved.
	 * @param array<string,mixed> $raw  As received.
	 */
	public function keep_published( $data, $raw ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WordPress has checked its own; this only keeps what is already there
		$id = isset( $_POST['post_ID'] ) ? (int) $_POST['post_ID'] : 0;
		if ( empty( $_POST['trr_pw_was'] ) || ! $id || (int) ( $raw['ID'] ?? 0 ) !== $id || ! in_array( $data['post_status'], array( 'draft', 'pending' ), true ) ) {
			return $data;
		}
		// phpcs:enable
		$old = get_post( $id );
		if ( $old && 'publish' === $old->post_status ) {
			foreach ( array( 'post_status', 'post_date', 'post_date_gmt', 'post_name' ) as $k ) {
				$data[ $k ] = wp_slash( $old->$k );
			}
		}
		return $data;
	}

	/**
	 * The options sent by the panel (both callers have checked the nonce).
	 *
	 * @return array<string,mixed>
	 */
	private static function given(): array {
		$raw  = isset( $_POST['trr_pw'] ) && is_array( $_POST['trr_pw'] ) ? map_deep( wp_unslash( $_POST['trr_pw'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security -- sanitized by map_deep
		$when = is_string( $raw['not_before'] ?? '' ) ? (string) ( $raw['not_before'] ?? '' ) : '';
		$date = '' === $when ? false : date_create( $when, wp_timezone() );
		return array(
			'langs'      => array_filter( (array) ( $raw['langs'] ?? array() ), 'is_string' ),
			'not_before' => $date ? $date->getTimestamp() : 0,
			'review'     => ! empty( $raw['review'] ),
			'hours'      => (int) ( $raw['hours'] ?? 24 ),
			'then'       => 'stop' === ( $raw['then'] ?? '' ) ? 'stop' : 'tell',
			'door'       => ! empty( $raw['door'] ),
			'door_text'  => is_string( $raw['door_text'] ?? '' ) ? (string) ( $raw['door_text'] ?? '' ) : '',
			'door_style' => is_string( $raw['door_style'] ?? '' ) ? (string) ( $raw['door_style'] ?? '' ) : '',
		);
	}

	/**
	 * Lists: the quick action.
	 *
	 * @param array<string,string> $actions Actions.
	 * @param \WP_Post             $post    Post.
	 */
	public function row_actions( $actions, $post ) {
		if ( ! is_array( $actions ) || ! self::shown( $post ) || ! Wait::may( get_current_user_id(), $post->ID ) ) {
			return $actions;
		}
		$title = wp_strip_all_tags( get_the_title( $post ) );
		$link  = static function ( string $do, string $text ) use ( $post, $title ): string {
			return '<a href="' . esc_url( self::href( $post->ID, $do ) ) . '" class="trr-pw-open" data-post="' . (int) $post->ID . '" data-title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $text . ': ' . $title ) . '">' . esc_html( $text ) . '</a>';
		};
		if ( Wait::record( $post->ID ) ) {
			$actions['trr_pw_anyway'] = $link( 'anyway', __( 'Publish now anyway', 'translate-rocket' ) );
			$actions['trr_pw_cancel'] = $link( 'cancel', __( 'Stop waiting', 'translate-rocket' ) );
		} elseif ( in_array( $post->post_status, array( 'draft', 'pending', 'future' ), true ) ) {
			$actions['trr_pw'] = $link( 'press', __( 'Publish when translated', 'translate-rocket' ) );
		}
		return $actions;
	}

	/**
	 * Lists: the state, next to the title.
	 *
	 * @param array<string,string> $states States.
	 * @param mixed                $post   Post.
	 */
	public function post_state( $states, $post ) {
		if ( is_array( $states ) && $post instanceof \WP_Post && Wait::record( $post->ID ) ) {
			$states['trr_pw'] = esc_html( Words::line( $post->ID ) ) . ( 'act' === Words::why( $post->ID )['level'] ? ' <span class="trr-pw-look">' . esc_html__( 'Needs you', 'translate-rocket' ) . '</span>' : '' );
		}
		return $states;
	}

	/**
	 * Address of an action, for the lists and for who has no JavaScript.
	 *
	 * @param int    $post_id Post.
	 * @param string $do      press | anyway | cancel | seen.
	 */
	private static function href( int $post_id, string $do ): string {
		return wp_nonce_url( admin_url( 'admin.php?action=trrocket_wait&do=' . $do . '&post=' . $post_id ), self::NONCE . $do . $post_id );
	}

	/**
	 * One of those addresses was opened.
	 */
	public function link(): void {
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		check_admin_referer( self::NONCE . $do . $id );
		$no = self::act( $do, $id );
		if ( '' !== $no ) {
			wp_die( esc_html( Words::refused( $no ) ), '', array( 'response' => 200, 'back_link' => true ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=' . get_post_type( $id ) ) );
		exit;
	}

	/**
	 * Do what was asked.
	 *
	 * @param string              $do   press | keep | anyway | cancel | seen.
	 * @param int                 $id   Post.
	 * @param array<string,mixed> $with Options (press).
	 * @return string '' or the reason why not.
	 */
	private static function act( string $do, int $id, array $with = array() ): string {
		if ( ! Wait::may( get_current_user_id(), $id ) ) {
			return 'rights';
		}
		if ( 'press' === $do ) {
			return Wait::press( $id, get_current_user_id(), $with );
		}
		if ( 'keep' === $do ) {
			$r = Wait::record( $id );
			return $r ? Wait::press( $id, get_current_user_id(), $r ) : '';
		}
		if ( 'cancel' === $do ) {
			Wait::cancel( $id );
		} elseif ( 'anyway' === $do ) {
			Wait::publish( $id, 'anyway' );
		} elseif ( 'seen' === $do ) {
			delete_post_meta( $id, Wait::DONE );
		}
		return '';
	}

	/**
	 * The panel asks.
	 */
	public function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id   = isset( $_POST['post'] ) ? (int) $_POST['post'] : 0;
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$lang = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		if ( ! self::shown( get_post( $id ) ) ) {
			wp_send_json_error( array( 'message' => Words::refused( Wait::allowed( get_current_user_id() ) ? 'rights' : 'admins' ) ) );
		}
		if ( 'pairs' === $do ) {
			$out = array();
			foreach ( Ready::pairs( $id, $lang ) as $r ) {
				$out[] = array( wp_strip_all_tags( (string) $r->original ), wp_strip_all_tags( (string) $r->translation ) );
			}
			wp_send_json_success( array( 'pairs' => $out, 'sig' => Ready::signature( $id, $lang ) ) );
		}
		$no  = '';
		$can = Wait::may( get_current_user_id(), $id );
		$on  = (bool) Wait::record( $id );
		if ( in_array( $do, array( 'press', 'keep', 'anyway', 'cancel' ), true ) ) {
			$no = self::act( $do, $id, 'press' === $do ? self::given() : array() );
		} elseif ( ! $on || ! $can ) {
			$no = 'approve' === $do && ! $can ? 'rights' : '';
		} elseif ( 'approve' === $do ) {
			// What is approved is what was read: the signature comes from the list the person had in front.
			$sig = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
			if ( '' === $sig || Ready::signature( $id, $lang ) !== $sig ) {
				wp_send_json_error( array( 'message' => __( 'The translations changed while you were reading them: look at them once more, then approve.', 'translate-rocket' ), 'state' => self::state( $id ) ) );
			}
			$ok          = array_filter( (array) get_post_meta( $id, Wait::APPROVED, true ) );
			$ok[ $lang ] = $sig;
			update_post_meta( $id, Wait::APPROVED, $ok );
			Worker::schedule( time() );
		} elseif ( 'address' === $do ) {
			// The server cannot call itself (a firewall, a name that does not resolve from inside): this browser does it.
			// The answer is one line, and the page is drawn for a visitor whoever asks.
			wp_send_json_success( array( 'url' => Reader::url( get_post( $id ) ) ) );
		} elseif ( 'step' === $do || ( 'work' === $do && Worker::due( $id ) ) ) {
			Worker::step( $id, microtime( true ) + 15 ); // while somebody looks, the work goes on from here too (WP-Cron may be off)
		}
		if ( '' !== $no ) {
			wp_send_json_error( array( 'message' => Words::refused( $no ), 'state' => self::state( $id ) ) );
		}
		wp_send_json_success( self::state( $id ) );
	}

	/**
	 * All the panel needs to know about a post.
	 *
	 * @param int $id Post.
	 * @return array<string,mixed>
	 */
	public static function state( int $id ): array {
		// The background work may have published the page during this very request: read again, and the wait first. The
		// other way round, a page just gone online would look like a draft nobody is waiting for.
		wp_cache_delete( $id, 'post_meta' );
		$record = Wait::record( $id );
		if ( ! $record ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
		$post = get_post( $id );
		$can  = Wait::may( get_current_user_id(), $id );
		$out  = array(
			'post'    => $id,
			'status'  => $post->post_status,
			'waiting' => (bool) $record,
			'can'     => $can,
			'no'      => '', // why there is no button
			'done'    => '',
			'line'    => '',
			'why'     => array( 'text' => '', 'level' => 'ok', 'links' => array() ),
			'langs'   => array(),
			'ready'   => 0,
			'count'   => 0,
			'view'    => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
		);
		if ( ! $record ) {
			if ( in_array( $post->post_status, array( 'publish', 'private', 'trash' ), true ) ) {
				$out['no'] = Words::refused( $post->post_status );
			} elseif ( ! $can ) {
				$out['no'] = Words::refused( 'rights' );
			}
			$done = get_post_meta( $id, Wait::DONE, true );
			$how  = is_array( $done ) ? (string) $done['how'] : '';
			if ( 'publish' === $post->post_status && in_array( $how, array( 'complete', 'anyway' ), true ) ) {
				/* translators: 1: date and time, 2: languages ready, 3: languages needed. */
				$out['done'] = sprintf( __( 'Published on %1$s, with %2$d of %3$d languages ready.', 'translate-rocket' ), Words::when( (int) $done['at'] ), $done['ready'], $done['count'] );
			} elseif ( 'publish' !== $post->post_status && 'stopped' === $how ) {
				$out['done'] = __( 'This page stopped waiting: its time ran out before the translations were ready. It is still unpublished.', 'translate-rocket' );
			}
			return $out;
		}
		$ready = Wait::ready( $id );
		$run   = Worker::run( $id );
		$user  = get_userdata( (int) $record['user'] );
		$late  = (int) $record['since'] + $record['hours'] * HOUR_IN_SECONDS < time();

		if ( Door::up( $id ) ) {
			$out['door'] = array( Door::look_url( $id ), Door::address( $id ) );
		}
		$out['line']   = Words::line( $id );
		$out['why']    = Words::why( $id );
		$out['reason'] = (string) $run['why'];
		$out['ready']  = $ready['ready'];
		$out['count']  = $ready['count'];
		$out['resume'] = '' !== Worker::hold( $record, $post );
		/* translators: 1: person's name, 2: date and time. */
		$out['asked'] = sprintf( __( 'Asked by %1$s on %2$s.', 'translate-rocket' ), $user ? $user->display_name : '—', Words::when( (int) $record['since'] ) );
		if ( $record['not_before'] > time() ) {
			/* translators: %s: date and time. */
			$out['asked'] .= ' ' . sprintf( __( 'Not before %s.', 'translate-rocket' ), Words::when( (int) $record['not_before'] ) );
		}
		foreach ( $ready['langs'] as $lang => $l ) {
			$row = array(
				'code'    => $lang,
				'label'   => Languages::label( $lang ),
				'ready'   => $l['ready'],
				'review'  => $l['review'] > 0 && $l['done'] >= $l['total'],
				'pct'     => $l['ready'] ? 100 : ( $l['total'] ? (int) floor( 100 * $l['done'] / $l['total'] ) : 0 ),
				'text'    => '' !== $l['skip']
					? __( 'This page is not translated into this language', 'translate-rocket' )
					/* translators: 1: sentences translated, 2: sentences of the page. */
					: ( $l['total'] ? sprintf( __( '%1$d of %2$d sentences', 'translate-rocket' ), $l['done'], $l['total'] ) : __( 'Not read yet', 'translate-rocket' ) ),
				'missing' => array(),
				'url'     => $l['total'] && current_user_can( 'manage_options' ) ? Words::sentences( $id, $lang ) : '',
			);
			if ( ! $l['ready'] && $l['done'] < $l['total'] && ( $late || in_array( $run['langs'][ $lang ] ?? '', array( 'stuck', 'none', 'quota', 'engine' ), true ) ) ) {
				foreach ( Ready::pairs( $id, $lang ) as $r ) {
					if ( '' === (string) $r->translation || 0 === (int) $r->status ) {
						$row['missing'][] = wp_html_excerpt( (string) $r->original, 140, '…' );
						if ( count( $row['missing'] ) >= 5 ) {
							break;
						}
					}
				}
			}
			$out['langs'][] = $row;
		}
		return $out;
	}

	/**
	 * What needs a person: a wait past its time, one that was stopped, one paused by a deactivation.
	 */
	public function notice(): void {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		global $wpdb;
		$ids  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s OR ( meta_key = %s AND meta_value LIKE %s ) ORDER BY post_id DESC LIMIT 50", Wait::ON, Wait::DONE, '%"stopped"%' ) ); // phpcs:ignore WordPress.DB
		$rows = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( ! get_post( $id ) || ! Wait::may( get_current_user_id(), $id ) ) {
				continue;
			}
			$r     = Wait::record( $id );
			$title = '<strong>«' . esc_html( wp_strip_all_tags( get_the_title( $id ) ) ) . '»</strong> ';
			$open  = ' <a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html__( 'Open the page', 'translate-rocket' ) . '</a>';
			if ( $r ) {
				// Past its time even if nobody could be told: with WP-Cron asleep no e-mail leaves.
				$run  = Worker::run( $id );
				$late = 'date' !== $run['why'] && ( ! Door::up( $id ) || time() > (int) $r['not_before'] ) && time() > (int) $r['since'] + $r['hours'] * HOUR_IN_SECONDS;
				if ( $r['paused'] || $run['told'] || $late ) {
					$rows[] = $title . esc_html( Words::line( $id ) ) . '. ' . esc_html( Words::why( $id )['text'] ) . $open;
				}
			} elseif ( '' === (string) get_post_meta( $id, Wait::ON, true ) ) {
				$rows[] = $title . esc_html__( 'stopped waiting: its time ran out before the translations were ready. It is still unpublished.', 'translate-rocket' ) . $open . ' · <a href="' . esc_url( self::href( $id, 'seen' ) ) . '">' . esc_html__( 'Dismiss', 'translate-rocket' ) . '</a>';
			}
			if ( count( $rows ) >= 5 ) {
				break;
			}
		}
		if ( $rows ) {
			echo '<div class="notice notice-warning" data-trrocket="publish-wait"><p><strong>TranslateRocket</strong> — ' . esc_html__( 'Pages waiting for their translations:', 'translate-rocket' ) . '</p><p>' . implode( '</p><p>', $rows ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
		}
	}

	/**
	 * Plugins screen: what happens to the waiting pages if the plugin is switched off.
	 *
	 * @param string[] $meta Row meta.
	 * @param string   $file Plugin.
	 */
	public function plugin_row( $meta, $file ) {
		if ( is_array( $meta ) && plugin_basename( TRROCKET_PATH . 'translate-rocket.php' ) === $file ) {
			$n = count( Wait::all() );
			if ( $n ) {
				/* translators: %d: number of pages. */
				$meta[] = esc_html( sprintf( _n( '%d page is waiting for its translations: if you deactivate the plugin, it simply stays unpublished', '%d pages are waiting for their translations: if you deactivate the plugin, they simply stay unpublished', $n, 'translate-rocket' ), $n ) );
			}
		}
		return $meta;
	}
}
