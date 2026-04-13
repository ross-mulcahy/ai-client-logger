<?php
/**
 * Integration tests for AILogEntry CPT registration.
 *
 * These tests require the WordPress test suite.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Tests\Integration\CPT;

if ( class_exists( '\WP_UnitTestCase' ) ) {
	class AILogEntryTest extends \WP_UnitTestCase {

	public function test_post_type_is_registered(): void {
		$this->assertTrue( post_type_exists( 'ai_log_entry' ) );
	}

	public function test_post_type_is_not_public(): void {
		$post_type = get_post_type_object( 'ai_log_entry' );
		$this->assertFalse( $post_type->public );
	}

	public function test_post_type_has_rest_support(): void {
		$post_type = get_post_type_object( 'ai_log_entry' );
		$this->assertTrue( $post_type->show_in_rest );
		$this->assertSame( 'ai-logs', $post_type->rest_base );
	}

	public function test_post_type_uses_custom_capabilities(): void {
		$post_type = get_post_type_object( 'ai_log_entry' );
		$this->assertSame( 'ai_log_entry', $post_type->capability_type[0] );
		$this->assertSame( 'ai_log_entries', $post_type->capability_type[1] );
	}

	public function test_meta_fields_are_registered(): void {
		$registered = get_registered_meta_keys( 'post', 'ai_log_entry' );

		$expected_keys = [
			'_ai_logger_user_id',
			'_ai_logger_user_login',
			'_ai_logger_action',
			'_ai_logger_provider',
			'_ai_logger_model',
			'_ai_logger_result_id',
			'_ai_logger_prompt_tokens',
			'_ai_logger_completion_tokens',
			'_ai_logger_thought_tokens',
			'_ai_logger_total_tokens',
			'_ai_logger_duration_ms',
			'_ai_logger_status',
			'_ai_logger_site_id',
		];

		foreach ( $expected_keys as $key ) {
			$this->assertArrayHasKey( $key, $registered, "Meta key {$key} should be registered." );
		}
	}
	}
} else {
	class AILogEntryTest extends \PHPUnit\Framework\TestCase {

		public function test_wordpress_test_suite_is_required(): void {
			$this->markTestSkipped( 'Set WP_TESTS_DIR to run integration tests.' );
		}
	}
}
