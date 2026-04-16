<?php
/**
 * Lightweight PSR-4 autoloader for plugin runtime classes.
 *
 * @package WP_AI_Logger
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $fqcn ): void {
		$prefix = 'WP_AI_Logger\\';

		if ( 0 !== strpos( $fqcn, $prefix ) ) {
			return;
		}

		$relative_class = substr( $fqcn, strlen( $prefix ) );
		$path           = WP_AI_LOGGER_DIR . 'src/' . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
);
