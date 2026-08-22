<?php
/**
 * Admin UI: settings page, per-post metabox and AJAX endpoints.
 *
 * @package DriveWeb_GEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires up every admin-facing surface of the plugin.
 */
class DWGEO_Admin {

	/**
	 * Capability required to run audits / generate schema.
	 */
	const CAP = 'edit_posts';

	/**
	 * Auditor instance.
	 *
	 * @var DWGEO_Auditor
	 */
	private $auditor;

	/**
	 * Schema generator instance.
	 *
	 * @var DWGEO_Schema
	 */
	private $schema;

	/**
	 * Constructor.
	 *
	 * @param DWGEO_Auditor $auditor Auditor.
	 * @param DWGEO_Schema  $schema  Schema generator.
	 */
	public function __construct( DWGEO_Auditor $auditor, DWGEO_Schema $schema ) {
		$this->auditor = $auditor;
		$this->schema  = $schema;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_dwgeo_audit', array( $this, 'ajax_audit' ) );
		add_action( 'wp_ajax_dwgeo_generate_schema', array( $this, 'ajax_generate_schema' ) );
		add_action( 'wp_ajax_dwgeo_save_schema', array( $this, 'ajax_save_schema' ) );

		add_filter( 'plugin_action_links_' . DWGEO_PLUGIN_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add the top-level admin menu page.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'DriveWeb GEO', 'driveweb-geo' ),
			__( 'DriveWeb GEO', 'driveweb-geo' ),
			self::CAP,
			'dwgeo',
			array( $this, 'render_admin_page' ),
			'dashicons-search',
			66
		);
	}

	/**
	 * Register the editor metabox.
	 *
	 * @return void
	 */
	public function add_metabox() {
		$screens = get_post_types( array( 'public' => true ) );
		foreach ( $screens as $screen ) {
			add_meta_box(
				'dwgeo_metabox',
				__( 'DriveWeb GEO', 'driveweb-geo' ),
				array( $this, 'render_metabox' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Enqueue admin CSS/JS only on our surfaces.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$is_editor  = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		$is_our_page = ( 'toplevel_page_dwgeo' === $hook );
		if ( ! $is_editor && ! $is_our_page ) {
			return;
		}

		wp_enqueue_style(
			'dwgeo-admin',
			DWGEO_PLUGIN_URL . 'assets/css/dwgeo-admin.css',
			array(),
			DWGEO_VERSION
		);
		wp_enqueue_script(
			'dwgeo-admin',
			DWGEO_PLUGIN_URL . 'assets/js/dwgeo-admin.js',
			array( 'jquery' ),
			DWGEO_VERSION,
			true
		);
		wp_localize_script(
			'dwgeo-admin',
			'DWGEO',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'dwgeo_ajax' ),
				'i18n'    => array(
					'running'   => __( 'Auditing…', 'driveweb-geo' ),
					'run'       => __( 'Run GEO audit', 'driveweb-geo' ),
					'genRun'    => __( 'Generate schema', 'driveweb-geo' ),
					'saving'    => __( 'Saving…', 'driveweb-geo' ),
					'saved'     => __( 'Saved. Schema will be injected in <head>.', 'driveweb-geo' ),
					'error'     => __( 'Something went wrong. Please retry.', 'driveweb-geo' ),
					'copyOk'    => __( 'Copied to clipboard.', 'driveweb-geo' ),
					'copyLabel' => __( 'Copy JSON-LD', 'driveweb-geo' ),
				),
			)
		);
	}

	/**
	 * The stand-alone admin page (audit any post by ID or picker).
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'driveweb-geo' ) );
		}

		$posts = get_posts(
			array(
				'post_type'   => array( 'post', 'page' ),
				'post_status' => 'publish',
				'numberposts' => 100,
				'orderby'     => 'modified',
				'order'       => 'DESC',
			)
		);
		?>
		<div class="wrap dwgeo-wrap">
			<h1><?php esc_html_e( 'DriveWeb GEO — audit', 'driveweb-geo' ); ?></h1>
			<p class="dwgeo-lead">
				<?php esc_html_e( 'Score any published post or page for Generative Engine Optimization readiness — the signals that make content quotable by AI answer engines.', 'driveweb-geo' ); ?>
			</p>

			<p>
				<label for="dwgeo-post-select"><strong><?php esc_html_e( 'Choose content:', 'driveweb-geo' ); ?></strong></label><br />
				<select id="dwgeo-post-select" class="dwgeo-select">
					<option value=""><?php esc_html_e( '— select a post or page —', 'driveweb-geo' ); ?></option>
					<?php foreach ( $posts as $p ) : ?>
						<option value="<?php echo esc_attr( $p->ID ); ?>">
							<?php echo esc_html( sprintf( '[%s] %s', $p->post_type, get_the_title( $p ) ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button button-primary" id="dwgeo-run"><?php esc_html_e( 'Run GEO audit', 'driveweb-geo' ); ?></button>
			</p>

			<div id="dwgeo-results" class="dwgeo-results" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * The per-post metabox.
	 *
	 * @param WP_Post $post Post being edited.
	 * @return void
	 */
	public function render_metabox( $post ) {
		$enabled = (bool) get_post_meta( $post->ID, DWGEO_Schema::META_ENABLED, true );
		?>
		<div class="dwgeo-metabox" data-post="<?php echo esc_attr( $post->ID ); ?>">
			<p class="dwgeo-status" data-enabled="<?php echo $enabled ? '1' : '0'; ?>">
				<?php if ( $enabled ) : ?>
					<span class="dwgeo-badge dwgeo-badge--on"><?php esc_html_e( 'Schema active', 'driveweb-geo' ); ?></span>
				<?php else : ?>
					<span class="dwgeo-badge dwgeo-badge--off"><?php esc_html_e( 'Schema off', 'driveweb-geo' ); ?></span>
				<?php endif; ?>
			</p>
			<p>
				<button type="button" class="button button-primary dwgeo-mb-audit"><?php esc_html_e( 'Run GEO audit', 'driveweb-geo' ); ?></button>
				<button type="button" class="button dwgeo-mb-schema"><?php esc_html_e( 'Generate schema', 'driveweb-geo' ); ?></button>
			</p>
			<div class="dwgeo-mb-results" aria-live="polite"></div>
			<p class="description"><?php esc_html_e( 'Save the post after enabling schema so the change persists.', 'driveweb-geo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * AJAX: run the audit for a post.
	 *
	 * @return void
	 */
	public function ajax_audit() {
		$post_id = $this->verify_and_get_post();

		$result = $this->auditor->audit_post( $post_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: generate schema JSON-LD for a post (preview only).
	 *
	 * @return void
	 */
	public function ajax_generate_schema() {
		$post_id = $this->verify_and_get_post();

		$schema = $this->schema->build( $post_id );
		if ( is_wp_error( $schema ) ) {
			wp_send_json_error( array( 'message' => $schema->get_error_message() ) );
		}

		$has_faq = false;
		if ( isset( $schema['@graph'] ) ) {
			foreach ( $schema['@graph'] as $node ) {
				if ( isset( $node['@type'] ) && 'FAQPage' === $node['@type'] ) {
					$has_faq = true;
				}
			}
		}

		wp_send_json_success(
			array(
				'json'    => $this->schema->to_json( $schema ),
				'has_faq' => $has_faq,
				'enabled' => (bool) get_post_meta( $post_id, DWGEO_Schema::META_ENABLED, true ),
			)
		);
	}

	/**
	 * AJAX: persist the "inject schema" flag for a post.
	 *
	 * @return void
	 */
	public function ajax_save_schema() {
		$post_id = $this->verify_and_get_post();

		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		$this->schema->set_enabled( $post_id, $enabled );

		wp_send_json_success(
			array(
				'enabled' => $enabled,
			)
		);
	}

	/**
	 * Shared AJAX guard: verify nonce, capability and post access.
	 *
	 * @return int Validated post ID (exits on failure).
	 */
	private function verify_and_get_post() {
		if ( ! check_ajax_referer( 'dwgeo_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the page.', 'driveweb-geo' ) ), 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id ) {
			wp_send_json_error( array( 'message' => __( 'No content selected.', 'driveweb-geo' ) ), 400 );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot audit this content.', 'driveweb-geo' ) ), 403 );
		}

		return $post_id;
	}

	/**
	 * Add a "GEO audit" shortcut on the plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=dwgeo' );
		$new = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'GEO audit', 'driveweb-geo' ) . '</a>';
		array_unshift( $links, $new );
		return $links;
	}
}
