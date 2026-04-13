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

	public function test_stats_route_is_registered(): void {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp-ai-logger/v1/stats', $routes );
	}

	public function test_unauthenticated_user_cannot_access_stats(): void {
		wp_set_current_user( 0 );

		$request  = new \WP_REST_Request( 'GET', '/wp-ai-logger/v1/stats' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_admin_can_access_stats(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$user = get_userdata( $admin_id );
		$user->add_cap( 'manage_ai_logs' );

		$request  = new \WP_REST_Request( 'GET', '/wp-ai-logger/v1/stats' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertIsArray( $response->get_data() );
	}

	public function test_user_stats_route_is_registered(): void {
		$routes = rest_get_server()->get_routes();

		$found = false;
		foreach ( array_keys( $routes ) as $route ) {
			if ( str_contains( $route, 'wp-ai-logger/v1/stats/user' ) ) {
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
