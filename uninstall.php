<?php
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }
global $wpdb;
$opts = get_option('nkot_settings');
if (!empty($opts['delete_on_uninstall'])) {
	$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}nkot_clicks");
	$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}nkot_views");
	delete_option('nkot_settings');
	delete_option('nkot_db_version');
}
wp_clear_scheduled_hook('nkot_daily');
