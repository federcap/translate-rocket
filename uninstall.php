<?php
/**
 * Uninstall routine.
 *
 * Runs only when the user deletes the plugin from the WordPress admin.
 * Data is removed ONLY if the user explicitly opted in via settings, so a
 * normal delete never destroys translations by accident.
 *
 * @package TranslateRocket
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$trrocket_settings = get_option( 'trrocket_settings' );

// Pages waiting for their translations stay unpublished: only the note that they were waiting goes away, whatever was chosen.
foreach ( array( '', '_on', '_run', '_read', '_key', '_approved', '_done' ) as $trrocket_k ) {
	delete_post_meta_by_key( '_trrocket_wait' . $trrocket_k );
}
delete_option( 'trrocket_wait_lock' );
delete_option( 'trrocket_openings' ); // pages that open at a set time: they stay unpublished
wp_clear_scheduled_hook( 'trrocket_publish_wait' );

if ( is_array( $trrocket_settings ) && ! empty( $trrocket_settings['delete_data_on_uninstall'] ) ) {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-time uninstall cleanup of the plugin's own tables/meta.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_translations" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_strings" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_occurrences" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_search" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_stats" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_chat_msgs" ); // 1.8.80: the chat with visitors
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_chats" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trrocket_suggestions" ); // what visitors suggested
	foreach ( array( '', '_db', '_salt', '_mailed', '_words' ) as $trrocket_k ) {
		delete_option( 'trrocket_suggest' . $trrocket_k );
	}
	wp_clear_scheduled_hook( 'trrocket_suggest_daily' );
	delete_option( 'trrocket_chat' );
	delete_option( 'trrocket_explanations' ); // word explanations (their ready-made lists are transients, removed below)
	delete_option( 'trrocket_chat_db' );
	delete_option( 'trrocket_chat_phrases' );
	wp_clear_scheduled_hook( 'trrocket_chat_daily' );
	wp_clear_scheduled_hook( 'trrocket_stats_prune' );
	delete_option( 'trrocket_search_cursor' );
	delete_option( 'trrocket_dyn_miss' );
	wp_clear_scheduled_hook( 'trrocket_search_index' );
	wp_clear_scheduled_hook( 'trrocket_model_watch' );
	delete_option( 'trrocket_model_watch' ); // 9/12/2026: what the model watch remembered

	// Per-post meta: translated slugs (_trrocket_slug_*) and visibility rules (_trrocket_vis*).
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_trrocket_' ) . '%' ) );

	// Cached translation maps (transients).
	$wpdb->query( $wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_trrocket_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_trrocket_' ) . '%'
	) );

	// Daily and monthly counters of the engines.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'trrocket_uso_' ) . '%' ) );
	// Counts kept per language (1.8.24): trrocket_cn*.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'trrocket_cn' ) . '%' ) );
	// Find and replace: its previews and undo copies.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'trrocket_fr_' ) . '%' ) );
	wp_clear_scheduled_hook( 'trrocket_fr_resume' );
	// The «next steps» list (1.8.29, an option instead of a transient).
	delete_option( 'trrocket_passi_elenco' );
	delete_option( 'trrocket_auto_ritmo' );
delete_option( 'trrocket_added_props' );
	delete_option( 'trrocket_auto_moved' );
	delete_option( 'trrocket_404_miss' ); // 1.8.59: 404 addresses looked up a short time ago

	// Per-term meta: translated term slugs.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_trrocket_' ) . '%' ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	delete_option( 'trrocket_settings' );
	delete_option( 'trrocket_db_version' );
	delete_option( 'trrocket_installed' );
	delete_option( 'trrocket_review_dismissed' );
	delete_option( 'trrocket_welcome_dismissed' );
	delete_option( 'trrocket_pieces_done' );
	delete_option( 'trrocket_pieces_cursor' );
	delete_option( 'trrocket_donate_dismissed' );
	delete_option( 'trrocket_ai_usage' );
	delete_option( 'trrocket_savings' );
	delete_option( 'trrocket_wizard_done' );
	delete_option( 'trrocket_log' );
	delete_option( 'trrocket_log_seen' );
	delete_option( 'trrocket_pending_scan' );
	delete_option( 'trrocket_cache_ver' );
	delete_option( 'trrocket_moved_copies' );
	// Side-by-side mode (1.4.0).
	delete_option( 'trrocket_coexist_seen' );
	delete_option( 'trrocket_golive_pending' );
	delete_option( 'trrocket_flush_rewrites' );

	// Transients held by a persistent object cache are not in the options table.
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
}
