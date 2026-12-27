<?php
/**
 * What visitors search for on the site, and which searches find nothing.
 *
 * The table {prefix}seofa_searches has one row per day and search text, with the number of searches. Nothing about
 * the visitor is stored: no IP address, account, browser or time. Searches that may hold personal data (an email
 * address, a phone or order number) are not stored at all.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table; WordPress has no API for it, and its rows are always read fresh.

/**
 * Records searches and reads the report.
 */
final class Search_Report {

	const DB_VERSION = '1';
	const DB_OPTION  = 'seofa_searches_db_version';

	/** Days a search is kept. */
	const KEEP_DAYS = 90;

	/** Different searches stored per day; more than this is spam. */
	const MAX_PER_DAY = 1000;

	/** Longest search text that is stored. */
	const MAX_LENGTH = 60;

	/** Rows of each list of the report. */
	const ROWS = 50;

	/** Hooks. */
	public function register() {
		add_action( 'admin_init', array( __CLASS__, 'install' ) );
		add_action( 'admin_init', array( $this, 'privacy_text' ) );
		add_action( 'admin_post_seofa_clear_searches', array( $this, 'handle_clear' ) );
		if ( Settings::is_on( 'report' ) ) {
			add_action( 'wp', array( $this, 'record_request' ) );
		}
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'seofa_searches';
	}

	/** Create the table. Only in the dashboard: a visitor's request never changes the database structure. */
	public static function install() {
		global $wpdb;
		if ( self::is_installed() || ! Settings::is_on( 'report' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  term_key varchar(100) NOT NULL,
  term varchar(100) NOT NULL,
  searches int(10) unsigned NOT NULL DEFAULT 0,
  converted int(10) unsigned NOT NULL DEFAULT 0,
  results int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY day_term (day,term_key)
) " . $wpdb->get_charset_collate() . ';'
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( self::DB_OPTION, self::DB_VERSION );
		}
	}

	/**
	 * Whether the table is there.
	 *
	 * @return bool
	 */
	private static function is_installed() {
		return get_option( self::DB_OPTION ) === self::DB_VERSION;
	}

	/** Record the search of this page view, if it is one of a visitor. */
	public function record_request() {
		global $wp_query;
		if ( is_admin() || ! $wp_query instanceof \WP_Query || ! $wp_query->is_search() || $wp_query->is_feed() || $wp_query->get( 'paged' ) > 1 ) {
			return;
		}
		// The team's own searches would hide what visitors look for.
		if ( current_user_can( 'edit_posts' ) || self::is_robot() ) {
			return;
		}
		$text = $wp_query->get( 's' );
		if ( is_string( $text ) ) {
			self::record( $text, (int) $wp_query->found_posts, Search::was_converted() );
		}
	}

	/**
	 * Whether the request comes from a crawler, or from a browser that loads the page in advance.
	 *
	 * @return bool
	 */
	private static function is_robot() {
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$purpose = isset( $_SERVER['HTTP_SEC_PURPOSE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_PURPOSE'] ) ) : '';
		return '' === $agent || false !== stripos( $purpose, 'prefetch' ) || 1 === preg_match( '/bot|crawl|spider|slurp|preview|curl|wget|python|headless|monitor/i', $agent );
	}

	/**
	 * The search text as it is stored.
	 *
	 * @param string $text Search text.
	 * @return string Empty when it must not be stored.
	 */
	public static function clean( $text ) {
		$text   = sanitize_text_field( Normalizer::normalize( wp_check_invalid_utf8( $text ) ) );
		$text   = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		$length = mb_strlen( $text, 'UTF-8' );
		if ( $length < 2 || $length > self::MAX_LENGTH || ! preg_match( '/\p{L}/u', $text ) ) {
			return ''; // Also numbers alone: a phone, national ID or order number.
		}
		// An email or web address, or a number of 7 digits or more, also with spaces or dashes in it.
		if ( preg_match( '~@|://|www\.|\p{Nd}(?:[\s.()+-]*\p{Nd}){6}~u', $text ) ) {
			return '';
		}
		return $text;
	}

	/**
	 * Count one search.
	 *
	 * @param string $text      Search text.
	 * @param int    $results   Number of results.
	 * @param bool   $converted Found only after changing the keyboard layout.
	 * @return bool Whether it was stored.
	 */
	public static function record( $text, $results, $converted = false ) {
		global $wpdb;
		$term = self::clean( $text );
		/**
		 * The search text that is stored in the report. Return an empty string to leave a search out.
		 *
		 * @param string $term    Search text.
		 * @param int    $results Number of results.
		 */
		$term = (string) apply_filters( 'seofa_report_search', $term, $results );
		if ( '' === $term || ! self::is_installed() ) {
			return false;
		}
		$day = wp_date( 'Y-m-d' );
		$row = array( $day, mb_substr( Search::key( $term ), 0, 100, 'UTF-8' ) );
		if ( self::add_one( $row, $results, $converted ) ) {
			return true;
		}
		$today = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s', self::table(), $day ) );
		if ( $today >= self::MAX_PER_DAY ) {
			return false;
		}
		if ( ! $today ) {
			self::delete_old();
		}
		$quiet = $wpdb->suppress_errors();
		$ok    = $wpdb->insert(
			self::table(),
			array(
				'day'       => $day,
				'term_key'  => $row[1],
				'term'      => mb_substr( $term, 0, 100, 'UTF-8' ),
				'searches'  => 1,
				'converted' => $converted ? 1 : 0,
				'results'   => max( 0, $results ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d' )
		);
		$wpdb->suppress_errors( $quiet );
		// Another visitor searched for the same at this moment.
		return $ok || self::add_one( $row, $results, $converted );
	}

	/**
	 * Add one to a search that is already there today.
	 *
	 * @param string[] $row       Day and search key.
	 * @param int      $results   Number of results.
	 * @param bool     $converted Found only after changing the keyboard layout.
	 * @return bool
	 */
	private static function add_one( $row, $results, $converted ) {
		global $wpdb;
		return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET searches = searches + 1, converted = converted + %d, results = %d WHERE day = %s AND term_key = %s', self::table(), $converted ? 1 : 0, max( 0, $results ), $row[0], $row[1] ) );
	}

	/** Delete searches older than KEEP_DAYS. */
	public static function delete_old() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), self::first_day( self::KEEP_DAYS ) ) );
	}

	/** Delete all searches. */
	public static function clear() {
		global $wpdb;
		if ( self::is_installed() ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		}
	}

	/**
	 * First day of a period that ends today.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function first_day( $days ) {
		return wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * The report.
	 *
	 * @param int $days Days.
	 * @return array total, different, missing (searches without results), converted, top and none (lists of rows).
	 */
	public static function read( $days ) {
		global $wpdb;
		$report = array(
			'total'     => 0,
			'different' => 0,
			'missing'   => 0,
			'converted' => 0,
			'top'       => array(),
			'none'      => array(),
		);
		if ( ! self::is_installed() ) {
			return $report;
		}
		self::delete_old();
		$table = self::table();
		$from  = self::first_day( $days );
		$sums  = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(searches) AS total, COUNT(DISTINCT term_key) AS different, SUM(CASE WHEN results = 0 THEN searches ELSE 0 END) AS missing, SUM(converted) AS converted FROM %i WHERE day >= %s', $table, $from ), ARRAY_A );
		foreach ( (array) $sums as $key => $value ) {
			$report[ $key ] = (int) $value;
		}
		// The number of results is that of the latest day: the newest row of a search has the highest ID.
		$report['top']  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT t.term, t.results, t.day, g.searches, g.converted FROM (SELECT MAX(id) AS last_id, SUM(searches) AS searches, SUM(converted) AS converted FROM %i WHERE day >= %s GROUP BY term_key) g INNER JOIN %i t ON t.id = g.last_id ORDER BY g.searches DESC, t.id DESC LIMIT %d', $table, $from, $table, self::ROWS ), ARRAY_A );
		$report['none'] = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT t.term, t.results, t.day, g.searches, g.converted FROM (SELECT MAX(id) AS last_id, SUM(searches) AS searches, SUM(converted) AS converted FROM %i WHERE day >= %s GROUP BY term_key) g INNER JOIN %i t ON t.id = g.last_id WHERE t.results = 0 ORDER BY g.searches DESC, t.id DESC LIMIT %d', $table, $from, $table, self::ROWS ), ARRAY_A );
		return $report;
	}

	/** The «Delete the report» button. */
	public function handle_clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seofa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'seofa_clear_searches' );
		self::clear();
		wp_safe_redirect( add_query_arg( 'cleared', '1', Admin::url( 'searches' ) ) );
		exit;
	}

	/** Suggested text for the site's privacy policy. */
	public function privacy_text() {
		if ( Settings::is_on( 'report' ) && function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'SEOfa', 'seofa' ), '<p>' . esc_html__( 'When you search on this site, we count the search text to see what visitors look for. It is stored for 90 days without your IP address, account or any other information about you.', 'seofa' ) . '</p>' );
		}
	}
}
