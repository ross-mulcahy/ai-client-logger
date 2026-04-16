<?php
/**
 * Fallback logger wrapper for older php-ai-client builds without event dispatch.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Hooks;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Logger\LoggerRegistry;
use WP_AI_Logger\Logger\LogContext;
use WP_AI_Logger\Util\Debug;

/**
 * Proxy around legacy prompt builders that logs results when SDK events are unavailable.
 */
class LegacyPromptBuilderProxy extends \WordPress\AiClient\Builders\PromptBuilder {

	/**
	 * Logger registry used to persist results.
	 *
	 * @var LoggerRegistry
	 */
	private LoggerRegistry $logger_registry;

	/**
	 * Create the legacy prompt builder proxy.
	 *
	 * @param \WordPress\AiClient\Providers\ProviderRegistry $provider_registry Provider registry.
	 * @param LoggerRegistry                                 $logger_registry   Logger registry.
	 */
	public function __construct( \WordPress\AiClient\Providers\ProviderRegistry $provider_registry, LoggerRegistry $logger_registry ) {
		parent::__construct( $provider_registry );
		$this->logger_registry = $logger_registry;
	}

	/**
	 * Create a logging proxy from an existing legacy prompt builder.
	 *
	 * @param \WordPress\AiClient\Builders\PromptBuilder $builder         Existing prompt builder.
	 * @param LoggerRegistry                             $logger_registry Logger registry.
	 * @return self
	 *
	 * @throws \ReflectionException When required builder properties cannot be read.
	 */
	public static function from_builder( \WordPress\AiClient\Builders\PromptBuilder $builder, LoggerRegistry $logger_registry ): self {
		$registry = self::get_private_property_value( $builder, 'registry' );
		$proxy    = new self( $registry, $logger_registry );

		$proxy->messages = $builder->messages;
		$proxy->model    = $builder->model;
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Upstream SDK property name.
		$proxy->modelPreferenceKeys = $builder->modelPreferenceKeys;
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Upstream SDK property name.
		$proxy->providerIdOrClassName = $builder->providerIdOrClassName;
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Upstream SDK property name.
		$proxy->modelConfig = $builder->modelConfig;
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Upstream SDK property name.
		$proxy->requestOptions = $builder->requestOptions;

		return $proxy;
	}

	/**
	 * Log the generation outcome around the legacy builder's execution path.
	 *
	 * @param \WordPress\AiClient\Providers\Models\Enums\CapabilityEnum|null $capability Requested capability.
	 * @return \WordPress\AiClient\Results\DTO\GenerativeAiResult
	 *
	 * @throws \Throwable Re-throws any provider exception after logging it.
	 */
	public function generateResult( ?\WordPress\AiClient\Providers\Models\Enums\CapabilityEnum $capability = null ): \WordPress\AiClient\Results\DTO\GenerativeAiResult {
		$start = microtime( true );

		Debug::log(
			'legacy_prompt_builder:generate_result:start',
			[
				'capability' => $capability ? $capability->value : null,
			]
		);

		try {
			$result      = parent::generateResult( $capability );
			$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
			$context     = LogContext::from_legacy_result(
				$this->messages,
				$capability ? $capability->value : null,
				$result,
				$duration_ms
			);

			$this->logger_registry->write( $context );

			Debug::log(
				'legacy_prompt_builder:generate_result:logged',
				[
					'capability'  => $capability ? $capability->value : null,
					'provider'    => $context->provider,
					'model'       => $context->model,
					'duration_ms' => $duration_ms,
				]
			);

			return $result;
		} catch ( \Throwable $throwable ) {
			$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
			$context     = LogContext::from_legacy_error(
				$this->messages,
				$capability ? $capability->value : null,
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Upstream SDK property name.
				(string) ( $this->providerIdOrClassName ?? '' ),
				$throwable,
				$duration_ms
			);

			$this->logger_registry->write( $context );

			Debug::log(
				'legacy_prompt_builder:generate_result:error_logged',
				[
					'capability'  => $capability ? $capability->value : null,
					'provider'    => $context->provider,
					'error_code'  => $context->error_code,
					'duration_ms' => $duration_ms,
				]
			);

			throw $throwable;
		}
	}

	/**
	 * Read a private property value from an object.
	 *
	 * @param object $target_object Object to inspect.
	 * @param string $property_name Property name.
	 * @return mixed
	 *
	 * @throws \ReflectionException When the property cannot be found.
	 */
	private static function get_private_property_value( object $target_object, string $property_name ) {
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
}
