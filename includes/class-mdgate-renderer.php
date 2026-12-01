<?php
/**
 * Rendered-page capture.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches the public page and falls back to direct content rendering.
 */
class MDGATE_Renderer {

	/**
	 * Render a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array{html:string,source:string,error:string}
	 */
	public function render( $post ) {
		if ( 'direct' === MDGATE_Settings::get( 'render_method' ) ) {
			return $this->direct( $post, 'forced_direct' );
		}

		$loopback = $this->fetch( $this->url_for( $post ) );

		if ( '' !== $loopback['html'] ) {
			return $loopback;
		}

		return $this->direct( $post, $loopback['error'] );
	}

	/**
	 * Render the blog home page.
	 *
	 * @return array{html:string,source:string,error:string}
	 */
	public function render_home() {
		if ( 'direct' === MDGATE_Settings::get( 'render_method' ) ) {
			return $this->direct_home( 'forced_direct' );
		}

		$loopback = $this->fetch( home_url( '/' ) );

		if ( '' !== $loopback['html'] ) {
			return $loopback;
		}

		return $this->direct_home( $loopback['error'] );
	}

	/**
	 * Public URL for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public function url_for( $post ) {
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return home_url( '/' );
		}

		$url = get_permalink( $post );

		return $url ? $url : home_url( '/' );
	}

	/**
	 * Fetch the page over HTTP.
	 *
	 * @param string $url URL.
	 * @return array{html:string,source:string,error:string}
	 */
	public function fetch( $url ) {
		$args = array(
			'timeout'     => 5,
			'redirection' => 2,
			'sslverify'   => (bool) apply_filters( 'mdgate_sslverify', true ),
			'cookies'     => array(),
			'headers'     => array(
				'Accept'          => 'text/html,application/xhtml+xml',
				'X-Mdgate-Render' => '1',
				'User-Agent'      => 'md-for-agents/' . MDGATE_VERSION . '; ' . home_url( '/' ),
			),
		);

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'html'   => '',
				'source' => 'loopback',
				'error'  => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );

		if ( 200 !== $code ) {
			return array(
				'html'   => '',
				'source' => 'loopback',
				'error'  => 'HTTP ' . $code,
			);
		}

		if ( false === stripos( $type, 'text/html' ) ) {
			return array(
				'html'   => '',
				'source' => 'loopback',
				'error'  => 'Not HTML: ' . $type,
			);
		}

		$html = (string) wp_remote_retrieve_body( $response );

		if ( '' === trim( $html ) ) {
			return array(
				'html'   => '',
				'source' => 'loopback',
				'error'  => 'Empty response',
			);
		}

		return array(
			'html'   => $html,
			'source' => 'loopback',
			'error'  => '',
		);
	}

	/**
	 * Build a simple home page when loopback is unavailable.
	 *
	 * @param string $reason Fallback reason.
	 * @return array{html:string,source:string,error:string}
	 */
	private function direct_home( $reason ) {
		$title = get_bloginfo( 'name' );
		$desc  = get_bloginfo( 'description' );
		$posts = get_posts(
			array(
				'post_type'      => MDGATE_Settings::enabled_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'has_password'   => false,
			)
		);

		$html  = '<!doctype html><html><head><meta charset="utf-8">';
		$html .= '<title>' . esc_html( $title ) . '</title>';
		$html .= '<meta name="description" content="' . esc_attr( $desc ) . '">';
		$html .= '</head><body><main><h1>' . esc_html( $title ) . '</h1>';

		if ( '' !== $desc ) {
			$html .= '<p>' . esc_html( $desc ) . '</p>';
		}

		if ( $posts ) {
			$html .= '<ul>';

			foreach ( $posts as $item ) {
				$html .= '<li><a href="' . esc_url( get_permalink( $item ) ) . '">' . esc_html( get_the_title( $item ) ) . '</a> ';
				$html .= '<time>' . esc_html( get_the_date( get_option( 'date_format' ), $item ) ) . '</time></li>';
			}

			$html .= '</ul>';
		}

		$html .= '</main></body></html>';

		return array(
			'html'   => $html,
			'source' => 'direct',
			'error'  => (string) $reason,
		);
	}

	/**
	 * Build HTML from post content.
	 *
	 * @param WP_Post $source_post Post.
	 * @param string  $reason Fallback reason.
	 * @return array{html:string,source:string,error:string}
	 */
	private function direct( $source_post, $reason ) {
		global $post;

		$original = $post;
		$post     = get_post( $source_post->ID ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		if ( ! $post ) {
			return array(
				'html'   => '',
				'source' => 'direct',
				'error'  => 'Missing post',
			);
		}

		setup_postdata( $post );

		$title   = get_the_title( $post );
		$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core content filter.
		$excerpt = get_the_excerpt( $post );
		$image   = get_the_post_thumbnail_url( $post, 'full' );

		if ( '' === $excerpt ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( $content ), 30, '…' );
		}

		$html  = '<!doctype html><html><head><meta charset="utf-8">';
		$html .= '<title>' . esc_html( $title ) . '</title>';
		$html .= '<meta name="description" content="' . esc_attr( $excerpt ) . '">';
		$html .= '<meta property="og:title" content="' . esc_attr( $title ) . '">';
		$html .= '<meta property="og:description" content="' . esc_attr( $excerpt ) . '">';

		if ( $image ) {
			$html .= '<meta property="og:image" content="' . esc_url( $image ) . '">';
		}

		$html .= '</head><body><article><h1>' . esc_html( $title ) . '</h1>';
		$html .= $content;
		$html .= '</article></body></html>';

		wp_reset_postdata();

		$post = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		return array(
			'html'   => $html,
			'source' => 'direct',
			'error'  => (string) $reason,
		);
	}
}
