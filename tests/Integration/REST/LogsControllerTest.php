<?php
/**
 * Integration tests for LogsController REST API.
 *
 * These tests require the WordPress test suite.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Tests\Integration\REST;

if ( class_exists( '\WP_UnitTestCase' ) ) {
	class LogsControllerTest extends \WP_UnitTestCase {

	public function test_collection_route_is_registered(): void {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp/v2/ai-logs', $routes );
	}

	public function test_unauthenticated_user_cannot_access(): void {
		wp_set_current_user( 0 );

		$request  = new \WP_REST_Request( 'GET', '/wp/v2/ai-logs' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_admin_can_access_collection(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		// Grant the custom capability.
		$user = get_userdata( $admin_id );
		$user->add_cap( 'manage_ai_logs' );

		$request  = new \WP_REST_Request( 'GET', '/wp/v2/ai-logs' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_create_endpoint_is_forbidden(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/ai-logs' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'title' => 'test' ] ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}
	}
} else {
	class LogsControllerTest extends \PHPUnit\Framework\TestCase {

		public function test_wordpress_test_suite_is_required(): void {
			$this->markTestSkipped( 'Set WP_TESTS_DIR to run integration tests.' );
		}
	}
}
