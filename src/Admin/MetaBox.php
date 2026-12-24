<?php
/**
 * Interactive per-page translation panel in the post/page editor (AJAX).
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Settings;
use TranslateRocket\Languages;
use TranslateRocket\Strings;
use TranslateRocket\Slugs;
use TranslateRocket\Translator;
use TranslateRocket\Exclusions;
use TranslateRocket\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * A self-contained panel inside the editor: pick a language, copy-paste with
 * Google, or edit each string by hand — all saved instantly via AJAX, without
 * leaving the page or nesting a form inside the post form.
 */
class MetaBox {

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_trrocket_panel', array( $this, 'ajax' ) );
	}

	/**
	 * Register the meta box on public post types.
	 */
	public function add(): void {
		foreach ( array( 'post', 'page' ) as $type ) {
			add_meta_box(
				'trrocket-metabox',
				__( 'TranslateRocket', 'translate-rocket' ),
				array( $this, 'render' ),
				$type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Enqueue the panel script on the editor screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style(
			'trrocket-metabox',
			TRROCKET_URL . 'assets/css/metabox.css',
			array( 'dashicons' ),
			\TranslateRocket\Plugin::asset_ver( 'assets/css/metabox.css' )
		);
		wp_enqueue_script(
			'trrocket-metabox',
			TRROCKET_URL . 'assets/js/metabox.js',
			array(),
			\TranslateRocket\Plugin::asset_ver( 'assets/js/metabox.js' ),
			true
		);
		wp_enqueue_script(
			'trrocket-admin-info',
			TRROCKET_URL . 'assets/js/admin-info.js',
			array(),
			\TranslateRocket\Plugin::asset_ver( 'assets/js/admin-info.js' ),
			true
		);
		wp_localize_script(
			'trrocket-metabox',
			'TRRocketPanel',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'trrocket_panel' ),
				'source'  => (string) ( Settings::get()['source_language'] ?? 'en' ),
				'autoG'   => \TranslateRocket\GoogleFree::auto_enabled(),
				'i18n'    => array(
						'gt_tip'        => __( 'Translate this phrase with Google (free)', 'translate-rocket' ),
						'gt_open'       => __( 'Open this phrase in Google Translate ↗', 'translate-rocket' ),
					'loading'       => __( 'Loading…', 'translate-rocket' ),
					'error'         => __( 'Something went wrong.', 'translate-rocket' ),
					'done'          => __( 'translated', 'translate-rocket' ),
					'missing'       => __( 'to translate', 'translate-rocket' ),
					'ai'            => __( 'Translate with AI', 'translate-rocket' ),
						'gtall'         => __( 'Translate with Google', 'translate-rocket' ),
					'visual'        => __( 'Visual editor', 'translate-rocket' ),
					'reset'         => __( 'Delete translations', 'translate-rocket' ),
					'reset_confirm' => __( 'Delete all translations of this page for this language?', 'translate-rocket' ),
					'cp_title'      => __( 'Copy & paste with Google Translate:', 'translate-rocket' ),
					'open_g'        => __( 'Open Google Translate ↗', 'translate-rocket' ),
					'redo_all'      => __( 'Show all strings (re-translate)', 'translate-rocket' ),
					'import'        => __( 'Import pasted translations', 'translate-rocket' ),
					'original'      => __( 'Original', 'translate-rocket' ),
					'translation'   => __( 'Translation', 'translate-rocket' ),
					'save'          => __( 'Save changes', 'translate-rocket' ),
					'working'       => __( 'Working…', 'translate-rocket' ),
					'saved'         => __( 'Saved.', 'translate-rocket' ),
					'unsaved'       => __( 'Unsaved changes — click “Save changes”.', 'translate-rocket' ),
					'empty'         => __( 'Paste box is empty — nothing changed.', 'translate-rocket' ),
					'slug_label'     => __( 'Slug (URL)', 'translate-rocket' ),
						'slug_suggest'   => __( 'Suggest from title', 'translate-rocket' ),
					'slug_info'      => __( 'The page web address in this language, e.g. /it/chi-siamo/. Leave empty to keep the original.', 'translate-rocket' ),
					'seo_block'      => __( 'SEO & indexing', 'translate-rocket' ),
					'seo_title'      => __( 'SEO title', 'translate-rocket' ),
					'seo_title_info' => __( 'Shown in the browser tab and as the clickable title in Google results.', 'translate-rocket' ),
					'seo_desc'       => __( 'Meta description', 'translate-rocket' ),
					'seo_desc_info'  => __( 'The short summary under the title in Google results (only if your theme or SEO plugin outputs one).', 'translate-rocket' ),
					'kw_note'        => __( 'Meta keywords are intentionally not shown.', 'translate-rocket' ),
					'kw_info'        => __( 'Search engines dropped meta keywords as a ranking signal years ago, so a keywords field would only add clutter.', 'translate-rocket' ),
					'not_detected'   => __( 'Not detected on this page.', 'translate-rocket' ),
					'content_block' => __( 'Page content', 'translate-rocket' ),
					'filter_label'  => __( 'Filter by type:', 'translate-rocket' ),
					'all_types'     => __( 'All types', 'translate-rocket' ),
					'only_missing'  => __( 'Show only missing strings', 'translate-rocket' ),
				),
			)
		);
	}

	/**
	 * Render the panel shell (the JS fills it in).
	 *
	 * @param \WP_Post $post The post being edited.
	 */
	public function render( $post ): void {
		$targets = (array) Settings::get()['target_languages'];
		if ( empty( $targets ) ) {
			echo '<p class="description">' . esc_html__( 'Add target languages in TranslateRocket settings to start.', 'translate-rocket' ) . '</p>';
			QrPage::box( $post );
			return;
		}

		$langs     = array();
		$edit_urls = array();
		$router    = \TranslateRocket\Plugin::instance()->router();
		$path      = $router->canonical_path( (int) $post->ID );
		$base      = rtrim( (string) get_option( 'home' ), '/' );
		foreach ( $targets as $code ) {
			$langs[]            = array(
				'code'  => $code,
				'label' => Languages::label( $code ), // no emoji flag: on Windows it reads «GB»
			);
			$edit_urls[ $code ] = add_query_arg( 'trr-edit', '1', $base . '/' . $code . $path ); // main domain: the administrator is logged in there
		}

		echo '<div id="trrocket-panel" data-post="' . (int) $post->ID . '"'
			. ' data-ai="' . ( null !== Registry::active() ? '1' : '0' ) . '"'
			. ' data-langs="' . esc_attr( (string) wp_json_encode( $langs ) ) . '"'
			. ' data-edit-urls="' . esc_attr( (string) wp_json_encode( $edit_urls ) ) . '">'
			. '<p class="description">' . esc_html__( 'Loading…', 'translate-rocket' ) . '</p>'
			. '</div>';
		QrPage::box( $post ); // 24/12/2026: QR code of this page
	}

	/**
	 * AJAX endpoint for all panel actions.
	 */
	public function ajax(): void {
		check_ajax_referer( 'trrocket_panel' );

		$post_id = isset( $_POST['post'] ) ? (int) $_POST['post'] : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ) );
		}

		$lang    = isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '';
		$targets = (array) Settings::get()['target_languages'];
		if ( ! in_array( $lang, $targets, true ) ) {
			wp_send_json_error( array( 'error' => 'bad-language' ) );
		}

		$action = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : 'load';
		// 14/10/2026 (security check): a draft has no address of its own yet — its permalink is «?p=ID», whose path
		// is «/», the home page — so a Contributor's draft reached the home page's translations (and the menu's and
		// footer's, shared with it). The panel works on published content only.
		if ( 'publish' !== get_post_status( $post_id ) ) {
			wp_send_json_error( array( 'error' => __( 'Publish it first: its translations are tied to its address, which a draft does not have yet.', 'translate-rocket' ) ) );
		}
		// Removing a page's translations and spending the AI credit or the Google allowance are the site owner's.
		if ( in_array( $action, array( 'reset', 'ai', 'gt', 'gt_all' ), true ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => __( 'Only an administrator can do this.', 'translate-rocket' ) ) );
		}
		$hash   = Strings::url_hash( $this->post_clean_path( get_post( $post_id ) ) );
		$msg    = '';
		$more   = false;

		switch ( $action ) {
			case 'save':
				$items = json_decode( isset( $_POST['items'] ) ? (string) wp_unslash( $_POST['items'] ) : '[]', true ); // phpcs:ignore WordPress.Security
				if ( is_array( $items ) ) {
					$mine = $this->page_ids( $hash, $lang ); // security audit 7/10/2026: only this page's strings
					foreach ( $items as $item ) {
						if ( isset( $item['id'] ) && isset( $mine[ (int) $item['id'] ] ) ) {
							// Manual editor: save exactly what the user typed —
							// clearing a field intentionally empties that translation.
							$text = isset( $item['text'] ) ? sanitize_text_field( (string) $item['text'] ) : '';
							Strings::save_translation( (int) $item['id'], $lang, $text, 2 );
						}
					}
				}
				if ( isset( $_POST['slug'] ) ) {
					Slugs::set_by_hand( $post_id, $lang, sanitize_text_field( wp_unslash( $_POST['slug'] ) ) );
				}
				$msg = 'saved';
				break;

			case 'import':
				$raw = isset( $_POST['text'] ) ? (string) wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security
				if ( '' !== trim( $raw ) ) {
					$ids  = array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['cp_ids'] ?? '' ) ) ) );
					$mine = $this->page_ids( $hash, $lang );
					foreach ( $ids as $k => $id ) {
						if ( ! isset( $mine[ $id ] ) ) {
							$ids[ $k ] = 0;
						}
					}
					$this->import_paste( $ids, $raw, $lang );
					$msg = 'imported';
				} else {
					$msg = 'empty';
				}
				break;

			case 'ai':
				// 15/10/2026 (time probe, after the 504 ticket): a big page with a slow engine took minutes in one
				// request. Short steps (20 s: in the block editor they queue behind its own requests): the panel asks again while «more» is true.
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				$result = Translator::translate_missing( $lang, $hash, 0, false, '', microtime( true ) + 20 );
				$msg    = $result['ok'] ? ( 'ai:' . (int) $result['count'] ) : ( 'err:' . $result['error'] );
				$more   = ! empty( $result['more'] );
				break;

			case 'gt':
				if ( ! \TranslateRocket\GoogleFree::auto_enabled() ) {
					wp_send_json_error( array( 'error' => 'disabled' ) );
				}
				$text   = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
				$source = (string) ( Settings::get()['source_language'] ?? 'en' );
				$tr     = \TranslateRocket\GoogleFree::translate( $text, $source, $lang );
				if ( false !== $tr ) {
					wp_send_json_success( array( 'translation' => $tr ) );
				}
				wp_send_json_error( array( 'error' => __( 'Google Translate is unavailable right now.', 'translate-rocket' ) ) );
				break;

			case 'gt_all':
				if ( ! \TranslateRocket\GoogleFree::auto_enabled() ) {
					wp_send_json_error( array( 'error' => 'disabled' ) );
				}
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				$result = Translator::google_missing( $lang, $hash, microtime( true ) + 20 );
				$msg    = $result['ok'] ? ( 'gt:' . (int) $result['count'] ) : ( 'err:' . $result['error'] );
				$more   = ! empty( $result['more'] );
				break;

			case 'reset':
				Strings::reset_page( $hash, $lang );
				$msg = 'reset';
				break;
		}

		\TranslateRocket\Cache::flush();
		wp_send_json_success( array_merge( array( 'msg' => $msg, 'more' => $more ), $this->payload( $hash, $lang, $post_id ) ) );
	}

	/**
	 * Build the strings + stats payload for a page+language.
	 *
	 * @return array{stats:array,strings:array}
	 */
	private function payload( string $hash, string $lang, int $post_id = 0 ): array {
		$rows    = Strings::for_page_language( $hash, $lang );
		$altrui  = $this->not_theirs( array_map( static function ( $r ) { return (int) $r->string_id; }, $rows ) );
		if ( $altrui ) {
			$rows = array_values( array_filter( $rows, static function ( $r ) use ( $altrui ) { return ! isset( $altrui[ (int) $r->string_id ] ); } ) );
		}
		$strings = array();
		$done    = 0;
		foreach ( $rows as $row ) {
			$translation = (string) $row->translation;
			$is_done     = ( (int) $row->status > 0 && '' !== $translation );
			if ( $is_done ) {
				++$done;
			}
			$strings[] = array(
				'id'   => (int) $row->string_id,
				'o'    => $row->original,
				't'    => $translation,
				'done' => $is_done,
				'type' => (string) $row->type,
				'ctx'  => (string) $row->context,
			);
		}
		$total = count( $strings );
		$rule  = Exclusions::get( $post_id, $lang );

		$mode_labels  = array(
			'home'    => __( 'redirect to the homepage', 'translate-rocket' ),
			'url'     => __( 'redirect to a custom URL', 'translate-rocket' ),
			'message' => __( 'show a custom message', 'translate-rocket' ),
			'404'     => __( 'show a 404 (not found)', 'translate-rocket' ),
		);
		$excluded_msg = '';
		if ( '' !== $rule['mode'] ) {
			$what = isset( $mode_labels[ $rule['mode'] ] ) ? $mode_labels[ $rule['mode'] ] : $rule['mode'];
			/* translators: %s: chosen visibility behaviour. */
			$excluded_msg = sprintf( __( 'This page is set to %s in this language, so there is nothing to translate. Change it in the “Language visibility” box.', 'translate-rocket' ), $what );
		}

		return array(
			'stats'        => array(
				'total'   => $total,
				'done'    => $done,
				'missing' => $total - $done,
			),
			'strings'      => $strings,
			'slug'         => Slugs::get( $post_id, $lang ),
			'excluded'     => '' !== $rule['mode'],
			'excluded_msg' => $excluded_msg,
		);
	}

	/**
	 * Parse a pasted Google list (numbered, order-tolerant) and save it.
	 *
	 * @param int[]  $ids  Ordered string ids that were exported.
	 * @param string $raw  Pasted text.
	 * @param string $lang Target language.
	 */
	private function import_paste( array $ids, string $raw, string $lang ): void {
		// 8/10/2026: the same pairing as the strings page (Admin::paste_pairs) — a line without a
		// number continues the line before it; a translation that cannot belong to its original is skipped.
		$pairs = Admin::paste_pairs( $raw, count( $ids ) );
		if ( null === $pairs ) {
			return;
		}
		$originals = Strings::originals_by_id( array_values( array_filter( $ids ) ) );
		foreach ( $pairs as $idx => $text ) {
			if ( ! isset( $ids[ $idx ] ) || $ids[ $idx ] <= 0 ) {
				continue;
			}
			$orig = (string) ( $originals[ $ids[ $idx ] ] ?? '' );
			if ( '' === $orig || ! Admin::paste_plausible( $orig, $text ) ) {
				continue;
			}
			Strings::save_translation( $ids[ $idx ], $lang, sanitize_text_field( $text ), 2 );
		}
	}

	/**
	 * Ids of the strings of a page (for a language), as a set.
	 *
	 * @return array<int,bool>
	 */
	private function page_ids( string $hash, string $lang ): array {
		$set = array();
		// The query names the column string_id (14/10/2026: ->id was always empty, so «Save» and «Import» of the
		// panel saved nothing, for anybody).
		foreach ( Strings::for_page_language( $hash, $lang ) as $row ) {
			$set[ (int) $row->string_id ] = true;
		}
		return array_diff_key( $set, $this->not_theirs( array_keys( $set ) ) );
	}

	/**
	 * The sentences of this page that are not the page's own, for a user who is not an administrator
	 * (14/10/2026, security research): the header, the menu, the footer and every widget are on all the
	 * pages, so an Author changing them from their own post changed the whole site — and a sidebar drawn
	 * for an administrator could carry titles of private posts. Those sentences stay the site owner's.
	 *
	 * @param int[] $ids Sentences on the page.
	 * @return array<int,true> Ids to leave out (none for an administrator).
	 */
	private function not_theirs( array $ids ): array {
		if ( current_user_can( 'manage_options' ) || empty( $ids ) ) {
			return array();
		}
		global $wpdb;
		$occ  = \TranslateRocket\Database::occurrences_table();
		$out  = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			$in   = implode( ',', $chunk ); // integers only
			$rows = $wpdb->get_col( "SELECT string_id FROM {$occ} WHERE string_id IN ({$in}) GROUP BY string_id HAVING COUNT(DISTINCT url_hash) > 1" ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $sid ) {
				$out[ (int) $sid ] = true;
			}
		}
		return $out;
	}

	/**
	 * Permalink path of a post, relative to the WordPress base.
	 *
	 * @param \WP_Post|null $post Post.
	 */
	private function post_clean_path( $post ): string {
		$permalink = $post ? (string) get_permalink( $post ) : '';
		$path      = wp_parse_url( $permalink, PHP_URL_PATH );
		$path      = is_string( $path ) ? $path : '/';

		$base = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$base = is_string( $base ) ? rtrim( $base, '/' ) : '';
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return '/' . ltrim( (string) $path, '/' );
	}
}
