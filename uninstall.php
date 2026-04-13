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

global $wpdb;

// Drop the stats table.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query(
	$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ai_logger_stats' )
);

// Delete all ai_log_entry posts in batches.
do {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$post_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM %i WHERE post_type = %s LIMIT 100",
			$wpdb->posts,
			'ai_log_entry'
		)
	);

	foreach ( $post_ids as $post_id ) {
		wp_delete_post( (int) $post_id, true );
	}
} while ( ! empty( $post_ids ) );

// Delete taxonomy terms.
$taxonomies = [ 'ai_provider', 'ai_action' ];
foreach ( $taxonomies as $taxonomy ) {
	$terms = get_terms(
		[
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
		]
	);
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term_id ) {
			wp_delete_term( (int) $term_id, $taxonomy );
		}
	}
}

// Delete plugin options.
delete_option( 'wp_ai_logger_settings' );
delete_option( 'wp_ai_logger_db_version' );
delete_site_option( 'wp_ai_logger_settings' );
delete_site_transient( 'wp_ai_logger_network_stats_cache' );

// Remove custom capabilities from all roles.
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
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		foreach ( $capabilities as $cap ) {
			$role->remove_cap( $cap );
		}
	}
}
