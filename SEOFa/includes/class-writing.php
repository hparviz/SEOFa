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
		 * Whether SEOfa shows the Persian writing checker in the editors. Default: the setting.
		 *
		 * @param bool $enabled Enabled.
		 */
		if ( ! apply_filters( 'seofa_writing_enabled', Settings::is_on( 'writing' ) ) ) {
			return;
		}
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_classic_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_elementor' ) );
		add_action( 'admin_init', array( $this, 'add_term_rows' ) );
	}

	/**
	 * The checker on the edit page of every public category, tag and other term, after the other fields.
	 */
	public function add_term_rows() {
		foreach ( array_keys( Settings::available_taxonomies() ) as $taxonomy ) {
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'render_term_row' ), 99 );
		}
	}

	/**
	 * Row of the term form that holds the checker. The script fills it.
	 */
	public function render_term_row() {
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Persian writing (SEOfa)', 'seofa' ) . '</th><td>';
		$this->render_classic_box();
		echo '</td></tr>';
	}

	/**
	 * Enqueue the checker in the Elementor editor.
	 */
	public function enqueue_elementor() {
		self::enqueue_engine();
		wp_enqueue_script(
			'seofa-writing-elementor',
			SEOFA_URL . 'assets/js/seofa-writing-elementor.js',
			array( 'seofa-writing', 'wp-i18n' ),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing-elementor.js' ),
			true
		);
		wp_set_script_translations( 'seofa-writing-elementor', 'seofa', SEOFA_DIR . 'languages' );
	}

	/**
	 * Whether this post is edited in the classic editor.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public static function is_classic( $post ) {
		return $post instanceof \WP_Post && post_type_supports( $post->post_type, 'editor' ) && ! use_block_editor_for_post( $post );
	}

	/**
	 * The «Persian writing (SEOfa)» box in the classic editor sidebar. The script fills it.
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 */
	public function add_classic_box( $post_type, $post = null ) {
		if ( ! self::is_classic( $post ) ) {
			return;
		}
		add_meta_box(
			'seofa-writing',
			__( 'Persian writing (SEOfa)', 'seofa' ),
			array( $this, 'render_classic_box' ),
			null,
			'side',
			'low'
		);
	}

	/**
	 * Box markup: an empty container that the script fills.
	 */
	public function render_classic_box() {
		echo '<div id="seofa-writing-box"><p>' . esc_html__( 'Checking…', 'seofa' ) . '</p></div>';
	}

	/**
	 * Enqueue the checker on the classic editor screen and the edit page of a term.
	 */
	public function enqueue_classic() {
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_term = $screen && 'term' === $screen->base && isset( Settings::available_taxonomies()[ $screen->taxonomy ] );
		if ( ! $is_term && ( ! $screen || 'post' !== $screen->base || ! self::is_classic( get_post() ) ) ) {
			return;
		}
		self::enqueue_engine();
		$this->enqueue_fields();
		wp_enqueue_script(
			'seofa-writing-classic',
			SEOFA_URL . 'assets/js/seofa-writing-classic.js',
			array( 'seofa-writing', 'seofa-writing-fields', 'wp-i18n', 'jquery' ),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing-classic.js' ),
			true
		);
		wp_set_script_translations( 'seofa-writing-classic', 'seofa', SEOFA_DIR . 'languages' );
	}

	/**
	 * The SEO title and meta description of Rank Math or Yoast SEO, for the two editors that check them.
	 */
	private function enqueue_fields() {
		wp_enqueue_script(
			'seofa-writing-fields',
			SEOFA_URL . 'assets/js/seofa-writing-fields.js',
			array(),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing-fields.js' ),
			true
		);
	}

	/**
	 * The rules engine, shared by the three editors and the site check, with the user's settings.
	 */
	public static function enqueue_engine() {
		wp_enqueue_script(
			'seofa-writing',
			SEOFA_URL . 'assets/js/seofa-writing.js',
			array(),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing.js' ),
			true
		);
		wp_add_inline_script( 'seofa-writing', 'window.seofaWritingConfig = ' . wp_json_encode( Settings::writing_config(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Enqueue the checker and its panel in the block editor.
	 */
	public function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		self::enqueue_engine();
		$this->enqueue_fields();
		wp_enqueue_script(
			'seofa-writing-panel',
			SEOFA_URL . 'assets/js/seofa-writing-panel.js',
			array( 'seofa-writing', 'seofa-writing-fields', 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-blocks', 'wp-i18n', 'wp-rich-text', 'wp-hooks', 'wp-notices' ),
			Editor_Analysis::asset_version( 'assets/js/seofa-writing-panel.js' ),
			true
		);
		wp_set_script_translations( 'seofa-writing-panel', 'seofa', SEOFA_DIR . 'languages' );
	}
}
