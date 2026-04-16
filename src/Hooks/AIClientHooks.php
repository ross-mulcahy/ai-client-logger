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
use WP_AI_Logger\Util\Debug;

/**
 * Bridges WordPress AI Client lifecycle events into the plugin logger pipeline.
 */
class AIClientHooks {

	/**
	 * Logger registry.
	 *
	 * @var LoggerRegistry
	 */
	private LoggerRegistry $registry;

	/**
	 * Start timestamp for the current AI request.
	 *
	 * @var float|null
	 */
	private ?float $start_time = null;

	/**
	 * Create the AI Client hook bridge.
	 *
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

		Debug::log( 'ai_client_hooks:registered' );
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
			Debug::log( 'bootstrap_event_dispatcher:wp_has_ai_client_true' );
			return;
		}

		$ai_client_class  = '\WordPress\AiClient\AiClient';
		$dispatcher_class = '\WordPress\AI_Client\Events\WordPress_Event_Dispatcher';

		if ( ! class_exists( $ai_client_class ) || ! class_exists( $dispatcher_class ) ) {
			Debug::log(
				'bootstrap_event_dispatcher:missing_classes',
				[
					'ai_client_class_exists'  => class_exists( $ai_client_class ),
					'dispatcher_class_exists' => class_exists( $dispatcher_class ),
				]
			);
			return;
		}

		$ai_client_class::setEventDispatcher( new $dispatcher_class() );
		Debug::log( 'bootstrap_event_dispatcher:dispatcher_set' );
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
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Required to locate legacy wrapper instances at runtime.
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 8 );
		$classes   = $this->extract_backtrace_object_classes( $backtrace );

		Debug::log(
			'bridge_prompt_builder_event_dispatcher:entered',
			[
				'timeout'        => $timeout,
				'object_classes' => $classes,
			]
		);

		$wrapper = $this->find_prompt_builder_from_backtrace( $backtrace );
		if ( ! $wrapper ) {
			Debug::log(
				'bridge_prompt_builder_event_dispatcher:no_wrapper_found',
				[
					'object_classes' => $classes,
				]
			);
			return $timeout;
		}

		$ai_client_class = '\WordPress\AiClient\AiClient';
		if ( ! class_exists( $ai_client_class ) || ! method_exists( $ai_client_class, 'getEventDispatcher' ) ) {
			Debug::log( 'bridge_prompt_builder_event_dispatcher:missing_ai_client_getter' );
			return $timeout;
		}

		$dispatcher = $ai_client_class::getEventDispatcher();
		if ( ! is_object( $dispatcher ) ) {
			Debug::log( 'bridge_prompt_builder_event_dispatcher:no_dispatcher' );
			return $timeout;
		}

		try {
			$builder = $this->get_private_property_value( $wrapper, 'builder' );
			if ( ! is_object( $builder ) ) {
				Debug::log( 'bridge_prompt_builder_event_dispatcher:no_builder_instance' );
				return $timeout;
			}

			$supports_event_dispatch = $this->builder_supports_event_dispatch( $builder );
			$requires_legacy_proxy   = $this->builder_requires_legacy_proxy( $builder, $dispatcher );

			Debug::log(
				'bridge_prompt_builder_event_dispatcher:builder_resolved',
				[
					'wrapper_class'           => get_class( $wrapper ),
					'builder_class'           => get_class( $builder ),
					'dispatcher_class'        => get_class( $dispatcher ),
					'supports_event_dispatch' => $supports_event_dispatch,
					'requires_legacy_proxy'   => $requires_legacy_proxy,
				]
			);

			if ( $supports_event_dispatch ) {
				if ( is_object( $this->get_private_property_value( $builder, 'eventDispatcher' ) ) ) {
					Debug::log( 'bridge_prompt_builder_event_dispatcher:already_set' );
				} else {
					$this->set_private_property_value( $builder, 'eventDispatcher', $dispatcher );
					Debug::log(
						'bridge_prompt_builder_event_dispatcher:injected',
						[
							'wrapper_class' => get_class( $wrapper ),
							'builder_class' => get_class( $builder ),
						]
					);
				}
			}

			if ( $requires_legacy_proxy ) {
				$proxy = LegacyPromptBuilderProxy::from_builder( $builder, $this->registry );
				$this->set_private_property_value( $wrapper, 'builder', $proxy );
				Debug::log(
					'bridge_prompt_builder_event_dispatcher:legacy_proxy_installed',
					[
						'wrapper_class' => get_class( $wrapper ),
						'builder_class' => get_class( $builder ),
					]
				);
			}
		} catch ( \ReflectionException $exception ) {
			Debug::log(
				'bridge_prompt_builder_event_dispatcher:reflection_failed',
				[
					'message' => $exception->getMessage(),
				]
			);
			return $timeout;
		}

		return $timeout;
	}

	/**
	 * Determine whether the builder supports SDK event dispatch natively.
	 *
	 * @param object $builder SDK prompt builder instance.
	 * @return bool
	 */
	private function builder_supports_event_dispatch( object $builder ): bool {
		try {
			$this->get_private_property_value( $builder, 'eventDispatcher' );
			return true;
		} catch ( \ReflectionException $exception ) {
			return false;
		}
	}

	/**
	 * Determine whether the builder needs the legacy proxy fallback.
	 *
	 * @param object $builder    SDK prompt builder instance.
	 * @param object $dispatcher SDK dispatcher instance.
	 * @return bool
	 */
	private function builder_requires_legacy_proxy( object $builder, object $dispatcher ): bool {
		if ( ! is_a( $builder, '\WordPress\AiClient\Builders\PromptBuilder' ) ) {
			return false;
		}

		if ( ! class_exists( '\WordPress\AiClient\Providers\ProviderRegistry' ) ) {
			return false;
		}

		if ( ! $this->dispatcher_is_wordpress_bridge( $dispatcher ) ) {
			return true;
		}

		return ! method_exists( $builder, 'dispatchEvent' );
	}

	/**
	 * Determine whether the dispatcher is the WordPress action bridge.
	 *
	 * @param object $dispatcher SDK dispatcher instance.
	 * @return bool
	 */
	private function dispatcher_is_wordpress_bridge( object $dispatcher ): bool {
		$bridge_class = '\WordPress\AI_Client\Events\WordPress_Event_Dispatcher';

		return class_exists( $bridge_class ) && is_a( $dispatcher, $bridge_class );
	}

	/**
	 * Record the start time before an AI call.
	 *
	 * @param object $event The BeforeGenerateResultEvent object.
	 */
	public function capture_start_time( object $event ): void {
		$this->start_time = microtime( true );
		Debug::log(
			'before_generate_result',
			[
				'event_class' => get_class( $event ),
			]
		);
	}

	/**
	 * Handle the response from an AI call.
	 *
	 * @param object $event The AfterGenerateResultEvent object.
	 */
	public function handle_response( object $event ): void {
		$had_start_time   = null !== $this->start_time;
		$start            = $this->start_time ?? microtime( true );
		$duration_ms      = (int) round( ( microtime( true ) - $start ) * 1000 );
		$this->start_time = null;

		Debug::log(
			'after_generate_result:received',
			[
				'event_class'   => get_class( $event ),
				'duration_ms'   => $duration_ms,
				'start_was_set' => $had_start_time,
			]
		);

		/**
		 * Filters whether a specific AI call should be logged.
		 *
		 * @param bool   $should_log Default true.
		 * @param object $event      The AfterGenerateResultEvent object.
		 */
		if ( ! apply_filters( 'wp_ai_logger/should_log', true, $event ) ) {
			Debug::log( 'after_generate_result:skipped_by_filter' );
			return;
		}

		try {
			$context = LogContext::from_after_event( $event, $duration_ms );
		} catch ( \Throwable $throwable ) {
			Debug::log(
				'after_generate_result:context_failed',
				[
					'message' => $throwable->getMessage(),
				]
			);
			return;
		}

		Debug::log(
			'after_generate_result:context_built',
			[
				'action'   => $context->action,
				'provider' => $context->provider,
				'model'    => $context->model,
				'user_id'  => $context->user_id,
				'site_id'  => $context->site_id,
				'status'   => $context->status,
			]
		);

		try {
			$this->registry->write( $context );
			Debug::log( 'after_generate_result:registry_write_complete' );
		} catch ( \Throwable $throwable ) {
			Debug::log(
				'after_generate_result:registry_write_failed',
				[
					'message' => $throwable->getMessage(),
				]
			);
		}
	}

	/**
	 * Find a wp-ai-client wrapper instance in the current call stack.
	 *
	 * @param array<int, array<string, mixed>>|null $backtrace Captured backtrace frames.
	 * @return object|null
	 */
	private function find_prompt_builder_from_backtrace( ?array $backtrace = null ): ?object {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Required to inspect the live call stack when no backtrace is injected.
		foreach ( $backtrace ?? debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 8 ) as $frame ) {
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
	 * Extract distinct object class names from a backtrace for debugging.
	 *
	 * @param array<int, array<string, mixed>> $backtrace Captured backtrace frames.
	 * @return array<int, string>
	 */
	private function extract_backtrace_object_classes( array $backtrace ): array {
		$classes = [];

		foreach ( $backtrace as $frame ) {
			if ( empty( $frame['object'] ) || ! is_object( $frame['object'] ) ) {
				continue;
			}

			$classes[] = get_class( $frame['object'] );
		}

		return array_values( array_unique( $classes ) );
	}

	/**
	 * Read a private property value from an object or one of its parents.
	 *
	 * @param object $target_object The object to inspect.
	 * @param string $property_name Property name.
	 * @return mixed
	 *
	 * @throws \ReflectionException When the property does not exist.
	 */
	private function get_private_property_value( object $target_object, string $property_name ) {
		$reflection = new \ReflectionObject( $target_object );

		while ( $reflection ) {
			if ( $reflection->hasProperty( $property_name ) ) {
				$property = $reflection->getProperty( $property_name );
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}

				return $property->getValue( $target_object );
			}

			$reflection = $reflection->getParentClass();
		}

		throw new \ReflectionException( sprintf( 'Property %s not found.', esc_html( $property_name ) ) );
	}

	/**
	 * Set a private property value on an object or one of its parents.
	 *
	 * @param object $target_object The object to inspect.
	 * @param string $property_name Property name.
	 * @param mixed  $value         New property value.
	 *
	 * @throws \ReflectionException When the property does not exist.
	 */
	private function set_private_property_value( object $target_object, string $property_name, $value ): void {
		$reflection = new \ReflectionObject( $target_object );

		while ( $reflection ) {
			if ( $reflection->hasProperty( $property_name ) ) {
				$property = $reflection->getProperty( $property_name );
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}
				$property->setValue( $target_object, $value );
				return;
			}

			$reflection = $reflection->getParentClass();
		}

		throw new \ReflectionException( sprintf( 'Property %s not found.', esc_html( $property_name ) ) );
	}
}
