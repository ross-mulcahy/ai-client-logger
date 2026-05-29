<?php
/**
 * Registers the ai_provider taxonomy.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Taxonomy;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;

/**
 * Registers the taxonomy used to classify AI providers.
 */
class AIProvider {

	public const TAXONOMY = 'ai_provider';

	public const DEFAULT_TERMS = [
		'openai',
		'anthropic',
		'google',
		'mistral',
		'cohere',
		'unknown',
	];

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_taxonomy' ] );
	}

	/**
	 * Register the taxonomy.
	 */
	public function register_taxonomy(): void {
		register_taxonomy(
			self::TAXONOMY,
			AILogEntry::POST_TYPE,
			[
				'labels'            => [
					'name'          => __( 'AI Providers', 'ai-client-logger' ),
					'singular_name' => __( 'AI Provider', 'ai-client-logger' ),
				],
				'public'            => false,
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => false,
				'query_var'         => false,
			]
		);
	}
}
