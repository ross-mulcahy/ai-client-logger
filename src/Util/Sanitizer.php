<?php
/**
 * Centralised sanitisation helpers.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Provides reusable sanitization helpers for plugin data.
 */
class Sanitizer {

	/**
	 * Validate and sanitise an IP address (IPv4 or IPv6).
	 *
	 * @param string $ip Raw IP string.
	 * @return string Sanitised IP or empty string on failure.
	 */
	public static function sanitize_ip( string $ip ): string {
		$filtered = filter_var( trim( $ip ), FILTER_VALIDATE_IP );

		return false === $filtered ? '' : $filtered;
	}
}
