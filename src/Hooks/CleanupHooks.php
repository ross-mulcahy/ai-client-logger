<?php
/**
 * Cron hooks for log retention and cleanup.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Hooks;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Admin\SettingsPage;
use WP_AI_Logger\CPT\AILogEntry;

/**
 * Handles scheduled retention cleanup for log entries and stats.
 */
class CleanupHooks {

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_ai_logger_purge_logs', [ $this, 'purge_old_logs' ] );
	}

	/**
	 * Purge log entries older than the configured retention period.
	 */
	public function purge_old_logs(): void {
		$settings       = SettingsPage::get_settings();
		$retention_days = (int) $settings['retention_days'];

		/**
		 * Filters the retention period at runtime.
		 *
		 * @param int $days The retention period in days.
		 */
		$retention_days = (int) apply_filters( 'wp_ai_logger/retention_days', $retention_days );

		// 0 means keep forever.
		if ( 0 === $retention_days ) {
			return;
		}

		/**
		 * Fires before the retention purge cron job.
		 *
		 * @param int $days The retention period in days.
		 */
		do_action( 'wp_ai_logger/before_purge', $retention_days );

		$cutoff_date   = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days" ) );
		$deleted_count = 0;

		do {
			$query = new \WP_Query(
				[
					'post_type'      => AILogEntry::POST_TYPE,
					'post_status'    => [ AILogEntry::POST_STATUS ],
					'date_query'     => [
						[
							'before'    => $cutoff_date,
							'inclusive' => true,
						],
					],
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				]
			);

			$post_ids = $query->posts;

			foreach ( $post_ids as $post_id ) {
				wp_delete_post( (int) $post_id, true );
				++$deleted_count;
			}
		} while ( ! empty( $post_ids ) );

		// Also clean up old stats rows.
		$this->purge_old_stats( $retention_days );

		/**
		 * Fires after the purge job completes.
		 *
		 * @param int $deleted_count Number of entries deleted.
		 */
		do_action( 'wp_ai_logger/after_purge', $deleted_count );
	}

	/**
	 * Delete stats rows older than the retention period.
	 *
	 * @param int $retention_days Retention period in days.
	 */
	private function purge_old_stats( int $retention_days ): void {
		global $wpdb;

		$table_name  = $wpdb->prefix . 'ai_logger_stats';
		$cutoff_date = gmdate( 'Y-m-d', strtotime( "-{$retention_days} days" ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE period_date < %s',
				$table_name,
				$cutoff_date
			)
		);
	}
}
