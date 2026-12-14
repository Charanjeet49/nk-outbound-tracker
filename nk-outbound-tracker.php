<?php
/**
 * Plugin Name:       NK Outbound Tracker
 * Plugin URI:        https://github.com/Charanjeet49/nk-outbound-tracker
 * Description:       Prove how many visitors your website sends to another site or app. Adds UTM tags to outbound links, records clicks and page views, and shows a dashboard with CTR, channels, pages, buttons and devices, plus a printable client report.
 * Version:           1.2.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Charanjeet Singh
 * Author URI:        https://nakshanjali.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nk-outbound-tracker
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NKOT_VERSION', '1.2.0' );
define( 'NKOT_FILE', __FILE__ );
define( 'NKOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'NKOT_URL', plugin_dir_url( __FILE__ ) );

require_once NKOT_DIR . 'includes/core.php';
require_once NKOT_DIR . 'includes/data.php';
require_once NKOT_DIR . 'includes/render.php';
require_once NKOT_DIR . 'includes/report.php';
require_once NKOT_DIR . 'includes/frontend.php';
if ( is_admin() ) {
	require_once NKOT_DIR . 'includes/admin.php';
}

register_activation_hook( __FILE__, 'nkot_activate' );
register_deactivation_hook( __FILE__, 'nkot_deactivate' );
