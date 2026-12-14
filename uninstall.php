<?php
/**
 * Uninstall: remove data only when the owner chose to.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'nkot_daily' );
wp_clear_scheduled_hook( 'nkot_report_tick' );

$nkot_settings = get_option( 'nkot_settings' );
if ( ! empty( $nkot_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'nkot_clicks' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'nkot_views' ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'nkot_settings' );
	delete_option( 'nkot_db_version' );
	delete_option( 'nkot_last_report' );
}
