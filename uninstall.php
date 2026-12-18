<?php
/**
 * Uninstall.
 *
 * Tables are removed only when an administrator has opted in under
 * Cart Recovery → General Settings. Otherwise the data stays, so deleting
 * the plugin on a live site does not wipe recovery history by accident.
 *
 * Table names use the current blog prefix. No database name is hardcoded.
 *
 * @package AiWooCartRecovery
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data for one site when the admin opted in.
 */
function aiwc_uninstall_site() {
	$settings = get_option( 'aiwc_settings', array() );
	$delete   = is_array( $settings ) && isset( $settings['delete_data_on_uninstall'] ) && 'yes' === $settings['delete_data_on_uninstall'];

	$hooks = array(
		'aiwc_check_cart_abandonment',
		'aiwc_send_recovery_email',
		'aiwc_generate_ai_message',
		'aiwc_process_recovery_campaign',
		'aiwc_cleanup_expired_carts',
		'aiwc_run_due_queue',
	);
	foreach ( $hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	if ( ! $delete ) {
		return;
	}

	global $wpdb;

	$suffixes = array(
		'carts',
		'campaigns',
		'recovery_logs',
		'events',
		'ai_logs',
		'webhook_logs',
		'logs',
		'suppressions',
	);
	foreach ( $suffixes as $suffix ) {
		$table = $wpdb->prefix . 'aiwc_' . $suffix;
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall drops plugin tables only.
	}

	delete_option( 'aiwc_settings' );
	delete_option( 'aiwc_db_version' );
}

if ( is_multisite() ) {
	$aiwc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $aiwc_site_ids as $aiwc_site_id ) {
		switch_to_blog( (int) $aiwc_site_id );
		aiwc_uninstall_site();
		restore_current_blog();
	}
} else {
	aiwc_uninstall_site();
}
