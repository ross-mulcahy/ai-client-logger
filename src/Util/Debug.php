<?php
/**
 * Lightweight debug logging for runtime diagnostics.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Emits optional diagnostic breadcrumbs for runtime troubleshooting.
 */
class Debug {

	/**
	 * Whether debug logging is enabled.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$enabled = defined( 'WP_AI_LOGGER_DEBUG' )
			? (bool) WP_AI_LOGGER_DEBUG
			: ( defined( 'WP_DEBUG' ) && WP_DEBUG );

		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters( 'wp_ai_logger/debug_enabled', $enabled );
		}

		return $enabled;
	}

	/**
	 * Write a debug breadcrumb to the PHP error log.
	 *
	 * @param string $event   Event name.
	 * @param array  $context Optional context.
	 * @return void
	 */
	public static function log( string $event, array $context = [] ): void {
		if ( ! self::enabled() ) {
			return;
		}

		$payload = [ 'event' => $event ];

		if ( ! empty( $context ) ) {
			$payload = array_merge( $payload, self::normalize_array( $context ) );
		}

		$message = self::encode_payload( $payload );

		error_log( 'AI Client Logger: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Encode a normalized payload for logging.
	 *
	 * @param array $payload Normalized payload.
	 * @return string
	 */
	private static function encode_payload( array $payload ): string {
		if ( function_exists( 'wp_json_encode' ) ) {
			$message = wp_json_encode( $payload );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress helpers are unavailable in isolated unit tests.
			$message = json_encode( $payload );
		}

		return false === $message ? '' : $message;
	}

	/**
	 * Normalize an array for safe logging.
	 *
	 * @param array $data Input array.
	 * @return array
	 */
	private static function normalize_array( array $data ): array {
		$normalized = [];

		foreach ( $data as $key => $value ) {
			$normalized[ $key ] = self::normalize_value( $value );
		}

		return $normalized;
	}

	/**
	 * Normalize a single value for safe logging.
	 *
	 * @param mixed $value Value to normalize.
	 * @return mixed
	 */
	private static function normalize_value( $value ) {
		if ( is_scalar( $value ) || null === $value ) {
			return $value;
		}

		if ( is_array( $value ) ) {
			return self::normalize_array( $value );
		}

		if ( $value instanceof \WP_Error ) {
			return [
				'code'    => $value->get_error_code(),
				'message' => $value->get_error_message(),
			];
		}

		if ( is_object( $value ) ) {
			return get_class( $value );
		}

		return (string) $value;
	}
}
