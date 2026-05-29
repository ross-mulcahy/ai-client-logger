<?php
/**
 * Plugin Name: AI Client Logger
 * Plugin URI:  https://github.com/ross-mulcahy/ai-client-logger
 * Description: Logs all WordPress AI Client interactions with full metadata, token usage, and audit trail.
 * Version:     1.0.6
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Author:      Solutions Engineering
 * Author URI:  https://github.com/ross-mulcahy
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ai-client-logger
 *
 * @package WP_AI_Logger
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_AI_LOGGER_VERSION', '1.0.6' );
define( 'WP_AI_LOGGER_FILE', __FILE__ );
define( 'WP_AI_LOGGER_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_AI_LOGGER_URL', plugin_dir_url( __FILE__ ) );

require_once WP_AI_LOGGER_DIR . 'autoload.php';

register_activation_hook( __FILE__, [ \WP_AI_Logger\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \WP_AI_Logger\Deactivator::class, 'deactivate' ] );

add_action( 'plugins_loaded', [ \WP_AI_Logger\Plugin::class, 'init' ], 10 );
