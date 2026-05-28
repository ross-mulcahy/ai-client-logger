<?php
/**
 * REST controller for /wp-ai-logger/v1/stats.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\REST;

defined( 'ABSPATH' ) || exit;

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
		$cache_key  = 'stats_' . get_current_blog_id() . '_' . md5( wp_json_encode( [ $date_range, $group_by ] ) );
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
		$cache_key  = 'user_stats_' . get_current_blog_id() . '_' . md5( wp_json_encode( [ $user_id, $date_range ] ) );
		$results    = wp_cache_get( $cache_key, 'wp_ai_logger_stats' );

		if ( false === $results ) {
			global $wpdb;
			$table_name = $wpdb->prefix . 'ai_logger_stats';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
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

			if ( ! is_array( $results ) ) {
				$results = [];
			}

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

			return is_array( $results ) ? $results : [];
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
