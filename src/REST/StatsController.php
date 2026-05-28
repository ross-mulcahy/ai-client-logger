<?php
/**
 * REST controller for /wp-ai-logger/v1/stats.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\REST;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;
use WP_AI_Logger\Util\Capabilities;

/**
 * Exposes aggregate AI usage statistics over a custom REST API namespace.
 */
class StatsController extends \WP_REST_Controller {

	/**
	 * REST namespace for stats routes.
	 *
	 * @var string
	 */
	protected $namespace = 'wp-ai-logger/v1';

	/**
	 * Base route slug for stats endpoints.
	 *
	 * @var string
	 */
	protected $rest_base = 'stats';

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => [ $this, 'get_items_permissions_check' ],
					'args'                => $this->get_collection_params(),
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/user/(?P<user_id>[\d]+)',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_user_stats' ],
					'permission_callback' => [ $this, 'get_items_permissions_check' ],
					'args'                => [
						'user_id' => [
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						],
						'period'  => [
							'type'    => 'string',
							'default' => '30days',
							'enum'    => [ '7days', '30days', '90days', 'custom' ],
						],
					],
				],
			]
		);
	}

	/**
	 * Check permissions for stats requests.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		if ( ! current_user_can( Capabilities::MANAGE_AI_LOGS ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to view AI stats.', 'wp-ai-logger' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Get aggregated stats.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( $request ) {
		$period   = sanitize_key( (string) $request->get_param( 'period' ) );
		$group_by = sanitize_key( (string) $request->get_param( 'group_by' ) );
		$after    = sanitize_text_field( (string) $request->get_param( 'after' ) );
		$before   = sanitize_text_field( (string) $request->get_param( 'before' ) );

		if ( '' === $period ) {
			$period = '30days';
		}

		if ( '' === $group_by ) {
			$group_by = 'date';
		}

		$date_range = $this->resolve_date_range( $period, $after, $before );
		$cache_key  = 'stats_' . get_current_blog_id() . '_' . md5( wp_json_encode( [ WP_AI_LOGGER_VERSION, $date_range, $group_by ] ) );
		$results    = wp_cache_get( $cache_key, 'wp_ai_logger_stats' );

		if ( false === $results ) {
			$results = $this->query_stats( $date_range, $group_by );

			/**
			 * Filters the stats query cache TTL.
			 *
			 * @param int $seconds TTL in seconds. Default 900 (15 minutes).
			 */
			$ttl = (int) apply_filters( 'wp_ai_logger/stats_cache_ttl', 900 );
			wp_cache_set( $cache_key, $results, 'wp_ai_logger_stats', $ttl );
		}

		return rest_ensure_response( $results );
	}

	/**
	 * Get stats for a specific user.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_user_stats( $request ) {
		$user_id = absint( $request->get_param( 'user_id' ) );
		$period  = sanitize_key( (string) $request->get_param( 'period' ) );

		if ( '' === $period ) {
			$period = '30days';
		}

		$date_range = $this->resolve_date_range( $period, '', '' );
		$cache_key  = 'user_stats_' . get_current_blog_id() . '_' . md5( wp_json_encode( [ WP_AI_LOGGER_VERSION, $user_id, $date_range ] ) );
		$results    = wp_cache_get( $cache_key, 'wp_ai_logger_stats' );

		if ( false === $results ) {
			$results = $this->query_user_stats( $user_id, $date_range );

			/** This filter is documented in src/REST/StatsController.php */
			$ttl = (int) apply_filters( 'wp_ai_logger/stats_cache_ttl', 900 );
			wp_cache_set( $cache_key, $results, 'wp_ai_logger_stats', $ttl );
		}

		return rest_ensure_response( $results );
	}

	/**
	 * Query the stats table with grouping.
	 *
	 * @param array  $date_range Date range with 'after' and 'before' keys.
	 * @param string $group_by   Group by dimension.
	 * @return array
	 */
	private function query_stats( array $date_range, string $group_by ): array {
		global $wpdb;
		$table_name = $wpdb->prefix . 'ai_logger_stats';

		$allowed_groups = [
			'date'     => 'period_date',
			'provider' => 'provider',
			'model'    => 'model',
			'action'   => 'action',
			'user'     => 'user_id',
		];

		if ( ! isset( $allowed_groups[ $group_by ] ) ) {
			$group_by = 'date';
		}

		if ( $this->stats_table_exists( $table_name ) ) {
			$query = match ( $group_by ) {
				'date'     => $wpdb->prepare(
					'SELECT period_date as group_key, SUM(call_count) as total_calls, SUM(prompt_tokens) as total_prompt_tokens, SUM(completion_tokens) as total_completion_tokens, SUM(total_tokens) as total_tokens, SUM(error_count) as total_errors FROM %i WHERE period_date >= %s AND period_date <= %s GROUP BY period_date ORDER BY period_date ASC',
					$table_name,
					$date_range['after'],
					$date_range['before']
				),
				'provider' => $wpdb->prepare(
					'SELECT provider as group_key, SUM(call_count) as total_calls, SUM(prompt_tokens) as total_prompt_tokens, SUM(completion_tokens) as total_completion_tokens, SUM(total_tokens) as total_tokens, SUM(error_count) as total_errors FROM %i WHERE period_date >= %s AND period_date <= %s GROUP BY provider ORDER BY provider ASC',
					$table_name,
					$date_range['after'],
					$date_range['before']
				),
				'model'    => $wpdb->prepare(
					'SELECT model as group_key, SUM(call_count) as total_calls, SUM(prompt_tokens) as total_prompt_tokens, SUM(completion_tokens) as total_completion_tokens, SUM(total_tokens) as total_tokens, SUM(error_count) as total_errors FROM %i WHERE period_date >= %s AND period_date <= %s GROUP BY model ORDER BY model ASC',
					$table_name,
					$date_range['after'],
					$date_range['before']
				),
				'action'   => $wpdb->prepare(
					'SELECT action as group_key, SUM(call_count) as total_calls, SUM(prompt_tokens) as total_prompt_tokens, SUM(completion_tokens) as total_completion_tokens, SUM(total_tokens) as total_tokens, SUM(error_count) as total_errors FROM %i WHERE period_date >= %s AND period_date <= %s GROUP BY action ORDER BY action ASC',
					$table_name,
					$date_range['after'],
					$date_range['before']
				),
				'user'     => $wpdb->prepare(
					'SELECT user_id as group_key, SUM(call_count) as total_calls, SUM(prompt_tokens) as total_prompt_tokens, SUM(completion_tokens) as total_completion_tokens, SUM(total_tokens) as total_tokens, SUM(error_count) as total_errors FROM %i WHERE period_date >= %s AND period_date <= %s GROUP BY user_id ORDER BY user_id ASC',
					$table_name,
					$date_range['after'],
					$date_range['before']
				),
			};

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct stats query against the plugin table.
			$results = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query is fully prepared in the guarded match above.
				$query,
				ARRAY_A
			);

			if ( is_array( $results ) && ! empty( $results ) ) {
				return $results;
			}
		}

		return $this->query_log_entry_stats( $date_range, $group_by );
	}

	/**
	 * Query stats for a specific user.
	 *
	 * @param int   $user_id    User ID.
	 * @param array $date_range Date range with 'after' and 'before' keys.
	 * @return array
	 */
	private function query_user_stats( int $user_id, array $date_range ): array {
		global $wpdb;
		$table_name = $wpdb->prefix . 'ai_logger_stats';

		if ( $this->stats_table_exists( $table_name ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct stats query against the plugin table.
			$results = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT period_date, provider, model, action,
							SUM(call_count) as total_calls,
							SUM(prompt_tokens) as total_prompt_tokens,
							SUM(completion_tokens) as total_completion_tokens,
							SUM(total_tokens) as total_tokens,
							SUM(error_count) as total_errors
					FROM %i
					WHERE user_id = %d AND period_date >= %s AND period_date <= %s
					GROUP BY period_date, provider, model, action
					ORDER BY period_date DESC',
					$table_name,
					$user_id,
					$date_range['after'],
					$date_range['before']
				),
				ARRAY_A
			);

			if ( is_array( $results ) && ! empty( $results ) ) {
				return $results;
			}
		}

		return $this->query_user_log_entry_stats( $user_id, $date_range );
	}

	/**
	 * Check whether a stats table exists without causing DESCRIBE warnings.
	 *
	 * @param string $table_name Stats table name.
	 * @return bool
	 */
	private function stats_table_exists( string $table_name ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table_name === $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$wpdb->esc_like( $table_name )
			)
		);
	}

	/**
	 * Aggregate stats from log entry posts when the stats table has no rows.
	 *
	 * @param array  $date_range Date range with 'after' and 'before' keys.
	 * @param string $group_by   Group by dimension.
	 * @return array
	 */
	private function query_log_entry_stats( array $date_range, string $group_by ): array {
		$rows     = [];
		$page     = 1;
		$per_page = 200;

		do {
			$query = new \WP_Query(
				[
					'post_type'              => AILogEntry::POST_TYPE,
					'post_status'            => AILogEntry::POST_STATUS,
					'date_query'             => [
						[
							'after'     => $date_range['after'],
							'before'    => $date_range['before'],
							'inclusive' => true,
							'column'    => 'post_date',
						],
					],
					'fields'                 => 'ids',
					'posts_per_page'         => $per_page,
					'paged'                  => $page,
					'orderby'                => 'date',
					'order'                  => 'ASC',
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
				]
			);

			$post_ids   = array_map( 'absint', $query->posts );
			$post_count = count( $post_ids );

			foreach ( $post_ids as $post_id ) {
				$group_key = $this->get_log_entry_group_key( $post_id, $group_by );

				if ( ! isset( $rows[ $group_key ] ) ) {
					$rows[ $group_key ] = $this->initialize_stats_row( $group_key );
				}

				$this->add_log_entry_to_stats_row( $rows[ $group_key ], $post_id );
			}

			++$page;
		} while ( $post_count === $per_page );

		wp_reset_postdata();
		ksort( $rows );

		return array_values( $rows );
	}

	/**
	 * Aggregate user stats from log entry posts when the stats table has no rows.
	 *
	 * @param int   $user_id    User ID.
	 * @param array $date_range Date range with 'after' and 'before' keys.
	 * @return array
	 */
	private function query_user_log_entry_stats( int $user_id, array $date_range ): array {
		$rows     = [];
		$page     = 1;
		$per_page = 200;

		do {
			$query = new \WP_Query(
				[
					'post_type'              => AILogEntry::POST_TYPE,
					'post_status'            => AILogEntry::POST_STATUS,
					'date_query'             => [
						[
							'after'     => $date_range['after'],
							'before'    => $date_range['before'],
							'inclusive' => true,
							'column'    => 'post_date',
						],
					],
					'fields'                 => 'ids',
					'posts_per_page'         => $per_page,
					'paged'                  => $page,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'ignore_sticky_posts'    => true,
					'meta_query'             => [
						[
							'key'     => '_ai_logger_user_id',
							'value'   => $user_id,
							'compare' => '=',
							'type'    => 'NUMERIC',
						],
					],
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
				]
			);

			$post_ids   = array_map( 'absint', $query->posts );
			$post_count = count( $post_ids );

			foreach ( $post_ids as $post_id ) {
				$period_date = $this->get_log_entry_group_key( $post_id, 'date' );
				$provider    = $this->get_string_meta( $post_id, '_ai_logger_provider', 'unknown' );
				$model       = $this->get_string_meta( $post_id, '_ai_logger_model', 'unknown' );
				$action      = $this->get_string_meta( $post_id, '_ai_logger_action', 'unknown' );
				$row_key     = implode( '|', [ $period_date, $provider, $model, $action ] );

				if ( ! isset( $rows[ $row_key ] ) ) {
					$rows[ $row_key ] = [
						'period_date'             => $period_date,
						'provider'                => $provider,
						'model'                   => $model,
						'action'                  => $action,
						'total_calls'             => 0,
						'total_prompt_tokens'     => 0,
						'total_completion_tokens' => 0,
						'total_tokens'            => 0,
						'total_errors'            => 0,
					];
				}

				$this->add_log_entry_to_stats_row( $rows[ $row_key ], $post_id );
			}

			++$page;
		} while ( $post_count === $per_page );

		wp_reset_postdata();
		uasort(
			$rows,
			static function ( array $a, array $b ): int {
				$date_comparison = strcmp( $b['period_date'], $a['period_date'] );
				if ( 0 !== $date_comparison ) {
					return $date_comparison;
				}

				$provider_comparison = strcmp( $a['provider'], $b['provider'] );
				if ( 0 !== $provider_comparison ) {
					return $provider_comparison;
				}

				$model_comparison = strcmp( $a['model'], $b['model'] );
				if ( 0 !== $model_comparison ) {
					return $model_comparison;
				}

				return strcmp( $a['action'], $b['action'] );
			}
		);

		return array_values( $rows );
	}

	/**
	 * Initialize a grouped stats row.
	 *
	 * @param string $group_key Group key.
	 * @return array
	 */
	private function initialize_stats_row( string $group_key ): array {
		return [
			'group_key'               => $group_key,
			'total_calls'             => 0,
			'total_prompt_tokens'     => 0,
			'total_completion_tokens' => 0,
			'total_tokens'            => 0,
			'total_errors'            => 0,
		];
	}

	/**
	 * Add one log entry's values to an aggregate row.
	 *
	 * @param array $row     Aggregate row, passed by reference.
	 * @param int   $post_id Log entry post ID.
	 */
	private function add_log_entry_to_stats_row( array &$row, int $post_id ): void {
		$prompt_tokens     = $this->get_numeric_meta( $post_id, '_ai_logger_prompt_tokens' );
		$completion_tokens = $this->get_numeric_meta( $post_id, '_ai_logger_completion_tokens' );
		$total_tokens      = $this->get_numeric_meta( $post_id, '_ai_logger_total_tokens' );
		$status            = $this->get_string_meta( $post_id, '_ai_logger_status', '' );

		++$row['total_calls'];
		$row['total_prompt_tokens']     += $prompt_tokens;
		$row['total_completion_tokens'] += $completion_tokens;
		$row['total_tokens']            += $total_tokens > 0 ? $total_tokens : $prompt_tokens + $completion_tokens;
		$row['total_errors']            += 'error' === $status ? 1 : 0;
	}

	/**
	 * Get a stats grouping key from a log entry.
	 *
	 * @param int    $post_id  Log entry post ID.
	 * @param string $group_by Group by dimension.
	 * @return string
	 */
	private function get_log_entry_group_key( int $post_id, string $group_by ): string {
		return match ( $group_by ) {
			'provider' => $this->get_string_meta( $post_id, '_ai_logger_provider', 'unknown' ),
			'model'    => $this->get_string_meta( $post_id, '_ai_logger_model', 'unknown' ),
			'action'   => $this->get_string_meta( $post_id, '_ai_logger_action', 'unknown' ),
			'user'     => (string) $this->get_numeric_meta( $post_id, '_ai_logger_user_id' ),
			default    => $this->get_log_entry_period_date( $post_id ),
		};
	}

	/**
	 * Get the local period date for a log entry.
	 *
	 * @param int $post_id Log entry post ID.
	 * @return string
	 */
	private function get_log_entry_period_date( int $post_id ): string {
		$post_date = get_post_field( 'post_date', $post_id );

		if ( is_string( $post_date ) && strlen( $post_date ) >= 10 ) {
			return substr( $post_date, 0, 10 );
		}

		return 'unknown';
	}

	/**
	 * Get integer post meta.
	 *
	 * @param int    $post_id Log entry post ID.
	 * @param string $key     Meta key.
	 * @return int
	 */
	private function get_numeric_meta( int $post_id, string $key ): int {
		return absint( get_post_meta( $post_id, $key, true ) );
	}

	/**
	 * Get string post meta with a fallback.
	 *
	 * @param int    $post_id  Log entry post ID.
	 * @param string $key      Meta key.
	 * @param string $fallback Fallback value for empty meta.
	 * @return string
	 */
	private function get_string_meta( int $post_id, string $key, string $fallback ): string {
		$value = (string) get_post_meta( $post_id, $key, true );

		return '' === $value ? $fallback : $value;
	}

	/**
	 * Resolve a period string to a date range.
	 *
	 * @param string $period Period identifier.
	 * @param string $after  Custom after date.
	 * @param string $before Custom before date.
	 * @return array{after: string, before: string}
	 */
	private function resolve_date_range( string $period, string $after, string $before ): array {
		$today = wp_date( 'Y-m-d' );

		if ( 'custom' === $period && $this->is_valid_date( $after ) && $this->is_valid_date( $before ) ) {
			if ( $after > $before ) {
				[ $after, $before ] = [ $before, $after ];
			}

			return [
				'after'  => $after,
				'before' => $before,
			];
		}

		$days_map = [
			'7days'  => 7,
			'30days' => 30,
			'90days' => 90,
		];

		$days = $days_map[ $period ] ?? 30;
		$now  = current_datetime();

		return [
			'after'  => $now->modify( sprintf( '-%d days', $days ) )->format( 'Y-m-d' ),
			'before' => $today,
		];
	}

	/**
	 * Check whether a string is a valid local Y-m-d date.
	 *
	 * @param string $date Date candidate.
	 * @return bool
	 */
	private function is_valid_date( string $date ): bool {
		$parsed = \DateTimeImmutable::createFromFormat( 'Y-m-d', $date );

		return $parsed instanceof \DateTimeImmutable && $parsed->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Get the query params for collections.
	 *
	 * @return array
	 */
	public function get_collection_params(): array {
		return [
			'period'   => [
				'description' => __( 'Time period for stats.', 'wp-ai-logger' ),
				'type'        => 'string',
				'default'     => '30days',
				'enum'        => [ '7days', '30days', '90days', 'custom' ],
			],
			'after'    => [
				'description'       => __( 'Start date (ISO 8601) for custom period.', 'wp-ai-logger' ),
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'before'   => [
				'description'       => __( 'End date (ISO 8601) for custom period.', 'wp-ai-logger' ),
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'group_by' => [
				'description' => __( 'Dimension to group by.', 'wp-ai-logger' ),
				'type'        => 'string',
				'default'     => 'date',
				'enum'        => [ 'date', 'provider', 'model', 'action', 'user' ],
			],
		];
	}
}
