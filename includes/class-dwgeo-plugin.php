<?php
/**
 * Plugin bootstrap / service wiring.
 *
 * @package DriveWeb_GEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central plugin controller: instantiates services and registers hooks.
 */
class DWGEO_Plugin {

	/**
	 * i18n loader.
	 *
	 * @var DWGEO_I18n
	 */
	private $i18n;

	/**
	 * Auditor.
	 *
	 * @var DWGEO_Auditor
	 */
	private $auditor;

	/**
	 * Schema generator.
	 *
	 * @var DWGEO_Schema
	 */
	private $schema;

	/**
	 * Admin controller.
	 *
	 * @var DWGEO_Admin
	 */
	private $admin;

	/**
	 * Constructor: build the service graph.
	 */
	public function __construct() {
		$this->i18n    = new DWGEO_I18n();
		$this->auditor = new DWGEO_Auditor();
		$this->schema  = new DWGEO_Schema();
		$this->admin   = new DWGEO_Admin( $this->auditor, $this->schema );
	}

	/**
	 * Wire everything up. Called on plugins_loaded.
	 *
	 * @return void
	 */
	public function init() {
		$this->i18n->load_textdomain();

		// Front-end schema output (all contexts).
		$this->schema->register();

		// Admin-only surfaces.
		if ( is_admin() ) {
			$this->admin->register();
		}
	}

	/**
	 * Accessor for the auditor (used by tests / extensions).
	 *
	 * @return DWGEO_Auditor
	 */
	public function auditor() {
		return $this->auditor;
	}

	/**
	 * Accessor for the schema generator.
	 *
	 * @return DWGEO_Schema
	 */
	public function schema() {
		return $this->schema;
	}

	/**
	 * Activation callback.
	 *
	 * @return void
	 */
	public static function on_activation() {
		// Store the version for future migrations. No DB tables are created —
		// the plugin is stateless beyond per-post meta.
		add_option( 'dwgeo_version', DWGEO_VERSION );
		update_option( 'dwgeo_version', DWGEO_VERSION );
	}

	/**
	 * Deactivation callback.
	 *
	 * @return void
	 */
	public static function on_deactivation() {
		// Nothing persistent to tear down. Per-post meta is intentionally kept
		// so re-activating restores previous schema settings.
	}
}
