<?php
/**
 * Tags that differ only in spelling: find, merge, old addresses and undo.
 *
 * @package SEOfa
 */

use SEOfa\Backups;
use SEOfa\Duplicates;

$seofa_user = get_current_user_id();
wp_set_current_user( 1 );

$z    = "\u{200C}";
$call = static function ( $name, $body ) {
	$request = new WP_REST_Request( 'POST', '/seofa/v1/' . $name );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
};
$term = static function ( $name, $slug, $args = array() ) {
	return (int) wp_insert_term( $name, 'post_tag', array_merge( array( 'slug' => $slug ), $args ) )['term_id'];
};
$write = static function ( $title, $tags, $status = 'publish' ) {
	$id = wp_insert_post(
		array(
			'post_title'  => $title,
			'post_status' => $status,
		)
	);
	wp_set_object_terms( $id, $tags, 'post_tag' );
	return $id;
};
$tags = static function ( $id ) {
	$ids = array_map( 'intval', wp_get_object_terms( $id, 'post_tag', array( 'fields' => 'ids' ) ) );
	sort( $ids );
	return $ids;
};
$pair = static function ( $keep, $lose, $run = '' ) use ( $call ) {
	return $call(
		'merge',
		array(
			'run'   => $run,
			'pairs' => array(
				array(
					'keep' => $keep,
					'lose' => $lose,
				),
			),
		)
	);
};

$slug  = strtolower( rawurlencode( 'دست-بند-آزمون' ) );
$desc  = 'متن «برچسب» \\ <b>قدیم</b>';
$keep  = $term( 'دستبند آزمون', 'dup-keep' );
$lose  = $term( 'دست بند آزمون', $slug, array( 'description' => wp_slash( $desc ) ) );
$lose2 = $term( "دستبند{$z}آزمون", 'dup-third' );
$other = $term( 'گردنبند آزمون', 'dup-other' );
$desc  = get_term( $lose )->description;
add_term_meta( $lose, 'seofa_test', wp_slash( 'a\\b' ) );
add_term_meta( $lose, 'seofa_test', array( 'x' => 1 ) );

$p1 = $write( 'dup 1', array( $keep, $other ) );
$p2 = $write( 'dup 2', array( $lose, $other ) );
$p3 = $write( 'dup 3', array( $lose, $keep ) );
$p4 = $write( 'dup 4', array( $lose ), 'draft' );
$p5 = $write( 'dup 5', array( $keep ) );

$nav = wp_create_nav_menu( 'dup menu' );
$item = wp_update_nav_menu_item(
	$nav,
	0,
	array(
		'menu-item-type'      => 'taxonomy',
		'menu-item-object'    => 'post_tag',
		'menu-item-object-id' => $lose,
		'menu-item-status'    => 'publish',
	)
);

$group = static function () use ( $call, $keep ) {
	foreach ( $call( 'duplicates', array() )[1]['groups'] as $found ) {
		if ( in_array( $keep, wp_list_pluck( $found['terms'], 'id' ), true ) ) {
			return $found['terms'];
		}
	}
	return array();
};
$found = $group();
$check( 'duplicates: found, the most used first', array( $keep, $lose, $lose2 ), wp_list_pluck( $found, 'id' ) );
$check( 'duplicates: slug, posts and description', array( 'دست-بند-آزمون', 2, true ), array( $found[1]['slug'] ?? '', $found[1]['count'] ?? 0, $found[1]['text'] ?? false ) );
$check( 'duplicates: categories and attributes are left out', array( 'post_tag' ), array_values( array_intersect( array( 'category', 'pa_size', 'post_tag' ), Duplicates::taxonomies() ) ) );

$check( 'duplicates: names that are not alike are refused', 'differs', $pair( $keep, $other )[1]['results'][ $other ] ?? '' );
$check( 'duplicates: not into itself', 'differs', $pair( $keep, $keep )[1]['results'][ $keep ] ?? '' );
$check( 'duplicates: a bad ID is refused', 400, $pair( 0, $lose )[0] );
$cat = wp_insert_term( 'دستبند آزمون', 'category', array( 'slug' => 'dup-cat' ) )['term_id'];
$check( 'duplicates: categories are refused', 'denied', $pair( $keep, $cat )[1]['results'][ $cat ] ?? '' );

wp_set_current_user( 0 );
$check( 'duplicates: only administrators', array( 401, 401 ), array( $call( 'duplicates', array() )[0], $pair( $keep, $lose )[0] ) );
wp_set_current_user( 1 );
$check( 'duplicates: nothing changed so far', array( array( $lose, $keep ), $desc ), array( array_reverse( $tags( $p3 ) ), get_term( $lose )->description ) );

$answer = $pair( $keep, $lose );
$run1   = $answer[1]['run'] ?? '';
$check( 'duplicates: merged', 'done', $answer[1]['results'][ $lose ] ?? '' );
$check( 'duplicates: the tag is gone', null, get_term( $lose ) );
$check( 'duplicates: posts and draft moved, other tags stay', array( array( $keep, $other ), array( $keep, $other ), array( $keep ), array( $keep ) ), array( $tags( $p1 ), $tags( $p2 ), $tags( $p3 ), $tags( $p4 ) ) );
$check( 'duplicates: number of posts', 4, get_term( $keep )->count );
$check( 'duplicates: the menu item stays', array( 'publish', $keep ), array( get_post_status( $item ), (int) get_post_meta( $item, '_menu_item_object_id', true ) ) );
$check( 'duplicates: again', 'gone', $pair( $keep, $lose )[1]['results'][ $lose ] ?? '' );

// Old addresses, through the main query of WordPress.
$visit = static function ( $value ) {
	global $wp_query, $wp_the_query;
	$before = array( $wp_query, $wp_the_query );
	$query  = new WP_Query();
	// Any other query would do: these are the conditions of a request for the address of a tag.
	$GLOBALS['wp_query']     = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back below.
	$GLOBALS['wp_the_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back below.
	$query->query( array( 'tag' => $value ) );
	if ( ! $query->posts && ! get_queried_object() ) {
		$query->set_404();
	}
	$got  = '';
	$stop = static function ( $url, $status ) use ( &$got ) {
		$got = $status . ' ' . $url;
		throw new Exception( 'stop' );
	};
	add_filter( 'wp_redirect', $stop, 1, 2 ); // WP-CLI has its own filter at 10, which empties the address.
	try {
		( new Duplicates() )->redirect();
	} catch ( Exception $e ) {
		unset( $e );
	}
	remove_filter( 'wp_redirect', $stop, 1 );
	list( $GLOBALS['wp_query'], $GLOBALS['wp_the_query'] ) = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as it was.
	return $got;
};
$check( 'duplicates: the old address leads to the kept tag', array( '301 ' . get_term_link( $keep ), '301 ' . get_term_link( $keep ) ), array( $visit( 'دست-بند-آزمون' ), $visit( $slug ) ) );
$check( 'duplicates: other addresses are left alone', array( '', '' ), array( $visit( 'dup-keep' ), $visit( 'no-such-tag' ) ) );

// The kept tag goes into the third one: the first address follows.
$run2 = $pair( $lose2, $keep )[1]['run'] ?? '';
$check( 'duplicates: an address follows two merges', array( $lose2, $lose2 ), array( Duplicates::successor( 'post_tag', $slug )->term_id ?? 0, Duplicates::successor( 'post_tag', 'dup-keep' )->term_id ?? 0 ) );
$check( 'duplicates: posts after two merges', array( array( $other, $lose2 ), array( $lose2 ) ), array( array_reverse( $tags( $p2 ) ), $tags( $p5 ) ) );

$rows = $call( 'rows', array( 'run' => $run2 ) )[1];
$check( 'duplicates: in the list of backups', array( true, true ), array( false !== strpos( $rows[0]['title'] ?? '', 'دستبند آزمون' ), in_array( array( $run2, true ), array_map( static fn( $r ) => array( $r['run'], $r['merge'] ), $call( 'runs', array() )[1] ), true ) ) );
$undo = static function ( $run ) use ( $call ) {
	$id = $call( 'rows', array( 'run' => $run ) )[1][0]['id'] ?? 0;
	return $call( 'restore', array( 'ids' => array( $id ) ) )[1][ $id ] ?? '';
};
$check( 'duplicates: undo the second merge', array( 'done', 'dup-keep' ), array( $undo( $run2 ), get_term( $keep )->slug ?? '' ) );
$check( 'duplicates: the first address leads to the kept tag again', array( $keep, null ), array( Duplicates::successor( 'post_tag', $slug )->term_id ?? 0, Duplicates::successor( 'post_tag', 'dup-keep' ) ) );
$check( 'duplicates: undo the first merge', 'done', $undo( $run1 ) );
$check( 'duplicates: once', 'already', $undo( $run1 ) );
$back = get_term( $lose );
$check( 'duplicates: the tag is as it was', array( $lose, 'دست بند آزمون', $slug, $desc, 2 ), array( $back->term_id ?? 0, $back->name ?? '', $back->slug ?? '', $back->description ?? '', $back->count ?? 0 ) );
$check( 'duplicates: its data too', array( 'a\\b', array( 'x' => 1 ) ), get_term_meta( $lose, 'seofa_test' ) );
$sorted = array( $keep, $lose );
sort( $sorted );
$check( 'duplicates: and its posts', array( array( $keep, $other ), array( $lose, $other ), $sorted, array( $lose ), array( $keep ) ), array( $tags( $p1 ), $tags( $p2 ), $tags( $p3 ), $tags( $p4 ), $tags( $p5 ) ) );
$check( 'duplicates: and its menu item', $lose, (int) get_post_meta( $item, '_menu_item_object_id', true ) );
$check( 'duplicates: no old address is left', array(), get_option( Duplicates::OPTION ) );

foreach ( array( $p1, $p2, $p3, $p4, $p5 ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( array( $keep, $lose, $lose2, $other ) as $id ) {
	wp_delete_term( $id, 'post_tag' );
}
wp_delete_term( $cat, 'category' );
wp_delete_nav_menu( $nav );
Backups::delete( $run1 );
Backups::delete( $run2 );
wp_set_current_user( $seofa_user );
