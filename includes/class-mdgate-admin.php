<?php
/**
 * Admin screens.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu and settings.
 */
class MDGATE_Admin {

	/**
	 * Cache.
	 *
	 * @var MDGATE_Cache
	 */
	private $cache;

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
	 * llms service.
	 *
	 * @var MDGATE_Llms
	 */
	private $llms;

	/**
	 * Constructor.
	 *
	 * @param MDGATE_Cache     $cache Cache.
	 * @param MDGATE_Service   $service Service.
	 * @param MDGATE_Analytics $analytics Analytics.
	 * @param MDGATE_Llms      $llms llms service.
	 */
	public function __construct( $cache, $service, $analytics, $llms ) {
		$this->cache     = $cache;
		$this->service   = $service;
		$this->analytics = $analytics;
		$this->llms      = $llms;

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_mdgate_flush', array( $this, 'flush' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Add the menu.
	 *
	 * @return void
	 */
	public function menu() {
		add_menu_page(
			'.md for Agents',
			'.md for Agents',
			'manage_options',
			'md-for-agents',
			array( $this, 'render' ),
			'dashicons-editor-code',
			80
		);
	}

	/**
	 * Register the settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'md-for-agents',
			MDGATE_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'MDGATE_Settings', 'sanitize' ),
				'default'           => MDGATE_Settings::defaults(),
			)
		);
	}

	/**
	 * Enqueue admin styles.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( 'toplevel_page_md-for-agents' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'mdgate-admin', MDGATE_URL . 'assets/admin.css', array(), MDGATE_VERSION );
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab and notice filters.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$tab = in_array( $tab, array( 'overview', 'settings', 'analytics', 'tools' ), true ) ? $tab : 'overview';

		if ( isset( $_GET['mdgate_notice'] ) && is_string( $_GET['mdgate_notice'] ) && 'flushed' === sanitize_key( wp_unslash( $_GET['mdgate_notice'] ) ) ) {
			add_settings_error( 'md-for-agents', 'mdgate_flushed', __( 'Markdown cache cleared.', 'md-for-agents' ), 'success' );
		}

		if ( isset( $_GET['settings-updated'] ) ) {
			add_settings_error( 'md-for-agents', 'mdgate_updated', __( 'Settings saved.', 'md-for-agents' ), 'success' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$admin = $this;

		echo '<div class="wrap mdgate-wrap">';
		echo '<h1>.md for Agents</h1>';
		echo '<p class="mdgate-tagline">' . esc_html__( 'Agent-ready Markdown for your WordPress content.', 'md-for-agents' ) . '</p>';

		settings_errors( 'md-for-agents' );

		echo '<nav class="nav-tab-wrapper mdgate-tabs">';
		$tabs = array(
			'overview'  => __( 'Overview', 'md-for-agents' ),
			'settings'  => __( 'Settings', 'md-for-agents' ),
			'analytics' => __( 'Analytics', 'md-for-agents' ),
			'tools'     => __( 'Tools', 'md-for-agents' ),
		);
		foreach ( $tabs as $slug => $label ) {
			$url = add_query_arg(
				array(
					'page' => 'md-for-agents',
					'tab'  => $slug,
				),
				admin_url( 'admin.php' )
			);
			printf(
				'<a class="nav-tab %1$s" href="%2$s">%3$s</a>',
				esc_attr( $tab === $slug ? 'nav-tab-active' : '' ),
				esc_url( $url ),
				esc_html( $label )
			);
		}
		echo '</nav>';

		$view = MDGATE_DIR . 'admin/views/' . $tab . '.php';

		if ( file_exists( $view ) ) {
			include $view;
		}

		echo '</div>';
	}

	/**
	 * Clear the Markdown cache.
	 *
	 * @return void
	 */
	public function flush() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'md-for-agents' ) );
		}

		check_admin_referer( 'mdgate_flush' );

		$this->cache->flush_all();
		$this->llms->invalidate();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'md-for-agents',
					'tab'           => 'tools',
					'mdgate_notice' => 'flushed',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Add suggested privacy policy text.
	 *
	 * @return void
	 */
	public function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( '.md for Agents stores aggregated request analytics in a custom database table: the page URL, user agent, conversion outcome, content-limit flags, request count, and estimated input and output tokens.', 'md-for-agents' ) . '</p>';
		$content .= '<p>' . esc_html__( 'It does not store IP addresses, cookies, page content, or credentials. The default retention is 90 days and can be changed in settings.', 'md-for-agents' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The public search endpoint caches query results for one hour. A rate limiter stores a salted hash of the visitor IP address for one minute.', 'md-for-agents' ) . '</p>';
		$content .= '<p>' . esc_html__( 'No data is sent to third parties.', 'md-for-agents' ) . '</p>';

		wp_add_privacy_policy_content( '.md for Agents', wp_kses_post( $content ) );
	}

	/**
	 * Register the per-post meta box.
	 *
	 * @return void
	 */
	public function meta_box() {
		foreach ( MDGATE_Settings::enabled_post_types() as $type ) {
			add_meta_box(
				'md-for-agents',
				'md-for-agents',
				array( $this, 'render_meta_box' ),
				$type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the per-post meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'mdgate_post', 'mdgate_post_nonce' );

		$disabled = get_post_meta( $post->ID, '_mdgate_disabled', true );
		?>
		<p>
			<label>
				<input type="checkbox" name="mdgate_disabled" value="1" <?php checked( $disabled, '1' ); ?> />
				<?php esc_html_e( 'Disable Markdown for this content', 'md-for-agents' ); ?>
			</label>
		</p>
		<p class="description"><?php esc_html_e( 'The normal HTML page stays available.', 'md-for-agents' ); ?></p>
		<?php
	}

	/**
	 * Save the per-post opt-out.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['mdgate_post_nonce'] ) || ! is_string( $_POST['mdgate_post_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mdgate_post_nonce'] ) ), 'mdgate_post' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['mdgate_disabled'] ) && is_string( $_POST['mdgate_disabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['mdgate_disabled'] ) ) ) {
			update_post_meta( $post_id, '_mdgate_disabled', '1' );
		} else {
			delete_post_meta( $post_id, '_mdgate_disabled' );
		}

		$this->cache->invalidate( $post_id );
	}

	/**
	 * Latest enabled post for sample links.
	 *
	 * @return WP_Post|null
	 */
	public function sample_post() {
		$posts = get_posts(
			array(
				'post_type'      => MDGATE_Settings::enabled_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'has_password'   => false,
			)
		);

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_mdgate_disabled', true ) ) {
				continue;
			}
			if ( MDGATE_Settings::is_noindex( $post->ID ) ) {
				continue;
			}
			return $post;
		}

		return null;
	}

	/**
	 * Markdown URL helper for views.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public function markdown_url( $post ) {
		return MDGATE_Endpoints::markdown_url( $post );
	}

	/**
	 * Analytics summary for views.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function analytics_summary( $days ) {
		return $this->analytics->summary( $days );
	}

	/**
	 * Daily analytics for views.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function analytics_daily( $days ) {
		return $this->analytics->daily( $days );
	}

	/**
	 * Top pages for views.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function analytics_pages( $days ) {
		return $this->analytics->top_pages( $days );
	}

	/**
	 * Top agents for views.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function analytics_agents( $days ) {
		return $this->analytics->top_agents( $days );
	}

	/**
	 * Outcomes for views.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function analytics_outcomes( $days ) {
		return $this->analytics->outcomes( $days );
	}
}
