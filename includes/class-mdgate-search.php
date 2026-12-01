<?php
/**
 * Agent search endpoint.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves /.well-known/search results as Markdown.
 */
class MDGATE_Search {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'maybe_serve' ), 100 );
	}

	/**
	 * Serve the endpoint.
	 *
	 * @return void
	 */
	public function maybe_serve() {
		if ( ! MDGATE_Settings::get( 'enabled' ) || ! MDGATE_Settings::get( 'search' ) || ! $this->is_endpoint() ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( ! in_array( $method, array( 'GET', 'QUERY' ), true ) ) {
			$this->fail( 405, 'Method not allowed.' );
		}

		if ( ! $this->rate_limit_ok() ) {
			$this->fail( 429, 'Too many requests. Try again shortly.' );
		}

		$query = $this->query_text( $method );

		if ( '' === $query ) {
			$this->fail( 400, 'Missing q parameter.' );
		}

		$limit = (int) MDGATE_Settings::get( 'search_limit' );
		$limit = max( 1, min( 50, $limit ) );
		$key   = 'mdgate_search_' . md5( strtolower( $query ) . '|' . $limit );

		$cached = get_transient( $key );

		if ( is_string( $cached ) && '' !== $cached ) {
			$this->output( $cached, true );
		}

		$markdown = $this->format( $query, $this->search( $query, $limit ) );

		set_transient( $key, $markdown, HOUR_IN_SECONDS );

		$this->output( $markdown, false );
	}

	/**
	 * Is this the search endpoint?
	 *
	 * @return bool
	 */
	private function is_endpoint() {
		$request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = (string) wp_parse_url( $request, PHP_URL_PATH );
		$home    = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$expect  = untrailingslashit( '' === $home ? '' : $home ) . '/.well-known/search';

		return untrailingslashit( $path ) === $expect;
	}

	/**
	 * Read the query from GET or QUERY.
	 *
	 * @param string $method Method.
	 * @return string
	 */
	private function query_text( $method ) {
		$query = '';

		if ( 'QUERY' === $method ) {
			$raw = file_get_contents( 'php://input', false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$raw = is_string( $raw ) ? trim( $raw ) : '';

			if ( '' !== $raw ) {
				$json = json_decode( $raw, true );
				if ( is_array( $json ) && isset( $json['q'] ) ) {
					$query = (string) $json['q'];
				} else {
					$query = $raw;
				}
			}
		} elseif ( isset( $_GET['q'] ) && is_string( $_GET['q'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public search query.
			$query = (string) wp_unslash( $_GET['q'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
		}

		$query = sanitize_text_field( $query );

		return substr( trim( $query ), 0, 200 );
	}

	/**
	 * Simple per-IP rate limit.
	 *
	 * @return bool
	 */
	private function rate_limit_ok() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( '' === $ip ) {
			return true;
		}

		$key   = 'mdgate_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );

		if ( $count >= 30 ) {
			return false;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Run the search.
	 *
	 * @param string $query Query.
	 * @param int    $limit Limit.
	 * @return array
	 */
	private function search( $query, $limit ) {
		$args = array(
			's'                   => $query,
			'post_type'           => MDGATE_Settings::enabled_post_types(),
			'post_status'         => 'publish',
			'posts_per_page'      => $limit,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'orderby'             => 'relevance',
			'order'               => 'DESC',
			'has_password'        => false,
		);

		$posts = get_posts( $args );
		$out   = array();

		foreach ( $posts as $post ) {
			if ( ! MDGATE_Settings::is_post_eligible( $post ) ) {
				continue;
			}

			$out[] = array(
				'post'  => $post,
				'score' => $this->score( $post, $query ),
			);
		}

		return $out;
	}

	/**
	 * Heuristic relevance score.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $query Query.
	 * @return float
	 */
	private function score( $post, $query ) {
		$title   = strtolower( get_the_title( $post ) );
		$content = strtolower( wp_strip_all_tags( $post->post_content ) );
		$score   = 0;

		foreach ( preg_split( '/\s+/', strtolower( $query ) ) as $term ) {
			if ( strlen( $term ) < 2 ) {
				continue;
			}

			$score += substr_count( $title, $term ) * 3;
			$score += substr_count( $content, $term );
		}

		return round( min( 1, $score / 10 ), 2 );
	}

	/**
	 * Format results as Markdown.
	 *
	 * @param string $query Query.
	 * @param array  $results Results.
	 * @return string
	 */
	private function format( $query, $results ) {
		$lines = array(
			'# Search results for "' . str_replace( '"', '\"', $query ) . '"',
			'',
		);

		if ( ! $results ) {
			$lines[] = 'No results found.';
			return implode( "\n", $lines ) . "\n";
		}

		foreach ( $results as $item ) {
			$post  = $item['post'];
			$url   = get_permalink( $post );
			$md    = MDGATE_Endpoints::markdown_url( $post );
			$title = get_the_title( $post );
			$desc  = $post->post_excerpt;

			if ( '' === $desc ) {
				$desc = MDGATE_Service::plain_text( $post->post_content, 40 );
			}

			$title   = str_replace( array( '[', ']' ), array( '\[', '\]' ), $title );
			$lines[] = '## [' . $title . '](' . $url . ')';
			$lines[] = 'Relevance: ' . number_format_i18n( $item['score'], 2 ) . ' · Markdown: ' . $md;
			$lines[] = '';
			$lines[] = $desc;
			$lines[] = '';
			$lines[] = '---';
			$lines[] = '';
		}

		return rtrim( implode( "\n", $lines ) ) . "\n";
	}

	/**
	 * Send a Markdown response.
	 *
	 * @param string $markdown Markdown.
	 * @param bool   $cached Cache hit.
	 * @return void
	 */
	private function output( $markdown, $cached ) {
		if ( headers_sent() ) {
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Vary: Accept' );
		header( 'X-Mdgate-Search-Cache: ' . ( $cached ? 'hit' : 'miss' ) );

		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/markdown.
		exit;
	}

	/**
	 * Send a plain-text error.
	 *
	 * @param int    $status HTTP status.
	 * @param string $message Message.
	 * @return void
	 */
	private function fail( $status, $message ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( $message );
		exit;
	}
}
