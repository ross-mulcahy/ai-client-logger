<?php
/**
 * REST controller for /wp/v2/ai-logs.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\REST;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;
use WP_AI_Logger\Util\Capabilities;

/**
 * Exposes AI log entries over the WordPress REST API.
 */
class LogsController extends \WP_REST_Posts_Controller {

	/**
	 * Sensitive meta keys excluded from default responses.
	 */
	private const SENSITIVE_KEYS = [
		'_ai_logger_prompt',
		'_ai_logger_response',
		'_ai_logger_ip_address',
		'_ai_logger_raw_response',
	];

	/**
	 * Whether the parent REST posts controller has been initialized.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Sets the REST namespace and base before the CPT exists.
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'ai-logs';
	}

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		if ( ! $this->initialized ) {
			parent::__construct( AILogEntry::POST_TYPE );
			$this->initialized = true;
		}

		parent::register_routes();
	}

	/**
	 * Check permissions for collection requests.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		if ( ! current_user_can( Capabilities::MANAGE_AI_LOGS ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to view AI logs.', 'ai-client-logger' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Check permissions for single item requests.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		if ( ! current_user_can( Capabilities::READ_AI_LOG_ENTRIES ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to view this log entry.', 'ai-client-logger' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Prevent creation of log entries via REST.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_Error
	 */
	public function create_item_permissions_check( $request ) {
		return new \WP_Error(
			'rest_forbidden',
			__( 'Log entries are system-created only.', 'ai-client-logger' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Prevent updates to log entries via REST.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_Error
	 */
	public function update_item_permissions_check( $request ) {
		return new \WP_Error(
			'rest_forbidden',
			__( 'Log entries are immutable.', 'ai-client-logger' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Check permissions for deleting log entries.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function delete_item_permissions_check( $request ) {
		if ( ! current_user_can( Capabilities::DELETE_AI_LOG_ENTRIES ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to delete log entries.', 'ai-client-logger' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Prepare a single post for response, conditionally including sensitive fields.
	 *
	 * @param \WP_Post         $item    Post object.
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function prepare_item_for_response( $item, $request ) {
		$response = parent::prepare_item_for_response( $item, $request );
		$data     = $response->get_data();

		// Add sensitive fields for authorised users.
		if ( current_user_can( Capabilities::READ_PRIVATE_AI_LOG_ENTRIES ) ) {
			/**
			 * Filters the list of meta keys excluded from default REST responses.
			 *
			 * @param array $keys Sensitive meta keys.
			 */
			$sensitive_keys = apply_filters( 'wp_ai_logger/sensitive_meta_keys', self::SENSITIVE_KEYS );

			if ( ! isset( $data['meta'] ) ) {
				$data['meta'] = [];
			}

			foreach ( $sensitive_keys as $key ) {
				$data['meta'][ $key ] = get_post_meta( $item->ID, $key, true );
			}

			$response->set_data( $data );
		}

		return $response;
	}

	/**
	 * Get the query params for collections.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		$params = parent::get_collection_params();

		$params['provider'] = [
			'description'       => __( 'Filter by AI provider slug.', 'ai-client-logger' ),
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_key',
		];

		$params['action'] = [
			'description'       => __( 'Filter by AI action slug.', 'ai-client-logger' ),
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_key',
		];

		$params['status'] = [
			'description'       => __( 'Filter by log status.', 'ai-client-logger' ),
			'type'              => 'string',
			'enum'              => [ 'success', 'error' ],
			'sanitize_callback' => 'sanitize_key',
		];

		$params['user_id'] = [
			'description'       => __( 'Filter by user ID.', 'ai-client-logger' ),
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
		];

		return $params;
	}

	/**
	 * Apply custom collection filters to the posts query.
	 *
	 * @param array            $prepared_args Query args prepared by the parent controller.
	 * @param \WP_REST_Request $request       Current REST request.
	 * @return array
	 */
	protected function prepare_items_query( $prepared_args = [], $request = null ) {
		$prepared_args = parent::prepare_items_query( $prepared_args, $request );

		$prepared_args['post_status'] = [ AILogEntry::POST_STATUS ];

		if ( ! $request instanceof \WP_REST_Request ) {
			return $prepared_args;
		}

		$provider = sanitize_key( (string) $request->get_param( 'provider' ) );
		$action   = sanitize_key( (string) $request->get_param( 'action' ) );
		$status   = sanitize_key( (string) $request->get_param( 'status' ) );
		$user_id  = absint( $request->get_param( 'user_id' ) );

		$prepared_args['tax_query']  = $prepared_args['tax_query'] ?? []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		$prepared_args['meta_query'] = $prepared_args['meta_query'] ?? []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		if ( $provider ) {
			$prepared_args['tax_query'][] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'taxonomy' => 'ai_provider',
				'field'    => 'slug',
				'terms'    => $provider,
			];
		}

		if ( $action ) {
			$prepared_args['tax_query'][] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'taxonomy' => 'ai_action',
				'field'    => 'slug',
				'terms'    => $action,
			];
		}

		if ( $status ) {
			$prepared_args['meta_query'][] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'key'   => '_ai_logger_status',
				'value' => $status,
			];
		}

		if ( $user_id ) {
			$prepared_args['meta_query'][] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'key'   => '_ai_logger_user_id',
				'value' => $user_id,
			];
		}

		return $prepared_args;
	}
}
