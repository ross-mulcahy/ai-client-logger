<?php
/**
 * Settings menu page, option rendering & saving.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Admin;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Util\Capabilities;

/**
 * Registers plugin admin pages, settings, and dashboard integrations.
 */
class SettingsPage {

	private const OPTION_NAME   = 'wp_ai_logger_settings';
	private const OPTION_GROUP  = 'wp_ai_logger_settings_group';
	private const MENU_SLUG     = 'ai-client-logger-settings';
	private const LOG_VIEW_SLUG = 'ai-client-logger-logs';
	private const NONCE_ACTION  = 'wp_ai_logger_settings_nonce';

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'wp_dashboard_setup', [ $this, 'register_dashboard_widget' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );

		if ( is_multisite() ) {
			add_action( 'network_admin_menu', [ $this, 'add_network_menu' ] );
		}
	}

	/**
	 * Add admin menu pages.
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'AI Logger Settings', 'ai-client-logger' ),
			__( 'AI Logger', 'ai-client-logger' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_settings_page' ]
		);

		$log_page_hook = add_management_page(
			__( 'AI Logs', 'ai-client-logger' ),
			__( 'AI Logs', 'ai-client-logger' ),
			Capabilities::READ_AI_LOG_ENTRIES,
			self::LOG_VIEW_SLUG,
			[ $this, 'render_log_viewer_page' ]
		);

		if ( $log_page_hook ) {
			add_action( 'load-' . $log_page_hook, [ $this, 'process_log_viewer_actions' ] );
		}
	}

	/**
	 * Add network admin settings page.
	 */
	public function add_network_menu(): void {
		add_submenu_page(
			'settings.php',
			__( 'AI Logger Settings', 'ai-client-logger' ),
			__( 'AI Logger', 'ai-client-logger' ),
			'manage_network_options',
			self::MENU_SLUG,
			[ $this, 'render_network_settings_page' ]
		);
	}

	/**
	 * Register settings with the Settings API.
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
			]
		);

		add_settings_section(
			'wp_ai_logger_general',
			__( 'General Settings', 'ai-client-logger' ),
			'__return_null',
			self::MENU_SLUG
		);

		$this->add_field( 'logging_enabled', __( 'Enable Logging', 'ai-client-logger' ), 'render_checkbox_field' );
		$this->add_field( 'log_prompts', __( 'Log Prompts', 'ai-client-logger' ), 'render_checkbox_field' );
		$this->add_field( 'log_responses', __( 'Log Responses', 'ai-client-logger' ), 'render_checkbox_field' );
		$this->add_field( 'log_ip_addresses', __( 'Log IP Addresses', 'ai-client-logger' ), 'render_checkbox_field' );
		$this->add_field( 'retention_days', __( 'Retention Period', 'ai-client-logger' ), 'render_retention_field' );
		$this->add_field( 'dashboard_widget_enabled', __( 'Dashboard Widget', 'ai-client-logger' ), 'render_checkbox_field' );
		$this->add_field( 'dashboard_widget_days', __( 'Widget Period (days)', 'ai-client-logger' ), 'render_number_field' );
	}

	/**
	 * Helper to add a settings field.
	 *
	 * @param string $key      Option key.
	 * @param string $label    Field label.
	 * @param string $callback Render method name.
	 */
	private function add_field( string $key, string $label, string $callback ): void {
		add_settings_field(
			$key,
			$label,
			[ $this, $callback ],
			self::MENU_SLUG,
			'wp_ai_logger_general',
			[ 'key' => $key ]
		);
	}

	/**
	 * Sanitise settings input.
	 *
	 * @param array $input Raw input.
	 * @return array Sanitised settings.
	 */
	public function sanitize_settings( array $input ): array {
		$allowed_retention = [ 0, 1, 7, 30, 90, 365 ];
		$raw_retention     = absint( $input['retention_days'] ?? 90 );
		$retention         = in_array( $raw_retention, $allowed_retention, true ) ? $raw_retention : 90;

		return [
			'logging_enabled'          => self::sanitize_checkbox( $input, 'logging_enabled' ),
			'log_prompts'              => self::sanitize_checkbox( $input, 'log_prompts' ),
			'log_responses'            => self::sanitize_checkbox( $input, 'log_responses' ),
			'log_ip_addresses'         => self::sanitize_checkbox( $input, 'log_ip_addresses' ),
			'retention_days'           => $retention,
			'required_capability'      => sanitize_key( $input['required_capability'] ?? 'manage_options' ),
			'allow_site_overrides'     => self::sanitize_checkbox( $input, 'allow_site_overrides' ),
			'excluded_user_roles'      => array_map( 'sanitize_key', (array) ( $input['excluded_user_roles'] ?? [] ) ),
			'excluded_actions'         => array_map( 'sanitize_key', (array) ( $input['excluded_actions'] ?? [] ) ),
			'dashboard_widget_enabled' => self::sanitize_checkbox( $input, 'dashboard_widget_enabled' ),
			'dashboard_widget_days'    => min( 365, absint( $input['dashboard_widget_days'] ?? 30 ) ),
		];
	}

	/**
	 * Sanitize a checkbox value from form input.
	 *
	 * @param array  $input Raw settings input.
	 * @param string $key   Checkbox key.
	 * @return bool
	 */
	private static function sanitize_checkbox( array $input, string $key ): bool {
		return ! empty( $input[ $key ] );
	}

	/**
	 * Process log viewer actions before admin output starts.
	 */
	public function process_log_viewer_actions(): void {
		if ( ! current_user_can( Capabilities::READ_AI_LOG_ENTRIES ) ) {
			return;
		}

		$list_table = new LogListTable();
		$list_table->process_bulk_action();
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap ai-client-logger-settings">';
		echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		echo '<form method="post" action="options.php">';

		settings_fields( self::OPTION_GROUP );
		do_settings_sections( self::MENU_SLUG );
		submit_button();

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Render the network settings page.
	 */
	public function render_network_settings_page(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		if ( isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
			$input    = isset( $_POST[ self::OPTION_NAME ] ) ? wp_unslash( $_POST[ self::OPTION_NAME ] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$settings = $this->sanitize_settings( (array) $input );
			update_site_option( self::OPTION_NAME, $settings );
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'ai-client-logger' ) . '</p></div>';
		}

		$settings = get_site_option( self::OPTION_NAME, [] );

		echo '<div class="wrap ai-client-logger-settings">';
		echo '<h1>' . esc_html__( 'AI Logger Network Settings', 'ai-client-logger' ) . '</h1>';
		echo '<form method="post">';
		wp_nonce_field( self::NONCE_ACTION );

		$this->render_settings_fields( $settings );
		submit_button();

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Render the log viewer page.
	 */
	public function render_log_viewer_page(): void {
		if ( ! current_user_can( Capabilities::READ_AI_LOG_ENTRIES ) ) {
			return;
		}

		$entry_id = absint( $_GET['entry'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $entry_id > 0 ) {
			$this->render_log_entry_page( $entry_id );
			return;
		}

		$list_table = new LogListTable();
		$list_table->prepare_items();

		echo '<div class="wrap ai-client-logger-settings">';
		echo '<h1>' . esc_html__( 'AI Log Entries', 'ai-client-logger' ) . '</h1>';

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::LOG_VIEW_SLUG ) . '" />';
		wp_nonce_field( 'wp_ai_logger_bulk_action', '_wp_ai_logger_nonce' );
		$list_table->search_box( __( 'Search Logs', 'ai-client-logger' ), 'ai-log-search' );
		$list_table->display();
		echo '</form>';

		echo '</div>';
	}

	/**
	 * Render a read-only detail view for a single log entry.
	 *
	 * @param int $entry_id Log entry ID.
	 */
	private function render_log_entry_page( int $entry_id ): void {
		$post = get_post( $entry_id );

		if ( ! $post || 'ai_log_entry' !== $post->post_type ) {
			wp_die( esc_html__( 'Log entry not found.', 'ai-client-logger' ) );
		}

		$meta_boxes = new MetaBoxes();
		$back_url   = self::get_log_view_url();

		echo '<div class="wrap ai-client-logger-settings">';
		printf(
			'<p><a href="%s">%s</a></p>',
			esc_url( $back_url ),
			esc_html__( '← Back to AI Logs', 'ai-client-logger' )
		);
		echo '<h1>' . esc_html( get_the_title( $post ) ) . '</h1>';
		echo '<p>' . esc_html( get_the_date( 'Y-m-d H:i:s', $post ) ) . '</p>';

		echo '<h2>' . esc_html__( 'Entry Details', 'ai-client-logger' ) . '</h2>';
		$meta_boxes->render_details( $post );

		if ( current_user_can( Capabilities::READ_PRIVATE_AI_LOG_ENTRIES ) ) {
			echo '<h2>' . esc_html__( 'Prompt & Response', 'ai-client-logger' ) . '</h2>';
			$meta_boxes->render_sensitive( $post );
		}

		echo '</div>';
	}

	/**
	 * Build the admin URL for the log viewer page.
	 *
	 * @param array<string, scalar> $args Additional query arguments.
	 * @return string
	 */
	public static function get_log_view_url( array $args = [] ): string {
		return add_query_arg(
			$args,
			admin_url( 'tools.php?page=' . self::LOG_VIEW_SLUG )
		);
	}

	/**
	 * Render settings fields for the network page.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_settings_fields( array $settings ): void {
		$defaults = self::get_defaults();
		$settings = wp_parse_args( $settings, $defaults );

		echo '<table class="form-table">';

		foreach ( [ 'logging_enabled', 'log_prompts', 'log_responses', 'log_ip_addresses', 'dashboard_widget_enabled', 'allow_site_overrides' ] as $key ) {
			$label = ucwords( str_replace( '_', ' ', $key ) );
			printf(
				'<tr><th scope="row">%s</th><td><input type="checkbox" name="%s[%s]" value="1" %s /></td></tr>',
				esc_html( $label ),
				esc_attr( self::OPTION_NAME ),
				esc_attr( $key ),
				checked( $settings[ $key ], true, false )
			);
		}

		echo '</table>';
	}

	/**
	 * Render a checkbox field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_checkbox_field( array $args ): void {
		$settings = self::get_settings();
		$key      = $args['key'];

		printf(
			'<input type="checkbox" name="%s[%s]" value="1" %s />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key ),
			checked( $settings[ $key ] ?? false, true, false )
		);
	}

	/**
	 * Render the retention days select field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_retention_field( array $args ): void {
		unset( $args );

		$settings = self::get_settings();
		$current  = (int) ( $settings['retention_days'] ?? 90 );

		$allowed_retention = [
			1   => __( '1 day', 'ai-client-logger' ),
			7   => __( '7 days', 'ai-client-logger' ),
			30  => __( '30 days', 'ai-client-logger' ),
			90  => __( '90 days', 'ai-client-logger' ),
			365 => __( '1 year', 'ai-client-logger' ),
			0   => __( 'Forever', 'ai-client-logger' ),
		];

		printf( '<select name="%s[retention_days]">', esc_attr( self::OPTION_NAME ) );
		foreach ( $allowed_retention as $value => $label ) {
				printf(
					'<option value="%d"%s>%s</option>',
					absint( $value ),
					selected( $current, $value, false ),
					esc_html( $label )
				);
		}
		echo '</select>';
	}

	/**
	 * Render a number input field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_number_field( array $args ): void {
		$settings = self::get_settings();
		$key      = $args['key'];

		printf(
			'<input type="number" name="%s[%s]" value="%d" min="1" max="365" />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key ),
			absint( $settings[ $key ] ?? 30 )
		);
	}

	/**
	 * Register the dashboard widget.
	 */
	public function register_dashboard_widget(): void {
		$settings = self::get_settings();

		if ( ! $settings['dashboard_widget_enabled'] ) {
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_AI_LOGS ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'wp_ai_logger_dashboard',
			__( 'AI Usage Overview', 'ai-client-logger' ),
			[ $this, 'render_dashboard_widget' ]
		);
	}

	/**
	 * Render the dashboard widget content.
	 */
	public function render_dashboard_widget(): void {
		echo '<div id="ai-client-logger-dashboard-widget"></div>';
	}

	/**
	 * Enqueue admin assets on plugin pages.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		$plugin_pages = [
			'settings_page_' . self::MENU_SLUG,
			'tools_page_' . self::LOG_VIEW_SLUG,
			'index.php', // Dashboard.
		];

		if ( ! in_array( $hook_suffix, $plugin_pages, true ) ) {
			return;
		}

		$admin_asset_file = WP_AI_LOGGER_DIR . 'assets/build/settings.asset.php';
		$admin_deps       = [];
		$admin_version    = WP_AI_LOGGER_VERSION;

		if ( file_exists( $admin_asset_file ) ) {
			$admin_asset   = require $admin_asset_file;
			$admin_deps    = $admin_asset['dependencies'] ?? [];
			$admin_version = $admin_asset['version'] ?? WP_AI_LOGGER_VERSION;
		}

		wp_enqueue_script(
			'ai-client-logger-admin',
			WP_AI_LOGGER_URL . 'assets/build/settings.js',
			$admin_deps,
			$admin_version,
			true
		);

		$admin_style_file = WP_AI_LOGGER_DIR . 'assets/build/settings.css';
		if ( file_exists( $admin_style_file ) ) {
			wp_enqueue_style(
				'ai-client-logger-admin',
				WP_AI_LOGGER_URL . 'assets/build/settings.css',
				[ 'wp-components' ],
				WP_AI_LOGGER_VERSION
			);
		}

		wp_localize_script(
			'ai-client-logger-admin',
			'wpAiLoggerAdmin',
			[
				'i18n' => [
					'confirmIpLogging' => esc_html__( 'Enabling IP address logging may have privacy implications. Are you sure?', 'ai-client-logger' ),
				],
			]
		);

		// Dashboard widget script.
		if ( 'index.php' === $hook_suffix ) {
			$widget_asset_file = WP_AI_LOGGER_DIR . 'assets/build/dashboard-widget.asset.php';
			$widget_deps       = [];
			$widget_version    = WP_AI_LOGGER_VERSION;

			if ( file_exists( $widget_asset_file ) ) {
				$widget_asset   = require $widget_asset_file;
				$widget_deps    = $widget_asset['dependencies'] ?? [];
				$widget_version = $widget_asset['version'] ?? WP_AI_LOGGER_VERSION;
			}

			$settings = self::get_settings();

			wp_enqueue_script(
				'ai-client-logger-dashboard-widget',
				WP_AI_LOGGER_URL . 'assets/build/dashboard-widget.js',
				$widget_deps,
				$widget_version,
				true
			);

			wp_localize_script(
				'ai-client-logger-dashboard-widget',
				'wpAiLoggerWidget',
				[
					'statsUrl' => esc_url_raw( $this->get_dashboard_stats_url( (int) $settings['dashboard_widget_days'] ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'i18n'     => [
						'noData'          => esc_html__( 'No data available.', 'ai-client-logger' ),
						'failedToLoad'    => esc_html__( 'Failed to load stats.', 'ai-client-logger' ),
						'apiCalls'        => esc_html__( 'API Calls', 'ai-client-logger' ),
						'totalTokens'     => esc_html__( 'Total Tokens', 'ai-client-logger' ),
						'callsAxisLabel'  => esc_html__( 'Calls', 'ai-client-logger' ),
						'tokensAxisLabel' => esc_html__( 'Tokens', 'ai-client-logger' ),
					],
				]
			);
		}
	}

	/**
	 * Resolve runtime settings, including network defaults on multisite.
	 *
	 * @return array
	 */
	public static function get_settings(): array {
		$defaults       = self::get_defaults();
		$site_settings  = get_option( self::OPTION_NAME, [] );
		$network_config = [];

		if ( is_multisite() ) {
			$network_config = get_site_option( self::OPTION_NAME, [] );
		}

		if ( empty( $network_config ) ) {
			return wp_parse_args( $site_settings, $defaults );
		}

		$settings = wp_parse_args( $network_config, $defaults );

		if ( ! empty( $settings['allow_site_overrides'] ) ) {
			$settings = array_merge( $settings, wp_parse_args( $site_settings, [] ) );
		}

		return $settings;
	}

	/**
	 * Build the dashboard stats URL for the configured day range.
	 *
	 * @param int $days Number of days to include.
	 * @return string
	 */
	private function get_dashboard_stats_url( int $days ): string {
		$days   = max( 1, min( 365, $days ) );
		$now    = current_datetime();
		$before = $now->format( 'Y-m-d' );
		$after  = $now->modify( sprintf( '-%d days', $days ) )->format( 'Y-m-d' );

		return add_query_arg(
			[
				'period'   => 'custom',
				'group_by' => 'date',
				'after'    => $after,
				'before'   => $before,
			],
			rest_url( 'ai-client-logger/v1/stats' )
		);
	}

	/**
	 * Get default settings values.
	 *
	 * @return array
	 */
	public static function get_defaults(): array {
		return [
			'logging_enabled'          => true,
			'log_prompts'              => true,
			'log_responses'            => true,
			'log_ip_addresses'         => false,
			'retention_days'           => 90,
			'required_capability'      => 'manage_options',
			'allow_site_overrides'     => false,
			'excluded_user_roles'      => [],
			'excluded_actions'         => [],
			'dashboard_widget_enabled' => true,
			'dashboard_widget_days'    => 30,
		];
	}
}
