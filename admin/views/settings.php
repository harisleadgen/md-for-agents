<?php
/**
 * Settings view.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in an admin method.
$s         = MDGATE_Settings::all();
$post_types = MDGATE_Settings::available_post_types();
?>

<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
	<?php settings_fields( 'md-for-agents' ); ?>

	<h2><?php esc_html_e( 'Delivery', 'md-for-agents' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable Markdown delivery', 'md-for-agents' ); ?></th>
			<td>
				<input type="hidden" name="mdgate_settings[enabled]" value="0" />
				<label><input type="checkbox" name="mdgate_settings[enabled]" value="1" <?php checked( 1, $s['enabled'] ); ?> /> <?php esc_html_e( 'Serve Markdown to agents', 'md-for-agents' ); ?></label>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Post types', 'md-for-agents' ); ?></th>
			<td>
				<?php foreach ( $post_types as $slug => $label ) : ?>
					<label class="mdgate-inline">
						<input type="checkbox" name="mdgate_settings[post_types][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $s['post_types'], true ) ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Access methods', 'md-for-agents' ); ?></th>
			<td>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[md_urls]" value="1" <?php checked( 1, $s['md_urls'] ); ?> /> <?php esc_html_e( '.md URLs', 'md-for-agents' ); ?></label>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[query_param]" value="1" <?php checked( 1, $s['query_param'] ); ?> /> <?php esc_html_e( '?output_format=md', 'md-for-agents' ); ?></label>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[accept]" value="1" <?php checked( 1, $s['accept'] ); ?> /> <?php esc_html_e( 'Accept: text/markdown', 'md-for-agents' ); ?></label>
				<p class="description"><?php esc_html_e( 'If a page cache serves HTML before WordPress runs, use the .md or query URL. Those are separate cache entries.', 'md-for-agents' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Rendering', 'md-for-agents' ); ?></th>
			<td>
				<select name="mdgate_settings[render_method]">
					<option value="loopback" <?php selected( 'loopback', $s['render_method'] ); ?>><?php esc_html_e( 'Rendered page (loopback)', 'md-for-agents' ); ?></option>
					<option value="direct" <?php selected( 'direct', $s['render_method'] ); ?>><?php esc_html_e( 'Post content only', 'md-for-agents' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'Rendered page captures the theme and page builders. Post content is faster but may miss builder output.', 'md-for-agents' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Output', 'md-for-agents' ); ?></th>
			<td>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[strict_frontmatter]" value="1" <?php checked( 1, $s['strict_frontmatter'] ); ?> /> <?php esc_html_e( 'Strict meta-only front matter', 'md-for-agents' ); ?></label>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[preserve_jsonld]" value="1" <?php checked( 1, $s['preserve_jsonld'] ); ?> /> <?php esc_html_e( 'Preserve JSON-LD', 'md-for-agents' ); ?></label>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[honor_noindex]" value="1" <?php checked( 1, $s['honor_noindex'] ); ?> /> <?php esc_html_e( 'Honor noindex', 'md-for-agents' ); ?></label>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Content-Signal', 'md-for-agents' ); ?></th>
			<td>
				<input type="hidden" name="mdgate_settings[content_signal_enabled]" value="0" />
				<label><input type="checkbox" name="mdgate_settings[content_signal_enabled]" value="1" <?php checked( 1, $s['content_signal_enabled'] ); ?> /> <?php esc_html_e( 'Send Content-Signal', 'md-for-agents' ); ?></label>
				<p><input type="text" class="regular-text" name="mdgate_settings[content_signal]" value="<?php echo esc_attr( $s['content_signal'] ); ?>" /></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Limits and cache', 'md-for-agents' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="mdgate-max-bytes"><?php esc_html_e( 'Maximum HTML size', 'md-for-agents' ); ?></label></th>
			<td>
				<input id="mdgate-max-bytes" type="number" min="1024" max="6291456" step="1024" name="mdgate_settings[max_bytes]" value="<?php echo esc_attr( $s['max_bytes'] ); ?>" />
				<p class="description"><?php esc_html_e( 'Bytes. Default 6 MiB. Larger pages are truncated and marked partial.', 'md-for-agents' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="mdgate-cache-ttl"><?php esc_html_e( 'Cache lifetime', 'md-for-agents' ); ?></label></th>
			<td>
				<input id="mdgate-cache-ttl" type="number" min="0" max="604800" step="60" name="mdgate_settings[cache_ttl]" value="<?php echo esc_attr( $s['cache_ttl'] ); ?>" />
				<p class="description"><?php esc_html_e( 'Seconds. Cache is also cleared when a post is saved.', 'md-for-agents' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="mdgate-exclude"><?php esc_html_e( 'Excluded paths', 'md-for-agents' ); ?></label></th>
			<td>
				<textarea id="mdgate-exclude" class="large-text code" rows="4" name="mdgate_settings[exclude_paths]"><?php echo esc_textarea( $s['exclude_paths'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One path prefix per line, for example /account/ or /private/.', 'md-for-agents' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Agent search', 'md-for-agents' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Search endpoint', 'md-for-agents' ); ?></th>
			<td>
				<input type="hidden" name="mdgate_settings[search]" value="0" />
				<label><input type="checkbox" name="mdgate_settings[search]" value="1" <?php checked( 1, $s['search'] ); ?> /> <?php esc_html_e( 'Serve /.well-known/search', 'md-for-agents' ); ?></label>
				<p class="description"><?php echo esc_html( home_url( '/.well-known/search?q=your+query' ) ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="mdgate-search-limit"><?php esc_html_e( 'Results per search', 'md-for-agents' ); ?></label></th>
			<td><input id="mdgate-search-limit" type="number" min="1" max="50" name="mdgate_settings[search_limit]" value="<?php echo esc_attr( $s['search_limit'] ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'llms.txt', 'md-for-agents' ); ?></th>
			<td>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[llms_txt]" value="1" <?php checked( 1, $s['llms_txt'] ); ?> /> <?php esc_html_e( 'Publish /llms.txt', 'md-for-agents' ); ?></label>
				<label class="mdgate-inline"><input type="checkbox" name="mdgate_settings[llms_full]" value="1" <?php checked( 1, $s['llms_full'] ); ?> /> <?php esc_html_e( 'Publish /llms-full.txt (up to 5 MiB)', 'md-for-agents' ); ?></label>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Analytics', 'md-for-agents' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Conversion analytics', 'md-for-agents' ); ?></th>
			<td>
				<input type="hidden" name="mdgate_settings[analytics]" value="0" />
				<label><input type="checkbox" name="mdgate_settings[analytics]" value="1" <?php checked( 1, $s['analytics'] ); ?> /> <?php esc_html_e( 'Record aggregated request statistics', 'md-for-agents' ); ?></label>
				<p class="description"><?php esc_html_e( 'Stores page URL, user agent, outcome and token estimates. No IP addresses, cookies or content.', 'md-for-agents' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="mdgate-sample"><?php esc_html_e( 'Sampling', 'md-for-agents' ); ?></label></th>
			<td><input id="mdgate-sample" type="number" min="1" max="100" name="mdgate_settings[analytics_sample]" value="<?php echo esc_attr( $s['analytics_sample'] ); ?>" /> %</td>
		</tr>
		<tr>
			<th scope="row"><label for="mdgate-retention"><?php esc_html_e( 'Retention', 'md-for-agents' ); ?></label></th>
			<td>
				<select id="mdgate-retention" name="mdgate_settings[analytics_retention]">
					<?php
					$retentions = array(
						30  => __( '30 days', 'md-for-agents' ),
						90  => __( '90 days', 'md-for-agents' ),
						180 => __( '180 days', 'md-for-agents' ),
						365 => __( '1 year', 'md-for-agents' ),
						0   => __( 'Keep forever', 'md-for-agents' ),
					);
					foreach ( $retentions as $value => $label ) :
						?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (int) $s['analytics_retention'], (int) $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Data', 'md-for-agents' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Uninstall', 'md-for-agents' ); ?></th>
			<td>
				<input type="hidden" name="mdgate_settings[delete_data]" value="0" />
				<label><input type="checkbox" name="mdgate_settings[delete_data]" value="1" <?php checked( 1, $s['delete_data'] ); ?> /> <?php esc_html_e( 'Delete all plugin data on uninstall', 'md-for-agents' ); ?></label>
			</td>
		</tr>
	</table>

	<?php submit_button( __( 'Save settings', 'md-for-agents' ) ); ?>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
