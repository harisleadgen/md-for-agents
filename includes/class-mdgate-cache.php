<?php
/**
 * Markdown cache.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores generated Markdown in post meta.
 */
class MDGATE_Cache {

	/**
	 * Post meta key.
	 */
	const META_KEY = '_mdgate_cache';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'save_post', array( $this, 'invalidate' ) );
		add_action( 'deleted_post', array( $this, 'invalidate' ) );
		add_action( 'switch_theme', array( $this, 'flush_all' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'flush_all' ) );
		add_action( 'edited_term', array( $this, 'flush_all' ) );
		add_action( 'update_option_' . MDGATE_Settings::OPTION, array( $this, 'flush_all' ) );
		add_action( 'update_option_show_on_front', array( $this, 'flush_all' ) );
		add_action( 'update_option_page_on_front', array( $this, 'flush_all' ) );
		add_action( 'update_option_page_for_posts', array( $this, 'flush_all' ) );
		add_action( 'update_option_permalink_structure', array( $this, 'flush_all' ) );
		add_action( 'update_option_blogname', array( $this, 'flush_all' ) );
		add_action( 'update_option_blogdescription', array( $this, 'flush_all' ) );
		add_action( 'updated_post_meta', array( $this, 'maybe_invalidate_meta' ), 10, 3 );
	}

	/**
	 * Settings fingerprint.
	 *
	 * @return string
	 */
	public function settings_hash() {
		return md5( MDGATE_VERSION . '|' . wp_json_encode( MDGATE_Settings::all() ) );
	}

	/**
	 * Get a cached document.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public function get( $post_id ) {
		$data = get_post_meta( $post_id, self::META_KEY, true );

		if ( ! is_array( $data ) || empty( $data['markdown'] ) ) {
			return null;
		}

		if ( ! isset( $data['version'] ) || MDGATE_VERSION !== $data['version'] ) {
			return null;
		}

		if ( ! isset( $data['settings_hash'] ) || $this->settings_hash() !== $data['settings_hash'] ) {
			return null;
		}

		$modified = (int) get_post_modified_time( 'U', true, $post_id );
		if ( isset( $data['modified'] ) && (int) $data['modified'] !== $modified ) {
			return null;
		}

		$ttl = (int) MDGATE_Settings::get( 'cache_ttl' );
		if ( $ttl > 0 && isset( $data['generated_at'] ) && ( time() - (int) $data['generated_at'] ) > $ttl ) {
			return null;
		}

		return $data;
	}

	/**
	 * Store a document.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data Data.
	 * @return void
	 */
	public function set( $post_id, $data ) {
		update_post_meta( $post_id, self::META_KEY, $data );
	}

	/**
	 * Delete one document.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function invalidate( $post_id ) {
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		delete_post_meta( $post_id, self::META_KEY );
		delete_transient( 'mdgate_home_markdown' );
	}

	/**
	 * Delete all documents.
	 *
	 * @return void
	 */
	public function flush_all() {
		global $wpdb;

		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::META_KEY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		delete_transient( 'mdgate_llms_txt' );
		delete_transient( 'mdgate_llms_full_txt' );
		delete_transient( 'mdgate_home_markdown' );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE '_transient_mdgate_search_%'
			    OR option_name LIKE '_transient_timeout_mdgate_search_%'"
		);
	}

	/**
	 * Invalidate when SEO or featured-image meta changes.
	 *
	 * @param int    $meta_id Meta ID.
	 * @param int    $post_id Post ID.
	 * @param string $meta_key Meta key.
	 * @return void
	 */
	public function maybe_invalidate_meta( $meta_id, $post_id, $meta_key ) {
		$keys = array(
			'_mdgate_disabled',
			'_thumbnail_id',
			'_yoast_wpseo_metadesc',
			'_yoast_wpseo_title',
			'_yoast_wpseo_meta-robots-noindex',
			'rank_math_description',
			'rank_math_title',
			'rank_math_robots',
			'_aioseo_description',
			'_aioseo_title',
			'_aioseo_robots_noindex',
			'_seopress_titles_desc',
			'_seopress_robots_index',
		);

		if ( in_array( $meta_key, $keys, true ) ) {
			$this->invalidate( $post_id );
		}
	}
}
