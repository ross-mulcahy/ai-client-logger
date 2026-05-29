<?php
/**
 * Plugin uninstall cleanup.
 *
 * Drops the stats table, deletes all log entries, removes taxonomy terms,
 * deletes options/transients, and removes custom capabilities from all roles.
 *
 * @package WP_AI_Logger
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 */
function wp_ai_logger_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'wp_ai_logger_purge_logs' );

	// Drop the plugin-owned stats table during uninstall.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ai_logger_stats' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	// Delete all ai_log_entry posts in batches.
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT ID FROM %i WHERE post_type = %s LIMIT 100',
				$wpdb->posts,
				'ai_log_entry'
			)
		);

		foreach ( $post_ids as $entry_post_id ) {
			wp_delete_post( (int) $entry_post_id, true );
		}
	} while ( ! empty( $post_ids ) );

	// Delete taxonomy terms.
	$taxonomies = [ 'ai_provider', 'ai_action' ];
	foreach ( $taxonomies as $entry_taxonomy ) {
		$terms = get_terms(
			[
				'taxonomy'   => $entry_taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			]
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $entry_term_id ) {
				wp_delete_term( (int) $entry_term_id, $entry_taxonomy );
			}
		}
	}

	delete_option( 'wp_ai_logger_settings' );
	delete_option( 'wp_ai_logger_db_version' );

	wp_ai_logger_remove_site_capabilities();
}

/**
 * Remove plugin capabilities from the current site's roles.
 */
function wp_ai_logger_remove_site_capabilities(): void {
	$capabilities = [
		'manage_ai_logs',
		'read_ai_log_entries',
		'read_private_ai_log_entries',
		'delete_ai_log_entries',
		'edit_ai_log_entries',
		'edit_others_ai_log_entries',
		'publish_ai_log_entries',
	];

	global $wp_roles;
	if ( isset( $wp_roles ) ) {
		foreach ( $wp_roles->roles as $role_name => $role_data ) {
			$wp_role = get_role( $role_name );
			if ( ! $wp_role ) {
				continue;
			}
			foreach ( $capabilities as $cap ) {
				$wp_role->remove_cap( $cap );
			}
		}
	}
}

if ( is_multisite() ) {
	$wp_ai_logger_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( $wp_ai_logger_site_ids as $wp_ai_logger_site_id ) {
		switch_to_blog( (int) $wp_ai_logger_site_id );
		wp_ai_logger_uninstall_site();
		restore_current_blog();
	}

	delete_site_option( 'wp_ai_logger_settings' );
	delete_site_transient( 'wp_ai_logger_network_stats_cache' );
} else {
	wp_ai_logger_uninstall_site();
}
