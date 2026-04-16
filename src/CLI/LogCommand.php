<?php
/**
 * WP-CLI command class for ai-logger.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\CLI;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;
use WP_AI_Logger\Admin\SettingsPage;

/**
 * Manage AI Logger log entries and stats.
 */
class LogCommand extends \WP_CLI_Command {

	/**
	 * List AI log entries.
	 *
	 * ## OPTIONS
	 *
	 * [--per-page=<n>]
	 * : Number of entries to show. Default 20.
	 *
	 * [--provider=<slug>]
	 * : Filter by provider slug.
	 *
	 * [--status=<status>]
	 * : Filter by status (success|error).
	 *
	 * [--format=<format>]
	 * : Output format. Default table.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-logger list --per-page=10 --provider=openai
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function list( $args, $assoc_args ): void {
		$per_page = absint( \WP_CLI\Utils\get_flag_value( $assoc_args, 'per-page', 20 ) );
		$provider = sanitize_key( \WP_CLI\Utils\get_flag_value( $assoc_args, 'provider', '' ) );
		$status   = sanitize_key( \WP_CLI\Utils\get_flag_value( $assoc_args, 'status', '' ) );
		$format   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );

			$query_args = [
				'post_type'      => AILogEntry::POST_TYPE,
				'post_status'    => [ AILogEntry::POST_STATUS ],
				'posts_per_page' => $per_page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			];

			if ( $provider ) {
				$query_args['tax_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				[
					'taxonomy' => 'ai_provider',
					'field'    => 'slug',
					'terms'    => $provider,
				],
				];
			}

			if ( $status ) {
				$query_args['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				[
					'key'   => '_ai_logger_status',
					'value' => $status,
				],
				];
			}

			$query = new \WP_Query( $query_args );
			$items = [];

			foreach ( $query->posts as $post ) {
				$items[] = [
					'ID'       => $post->ID,
					'Date'     => get_the_date( 'Y-m-d H:i:s', $post ),
					'User'     => get_post_meta( $post->ID, '_ai_logger_user_login', true ),
					'Provider' => get_post_meta( $post->ID, '_ai_logger_provider', true ),
					'Model'    => get_post_meta( $post->ID, '_ai_logger_model', true ),
					'Action'   => get_post_meta( $post->ID, '_ai_logger_action', true ),
					'Tokens'   => get_post_meta( $post->ID, '_ai_logger_total_tokens', true ),
					'Status'   => get_post_meta( $post->ID, '_ai_logger_status', true ),
				];
			}

			if ( empty( $items ) ) {
				\WP_CLI::warning( 'No log entries found.' );
				return;
			}

			\WP_CLI\Utils\format_items( $format, $items, array_keys( $items[0] ) );
	}

	/**
	 * Display aggregated stats.
	 *
	 * ## OPTIONS
	 *
	 * [--period=<period>]
	 * : Time period. Default 30days.
	 * ---
	 * default: 30days
	 * options:
	 *   - 7days
	 *   - 30days
	 *   - 90days
	 * ---
	 *
	 * [--group-by=<dimension>]
	 * : Group by dimension. Default date.
	 * ---
	 * default: date
	 * options:
	 *   - date
	 *   - provider
	 *   - model
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-logger stats --period=7days --group-by=provider
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function stats( $args, $assoc_args ): void {
		global $wpdb;

		$period   = sanitize_key( \WP_CLI\Utils\get_flag_value( $assoc_args, 'period', '30days' ) );
		$group_by = sanitize_key( \WP_CLI\Utils\get_flag_value( $assoc_args, 'group-by', 'date' ) );

		$days_map = [
			'7days'  => 7,
			'30days' => 30,
			'90days' => 90,
		];

		$days       = $days_map[ $period ] ?? 30;
		$after_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
		$table_name = $wpdb->prefix . 'ai_logger_stats';

		$allowed_groups = [
			'date'     => 'period_date',
			'provider' => 'provider',
			'model'    => 'model',
		];

		if ( ! isset( $allowed_groups[ $group_by ] ) ) {
			$group_by = 'date';
		}

			$query = match ( $group_by ) {
				'date'     => $wpdb->prepare(
					'SELECT period_date as `Group`, SUM(call_count) as Calls, SUM(prompt_tokens) as `Prompt Tokens`, SUM(completion_tokens) as `Completion Tokens`, SUM(total_tokens) as `Total Tokens`, SUM(error_count) as Errors FROM %i WHERE period_date >= %s GROUP BY period_date ORDER BY period_date ASC',
					$table_name,
					$after_date
				),
				'provider' => $wpdb->prepare(
					'SELECT provider as `Group`, SUM(call_count) as Calls, SUM(prompt_tokens) as `Prompt Tokens`, SUM(completion_tokens) as `Completion Tokens`, SUM(total_tokens) as `Total Tokens`, SUM(error_count) as Errors FROM %i WHERE period_date >= %s GROUP BY provider ORDER BY provider ASC',
					$table_name,
					$after_date
				),
				'model'    => $wpdb->prepare(
					'SELECT model as `Group`, SUM(call_count) as Calls, SUM(prompt_tokens) as `Prompt Tokens`, SUM(completion_tokens) as `Completion Tokens`, SUM(total_tokens) as `Total Tokens`, SUM(error_count) as Errors FROM %i WHERE period_date >= %s GROUP BY model ORDER BY model ASC',
					$table_name,
					$after_date
				),
			};

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct stats query against the plugin table.
			$results = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query is fully prepared in the guarded match above.
				$query,
				ARRAY_A
			);

		if ( empty( $results ) ) {
			\WP_CLI::warning( 'No stats found for the specified period.' );
			return;
		}

		\WP_CLI\Utils\format_items( 'table', $results, array_keys( $results[0] ) );
	}

	/**
	 * Purge old log entries.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : Delete entries older than N days. Defaults to the configured retention period.
	 *
	 * [--dry-run]
	 * : Report count without deleting.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-logger purge --days=30 --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function purge( $args, $assoc_args ): void {
		$settings = wp_parse_args( get_option( 'wp_ai_logger_settings', [] ), SettingsPage::get_defaults() );
		$days     = absint( \WP_CLI\Utils\get_flag_value( $assoc_args, 'days', $settings['retention_days'] ) );
		$dry_run  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

		if ( 0 === $days ) {
			\WP_CLI::warning( 'Retention is set to forever. No entries will be purged.' );
			return;
		}

		$cutoff_date = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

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
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				]
			);

		$count = count( $query->posts );

		if ( $dry_run ) {
			\WP_CLI::success( sprintf( 'Dry run: %d entries would be purged (older than %d days).', $count, $days ) );
			return;
		}

		if ( 0 === $count ) {
			\WP_CLI::success( 'No entries to purge.' );
			return;
		}

		$progress = \WP_CLI\Utils\make_progress_bar( 'Purging entries', $count );

		foreach ( $query->posts as $post_id ) {
			wp_delete_post( (int) $post_id, true );
			$progress->tick();
		}

		$progress->finish();
		\WP_CLI::success( sprintf( '%d entries purged.', $count ) );
	}

	/**
	 * Export log entries to CSV.
	 *
	 * ## OPTIONS
	 *
	 * --output=<file>
	 * : Path to the output CSV file.
	 *
	 * [--provider=<slug>]
	 * : Filter by provider.
	 *
	 * [--after=<date>]
	 * : Only entries after this date (Y-m-d).
	 *
	 * [--before=<date>]
	 * : Only entries before this date (Y-m-d).
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-logger export --output=/tmp/ai-logs.csv --provider=openai
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function export( $args, $assoc_args ): void {
		$output   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'output', '' );
		$provider = sanitize_key( \WP_CLI\Utils\get_flag_value( $assoc_args, 'provider', '' ) );
		$after    = sanitize_text_field( \WP_CLI\Utils\get_flag_value( $assoc_args, 'after', '' ) );
		$before   = sanitize_text_field( \WP_CLI\Utils\get_flag_value( $assoc_args, 'before', '' ) );

		if ( empty( $output ) ) {
			\WP_CLI::error( 'The --output flag is required.' );
		}

			$query_args = [
				'post_type'      => AILogEntry::POST_TYPE,
				'post_status'    => [ AILogEntry::POST_STATUS ],
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			];

			if ( $provider ) {
				$query_args['tax_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				[
					'taxonomy' => 'ai_provider',
					'field'    => 'slug',
					'terms'    => $provider,
				],
				];
			}

			$date_query = [];
			if ( $after ) {
				$date_query[] = [
					'after'     => $after,
					'inclusive' => true,
				];
			}
			if ( $before ) {
				$date_query[] = [
					'before'    => $before,
					'inclusive' => true,
				];
			}
			if ( ! empty( $date_query ) ) {
				$query_args['date_query'] = $date_query;
			}

			$query = new \WP_Query( $query_args );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$file = fopen( $output, 'w' );
			if ( ! $file ) {
				\WP_CLI::error( sprintf( 'Could not open file for writing: %s', $output ) );
			}

			$headers = [ 'ID', 'Date', 'User', 'Provider', 'Model', 'Action', 'Prompt Tokens', 'Completion Tokens', 'Thought Tokens', 'Total Tokens', 'Duration (ms)', 'Status', 'Error Code' ];
			fputcsv( $file, $headers );

			foreach ( $query->posts as $post ) {
				$row = [
					$post->ID,
					get_the_date( 'Y-m-d H:i:s', $post ),
					get_post_meta( $post->ID, '_ai_logger_user_login', true ),
					get_post_meta( $post->ID, '_ai_logger_provider', true ),
					get_post_meta( $post->ID, '_ai_logger_model', true ),
					get_post_meta( $post->ID, '_ai_logger_action', true ),
					get_post_meta( $post->ID, '_ai_logger_prompt_tokens', true ),
					get_post_meta( $post->ID, '_ai_logger_completion_tokens', true ),
					get_post_meta( $post->ID, '_ai_logger_thought_tokens', true ) ?? '',
					get_post_meta( $post->ID, '_ai_logger_total_tokens', true ),
					get_post_meta( $post->ID, '_ai_logger_duration_ms', true ),
					get_post_meta( $post->ID, '_ai_logger_status', true ),
					get_post_meta( $post->ID, '_ai_logger_error_code', true ),
				];
				fputcsv( $file, $row );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $file );
			\WP_CLI::success( sprintf( 'Exported %d entries to %s', count( $query->posts ), $output ) );
	}
}
