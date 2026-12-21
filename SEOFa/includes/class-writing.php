<?php
/**
 * F4: Persian writing checker in the block editor (ZWNJ, Arabic letters, punctuation, quotes).
 *
 * It only suggests: text is changed when the user clicks «Fix» or «Fix all» in the panel.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the writing panel in the block editor.
 */
final class Writing {

	/**
	 * Register hooks.
	 */
	public function register() {
		/**
		 * Whether SEOfa shows the Persian writing checker in the block editor. Default true.
		 *
		 * @param bool $enabled Enabled.
		 */
		if ( ! apply_filters( 'seofa_writing_enabled', true ) ) {
			return;
		}
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue the checker and its panel in the post editor.
	 */
	public function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		wp_enqueue_script(
			'seofa-writing',
			SEOFA_URL . 'assets/js/seofa-writing.js',
			array(),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing.js' ),
			true
		);
		wp_enqueue_script(
			'seofa-writing-panel',
			SEOFA_URL . 'assets/js/seofa-writing-panel.js',
			array( 'seofa-writing', 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-blocks', 'wp-i18n', 'wp-rich-text' ),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing-panel.js' ),
			true
		);
		wp_set_script_translations( 'seofa-writing-panel', 'seofa' );
	}
}
