<?php
/**
 * Markdown delivery endpoints.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves Markdown for .md URLs, query URLs and Accept negotiation.
 */
class MDGATE_Endpoints {

	/**
	 * Service.
	 *
	 * @var MDGATE_Service
	 */
	private $service;

	/**
	 * Analytics.
	 *
	 * @var MDGATE_Analytics
	 */
	private $analytics;

	/**
	 * Constructor.
	 *
	 * @param MDGATE_Service   $service Service.
	 * @param MDGATE_Analytics $analytics Analytics.
	 */
	public function __construct( $service, $analytics ) {
		$this->service   = $service;
		$this->analytics = $analytics;

		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 0 );
		add_action( 'send_headers', array( $this, 'html_headers' ) );
		add_action( 'wp_head', array( $this, 'head_links' ), 1 );
		add_filter( 'redirect_canonical', array( $this, 'canonical_redirect' ), 10, 2 );
	}

	/**
	 * Serve Markdown when requested.
	 *
	 * @return void
	 */
	public function maybe_serve() {
		if ( ! MDGATE_Settings::get( 'enabled' ) ) {
			return;
		}

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( is_feed() || is_robots() || is_trackback() || is_embed() ) {
			return;
		}

		if ( ! empty( $_SERVER['HTTP_X_MDGATE_RENDER'] ) ) {
			return;
		}

		$method = $this->request_method();

		if ( '' === $method ) {
			return;
		}

		if ( $this->is_home_request( $method ) ) {
			$this->serve_home( $method );
			return;
		}

		$post = $this->resolve_post( $method );

		if ( ! $post ) {
			if ( 'md' === $method ) {
				$this->not_found();
			}
			return;
		}

		if ( ! $this->is_eligible( $post ) ) {
			if ( 'md' === $method || 'query' === $method ) {
				$this->not_found();
			}
			return;
		}

		$this->serve( $post, $method );
	}

	/**
	 * Which representation was requested?
	 *
	 * @return string md|query|accept|''
	 */
	private function request_method() {
		if ( MDGATE_Settings::get( 'md_urls' ) && $this->is_md_path() ) {
			return 'md';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only format selector.
		$query_format = isset( $_GET['output_format'] ) && is_string( $_GET['output_format'] )
			? sanitize_key( wp_unslash( $_GET['output_format'] ) )
			: '';

		if ( MDGATE_Settings::get( 'query_param' ) && 'md' === $query_format ) {
			return 'query';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( MDGATE_Settings::get( 'accept' ) && isset( $_SERVER['HTTP_ACCEPT'] ) ) {
			$accept = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) );
			if ( self::accepts_markdown( $accept ) ) {
				return 'accept';
			}
		}

		return '';
	}

	/**
	 * Is the request for the blog home page?
	 *
	 * @param string $method Request method.
	 * @return bool
	 */
	private function is_home_request( $method ) {
		if ( 'posts' !== get_option( 'show_on_front' ) ) {
			return false;
		}

		if ( 'md' === $method ) {
			$path = $this->path();
			$base = '/' . ltrim( substr( $path, 0, -3 ), '/' );

			return '/index' === $base || '/' === $base;
		}

		return ( 'query' === $method || 'accept' === $method ) && is_home();
	}

	/**
	 * Resolve the post for a request.
	 *
	 * @param string $method Request method.
	 * @return WP_Post|null
	 */
	private function resolve_post( $method ) {
		if ( 'md' === $method ) {
			$path = $this->path();
			$base = '/' . ltrim( substr( $path, 0, -3 ), '/' );

			if ( '/index' === $base || '/' === $base ) {
				$front = (int) get_option( 'page_on_front' );
				if ( $front ) {
					return get_post( $front );
				}

				$blog = (int) get_option( 'page_for_posts' );
				if ( $blog ) {
					return get_post( $blog );
				}

				return null;
			}

			$url = home_url( $base );
			$id  = url_to_postid( $url );

			if ( ! $id ) {
				$id = url_to_postid( home_url( trailingslashit( $base ) ) );
			}

			if ( ! $id ) {
				$page = get_page_by_path( trim( $base, '/' ) );
				if ( $page ) {
					$id = (int) $page->ID;
				}
			}

			if ( ! $id ) {
				$slug  = basename( untrailingslashit( $base ) );
				$posts = get_posts(
					array(
						'name'           => $slug,
						'post_type'      => MDGATE_Settings::enabled_post_types(),
						'post_status'    => 'publish',
						'posts_per_page' => 1,
						'has_password'   => false,
					)
				);

				if ( $posts ) {
					$candidate = $posts[0];
					$permalink = untrailingslashit( (string) get_permalink( $candidate ) );
					$requested = untrailingslashit( home_url( $base ) );

					if ( $permalink === $requested ) {
						$id = (int) $candidate->ID;
					}
				}
			}

			return $id ? get_post( $id ) : null;
		}

		if ( ! is_singular() && ! is_front_page() && ! is_home() ) {
			return null;
		}

		$id = (int) get_queried_object_id();

		if ( ! $id && is_front_page() ) {
			$id = (int) get_option( 'page_on_front' );
		}

		if ( ! $id && is_home() ) {
			$id = (int) get_option( 'page_for_posts' );
		}

		if ( ! $id && is_singular() ) {
			$id = (int) get_queried_object_id();
		}

		return $id ? get_post( $id ) : null;
	}

	/**
	 * Serve a Markdown document.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $method Request method.
	 * @return void
	 */
	private function serve( $post, $method ) {
		$data = $this->service->markdown( $post );

		if ( empty( $data['markdown'] ) || '' === trim( $data['markdown'] ) ) {
			if ( 'md' === $method || 'query' === $method ) {
				$this->not_found();
			}
			return;
		}

		$outcome = $this->service->outcome( $data );

		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( ! $this->send_headers( $this->page_url( $post ), $method, $data, $outcome ) ) {
			exit;
		}

		if ( 'HEAD' !== $request_method ) {
			echo $data['markdown']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/markdown.
		}

		if ( 'HEAD' !== $request_method ) {
			$this->analytics->record(
				$post->ID,
				$this->page_url( $post ),
				$outcome,
				$data['flags'],
				$data['input_bytes'],
				$data['output_bytes']
			);
		}

		exit;
	}

	/**
	 * Serve the blog home page as Markdown.
	 *
	 * @param string $method Request method.
	 * @return void
	 */
	private function serve_home( $method ) {
		$data = $this->service->markdown_home();

		if ( empty( $data['markdown'] ) || '' === trim( $data['markdown'] ) ) {
			if ( 'md' === $method || 'query' === $method ) {
				$this->not_found();
			}
			return;
		}

		$outcome        = $this->service->outcome( $data );
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( ! $this->send_headers( home_url( '/' ), $method, $data, $outcome ) ) {
			exit;
		}

		if ( 'HEAD' !== $request_method ) {
			echo $data['markdown']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/markdown.
		}

		if ( 'HEAD' !== $request_method ) {
			$this->analytics->record(
				0,
				home_url( '/' ),
				$outcome,
				$data['flags'],
				$data['input_bytes'],
				$data['output_bytes']
			);
		}

		exit;
	}

	/**
	 * Send Markdown response headers.
	 *
	 * @param string $url Page URL.
	 * @param string $method Request method.
	 * @param array  $data Result.
	 * @param string $outcome Outcome.
	 * @return bool
	 */
	private function send_headers( $url, $method, $data, $outcome ) {
		if ( headers_sent() ) {
			return false;
		}

		header_remove( 'Content-Length' );
		header_remove( 'Content-Encoding' );
		header_remove( 'Content-Range' );
		header_remove( 'Transfer-Encoding' );
		header_remove( 'ETag' );
		header_remove( 'Last-Modified' );
		header_remove( 'Expires' );
		header_remove( 'Pragma' );

		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );

		if ( ! $this->has_vary_accept() ) {
			header( 'Vary: Accept', false );
		}

		if ( MDGATE_Settings::get( 'content_signal_enabled' ) && ! $this->has_header( 'Content-Signal' ) ) {
			header( 'Content-Signal: ' . $this->safe_header( MDGATE_Settings::get( 'content_signal' ) ) );
		}

		$cache = 'accept' === $method ? 'private, no-store, max-age=0' : 'public, max-age=300';
		header( 'Cache-Control: ' . $cache );
		header( 'X-Mdgate-Outcome: ' . sanitize_key( $outcome ) );
		header( 'X-Mdgate-Source: ' . sanitize_key( $data['source'] ) );
		header( 'X-Markdown-Tokens: ' . MDGATE_Service::tokens( $data['output_bytes'] ) );
		header( 'Link: <' . esc_url_raw( $url ) . '>; rel="canonical"', false );

		status_header( 200 );

		return true;
	}

	/**
	 * Add discovery headers to HTML responses.
	 *
	 * @return void
	 */
	public function html_headers() {
		if ( is_admin() || headers_sent() ) {
			return;
		}

		$url = '';

		if ( is_singular() ) {
			$post = get_queried_object();

			if ( ! $post instanceof WP_Post || ! $this->is_eligible( $post ) ) {
				return;
			}

			$url = self::markdown_url( $post );
		} elseif ( is_home() && 'posts' === get_option( 'show_on_front' ) ) {
			$url = self::home_markdown_url();
		} else {
			return;
		}

		if ( '' === $url ) {
			return;
		}

		if ( ! $this->has_vary_accept() ) {
			header( 'Vary: Accept', false );
		}

		header( 'Link: <' . esc_url_raw( $url ) . '>; rel="alternate"; type="text/markdown"', false );
	}

	/**
	 * Add discovery tags to the head.
	 *
	 * @return void
	 */
	public function head_links() {
		$post    = null;
		$is_home = false;

		if ( is_singular() ) {
			$post = get_queried_object();
		} elseif ( is_front_page() ) {
			$front = (int) get_option( 'page_on_front' );
			if ( $front ) {
				$post = get_post( $front );
			}
		} elseif ( is_home() && 'posts' === get_option( 'show_on_front' ) ) {
			$is_home = true;
		}

		if ( ! $is_home && ( ! $post instanceof WP_Post || ! $this->is_eligible( $post ) ) ) {
			return;
		}

		$url = $is_home ? self::home_markdown_url() : self::markdown_url( $post );

		if ( '' !== $url ) {
			echo '<link rel="alternate" type="text/markdown" href="' . esc_url( $url ) . '" />' . "\n";
		}

		if ( MDGATE_Settings::get( 'search' ) ) {
			$agent = MDGATE_Service::agent_meta();

			echo '<meta name="agent:instructions" content="' . esc_attr( $agent['instructions'] ) . '" />' . "\n";
			echo '<meta name="agent:endpoint" content="' . esc_attr( $agent['endpoint'] ) . '" />' . "\n";
			echo '<meta name="agent:method" content="' . esc_attr( $agent['method'] ) . '" />' . "\n";
			echo '<meta name="agent:documentation" content="' . esc_attr( $agent['documentation'] ) . '" />' . "\n";
		}
	}

	/**
	 * Disable canonical redirects for Markdown routes.
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $requested_url Requested URL.
	 * @return string|false
	 */
	public function canonical_redirect( $redirect_url, $requested_url ) {
		if ( $this->is_md_path() || isset( $_GET['output_format'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route selector.
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Markdown URL for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function markdown_url( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return '';
		}

		if ( ! MDGATE_Settings::get( 'md_urls' ) ) {
			if ( ! MDGATE_Settings::get( 'query_param' ) ) {
				return '';
			}
			return (string) add_query_arg( 'output_format', 'md', get_permalink( $post ) );
		}

		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return home_url( '/index.md' );
		}

		$permalink = get_permalink( $post );

		if ( ! $permalink ) {
			return '';
		}

		$path = wp_parse_url( $permalink, PHP_URL_PATH );

		if ( false !== strpos( $permalink, '?' ) || ( $path && preg_match( '/\.[a-z0-9]{2,5}$/i', $path ) ) ) {
			if ( ! MDGATE_Settings::get( 'query_param' ) ) {
				return '';
			}

			return (string) add_query_arg( 'output_format', 'md', $permalink );
		}

		return untrailingslashit( $permalink ) . '.md';
	}

	/**
	 * Markdown URL for the blog home page.
	 *
	 * @return string
	 */
	public static function home_markdown_url() {
		if ( MDGATE_Settings::get( 'md_urls' ) ) {
			return home_url( '/index.md' );
		}

		if ( MDGATE_Settings::get( 'query_param' ) ) {
			return (string) add_query_arg( 'output_format', 'md', home_url( '/' ) );
		}

		return '';
	}

	/**
	 * Public page URL.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public function page_url( $post ) {
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return home_url( '/' );
		}

		return get_permalink( $post );
	}

	/**
	 * Is this a .md request path?
	 *
	 * @return bool
	 */
	private function is_md_path() {
		return '.md' === substr( $this->path(), -3 );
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
	 * Is this post eligible?
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function is_eligible( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}

		if ( ! in_array( $post->post_type, MDGATE_Settings::enabled_post_types(), true ) ) {
			return false;
		}

		if ( get_post_meta( $post->ID, '_mdgate_disabled', true ) ) {
			return false;
		}

		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post ) ) {
			return false;
		}

		if ( MDGATE_Settings::get( 'honor_noindex' ) && $this->is_noindex( $post ) ) {
			return false;
		}

		if ( $this->is_excluded_path() ) {
			return false;
		}

		return true;
	}

	/**
	 * Is the post marked noindex?
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private function is_noindex( $post ) {
		return MDGATE_Settings::is_noindex( $post->ID );
	}

	/**
	 * Is the current path excluded?
	 *
	 * @return bool
	 */
	private function is_excluded_path() {
		$paths = preg_split( '/\r\n|\r|\n/', (string) MDGATE_Settings::get( 'exclude_paths' ) );
		$path  = $this->path();

		foreach ( (array) $paths as $prefix ) {
			$prefix = trim( $prefix );
			if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Quality-aware Accept parsing.
	 *
	 * @param string $header Accept header.
	 * @return bool
	 */
	public static function accepts_markdown( $header ) {
		if ( '' === trim( (string) $header ) ) {
			return false;
		}

		$markdown = -1.0;
		$html     = -1.0;

		foreach ( explode( ',', (string) $header ) as $part ) {
			$bits  = array_map( 'trim', explode( ';', $part ) );
			$type  = strtolower( $bits[0] );
			$q     = 1.0;

			foreach ( array_slice( $bits, 1 ) as $param ) {
				if ( preg_match( '/^q=([0-9.]+)$/i', $param, $matches ) ) {
					$q = (float) $matches[1];
				}
			}

			if ( 'text/markdown' === $type || 'application/markdown' === $type ) {
				$markdown = max( $markdown, $q );
			} elseif ( 'text/html' === $type || 'application/xhtml+xml' === $type ) {
				$html = max( $html, $q );
			}
		}

		if ( $markdown <= 0 ) {
			return false;
		}

		return $markdown >= $html || $html < 0;
	}

	/**
	 * 404 for Markdown routes.
	 *
	 * @return void
	 */
	private function not_found() {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo "Markdown not found.\n";
		exit;
	}

	/**
	 * Does a response header already exist?
	 *
	 * @param string $name Header name.
	 * @return bool
	 */
	private function has_header( $name ) {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, $name . ':' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Does a Vary header already include Accept?
	 *
	 * @return bool
	 */
	private function has_vary_accept() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'Vary:' ) ) {
				$value = substr( $header, 5 );
				if ( preg_match( '/(^|,)\s*accept\s*(,|$)/i', $value ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Strip CR/LF from a header value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function safe_header( $value ) {
		return trim( str_replace( array( "\r", "\n" ), '', (string) $value ) );
	}
}
