<?php
/**
 * Test bootstrap file.
 *
 * @package WP_AI_Logger
 */

// Define ABSPATH if not already defined (required by plugin file guards).
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// Load the plugin autoloader.
define( 'WP_AI_LOGGER_DIR', dirname( __DIR__ ) . '/' );
require_once dirname( __DIR__ ) . '/autoload.php';

// If running integration tests, load the WordPress test suite.
$wp_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( $wp_tests_dir ) {
	// Give access to tests_add_filter() function.
	require_once $wp_tests_dir . '/includes/functions.php';

	/**
	 * Manually load the plugin being tested.
	 */
	tests_add_filter(
		'muplugins_loaded',
		function () {
			require dirname( __DIR__ ) . '/ai-client-logger.php';
		}
	);

	// Start up the WP testing environment.
	require $wp_tests_dir . '/includes/bootstrap.php';
}
