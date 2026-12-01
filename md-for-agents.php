<?php
/**
 * Plugin Name:       .md for Agents
 * Plugin URI:        https://github.com/harisleadgen/md-for-agents
 * Description:       Serve Markdown to AI agents, publish llms.txt, expose agent search, and estimate token savings. Self-hosted, no external service.
 * Version:           0.2.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            RankOnAI
 * Author URI:        https://rankonaisearch.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       md-for-agents
 * Domain Path:       /languages
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MDGATE_VERSION', '0.2.1' );
define( 'MDGATE_FILE', __FILE__ );
define( 'MDGATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'MDGATE_URL', plugin_dir_url( __FILE__ ) );

require_once MDGATE_DIR . 'includes/class-mdgate-plugin.php';

register_activation_hook( __FILE__, array( 'MDGATE_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MDGATE_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'MDGATE_Plugin', 'instance' ) );
