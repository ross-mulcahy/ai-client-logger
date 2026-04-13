<?php
/**
 * Unit tests for LoggerRegistry.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Tests\Unit\Logger;

use PHPUnit\Framework\TestCase;
use WP_AI_Logger\Logger\LogContext;
use WP_AI_Logger\Logger\LoggerInterface;
use WP_AI_Logger\Logger\LoggerRegistry;
use WP_AI_Logger\Logger\NullLogger;

class LoggerRegistryTest extends TestCase {

	public function test_write_dispatches_to_all_available_loggers(): void {
		$registry = new LoggerRegistry();
		$context  = new LogContext();

		$logger1 = $this->createMock( LoggerInterface::class );
		$logger1->method( 'is_available' )->willReturn( true );
		$logger1->expects( $this->once() )->method( 'write' )->with( $context );

		$logger2 = $this->createMock( LoggerInterface::class );
		$logger2->method( 'is_available' )->willReturn( true );
		$logger2->expects( $this->once() )->method( 'write' )->with( $context );

		$registry->add( $logger1 );
		$registry->add( $logger2 );
		$registry->write( $context );
	}

	public function test_write_skips_unavailable_loggers(): void {
		$registry = new LoggerRegistry();
		$context  = new LogContext();

		$logger = $this->createMock( LoggerInterface::class );
		$logger->method( 'is_available' )->willReturn( false );
		$logger->expects( $this->never() )->method( 'write' );

		$registry->add( $logger );
		$registry->write( $context );
	}

	public function test_clear_removes_all_loggers(): void {
		$registry = new LoggerRegistry();
		$context  = new LogContext();

		$logger = $this->createMock( LoggerInterface::class );
		$logger->method( 'is_available' )->willReturn( true );
		$logger->expects( $this->never() )->method( 'write' );

		$registry->add( $logger );
		$registry->clear();
		$registry->write( $context );
	}

	public function test_failure_in_one_logger_does_not_prevent_others(): void {
		$registry = new LoggerRegistry();
		$context  = new LogContext();

		$logger1 = $this->createMock( LoggerInterface::class );
		$logger1->method( 'is_available' )->willReturn( true );
		$logger1->method( 'write' )->willReturn( false );

		$logger2 = $this->createMock( LoggerInterface::class );
		$logger2->method( 'is_available' )->willReturn( true );
		$logger2->expects( $this->once() )->method( 'write' )->with( $context );

		$registry->add( $logger1 );
		$registry->add( $logger2 );
		$registry->write( $context );
	}

	public function test_null_logger_write_returns_true(): void {
		$logger  = new NullLogger();
		$context = new LogContext();

		$this->assertTrue( $logger->write( $context ) );
	}

	public function test_null_logger_is_available(): void {
		$logger = new NullLogger();

		$this->assertTrue( $logger->is_available() );
	}
}
