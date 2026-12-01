<?php
/**
 * Conversion analytics.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregated request analytics.
 */
class MDGATE_Analytics {

	/**
	 * Table suffix.
	 */
	const TABLE = 'mdgate_stats';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'mdgate_cleanup_stats', array( $this, 'cleanup' ) );

		if ( get_option( 'mdgate_db_version' ) !== MDGATE_VERSION ) {
			$this->create_table();
		}
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create or upgrade the stats table.
	 *
	 * @return void
	 */
	public function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $this->table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			page_url varchar(255) NOT NULL DEFAULT '',
			page_hash char(32) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_type varchar(32) NOT NULL DEFAULT '',
			user_agent varchar(191) NOT NULL DEFAULT '',
			ua_hash char(32) NOT NULL DEFAULT '',
			outcome varchar(24) NOT NULL DEFAULT '',
			flags varchar(191) NOT NULL DEFAULT '',
			requests bigint(20) unsigned NOT NULL DEFAULT 0,
			input_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			output_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			input_tokens bigint(20) unsigned NOT NULL DEFAULT 0,
			output_tokens bigint(20) unsigned NOT NULL DEFAULT 0,
			last_seen datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY day_page_ua_outcome (day,page_hash,ua_hash,outcome),
			KEY day (day),
			KEY outcome (outcome)
		) {$charset};";

		dbDelta( $sql );
		update_option( 'mdgate_db_version', MDGATE_VERSION );
	}

	/**
	 * Record a conversion.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $url Page URL.
	 * @param string $outcome Outcome.
	 * @param array  $flags Content-limit flags.
	 * @param int    $input_bytes HTML bytes.
	 * @param int    $output_bytes Markdown bytes.
	 * @return void
	 */
	public function record( $post_id, $url, $outcome, $flags, $input_bytes, $output_bytes ) {
		if ( ! MDGATE_Settings::get( 'analytics' ) ) {
			return;
		}

		$sample = (int) MDGATE_Settings::get( 'analytics_sample' );
		if ( $sample < 100 && wp_rand( 1, 100 ) > $sample ) {
			return;
		}

		global $wpdb;

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';
		$user_agent = substr( $user_agent, 0, 191 );

		$page_url    = esc_url_raw( $url );
		$page_url    = substr( $page_url, 0, 255 );
		$object_type = $post_id ? (string) get_post_type( $post_id ) : 'home';

		$flags = array_map( 'sanitize_key', (array) $flags );
		sort( $flags );
		$flags = substr( implode( ',', array_unique( $flags ) ), 0, 191 );

		$input_tokens  = MDGATE_Service::tokens( $input_bytes );
		$output_tokens = MDGATE_Service::tokens( $output_bytes );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i
					(day, page_url, page_hash, object_id, object_type, user_agent, ua_hash, outcome, flags, requests, input_bytes, output_bytes, input_tokens, output_tokens, last_seen)
				VALUES (%s, %s, %s, %d, %s, %s, %s, %s, %s, 1, %d, %d, %d, %d, %s)
				ON DUPLICATE KEY UPDATE
					requests = requests + 1,
					input_bytes = input_bytes + VALUES(input_bytes),
					output_bytes = output_bytes + VALUES(output_bytes),
					input_tokens = input_tokens + VALUES(input_tokens),
					output_tokens = output_tokens + VALUES(output_tokens),
					flags = VALUES(flags),
					last_seen = VALUES(last_seen)',
				$this->table(),
				gmdate( 'Y-m-d' ),
				$page_url,
				md5( $page_url ),
				(int) $post_id,
				$object_type,
				$user_agent,
				md5( $user_agent ),
				sanitize_key( $outcome ),
				$flags,
				(int) $input_bytes,
				(int) $output_bytes,
				$input_tokens,
				$output_tokens,
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Summary for the last N days.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function summary( $days = 7 ) {
		global $wpdb;

		$since = $this->since( $days );

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT
					COALESCE(SUM(requests), 0) AS requests,
					COALESCE(SUM(CASE WHEN outcome = 'full' THEN requests ELSE 0 END), 0) AS full_requests,
					COALESCE(SUM(input_tokens), 0) AS input_tokens,
					COALESCE(SUM(output_tokens), 0) AS output_tokens
				FROM %i WHERE day >= %s",
				$this->table(),
				$since
			),
			ARRAY_A
		);

		$requests      = isset( $row['requests'] ) ? (int) $row['requests'] : 0;
		$full          = isset( $row['full_requests'] ) ? (int) $row['full_requests'] : 0;
		$input_tokens  = isset( $row['input_tokens'] ) ? (int) $row['input_tokens'] : 0;
		$output_tokens = isset( $row['output_tokens'] ) ? (int) $row['output_tokens'] : 0;

		return array(
			'requests'      => $requests,
			'full_requests' => $full,
			'full_rate'     => $requests > 0 ? ( $full / $requests ) * 100 : 0,
			'input_tokens'  => $input_tokens,
			'output_tokens' => $output_tokens,
			'reduction'     => $input_tokens > 0 ? ( 1 - ( $output_tokens / $input_tokens ) ) * 100 : 0,
			'saved_tokens'  => $input_tokens - $output_tokens,
		);
	}

	/**
	 * Daily totals.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function daily( $days = 14 ) {
		global $wpdb;

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT day, SUM(requests) AS requests,
					SUM(CASE WHEN outcome = 'full' THEN requests ELSE 0 END) AS full_requests
				FROM %i WHERE day >= %s GROUP BY day ORDER BY day ASC",
				$this->table(),
				$this->since( $days )
			),
			ARRAY_A
		);
	}

	/**
	 * Top pages.
	 *
	 * @param int $days Days.
	 * @param int $limit Limit.
	 * @return array
	 */
	public function top_pages( $days = 7, $limit = 10 ) {
		global $wpdb;

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT page_url, object_id, SUM(requests) AS requests
				 FROM %i WHERE day >= %s
				 GROUP BY page_url, object_id
				 ORDER BY requests DESC LIMIT %d',
				$this->table(),
				$this->since( $days ),
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Top user agents.
	 *
	 * @param int $days Days.
	 * @param int $limit Limit.
	 * @return array
	 */
	public function top_agents( $days = 7, $limit = 10 ) {
		global $wpdb;

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT user_agent, SUM(requests) AS requests
				 FROM %i WHERE day >= %s
				 GROUP BY user_agent
				 ORDER BY requests DESC LIMIT %d',
				$this->table(),
				$this->since( $days ),
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Outcome totals.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function outcomes( $days = 7 ) {
		global $wpdb;

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT outcome, SUM(requests) AS requests
				 FROM %i WHERE day >= %s
				 GROUP BY outcome ORDER BY requests DESC',
				$this->table(),
				$this->since( $days )
			),
			ARRAY_A
		);
	}

	/**
	 * Delete old rows.
	 *
	 * @return void
	 */
	public function cleanup() {
		$retention = (int) MDGATE_Settings::get( 'analytics_retention' );

		if ( $retention <= 0 ) {
			return;
		}

		global $wpdb;

		$before = gmdate( 'Y-m-d', time() - ( $retention * DAY_IN_SECONDS ) );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $this->table(), $before )
		);
	}

	/**
	 * First day for a range.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private function since( $days ) {
		$days = max( 1, (int) $days );

		return gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) );
	}
}
