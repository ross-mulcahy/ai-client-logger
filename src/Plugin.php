<?php
/**
 * Main plugin class; registers all hooks.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\Util\Debug;

final class Plugin {

	private static ?Plugin $instance = null;

	/**
	 * Initialise the plugin (singleton).
	 */
	public static function init(): void {
		if ( null !== self::$instance ) {
			return;
		}
		self::$instance = new self();
		self::$instance->boot();
	}

	/**
	 * Wire up all subsystems.
	 */
	private function boot(): void {
		Debug::log(
			'plugin_boot:start',
			[
				'is_multisite'   => function_exists( 'is_multisite' ) ? is_multisite() : null,
				'blog_id'        => function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : null,
				'plugin_version' => defined( 'WP_AI_LOGGER_VERSION' ) ? WP_AI_LOGGER_VERSION : null,
				'build_tag'      => defined( 'WP_AI_LOGGER_BUILD_TAG' ) ? WP_AI_LOGGER_BUILD_TAG : null,
			]
		);

		load_plugin_textdomain( 'wp-ai-logger', false, dirname( plugin_basename( WP_AI_LOGGER_DIR . 'wp-ai-logger.php' ) ) . '/languages' );

		// Register cache groups for object cache compatibility.
		if ( function_exists( 'wp_cache_add_global_groups' ) ) {
			wp_cache_add_global_groups( [ 'wp_ai_logger', 'wp_ai_logger_stats' ] );
		}

		$registry = new Logger\LoggerRegistry();
		$registry->add( new Logger\CPTLogger() );

		/**
		 * Fires after the built-in CPT logger is added to the registry.
		 * Use this action to add additional loggers or to call $registry->clear()
		 * and replace the built-in logger entirely.
		 *
		 * @param Logger\LoggerRegistry $registry
		 */
		do_action( 'wp_ai_logger/loggers', $registry );

		( new CPT\AILogEntry() )->register();
		( new Taxonomy\AIProvider() )->register();
		( new Taxonomy\AIAction() )->register();
		( new Hooks\AIClientHooks( $registry ) )->register();
		( new Hooks\CleanupHooks() )->register();
		( new Admin\SettingsPage() )->register();
		( new Admin\MetaBoxes() )->register();
		( new REST\LogsController() )->register();
		( new REST\StatsController() )->register();
		add_action( 'admin_init', [ $this, 'register_privacy_content' ] );

		Debug::log( 'plugin_boot:complete' );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'ai-logger', CLI\LogCommand::class );
		}
	}

	/**
	 * Register privacy-policy guidance for site owners.
	 */
	public function register_privacy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'WP AI Logger stores AI request metadata such as the acting user, provider, model, token counts, and request timing so site owners can audit AI usage.', 'wp-ai-logger' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Depending on your settings, the plugin may also store prompt text, response text, and IP addresses. IP address logging is disabled by default.', 'wp-ai-logger' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Review your retention settings and describe this logging in your site privacy policy if you enable storage of prompts, responses, or IP addresses.', 'wp-ai-logger' ) . '</p>';

		wp_add_privacy_policy_content(
			__( 'WP AI Logger', 'wp-ai-logger' ),
			wp_kses_post( $content )
		);
	}
}
