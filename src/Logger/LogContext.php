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

		$user                = wp_get_current_user();
		$context->user_id    = absint( $user->ID );
		$context->user_login = sanitize_user( $user->user_login );
		$context->user_roles = array_map( 'sanitize_key', (array) $user->roles );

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

		// Extract text from each message part sent to the model.
		$prompt_parts = [];
		foreach ( $event->getMessages() as $message ) {
			foreach ( $message->getParts() as $part ) {
				$text = $part->getText();
				if ( $text !== null ) {
					$prompt_parts[] = $text;
				}
			}
		}
		$context->prompt = wp_kses_post( implode( "\n\n", $prompt_parts ) );

		$context->raw_response = wp_json_encode( $result->getAdditionalData() ) ?: '';

		return $context;
	}
}
