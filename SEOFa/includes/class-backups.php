<?php
/**
 * Backups of the texts that the site check changes, and putting them back.
 *
 * Every correction from the site check stores the old text first, in the table {prefix}seofa_backups:
 * one row per post and run, with the old texts and a fingerprint of the new ones. A post that someone
 * edited after the correction is not overwritten unless the user asks for it.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table; WordPress has no API for it, and its rows are always read fresh.

/**
 * The table of backups.
 */
final class Backups {

	const DB_VERSION = '1';
	const DB_OPTION  = 'seofa_db_version';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'seofa_backups';
	}

	/**
	 * Create the table when it is not there yet (first run on this site, or the option was lost).
	 */
	public static function install() {
		global $wpdb;
		if ( get_option( self::DB_OPTION ) === self::DB_VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  run varchar(20) NOT NULL,
  post_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created datetime NOT NULL,
  changes int(10) unsigned NOT NULL DEFAULT 0,
  restored tinyint(1) unsigned NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  PRIMARY KEY  (id),
  KEY run (run),
  KEY post_id (post_id)
) " . $wpdb->get_charset_collate() . ';'
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( self::DB_OPTION, self::DB_VERSION, false );
		}
	}

	/**
	 * Name for a new run.
	 *
	 * @return string
	 */
	public static function new_run() {
		return gmdate( 'YmdHis' ) . strtolower( wp_generate_password( 5, false ) );
	}

	/**
	 * Store the old texts of a post.
	 *
	 * @param string $run     Run.
	 * @param int    $post_id Post ID.
	 * @param array  $old     Store key => old text.
	 * @param array  $now     Store key => new text.
	 * @param int    $changes Number of corrections.
	 * @return int Row ID, 0 on failure.
	 */
	public static function add( $run, $post_id, $old, $now, $changes ) {
		global $wpdb;
		self::install();
		$data = self::encode( $old, $now );
		if ( ! $data ) {
			return 0;
		}
		$ok = $wpdb->insert(
			self::table(),
			array(
				'run'     => $run,
				'post_id' => $post_id,
				'user_id' => get_current_user_id(),
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'changes' => max( 0, (int) $changes ),
				'data'    => $data,
			),
			array( '%s', '%d', '%d', '%s', '%d', '%s' )
		);
		$id = $ok ? (int) $wpdb->insert_id : 0;
		// Read it back: a backup that cannot be read is no backup.
		$row = $id ? self::row( $id ) : null;
		return $row && $row['old'] === $old ? $id : 0;
	}

	/**
	 * Remember the fingerprints of the texts as they are after the correction.
	 *
	 * @param int   $id  Row ID.
	 * @param array $old Old texts.
	 * @param array $now Texts after the correction.
	 */
	public static function set_result( $id, $old, $now ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'data' => self::encode( $old, $now ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * JSON of a backup.
	 *
	 * @param array $old Old texts.
	 * @param array $now New texts.
	 * @return string|false
	 */
	private static function encode( $old, $now ) {
		return wp_json_encode(
			array(
				'old' => $old,
				'new' => array_map( 'md5', $now ),
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * One backup.
	 *
	 * @param int $id Row ID.
	 * @return array|null With the keys id, run, post_id, changes, restored, old, new.
	 */
	public static function row( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$data = json_decode( $row['data'], true );
		if ( ! isset( $data['old'], $data['new'] ) ) {
			return null;
		}
		return array(
			'id'       => (int) $row['id'],
			'run'      => $row['run'],
			'post_id'  => (int) $row['post_id'],
			'changes'  => (int) $row['changes'],
			'restored' => (bool) $row['restored'],
			'old'      => $data['old'],
			'new'      => $data['new'],
		);
	}

	/**
	 * Runs, newest first.
	 *
	 * @return array
	 */
	public static function runs() {
		global $wpdb;
		self::install();
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT run, MIN(created) AS created, MAX(user_id) AS user_id, COUNT(*) AS items, SUM(changes) AS changes, SUM(restored) AS restored, SUM(LENGTH(data)) AS bytes FROM %i GROUP BY run ORDER BY MAX(id) DESC LIMIT 200', self::table() ), ARRAY_A );
	}

	/**
	 * Backups of a run, newest first, without the texts.
	 *
	 * @param string $run Run.
	 * @return array
	 */
	public static function rows( $run ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id, changes, restored FROM %i WHERE run = %s ORDER BY id DESC', self::table(), $run ), ARRAY_A );
	}

	/**
	 * Put the old texts of a backup back.
	 *
	 * @param int  $id    Row ID.
	 * @param bool $force Also when the post was edited after the correction. Its present text is backed up first.
	 * @return string done | already | gone | denied | locked | changed | failed
	 */
	public static function restore( $id, $force = false ) {
		global $wpdb;
		$row = self::row( $id );
		if ( ! $row ) {
			return 'gone';
		}
		if ( $row['restored'] ) {
			return 'already';
		}
		$post = get_post( $row['post_id'] );
		if ( ! $post ) {
			return 'gone';
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return 'denied';
		}
		if ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post->ID ) ) {
			return 'locked';
		}
		$stores  = Site_Content::stores( $post );
		$changed = false;
		foreach ( $row['new'] as $key => $md5 ) {
			$changed = $changed || md5( $stores[ $key ] ?? '' ) !== $md5;
		}
		if ( $changed && ! $force ) {
			return 'changed';
		}
		if ( $changed ) {
			// Keys that are gone now (the SEO title was deleted) are backed up as empty.
			$ok = self::add( self::new_run(), $post->ID, array_merge( array_fill_keys( array_keys( $row['old'] ), '' ), array_intersect_key( $stores, $row['old'] ) ), $row['old'], 0 ) && Site_Content::write( $post, $row['old'] );
		} else {
			$ok = Site_Content::write( $post, $row['old'] );
		}
		if ( ! $ok ) {
			return 'failed';
		}
		$wpdb->update( self::table(), array( 'restored' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
		return 'done';
	}

	/**
	 * Delete the backups of a run.
	 *
	 * @param string $run Run.
	 */
	public static function delete( $run ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'run' => $run ), array( '%s' ) );
	}
}
