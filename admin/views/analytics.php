<?php
/**
 * Analytics view.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Read-only view included in an admin method.
$days = isset( $_GET['days'] ) && is_numeric( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 7;
$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 7;

$summary  = $admin->analytics_summary( $days );
$daily    = $admin->analytics_daily( $days );
$pages    = $admin->analytics_pages( $days );
$agents   = $admin->analytics_agents( $days );
$outcomes = $admin->analytics_outcomes( $days );

$max_daily = 0;
foreach ( $daily as $row ) {
	$max_daily = max( $max_daily, (int) $row['requests'] );
}
?>

<div class="mdgate-range">
	<?php
	$ranges = array(
		7  => __( '7 days', 'md-for-agents' ),
		30 => __( '30 days', 'md-for-agents' ),
		90 => __( '90 days', 'md-for-agents' ),
	);
	foreach ( $ranges as $value => $label ) :
		?>
		<a class="button <?php echo $days === $value ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'md-for-agents', 'tab' => 'analytics', 'days' => $value ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
	<?php endforeach; ?>
</div>

<div class="mdgate-metrics mdgate-metrics-wide">
	<div class="mdgate-metric">
		<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['requests'] ) ); ?></span>
		<span class="mdgate-metric-label"><?php esc_html_e( 'Markdown requests', 'md-for-agents' ); ?></span>
	</div>
	<div class="mdgate-metric">
		<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['full_rate'], 1 ) . '%' ); ?></span>
		<span class="mdgate-metric-label"><?php esc_html_e( 'Full conversions', 'md-for-agents' ); ?></span>
	</div>
	<div class="mdgate-metric">
		<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['reduction'], 1 ) . '%' ); ?></span>
		<span class="mdgate-metric-label"><?php esc_html_e( 'Token reduction', 'md-for-agents' ); ?></span>
	</div>
	<div class="mdgate-metric">
		<span class="mdgate-metric-value"><?php echo esc_html( number_format_i18n( $summary['saved_tokens'] ) ); ?></span>
		<span class="mdgate-metric-label"><?php esc_html_e( 'Estimated tokens saved', 'md-for-agents' ); ?></span>
	</div>
</div>

<p class="description">
	<?php
	printf(
		/* translators: 1: input tokens, 2: output tokens */
		esc_html__( 'Input tokens: %1$s. Output tokens: %2$s. Estimates use bytes divided by four.', 'md-for-agents' ),
		esc_html( number_format_i18n( $summary['input_tokens'] ) ),
		esc_html( number_format_i18n( $summary['output_tokens'] ) )
	);
	?>
</p>

<div class="mdgate-card">
	<h2><?php esc_html_e( 'Requests over time', 'md-for-agents' ); ?></h2>

	<?php if ( ! $daily ) : ?>
		<p class="description"><?php esc_html_e( 'No Markdown requests recorded yet.', 'md-for-agents' ); ?></p>
	<?php else : ?>
		<table class="mdgate-bars">
			<?php foreach ( $daily as $row ) : ?>
				<?php $width = $max_daily > 0 ? ( (int) $row['requests'] / $max_daily ) * 100 : 0; ?>
				<tr>
					<th scope="row"><?php echo esc_html( date_i18n( 'M j', strtotime( $row['day'] ) ) ); ?></th>
					<td>
						<span class="mdgate-bar" style="width:<?php echo esc_attr( $width ); ?>%"></span>
						<span class="mdgate-bar-value"><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></span>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>
</div>

<div class="mdgate-grid">
	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Top pages', 'md-for-agents' ); ?></h2>
		<?php if ( ! $pages ) : ?>
			<p class="description"><?php esc_html_e( 'Nothing yet.', 'md-for-agents' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Page', 'md-for-agents' ); ?></th><th><?php esc_html_e( 'Requests', 'md-for-agents' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $pages as $row ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( $row['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $row['page_url'], PHP_URL_PATH ) ); ?></a></td>
							<td><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<div class="mdgate-card">
		<h2><?php esc_html_e( 'Top agents', 'md-for-agents' ); ?></h2>
		<?php if ( ! $agents ) : ?>
			<p class="description"><?php esc_html_e( 'Nothing yet.', 'md-for-agents' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'User agent', 'md-for-agents' ); ?></th><th><?php esc_html_e( 'Requests', 'md-for-agents' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $agents as $row ) : ?>
						<tr>
							<td><?php echo esc_html( '' !== $row['user_agent'] ? wp_trim_words( $row['user_agent'], 12, '…' ) : __( 'Unknown', 'md-for-agents' ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</div>

<div class="mdgate-card">
	<h2><?php esc_html_e( 'Outcomes', 'md-for-agents' ); ?></h2>
	<?php if ( ! $outcomes ) : ?>
		<p class="description"><?php esc_html_e( 'Nothing yet.', 'md-for-agents' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Outcome', 'md-for-agents' ); ?></th><th><?php esc_html_e( 'Requests', 'md-for-agents' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $outcomes as $row ) : ?>
					<tr>
						<td><code><?php echo esc_html( $row['outcome'] ); ?></code></td>
						<td><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'Full: no content limits. Partial: truncated or omitted metadata. Completed unknown: direct content fallback. Error: conversion failed.', 'md-for-agents' ); ?></p>
</div>
<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
