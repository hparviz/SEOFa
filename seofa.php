<?php
/**
 * Plugin Name:       SEOfa
 * Plugin URI:        https://github.com/hparviz/seofa
 * Description:       Teaches Rank Math and Yoast SEO to understand Persian: Arabic/Persian letters, ZWNJ, plurals and ezafe in focus keyphrases, and Persian-friendly slugs.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            Hamid Parviz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seofa
 *
 * @package SEOfa
 */

defined( 'ABSPATH' ) || exit;

define( 'SEOFA_VERSION', '0.1.0' );
define( 'SEOFA_FILE', __FILE__ );
define( 'SEOFA_DIR', plugin_dir_path( __FILE__ ) );
define( 'SEOFA_URL', plugin_dir_url( __FILE__ ) );

require_once SEOFA_DIR . 'includes/class-normalizer.php';
require_once SEOFA_DIR . 'includes/class-slugs.php';
require_once SEOFA_DIR . 'includes/class-editor-analysis.php';

add_action(
	'plugins_loaded',
	static function () {
		( new SEOfa\Slugs() )->register();
		( new SEOfa\Editor_Analysis() )->register();
	}
);
