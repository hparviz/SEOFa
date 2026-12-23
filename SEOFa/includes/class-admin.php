<?php
/**
 * The SEOfa page in the dashboard: site check, backups, settings and guide. Also the links on the
 * Plugins screen and the bundled translations.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * The admin page and its requests.
 */
class Admin {

	const PAGE  = 'seofa';
	const NONCE = 'seofa_tools';

	/** Most posts in one request. */
	const BATCH = 10;

	/** Seconds after which a request leaves the rest of its posts for the next one. */
	const TIME = 12;

	/** Hooks. */
	public function register() {
		add_action( 'init', array( $this, 'load_translation' ), 1 );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SEOFA_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_seofa_check_updates', array( $this, 'check_updates' ) );
		foreach ( array( 'ids', 'items', 'fix', 'ignore', 'runs', 'rows', 'restore', 'delete_run' ) as $name ) {
			add_action( 'wp_ajax_seofa_' . $name, array( $this, 'ajax_' . $name ) );
		}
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
	private static function url( $tab = 'check' ) {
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
		if ( ! in_array( self::tab(), array( 'check', 'backups' ), true ) ) {
			return;
		}
		Writing::enqueue_engine();
		wp_enqueue_script( 'seofa-bulk', SEOFA_URL . 'assets/js/seofa-bulk.js', array( 'seofa-writing' ), Editor_Analysis::asset_version( 'assets/js/seofa-bulk.js' ), true );
		wp_enqueue_script( 'seofa-admin', SEOFA_URL . 'assets/js/seofa-admin.js', array( 'seofa-bulk', 'wp-i18n' ), Editor_Analysis::asset_version( 'assets/js/seofa-admin.js' ), true );
		wp_set_script_translations( 'seofa-admin', 'seofa', SEOFA_DIR . 'languages' );
		wp_add_inline_script(
			'seofa-admin',
			'window.seofaAdmin = ' . wp_json_encode(
				array(
					'ajax'    => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE ),
					'batch'   => self::BATCH,
					'locale'  => str_replace( '_', '-', determine_locale() ),
					'backups' => self::url( 'backups' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/* ------------------------------------------------------------------ Requests */

	/**
	 * Allow only administrators with a valid nonce, and read the JSON of the request.
	 *
	 * @return array
	 */
	private function request() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every value is checked where it is used.
		$data = isset( $_POST['payload'] ) ? json_decode( wp_unslash( $_POST['payload'] ), true ) : null;
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Name of a run from a request, or empty.
	 *
	 * @param array $data Request.
	 * @return string
	 */
	private static function run( $data ) {
		$run = $data['run'] ?? '';
		return is_string( $run ) && preg_match( '/^\d{14}[a-z0-9]{5}$/', $run ) ? $run : '';
	}

	/** IDs of the posts to check. */
	public function ajax_ids() {
		$this->request();
		wp_send_json_success( Site_Content::ids() );
	}

	/** Texts of some posts. */
	public function ajax_items() {
		$data  = $this->request();
		$items = array();
		foreach ( array_slice( (array) ( $data['ids'] ?? array() ), 0, self::BATCH ) as $id ) {
			$item = Site_Content::item( absint( $id ) );
			if ( $item ) {
				$items[] = $item;
			}
		}
		wp_send_json_success( $items );
	}

	/** Correct some posts. */
	public function ajax_fix() {
		$data    = $this->request();
		$run     = self::run( $data );
		$run     = '' !== $run ? $run : Backups::new_run();
		$results = array();
		foreach ( array_slice( (array) ( $data['posts'] ?? array() ), 0, self::BATCH ) as $post ) {
			if ( ! is_array( $post ) || ! isset( $post['id'], $post['fields'] ) || ! is_array( $post['fields'] ) ) {
				continue;
			}
			$id             = absint( $post['id'] );
			$results[ $id ] = $this->is_late() ? 'later' : Site_Content::fix( $id, $post['fields'], $run, absint( $post['count'] ?? 0 ) );
		}
		wp_send_json_success(
			array(
				'run'     => $run,
				'results' => (object) $results,
			)
		);
	}

	/** Leave a phrase alone, or stop doing so. */
	public function ajax_ignore() {
		$data = $this->request();
		wp_send_json_success( Settings::set_ignored( is_string( $data['phrase'] ?? null ) ? $data['phrase'] : '', ! empty( $data['add'] ) ) );
	}

	/** List of runs. */
	public function ajax_runs() {
		$this->request();
		$runs = array();
		foreach ( Backups::runs() as $run ) {
			$user   = get_userdata( (int) $run['user_id'] );
			$runs[] = array(
				'run'      => $run['run'],
				'date'     => get_date_from_gmt( $run['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'user'     => $user ? $user->display_name : '',
				'items'    => (int) $run['items'],
				'changes'  => (int) $run['changes'],
				'restored' => (int) $run['restored'],
				'size'     => size_format( (int) $run['bytes'], 1 ),
			);
		}
		wp_send_json_success( $runs );
	}

	/** Posts of a run. */
	public function ajax_rows() {
		$rows = array();
		foreach ( Backups::rows( self::run( $this->request() ) ) as $row ) {
			$post   = get_post( (int) $row['post_id'] );
			$rows[] = array(
				'id'       => (int) $row['id'],
				'title'    => $post && '' !== $post->post_title ? wp_specialchars_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES ) : '#' . (int) $row['post_id'],
				'edit'     => $post ? (string) get_edit_post_link( $post->ID, 'raw' ) : '',
				'changes'  => (int) $row['changes'],
				'restored' => (bool) $row['restored'],
			);
		}
		wp_send_json_success( $rows );
	}

	/** Put the texts of some backups back. */
	public function ajax_restore() {
		$data    = $this->request();
		$results = array();
		foreach ( array_slice( (array) ( $data['ids'] ?? array() ), 0, self::BATCH ) as $id ) {
			$id             = absint( $id );
			$results[ $id ] = $this->is_late() ? 'later' : Backups::restore( $id, ! empty( $data['force'] ) );
		}
		wp_send_json_success( (object) $results );
	}

	/**
	 * Whether this request has run long enough. Slow servers stop a request after 30 seconds, and a
	 * post must never be cut off in the middle. The first post of a request is always done.
	 *
	 * @return bool
	 */
	private function is_late() {
		static $start = 0;
		if ( ! $start ) {
			$start = microtime( true );
			return false;
		}
		return microtime( true ) - $start > self::TIME;
	}

	/** Delete the backups of a run. */
	public function ajax_delete_run() {
		$run = self::run( $this->request() );
		if ( '' !== $run ) {
			Backups::delete( $run );
		}
		wp_send_json_success();
	}

	/** Ask GitHub for a new version now (GitHub edition). */
	public function check_updates() {
		check_admin_referer( 'seofa_check_updates' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to update plugins.', 'seofa' ), 403 );
		}
		$rel = class_exists( __NAMESPACE__ . '\Updater' ) ? Updater::refresh() : array();
		wp_safe_redirect( add_query_arg( 'seofa_update', $rel ? 'ok' : 'failed', self::url( 'settings' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ Page */

	/**
	 * Tabs of the page.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'check'    => __( 'Check and fix the site', 'seofa' ),
			'backups'  => __( 'Backups and restore', 'seofa' ),
			'settings' => __( 'Settings', 'seofa' ),
			'guide'    => __( 'Guide', 'seofa' ),
		);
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
			'writing'  => array( __( 'Persian writing checker in the editors', 'seofa' ), __( 'Shows suggestions next to the post in the block editor, the classic editor and Elementor.', 'seofa' ) ),
			'slugs'    => array( __( 'Clean Persian slugs for new posts', 'seofa' ), __( 'Addresses that are already saved never change.', 'seofa' ) ),
			'search'   => array( __( 'Persian site search', 'seofa' ), __( 'Finds words in every spelling, also WooCommerce products.', 'seofa' ) ),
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
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-admin-site-alt3', __( 'What the site check covers', 'seofa' ) ); ?>
				<?php
				foreach ( Settings::available_types() as $name => $label ) {
					$this->checkbox( '[types][]', in_array( $name, $all['types'], true ), $label, '', $name );
				}
				?>
			</section>
			<section class="seofa-card">
				<?php $this->card_head( 'dashicons-trash', __( 'When the plugin is deleted', 'seofa' ) ); ?>
				<?php $this->checkbox( '[uninstall]', ! empty( $all['uninstall'] ), __( 'Also delete the settings and all backups', 'seofa' ), __( 'Leave this off if you may install SEOfa again: without the backups a correction can no longer be undone.', 'seofa' ) ); ?>
			</section>
			<div class="seofa-actions"><?php submit_button( '', 'primary', 'submit', false ); ?></div>
		</form>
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
					__( 'Look through the list of corrections. If one is wrong for your site, click «Ignore»; it is left alone from then on, everywhere.', 'seofa' ),
					__( 'Try one post first with its own «Fix» button and look at it on the site. Then click «Fix all».', 'seofa' ),
					__( 'Keep the page open until it is done. If you use a cache plugin, clear the cache at the end.', 'seofa' ),
				),
			),
			array(
				'dashicons-backup',
				__( 'Undo a correction', 'seofa' ),
				array(
					__( 'Before each correction the old text is stored. Open «Backups and restore» and click «Restore» for a whole run, or for one post.', 'seofa' ),
					__( 'A post that you edited after the correction is not overwritten; you can restore it on its own if you want the old text back.', 'seofa' ),
					__( 'After several runs, restore the newest one first.', 'seofa' ),
					__( 'Backups are kept until you delete them. They hold only the title, text, short description, SEO title and meta description, so keep the normal backup of your site too.', 'seofa' ),
				),
			),
			array(
				'dashicons-edit',
				__( 'Fix one post while you write', 'seofa' ),
				array(
					__( 'Block editor: the «Persian writing (SEOfa)» section in the sidebar of the post.', 'seofa' ),
					__( 'Classic editor and WooCommerce products: the «Persian writing (SEOfa)» box in the side column.', 'seofa' ),
					__( 'Elementor: the button in the bottom corner of the editor.', 'seofa' ),
					__( 'Save the post afterwards. These corrections are undone with the editor\'s own Undo or the post\'s revisions, not from «Backups and restore».', 'seofa' ),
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

	/** Author and updates. */
	private function render_sidebar() {
		$links = array(
			array( 'https://hparviz.ir', 'dashicons-admin-site-alt3', 'hparviz.ir', 'site' ),
			array( 'https://t.me/hparvizir', 'dashicons-megaphone', __( 'Telegram channel', 'seofa' ), 'telegram' ),
			array( 'https://www.linkedin.com/in/hparviz/', 'dashicons-linkedin', 'LinkedIn', 'linkedin' ),
			array( 'https://github.com/hparviz/SEOFa', 'dashicons-editor-code', 'GitHub', 'github' ),
		);
		?>
		<aside class="seofa-side">
			<div class="seofa-card">
				<?php $this->render_updates(); ?>
			</div>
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

	/** Installed version, latest version, and a button to look for a new one. */
	private function render_updates() {
		$github = class_exists( __NAMESPACE__ . '\Updater' );
		$rel    = $github ? Updater::known() : array();
		$latest = $rel['version'] ?? '';
		$newer  = $latest && version_compare( $latest, SEOFA_VERSION, '>' );
		$asked  = isset( $_GET['seofa_update'] ) ? sanitize_key( wp_unslash( $_GET['seofa_update'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		?>
		<h3><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Updates', 'seofa' ); ?></h3>
		<p><?php esc_html_e( 'Installed version:', 'seofa' ); ?> <code dir="ltr"><?php echo esc_html( SEOFA_VERSION ); ?></code></p>
		<?php if ( ! $github ) : ?>
			<p class="seofa-muted"><?php esc_html_e( 'Updates come from WordPress.org and appear on the Plugins page.', 'seofa' ); ?></p>
			<?php
			return;
		endif;
		if ( 'failed' === $asked ) :
			?>
			<p class="seofa-bad"><?php esc_html_e( 'GitHub did not answer. The connection from your server may be slow or blocked; try again in a few minutes.', 'seofa' ); ?></p>
		<?php endif; ?>
		<?php if ( $latest ) : ?>
			<p><?php esc_html_e( 'Latest version:', 'seofa' ); ?> <code dir="ltr"><?php echo esc_html( $latest ); ?></code>
				<?php if ( ! $newer ) : ?>
					<span class="seofa-pill"><?php esc_html_e( 'You are up to date', 'seofa' ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( ! empty( $rel['checked'] ) ) : ?>
				<p class="seofa-muted">
					<?php
					/* translators: %s: time since the last check, e.g. "5 mins". */
					printf( esc_html__( 'Last checked %s ago.', 'seofa' ), esc_html( human_time_diff( (int) $rel['checked'] ) ) );
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php
		if ( $newer && current_user_can( 'update_plugins' ) ) :
			$file = plugin_basename( SEOFA_FILE );
			?>
			<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $file ) ), 'upgrade-plugin_' . $file ) ); ?>"><?php esc_html_e( 'Update now', 'seofa' ); ?></a></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="seofa_check_updates">
			<?php wp_nonce_field( 'seofa_check_updates' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Check for a new version', 'seofa' ); ?></button>
			<a class="button button-link" href="https://github.com/hparviz/SEOFa/releases" target="_blank" rel="noopener"><?php esc_html_e( 'Changes', 'seofa' ); ?></a>
		</form>
		<?php
	}
}
