<?php
/**
 * Display-only meta boxes for the ai_log_entry edit screen.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Admin;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;
use WP_AI_Logger\Util\Capabilities;

/**
 * Registers read-only admin meta boxes for AI log entries.
 */
class MetaBoxes {

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', [ $this, 'add_meta_boxes' ] );
	}

	/**
	 * Register meta boxes.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'ai-client-logger-details',
			__( 'Log Entry Details', 'ai-client-logger' ),
			[ $this, 'render_details' ],
			AILogEntry::POST_TYPE,
			'normal',
			'high'
		);

		if ( current_user_can( Capabilities::READ_PRIVATE_AI_LOG_ENTRIES ) ) {
			add_meta_box(
				'ai-client-logger-sensitive',
				__( 'Prompt & Response', 'ai-client-logger' ),
				[ $this, 'render_sensitive' ],
				AILogEntry::POST_TYPE,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Render the details meta box.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function render_details( \WP_Post $post ): void {
		$fields = [
			__( 'User', 'ai-client-logger' )              => get_post_meta( $post->ID, '_ai_logger_user_login', true ),
			__( 'User ID', 'ai-client-logger' )           => get_post_meta( $post->ID, '_ai_logger_user_id', true ),
			__( 'Provider', 'ai-client-logger' )          => get_post_meta( $post->ID, '_ai_logger_provider', true ),
			__( 'Model', 'ai-client-logger' )             => get_post_meta( $post->ID, '_ai_logger_model', true ),
			__( 'Action', 'ai-client-logger' )            => get_post_meta( $post->ID, '_ai_logger_action', true ),
			__( 'Result ID', 'ai-client-logger' )         => get_post_meta( $post->ID, '_ai_logger_result_id', true ),
			__( 'Prompt Tokens', 'ai-client-logger' )     => get_post_meta( $post->ID, '_ai_logger_prompt_tokens', true ),
			__( 'Completion Tokens', 'ai-client-logger' ) => get_post_meta( $post->ID, '_ai_logger_completion_tokens', true ),
			__( 'Thought Tokens', 'ai-client-logger' )    => get_post_meta( $post->ID, '_ai_logger_thought_tokens', true ) ?? __( 'N/A', 'ai-client-logger' ),
			__( 'Total Tokens', 'ai-client-logger' )      => get_post_meta( $post->ID, '_ai_logger_total_tokens', true ),
			__( 'Duration (ms)', 'ai-client-logger' )     => get_post_meta( $post->ID, '_ai_logger_duration_ms', true ),
			__( 'Status', 'ai-client-logger' )            => get_post_meta( $post->ID, '_ai_logger_status', true ),
			__( 'Error Code', 'ai-client-logger' )        => get_post_meta( $post->ID, '_ai_logger_error_code', true ),
			__( 'Error Message', 'ai-client-logger' )     => get_post_meta( $post->ID, '_ai_logger_error_message', true ),
			__( 'Site ID', 'ai-client-logger' )           => get_post_meta( $post->ID, '_ai_logger_site_id', true ),
		];

		echo '<table class="widefat striped"><tbody>';
		foreach ( $fields as $label => $value ) {
			printf(
				'<tr><th style="width:30%%">%s</th><td>%s</td></tr>',
				esc_html( $label ),
				esc_html( (string) $value )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Render the sensitive data meta box (prompt/response).
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function render_sensitive( \WP_Post $post ): void {
		$prompt   = get_post_meta( $post->ID, '_ai_logger_prompt', true );
		$response = get_post_meta( $post->ID, '_ai_logger_response', true );

		echo '<h4>' . esc_html__( 'Prompt', 'ai-client-logger' ) . '</h4>';
		echo '<pre style="white-space:pre-wrap;max-height:300px;overflow:auto;background:#f0f0f0;padding:10px;">';
		echo esc_textarea( (string) $prompt );
		echo '</pre>';

		echo '<h4>' . esc_html__( 'Response', 'ai-client-logger' ) . '</h4>';
		echo '<pre style="white-space:pre-wrap;max-height:300px;overflow:auto;background:#f0f0f0;padding:10px;">';
		echo esc_textarea( (string) $response );
		echo '</pre>';
	}
}
