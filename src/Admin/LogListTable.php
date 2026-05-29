<?php
/**
 * WP_List_Table subclass for the AI log entry list view.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Admin;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;
use WP_AI_Logger\Taxonomy\AIProvider;
use WP_AI_Logger\Taxonomy\AIAction;
use WP_AI_Logger\Util\Capabilities;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Renders the admin list table used to browse AI log entries.
 */
class LogListTable extends \WP_List_Table {

	/**
	 * Sets up the AI log list table labels.
	 */
	public function __construct() {
		parent::__construct(
			[
				'singular' => 'ai_log_entry',
				'plural'   => 'ai_log_entries',
				'ajax'     => false,
			]
		);
	}

	/**
	 * Define table columns.
	 *
	 * @return array
	 */
	public function get_columns(): array {
		return [
			'cb'       => '<input type="checkbox" />',
			'title'    => __( 'Summary', 'ai-client-logger' ),
			'user'     => __( 'User', 'ai-client-logger' ),
			'provider' => __( 'Provider', 'ai-client-logger' ),
			'model'    => __( 'Model', 'ai-client-logger' ),
			'action'   => __( 'Action', 'ai-client-logger' ),
			'tokens'   => __( 'Tokens', 'ai-client-logger' ),
			'duration' => __( 'Duration (ms)', 'ai-client-logger' ),
			'status'   => __( 'Status', 'ai-client-logger' ),
			'date'     => __( 'Date', 'ai-client-logger' ),
		];
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns(): array {
		return [
			'title'    => [ 'title', false ],
			'user'     => [ 'meta_value', false ],
			'provider' => [ 'meta_value', false ],
			'model'    => [ 'meta_value', false ],
			'tokens'   => [ 'meta_value_num', false ],
			'duration' => [ 'meta_value_num', false ],
			'status'   => [ 'meta_value', false ],
			'date'     => [ 'date', true ],
		];
	}

	/**
	 * Columns hidden by default.
	 *
	 * @return string[]
	 */
	public function get_hidden_columns(): array {
		return [ 'thought_tokens' ];
	}

	/**
	 * Define bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions(): array {
		$actions = [];

		if ( current_user_can( Capabilities::DELETE_AI_LOG_ENTRIES ) ) {
			$actions['delete'] = __( 'Delete', 'ai-client-logger' );
		}

		if ( current_user_can( Capabilities::MANAGE_AI_LOGS ) ) {
			$actions['export_csv'] = __( 'Export CSV', 'ai-client-logger' );
		}

		return $actions;
	}

	/**
	 * Prepare items for display.
	 */
	public function prepare_items(): void {
		$per_page = 20;
		$paged    = $this->get_pagenum();

		$args = [
			'post_type'      => AILogEntry::POST_TYPE,
			'post_status'    => [ AILogEntry::POST_STATUS ],
			'posts_per_page' => $per_page,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		// Apply filters.
		$args = $this->apply_query_filters( $args );

		// Handle sorting.
		$orderby = sanitize_key( wp_unslash( $_GET['orderby'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = sanitize_key( wp_unslash( $_GET['order'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$meta_sort_map = [
			'user'     => '_ai_logger_user_login',
			'model'    => '_ai_logger_model',
			'tokens'   => '_ai_logger_total_tokens',
			'duration' => '_ai_logger_duration_ms',
			'status'   => '_ai_logger_status',
		];

		if ( $orderby && isset( $meta_sort_map[ $orderby ] ) ) {
			$args['meta_key'] = $meta_sort_map[ $orderby ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = in_array( $orderby, [ 'tokens', 'duration' ], true ) ? 'meta_value_num' : 'meta_value';
		} elseif ( $orderby ) {
			$args['orderby'] = $orderby;
		}

		if ( $order ) {
			$args['order'] = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';
		}

		$query = new \WP_Query( $args );

		$this->items = $query->posts;
		$this->set_pagination_args(
			[
				'total_items' => $query->found_posts,
				'per_page'    => $per_page,
				'total_pages' => $query->max_num_pages,
			]
		);

		$this->_column_headers = [
			$this->get_columns(),
			$this->get_hidden_columns(),
			$this->get_sortable_columns(),
		];
	}

	/**
	 * Handle delete/export bulk actions for selected entries.
	 */
	public function process_bulk_action(): void {
		$action = $this->current_action();

		if ( ! in_array( $action, [ 'delete', 'export_csv' ], true ) ) {
			return;
		}

		check_admin_referer( 'wp_ai_logger_bulk_action', '_wp_ai_logger_nonce' );

		$post_ids = $this->get_selected_post_ids();
		if ( [] === $post_ids ) {
			return;
		}

		if ( 'delete' === $action ) {
			if ( ! current_user_can( Capabilities::DELETE_AI_LOG_ENTRIES ) ) {
				wp_die( esc_html__( 'Insufficient permissions.', 'ai-client-logger' ) );
			}

			foreach ( $post_ids as $post_id ) {
				wp_delete_post( $post_id, true );
			}

			wp_safe_redirect( remove_query_arg( [ 'action', 'action2', 'post', '_wp_ai_logger_nonce' ] ) );
			exit;
		}

		if ( ! current_user_can( Capabilities::MANAGE_AI_LOGS ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'ai-client-logger' ) );
		}

		$this->stream_csv_export( $post_ids );
	}

	/**
	 * Get the currently-selected post IDs.
	 *
	 * @return int[]
	 */
	private function get_selected_post_ids(): array {
		if ( ! isset( $_REQUEST['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return [];
		}

		$post_ids = array_map(
			'absint',
			(array) wp_unslash( $_REQUEST['post'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$post_ids = array_values( array_filter( $post_ids ) );

		if ( [] === $post_ids ) {
			return [];
		}

		$query = new \WP_Query(
			[
				'post_type'           => AILogEntry::POST_TYPE,
				'post_status'         => [ AILogEntry::POST_STATUS ],
				'post__in'            => $post_ids,
				'posts_per_page'      => count( $post_ids ),
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			]
		);

		return array_map( 'absint', $query->posts );
	}

	/**
	 * Apply filter query parameters.
	 *
	 * @param array $args WP_Query arguments.
	 * @return array Modified arguments.
	 */
	private function apply_query_filters( array $args ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$provider = sanitize_key( wp_unslash( $_GET['filter_provider'] ?? '' ) );
		$action   = sanitize_key( wp_unslash( $_GET['filter_action'] ?? '' ) );
		$status   = sanitize_key( wp_unslash( $_GET['filter_status'] ?? '' ) );
		$user     = sanitize_text_field( wp_unslash( $_GET['filter_user'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$tax_query = [];

		if ( $provider ) {
			$tax_query[] = [
				'taxonomy' => AIProvider::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $provider,
			];
		}

		if ( $action ) {
			$tax_query[] = [
				'taxonomy' => AIAction::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $action,
			];
		}

		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		if ( $status ) {
			$args['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				[
					'key'   => '_ai_logger_status',
					'value' => $status,
				],
			];
		}

		if ( $user ) {
			$meta_query         = $args['meta_query'] ?? [];
			$meta_query[]       = [
				'key'   => '_ai_logger_user_login',
				'value' => $user,
			];
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		return $args;
	}

	/**
	 * Render filter dropdowns above the table.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$current_provider = sanitize_key( wp_unslash( $_GET['filter_provider'] ?? '' ) );
		$current_action   = sanitize_key( wp_unslash( $_GET['filter_action'] ?? '' ) );
		$current_status   = sanitize_key( wp_unslash( $_GET['filter_status'] ?? '' ) );
		$current_user     = sanitize_text_field( wp_unslash( $_GET['filter_user'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="alignleft actions">';

		// Provider filter.
		$providers = get_terms(
			[
				'taxonomy'   => AIProvider::TAXONOMY,
				'hide_empty' => false,
			]
		);
		if ( is_array( $providers ) && ! empty( $providers ) ) {
			echo '<select name="filter_provider">';
			echo '<option value="">' . esc_html__( 'All Providers', 'ai-client-logger' ) . '</option>';
			foreach ( $providers as $term ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $term->slug ),
					selected( $current_provider, $term->slug, false ),
					esc_html( $term->name )
				);
			}
			echo '</select>';
		}

		// Action filter.
		$actions = get_terms(
			[
				'taxonomy'   => AIAction::TAXONOMY,
				'hide_empty' => false,
			]
		);
		if ( is_array( $actions ) && ! empty( $actions ) ) {
			echo '<select name="filter_action">';
			echo '<option value="">' . esc_html__( 'All Actions', 'ai-client-logger' ) . '</option>';
			foreach ( $actions as $term ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $term->slug ),
					selected( $current_action, $term->slug, false ),
					esc_html( $term->name )
				);
			}
			echo '</select>';
		}

		// Status filter.
		echo '<select name="filter_status">';
		echo '<option value="">' . esc_html__( 'All Statuses', 'ai-client-logger' ) . '</option>';
		printf( '<option value="success"%s>%s</option>', selected( $current_status, 'success', false ), esc_html__( 'Success', 'ai-client-logger' ) );
		printf( '<option value="error"%s>%s</option>', selected( $current_status, 'error', false ), esc_html__( 'Error', 'ai-client-logger' ) );
		echo '</select>';

		// User filter.
		printf(
			'<input type="text" name="filter_user" value="%s" placeholder="%s" />',
			esc_attr( $current_user ),
			esc_attr__( 'Username', 'ai-client-logger' )
		);

		submit_button( __( 'Filter', 'ai-client-logger' ), '', 'filter_action_btn', false );

		echo '</div>';
	}

	/**
	 * Checkbox column.
	 *
	 * @param \WP_Post $item Post object.
	 * @return string
	 */
	public function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="post[]" value="%d" />', absint( $item->ID ) );
	}

	/**
	 * Title column.
	 *
	 * @param \WP_Post $item Post object.
	 * @return string
	 */
	public function column_title( $item ): string {
		$url     = SettingsPage::get_log_view_url(
			[
				'entry' => absint( $item->ID ),
			]
		);
		$actions = [
			'view' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'View details', 'ai-client-logger' )
			),
		];

		return sprintf(
			'<a class="row-title" href="%1$s">%2$s</a>%3$s',
			esc_url( $url ),
			esc_html( $item->post_title ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Default column handler.
	 *
	 * @param \WP_Post $item        Post object.
	 * @param string   $column_name Column key.
	 * @return string
	 */
	public function column_default( $item, $column_name ): string {
		$meta_map = [
			'user'     => '_ai_logger_user_login',
			'model'    => '_ai_logger_model',
			'tokens'   => '_ai_logger_total_tokens',
			'duration' => '_ai_logger_duration_ms',
			'status'   => '_ai_logger_status',
		];

		if ( isset( $meta_map[ $column_name ] ) ) {
			$value = get_post_meta( $item->ID, $meta_map[ $column_name ], true );
			return esc_html( (string) $value );
		}

		if ( 'provider' === $column_name ) {
			$terms = get_the_terms( $item->ID, AIProvider::TAXONOMY );
			return is_array( $terms ) ? esc_html( $terms[0]->name ) : '';
		}

		if ( 'action' === $column_name ) {
			$terms = get_the_terms( $item->ID, AIAction::TAXONOMY );
			return is_array( $terms ) ? esc_html( $terms[0]->name ) : '';
		}

		if ( 'date' === $column_name ) {
			return esc_html( get_the_date( 'Y-m-d H:i:s', $item ) );
		}

		return '';
	}

	/**
	 * Stream a CSV export for the selected post IDs.
	 *
	 * @param int[] $post_ids Post IDs to export.
	 */
	private function stream_csv_export( array $post_ids ): void {
		$settings = SettingsPage::get_settings();

		$columns = [
			'ID',
			'Date',
			'User',
			'Provider',
			'Model',
			'Action',
			'Tokens',
			'Thought Tokens',
			'Duration (ms)',
			'Status',
			'Error Code',
		];

		if ( $settings['log_prompts'] ) {
			$columns[] = 'Prompt';
		}
		if ( $settings['log_responses'] ) {
			$columns[] = 'Response';
		}

		/**
		 * Filters the columns in CSV exports.
		 *
		 * @param array $columns Column headers.
		 */
		$columns = apply_filters( 'wp_ai_logger/export_columns', $columns );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ai-logs-' . gmdate( 'Y-m-d' ) . '.csv' );

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			wp_die( esc_html__( 'Could not open the export stream.', 'ai-client-logger' ) );
		}

		fputcsv( $output, $columns );

		$query = new \WP_Query(
			[
				'post_type'           => AILogEntry::POST_TYPE,
				'post_status'         => [ AILogEntry::POST_STATUS ],
				'post__in'            => $post_ids,
				'posts_per_page'      => count( $post_ids ),
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			]
		);

		foreach ( $query->posts as $post ) {
			$row = [
				$post->ID,
				get_the_date( 'Y-m-d H:i:s', $post ),
				get_post_meta( $post->ID, '_ai_logger_user_login', true ),
				get_post_meta( $post->ID, '_ai_logger_provider', true ),
				get_post_meta( $post->ID, '_ai_logger_model', true ),
				get_post_meta( $post->ID, '_ai_logger_action', true ),
				get_post_meta( $post->ID, '_ai_logger_total_tokens', true ),
				get_post_meta( $post->ID, '_ai_logger_thought_tokens', true ) ?? '',
				get_post_meta( $post->ID, '_ai_logger_duration_ms', true ),
				get_post_meta( $post->ID, '_ai_logger_status', true ),
				get_post_meta( $post->ID, '_ai_logger_error_code', true ),
			];

			if ( $settings['log_prompts'] ) {
				$row[] = get_post_meta( $post->ID, '_ai_logger_prompt', true );
			}
			if ( $settings['log_responses'] ) {
				$row[] = get_post_meta( $post->ID, '_ai_logger_response', true );
			}

			fputcsv( $output, $row );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $output );
		exit;
	}
}
