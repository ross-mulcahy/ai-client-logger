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
		add_action( 'init', [ $this, 'bootstrap_event_dispatcher' ], 20 );
		add_filter( 'wp_ai_client_default_request_timeout', [ $this, 'bridge_prompt_builder_event_dispatcher' ], 1 );
		add_action( 'wp_ai_client_before_generate_result', [ $this, 'capture_start_time' ], 10, 1 );
		add_action( 'wp_ai_client_after_generate_result', [ $this, 'handle_response' ], 10, 1 );
	}

	/**
	 * Ensure legacy wp-ai-client installs dispatch WordPress action hooks.
	 *
	 * Some plugins bundle the AI Client package classes directly without
	 * bootstrapping its WordPress integration layer. In that case the SDK events
	 * exist, but the WordPress action bridge is never registered.
	 */
	public function bootstrap_event_dispatcher(): void {
		if ( function_exists( 'wp_has_ai_client' ) && wp_has_ai_client() ) {
			return;
		}

		$ai_client_class = '\WordPress\AiClient\AiClient';
		$dispatcher_class = '\WordPress\AI_Client\Events\WordPress_Event_Dispatcher';

		if ( ! class_exists( $ai_client_class ) || ! class_exists( $dispatcher_class ) ) {
			return;
		}

		$ai_client_class::setEventDispatcher( new $dispatcher_class() );
	}

	/**
	 * Bridge the SDK event dispatcher into legacy wp-ai-client prompt builders.
	 *
	 * Older wrapper builds instantiate the underlying SDK PromptBuilder without
	 * passing along the globally configured dispatcher, which prevents the
	 * wp_ai_client_* WordPress hooks from ever firing.
	 *
	 * @param int $timeout Default request timeout.
	 * @return int
	 */
	public function bridge_prompt_builder_event_dispatcher( int $timeout ): int {
		$wrapper = $this->find_prompt_builder_from_backtrace();
		if ( ! $wrapper ) {
			return $timeout;
		}

		$ai_client_class = '\WordPress\AiClient\AiClient';
		if ( ! class_exists( $ai_client_class ) || ! method_exists( $ai_client_class, 'getEventDispatcher' ) ) {
			return $timeout;
		}

		$dispatcher = $ai_client_class::getEventDispatcher();
		if ( ! is_object( $dispatcher ) ) {
			return $timeout;
		}

		try {
			$builder = $this->get_private_property_value( $wrapper, 'builder' );
			if ( ! is_object( $builder ) ) {
				return $timeout;
			}

			if ( is_object( $this->get_private_property_value( $builder, 'eventDispatcher' ) ) ) {
				return $timeout;
			}

			$this->set_private_property_value( $builder, 'eventDispatcher', $dispatcher );
		} catch ( \ReflectionException $exception ) {
			return $timeout;
		}

		return $timeout;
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

	/**
	 * Find a wp-ai-client wrapper instance in the current call stack.
	 *
	 * @return object|null
	 */
	private function find_prompt_builder_from_backtrace(): ?object {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 8 ) as $frame ) {
			if ( empty( $frame['object'] ) || ! is_object( $frame['object'] ) ) {
				continue;
			}

			if (
				$frame['object'] instanceof \WordPress\AI_Client\Builders\Prompt_Builder
				|| $frame['object'] instanceof \WordPress\AI_Client\Builders\Prompt_Builder_With_WP_Error
			) {
				return $frame['object'];
			}
		}

		return null;
	}

	/**
	 * Read a private property value from an object or one of its parents.
	 *
	 * @param object $object        The object to inspect.
	 * @param string $property_name Property name.
	 * @return mixed
	 *
	 * @throws \ReflectionException When the property does not exist.
	 */
	private function get_private_property_value( object $object, string $property_name ) {
		$reflection = new \ReflectionObject( $object );

		while ( $reflection ) {
			if ( $reflection->hasProperty( $property_name ) ) {
				$property = $reflection->getProperty( $property_name );
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}

				return $property->getValue( $object );
			}

			$reflection = $reflection->getParentClass();
		}

		throw new \ReflectionException( sprintf( 'Property %s not found.', $property_name ) );
	}

	/**
	 * Set a private property value on an object or one of its parents.
	 *
	 * @param object $object        The object to inspect.
	 * @param string $property_name Property name.
	 * @param mixed  $value         New property value.
	 *
	 * @throws \ReflectionException When the property does not exist.
	 */
	private function set_private_property_value( object $object, string $property_name, $value ): void {
		$reflection = new \ReflectionObject( $object );

		while ( $reflection ) {
			if ( $reflection->hasProperty( $property_name ) ) {
				$property = $reflection->getProperty( $property_name );
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}
				$property->setValue( $object, $value );
				return;
			}

			$reflection = $reflection->getParentClass();
		}

		throw new \ReflectionException( sprintf( 'Property %s not found.', $property_name ) );
	}
}
