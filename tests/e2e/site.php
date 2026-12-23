<?php
/**
 * Settings, corrections from the site check, backups and restore.
 *
 * @package SEOfa
 */

use SEOfa\Backups;
use SEOfa\Settings;
use SEOfa\Site_Content;

$seofa_user = get_current_user_id();
wp_set_current_user( 1 );

$z   = "\u{200C}";
$old = "<!-- wp:html -->\n<iframe src=\"https://x.test/\"></iframe><p style=\"color:red\" onclick=\"a()\">كتاب ها \\ C:\\dir 😀 &amp; </p>\n<!-- /wp:html -->";
$new = str_replace( 'كتاب ها', "کتاب{$z}ها", $old );
kses_remove_filters();
$id = wp_insert_post(
	wp_slash(
		array(
			'post_title'   => 'ایزار می شود',
			'post_content' => $old,
			'post_status'  => 'publish',
			'post_name'    => 'izar-test',
		)
	)
);
global $wpdb;
$wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-01-02 03:04:05', 'post_modified_gmt' => '2020-01-02 03:04:05' ), array( 'ID' => $id ) );
clean_post_cache( $id );
kses_init_filters(); // As on a site where administrators may not post raw HTML.

$raw  = static function ( $column ) use ( $id, $wpdb ) {
	return $wpdb->get_var( $wpdb->prepare( 'SELECT %i FROM %i WHERE ID = %d', $column, $wpdb->posts, $id ) );
};
$edit = static function ( $text, $find, $replace ) {
	$at = strpos( $text, $find );
	return array( array( $at, $at + strlen( $find ), $replace ) );
};
$check( 'site: the content is stored exactly', $old, $raw( 'post_content' ) );
$check( 'site: the post is in the list', true, in_array( $id, Site_Content::ids(), true ) );
$item = Site_Content::item( $id );
$check( 'site: title and content are read', array( 'post_title', 'post_content' ), wp_list_pluck( $item['fields'], 'key' ) );

$field = static function ( $key, $text, $edits ) {
	return array(
		'key'   => $key,
		'md5'   => md5( $text ),
		'edits' => $edits,
	);
};
$run   = Backups::new_run();
$check( 'site: other text is refused', 'unsafe', Site_Content::fix( $id, array( $field( 'post_content', $old, $edit( $old, 'كتاب', 'دفتر' ) ) ), $run, 1 ) );
$check( 'site: a changed tag is refused', 'unsafe', Site_Content::fix( $id, array( $field( 'post_content', $old, $edit( $old, 'src="https://x.test/"', 'src=«https://x.test/»' ) ) ), $run, 1 ) );
$check( 'site: edits out of range are refused', 'unsafe', Site_Content::fix( $id, array( $field( 'post_content', $old, array( array( 5, 999999, '' ) ) ) ), $run, 1 ) );
$check( 'site: an old text is refused', 'changed', Site_Content::fix( $id, array( $field( 'post_content', 'x', array() ) ), $run, 1 ) );
$check( 'site: an unknown field is refused', 'changed', Site_Content::fix( $id, array( $field( 'post_name', 'izar-test', array() ) ), $run, 1 ) );
$check( 'site: refused corrections make no backup', 0, count( Backups::rows( $run ) ) );

$title = 'ایزار می شود';
$got   = Site_Content::fix(
	$id,
	array(
		$field( 'post_title', $title, $edit( $title, 'می شود', "می{$z}شود" ) ),
		$field( 'post_content', $old, $edit( $old, 'كتاب ها', "کتاب{$z}ها" ) ),
	),
	$run,
	3
);
$check( 'site: corrected', 'done', $got );
$check( 'site: only the correction changed', $new, $raw( 'post_content' ) );
$check( 'site: title corrected', "ایزار می{$z}شود", $raw( 'post_title' ) );
$check( 'site: slug kept', 'izar-test', $raw( 'post_name' ) );
$check( 'site: date of the last change kept', '2020-01-02 03:04:05', $raw( 'post_modified' ) );
$rows = Backups::rows( $run );
$check( 'site: one backup', 1, count( $rows ) );
$runs = Backups::runs();
$check( 'site: the run is listed', array( $run, 1, 3 ), array( $runs[0]['run'], (int) $runs[0]['items'], (int) $runs[0]['changes'] ) );

$check( 'site: restored', 'done', Backups::restore( (int) $rows[0]['id'] ) );
$check( 'site: the old content is back', $old, $raw( 'post_content' ) );
$check( 'site: the old title is back', $title, $raw( 'post_title' ) );
$check( 'site: restoring twice does nothing', 'already', Backups::restore( (int) $rows[0]['id'] ) );

// Edited after the correction.
$run2 = Backups::new_run();
Site_Content::fix( $id, array( $field( 'post_content', $old, $edit( $old, 'كتاب ها', "کتاب{$z}ها" ) ) ), $run2, 2 );
wp_update_post(
	array(
		'ID'           => $id,
		'post_content' => 'متن تازه',
	)
);
$row2 = (int) Backups::rows( $run2 )[0]['id'];
$check( 'site: a later edit is not overwritten', 'changed', Backups::restore( $row2 ) );
$check( 'site: the later edit stays', 'متن تازه', $raw( 'post_content' ) );
$check( 'site: unless the user wants it', 'done', Backups::restore( $row2, true ) );
$check( 'site: the old content is back again', $old, $raw( 'post_content' ) );
$last = Backups::runs()[0]['run'];
$check( 'site: the later edit has its own backup', 'done', Backups::restore( (int) Backups::rows( $last )[0]['id'] ) );
$check( 'site: and comes back from it', 'متن تازه', $raw( 'post_content' ) );
Backups::delete( $run2 );
$check( 'site: a deleted backup is gone', 'gone', Backups::restore( $row2 ) );

// Permissions.
wp_set_current_user( 0 );
$check( 'site: visitors cannot correct', 'denied', Site_Content::fix( $id, array(), $run, 0 ) );
wp_set_current_user( 1 );

// Settings.
$clean = Settings::sanitize(
	array(
		'search' => '1',
		'rules'  => array( 'mi' => '1' ),
		'types'  => array( 'post', array( 'x' ) ),
		'ignore' => "بلوتوث ها\r\n\r\n<b>تیم ها</b>\nبلوتوث ها",
	)
);
$check( 'settings: parts', array( 1, 0 ), array( $clean['search'], $clean['writing'] ) );
$check( 'settings: rules', array( 1, 0 ), array( $clean['rules']['mi'], $clean['rules']['plural'] ) );
$check( 'settings: types', array( 'post' ), $clean['types'] );
$check( 'settings: phrases', array( 'بلوتوث ها', 'تیم ها' ), $clean['ignore'] );
$check( 'settings: saving twice changes nothing', $clean, Settings::sanitize( $clean ) );
$check( 'settings: ignore a phrase', array( "کتاب{$z}ها ها" ), Settings::set_ignored( "کتاب{$z}ها ها", true ) );
$check( 'settings: other settings stay', true, Settings::is_on( 'search' ) );
$check( 'settings: and stop ignoring it', array(), Settings::set_ignored( "کتاب{$z}ها ها", false ) );

delete_option( Settings::OPTION );
wp_delete_post( $id, true );
Backups::delete( $run );
Backups::delete( $last );
wp_set_current_user( $seofa_user );
