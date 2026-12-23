<?php
/**
 * Bundled translations (GitHub edition only). The WordPress.org edition is built without this file and
 * gets its translations as language packs from translate.wordpress.org.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Loads languages/seofa-{locale}.mo.
 */
class Translation {

	/** Hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load' ), 1 );
	}

	/** Load the bundled translation when there is no language pack for the user's language. */
	public static function load() {
		$locale = determine_locale();
		if ( is_readable( WP_LANG_DIR . '/plugins/seofa-' . $locale . '.mo' ) ) {
			return;
		}
		$mo = SEOFA_DIR . 'languages/seofa-' . $locale . '.mo';
		if ( is_readable( $mo ) ) {
			load_textdomain( 'seofa', $mo );
		}
	}
}
