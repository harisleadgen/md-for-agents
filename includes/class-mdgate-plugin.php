<?php
/**
 * Plugin bootstrap.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin container.
 */
class MDGATE_Plugin {

	/**
	 * Singleton.
	 *
	 * @var MDGATE_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Cache.
	 *
	 * @var MDGATE_Cache
	 */
	public $cache;

	/**
	 * Service.
	 *
	 * @var MDGATE_Service
	 */
	public $service;

	/**
	 * Analytics.
	 *
	 * @var MDGATE_Analytics
	 */
	public $analytics;

	/**
	 * Endpoints.
	 *
	 * @var MDGATE_Endpoints
	 */
	public $endpoints;

	/**
	 * Search.
	 *
	 * @var MDGATE_Search
	 */
	public $search;

	/**
	 * llms files.
	 *
	 * @var MDGATE_Llms
	 */
	public $llms;

	/**
	 * Export.
	 *
	 * @var MDGATE_Export
	 */
	public $export;

	/**
	 * Admin.
	 *
	 * @var MDGATE_Admin|null
	 */
	public $admin;

	/**
	 * Get the singleton.
	 *
	 * @return MDGATE_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->includes();

		$this->cache = new MDGATE_Cache();

		if ( get_option( 'mdgate_version' ) !== MDGATE_VERSION ) {
			$this->cache->flush_all();
			update_option( 'mdgate_version', MDGATE_VERSION );
		}

		$renderer        = new MDGATE_Renderer();
		$this->service   = new MDGATE_Service( $this->cache, $renderer );
		$this->analytics = new MDGATE_Analytics();
		$this->endpoints = new MDGATE_Endpoints( $this->service, $this->analytics );
		$this->search    = new MDGATE_Search();
		$this->llms      = new MDGATE_Llms( $this->service );
		$this->export    = new MDGATE_Export( $this->service, $this->llms );

		if ( is_admin() ) {
			$this->admin = new MDGATE_Admin( $this->cache, $this->service, $this->analytics, $this->llms );
		}
	}

	/**
	 * Load classes.
	 *
	 * @return void
	 */
	private function includes() {
		require_once MDGATE_DIR . 'includes/class-mdgate-settings.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-converter.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-cache.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-renderer.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-service.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-analytics.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-endpoints.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-search.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-llms.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-export.php';

		if ( is_admin() ) {
			require_once MDGATE_DIR . 'includes/class-mdgate-admin.php';
		}
	}

	/**
	 * Activation.
	 *
	 * @return void
	 */
	public static function activate() {
		require_once MDGATE_DIR . 'includes/class-mdgate-settings.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-service.php';
		require_once MDGATE_DIR . 'includes/class-mdgate-analytics.php';

		MDGATE_Settings::install_defaults();
		update_option( 'mdgate_version', MDGATE_VERSION );

		$analytics = new MDGATE_Analytics();
		$analytics->create_table();

		if ( ! wp_next_scheduled( 'mdgate_cleanup_stats' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'mdgate_cleanup_stats' );
		}

		flush_rewrite_rules();
	}

	/**
	 * Deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'mdgate_cleanup_stats' );
		flush_rewrite_rules();
	}
}
