<?php
/**
 * Plugin Name: NK Outbound Tracker
 * Plugin URI:  https://github.com/
 * Description: Proves how many visitors your website sends to another site or app. Adds UTM tags to outbound links, records clicks and page views, and shows an advanced dashboard with CTR, channels, pages, CTAs, devices and a printable client report.
 * Version:     1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author:      Nakshanjali
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nk-outbound-tracker
 */

if (!defined('ABSPATH')) { exit; }

define('NKOT_VERSION', '1.0.0');
define('NKOT_FILE', __FILE__);
define('NKOT_DIR', plugin_dir_path(__FILE__));
define('NKOT_URL', plugin_dir_url(__FILE__));

require_once NKOT_DIR . 'includes/core.php';
require_once NKOT_DIR . 'includes/frontend.php';
if (is_admin()) {
	require_once NKOT_DIR . 'includes/admin.php';
}

register_activation_hook(__FILE__, 'nkot_activate');
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook('nkot_daily'); });
