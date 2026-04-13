/**
 * Admin settings page JS.
 *
 * @package WP_AI_Logger
 */

/* global wpAiLoggerAdmin */

import './settings.scss';

( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		const ipCheckbox = document.querySelector(
			'[name="wp_ai_logger_settings[log_ip_addresses]"]'
		);

		if ( ipCheckbox ) {
			ipCheckbox.addEventListener( 'change', function () {
				if ( this.checked ) {
					// eslint-disable-next-line no-alert
					const confirmed = window.confirm(
						wpAiLoggerAdmin.i18n.confirmIpLogging
					);
					if ( ! confirmed ) {
						this.checked = false;
					}
				}
			} );
		}
	} );
} )();
