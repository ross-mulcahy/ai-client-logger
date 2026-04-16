<?php
/**
 * Custom capability constants and role mapping.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Defines custom capabilities and their default role mappings.
 */
class Capabilities {

	public const MANAGE_AI_LOGS              = 'manage_ai_logs';
	public const READ_AI_LOG_ENTRIES         = 'read_ai_log_entries';
	public const READ_PRIVATE_AI_LOG_ENTRIES = 'read_private_ai_log_entries';
	public const DELETE_AI_LOG_ENTRIES       = 'delete_ai_log_entries';
	public const EDIT_AI_LOG_ENTRIES         = 'edit_ai_log_entries';
	public const EDIT_OTHERS_AI_LOG_ENTRIES  = 'edit_others_ai_log_entries';
	public const PUBLISH_AI_LOG_ENTRIES      = 'publish_ai_log_entries';

	/**
	 * Returns the capability map for each role.
	 *
	 * @return array<string, string[]>
	 */
	public static function get_role_map(): array {
		return [
			'administrator' => [
				self::MANAGE_AI_LOGS,
				self::READ_AI_LOG_ENTRIES,
				self::READ_PRIVATE_AI_LOG_ENTRIES,
				self::DELETE_AI_LOG_ENTRIES,
			],
			'editor'        => [
				self::READ_AI_LOG_ENTRIES,
			],
		];
	}

	/**
	 * Returns all custom capabilities defined by the plugin.
	 *
	 * @return string[]
	 */
	public static function get_all(): array {
		return [
			self::MANAGE_AI_LOGS,
			self::READ_AI_LOG_ENTRIES,
			self::READ_PRIVATE_AI_LOG_ENTRIES,
			self::DELETE_AI_LOG_ENTRIES,
			self::EDIT_AI_LOG_ENTRIES,
			self::EDIT_OTHERS_AI_LOG_ENTRIES,
			self::PUBLISH_AI_LOG_ENTRIES,
		];
	}
}
