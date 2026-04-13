<?php
/**
 * Value object representing the structured context for a single AI call.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

class LogContext {

	public int $user_id = 0;
	public string $user_login = '';

	/** @var string[] */
	public array $user_roles = [];

	public string $action = 'unknown';
	public string $provider = 'unknown';
	public string $model = '';
	public string $result_id = '';
	public string $prompt = '';
	public string $response = '';
	public int $prompt_tokens = 0;
	public int $completion_tokens = 0;
	public ?int $thought_tokens = null;
	public int $total_tokens = 0;
	public int $duration_ms = 0;
	public string $status = 'success';
	public string $error_code = '';
	public string $error_message = '';
	public string $ip_address = '';
	public int $site_id = 1;
	public string $raw_response = '';

	/** @var string[] */
	public array $feature_flags = [];

	/**
	 * Build a LogContext from an AfterGenerateResultEvent.
	 *
	 * @param object $event       The AfterGenerateResultEvent object.
	 * @param int    $duration_ms Elapsed time in milliseconds.
	 * @return self
	 */
	public static function from_after_event( object $event, int $duration_ms ): self {
		$context              = new self();
		$context->duration_ms = $duration_ms;
		$context->site_id     = get_current_blog_id();

		self::populate_current_user( $context );

		// CapabilityEnum::value maps directly to the ai_action taxonomy slug.
		$capability      = $event->getCapability();
		$context->action = $capability ? sanitize_key( $capability->value ) : 'unknown';

		$result             = $event->getResult();
		$context->result_id = sanitize_text_field( $result->getId() );
		$context->model     = sanitize_text_field( $result->getModelMetadata()->getId() );
		$context->provider  = sanitize_key( $result->getProviderMetadata()->getId() );

		$usage                      = $result->getTokenUsage();
		$context->prompt_tokens     = absint( $usage->getPromptTokens() );
		$context->completion_tokens = absint( $usage->getCompletionTokens() );
		$context->total_tokens      = absint( $usage->getTotalTokens() );
		$context->thought_tokens    = $usage->getThoughtTokens() !== null
										? absint( $usage->getThoughtTokens() )
										: null;

		// toText() throws for non-text results (image, audio, video) — that is still a success.
		try {
			$context->response = wp_kses_post( $result->toText() );
			$context->status   = 'success';
		} catch ( \Exception $e ) {
			$context->response = '';
			$context->status   = 'success';
		}

		$context->prompt = self::build_prompt_from_messages( $event->getMessages() );

		$context->raw_response = wp_json_encode( $result->getAdditionalData() ) ?: '';

		return $context;
	}

	/**
	 * Build a LogContext from a legacy PromptBuilder result.
	 *
	 * @param array       $messages     Prompt messages.
	 * @param string|null $action       Action slug.
	 * @param object      $result       Generative result object.
	 * @param int         $duration_ms  Elapsed time in milliseconds.
	 * @return self
	 */
	public static function from_legacy_result( array $messages, ?string $action, object $result, int $duration_ms ): self {
		$context              = new self();
		$context->duration_ms = $duration_ms;
		$context->site_id     = get_current_blog_id();

		self::populate_current_user( $context );

		$context->action = $action ? sanitize_key( $action ) : 'unknown';

		if ( method_exists( $result, 'getId' ) ) {
			$context->result_id = sanitize_text_field( $result->getId() );
		}

		if ( method_exists( $result, 'getModelMetadata' ) && $result->getModelMetadata() ) {
			$context->model = sanitize_text_field( $result->getModelMetadata()->getId() );
		}

		if ( method_exists( $result, 'getProviderMetadata' ) && $result->getProviderMetadata() ) {
			$context->provider = sanitize_key( $result->getProviderMetadata()->getId() );
		}

		if ( method_exists( $result, 'getTokenUsage' ) && $result->getTokenUsage() ) {
			$usage                      = $result->getTokenUsage();
			$context->prompt_tokens     = absint( $usage->getPromptTokens() );
			$context->completion_tokens = absint( $usage->getCompletionTokens() );
			$context->total_tokens      = absint( $usage->getTotalTokens() );
			$context->thought_tokens    = method_exists( $usage, 'getThoughtTokens' ) && $usage->getThoughtTokens() !== null
				? absint( $usage->getThoughtTokens() )
				: null;
		}

		try {
			$context->response = method_exists( $result, 'toText' ) ? wp_kses_post( $result->toText() ) : '';
			$context->status   = 'success';
		} catch ( \Exception $exception ) {
			$context->response = '';
			$context->status   = 'success';
		}

		$context->prompt = self::build_prompt_from_messages( $messages );

		if ( method_exists( $result, 'getAdditionalData' ) ) {
			$context->raw_response = wp_json_encode( $result->getAdditionalData() ) ?: '';
		}

		return $context;
	}

	/**
	 * Build a LogContext from a legacy PromptBuilder exception.
	 *
	 * @param array       $messages      Prompt messages.
	 * @param string|null $action        Action slug.
	 * @param string      $provider_hint Provider hint.
	 * @param \Throwable  $throwable     Exception thrown during generation.
	 * @param int         $duration_ms   Elapsed time in milliseconds.
	 * @return self
	 */
	public static function from_legacy_error( array $messages, ?string $action, string $provider_hint, \Throwable $throwable, int $duration_ms ): self {
		$context              = new self();
		$context->duration_ms = $duration_ms;
		$context->site_id     = get_current_blog_id();

		self::populate_current_user( $context );

		$context->action        = $action ? sanitize_key( $action ) : 'unknown';
		$context->provider      = $provider_hint !== '' ? sanitize_key( $provider_hint ) : 'unknown';
		$context->status        = 'error';
		$context->error_code    = sanitize_key( $throwable->getCode() ? (string) $throwable->getCode() : 'prompt_builder_error' );
		$context->error_message = sanitize_text_field( $throwable->getMessage() );
		$context->prompt        = self::build_prompt_from_messages( $messages );

		return $context;
	}

	/**
	 * Populate the current user details onto the context.
	 *
	 * @param self $context Log context.
	 * @return void
	 */
	private static function populate_current_user( self $context ): void {
		$user                = wp_get_current_user();
		$context->user_id    = absint( $user->ID );
		$context->user_login = sanitize_user( $user->user_login );
		$context->user_roles = array_map( 'sanitize_key', (array) $user->roles );
	}

	/**
	 * Extract prompt text from an array of message objects.
	 *
	 * @param array $messages Message objects.
	 * @return string
	 */
	private static function build_prompt_from_messages( array $messages ): string {
		$prompt_parts = [];

		foreach ( $messages as $message ) {
			if ( ! is_object( $message ) || ! method_exists( $message, 'getParts' ) ) {
				continue;
			}

			foreach ( $message->getParts() as $part ) {
				if ( ! is_object( $part ) || ! method_exists( $part, 'getText' ) ) {
					continue;
				}

				$text = $part->getText();
				if ( $text !== null ) {
					$prompt_parts[] = $text;
				}
			}
		}

		return wp_kses_post( implode( "\n\n", $prompt_parts ) );
	}
}
