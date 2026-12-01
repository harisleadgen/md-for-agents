<?php
/**
 * Uninstall cleanup.
 *
 * @package mdgate
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data for the current site.
 *
 * @return void
 */
function mdgate_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'mdgate_settings', array() );

	if ( empty( $settings['delete_data'] ) ) {
		return;
	}

	delete_option( 'mdgate_settings' );
	delete_option( 'mdgate_db_version' );
	delete_option( 'mdgate_version' );

	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_mdgate_cache' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_mdgate_disabled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mdgate_stats" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '_transient_mdgate_%'
		    OR option_name LIKE '_transient_timeout_mdgate_%'"
	);

	wp_clear_scheduled_hook( 'mdgate_cleanup_stats' );
}

if ( is_multisite() ) {
	$mdgate_sites = get_sites(
		array(
			'number' => 0,
			'fields' => 'ids',
		)
	);

	foreach ( (array) $mdgate_sites as $mdgate_site_id ) {
		switch_to_blog( (int) $mdgate_site_id );
		mdgate_uninstall_site();
		restore_current_blog();
	}
} else {
	mdgate_uninstall_site();
}
