<?php
/**
 * Registers the ai_log_entry custom post type and its meta fields.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\CPT;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the AI log entry custom post type, status, and meta.
 */
class AILogEntry {

	public const POST_TYPE   = 'ai_log_entry';
	public const POST_STATUS = 'ai_log';

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_post_type' ] );
		add_action( 'init', [ $this, 'register_meta' ] );
		add_action( 'init', [ $this, 'register_post_status' ] );
	}

	/**
	 * Register the custom post type.
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			[
				'labels'                => [
					'name'               => __( 'AI Log Entries', 'ai-client-logger' ),
					'singular_name'      => __( 'AI Log Entry', 'ai-client-logger' ),
					'menu_name'          => __( 'AI Logs', 'ai-client-logger' ),
					'all_items'          => __( 'All Entries', 'ai-client-logger' ),
					'view_item'          => __( 'View Entry', 'ai-client-logger' ),
					'search_items'       => __( 'Search Entries', 'ai-client-logger' ),
					'not_found'          => __( 'No entries found.', 'ai-client-logger' ),
					'not_found_in_trash' => __( 'No entries in trash.', 'ai-client-logger' ),
				],
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_nav_menus'     => false,
				'show_in_rest'          => true,
				'rest_base'             => 'ai-logs',
				'rest_controller_class' => 'WP_AI_Logger\\REST\\LogsController',
				'capability_type'       => [ 'ai_log_entry', 'ai_log_entries' ],
				'map_meta_cap'          => true,
				'supports'              => [ 'title', 'custom-fields' ],
				'has_archive'           => false,
				'rewrite'               => false,
				'query_var'             => false,
				'delete_with_user'      => false,
			]
		);
	}

	/**
	 * Register the custom post status for log entries.
	 */
	public function register_post_status(): void {
		register_post_status(
			self::POST_STATUS,
			[
				'label'                     => __( 'Logged', 'ai-client-logger' ),
				'public'                    => false,
				'internal'                  => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				// translators: %s is the count of entries.
				'label_count'               => _n_noop(
					'Logged <span class="count">(%s)</span>',
					'Logged <span class="count">(%s)</span>',
					'ai-client-logger'
				),
			]
		);
	}

	/**
	 * Register all post meta fields.
	 */
	public function register_meta(): void {
		$integer_meta = [
			'_ai_logger_user_id'           => 'absint',
			'_ai_logger_prompt_tokens'     => 'absint',
			'_ai_logger_completion_tokens' => 'absint',
			'_ai_logger_total_tokens'      => 'absint',
			'_ai_logger_duration_ms'       => 'absint',
			'_ai_logger_site_id'           => 'absint',
		];

		foreach ( $integer_meta as $key => $sanitize ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				[
					'type'              => 'integer',
					'single'            => true,
					'sanitize_callback' => $sanitize,
					'show_in_rest'      => true,
					'auth_callback'     => fn() => current_user_can( 'read_ai_log_entries' ),
				]
			);
		}

		// Thought tokens is nullable integer.
		register_post_meta(
			self::POST_TYPE,
			'_ai_logger_thought_tokens',
			[
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => static function ( $value ) {
					return null === $value ? null : absint( $value );
				},
				'show_in_rest'      => true,
				'auth_callback'     => fn() => current_user_can( 'read_ai_log_entries' ),
			]
		);

		$string_meta = [
			'_ai_logger_user_login'    => 'sanitize_user',
			'_ai_logger_action'        => 'sanitize_key',
			'_ai_logger_provider'      => 'sanitize_key',
			'_ai_logger_model'         => 'sanitize_text_field',
			'_ai_logger_result_id'     => 'sanitize_text_field',
			'_ai_logger_status'        => 'sanitize_text_field',
			'_ai_logger_error_code'    => 'sanitize_text_field',
			'_ai_logger_error_message' => 'sanitize_text_field',
		];

		foreach ( $string_meta as $key => $sanitize ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				[
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => $sanitize,
					'show_in_rest'      => true,
					'auth_callback'     => fn() => current_user_can( 'read_ai_log_entries' ),
				]
			);
		}

		// Array meta fields (REST-visible).
		$array_meta = [
			'_ai_logger_user_roles'    => 'sanitize_key',
			'_ai_logger_feature_flags' => 'sanitize_text_field',
		];

		foreach ( $array_meta as $key => $item_sanitize ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				[
					'type'              => 'array',
					'single'            => true,
					'sanitize_callback' => static function ( $value ) use ( $item_sanitize ) {
						return array_map( $item_sanitize, (array) $value );
					},
					'show_in_rest'      => [
						'schema' => [
							'type'  => 'array',
							'items' => [ 'type' => 'string' ],
						],
					],
					'auth_callback'     => fn() => current_user_can( 'read_ai_log_entries' ),
				]
			);
		}

		// Sensitive meta fields — NOT exposed in default REST responses.
		$sensitive_meta = [
			'_ai_logger_prompt'       => 'sanitize_textarea_field',
			'_ai_logger_response'     => 'sanitize_textarea_field',
			'_ai_logger_raw_response' => 'sanitize_textarea_field',
		];

		foreach ( $sensitive_meta as $key => $sanitize ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				[
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => $sanitize,
					'show_in_rest'      => false,
					'auth_callback'     => fn() => current_user_can( 'read_private_ai_log_entries' ),
				]
			);
		}

		// IP address — sensitive, off by default.
		register_post_meta(
			self::POST_TYPE,
			'_ai_logger_ip_address',
			[
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => [ \WP_AI_Logger\Util\Sanitizer::class, 'sanitize_ip' ],
				'show_in_rest'      => false,
				'auth_callback'     => fn() => current_user_can( 'read_private_ai_log_entries' ),
			]
		);
	}
}
