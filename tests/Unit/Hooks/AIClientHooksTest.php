<?php
/**
 * Unit tests for AIClientHooks compatibility bridges.
 *
 * @package WP_AI_Logger
 */

namespace WordPress\AiClient;

class AiClient {

	private static $event_dispatcher;

	public static function setEventDispatcher( $dispatcher ): void {
		self::$event_dispatcher = $dispatcher;
	}

	public static function getEventDispatcher() {
		return self::$event_dispatcher;
	}
}

namespace WordPress\AiClient\Builders;

class PromptBuilder {

	private $eventDispatcher;
}

namespace WordPress\AI_Client\Events;

class WordPress_Event_Dispatcher {
}

namespace WordPress\AI_Client\Builders;

class Prompt_Builder {

	private $builder;

	public function __construct( object $builder, callable $callback ) {
		$this->builder = $builder;
		$callback( 30 );
	}
}

class Prompt_Builder_With_WP_Error extends Prompt_Builder {
}

namespace WP_AI_Logger\Tests\Unit\Hooks;

use PHPUnit\Framework\TestCase;
use WP_AI_Logger\Hooks\AIClientHooks;
use WP_AI_Logger\Logger\LoggerRegistry;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Builders\PromptBuilder;
use WordPress\AI_Client\Builders\Prompt_Builder_With_WP_Error;
use WordPress\AI_Client\Events\WordPress_Event_Dispatcher;

class AIClientHooksTest extends TestCase {

	public function test_bridge_prompt_builder_event_dispatcher_sets_sdk_dispatcher(): void {
		$hooks      = new AIClientHooks( new LoggerRegistry() );
		$dispatcher = new WordPress_Event_Dispatcher();
		$sdk_builder = new PromptBuilder();

		AiClient::setEventDispatcher( $dispatcher );

		$result = new Prompt_Builder_With_WP_Error(
			$sdk_builder,
			[ $hooks, 'bridge_prompt_builder_event_dispatcher' ]
		);

		$this->assertInstanceOf( Prompt_Builder_With_WP_Error::class, $result );

		$reflection = new \ReflectionObject( $sdk_builder );
		$property   = $reflection->getProperty( 'eventDispatcher' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}

		$this->assertSame( $dispatcher, $property->getValue( $sdk_builder ) );
	}
}
