<?php
/**
 * Contract all loggers must implement.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

interface LoggerInterface {

	/**
	 * Write a log context to the destination.
	 *
	 * Implementations must not throw exceptions. Failures should be handled
	 * internally (e.g. logged to PHP error_log or trigger_error with E_USER_WARNING).
	 *
	 * @param LogContext $context The structured context for a single AI call.
	 * @return bool True on success, false on failure.
	 */
	public function write( LogContext $context ): bool;

	/**
	 * Whether this logger is capable of writing in the current environment.
	 *
	 * Called by the registry before write(). Return false to skip this logger
	 * silently (e.g. Splunk logger when no endpoint is configured).
	 *
	 * @return bool
	 */
	public function is_available(): bool;
}
