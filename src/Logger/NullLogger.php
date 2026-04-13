<?php
/**
 * No-op logger used in testing.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

class NullLogger implements LoggerInterface {

	/**
	 * {@inheritDoc}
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
