<?php
/**
 * Plugin Name:       Quick Demo Importer
 * Plugin URI:        https://en.programs.com.tr/2026/10/one-click-quick-demo-importer-wp-plugin.html
 * Description:       Import demo profiles into WordPress with a flexible pipeline (themes, plugins, media, content, and setup).
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Atakan Au
 * Author URI:        https://en.programs.com.tr
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quick-demo-importer
 * Domain Path:       /languages
 * Network:           false
 * Update URI:        https://raw.githubusercontent.com/atakanau/quick-demo-importer/releases-meta/update.json
 *
 * @package           QuickDemoImporter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QDIMP_VERSION', '1.0.0' );
define( 'QDIMP_PLUGIN_FILE', __FILE__ );
define( 'QDIMP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QDIMP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once QDIMP_PLUGIN_DIR . 'includes/class-filesystem.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-demo-config.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-package-installer.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-wxr-importer.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-media-importer.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-setup.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-demo-importer.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-custom-profiles.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-admin.php';
require_once QDIMP_PLUGIN_DIR . 'includes/class-github-updater.php';

add_action( 'plugins_loaded', array( 'QDIMP_Demo_Importer', 'init' ) );
add_action( 'plugins_loaded', array( 'QDIMP_Custom_Profiles', 'init' ) );

/**
 * GitHub / self-hosted updates (not WordPress.org).
 * Replace USER and REPO; metadata lives on branch releases-meta as update.json.
 */
add_action(
	'plugins_loaded',
	static function () {
		new QDIMP_GitHub_Updater( QDIMP_PLUGIN_FILE, 'atakanau', 'quick-demo-importer', 'releases-meta' );
	}
);

