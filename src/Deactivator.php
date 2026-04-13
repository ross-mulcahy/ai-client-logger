<?php
/**
 * Plugin deactivation logic.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger;

defined( 'ABSPATH' ) || exit;

class Deactivator {

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'wp_ai_logger_purge_logs' );

		flush_rewrite_rules( false );
	}
}
