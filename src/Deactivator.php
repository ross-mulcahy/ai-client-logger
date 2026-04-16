<?php
/**
 * Plugin deactivation logic.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin deactivation cleanup.
 */
class Deactivator {

	/**
	 * Run on plugin deactivation.
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			self::run_for_each_site( [ self::class, 'deactivate_site' ] );
		} else {
			self::deactivate_site();
		}

		flush_rewrite_rules( false );
	}

	/**
	 * Deactivate scheduled tasks for the current site.
	 */
	public static function deactivate_site(): void {
		wp_clear_scheduled_hook( 'wp_ai_logger_purge_logs' );
	}

	/**
	 * Run a callback across every site in the network.
	 *
	 * @param callable $callback Callback to execute per site.
	 */
	private static function run_for_each_site( callable $callback ): void {
		$site_ids = get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			]
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			call_user_func( $callback );
			restore_current_blog();
		}
	}
}
