<?php
/**
 * Plugin Name: Local Image Convert
 * Description: Converts JPEG and PNG uploads to WebP on this server. No remote API.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Tested up to: 6.8
 * Requires PHP: 7.4
 * Author: Roy
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: local-image-convert
 *
 * @package LocalImageConvert
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LOCAL_IMAGE_CONVERT_VERSION', '1.0.0' );
define( 'LOCAL_IMAGE_CONVERT_FILE', __FILE__ );
define( 'LOCAL_IMAGE_CONVERT_DIR', plugin_dir_path( __FILE__ ) );

require_once LOCAL_IMAGE_CONVERT_DIR . 'includes/class-converter.php';
require_once LOCAL_IMAGE_CONVERT_DIR . 'includes/class-display.php';
require_once LOCAL_IMAGE_CONVERT_DIR . 'includes/class-admin.php';
require_once LOCAL_IMAGE_CONVERT_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'LocalImageConvert\\Plugin', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		LocalImageConvert\Plugin::instance()->boot();
	}
);
