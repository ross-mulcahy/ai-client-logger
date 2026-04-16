<?php
/**
 * Plugin activation logic.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Taxonomy\AIProvider;
use WP_AI_Logger\Taxonomy\AIAction;
use WP_AI_Logger\Util\Capabilities;

/**
 * Handles plugin activation tasks such as schema setup and capabilities.
 */
class Activator {

	/**
	 * Run on plugin activation.
	 *
	 * @param bool $network_wide Whether the plugin was network-activated.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			self::run_for_each_site( [ self::class, 'activate_site' ] );
		} else {
			self::activate_site();
		}

		flush_rewrite_rules( false );
	}

	/**
	 * Activate the plugin for the current site.
	 */
	public static function activate_site(): void {
		self::create_stats_table();
		self::seed_taxonomy_terms();
		self::add_capabilities();
		self::schedule_cron_events();
	}

	/**
	 * Create the ai_logger_stats table via dbDelta.
	 */
	private static function create_stats_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'ai_logger_stats';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			period_date   DATE           NOT NULL,
			provider      VARCHAR(100)   NOT NULL DEFAULT '',
			model         VARCHAR(100)   NOT NULL DEFAULT '',
			action        VARCHAR(100)   NOT NULL DEFAULT '',
			user_id       BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			call_count    INT UNSIGNED   NOT NULL DEFAULT 0,
			prompt_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
			completion_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
			total_tokens  BIGINT UNSIGNED NOT NULL DEFAULT 0,
			error_count   INT UNSIGNED   NOT NULL DEFAULT 0,
			PRIMARY KEY   (id),
			UNIQUE KEY    period_provider_model_action_user (period_date, provider(50), model(50), action(50), user_id),
			KEY           idx_period_date (period_date),
			KEY           idx_user_id (user_id),
			KEY           idx_provider (provider)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'wp_ai_logger_db_version', '1.0.0' );
	}

	/**
	 * Seed default taxonomy terms.
	 */
	private static function seed_taxonomy_terms(): void {
		// Ensure taxonomies are registered before seeding.
		( new \WP_AI_Logger\CPT\AILogEntry() )->register_post_type();
		( new \WP_AI_Logger\Taxonomy\AIProvider() )->register_taxonomy();
		( new \WP_AI_Logger\Taxonomy\AIAction() )->register_taxonomy();

		foreach ( AIProvider::DEFAULT_TERMS as $term ) {
			if ( ! term_exists( $term, AIProvider::TAXONOMY ) ) {
				wp_insert_term( $term, AIProvider::TAXONOMY );
			}
		}

		foreach ( AIAction::DEFAULT_TERMS as $term ) {
			if ( ! term_exists( $term, AIAction::TAXONOMY ) ) {
				wp_insert_term( $term, AIAction::TAXONOMY );
			}
		}
	}

	/**
	 * Add custom capabilities to roles.
	 */
	private static function add_capabilities(): void {
		foreach ( Capabilities::get_role_map() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Schedule cron events.
	 */
	private static function schedule_cron_events(): void {
		if ( ! wp_next_scheduled( 'wp_ai_logger_purge_logs' ) ) {
			wp_schedule_event( time(), 'daily', 'wp_ai_logger_purge_logs' );
		}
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
