<?php
/**
 * Integration tests for StatsController REST API.
 *
 * These tests require the WordPress test suite.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Tests\Integration\REST;

if ( class_exists( '\WP_UnitTestCase' ) ) {
	class StatsControllerTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
	}

	public function test_stats_route_is_registered(): void {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/ai-client-logger/v1/stats', $routes );
	}

	public function test_unauthenticated_user_cannot_access_stats(): void {
		wp_set_current_user( 0 );

		$request  = new \WP_REST_Request( 'GET', '/ai-client-logger/v1/stats' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_admin_can_access_stats(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$user = get_userdata( $admin_id );
		$user->add_cap( 'manage_ai_logs' );

		$request  = new \WP_REST_Request( 'GET', '/ai-client-logger/v1/stats' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertIsArray( $response->get_data() );
	}

	public function test_stats_fall_back_to_log_entries_when_stats_table_is_missing(): void {
		global $wpdb;

		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$user = get_userdata( $admin_id );
		$user->add_cap( 'manage_ai_logs' );

		$today   = current_time( 'Y-m-d' );
		$post_id = wp_insert_post(
			[
				'post_type'    => \WP_AI_Logger\CPT\AILogEntry::POST_TYPE,
				'post_status'  => \WP_AI_Logger\CPT\AILogEntry::POST_STATUS,
				'post_title'   => 'chat_completion - gpt-4.1',
				'post_date'    => $today . ' 12:00:00',
				'post_date_gmt' => get_gmt_from_date( $today . ' 12:00:00' ),
			],
			true
		);

		$this->assertNotWPError( $post_id );
		$post_id = (int) $post_id;

		update_post_meta( $post_id, '_ai_logger_user_id', $admin_id );
		update_post_meta( $post_id, '_ai_logger_action', 'chat_completion' );
		update_post_meta( $post_id, '_ai_logger_provider', 'openai' );
		update_post_meta( $post_id, '_ai_logger_model', 'gpt-4.1' );
		update_post_meta( $post_id, '_ai_logger_prompt_tokens', 10 );
		update_post_meta( $post_id, '_ai_logger_completion_tokens', 20 );
		update_post_meta( $post_id, '_ai_logger_total_tokens', 30 );
		update_post_meta( $post_id, '_ai_logger_status', 'success' );

		$table_name = $wpdb->prefix . 'ai_logger_stats';

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- The test intentionally simulates a missing stats table.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );

			$request = new \WP_REST_Request( 'GET', '/ai-client-logger/v1/stats' );
			$request->set_query_params(
				[
					'period'   => 'custom',
					'group_by' => 'date',
					'after'    => $today,
					'before'   => $today,
				]
			);

			$response = rest_get_server()->dispatch( $request );
			$data     = $response->get_data();

			$this->assertSame( 200, $response->get_status() );
			$this->assertCount( 1, $data );
			$this->assertSame( $today, $data[0]['group_key'] );
			$this->assertSame( 1, (int) $data[0]['total_calls'] );
			$this->assertSame( 10, (int) $data[0]['total_prompt_tokens'] );
			$this->assertSame( 20, (int) $data[0]['total_completion_tokens'] );
			$this->assertSame( 30, (int) $data[0]['total_tokens'] );
		} finally {
			\WP_AI_Logger\Activator::ensure_stats_table();
		}
	}

	public function test_user_stats_route_is_registered(): void {
		$routes = rest_get_server()->get_routes();

		$found = false;
		foreach ( array_keys( $routes ) as $route ) {
			if ( str_contains( $route, 'ai-client-logger/v1/stats/user' ) ) {
				$found = true;
				break;
			}
		}

		$this->assertTrue( $found, 'User stats route should be registered.' );
	}
	}
} else {
	class StatsControllerTest extends \PHPUnit\Framework\TestCase {

		public function test_wordpress_test_suite_is_required(): void {
			$this->markTestSkipped( 'Set WP_TESTS_DIR to run integration tests.' );
		}
	}
}
