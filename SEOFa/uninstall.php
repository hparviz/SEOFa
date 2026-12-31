<?php
/**
 * Remove the plugin's data when it is deleted, if the user asked for that in the settings.
 *
 * By default everything stays: people delete a plugin to install it again from a zip, and the backups
 * are the only way back from a correction.
 *
 * @package SEOfa
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$seofa_uninstall_site = static function () {
	global $wpdb;
	delete_transient( 'seofa_gh_release' ); // github-edition.
	delete_option( 'seofa_search_regexp' ); // Only remembers what the database can do.
	$settings = get_option( 'seofa_settings' );
	if ( ! is_array( $settings ) || empty( $settings['uninstall'] ) ) {
		return;
	}
	delete_option( 'seofa_settings' );
	delete_option( 'seofa_db_version' );
	delete_option( 'seofa_merged_terms' );
	delete_option( 'seofa_searches_db_version' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'seofa_backups' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removes the plugin's own table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'seofa_searches' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removes the plugin's own table.
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $seofa_site_id ) {
		switch_to_blog( $seofa_site_id );
		$seofa_uninstall_site();
		restore_current_blog();
	}
} else {
	$seofa_uninstall_site();
}
