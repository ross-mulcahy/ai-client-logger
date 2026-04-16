<?php
/**
 * No-op logger used in testing.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * No-op logger used in testing or fallback scenarios.
 */
class NullLogger implements LoggerInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param LogContext $context The log context to discard.
	 */
	public function write( LogContext $context ): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return true;
	}
}
