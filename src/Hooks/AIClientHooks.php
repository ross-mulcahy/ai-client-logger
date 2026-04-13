<?php
/**
 * Attaches to WordPress AI Client actions/filters to capture log data.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Hooks;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Logger\LoggerRegistry;
use WP_AI_Logger\Logger\LogContext;

class AIClientHooks {

	private LoggerRegistry $registry;
	private ?float $start_time = null;

	/**
	 * @param LoggerRegistry $registry The logger registry.
	 */
	public function __construct( LoggerRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_ai_client_before_generate_result', [ $this, 'capture_start_time' ], 10, 1 );
		add_action( 'wp_ai_client_after_generate_result', [ $this, 'handle_response' ], 10, 1 );
	}

	/**
	 * Record the start time before an AI call.
	 *
	 * @param object $event The BeforeGenerateResultEvent object.
	 */
	public function capture_start_time( object $event ): void {
		$this->start_time = microtime( true );
	}

	/**
	 * Handle the response from an AI call.
	 *
	 * @param object $event The AfterGenerateResultEvent object.
	 */
	public function handle_response( object $event ): void {
		$start            = $this->start_time ?? microtime( true );
		$duration_ms      = (int) round( ( microtime( true ) - $start ) * 1000 );
		$this->start_time = null;

		/**
		 * Filters whether a specific AI call should be logged.
		 *
		 * @param bool   $should_log Default true.
		 * @param object $event      The AfterGenerateResultEvent object.
		 */
		if ( ! apply_filters( 'wp_ai_logger/should_log', true, $event ) ) {
			return;
		}

		$context = LogContext::from_after_event( $event, $duration_ms );
		$this->registry->write( $context );
	}
}
