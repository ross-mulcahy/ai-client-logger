<?php
/**
 * Unit tests for LogContext.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Tests\Unit\Logger;

use PHPUnit\Framework\TestCase;
use WP_AI_Logger\Logger\LogContext;

class LogContextTest extends TestCase {

	public function test_default_values(): void {
		$context = new LogContext();

		$this->assertSame( 0, $context->user_id );
		$this->assertSame( '', $context->user_login );
		$this->assertSame( [], $context->user_roles );
		$this->assertSame( 'unknown', $context->action );
		$this->assertSame( 'unknown', $context->provider );
		$this->assertSame( '', $context->model );
		$this->assertSame( '', $context->result_id );
		$this->assertSame( '', $context->prompt );
		$this->assertSame( '', $context->response );
		$this->assertSame( 0, $context->prompt_tokens );
		$this->assertSame( 0, $context->completion_tokens );
		$this->assertNull( $context->thought_tokens );
		$this->assertSame( 0, $context->total_tokens );
		$this->assertSame( 0, $context->duration_ms );
		$this->assertSame( 'success', $context->status );
		$this->assertSame( '', $context->error_code );
		$this->assertSame( '', $context->error_message );
		$this->assertSame( '', $context->ip_address );
		$this->assertSame( 1, $context->site_id );
		$this->assertSame( '', $context->raw_response );
		$this->assertSame( [], $context->feature_flags );
	}

	public function test_thought_tokens_null_when_not_reported(): void {
		$context = new LogContext();

		$this->assertNull( $context->thought_tokens );
	}

	public function test_thought_tokens_set_when_reported(): void {
		$context                 = new LogContext();
		$context->thought_tokens = 42;

		$this->assertSame( 42, $context->thought_tokens );
	}

	public function test_non_text_result_empty_response_still_success(): void {
		$context           = new LogContext();
		$context->response = '';
		$context->status   = 'success';

		$this->assertSame( '', $context->response );
		$this->assertSame( 'success', $context->status );
	}

	public function test_properties_are_settable(): void {
		$context                    = new LogContext();
		$context->user_id           = 7;
		$context->user_login        = 'jane.smith';
		$context->user_roles        = [ 'administrator' ];
		$context->action            = 'text_generation';
		$context->provider          = 'openai';
		$context->model             = 'gpt-4o';
		$context->result_id         = 'chatcmpl-abc123';
		$context->prompt_tokens     = 312;
		$context->completion_tokens = 148;
		$context->thought_tokens    = 50;
		$context->total_tokens      = 510;
		$context->duration_ms       = 1243;
		$context->status            = 'success';
		$context->site_id           = 1;

		$this->assertSame( 7, $context->user_id );
		$this->assertSame( 'jane.smith', $context->user_login );
		$this->assertSame( [ 'administrator' ], $context->user_roles );
		$this->assertSame( 'text_generation', $context->action );
		$this->assertSame( 'openai', $context->provider );
		$this->assertSame( 'gpt-4o', $context->model );
		$this->assertSame( 'chatcmpl-abc123', $context->result_id );
		$this->assertSame( 312, $context->prompt_tokens );
		$this->assertSame( 148, $context->completion_tokens );
		$this->assertSame( 50, $context->thought_tokens );
		$this->assertSame( 510, $context->total_tokens );
		$this->assertSame( 1243, $context->duration_ms );
		$this->assertSame( 'success', $context->status );
		$this->assertSame( 1, $context->site_id );
	}
}
