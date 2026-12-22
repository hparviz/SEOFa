<?php
/**
 * Plugins screen links and the bundled translations.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Links under the plugin on the Plugins screen, and loading of the bundled translation.
 */
class Admin {

	/** Hooks. */
	public function register() {
		add_action( 'init', array( $this, 'load_translation' ), 1 );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
	}

	/**
	 * Load the translation shipped with the plugin (languages/seofa-{locale}.mo) when there is
	 * no language pack from translate.wordpress.org for the user's language.
	 */
	public function load_translation() {
		$locale = determine_locale();
		if ( is_readable( WP_LANG_DIR . '/plugins/seofa-' . $locale . '.mo' ) ) {
			return;
		}
		$mo = SEOFA_DIR . 'languages/seofa-' . $locale . '.mo';
		if ( is_readable( $mo ) ) {
			load_textdomain( 'seofa', $mo );
		}
	}

	/**
	 * GitHub, Telegram channel and guide links under the plugin's description.
	 *
	 * @param array  $meta Links.
	 * @param string $file Plugin file.
	 * @return array
	 */
	public function row_meta( $meta, $file ) {
		if ( plugin_basename( SEOFA_FILE ) === $file ) {
			$meta[] = '<a href="https://github.com/hparviz/SEOFa" target="_blank" rel="noopener">GitHub</a>';
			$meta[] = '<a href="https://t.me/hparvizir" target="_blank" rel="noopener">' . esc_html__( 'Telegram channel', 'seofa' ) . '</a>';
			$meta[] = '<a href="https://github.com/hparviz/SEOFa#readme" target="_blank" rel="noopener">' . esc_html__( 'Guide', 'seofa' ) . '</a>';
		}
		return $meta;
	}
}
