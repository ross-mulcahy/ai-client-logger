<?php
/**
 * Built-in logger: writes log entries as CPT posts and upserts stats.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Logger;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Admin\SettingsPage;
use WP_AI_Logger\CPT\AILogEntry;
use WP_AI_Logger\Taxonomy\AIProvider;
use WP_AI_Logger\Taxonomy\AIAction;
use WP_AI_Logger\Util\Debug;

/**
 * Default logger implementation that persists AI activity into WordPress.
 */
class CPTLogger implements LoggerInterface {

	/**
	 * Whether the stats table has been checked during the current request.
	 *
	 * @var bool
	 */
	private static bool $stats_table_checked = false;

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param LogContext $context Structured AI request context.
	 */
	public function write( LogContext $context ): bool {
		$settings = self::get_settings();

		Debug::log(
			'cpt_logger:write_start',
			[
				'action'   => $context->action,
				'provider' => $context->provider,
				'model'    => $context->model,
				'user_id'  => $context->user_id,
				'site_id'  => $context->site_id,
				'status'   => $context->status,
			]
		);

		if ( ! $settings['logging_enabled'] ) {
			Debug::log( 'cpt_logger:skipped_logging_disabled' );
			return false;
		}

		// Check excluded roles.
		if ( ! empty( $settings['excluded_user_roles'] ) ) {
			$excluded = array_intersect( $context->user_roles, $settings['excluded_user_roles'] );
			if ( ! empty( $excluded ) ) {
				Debug::log(
					'cpt_logger:skipped_excluded_role',
					[
						'excluded_roles' => array_values( $excluded ),
					]
				);
				return false;
			}
		}

		// Check excluded actions.
		if ( in_array( $context->action, $settings['excluded_actions'], true ) ) {
			Debug::log(
				'cpt_logger:skipped_excluded_action',
				[
					'action' => $context->action,
				]
			);
			return false;
		}

		/** This action is documented in src/Logger/CPTLogger.php */
		do_action( 'wp_ai_logger/before_log', $context );

		$post_args = [
			'post_type'   => AILogEntry::POST_TYPE,
			'post_status' => AILogEntry::POST_STATUS,
			'post_title'  => sprintf(
				'%s — %s — user:%d',
				$context->action,
				$context->model,
				$context->user_id
			),
		];

		/**
		 * Filters the wp_insert_post() args before saving a log entry.
		 *
		 * @param array      $post_args Post arguments.
		 * @param LogContext  $context   The log context.
		 */
		$post_args = apply_filters( 'wp_ai_logger/log_entry_args', $post_args, $context );

		$post_id = wp_insert_post( $post_args, true );

		if ( is_wp_error( $post_id ) ) {
			/** This action is documented in src/Logger/CPTLogger.php */
			do_action( 'wp_ai_logger/log_error', $post_id, $context );
			Debug::log(
				'cpt_logger:insert_failed',
				[
					'error' => $post_id,
				]
			);
			return false;
		}

		Debug::log(
			'cpt_logger:inserted_post',
			[
				'post_id' => $post_id,
			]
		);

		$this->save_meta( $post_id, $context, $settings );
		$this->assign_terms( $post_id, $context );
		$this->upsert_stats( $context );
		$this->flush_caches();

		/**
		 * Fires after a log entry has been successfully created.
		 *
		 * @param int       $post_id The post ID of the log entry.
		 * @param LogContext $context The log context.
		 */
		do_action( 'wp_ai_logger/after_log', $post_id, $context );
		Debug::log(
			'cpt_logger:write_complete',
			[
				'post_id' => $post_id,
			]
		);

		return true;
	}

	/**
	 * Save all meta fields for a log entry.
	 *
	 * @param int        $post_id  Post ID.
	 * @param LogContext $context  Log context.
	 * @param array      $settings Plugin settings.
	 */
	private function save_meta( int $post_id, LogContext $context, array $settings ): void {
		$meta = [
			'_ai_logger_user_id'           => $context->user_id,
			'_ai_logger_user_login'        => $context->user_login,
			'_ai_logger_user_roles'        => $context->user_roles,
			'_ai_logger_action'            => $context->action,
			'_ai_logger_provider'          => $context->provider,
			'_ai_logger_model'             => $context->model,
			'_ai_logger_result_id'         => $context->result_id,
			'_ai_logger_prompt_tokens'     => $context->prompt_tokens,
			'_ai_logger_completion_tokens' => $context->completion_tokens,
			'_ai_logger_thought_tokens'    => $context->thought_tokens,
			'_ai_logger_total_tokens'      => $context->total_tokens,
			'_ai_logger_duration_ms'       => $context->duration_ms,
			'_ai_logger_status'            => $context->status,
			'_ai_logger_error_code'        => $context->error_code,
			'_ai_logger_error_message'     => $context->error_message,
			'_ai_logger_site_id'           => $context->site_id,
			'_ai_logger_feature_flags'     => $context->feature_flags,
		];

		if ( $settings['log_prompts'] ) {
			$meta['_ai_logger_prompt'] = $context->prompt;
		}

		if ( $settings['log_responses'] ) {
			$meta['_ai_logger_response']     = $context->response;
			$meta['_ai_logger_raw_response'] = $context->raw_response;
		}

		if ( $settings['log_ip_addresses'] && ! empty( $context->ip_address ) ) {
			$meta['_ai_logger_ip_address'] = $context->ip_address;
		}

		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}

		Debug::log(
			'cpt_logger:meta_saved',
			[
				'post_id'    => $post_id,
				'meta_count' => count( $meta ),
			]
		);
	}

	/**
	 * Assign taxonomy terms, creating unknown terms as needed.
	 *
	 * @param int        $post_id Post ID.
	 * @param LogContext $context Log context.
	 */
	private function assign_terms( int $post_id, LogContext $context ): void {
		// Provider taxonomy — create term if it doesn't exist.
		if ( ! term_exists( $context->provider, AIProvider::TAXONOMY ) ) {
			$provider_result = wp_insert_term( $context->provider, AIProvider::TAXONOMY );
			if ( is_wp_error( $provider_result ) ) {
				Debug::log(
					'cpt_logger:provider_term_insert_failed',
					[
						'provider' => $context->provider,
						'error'    => $provider_result,
					]
				);
			}
		}
		$provider_terms = wp_set_object_terms( $post_id, $context->provider, AIProvider::TAXONOMY );
		if ( is_wp_error( $provider_terms ) ) {
			Debug::log(
				'cpt_logger:provider_term_assign_failed',
				[
					'post_id'  => $post_id,
					'provider' => $context->provider,
					'error'    => $provider_terms,
				]
			);
		}

		// Action taxonomy — create term if it doesn't exist.
		if ( ! term_exists( $context->action, AIAction::TAXONOMY ) ) {
			$action_result = wp_insert_term( $context->action, AIAction::TAXONOMY );
			if ( is_wp_error( $action_result ) ) {
				Debug::log(
					'cpt_logger:action_term_insert_failed',
					[
						'action' => $context->action,
						'error'  => $action_result,
					]
				);
			}
		}
		$action_terms = wp_set_object_terms( $post_id, $context->action, AIAction::TAXONOMY );
		if ( is_wp_error( $action_terms ) ) {
			Debug::log(
				'cpt_logger:action_term_assign_failed',
				[
					'post_id' => $post_id,
					'action'  => $context->action,
					'error'   => $action_terms,
				]
			);
		}
	}

	/**
	 * Upsert a row in the stats table.
	 *
	 * @param LogContext $context Log context.
	 */
	private function upsert_stats( LogContext $context ): void {
		global $wpdb;

		if ( ! self::$stats_table_checked ) {
			\WP_AI_Logger\Activator::ensure_stats_table();
			self::$stats_table_checked = true;
		}

		$table_name  = $wpdb->prefix . 'ai_logger_stats';
		$error_count = 'error' === $context->status ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (period_date, provider, model, action, user_id, call_count, prompt_tokens, completion_tokens, total_tokens, error_count)
				VALUES (%s, %s, %s, %s, %d, 1, %d, %d, %d, %d)
				ON DUPLICATE KEY UPDATE
					call_count = call_count + 1,
					prompt_tokens = prompt_tokens + VALUES(prompt_tokens),
					completion_tokens = completion_tokens + VALUES(completion_tokens),
					total_tokens = total_tokens + VALUES(total_tokens),
					error_count = error_count + VALUES(error_count)',
				$table_name,
				current_time( 'Y-m-d' ),
				$context->provider,
				$context->model,
				$context->action,
				$context->user_id,
				$context->prompt_tokens,
				$context->completion_tokens,
				$context->total_tokens,
				$error_count
			)
		);

		if ( false === $result ) {
			Debug::log(
				'cpt_logger:stats_upsert_failed',
				[
					'db_error' => $wpdb->last_error,
					'provider' => $context->provider,
					'model'    => $context->model,
					'action'   => $context->action,
				]
			);
			return;
		}

		Debug::log(
			'cpt_logger:stats_upserted',
			[
				'rows' => $result,
			]
		);
	}

	/**
	 * Flush plugin cache groups after a new log entry.
	 */
	private function flush_caches(): void {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'wp_ai_logger' );
			wp_cache_flush_group( 'wp_ai_logger_stats' );
		}
	}

	/**
	 * Get plugin settings with defaults.
	 *
	 * @return array
	 */
	private static function get_settings(): array {
		return SettingsPage::get_settings();
	}
}
