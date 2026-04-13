/**
 * Dashboard widget chart using Chart.js.
 *
 * @package WP_AI_Logger
 */

/* global wpAiLoggerWidget */

import { Chart, registerables } from 'chart.js';

Chart.register( ...registerables );

( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		const container = document.getElementById(
			'wp-ai-logger-dashboard-widget'
		);
		if ( ! container ) {
			return;
		}

		const canvas = document.createElement( 'canvas' );
		canvas.id = 'wp-ai-logger-chart';
		container.appendChild( canvas );

		const { statsUrl, nonce, i18n } = wpAiLoggerWidget;

		fetch( statsUrl, {
			headers: {
				'X-WP-Nonce': nonce,
			},
		} )
			.then( ( response ) => response.json() )
			.then( ( data ) => {
				if ( ! Array.isArray( data ) || data.length === 0 ) {
					container.textContent = i18n.noData;
					return;
				}

				const labels = data.map( ( row ) => row.group_key );
				const calls = data.map( ( row ) =>
					parseInt( row.total_calls, 10 )
				);
				const tokens = data.map( ( row ) =>
					parseInt( row.total_tokens, 10 )
				);

				new Chart( canvas, {
					type: 'line',
					data: {
						labels,
						datasets: [
							{
								label: i18n.apiCalls,
								data: calls,
								borderColor: '#2271b1',
								backgroundColor: 'rgba(34, 113, 177, 0.1)',
								yAxisID: 'y',
								tension: 0.3,
							},
							{
								label: i18n.totalTokens,
								data: tokens,
								borderColor: '#d63638',
								backgroundColor: 'rgba(214, 54, 56, 0.1)',
								yAxisID: 'y1',
								tension: 0.3,
							},
						],
					},
					options: {
						responsive: true,
						interaction: {
							mode: 'index',
							intersect: false,
						},
						scales: {
							y: {
								type: 'linear',
								display: true,
								position: 'left',
								title: {
									display: true,
									text: i18n.callsAxisLabel,
								},
							},
							y1: {
								type: 'linear',
								display: true,
								position: 'right',
								title: {
									display: true,
									text: i18n.tokensAxisLabel,
								},
								grid: {
									drawOnChartArea: false,
								},
							},
						},
					},
				} );
			} )
			.catch( () => {
				container.textContent = i18n.failedToLoad;
			} );
	} );
} )();
