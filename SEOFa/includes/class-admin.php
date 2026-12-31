<?php
/**
 * The SEOfa page in the dashboard: site check, backups, settings and guide. Also the links on the
 * Plugins screen.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * The admin page.
 */
class Admin {

	const PAGE = 'seofa';

	/** Hooks. */
	public function register() {
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SEOFA_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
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

	/**
	 * Links next to «Deactivate».
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		return array_merge(
			array(
				'<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Check the site', 'seofa' ) . '</a>',
				'<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'seofa' ) . '</a>',
			),
			$links
		);
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function url( $tab = 'check' ) {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/** The menu item. */
	public function menu() {
		add_menu_page( __( 'SEOfa', 'seofa' ), __( 'SEOfa', 'seofa' ), 'manage_options', self::PAGE, array( $this, 'render' ), 'dashicons-editor-spellcheck', 81 );
	}

	/** The settings option. */
	public function register_setting() {
		register_setting(
			'seofa',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Styles and scripts of the page.
	 *
	 * @param string $hook Page hook.
	 */
	public function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'seofa-admin', SEOFA_URL . 'assets/css/seofa-admin.css', array(), Editor_Analysis::asset_version( 'assets/css/seofa-admin.css' ) );
		if ( ! in_array( self::tab(), array( 'check', 'links', 'duplicates', 'backups' ), true ) ) {
			return;
		}
		Writing::enqueue_engine();
		Links::enqueue_engine();
		wp_enqueue_script( 'seofa-bulk', SEOFA_URL . 'assets/js/seofa-bulk.js', array( 'seofa-writing' ), Editor_Analysis::asset_version( 'assets/js/seofa-bulk.js' ), true );
		wp_enqueue_script( 'seofa-admin', SEOFA_URL . 'assets/js/seofa-admin.js', array( 'seofa-bulk', 'seofa-links', 'wp-i18n' ), Editor_Analysis::asset_version( 'assets/js/seofa-admin.js' ), true );
		wp_set_script_translations( 'seofa-admin', 'seofa', SEOFA_DIR . 'languages' );
		wp_add_inline_script(
			'seofa-admin',
			'window.seofaAdmin = ' . wp_json_encode(
				array(
					'rest'    => rest_url( Rest::SPACE . '/' ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'batch'   => Rest::BATCH,
					'locale'  => str_replace( '_', '-', determine_locale() ),
					'backups' => self::url( 'backups' ),
					'home'    => home_url( '/' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/* ------------------------------------------------------------------ Page */

	/**
	 * Tabs of the page.
	 *
	 * @return array
	 */
	private static function tabs() {
		$tabs = array(
			'check'      => __( 'Check and fix the site', 'seofa' ),
			'links'      => __( 'Internal links', 'seofa' ),
			'duplicates' => __( 'Duplicate tags', 'seofa' ),
			'backups'    => __( 'Backups and restore', 'seofa' ),
			'searches'   => __( 'Site searches', 'seofa' ),
			'settings'   => __( 'Settings', 'seofa' ),
			'guide'      => __( 'Guide', 'seofa' ),
		);
		if ( ! Settings::is_on( 'links' ) ) {
			unset( $tabs['links'] );
		}
		return $tabs;
	}

	/**
	 * The open tab.
	 *
	 * @return string
	 */
	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what is shown.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'check';
	}

	/** The page. */
	public function render() {
		$tab = self::tab();
		?>
		<div class="wrap seofa-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'SEOfa', 'seofa' ); ?></h1>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>
			<div class="seofa-hero">
				<div class="seofa-hero-logo" aria-hidden="true"><span class="dashicons dashicons-editor-spellcheck"></span></div>
				<div class="seofa-hero-text">
					<h2><?php esc_html_e( 'SEOfa', 'seofa' ); ?> <span class="seofa-ver" dir="ltr">v<?php echo esc_html( SEOFA_VERSION ); ?></span></h2>
					<p><?php esc_html_e( 'Persian for Rank Math and Yoast SEO, clean Persian slugs, a site search that finds every spelling, and correct Persian writing.', 'seofa' ); ?></p>
				</div>
				<div class="seofa-hero-actions">
					<a class="button seofa-light" href="<?php echo esc_url( self::url( 'guide' ) ); ?>"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span> <?php esc_html_e( 'Guide', 'seofa' ); ?></a>
					<a class="button seofa-ghost" href="https://github.com/hparviz/SEOFa" target="_blank" rel="noopener"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span> GitHub</a>
				</div>
			</div>
			<nav class="nav-tab-wrapper seofa-tabs">
				<?php foreach ( self::tabs() as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>"<?php echo $tab === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="seofa-layout">
				<main>
					<?php
					if ( 'settings' === $tab ) {
						$this->render_settings();
					} elseif ( 'guide' === $tab ) {
						$this->render_guide();
					} elseif ( 'searches' === $tab ) {
						$this->render_searches();
					} else {
						?>
						<div id="seofa-app" data-tab="<?php echo esc_attr( $tab ); ?>"><div class="seofa-card"><p><?php esc_html_e( 'Loading…', 'seofa' ); ?></p></div></div>
						<noscript><p><?php esc_html_e( 'This page needs JavaScript.', 'seofa' ); ?></p></noscript>
						<?php
					}
					?>
				</main>
				<?php $this->render_sidebar(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Head of a card.
	 *
	 * @param string $icon  Dashicon.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	private function card_head( $icon, $title, $desc = '' ) {
		printf(
			'<header class="seofa-card-head"><span class="dashicons %1$s" aria-hidden="true"></span><div><h2>%2$s</h2>%3$s</div></header>',
			esc_attr( $icon ),
			esc_html( $title ),
			$desc ? '<p>' . esc_html( $desc ) . '</p>' : ''
		);
	}

	/**
	 * A switch.
	 *
	 * @param string $name  Name inside the option, e.g. [search].
	 * @param bool   $on    Checked.
	 * @param string $label Label.
	 * @param string $help  Help.
	 * @param string $value Value.
	 */
	private function checkbox( $name, $on, $label, $help = '', $value = '1' ) {
		printf(
			'<label class="seofa-switch"><input type="checkbox" name="%1$s" value="%2$s"%3$s><span class="seofa-slider" aria-hidden="true"></span><span>%4$s%5$s</span></label>',
			esc_attr( Settings::OPTION . $name ),
			esc_attr( $value ),
			checked( $on, true, false ),
			esc_html( $label ),
			$help ? '<small>' . esc_html( $help ) . '</small>' : ''
		);
	}

	/** Settings tab. */
	private function render_settings() {
		$all      = Settings::all();
		$features = array(
			'analysis' => array( __( 'Persian keyphrases in Rank Math and Yoast SEO', 'seofa' ), __( 'The score counts «ي/ی», ZWNJ, plurals and ezafe as the same keyphrase.', 'seofa' ) ),
			'writing'  => array( __( 'Persian writing checker in the editors', 'seofa' ), __( 'Shows suggestions in the block editor, the classic editor, Elementor and the edit page of categories and tags.', 'seofa' ) ),
			'autofix'  => array( __( 'Correct the sure mistakes when a post is saved', 'seofa' ), __( 'In the block editor, the classic editor and Elementor. Only corrections that are right in every sentence, such as «كتاب» and «می شود»; phrases to leave alone stay as they are. Needs the writing checker above.', 'seofa' ) ),
			'links'    => array( __( 'Suggestions for internal links', 'seofa' ), __( 'The «Internal links» tab, and a section in the block editor and the classic editor. A link is only added when you click.', 'seofa' ) ),
			'slugs'    => array( __( 'Clean Persian slugs for new posts and categories', 'seofa' ), __( 'Addresses that are already saved never change.', 'seofa' ) ),
			'search'   => array( __( 'Persian site search', 'seofa' ), __( 'Finds words in every spelling, also WooCommerce products.', 'seofa' ) ),
			'keyboard' => array( __( 'Searches typed with the wrong keyboard', 'seofa' ), __( 'When a search finds nothing, it is tried in the other keyboard layout: «jvhc,» finds «ترازو». Works with the Persian site search.', 'seofa' ) ),
			'report'   => array( __( 'Report of site searches', 'seofa' ), __( 'Counts what visitors search for, for 90 days. Nothing about the visitor is stored, and searches with an email address or a long number are left out.', 'seofa' ) ),
		);
		$rules    = array(
			'mi'      => __( 'Zero-width non-joiner after «می»', 'seofa' ),
			'plural'  => __( 'Zero-width non-joiner before «ها» or «ترین»', 'seofa' ),
			'suffix'  => __( 'Zero-width non-joiner before «ای», «اند» or «تر»', 'seofa' ),
			'letters' => __( 'Arabic letters «ي» or «ك»', 'seofa' ),
			'punct'   => __( 'Spacing around punctuation', 'seofa' ),
			'quotes'  => __( 'Persian quotation marks «»', 'seofa' ),
		);
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'seofa' ); ?>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-admin-plugins', __( 'Parts of SEOfa', 'seofa' ), __( 'Turn off what you do not need.', 'seofa' ) ); ?>
				<?php
				foreach ( $features as $key => $text ) {
					$this->checkbox( '[' . $key . ']', ! empty( $all[ $key ] ), $text[0], $text[1] );
				}
				?>
			</section>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-editor-spellcheck', __( 'Writing rules', 'seofa' ), __( 'For the editors and the site check.', 'seofa' ) ); ?>
				<?php
				foreach ( $rules as $key => $label ) {
					$this->checkbox( '[rules][' . $key . ']', ! empty( $all['rules'][ $key ] ), $label );
				}
				?>
			</section>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-hidden', __( 'Phrases to leave alone', 'seofa' ), __( 'One phrase on each line, as it is written on your site. The «Ignore» button of the site check adds to this list.', 'seofa' ) ); ?>
				<label class="screen-reader-text" for="seofa-ignore"><?php esc_html_e( 'Phrases to leave alone', 'seofa' ); ?></label>
				<textarea id="seofa-ignore" class="large-text" rows="7" dir="auto" name="<?php echo esc_attr( Settings::OPTION ); ?>[ignore]"><?php echo esc_textarea( implode( "\n", $all['ignore'] ) ); ?></textarea>
			</section>
			<section class="seofa-card" id="seofa-synonyms-card">
				<?php $this->card_head( 'dashicons-randomize', __( 'Synonyms for the site search', 'seofa' ), __( 'On each line, words that mean the same, with a comma between them. A search for one also finds the others, for example: موبایل، گوشی، تلفن همراه', 'seofa' ) ); ?>
				<label class="screen-reader-text" for="seofa-synonyms"><?php esc_html_e( 'Synonyms for the site search', 'seofa' ); ?></label>
				<textarea id="seofa-synonyms" class="large-text" rows="6" dir="auto" name="<?php echo esc_attr( Settings::OPTION ); ?>[synonyms]"><?php echo esc_textarea( implode( "\n", $all['synonyms'] ) ); ?></textarea>
			</section>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-admin-site-alt3', __( 'What the site check covers', 'seofa' ) ); ?>
				<?php
				foreach ( Settings::available_types() as $name => $label ) {
					$this->checkbox( '[types][]', in_array( $name, $all['types'], true ), $label, '', $name );
				}
				$this->checkbox( '[images]', ! empty( $all['images'] ), __( 'Images in the media library', 'seofa' ), __( 'Alternative text, caption and description, and a list of images without an alternative text.', 'seofa' ) );
				echo '<h3>' . esc_html__( 'Categories and tags', 'seofa' ) . '</h3>';
				foreach ( Settings::available_taxonomies() as $name => $label ) {
					$this->checkbox( '[taxonomies][]', in_array( $name, $all['taxonomies'], true ), $label, '', $name );
				}
				?>
			</section>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-trash', __( 'When the plugin is deleted', 'seofa' ) ); ?>
				<?php $this->checkbox( '[uninstall]', ! empty( $all['uninstall'] ), __( 'Also delete the settings, all backups and the report of searches', 'seofa' ), __( 'Leave this off if you may install SEOfa again: without the backups a correction can no longer be undone.', 'seofa' ) ); ?>
			</section>
			<div class="seofa-actions"><?php submit_button( '', 'primary', 'submit', false ); ?></div>
		</form>
		<?php
	}

	/** Tab with the searches of visitors. */
	private function render_searches() {
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses what is shown.
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		if ( isset( $_GET['cleared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The report of searches was deleted.', 'seofa' ) . '</p></div>';
		}
		$report  = Search_Report::read( $days );
		$numbers = array(
			array( __( 'Searches', 'seofa' ), $report['total'] ),
			array( __( 'Different searches', 'seofa' ), $report['different'] ),
			array( __( 'Searches that found nothing', 'seofa' ), $report['missing'] ),
			array( __( 'Corrected from the wrong keyboard', 'seofa' ), $report['converted'] ),
		);
		?>
		<section class="seofa-card">
			<?php $this->card_head( 'dashicons-search', __( 'What visitors search for', 'seofa' ), __( 'Your own searches while you are logged in as a writer or manager, and those of search engines, are not counted.', 'seofa' ) ); ?>
			<?php if ( ! Settings::is_on( 'report' ) ) : ?>
				<p class="seofa-bad"><?php esc_html_e( 'The report is turned off in the settings, so new searches are not counted.', 'seofa' ); ?></p>
			<?php endif; ?>
			<p class="seofa-row">
				<?php foreach ( array( 7, 30, 90 ) as $period ) : ?>
					<a class="button<?php echo $period === $days ? ' button-primary' : ''; ?>"<?php echo $period === $days ? ' aria-current="true"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'days', $period, self::url( 'searches' ) ) ); ?>">
						<?php
						/* translators: %s: number of days. */
						echo esc_html( sprintf( __( 'Last %s days', 'seofa' ), number_format_i18n( $period ) ) );
						?>
					</a>
				<?php endforeach; ?>
			</p>
			<div class="seofa-stats">
				<?php foreach ( $numbers as $number ) : ?>
					<div><strong><?php echo esc_html( number_format_i18n( $number[1] ) ); ?></strong><?php echo esc_html( $number[0] ); ?></div>
				<?php endforeach; ?>
			</div>
			<?php if ( ! $report['total'] ) : ?>
				<p><?php esc_html_e( 'No searches yet. They appear here as soon as visitors use the search box of your site.', 'seofa' ); ?></p>
			<?php endif; ?>
		</section>
		<?php if ( $report['none'] ) : ?>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-warning', __( 'Found nothing', 'seofa' ), __( 'Visitors want this and do not find it. If you have it under another name, add both names to the synonyms; otherwise it is an idea for a new page or product.', 'seofa' ) ); ?>
				<?php $this->searches_table( $report['none'], false ); ?>
				<p><a class="button" href="<?php echo esc_url( self::url( 'settings' ) . '#seofa-synonyms-card' ); ?>"><?php esc_html_e( 'Edit the synonyms', 'seofa' ); ?></a></p>
			</section>
		<?php endif; ?>
		<?php if ( $report['top'] ) : ?>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-chart-bar', __( 'Most searched', 'seofa' ) ); ?>
				<?php $this->searches_table( $report['top'], true ); ?>
			</section>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-trash', __( 'Delete the report', 'seofa' ), __( 'Searches older than 90 days are deleted on their own.', 'seofa' ) ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="seofa_clear_searches">
					<?php wp_nonce_field( 'seofa_clear_searches' ); ?>
					<button class="button" onclick="return confirm( this.dataset.confirm )" data-confirm="<?php esc_attr_e( 'Delete all recorded searches? This cannot be undone.', 'seofa' ); ?>"><?php esc_html_e( 'Delete all recorded searches', 'seofa' ); ?></button>
				</form>
			</section>
			<?php
		endif;
	}

	/**
	 * Table of searches.
	 *
	 * @param array[] $rows         Rows of Search_Report::read().
	 * @param bool    $with_results Show the number of results.
	 */
	private function searches_table( $rows, $with_results ) {
		?>
		<table class="seofa-table">
			<thead><tr>
				<th><?php esc_html_e( 'Search', 'seofa' ); ?></th>
				<th><?php esc_html_e( 'Times', 'seofa' ); ?></th>
				<?php if ( $with_results ) : ?>
					<th><?php esc_html_e( 'Results', 'seofa' ); ?></th>
				<?php endif; ?>
				<th><?php esc_html_e( 'Last time', 'seofa' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td>
						<bdi><?php echo esc_html( $row['term'] ); ?></bdi>
						<?php if ( $row['converted'] > 0 ) : ?>
							<small>
							<?php
							/* translators: %s: number of searches. */
							echo esc_html( sprintf( __( 'Typed with the wrong keyboard: %s times', 'seofa' ), number_format_i18n( $row['converted'] ) ) );
							?>
							</small>
						<?php elseif ( Keyboard::is_suspicious( $row['term'] ) && '' !== Keyboard::convert( $row['term'] ) ) : ?>
							<small>
							<?php
							/* translators: %s: the search text on the Persian keyboard. */
							echo esc_html( sprintf( __( 'On the Persian keyboard: %s', 'seofa' ), Keyboard::convert( $row['term'] ) ) );
							?>
							</small>
						<?php endif; ?>
					</td>
					<td data-label="<?php esc_attr_e( 'Times', 'seofa' ); ?>"><?php echo esc_html( number_format_i18n( $row['searches'] ) ); ?></td>
					<?php if ( $with_results ) : ?>
						<td data-label="<?php esc_attr_e( 'Results', 'seofa' ); ?>"><?php echo $row['results'] > 0 ? esc_html( number_format_i18n( $row['results'] ) ) : '<span class="seofa-bad">' . esc_html__( 'Nothing', 'seofa' ) . '</span>'; ?></td>
					<?php endif; ?>
					<td data-label="<?php esc_attr_e( 'Last time', 'seofa' ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row['day'] ) ) ); ?></td>
					<td class="seofa-end"><a href="<?php echo esc_url( add_query_arg( 's', rawurlencode( $row['term'] ), home_url( '/' ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See it on the site', 'seofa' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** Guide tab. */
	private function render_guide() {
		$steps = array(
			array(
				'dashicons-search',
				__( 'Fix the writing of the whole site', 'seofa' ),
				array(
					__( 'Open «Check and fix the site» and click «Check the whole site». Nothing changes in this step.', 'seofa' ),
					__( 'Look through «Need a look». If a correction is wrong for your site, click «Ignore»; it is left alone from then on, everywhere.', 'seofa' ),
					__( 'Try one post first with its own «Fix» button and look at it on the site. Then click «Fix the sure ones», and after your look also «Fix all».', 'seofa' ),
					__( 'Keep the page open until it is done. If you use a cache plugin, clear the cache at the end.', 'seofa' ),
				),
			),
			array(
				'dashicons-backup',
				__( 'Undo a correction', 'seofa' ),
				array(
					__( 'Before each correction the old text is stored. Open «Backups and restore» and click «Restore» for a whole run, or for one post or category.', 'seofa' ),
					__( 'A post that you edited after the correction is not overwritten; you can restore it on its own if you want the old text back.', 'seofa' ),
					__( 'After several runs, restore the newest one first.', 'seofa' ),
					__( 'Backups are kept until you delete them. They hold only the name or title, text, short description, SEO title and meta description, so keep the normal backup of your site too.', 'seofa' ),
				),
			),
			array(
				'dashicons-edit',
				__( 'Fix one post while you write', 'seofa' ),
				array(
					__( 'Block editor: the «Persian writing (SEOfa)» section in the sidebar of the post.', 'seofa' ),
					__( 'Categories and tags: the «Persian writing (SEOfa)» part of the edit page, under the description.', 'seofa' ),
					__( 'Classic editor and WooCommerce products: the «Persian writing (SEOfa)» box in the side column.', 'seofa' ),
					__( 'Elementor: the button in the bottom corner of the editor.', 'seofa' ),
					__( 'If you turn on «Correct the sure mistakes when a post is saved» in the settings, you do not have to click for those.', 'seofa' ),
					__( 'Save the post afterwards. These corrections are undone with the editor\'s own Undo or the post\'s revisions, not from «Backups and restore».', 'seofa' ),
				),
			),
			array(
				'dashicons-admin-links',
				__( 'Internal links', 'seofa' ),
				array(
					__( 'Open «Internal links» and click «Find places for links». SEOfa looks for the focus keyphrases and titles of your pages, in every Persian spelling, in the texts of the others.', 'seofa' ),
					__( 'Read each sentence, choose the ones where a link helps the reader, and click «Add the chosen links». Links that you do not choose are not added.', 'seofa' ),
					__( 'Better keyphrases give better suggestions: a page without a focus keyphrase is only found by its title.', 'seofa' ),
					__( 'The new links are undone from «Backups and restore», like the corrections.', 'seofa' ),
					__( 'While you write: the «Internal links (SEOfa)» section of the block editor and the classic editor.', 'seofa' ),
				),
			),
			array(
				'dashicons-tag',
				__( 'Duplicate tags', 'seofa' ),
				array(
					__( 'Open «Duplicate tags». SEOfa shows the tags that differ only in spelling, such as «دستبند نقره» and «دست بند نقره».', 'seofa' ),
					__( 'In each group choose the tag to keep, tick the groups that really mean the same, and click «Merge the chosen groups».', 'seofa' ),
					__( 'The posts and products of the other tags get the tag you kept, and the old addresses lead there (redirect 301) as long as SEOfa is active.', 'seofa' ),
					__( 'A merge is undone from «Backups and restore»: the tag comes back with its address and its posts.', 'seofa' ),
				),
			),
			array(
				'dashicons-search',
				__( 'Site search', 'seofa' ),
				array(
					__( '«Site searches» shows what visitors look for and what they do not find. The numbers start from the day this version was installed.', 'seofa' ),
					__( 'When visitors use another name for something you have, add both names to the synonyms in the settings.', 'seofa' ),
					__( 'A search typed with the wrong keyboard is corrected when it finds nothing, or when it has signs that English words do not have, such as «;jhf» for «کتاب».', 'seofa' ),
					__( 'If your theme shows results while the visitor types, those are not in the report: only searches that open the results page are counted.', 'seofa' ),
				),
			),
			array(
				'dashicons-chart-line',
				__( 'Rank Math and Yoast SEO', 'seofa' ),
				array(
					__( 'There is nothing to click: the score understands Persian spellings as soon as SEOfa is active. The score changes only where the keyphrase was written in another form.', 'seofa' ),
					__( 'The site check also lists posts without a focus keyphrase, without a meta description, or with the keyphrase of another post. SEOfa does not fill these in; that choice is yours.', 'seofa' ),
				),
			),
		);
		foreach ( $steps as $step ) {
			echo '<section class="seofa-card">';
			$this->card_head( $step[0], $step[1] );
			echo '<ol>';
			foreach ( $step[2] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ol></section>';
		}
		echo '<p><a href="https://github.com/hparviz/SEOFa#readme" target="_blank" rel="noopener">' . esc_html__( 'Full guide on GitHub', 'seofa' ) . '</a></p>';
	}

	/** Side column: the author, and cards that are added with the seofa_sidebar action. */
	private function render_sidebar() {
		$links = array(
			array( 'https://hparviz.ir', 'dashicons-admin-site-alt3', 'hparviz.ir', 'site' ),
			array( 'https://t.me/hparvizir', 'dashicons-megaphone', __( 'Telegram channel', 'seofa' ), 'telegram' ),
			array( 'https://www.linkedin.com/in/hparviz/', 'dashicons-linkedin', 'LinkedIn', 'linkedin' ),
			array( 'https://github.com/hparviz/SEOFa', 'dashicons-editor-code', 'GitHub', 'github' ),
		);
		?>
		<aside class="seofa-side">
			<?php
			/** Cards above the author's card. */
			do_action( 'seofa_sidebar' );
			?>
			<div class="seofa-card seofa-author">
				<div class="seofa-avatar" aria-hidden="true">HP</div>
				<h3><?php esc_html_e( 'Hamid Parviz', 'seofa' ); ?></h3>
				<p><?php esc_html_e( 'Creator of SEOfa. Follow the channel for tutorials, release news and support.', 'seofa' ); ?></p>
				<ul class="seofa-social">
					<?php foreach ( $links as $l ) : ?>
						<li><a class="seofa-s-<?php echo esc_attr( $l[3] ); ?>" href="<?php echo esc_url( $l[0] ); ?>" target="_blank" rel="noopener"><span class="dashicons <?php echo esc_attr( $l[1] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $l[2] ); ?></span></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</aside>
		<?php
	}
}
