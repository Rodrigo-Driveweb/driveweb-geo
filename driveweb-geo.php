<?php
/**
 * Plugin Name:       DriveWeb GEO
 * Plugin URI:        https://github.com/driveweb/driveweb-geo
 * Description:        GEO-first toolkit for WordPress: audit any post/page for Generative Engine Optimization readiness (answer-first, valid JSON-LD schema, freshness, server-rendered content) and generate correct Article + FAQPage schema. Built for the age of AI answers.
 * Version:           0.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            DriveWeb
 * Author URI:        https://driveweb.pt
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       driveweb-geo
 * Domain Path:       /languages
 *
 * @package DriveWeb_GEO
 */

// Abort if this file is called directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// -----------------------------------------------------------------------------
// Constants.
// -----------------------------------------------------------------------------
define( 'DWGEO_VERSION', '0.1.0' );
define( 'DWGEO_PLUGIN_FILE', __FILE__ );
define( 'DWGEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DWGEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DWGEO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// -----------------------------------------------------------------------------
// Autoload the plugin classes (simple, dependency-free include map).
// -----------------------------------------------------------------------------
require_once DWGEO_PLUGIN_DIR . 'includes/class-dwgeo-i18n.php';
require_once DWGEO_PLUGIN_DIR . 'includes/class-dwgeo-auditor.php';
require_once DWGEO_PLUGIN_DIR . 'includes/class-dwgeo-schema.php';
require_once DWGEO_PLUGIN_DIR . 'includes/class-dwgeo-admin.php';
require_once DWGEO_PLUGIN_DIR . 'includes/class-dwgeo-plugin.php';

/**
 * Return the shared plugin instance.
 *
 * @return DWGEO_Plugin
 */
function dwgeo() {
	static $instance = null;
	if ( null === $instance ) {
		$instance = new DWGEO_Plugin();
	}
	return $instance;
}

// Boot the plugin on plugins_loaded so text domain + hooks register in order.
add_action( 'plugins_loaded', array( dwgeo(), 'init' ) );

// -----------------------------------------------------------------------------
// Activation / Deactivation hooks.
// -----------------------------------------------------------------------------
register_activation_hook( __FILE__, array( 'DWGEO_Plugin', 'on_activation' ) );
register_deactivation_hook( __FILE__, array( 'DWGEO_Plugin', 'on_deactivation' ) );
