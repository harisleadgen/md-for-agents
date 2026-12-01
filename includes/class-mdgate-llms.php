<?php
/**
 * llms.txt endpoints.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Publishes llms.txt and llms-full.txt.
 */
class MDGATE_Llms {

	/**
	 * Service.
	 *
	 * @var MDGATE_Service
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param MDGATE_Service $service Service.
	 */
	public function __construct( $service ) {
		$this->service = $service;

		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 2 );
		add_action( 'save_post', array( $this, 'invalidate' ) );
		add_action( 'deleted_post', array( $this, 'invalidate' ) );
		add_action( 'update_option_' . MDGATE_Settings::OPTION, array( $this, 'invalidate' ) );
	}

	/**
	 * Invalidate cached files.
	 *
	 * @return void
	 */
	public function invalidate() {
		delete_transient( 'mdgate_llms_txt' );
		delete_transient( 'mdgate_llms_full_txt' );
	}

	/**
	 * Public index for the exporter.
	 *
	 * @return string
	 */
	public function index() {
		return $this->generate_index();
	}

	/**
	 * Public full corpus for the exporter.
	 *
	 * @return string
	 */
	public function full() {
		return $this->generate_full();
	}

	/**
	 * Serve llms.txt or llms-full.txt.
	 *
	 * @return void
	 */
	public function maybe_serve() {
		if ( ! MDGATE_Settings::get( 'enabled' ) || is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$path = $this->path();

		if ( '/llms.txt' === $path && MDGATE_Settings::get( 'llms_txt' ) ) {
			$this->serve( 'llms.txt', $this->generate_index() );
		}

		if ( '/llms-full.txt' === $path && MDGATE_Settings::get( 'llms_full' ) ) {
			$this->serve( 'llms-full.txt', $this->generate_full() );
		}
	}

	/**
	 * Request path relative to the site root.
	 *
	 * @return string
	 */
	private function path() {
		$request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = (string) wp_parse_url( $request, PHP_URL_PATH );
		$home    = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		if ( '' !== $home && '/' !== $home && 0 === strpos( $path, $home ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $home ) ), '/' );
		}

		return '' === $path ? '/' : $path;
	}

	/**
	 * Serve a text file.
	 *
	 * @param string $name File name.
	 * @param string $body Body.
	 * @return void
	 */
	private function serve( $name, $body ) {
		$physical = ABSPATH . $name;

		if ( file_exists( $physical ) ) {
			return;
		}

		if ( headers_sent() ) {
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'X-Mdgate-Source: llms' );

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain.
		exit;
	}

	/**
	 * Build llms.txt.
	 *
	 * @return string
	 */
	private function generate_index() {
		$cached = get_transient( 'mdgate_llms_txt' );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$site = get_bloginfo( 'name' );
		$desc = get_bloginfo( 'description' );

		$lines = array( '# ' . ( $site ? $site : 'Site' ), '' );

		if ( $desc ) {
			$lines[] = '> ' . $desc;
			$lines[] = '';
		}

		$posts = $this->posts();

		foreach ( $this->group( $posts ) as $type => $items ) {
			$object = get_post_type_object( $type );
			$label  = $object ? $object->labels->name : $type;

			$lines[] = '## ' . $label;
			$lines[] = '';

			foreach ( $items as $post ) {
				$url   = MDGATE_Endpoints::markdown_url( $post );
				$url   = $url ? $url : get_permalink( $post );
				$line  = '- [' . get_the_title( $post ) . '](' . $url . ')';
				$short = $this->description( $post );

				if ( '' !== $short ) {
					$line .= ': ' . $short;
				}

				$lines[] = $line;
			}

			$lines[] = '';
		}

		$body = rtrim( implode( "\n", $lines ) ) . "\n";

		set_transient( 'mdgate_llms_txt', $body, HOUR_IN_SECONDS );

		return $body;
	}

	/**
	 * Build llms-full.txt.
	 *
	 * @return string
	 */
	private function generate_full() {
		$cached = get_transient( 'mdgate_llms_full_txt' );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$parts   = array();
		$bytes   = 0;
		$max     = 5 * 1024 * 1024;
		$posts   = $this->posts();
		$omitted = false;

		foreach ( $posts as $post ) {
			$data = $this->service->markdown( $post );

			if ( empty( $data['markdown'] ) ) {
				continue;
			}

			$chunk = trim( $data['markdown'] );
			$size  = strlen( $chunk );

			if ( $bytes + $size > $max ) {
				$omitted = true;
				break;
			}

			$parts[] = $chunk;
			$bytes  += $size;
		}

		$body = implode( "\n\n---\n\n", $parts );

		if ( $omitted ) {
			$body .= "\n\n<!-- Truncated at 5 MiB -->\n";
		}

		$body = rtrim( $body ) . "\n";

		set_transient( 'mdgate_llms_full_txt', $body, HOUR_IN_SECONDS );

		return $body;
	}

	/**
	 * Public posts for the index.
	 *
	 * @return WP_Post[]
	 */
	private function posts() {
		$posts = get_posts(
			array(
				'post_type'           => MDGATE_Settings::enabled_post_types(),
				'post_status'         => 'publish',
				'posts_per_page'      => 500,
				'orderby'             => 'modified',
				'order'               => 'DESC',
				'has_password'        => false,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);

		return array_values(
			array_filter(
				$posts,
				function ( $post ) {
					return MDGATE_Settings::is_post_eligible( $post );
				}
			)
		);
	}

	/**
	 * Group posts by type.
	 *
	 * @param WP_Post[] $posts Posts.
	 * @return array
	 */
	private function group( $posts ) {
		$out = array();

		foreach ( $posts as $post ) {
			$out[ $post->post_type ][] = $post;
		}

		return $out;
	}

	/**
	 * Short description.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private function description( $post ) {
		$text = trim( (string) $post->post_excerpt );

		if ( '' === $text ) {
			$text = MDGATE_Service::plain_text( $post->post_content, 20 );
		}

		return str_replace( array( "\r", "\n" ), ' ', $text );
	}
}
