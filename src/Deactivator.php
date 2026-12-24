<?php
/**
 * Runs on plugin deactivation.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Light cleanup on deactivation. Data is preserved (removed only on uninstall,
 * and only if the user opted in).
 */
class Deactivator {

	/**
	 * Deactivation routine.
	 */
	public static function deactivate( $network = false ): void {
		Publish\Wait::pause_all( (bool) $network ); // pages waiting for their translations stay unpublished
		flush_rewrite_rules();
		// The search index builds in the background: nothing left scheduled for a plugin that is off.
		wp_clear_scheduled_hook( 'trrocket_search_index' );
		wp_clear_scheduled_hook( 'trrocket_stats_prune' );
		wp_clear_scheduled_hook( 'trrocket_auto_slugs' );
		wp_clear_scheduled_hook( 'trrocket_server_resume' );
		wp_clear_scheduled_hook( 'trrocket_model_watch' );
		wp_clear_scheduled_hook( Suggestions::CRON );
	}
}
