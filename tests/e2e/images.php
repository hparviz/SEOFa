<?php
/**
 * Images: correcting alternative text, caption and description, restore, and images without an alternative text.
 *
 * @package SEOfa
 */

use SEOfa\Backups;
use SEOfa\Settings;
use SEOfa\Site_Content;

global $wpdb;
$seofa_user = get_current_user_id();
wp_set_current_user( 1 );

$z       = "\u{200C}";
$page    = wp_insert_post(
	array(
		'post_title'  => 'صفحه',
		'post_status' => 'publish',
	)
);
$picture = static function ( $data, $parent_id = 0, $mime = 'image/png' ) {
	return wp_insert_attachment(
		array_merge(
			array(
				'post_title'     => 'كتاب ها',
				'post_mime_type' => $mime,
				'post_status'    => 'inherit',
			),
			$data
		),
		'2026/01/a.png',
		$parent_id
	);
};
$with    = $picture( array( 'post_excerpt' => 'زیرنویس می شود' ) );
update_post_meta( $with, '_wp_attachment_image_alt', 'عکس كتاب ها' );
$bare   = $picture( array() );
$inside = $picture( array(), $page );
$pdf    = $picture( array( 'post_excerpt' => 'فایل می شود' ), 0, 'application/pdf' );
$wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-01-02 03:04:05' ), array( 'ID' => $with ) );
clean_post_cache( $with );

$ids = Site_Content::ids();
$check( 'images: only images with a text are checked', array( true, false, false, false ), array( in_array( $with, $ids, true ), in_array( $bare, $ids, true ), in_array( $inside, $ids, true ), in_array( $pdf, $ids, true ) ) );
$check( 'images: a file is not an image', null, Site_Content::item( $pdf ) );
$item = Site_Content::item( $with );
$check( 'images: caption and alternative text are read, not the title', array( 'post_excerpt', 'meta:_wp_attachment_image_alt' ), wp_list_pluck( $item['fields'], 'key' ) );

$seofa_edit = static function ( $key, $text, $find, $replace ) {
	$at = strpos( $text, $find );
	return array(
		'key'   => $key,
		'md5'   => md5( $text ),
		'edits' => array( array( $at, $at + strlen( $find ), $replace ) ),
	);
};
$run   = Backups::new_run();
$check( 'images: corrected', 'done', Site_Content::fix( $with, array( $seofa_edit( 'post_excerpt', 'زیرنویس می شود', 'می شود', "می{$z}شود" ), $seofa_edit( 'meta:_wp_attachment_image_alt', 'عکس كتاب ها', 'كتاب ها', "کتاب{$z}ها" ) ), $run, 2 ) );
clean_post_cache( $with );
$post = get_post( $with );
$check( 'images: caption and alternative text are corrected, title and date stay', array( "زیرنویس می{$z}شود", "عکس کتاب{$z}ها", 'كتاب ها', '2020-01-02 03:04:05' ), array( $post->post_excerpt, get_post_meta( $with, '_wp_attachment_image_alt', true ), $post->post_title, $post->post_modified ) );
$check( 'images: the file stays', '2026/01/a.png', get_post_meta( $with, '_wp_attached_file', true ) );
$check( 'images: restored', array( 'done', 'زیرنویس می شود', 'عکس كتاب ها' ), array( Backups::restore( (int) Backups::rows( $run )[0]['id'] ), get_post( $with )->post_excerpt, get_post_meta( $with, '_wp_attachment_image_alt', true ) ) );
Backups::delete( $run );

$list = Site_Content::images_without_alt( 30 );
$mine = array_values( array_intersect( wp_list_pluck( $list['items'], 'id' ), array( $with, $bare, $inside, $pdf ) ) );
$check( 'images: without alternative text, the one on a page first', array( $inside, $bare ), $mine );
$check( 'images: the page is shown', 'صفحه', wp_list_pluck( $list['items'], 'page', 'id' )[ $inside ] );
$check( 'images: write an alternative text', array( 'done', "گل{$z}ها \\ \"رز\"" ), array( Site_Content::add_alt( $bare, " گل{$z}ها \\ \"رز\"<br>" ), get_post_meta( $bare, '_wp_attachment_image_alt', true ) ) );
$check( 'images: an existing one is not overwritten', 'changed', Site_Content::add_alt( $bare, 'دیگر' ) );
$check( 'images: empty text', 'failed', Site_Content::add_alt( $inside, ' <b></b> ' ) );
$check( 'images: not for a page', 'denied', Site_Content::add_alt( $page, 'متن' ) );
$check( 'images: one less', $list['total'] - 1, Site_Content::images_without_alt( 1 )['total'] );
wp_set_current_user( 0 );
$check( 'images: visitors may not write', 'denied', Site_Content::add_alt( $inside, 'متن' ) );
wp_set_current_user( 1 );
$seofa_old = get_option( Settings::OPTION );
update_option( Settings::OPTION, array_merge( Settings::all(), array( 'images' => 0 ) ) );
$check( 'images: turned off', array( false, 0, null ), array( in_array( $with, Site_Content::ids(), true ), Site_Content::images_without_alt( 30 )['total'], Site_Content::item( $with ) ) );
false === $seofa_old ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $seofa_old );

foreach ( array( $with, $bare, $inside, $pdf ) as $id ) {
	delete_post_meta( $id, '_wp_attached_file' );
	wp_delete_attachment( $id, true );
}
wp_delete_post( $page, true );
wp_set_current_user( $seofa_user );
