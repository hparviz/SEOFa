<?php
/**
 * Plugin Name:       SEOfa
 * Plugin URI:        https://github.com/hparviz/SEOFa
 * Description:       Teaches Rank Math and Yoast SEO to understand Persian: Arabic/Persian letters, ZWNJ, plurals and ezafe in focus keyphrases, Persian-friendly slugs, a site search that finds Persian words in every spelling, and a Persian writing checker for one post or the whole site, with backups.
 * Version:           0.11.0
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            Hamid Parviz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seofa
 * Domain Path:       /languages
 * Update URI:        https://github.com/hparviz/SEOFa
 *
 * @package SEOfa
 */

defined( 'ABSPATH' ) || exit;

define( 'SEOFA_VERSION', '0.11.0' );
define( 'SEOFA_FILE', __FILE__ );
define( 'SEOFA_DIR', plugin_dir_path( __FILE__ ) );
define( 'SEOFA_URL', plugin_dir_url( __FILE__ ) );

require_once SEOFA_DIR . 'includes/class-settings.php';
require_once SEOFA_DIR . 'includes/class-normalizer.php';
require_once SEOFA_DIR . 'includes/class-slugs.php';
require_once SEOFA_DIR . 'includes/class-editor-analysis.php';
require_once SEOFA_DIR . 'includes/class-keyboard.php';
require_once SEOFA_DIR . 'includes/class-search.php';
require_once SEOFA_DIR . 'includes/class-search-report.php';
require_once SEOFA_DIR . 'includes/class-writing.php';
require_once SEOFA_DIR . 'includes/class-backups.php';
require_once SEOFA_DIR . 'includes/class-site-content.php';
require_once SEOFA_DIR . 'includes/class-term-content.php';
require_once SEOFA_DIR . 'includes/class-duplicates.php';
require_once SEOFA_DIR . 'includes/class-links.php';
require_once SEOFA_DIR . 'includes/class-rest.php';
require_once SEOFA_DIR . 'includes/class-admin.php';
require_once SEOFA_DIR . 'includes/class-translation.php'; // github-edition.
require_once SEOFA_DIR . 'includes/class-updater.php'; // github-edition.

add_action(
	'plugins_loaded',
	static function () {
		( new SEOfa\Slugs() )->register();
		( new SEOfa\Editor_Analysis() )->register();
		( new SEOfa\Search() )->register();
		( new SEOfa\Search_Report() )->register();
		( new SEOfa\Writing() )->register();
		( new SEOfa\Links() )->register();
		( new SEOfa\Duplicates() )->register();
		( new SEOfa\Rest() )->register();
		( new SEOfa\Admin() )->register();
		SEOfa\Translation::init(); // github-edition.
		SEOfa\Updater::init(); // github-edition.
	}
);
