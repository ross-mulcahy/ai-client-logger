<?php
/**
 * Unit tests for Sanitizer.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use WP_AI_Logger\Util\Sanitizer;

class SanitizerTest extends TestCase {

	public function test_sanitize_ip_accepts_valid_ipv4(): void {
		$this->assertSame( '192.168.1.1', Sanitizer::sanitize_ip( '192.168.1.1' ) );
		$this->assertSame( '10.0.0.1', Sanitizer::sanitize_ip( '10.0.0.1' ) );
		$this->assertSame( '255.255.255.255', Sanitizer::sanitize_ip( '255.255.255.255' ) );
	}

	public function test_sanitize_ip_accepts_valid_ipv6(): void {
		$this->assertSame( '::1', Sanitizer::sanitize_ip( '::1' ) );
		$this->assertSame( '2001:db8::1', Sanitizer::sanitize_ip( '2001:db8::1' ) );
		$this->assertSame(
			'fe80::1ff:fe23:4567:890a',
			Sanitizer::sanitize_ip( 'fe80::1ff:fe23:4567:890a' )
		);
	}

	public function test_sanitize_ip_rejects_invalid(): void {
		$this->assertSame( '', Sanitizer::sanitize_ip( 'not-an-ip' ) );
		$this->assertSame( '', Sanitizer::sanitize_ip( '999.999.999.999' ) );
		$this->assertSame( '', Sanitizer::sanitize_ip( '' ) );
		$this->assertSame( '', Sanitizer::sanitize_ip( '<script>alert(1)</script>' ) );
	}

	public function test_sanitize_ip_trims_whitespace(): void {
		$this->assertSame( '192.168.1.1', Sanitizer::sanitize_ip( '  192.168.1.1  ' ) );
	}
}
