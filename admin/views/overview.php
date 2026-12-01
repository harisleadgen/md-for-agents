<?php
/**
 * Overview view.
 *
 * @package mdgate
 * @var MDGATE_Admin $admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in an admin method.
$sample  = $admin->sample_post();
$summary = $admin->analytics_summary( 7 );
$enabled = (bool) MDGATE_Settings::get( 'enabled' );
?>

<div class="mdgate-grid">
	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Status', 'md-for-agents' ); ?></h2>
		<p>
			<span class="mdgate-status <?php echo $enabled ? 'is-on' : 'is-off'; ?>"></span>
			<?php echo $enabled ? esc_html__( 'Markdown delivery is on', 'md-for-agents' ) : esc_html__( 'Markdown delivery is off', 'md-for-agents' ); ?>
		</p>

		<?php if ( $sample ) : ?>
			<p class="mdgate-label"><?php esc_html_e( 'Sample Markdown URL', 'md-for-agents' ); ?></p>
			<p><a href="<?php echo esc_url( $admin->markdown_url( $sample ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $admin->markdown_url( $sample ) ); ?></a></p>
			<p class="description"><?php echo esc_html( get_the_title( $sample ) ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Publish a post or page to see a sample URL.', 'md-for-agents' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Agent discovery', 'md-for-agents' ); ?></h2>
		<p class="mdgate-label"><?php esc_html_e( 'Search endpoint', 'md-for-agents' ); ?></p>
		<p><code><?php echo esc_html( home_url( '/.well-known/search?q=your+query' ) ); ?></code></p>

		<p class="mdgate-label"><?php esc_html_e( 'llms.txt', 'md-for-agents' ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/llms.txt' ) ); ?></a></p>

		<p class="description"><?php esc_html_e( 'Agents can discover the search endpoint and Markdown URLs from the page head and headers.', 'md-for-agents' ); ?></p>
	</div>
</div>

<div class="mdgate-grid">
	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Last 7 days', 'md-for-agents' ); ?></h2>
		<div class="mdgate-metrics">
			<div class="mdgate-metric">
				<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['requests'] ) ); ?></span>
				<span class="mdgate-metric-label"><?php esc_html_e( 'Requests', 'md-for-agents' ); ?></span>
			</div>
			<div class="mdgate-metric">
				<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['full_rate'], 1 ) . '%' ); ?></span>
				<span class="mdgate-metric-label"><?php esc_html_e( 'Full conversions', 'md-for-agents' ); ?></span>
			</div>
			<div class="mdgate-metric">
				<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['reduction'], 1 ) . '%' ); ?></span>
				<span class="mdgate-metric-label"><?php esc_html_e( 'Token reduction', 'md-for-agents' ); ?></span>
			</div>
		</div>
		<p><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'md-for-agents', 'tab' => 'analytics' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'View analytics', 'md-for-agents' ); ?></a></p>
	</div>

	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Quick start', 'md-for-agents' ); ?></h2>
		<ol class="mdgate-list">
			<li><?php esc_html_e( 'Open any published post and append .md to its URL.', 'md-for-agents' ); ?></li>
			<li><?php esc_html_e( 'Or request it with Accept: text/markdown.', 'md-for-agents' ); ?></li>
			<li><?php esc_html_e( 'Use Tools to export up to 500 posts as Markdown.', 'md-for-agents' ); ?></li>
		</ol>
		<p>
			<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'md-for-agents', 'tab' => 'settings' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Settings', 'md-for-agents' ); ?></a>
			<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'md-for-agents', 'tab' => 'tools' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Tools', 'md-for-agents' ); ?></a>
		</p>
	</div>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
