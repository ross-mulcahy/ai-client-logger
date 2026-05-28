<?php
/**
 * Unit tests for SettingsPage sanitization.
 *
 * @package WP_AI_Logger
 */

namespace {
	if ( ! function_exists( 'absint' ) ) {
		function absint( $maybeint ): int {
			return abs( (int) $maybeint );
		}
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ): string {
			return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) );
		}
	}
}

namespace WP_AI_Logger\Tests\Unit\Admin {
	use PHPUnit\Framework\TestCase;
	use WP_AI_Logger\Admin\SettingsPage;

	class SettingsPageTest extends TestCase {

		public function test_unchecked_checkbox_fields_sanitize_to_false(): void {
			$settings_page = new SettingsPage();
			$settings      = $settings_page->sanitize_settings(
				[
					'retention_days'        => 90,
					'dashboard_widget_days' => 30,
				]
			);

			$this->assertFalse( $settings['logging_enabled'] );
			$this->assertFalse( $settings['log_prompts'] );
			$this->assertFalse( $settings['log_responses'] );
			$this->assertFalse( $settings['log_ip_addresses'] );
			$this->assertFalse( $settings['allow_site_overrides'] );
			$this->assertFalse( $settings['dashboard_widget_enabled'] );
		}

		public function test_checked_checkbox_fields_sanitize_to_true(): void {
			$settings_page = new SettingsPage();
			$settings      = $settings_page->sanitize_settings(
				[
					'logging_enabled'          => '1',
					'log_prompts'              => '1',
					'log_responses'            => '1',
					'log_ip_addresses'         => '1',
					'allow_site_overrides'     => '1',
					'dashboard_widget_enabled' => '1',
				]
			);

			$this->assertTrue( $settings['logging_enabled'] );
			$this->assertTrue( $settings['log_prompts'] );
			$this->assertTrue( $settings['log_responses'] );
			$this->assertTrue( $settings['log_ip_addresses'] );
			$this->assertTrue( $settings['allow_site_overrides'] );
			$this->assertTrue( $settings['dashboard_widget_enabled'] );
		}
	}
}
