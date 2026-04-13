<?php
/**
 * Plugin Name: WP AI Logger
 * Plugin URI:  https://github.com/WordPress/wp-ai-logger
 * Description: Logs all WordPress AI Client interactions with full metadata, token usage, and audit trail.
 * Version:     1.0.0
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Author:      Solutions Engineering
 * Author URI:  https://github.com/WordPress/wp-ai-logger
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-ai-logger
 * Domain Path: /languages
 *
 * @package WP_AI_Logger
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_AI_LOGGER_VERSION', '1.0.0' );
define( 'WP_AI_LOGGER_BUILD_TAG', '2026-04-13-debug-v3' );
define( 'WP_AI_LOGGER_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_AI_LOGGER_URL', plugin_dir_url( __FILE__ ) );

require_once WP_AI_LOGGER_DIR . 'autoload.php';

register_activation_hook( __FILE__, [ \WP_AI_Logger\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \WP_AI_Logger\Deactivator::class, 'deactivate' ] );

add_action( 'plugins_loaded', [ \WP_AI_Logger\Plugin::class, 'init' ], 10 );
