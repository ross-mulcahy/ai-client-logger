<?php
/**
 * Holds and dispatches to all active loggers.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Holds and dispatches to all active loggers.
 */
class LoggerRegistry {

	/**
	 * Registered logger instances.
	 *
	 * @var LoggerInterface[]
	 */
	private array $loggers = [];

	/**
	 * Add a logger to the registry.
	 *
	 * @param LoggerInterface $logger Logger instance.
	 */
	public function add( LoggerInterface $logger ): void {
		$this->loggers[] = $logger;
	}

	/**
	 * Dispatch a log context to all available loggers.
	 *
	 * @param LogContext $context The structured context for a single AI call.
	 */
	public function write( LogContext $context ): void {
		foreach ( $this->loggers as $logger ) {
			if ( $logger->is_available() ) {
				$logger->write( $context );
			}
		}
	}

	/**
	 * Remove all registered loggers.
	 */
	public function clear(): void {
		$this->loggers = [];
	}
}
