<?php
/**
 * F1 — Persian keyphrase matching inside Rank Math and Yoast SEO content analysis.
 *
 * Only the copy of the text that those plugins analyse is changed; post content is never touched.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the matcher in the block editor and extends Rank Math's letter map.
 */
final class Editor_Analysis {

	/**
	 * Register hooks.
	 */
	public function register() {
		if ( ! apply_filters( 'seofa_analysis_enabled', Settings::is_on( 'analysis' ) ) ) {
			return;
		}
		add_filter( 'rank_math/metabox/diacritics', array( $this, 'rank_math_map' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 99 );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_scripts' ), 99 );
	}

	/**
	 * Rank Math replaces every regex in this map with its key, in the keyword, the SEO title and
	 * the content, before every test. The map is static, so only keyword-independent rules go here.
	 *
	 * @param array|false $map Rank Math's map: replacement => JS regex source.
	 * @return array
	 */
	public function rank_math_map( $map ) {
		$map    = is_array( $map ) ? $map : array();
		$letter = '[\u0600-\u06FF]';

		$map['ی'] = '[\u064A\u0649]';
		$map['ک'] = '[\u0643]';

		/*
		 * Uniform light stemming (applied to keyword, title and text alike, so matching stays consistent):
		 * plural «ها»(+ی/یی) on 3+ letter words, ezafe «ی» after و/ا, diacritics/tatweel, and ZWNJ
		 * (Rank Math's subheading test fails on ZWNJ even for an exact match).
		 */
		$map[''] = implode(
			'|',
			array(
				'(?<=' . $letter . '{3})\u200C?ها(?:یی|ی)?(?!' . $letter . ')',
				'(?<=' . $letter . '{2}[وا])ی(?!' . $letter . ')',
				'[\u064B-\u0652\u0670\u0640]',
				'\u200C',
			)
		);

		return $map;
	}

	/**
	 * Enqueue the matcher and the integrations on the edit screen of a post (block or classic editor) or a term.
	 */
	public function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->base, array( 'post', 'term' ), true ) ) {
			return;
		}
		$this->enqueue_scripts();
	}

	/**
	 * Enqueue the matcher and the integrations, when a supported plugin is active. Also runs in the
	 * Elementor editor, where Rank Math and Yoast SEO show their analysis in the Elementor panel.
	 */
	public function enqueue_scripts() {
		if ( ! defined( 'RANK_MATH_VERSION' ) && ! defined( 'WPSEO_VERSION' ) ) {
			return;
		}

		wp_enqueue_script(
			'seofa-matcher',
			SEOFA_URL . 'assets/js/seofa-matcher.js',
			array(),
			self::asset_version( 'assets/js/seofa-matcher.js' ),
			true
		);
		wp_enqueue_script(
			'seofa-editor-analysis',
			SEOFA_URL . 'assets/js/seofa-editor-analysis.js',
			array( 'seofa-matcher', 'wp-hooks', 'wp-data' ),
			self::asset_version( 'assets/js/seofa-editor-analysis.js' ),
			true
		);
	}

	/**
	 * Version string that changes whenever the file changes, so browsers never run stale analysis code.
	 *
	 * @param string $relative Path relative to the plugin directory.
	 * @return string
	 */
	public static function asset_version( $relative ) {
		$path = SEOFA_DIR . $relative;
		return file_exists( $path ) ? SEOFA_VERSION . '.' . filemtime( $path ) : SEOFA_VERSION;
	}
}
