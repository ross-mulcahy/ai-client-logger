<?php
/**
 * Value object representing the structured context for a single AI call.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Value object representing a single logged AI request/response cycle.
 */
class LogContext {

	/**
	 * Current user ID.
	 *
	 * @var int
	 */
	public int $user_id = 0;

	/**
	 * Current user login.
	 *
	 * @var string
	 */
	public string $user_login = '';

	/**
	 * Current user role slugs.
	 *
	 * @var string[]
	 */
	public array $user_roles = [];

	/**
	 * Requested AI action slug.
	 *
	 * @var string
	 */
	public string $action = 'unknown';

	/**
	 * AI provider slug.
	 *
	 * @var string
	 */
	public string $provider = 'unknown';

	/**
	 * Model identifier.
	 *
	 * @var string
	 */
	public string $model = '';

	/**
	 * Remote result identifier.
	 *
	 * @var string
	 */
	public string $result_id = '';

	/**
	 * Normalized prompt text.
	 *
	 * @var string
	 */
	public string $prompt = '';

	/**
	 * Normalized response text.
	 *
	 * @var string
	 */
	public string $response = '';

	/**
	 * Prompt token count.
	 *
	 * @var int
	 */
	public int $prompt_tokens = 0;

	/**
	 * Completion token count.
	 *
	 * @var int
	 */
	public int $completion_tokens = 0;

	/**
	 * Reasoning token count when provided by the model.
	 *
	 * @var int|null
	 */
	public ?int $thought_tokens = null;

	/**
	 * Total token count.
	 *
	 * @var int
	 */
	public int $total_tokens = 0;

	/**
	 * Request duration in milliseconds.
	 *
	 * @var int
	 */
	public int $duration_ms = 0;

	/**
	 * Result status.
	 *
	 * @var string
	 */
	public string $status = 'success';

	/**
	 * Error code for failed requests.
	 *
	 * @var string
	 */
	public string $error_code = '';

	/**
	 * Error message for failed requests.
	 *
	 * @var string
	 */
	public string $error_message = '';

	/**
	 * Client IP address when enabled.
	 *
	 * @var string
	 */
	public string $ip_address = '';

	/**
	 * Site or blog ID.
	 *
	 * @var int
	 */
	public int $site_id = 1;

	/**
	 * Serialized provider response metadata.
	 *
	 * @var string
	 */
	public string $raw_response = '';

	/**
	 * Feature flags associated with the request.
	 *
	 * @var string[]
	 */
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
			$context->response = sanitize_textarea_field( $result->toText() );
			$context->status   = 'success';
		} catch ( \Exception $e ) {
			$context->response = '';
			$context->status   = 'success';
		}

		$context->prompt = self::build_prompt_from_messages( $event->getMessages() );

		$raw_response          = wp_json_encode( $result->getAdditionalData() );
		$context->raw_response = false === $raw_response ? '' : $raw_response;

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
			$context->response = method_exists( $result, 'toText' ) ? sanitize_textarea_field( $result->toText() ) : '';
			$context->status   = 'success';
		} catch ( \Exception $exception ) {
			$context->response = '';
			$context->status   = 'success';
		}

		$context->prompt = self::build_prompt_from_messages( $messages );

		if ( method_exists( $result, 'getAdditionalData' ) ) {
			$raw_response          = wp_json_encode( $result->getAdditionalData() );
			$context->raw_response = false === $raw_response ? '' : $raw_response;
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
		$context->provider      = '' !== $provider_hint ? sanitize_key( $provider_hint ) : 'unknown';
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
				if ( null !== $text ) {
					$prompt_parts[] = $text;
				}
			}
		}

		return sanitize_textarea_field( implode( "\n\n", $prompt_parts ) );
	}
}
