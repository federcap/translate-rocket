<?php
/**
 * «Publish when translated»: the pages that wait, and their publication.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Publish;

use TranslateRocket\Coexistence;
use TranslateRocket\Copies;
use TranslateRocket\Database;
use TranslateRocket\Frontend\Countdown;
use TranslateRocket\Plugin;
use TranslateRocket\Rescan;
use TranslateRocket\Settings;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: whoever writes a page, in English say, has a button of its own that does not publish it until
 * every translation is ready).
 *
 * A waiting post keeps the status it had (draft or pending): nothing in WordPress can show it, and if the plugin is
 * switched off it simply stays unpublished. What was asked is in the post's own meta; the background work is in Worker.
 * The publication is WordPress' own wp_publish_post(), as for a scheduled post, called once.
 */
class Wait {

	const RECORD   = '_trrocket_wait';          // what was asked, by whom
	const ON       = '_trrocket_wait_on';       // «waiting» | «publishing»: the one value two requests compete for
	const RUN      = '_trrocket_wait_run';      // how the background work is going (written by Worker only)
	const READ     = '_trrocket_wait_read';     // the last reading (written by Reader only)
	const KEY      = '_trrocket_wait_key';      // one-use key of a reading
	const APPROVED = '_trrocket_wait_approved'; // «wait for my review»: language => signature approved
	const DONE     = '_trrocket_wait_done';     // how it ended
	const EVENT    = 'trrocket_publish_wait';

	const HOURS = array( 1, 6, 12, 24, 48, 72, 168 );

	/** @var array<int,int> Posts edited in this request => user who did it. */
	private static $edited = array();

	/**
	 * Hooks. Outside the admin branch: the block editor saves over REST, the work runs in WP-Cron.
	 */
	public function register(): void {
		Reader::boot();
		Door::register();
		add_action( self::EVENT, array( Worker::class, 'cron' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 1, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'forget' ) );
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 99 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
	}

	/**
	 * Whether the feature can work on this site now.
	 */
	public static function available(): bool {
		return version_compare( get_bloginfo( 'version' ), '5.7', '>=' ) // the get_post_status filter
			&& ! Coexistence::on() // another plugin serves the languages
			&& array() !== Plugin::instance()->router()->secondary_languages();
	}

	/**
	 * Whether this kind of post can wait: public, with pages of its own, not one of our copies.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function supports( \WP_Post $post ): bool {
		$type = get_post_type_object( $post->post_type );
		return $type && is_post_type_viewable( $type ) && ! empty( $type->public ) && 'attachment' !== $post->post_type && ! Copies::is_copy( (int) $post->ID );
	}

	/**
	 * Can this person publish this post? Asked at the press and again at the moment of publishing.
	 *
	 * @param int $user_id User.
	 * @param int $post_id Post.
	 */
	public static function may( int $user_id, int $post_id ): bool {
		$post = get_post( $post_id );
		$type = $post ? get_post_type_object( $post->post_type ) : null;
		return $user_id > 0 && $type && user_can( $user_id, 'edit_post', $post_id ) && user_can( $user_id, $type->cap->publish_posts );
	}

	/**
	 * May this person use the button? It spends the owner's translation engine, so the owner can keep it for administrators.
	 *
	 * @param int $user_id User.
	 */
	public static function allowed( int $user_id ): bool {
		return empty( Settings::get()['publish_wait_admins'] ) || user_can( $user_id, 'manage_options' );
	}

	/**
	 * What was asked for a post, or null when it is not waiting.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed>|null
	 */
	public static function record( int $post_id ): ?array {
		$r = get_post_meta( $post_id, self::RECORD, true );
		// The post id is in the record: a copy made by a «duplicate post» plugin carries the meta along, and must not
		// start waiting — and be published — by itself.
		if ( ! is_array( $r ) || $post_id !== (int) ( $r['post'] ?? 0 ) || '' === (string) get_post_meta( $post_id, self::ON, true ) ) {
			return null;
		}
		$r += array( 'user' => 0, 'since' => 0, 'langs' => array(), 'not_before' => 0, 'review' => false, 'hours' => 24, 'then' => 'tell', 'door' => false, 'door_text' => '', 'door_style' => 'boxes', 'sig' => '', 'paused' => 0 );
		// A date chosen in the editor, before the press or while waiting, counts as «not before».
		$post            = get_post( $post_id );
		$r['not_before'] = max( (int) $r['not_before'], $post ? self::future( $post ) : 0 );
		return $r;
	}

	/**
	 * Every waiting post.
	 *
	 * @return int[]
	 */
	public static function all(): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id", self::ON ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The languages that must be complete: the ones chosen, or every language that is online.
	 *
	 * @param array<string,mixed> $record Record.
	 * @return string[]
	 */
	public static function langs( array $record ): array {
		$router = Plugin::instance()->router();
		$have   = $router->secondary_languages();
		return $record['langs'] ? array_values( array_intersect( $have, (array) $record['langs'] ) ) : array_values( array_diff( $have, $router->offline_languages() ) );
	}

	/**
	 * How complete a waiting post is: the one number every screen shows.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed>
	 */
	public static function ready( int $post_id ): array {
		$r = self::record( $post_id );
		return Ready::of( $post_id, $r ? self::langs( $r ) : array(), $r && $r['review'] );
	}

	/**
	 * «Publish when translated» was pressed.
	 *
	 * @param int                 $post_id Post.
	 * @param int                 $user_id Who.
	 * @param array<string,mixed> $o       langs, not_before (timestamp), review, hours, then, door, door_text, door_style.
	 * @return string '' when it is waiting, otherwise the reason it is not (see Words::refused).
	 */
	public static function press( int $post_id, int $user_id, array $o = array() ): string {
		$post = get_post( $post_id );
		if ( ! $post || ! self::may( $user_id, $post_id ) ) {
			return 'rights';
		}
		if ( ! self::allowed( $user_id ) ) {
			return 'admins';
		}
		if ( ! self::available() || ! self::supports( $post ) ) {
			return 'unsupported';
		}
		if ( ! in_array( $post->post_status, array( 'draft', 'pending', 'future' ), true ) ) {
			return in_array( $post->post_status, array( 'publish', 'private', 'auto-draft', 'trash' ), true ) ? $post->post_status : 'unsupported';
		}
		$record = self::options( $o ) + array(
			'post'   => $post_id,
			'user'   => $user_id,
			'since'  => time(),
			'paused' => 0,
			'sig'    => self::snapshot( $post )['sig'],
		);
		if ( ! self::langs( $record ) ) {
			return 'no_langs';
		}
		$record['not_before'] = max( $record['not_before'], self::future( $post ) );
		$old                  = self::record( $post_id );
		if ( $record['door'] && $record['not_before'] <= time() ) {
			if ( ! $old ) {
				return 'door_date';
			}
			$record['door'] = false; // «Keep waiting» after its hour: there is nothing left to count
		}
		if ( ! $record['door'] ) {
			Door::remove( $post_id );
		}
		// WordPress' own appointment is called off: it would publish at that time with or without the translations.
		if ( 'future' === $post->post_status ) {
			self::unschedule( $post );
		}
		if ( $old && ! $old['paused'] ) {
			$record['since'] = (int) $old['since']; // pressed again, or by a second editor: the same wait, with the new choices
		} else {
			delete_post_meta( $post_id, self::READ );
			delete_post_meta( $post_id, self::APPROVED );
		}
		delete_post_meta( $post_id, self::RUN );
		delete_post_meta( $post_id, self::DONE );
		update_post_meta( $post_id, self::RECORD, $record );
		if ( ! $old ) {
			add_post_meta( $post_id, self::ON, 'waiting', true );
		}
		Worker::schedule( time() );
		if ( function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}
		return '';
	}

	/**
	 * The choices, cleaned.
	 *
	 * @param array<string,mixed> $o Raw.
	 * @return array{langs:string[],not_before:int,review:bool,hours:int,then:string,door:bool,door_text:string,door_style:string}
	 */
	public static function options( array $o ): array {
		$router = Plugin::instance()->router();
		$have   = $router->secondary_languages();
		$langs  = array_values( array_intersect( $have, array_map( 'strval', (array) ( $o['langs'] ?? array() ) ) ) );
		$online = array_values( array_diff( $have, $router->offline_languages() ) );
		$hours  = (int) ( $o['hours'] ?? 24 );
		return array(
			// Exactly the online ones is the default: kept as «the online ones», so a language put online meanwhile counts.
			'langs'      => $langs === $online ? array() : $langs,
			'not_before' => max( 0, (int) ( $o['not_before'] ?? 0 ) ),
			'review'     => ! empty( $o['review'] ),
			'hours'      => in_array( $hours, self::HOURS, true ) ? $hours : 24,
			'then'       => 'stop' === ( $o['then'] ?? '' ) ? 'stop' : 'tell',
			'door'       => ! empty( $o['door'] ),
			'door_text'  => mb_substr( sanitize_text_field( (string) ( $o['door_text'] ?? '' ) ), 0, 300 ),
			'door_style' => Countdown::clean( array( 'style' => $o['door_style'] ?? '' ) )['style'],
		);
	}

	/**
	 * A scheduled post goes back to draft, as wp_publish_post() changes a status: directly, so the content is never
	 * filtered through the rights of who pressed.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function unschedule( \WP_Post $post ): void {
		global $wpdb;
		wp_clear_scheduled_hook( 'publish_future_post', array( $post->ID ) );
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $post->ID );
		$post->post_status = 'draft';
		wp_transition_post_status( 'draft', 'future', $post );
	}

	/**
	 * Stop waiting: the post stays as it is, unpublished. The translations made are kept.
	 *
	 * @param int    $post_id Post.
	 * @param string $how     cancelled | stopped (its time ran out).
	 */
	public static function cancel( int $post_id, string $how = 'cancelled' ): bool {
		global $wpdb;
		if ( 1 > (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = 'cancelled' WHERE post_id = %d AND meta_key = %s AND meta_value = 'waiting'", $post_id, self::ON ) ) ) { // phpcs:ignore WordPress.DB -- one winner between a cancel and a publication
			return false;
		}
		self::forget( $post_id );
		update_post_meta( $post_id, self::DONE, array( 'how' => $how, 'at' => time() ) );
		return true;
	}

	/**
	 * Publish a waiting post, exactly once whoever asks: the background, two open tabs, a cancel in the same second.
	 *
	 * @param int    $post_id Post.
	 * @param string $how     complete | anyway.
	 * @return bool Published by this call.
	 */
	public static function publish( int $post_id, string $how ): bool {
		global $wpdb;
		// One taker only. A taker that died on the way (memory, a fatal error in another plugin) is replaced after ten minutes.
		$mine = 'publishing:' . time();
		if ( 1 > (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s AND ( meta_value = 'waiting' OR ( meta_value LIKE %s AND meta_value < %s ) )", $mine, $post_id, self::ON, 'publishing:%', 'publishing:' . ( time() - 600 ) ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		wp_cache_delete( $post_id, 'post_meta' );
		wp_cache_delete( $post_id, 'posts' );
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			self::forget( $post_id );
			return false;
		}
		self::$how[ $post_id ] = $how;
		// wp_publish_post() only turns the status. A draft has no address and no date yet: they are given here, by the
		// rules wp_insert_post() follows when somebody presses Publish.
		$slug = '' !== (string) $post->post_name ? $post->post_name : sanitize_title( $post->post_title, (string) $post_id );
		$set  = array( 'post_name' => wp_unique_post_slug( $slug, $post_id, 'publish', $post->post_type, (int) $post->post_parent ) );
		if ( self::undated( $post, (array) self::record( $post_id ) ) ) {
			$set['post_date']     = current_time( 'mysql' );
			$set['post_date_gmt'] = current_time( 'mysql', true );
		}
		$wpdb->update( $wpdb->posts, $set, array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $post_id );
		wp_publish_post( $post_id );
		if ( 'publish' !== get_post_status( $post_id ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = 'waiting' WHERE post_id = %d AND meta_key = %s AND meta_value = %s", $post_id, self::ON, $mine ) ); // phpcs:ignore WordPress.DB
			wp_cache_delete( $post_id, 'post_meta' );
			return false;
		}
		Rescan::forget( $post_id ); // just read: not one of the «pages changed since they were read»
		return true;
	}

	/**
	 * Is any of these sentences on a page that is still waiting?
	 *
	 * @param int[] $ids String ids.
	 */
	public static function owns( array $ids ): bool {
		global $wpdb;
		$ids  = array_filter( array_map( 'intval', $ids ) );
		$keys = $ids ? array_map( static function ( $id ) { return Strings::url_hash( Ready::key( $id ) ); }, self::all() ) : array();
		if ( ! $keys ) {
			return false;
		}
		$oc = Database::occurrences_table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$oc} WHERE string_id IN (" . implode( ',', $ids ) . ') AND url_hash IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') LIMIT 1', $keys ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The date of a post, if it is still to come (0 = no).
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function future( \WP_Post $post ): int {
		$date = '0000-00-00 00:00:00' === $post->post_date_gmt ? 0 : (int) strtotime( $post->post_date_gmt . ' UTC' );
		return $date > time() ? $date : 0;
	}

	/**
	 * Does the post take the date of its publication? Yes, unless somebody gave it a date in the past on purpose.
	 *
	 * @param \WP_Post            $post   Post.
	 * @param array<string,mixed> $record Record.
	 */
	public static function undated( \WP_Post $post, array $record ): bool {
		$date = '0000-00-00 00:00:00' === $post->post_date_gmt ? 0 : (int) strtotime( $post->post_date_gmt . ' UTC' );
		return ! $date || $date > time() || (int) ( $record['not_before'] ?? 0 ) >= $date;
	}

	/** @var array<int,string> How the posts published in this request got there. */
	private static $how = array();

	/**
	 * A status changed, whoever did it. Published (by us, by «Publish», by another plugin): the sentences move to the
	 * final address and the wait is over. Trashed, made private, scheduled: the wait is over too.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function on_status( $new, $old, $post ): void {
		if ( $new === $old || ! $post instanceof \WP_Post || '' === (string) get_post_meta( $post->ID, self::ON, true ) || in_array( $new, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
			return;
		}
		if ( 'publish' !== $new || ! self::record( $post->ID ) ) {
			self::forget( $post->ID );
			return;
		}
		$ready = self::ready( $post->ID );
		self::settle( $post );
		self::forget( $post->ID );
		update_post_meta(
			$post->ID,
			self::DONE,
			array(
				'how'   => self::$how[ $post->ID ] ?? 'by_hand',
				'at'    => time(),
				'ready' => $ready['ready'],
				'count' => $ready['count'],
			)
		);
	}

	/**
	 * The page has its address: its sentences are filed there. Translations hang on the sentences, not on the address,
	 * so nothing is translated again.
	 *
	 * @param \WP_Post $post Published post.
	 */
	private static function settle( \WP_Post $post ): void {
		global $wpdb;
		$path = Plugin::instance()->router()->canonical_path( $post->ID );
		$oc   = Database::occurrences_table();
		$from = Strings::url_hash( Ready::key( $post->ID ) );
		$to   = Strings::url_hash( $path );
		if ( '/' !== $path || (int) get_option( 'page_on_front' ) === $post->ID ) { // «/?p=5» (plain addresses): the path is every page's
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$oc} WHERE url_hash = %s", $to ) ); // phpcs:ignore WordPress.DB -- left by an older page at the same address
		}
		$wpdb->query( $wpdb->prepare( "UPDATE IGNORE {$oc} SET url = %s, url_hash = %s, title = %s WHERE url_hash = %s", mb_substr( $path, 0, 191 ), $to, mb_substr( wp_strip_all_tags( (string) $post->post_title ), 0, 191 ), $from ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * End of a wait: its notes go away.
	 *
	 * @param int $post_id Post.
	 */
	public static function forget( $post_id ): void {
		$post_id = (int) $post_id;
		Door::remove( $post_id );
		if ( ! metadata_exists( 'post', $post_id, self::RECORD ) && ! metadata_exists( 'post', $post_id, self::ON ) ) {
			return;
		}
		foreach ( array( self::RECORD, self::ON, self::RUN, self::READ, self::KEY, self::APPROVED ) as $k ) {
			delete_post_meta( $post_id, $k );
		}
		Strings::forget_page( Strings::url_hash( Ready::key( $post_id ) ) );
	}

	/**
	 * The address the page will have once published.
	 *
	 * @param int $post_id Post.
	 */
	public static function final_path( int $post_id ): string {
		if ( 'publish' === get_post_status( $post_id ) ) {
			return Plugin::instance()->router()->canonical_path( $post_id );
		}
		if ( ! function_exists( 'get_sample_permalink' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$s    = get_sample_permalink( $post_id );
		$path = (string) wp_parse_url( str_replace( array( '%postname%', '%pagename%' ), (string) ( $s[1] ?? '' ), (string) ( $s[0] ?? '' ) ), PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		return '/' . ltrim( '' !== $base && 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path, '/' );
	}

	/**
	 * Meta that carries a page's text (page builders, SEO titles), besides the post itself.
	 *
	 * @return string[]
	 */
	private static function text_meta(): array {
		/**
		 * Post meta that holds text of the page: a change there, too, makes a waiting page be read again.
		 *
		 * @param string[] $keys Meta keys.
		 */
		return (array) apply_filters(
			'trrocket_wait_text_meta',
			array( '_elementor_data', '_elementor_page_settings', '_bricks_page_content_2', '_breakdance_data', 'ct_builder_json', 'ct_builder_shortcodes', '_fl_builder_data', 'brizy', '_themify_builder_settings_json', 'panels_data', '_wp_page_template', '_thumbnail_id', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', 'rank_math_title', 'rank_math_description', '_seopress_titles_title', '_seopress_titles_desc' )
		);
	}

	/**
	 * What a post says now: «sig» changes with its text, «mod» with any save, «day» is the date it shows.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{sig:string,mod:string,day:string,door:string}
	 */
	public static function snapshot( \WP_Post $post ): array {
		global $wpdb;
		$keys = self::text_meta();
		$meta = $keys ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, MD5( meta_value ) AS v FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') ORDER BY meta_key, meta_id', array_merge( array( $post->ID ), $keys ) ), ARRAY_N ) : array(); // phpcs:ignore WordPress.DB
		return array(
			'sig'  => md5( (string) wp_json_encode( array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_password, (int) $post->post_parent, $meta ) ) ),
			'mod'  => (string) $post->post_modified_gmt,
			'day'  => substr( (string) $post->post_date, 0, 10 ),
			'door' => md5( Door::words( self::record( (int) $post->ID ) ) ), // the sentence of the countdown is read with the page
		);
	}

	/**
	 * A post was saved.
	 *
	 * @param int $post_id Post.
	 */
	public static function on_save( $post_id ): void {
		self::touched( (int) $post_id );
	}

	/**
	 * A meta of a post was written (builders write theirs after the post).
	 *
	 * @param int    $meta_id Meta id.
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 */
	public static function on_meta( $meta_id, $post_id, $key ): void {
		if ( 0 !== strpos( (string) $key, '_trrocket_' ) && in_array( $key, self::text_meta(), true ) ) {
			self::touched( (int) $post_id );
		}
	}

	/**
	 * A waiting post changed. When the request is over, the text it has now is signed as approved — if who changed it
	 * may publish. If they may not (a contributor's own post, waiting because an editor pressed), the signature stays
	 * the old one and Worker stops: nobody gets words online through somebody else's press.
	 *
	 * @param int $post_id Post.
	 */
	private static function touched( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || ! self::record( $post_id ) ) {
			return;
		}
		if ( ! self::$edited ) {
			add_action( 'shutdown', array( __CLASS__, 'sign' ), 5 );
		}
		self::$edited[ $post_id ] = get_current_user_id();
	}

	/**
	 * End of the request: see touched().
	 */
	public static function sign(): void {
		foreach ( self::$edited as $post_id => $user_id ) {
			$post   = get_post( $post_id );
			$record = $post ? self::record( $post_id ) : null;
			if ( $record && self::may( $user_id, $post_id ) ) {
				$record['sig'] = self::snapshot( $post )['sig'];
				update_post_meta( $post_id, self::RECORD, $record );
			}
			if ( $record ) {
				Worker::schedule( time() + 5 );
			}
		}
		self::$edited = array();
	}

	/**
	 * The plugin is being switched off: the waits are paused, not carried out by surprise the day it is switched on again.
	 *
	 * @param bool $network On every site of a network.
	 */
	public static function pause_all( bool $network = false ): void {
		$sites = $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
		foreach ( $sites as $site ) {
			if ( $site ) {
				switch_to_blog( (int) $site );
			}
			foreach ( self::all() as $id ) {
				$r = self::record( $id );
				if ( $r ) {
					$r['paused'] = time();
					update_post_meta( $id, self::RECORD, $r );
				}
			}
			wp_clear_scheduled_hook( self::EVENT );
			if ( $site ) {
				restore_current_blog();
			}
		}
	}
}
