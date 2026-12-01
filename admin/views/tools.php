<?php
/**
 * Tools view.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="mdgate-grid">
	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Export the site as Markdown', 'md-for-agents' ); ?></h2>
		<p><?php esc_html_e( 'Build a zip with up to 500 public posts or pages, plus llms.txt, llms-full.txt and a manifest.', 'md-for-agents' ); ?></p>
		<p class="description"><?php esc_html_e( 'The export is capped at 500 items per run. It uses the cached Markdown where available.', 'md-for-agents' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mdgate_export" />
			<?php wp_nonce_field( 'mdgate_export' ); ?>
			<?php submit_button( __( 'Download Markdown zip', 'md-for-agents' ), 'primary', 'submit', false ); ?>
		</form>
	</div>

	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Clear cached Markdown', 'md-for-agents' ); ?></h2>
		<p><?php esc_html_e( 'The cache is cleared automatically when a post is saved. Use this after changing a theme, menu or page builder layout.', 'md-for-agents' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mdgate_flush" />
			<?php wp_nonce_field( 'mdgate_flush' ); ?>
			<?php submit_button( __( 'Clear Markdown cache', 'md-for-agents' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
</div>

<div class="mdgate-card">
	<h2><?php esc_html_e( 'Privacy and external services', 'md-for-agents' ); ?></h2>
	<ul class="mdgate-list">
		<li><?php esc_html_e( 'No external services, API keys or telemetry.', 'md-for-agents' ); ?></li>
		<li><?php esc_html_e( 'Analytics stores page URL, user agent, outcome and token estimates. It does not store IP addresses, cookies or content.', 'md-for-agents' ); ?></li>
		<li><?php esc_html_e( 'The public search endpoint is rate-limited and cached for one hour.', 'md-for-agents' ); ?></li>
		<li><?php esc_html_e( 'No content is sent anywhere outside this site.', 'md-for-agents' ); ?></li>
	</ul>
</div>
