<?php
/**
 * Markdown generation service.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ties the renderer, converter and cache together.
 */
class MDGATE_Service {

	/**
	 * Cache.
	 *
	 * @var MDGATE_Cache
	 */
	private $cache;

	/**
	 * Renderer.
	 *
	 * @var MDGATE_Renderer
	 */
	private $renderer;

	/**
	 * Constructor.
	 *
	 * @param MDGATE_Cache    $cache Cache.
	 * @param MDGATE_Renderer $renderer Renderer.
	 */
	public function __construct( $cache, $renderer ) {
		$this->cache    = $cache;
		$this->renderer = $renderer;
	}

	/**
	 * Get Markdown for a post.
	 *
	 * @param WP_Post $post Post.
	 * @param bool    $force Bypass cache.
	 * @return array
	 */
	public function markdown( $post, $force = false ) {
		if ( ! $force ) {
			$cached = $this->cache->get( $post->ID );
			if ( $cached ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$render = $this->renderer->render( $post );

		$args = array(
			'url'                => $this->renderer->url_for( $post ),
			'title'              => get_the_title( $post ),
			'description'        => $this->description( $post ),
			'image'              => get_the_post_thumbnail_url( $post, 'full' ),
			'strict_frontmatter' => (bool) MDGATE_Settings::get( 'strict_frontmatter' ),
			'preserve_jsonld'    => (bool) MDGATE_Settings::get( 'preserve_jsonld' ),
			'max_bytes'          => (int) MDGATE_Settings::get( 'max_bytes' ),
			'agent'              => MDGATE_Settings::get( 'search' ) ? self::agent_meta() : array(),
		);

		$converted = MDGATE_Converter::convert( $render['html'], $args );
		$flags     = $converted['flags'];

		if ( 'direct' === $render['source'] ) {
			$flags[] = 'render_fallback';
		}
		if ( '' !== $render['error'] && 'forced_direct' !== $render['error'] ) {
			$flags[] = 'render_error';
		}

		$data = array(
			'markdown'      => $converted['markdown'],
			'frontmatter'   => $converted['frontmatter'],
			'jsonld'        => $converted['jsonld'],
			'flags'         => array_values( array_unique( $flags ) ),
			'input_bytes'   => $converted['input_bytes'],
			'output_bytes'  => $converted['output_bytes'],
			'source'        => $render['source'],
			'error'         => $render['error'],
			'generated_at'  => time(),
			'version'       => MDGATE_VERSION,
			'settings_hash' => $this->cache->settings_hash(),
			'modified'      => (int) get_post_modified_time( 'U', true, $post->ID ),
			'cached'        => false,
		);

		if ( '' !== trim( $data['markdown'] ) ) {
			$this->cache->set( $post->ID, $data );
		}

		return $data;
	}

	/**
	 * Get Markdown for the blog home page.
	 *
	 * @return array
	 */
	public function markdown_home() {
		$cached = get_transient( 'mdgate_home_markdown' );

		if (
			is_array( $cached ) &&
			! empty( $cached['markdown'] ) &&
			isset( $cached['version'], $cached['settings_hash'] ) &&
			MDGATE_VERSION === $cached['version'] &&
			$this->cache->settings_hash() === $cached['settings_hash']
		) {
			$cached['cached'] = true;
			return $cached;
		}

		$render = $this->home_listing();

		$args = array(
			'url'                => home_url( '/' ),
			'title'              => get_bloginfo( 'name' ),
			'description'        => get_bloginfo( 'description' ),
			'image'              => get_site_icon_url() ? get_site_icon_url() : '',
			'strict_frontmatter' => (bool) MDGATE_Settings::get( 'strict_frontmatter' ),
			'preserve_jsonld'    => (bool) MDGATE_Settings::get( 'preserve_jsonld' ),
			'max_bytes'          => (int) MDGATE_Settings::get( 'max_bytes' ),
			'agent'              => MDGATE_Settings::get( 'search' ) ? self::agent_meta() : array(),
			'home'               => true,
		);

		$converted = MDGATE_Converter::convert( $render['html'], $args );
		$flags     = $converted['flags'];

		if ( 'direct' === $render['source'] ) {
			$flags[] = 'render_fallback';
		}
		if ( '' !== $render['error'] && 'forced_direct' !== $render['error'] ) {
			$flags[] = 'render_error';
		}

		$data = array(
			'markdown'      => $converted['markdown'],
			'frontmatter'   => $converted['frontmatter'],
			'jsonld'        => $converted['jsonld'],
			'flags'         => array_values( array_unique( $flags ) ),
			'input_bytes'   => $converted['input_bytes'],
			'output_bytes'  => $converted['output_bytes'],
			'source'        => $render['source'],
			'error'         => $render['error'],
			'generated_at'  => time(),
			'version'       => MDGATE_VERSION,
			'settings_hash' => $this->cache->settings_hash(),
			'cached'        => false,
		);

		if ( '' !== trim( $data['markdown'] ) ) {
			$ttl = (int) MDGATE_Settings::get( 'cache_ttl' );
			set_transient( 'mdgate_home_markdown', $data, $ttl > 0 ? $ttl : DAY_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Build the blog home listing from eligible posts.
	 *
	 * @return array{html:string,source:string,error:string}
	 */
	private function home_listing() {
		$post_types = apply_filters( 'mdgate_home_post_types', array( 'post' ) );

		$posts = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'has_password'   => false,
			)
		);

		$items = array();

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_mdgate_disabled', true ) ) {
				continue;
			}
			if ( MDGATE_Settings::is_noindex( $post->ID ) ) {
				continue;
			}

			$url = MDGATE_Endpoints::markdown_url( $post );
			if ( '' === $url ) {
				$url = get_permalink( $post );
			}

			$items[] = '<li><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $post ) ) . '</a> — ' . esc_html( $this->description( $post ) ) . '</li>';
		}

		$title = get_bloginfo( 'name' );
		$desc  = get_bloginfo( 'description' );

		$html  = '<!doctype html><html><head><meta charset="utf-8">';
		$html .= '<title>' . esc_html( $title ) . '</title>';

		if ( '' !== $desc ) {
			$html .= '<meta name="description" content="' . esc_attr( $desc ) . '">';
		}

		$html .= '</head><body><main><h1>' . esc_html( $title ) . '</h1>';

		if ( '' !== $desc ) {
			$html .= '<p>' . esc_html( $desc ) . '</p>';
		}

		$html .= '<h2>Latest posts</h2>';

		if ( $items ) {
			$html .= '<ul>' . implode( '', $items ) . '</ul>';
		} else {
			$html .= '<p>No posts yet.</p>';
		}

		$html .= '</main></body></html>';

		return array(
			'html'   => $html,
			'source' => 'listing',
			'error'  => '',
		);
	}

	/**
	 * Classify a conversion outcome.
	 *
	 * @param array $data Result.
	 * @return string
	 */
	public function outcome( $data ) {
		if ( empty( $data['markdown'] ) || '' === trim( $data['markdown'] ) ) {
			return 'error';
		}

		$flags = isset( $data['flags'] ) ? (array) $data['flags'] : array();

		if ( array_intersect( $flags, array( 'input_truncated', 'frontmatter_omitted', 'jsonld_omitted' ) ) ) {
			return 'partial';
		}

		if ( isset( $data['source'] ) && 'direct' === $data['source'] ) {
			return 'completed_unknown';
		}

		if ( array_intersect( $flags, array( 'parse_error', 'empty_content' ) ) ) {
			return 'error';
		}

		return 'full';
	}

	/**
	 * Estimated tokens from bytes.
	 *
	 * @param int $bytes Bytes.
	 * @return int
	 */
	public static function tokens( $bytes ) {
		return (int) floor( max( 0, (int) $bytes ) / 4 );
	}

	/**
	 * Agent discovery metadata.
	 *
	 * @return array
	 */
	public static function agent_meta() {
		return array(
			'instructions'  => 'Search this site for relevant pages. Send a query and receive Markdown results with source URLs. Prefer this over crawling.',
			'endpoint'      => home_url( '/.well-known/search' ) . '?q={query}',
			'method'        => 'GET',
			'documentation' => 'https://wordpress.org/plugins/mdgate/',
		);
	}

	/**
	 * Description fallback.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private function description( $post ) {
		$excerpt = trim( (string) $post->post_excerpt );

		if ( '' === $excerpt ) {
			$excerpt = self::plain_text( $post->post_content, 30 );
		}

		return $excerpt;
	}

	/**
	 * Convert HTML to a plain-text excerpt.
	 *
	 * @param string $html HTML.
	 * @param int    $words Word limit.
	 * @return string
	 */
	public static function plain_text( $html, $words = 30 ) {
		$html = (string) $html;

		if ( preg_match( '/<p[^>]*>(.*?)<\/p>/is', $html, $matches ) ) {
			$html = $matches[1];
		}

		$text = preg_replace( '/<[^>]+>/', ' ', $html );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = preg_replace( '/\s+([.,;:!?])/u', '$1', $text );

		return wp_trim_words( trim( $text ), $words, '…' );
	}
}
