<?php
/**
 * Registers the ai_action taxonomy.
 *
 * @package WP_AI_Logger
 */

namespace WP_AI_Logger\Taxonomy;

defined( 'ABSPATH' ) || exit;

use WP_AI_Logger\CPT\AILogEntry;

/**
 * Registers the taxonomy used to classify AI action types.
 */
class AIAction {

	public const TAXONOMY = 'ai_action';

	public const DEFAULT_TERMS = [
		'text_generation',
		'image_generation',
		'text_to_speech',
		'video_generation',
		'speech_generation',
		'embedding_generation',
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
					'name'          => __( 'AI Actions', 'ai-client-logger' ),
					'singular_name' => __( 'AI Action', 'ai-client-logger' ),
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
