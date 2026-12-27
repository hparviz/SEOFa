<?php
/**
 * Categories and tags: corrections from the site check, backups, restore and slugs.
 *
 * @package SEOfa
 */

use SEOfa\Backups;
use SEOfa\Settings;
use SEOfa\Term_Content;

$seofa_user = get_current_user_id();
wp_set_current_user( 1 );
global $wpdb;

$z    = "\u{200C}";
$text = "<p style=\"color:red\" onclick=\"a()\">كتاب ها \\ C:\\dir 😀 &amp; </p>\n<iframe src=\"https://x.test/\"></iframe>";
$cat  = wp_insert_term( 'ایزار ها', 'category', array( 'slug' => 'izar-cat' ) )['term_id'];
$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $text ), array( 'term_id' => $cat ) );
clean_term_cache( $cat, 'category' );
kses_init_filters();

$row   = static function () use ( $cat, $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( 'SELECT t.name, t.slug, tt.description FROM %i t JOIN %i tt ON tt.term_id = t.term_id WHERE t.term_id = %d', $wpdb->terms, $wpdb->term_taxonomy, $cat ), ARRAY_A );
};
$field = static function ( $key, $old, $find, $replace ) {
	$at = strpos( $old, $find );
	return array(
		'key'   => $key,
		'md5'   => md5( $old ),
		'edits' => array( array( $at, $at + strlen( $find ), $replace ) ),
	);
};
$call  = static function ( $name, $body ) {
	$request = new WP_REST_Request( 'POST', '/seofa/v1/' . $name );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
};
$key   = 't' . $cat;
$name  = 'ایزار ها';
$fixed = "ایزار{$z}ها";
$start = array(
	'name'        => $name,
	'slug'        => 'izar-cat',
	'description' => $text,
);

$check( 'terms: in the list', true, in_array( $key, $call( 'ids', array() )[1], true ) );
$item = $call( 'items', array( 'ids' => array( $key ) ) )[1][0] ?? array();
$check( 'terms: read', array( $key, $name, array( 'name', 'description' ) ), array( $item['id'] ?? '', $item['title'] ?? '', wp_list_pluck( $item['fields'] ?? array(), 'key' ) ) );
$check( 'terms: a bad ID is refused', 400, $call( 'items', array( 'ids' => array( 't0 OR 1' ) ) )[0] );

$fix = static function ( $fields, $count = 1 ) use ( $call, $key ) {
	return $call(
		'fix',
		array(
			'posts' => array(
				array(
					'id'     => $key,
					'count'  => $count,
					'fields' => $fields,
				),
			),
		)
	);
};
$check( 'terms: other text is refused', 'unsafe', $fix( array( $field( 'description', $text, 'كتاب', 'دفتر' ) ) )[1]['results'][ $key ] ?? null );
$check( 'terms: the slug cannot be changed', 'changed', $fix( array( $field( 'slug', 'izar-cat', 'izar', 'izar ' ) ) )[1]['results'][ $key ] ?? null );

$got = $fix( array( $field( 'name', $name, $name, $fixed ), $field( 'description', $text, 'كتاب ها', "کتاب{$z}ها" ) ), 3 );
$run = $got[1]['run'] ?? '';
$check( 'terms: corrected', 'done', $got[1]['results'][ $key ] ?? null );
$check(
	'terms: only the correction changed',
	array(
		'name'        => $fixed,
		'slug'        => 'izar-cat',
		'description' => str_replace( 'كتاب ها', "کتاب{$z}ها", $text ),
	),
	$row()
);
$rows = $call( 'rows', array( 'run' => $run ) )[1];
$check( 'terms: the backup is listed by name', array( $fixed, 3 ), array( $rows[0]['title'] ?? '', $rows[0]['changes'] ?? 0 ) );
$check( 'terms: the backup leads to the category', true, false !== strpos( $rows[0]['edit'] ?? '', 'tag_ID=' . $cat ) );
$check( 'terms: restored', 'done', $call( 'restore', array( 'ids' => array( $rows[0]['id'] ) ) )[1][ $rows[0]['id'] ] ?? null );
$check( 'terms: everything is back', $start, $row() );

// Another category with the corrected name.
$twin = wp_insert_term( $fixed, 'category', array( 'slug' => 'izar-twin' ) );
if ( ! is_wp_error( $twin ) ) {
	$check( 'terms: two categories never get the same name', 'twin', $fix( array( $field( 'name', $name, $name, $fixed ) ) )[1]['results'][ $key ] ?? null );
	$check( 'terms: and nothing changed', $start, $row() );
	$got = $fix( array( $field( 'name', $name, $name, $fixed ), $field( 'description', $text, 'كتاب ها', "کتاب{$z}ها" ) ) )[1];
	$check( 'terms: the description is still corrected', array( 'done', $name, true ), array( $got['results'][ $key ] ?? null, $row()['name'], $row()['description'] !== $text ) );
	Backups::restore( (int) Backups::rows( $got['run'] )[0]['id'] );
	$check( 'terms: and restored', $start, $row() );
	wp_delete_term( $twin['term_id'], 'category' );
}

// Edited after the correction.
$run2 = $fix( array( $field( 'name', $name, $name, $fixed ) ) )[1]['run'];
wp_update_term( $cat, 'category', array( 'name' => 'نام تازه' ) );
$row2 = (int) Backups::rows( $run2 )[0]['id'];
$check( 'terms: a later edit is not overwritten', 'changed', Backups::restore( $row2 ) );
$check( 'terms: unless the user wants it', 'done', Backups::restore( $row2, true ) );
$check( 'terms: the old name is back', $name, $row()['name'] ); // WordPress itself cleaned the description above.
$last = Backups::runs()[0]['run'];
$check( 'terms: the later edit has its own backup', 'term', Backups::rows( $last )[0]['kind'] );

// Permissions and settings.
wp_set_current_user( 0 );
$check( 'terms: visitors cannot correct', 'denied', Term_Content::fix( $cat, array(), $run, 0 ) );
wp_set_current_user( 1 );
update_option( Settings::OPTION, array_merge( Settings::all(), array( 'taxonomies' => array( 'post_tag' ) ) ) );
$check( 'terms: a taxonomy that is off is not read', array( false, null ), array( in_array( $key, Term_Content::ids(), true ), Term_Content::item( $cat ) ) );
delete_option( Settings::OPTION );

// A table from version 0.6 gets the new column, and its backups stay.
$post = wp_insert_post( array( 'post_title' => 'کتاب', 'post_status' => 'publish' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', Backups::table() ) );
delete_option( Backups::DB_OPTION );
Backups::install();
$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN kind', Backups::table() ) );
update_option( Backups::DB_OPTION, '1', false );
$data = array(
	'old' => array( 'post_title' => 'كتاب' ),
	'new' => array( 'post_title' => md5( 'کتاب' ) ),
);
$wpdb->insert(
	Backups::table(),
	array(
		'run'     => '20260101000000aaaaa',
		'post_id' => $post,
		'created' => '2026-01-01 00:00:00',
		'changes' => 1,
		'data'    => wp_json_encode( $data ),
	)
);
$check( 'terms: an old backup is still listed', '20260101000000aaaaa', Backups::runs()[0]['run'] ?? null );
$old = Backups::rows( '20260101000000aaaaa' );
$check( 'terms: as the backup of a post', 'post', $old[0]['kind'] ?? null );
$check( 'terms: and can be restored', array( 'done', 'كتاب' ), array( Backups::restore( (int) $old[0]['id'] ), get_post( $post )->post_title ) );
Backups::delete( '20260101000000aaaaa' );
wp_delete_post( $post, true );

// Slugs of new terms.
$slug = static function ( $name, $args = array() ) {
	$new = wp_insert_term( $name, 'post_tag', $args );
	$out = is_wp_error( $new ) ? $new->get_error_message() : rawurldecode( get_term( $new['term_id'] )->slug );
	if ( ! is_wp_error( $new ) ) {
		wp_delete_term( $new['term_id'], 'post_tag' );
	}
	return $out;
};
$check( 'terms: slug of a new tag', 'لپ-تاپ-استوک', $slug( "لپ{$z}تاپ استوك" ) );
$check( 'terms: a typed slug stays', 'laptop', $slug( "لپ{$z}تاپ استوك", array( 'slug' => 'laptop' ) ) );
$check( 'terms: a Latin name is left to WordPress', 'laptop-used', $slug( 'Laptop Used' ) );

wp_delete_term( $cat, 'category' );
wp_set_current_user( $seofa_user );
