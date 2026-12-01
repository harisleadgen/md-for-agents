<?php
/**
 * Markdown export.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a downloadable zip of Markdown files.
 */
class MDGATE_Export {

	/**
	 * Service.
	 *
	 * @var MDGATE_Service
	 */
	private $service;

	/**
	 * llms service.
	 *
	 * @var MDGATE_Llms
	 */
	private $llms;

	/**
	 * Constructor.
	 *
	 * @param MDGATE_Service $service Service.
	 * @param MDGATE_Llms    $llms llms service.
	 */
	public function __construct( $service, $llms ) {
		$this->service = $service;
		$this->llms    = $llms;

		add_action( 'admin_post_mdgate_export', array( $this, 'handle' ) );
	}

	/**
	 * Handle the export request.
	 *
	 * @return void
	 */
	public function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export this site.', 'mdgate' ) );
		}

		check_admin_referer( 'mdgate_export' );

		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'The ZipArchive PHP extension is required for export.', 'mdgate' ) );
		}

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

		$tmp = wp_tempnam( 'mdgate-export.zip' );

		if ( ! $tmp ) {
			wp_die( esc_html__( 'Could not create a temporary file.', 'mdgate' ) );
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Could not create the export archive.', 'mdgate' ) );
		}

		$manifest = array();
		$used     = array();

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, '_mdgate_disabled', true ) || MDGATE_Settings::is_noindex( $post->ID ) ) {
				continue;
			}

			$data = $this->service->markdown( $post );

			if ( empty( $data['markdown'] ) ) {
				continue;
			}

			$slug = $post->post_name ? $post->post_name : 'post-' . $post->ID;
			$file = $post->post_type . '/' . $slug . '.md';

			if ( isset( $used[ $file ] ) ) {
				$file = $post->post_type . '/' . $slug . '-' . $post->ID . '.md';
			}

			$used[ $file ] = true;

			$zip->addFromString( $file, $data['markdown'] );

			$manifest[] = array(
				'url'           => get_permalink( $post ),
				'title'         => get_the_title( $post ),
				'file'          => $file,
				'hash'          => md5( $data['markdown'] ),
				'modified'      => get_post_modified_time( 'c', true, $post ),
				'input_bytes'   => (int) $data['input_bytes'],
				'output_bytes'  => (int) $data['output_bytes'],
				'input_tokens'  => MDGATE_Service::tokens( $data['input_bytes'] ),
				'output_tokens' => MDGATE_Service::tokens( $data['output_bytes'] ),
				'source'        => $data['source'],
				'flags'         => $data['flags'],
			);
		}

		if ( 'posts' === get_option( 'show_on_front' ) ) {
			$home = $this->service->markdown_home();

			if ( ! empty( $home['markdown'] ) ) {
				$zip->addFromString( 'home.md', $home['markdown'] );

				$manifest[] = array(
					'url'           => home_url( '/' ),
					'title'         => get_bloginfo( 'name' ),
					'file'          => 'home.md',
					'hash'          => md5( $home['markdown'] ),
					'modified'      => gmdate( 'c' ),
					'input_bytes'   => (int) $home['input_bytes'],
					'output_bytes'  => (int) $home['output_bytes'],
					'input_tokens'  => MDGATE_Service::tokens( $home['input_bytes'] ),
					'output_tokens' => MDGATE_Service::tokens( $home['output_bytes'] ),
					'source'        => $home['source'],
					'flags'         => $home['flags'],
				);
			}
		}

		if ( MDGATE_Settings::get( 'llms_txt' ) ) {
			$zip->addFromString( 'llms.txt', $this->llms->index() );
		}

		if ( MDGATE_Settings::get( 'llms_full' ) ) {
			$zip->addFromString( 'llms-full.txt', $this->llms->full() );
		}

		$zip->addFromString(
			'manifest.json',
			(string) wp_json_encode(
				array(
					'generated_at' => gmdate( 'c' ),
					'site'         => home_url( '/' ),
					'count'        => count( $manifest ),
					'items'        => $manifest,
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);

		$zip->close();

		$name = sanitize_file_name( get_bloginfo( 'name' ) );
		$name = '' !== $name ? $name : 'site';

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '-markdown.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );

		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		exit;
	}
}
