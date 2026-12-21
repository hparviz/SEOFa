<?php
/**
 * Plugin Name: SEOfa Spike
 * Description: Throwaway spike — teaches Rank Math and Yoast content analysis about Persian keyphrase variants.
 * Version: 0.0.1
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: seofa
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rank Math: its analyzer replaces every regex in this map with the key, in the
 * keyword, the SEO title and the content. Add Arabic → Persian letter mapping.
 */
add_filter(
	'rank_math/metabox/diacritics',
	function ( $map ) {
		$map = is_array( $map ) ? $map : [];
		$map['ی'] = '[\u064A\u0649]'; // Arabic yeh, alef maksura.
		$map['ک'] = '[\u0643]';       // Arabic kaf.

		/*
		 * Light, uniform stemming. Applied to keyword, title and text alike, so matching stays
		 * consistent. This is the only way found to reach the SEO title, which has no content filter.
		 *  1. Plural «ها» (+ «ی»/«یی») at the end of a word of 3+ letters: ترازوهای → ترازو
		 *  2. Ezafe «ی» after و/ا: ترازوی → ترازو
		 *  3. Any remaining ZWNJ: لپ‌تاپ → لپتاپ (Rank Math's subheading test mishandles it)
		 */
		$letter     = '[\u0600-\u06FF]';
		$map['']    = implode(
			'|',
			[
				'(?<=' . $letter . '{3})\u200C?ها(?:یی|ی)?(?!' . $letter . ')',
				'(?<=' . $letter . '{2}[وا])ی(?!' . $letter . ')',
				'\u200C',
			]
		);
		return $map;
	}
);

add_action(
	'enqueue_block_editor_assets',
	function () {
		$base = plugin_dir_url( __FILE__ ) . 'assets/';
		wp_enqueue_script( 'seofa-matcher', $base . 'seofa-matcher.js', [], '0.0.1', true );
		wp_enqueue_script( 'seofa-integrations', $base . 'seofa-integrations.js', [ 'seofa-matcher', 'wp-hooks', 'wp-data', 'jquery' ], '0.0.1', true );
	}
);
