<?php
/**
 * Updates from GitHub releases (GitHub edition only).
 *
 * Each GitHub release whose tag (e.g. v0.5.0) is newer than the installed version is offered
 * as a normal WordPress update, with the release's seofa.zip as the package. The WordPress.org
 * edition is built without this file: WordPress.org updates it.
 *
 * Turn it off with: add_filter( 'seofa_github_updates', '__return_false' );
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Offers GitHub releases as WordPress updates.
 */
class Updater {

	const REPO      = 'hparviz/SEOFa';
	const SLUG      = 'seofa';
	const ASSET     = 'seofa.zip';
	const TRANSIENT = 'seofa_gh_release';

	/** Seconds to wait for a connection to GitHub (WordPress waits 10, too short for slow routes). */
	const CONNECT_TIMEOUT = 30;

	/** Hooks. */
	public static function init() {
		if ( ! apply_filters( 'seofa_github_updates', true ) ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 2 );
		add_action( 'admin_post_seofa_check_updates', array( __CLASS__, 'check_updates' ) );
		add_action( 'seofa_sidebar', array( __CLASS__, 'render' ) );
		add_action( 'http_api_curl', array( __CLASS__, 'curl_options' ), 10, 3 );
	}

	/**
	 * Is the address one of this plugin's GitHub addresses (release check or update package)?
	 *
	 * @param mixed $url Address.
	 * @return bool
	 */
	public static function is_own_url( $url ) {
		if ( ! is_string( $url ) ) {
			return false;
		}
		$url  = strtolower( $url );
		$repo = strtolower( self::REPO );
		return 0 === strpos( $url, 'https://api.github.com/repos/' . $repo . '/' ) || 0 === strpos( $url, 'https://github.com/' . $repo . '/' );
	}

	/**
	 * Give connections to this plugin's GitHub addresses more time. Servers with a slow route
	 * to GitHub otherwise stop with "cURL error 28: Connection timed out".
	 *
	 * @param resource|\CurlHandle $handle cURL handle.
	 * @param array                $args   Request arguments.
	 * @param string               $url    Address.
	 */
	public static function curl_options( $handle, $args, $url ) {
		if ( self::is_own_url( $url ) && defined( 'CURLOPT_CONNECTTIMEOUT' ) ) {
			curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- only way to change the connect timeout of a WordPress request.
		}
	}

	/**
	 * Download this plugin's update package, trying a second time when the first try fails.
	 *
	 * @param mixed  $reply   false to let WordPress download, or the result.
	 * @param string $package Package address.
	 * @return mixed File path, WP_Error, or $reply unchanged.
	 */
	public static function download( $reply, $package ) {
		if ( false !== $reply || ! self::is_own_url( $package ) || ! function_exists( 'download_url' ) ) {
			return $reply;
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			$file = download_url( $package, 300 );
		}
		if ( is_wp_error( $file ) ) {
			return new \WP_Error(
				'seofa_download_failed',
				__( 'The update could not be downloaded from GitHub: the connection from your server to GitHub is slow or blocked. Please try again in a few minutes.', 'seofa' ) . ' (' . $file->get_error_message() . ')'
			);
		}
		return $file;
	}

	/**
	 * The plugin's basename, e.g. seofa/seofa.php.
	 *
	 * @return string
	 */
	private static function basename() {
		return plugin_basename( SEOFA_FILE );
	}

	/**
	 * Latest release (cached for 6 hours, 1 hour after a failure).
	 *
	 * @return array Empty on failure.
	 */
	private static function release() {
		$cached = get_transient( self::TRANSIENT );
		// "Check again" on Dashboard > Updates skips the cache.
		$force = is_admin() && isset( $_GET['force-check'] ) && ! did_action( 'seofa_release_fetched' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag, no action is taken on it.
		if ( is_array( $cached ) && ! $force ) {
			return $cached;
		}
		$url  = 'https://api.github.com/repos/' . self::REPO . '/releases/latest';
		$args = array(
			'timeout' => 20,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'SEOfa-Updater',
			),
		);
		$res  = wp_remote_get( $url, $args );
		if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) >= 500 ) {
			$res = wp_remote_get( $url, $args );
		}
		$data = array();
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $json ) && ! empty( $json['tag_name'] ) ) {
				$package = '';
				foreach ( (array) ( $json['assets'] ?? array() ) as $asset ) {
					if ( isset( $asset['name'], $asset['browser_download_url'] ) && self::ASSET === strtolower( $asset['name'] ) ) {
						$package = (string) $asset['browser_download_url'];
					}
				}
				$data = array(
					'version' => ltrim( (string) $json['tag_name'], 'vV' ),
					'package' => $package,
					'url'     => (string) ( $json['html_url'] ?? '' ),
					'body'    => (string) ( $json['body'] ?? '' ),
					'date'    => (string) ( $json['published_at'] ?? '' ),
					'checked' => time(),
				);
			}
		}
		set_transient( self::TRANSIENT, $data, $data ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		do_action( 'seofa_release_fetched', $data );
		return $data;
	}

	/**
	 * Ask GitHub now, and let WordPress offer the update at once.
	 *
	 * @return array Release, empty on failure.
	 */
	public static function refresh() {
		delete_transient( self::TRANSIENT );
		$rel = self::release();
		if ( $rel ) {
			wp_clean_plugins_cache( true );
			wp_update_plugins();
		}
		return $rel;
	}

	/**
	 * The last known release, without asking GitHub.
	 *
	 * @return array Empty when unknown.
	 */
	public static function known() {
		$rel = get_transient( self::TRANSIENT );
		return is_array( $rel ) ? $rel : array();
	}

	/**
	 * Add the newest release to WordPress's update list.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		$rel = self::release();
		if ( ! $rel || '' === $rel['package'] ) {
			return $transient;
		}
		$item = (object) array(
			'id'          => self::basename(),
			'slug'        => self::SLUG,
			'plugin'      => self::basename(),
			'new_version' => $rel['version'],
			'url'         => $rel['url'],
			'package'     => $rel['package'],
		);
		if ( version_compare( $rel['version'], SEOFA_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
		} else {
			$transient->no_update[ self::basename() ] = $item;
		}
		return $transient;
	}

	/**
	 * The "View details" window.
	 *
	 * @param mixed  $result Result.
	 * @param string $action Action.
	 * @param object $args   Arguments.
	 * @return mixed
	 */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$rel = self::release();
		if ( ! $rel ) {
			return $result;
		}
		return (object) array(
			'name'          => 'SEOfa',
			'slug'          => self::SLUG,
			'version'       => $rel['version'],
			'author'        => esc_html__( 'Hamid Parviz', 'seofa' ),
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.8',
			'requires_php'  => '7.4',
			'last_updated'  => $rel['date'],
			'download_link' => $rel['package'],
			'sections'      => array(
				'description' => esc_html__( 'Teaches Rank Math and Yoast SEO to understand Persian: Arabic/Persian letters, ZWNJ, plurals and ezafe in focus keyphrases, Persian-friendly slugs, a site search that finds Persian words in every spelling, and a Persian writing checker.', 'seofa' ),
				'changelog'   => wpautop( esc_html( $rel['body'] ) ),
			),
		);
	}

	/**
	 * Make sure the update lands in the seofa/ folder.
	 *
	 * @param string       $source        Extracted folder.
	 * @param string       $remote_source Parent folder.
	 * @param \WP_Upgrader $upgrader      Upgrader.
	 * @param array        $hook_extra    Extra.
	 * @return string|\WP_Error
	 */
	public static function fix_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( empty( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( trailingslashit( $source ) === $target ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $target, true ) ) {
			return $target;
		}
		return new \WP_Error( 'seofa_rename', __( 'Could not rename the update folder.', 'seofa' ) );
	}

	/** Ask GitHub for a new version now. */
	public static function check_updates() {
		check_admin_referer( 'seofa_check_updates' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to update plugins.', 'seofa' ), 403 );
		}
		$rel = self::refresh();
		wp_safe_redirect( add_query_arg( 'seofa_update', $rel ? 'ok' : 'failed', Admin::url( 'settings' ) ) );
		exit;
	}

	/** Installed version, latest version, and a button to look for a new one. */
	public static function render() {
		$rel    = self::known();
		$latest = $rel['version'] ?? '';
		$newer  = $latest && version_compare( $latest, SEOFA_VERSION, '>' );
		$asked  = isset( $_GET['seofa_update'] ) ? sanitize_key( wp_unslash( $_GET['seofa_update'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		?>
		<div class="seofa-card">
		<h3><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Updates', 'seofa' ); ?></h3>
		<p><?php esc_html_e( 'Installed version:', 'seofa' ); ?> <code dir="ltr"><?php echo esc_html( SEOFA_VERSION ); ?></code></p>
		<?php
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
		</div>
		<?php
	}
}
