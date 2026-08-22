<?php
/**
 * Internationalization loader.
 *
 * @package DriveWeb_GEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the plugin text domain so all strings are translatable.
 */
class DWGEO_I18n {

	/**
	 * Load the /languages/*.mo files.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'driveweb-geo',
			false,
			dirname( DWGEO_PLUGIN_BASENAME ) . '/languages'
		);
	}
}
