<?php
/**
 * Plugin settings.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings repository.
 */
class MDGATE_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'mdgate_settings';

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'               => 1,
			'post_types'            => array( 'post', 'page' ),
			'md_urls'               => 1,
			'query_param'           => 1,
			'accept'                => 1,
			'strict_frontmatter'    => 0,
			'preserve_jsonld'       => 1,
			'content_signal_enabled' => 1,
			'content_signal'        => 'ai-train=yes, search=yes, ai-input=yes',
			'max_bytes'             => 6291456,
			'cache_ttl'             => 43200,
			'exclude_paths'         => '',
			'honor_noindex'         => 1,
			'analytics'             => 1,
			'analytics_sample'      => 100,
			'analytics_retention'   => 90,
			'search'                => 1,
			'search_limit'          => 10,
			'llms_txt'              => 1,
			'llms_full'             => 0,
			'render_method'         => 'loopback',
			'delete_data'           => 0,
		);
	}

	/**
	 * Install defaults on activation.
	 *
	 * @return void
	 */
	public static function install_defaults() {
		$current = get_option( self::OPTION, null );

		if ( ! is_array( $current ) ) {
			add_option( self::OPTION, self::defaults() );
			return;
		}

		update_option( self::OPTION, wp_parse_args( $current, self::defaults() ) );
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}

		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Public post types that can be exposed.
	 *
	 * @return array
	 */
	public static function available_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$out   = array();

		foreach ( $types as $type ) {
			if ( in_array( $type->name, array( 'attachment', 'revision', 'nav_menu_item' ), true ) ) {
				continue;
			}
			$out[ $type->name ] = $type->labels->name;
		}

		return $out;
	}

	/**
	 * Enabled post types.
	 *
	 * @return array
	 */
	public static function enabled_post_types() {
		$available = array_keys( self::available_post_types() );
		$enabled   = (array) self::get( 'post_types' );

		return array_values( array_intersect( $enabled, $available ) );
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		$booleans = array(
			'enabled',
			'md_urls',
			'query_param',
			'accept',
			'strict_frontmatter',
			'preserve_jsonld',
			'content_signal_enabled',
			'honor_noindex',
			'analytics',
			'search',
			'llms_txt',
			'llms_full',
			'delete_data',
		);

		foreach ( $booleans as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$available     = array_keys( self::available_post_types() );
		$post_types    = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : array();
		$post_types    = array_filter( $post_types, 'is_string' );
		$post_types    = array_map( 'sanitize_key', $post_types );
		$out['post_types'] = array_values( array_intersect( $post_types, $available ) );

		$out['content_signal'] = isset( $input['content_signal'] ) && is_string( $input['content_signal'] )
			? sanitize_text_field( $input['content_signal'] )
			: $defaults['content_signal'];

		if ( '' === $out['content_signal'] ) {
			$out['content_signal'] = $defaults['content_signal'];
		}

		$out['max_bytes'] = isset( $input['max_bytes'] ) && is_numeric( $input['max_bytes'] ) ? absint( $input['max_bytes'] ) : $defaults['max_bytes'];
		$out['max_bytes'] = max( 1024, min( 6291456, $out['max_bytes'] ) );

		$out['cache_ttl'] = isset( $input['cache_ttl'] ) && is_numeric( $input['cache_ttl'] ) ? absint( $input['cache_ttl'] ) : $defaults['cache_ttl'];
		$out['cache_ttl'] = min( 604800, $out['cache_ttl'] );

		$out['exclude_paths'] = isset( $input['exclude_paths'] ) && is_string( $input['exclude_paths'] )
			? sanitize_textarea_field( $input['exclude_paths'] )
			: '';

		$out['analytics_sample'] = isset( $input['analytics_sample'] ) && is_numeric( $input['analytics_sample'] ) ? absint( $input['analytics_sample'] ) : 100;
		$out['analytics_sample'] = max( 1, min( 100, $out['analytics_sample'] ) );

		$retention = isset( $input['analytics_retention'] ) && is_numeric( $input['analytics_retention'] ) ? absint( $input['analytics_retention'] ) : 90;
		if ( ! in_array( $retention, array( 0, 30, 90, 180, 365 ), true ) ) {
			$retention = 90;
		}
		$out['analytics_retention'] = $retention;

		$out['search_limit'] = isset( $input['search_limit'] ) && is_numeric( $input['search_limit'] ) ? absint( $input['search_limit'] ) : 10;
		$out['search_limit'] = max( 1, min( 50, $out['search_limit'] ) );

		$method               = isset( $input['render_method'] ) && is_string( $input['render_method'] ) ? sanitize_key( $input['render_method'] ) : 'loopback';
		$out['render_method'] = in_array( $method, array( 'loopback', 'direct' ), true ) ? $method : 'loopback';

		self::$cache = null;

		return wp_parse_args( $out, $defaults );
	}

	/**
	 * Is a post eligible for public Markdown surfaces?
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_post_eligible( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}

		if ( ! in_array( $post->post_type, self::enabled_post_types(), true ) ) {
			return false;
		}

		if ( get_post_meta( $post->ID, '_mdgate_disabled', true ) ) {
			return false;
		}

		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post ) ) {
			return false;
		}

		if ( self::get( 'honor_noindex' ) && self::is_noindex( $post->ID ) ) {
			return false;
		}

		$url = get_permalink( $post );

		return ! ( $url && self::is_excluded_url( $url ) );
	}

	/**
	 * Is a URL path excluded by the path-prefix setting?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_excluded_url( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			$path = '/';
		}

		$paths = preg_split( '/\r\n|\r|\n/', (string) self::get( 'exclude_paths' ) );

		foreach ( (array) $paths as $prefix ) {
			$prefix = trim( $prefix );
			if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is a post marked noindex by a supported SEO plugin?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( $post_id ) {
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}

		$rank = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_string( $rank ) ) {
			$rank = maybe_unserialize( $rank );
		}
		if ( is_array( $rank ) && in_array( 'noindex', $rank, true ) ) {
			return true;
		}

		if ( get_post_meta( $post_id, '_aioseo_robots_noindex', true ) ) {
			return true;
		}

		if ( 'no' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
			return true;
		}

		return false;
	}
}
