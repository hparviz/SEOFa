<?php
/**
 * Internal links: the pages to link to, the texts, and adding links safely with a backup.
 *
 * @package SEOfa
 */

use SEOfa\Backups;
use SEOfa\Links;
use SEOfa\Settings;
use SEOfa\Site_Content;

$seofa_user = get_current_user_id();
wp_set_current_user( 1 );

$z     = "\u{200C}";
$make  = static function ( $title, $content = '', $more = array() ) {
	return wp_insert_post(
		wp_slash(
			array_merge(
				array(
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => 'publish',
				),
				$more
			)
		)
	);
};
$text  = "<!-- wp:paragraph -->\n<p>برای خانه یک ترازو{$z}ی ديجيتال \\ خوب <a href=\"/x\">بخرید</a> و بعد گل بکارید</p>\n<!-- /wp:paragraph -->";
$a     = $make( 'راهنمای خرید', $text );
$b     = $make( 'ترازوی دیجیتال', 'متن' );
$draft = $make( 'پیش نویس تازه', 'متن', array( 'post_status' => 'draft' ) );
$lock  = $make( 'با رمز', 'متن', array( 'post_password' => 'x' ) );
$cat   = wp_insert_term( 'گل و گیاه', 'category' )['term_id'];
$empty = wp_insert_term( 'بی نوشته', 'category' )['term_id'];
wp_set_post_terms( $b, array( $cat ), 'category' );
$menu = wp_create_nav_menu( 'seofa-test' );
wp_update_nav_menu_item(
	$menu,
	0,
	array(
		'menu-item-object-id' => $b,
		'menu-item-object'    => 'post',
		'menu-item-type'      => 'post_type',
		'menu-item-status'    => 'publish',
	)
);
$tool = $make( 'صفحه ورود', '[uap-login-form]' );
$kept = $make( 'فرم سفارش', '[my-form]' );
update_post_meta( $kept, 'rank_math_focus_keyword', 'فرم سفارش آنلاین' );
update_post_meta( $kept, '_yoast_wpseo_focuskw', 'فرم سفارش آنلاین' );
$nav = $make( 'nav', '<!-- wp:navigation-submenu {"url":"/s"} --><!-- wp:navigation-link {"url":"/deep"} /--><!-- /wp:navigation-submenu -->', array( 'post_type' => 'wp_navigation' ) );

register_post_type(
	'seofa_block',
	array(
		'public'              => true,
		'exclude_from_search' => true,
	)
);
$block = $make( 'بلوک دسته‌ی ترازو', 'متن', array( 'post_type' => 'seofa_block' ) );
$old   = get_option( Settings::OPTION );
update_option( Settings::OPTION, array_merge( Settings::all(), array( 'types' => array( 'post', 'page', 'product', 'seofa_block' ) ) ) );

$all  = array();
$page = 1;
do {
	$part = Links::targets( $page );
	$all  = array_merge( $all, $part['items'] );
	if ( 1 === $page ) {
		$linked = $part['linked'];
	}
	++$page;
} while ( $part['more'] );
$check( 'links: not to a block of a theme, but its text can hold links', array( true, true ), array( wp_list_pluck( $all, 'skip', 'id' )[ $block ] ?? null, null !== Links::item( $block ) ) );
false === $old ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $old );
unregister_post_type( 'seofa_block' );
$ids = wp_list_pluck( $all, 'id' );
$has = static function ( $id ) use ( $ids ) {
	return in_array( $id, $ids, true );
};
$check( 'links: published pages and categories with posts are targets', array( true, true, false, false, true, false ), array( $has( $a ), $has( $b ), $has( $draft ), $has( $lock ), $has( 't' . $cat ), $has( 't' . $empty ) ) );
$check( 'links: address of a target', array( get_permalink( $b ), get_term_link( $cat, 'category' ) ), array( wp_list_pluck( $all, 'url', 'id' )[ $b ], wp_list_pluck( $all, 'url', 'id' )[ 't' . $cat ] ) );
$check( 'links: addresses in menus', array( true, true, true ), array( in_array( get_permalink( $b ), $linked, true ), in_array( '/s', $linked, true ), in_array( '/deep', $linked, true ) ) );

// Without an SEO plugin there are no keyphrases.
$skip = wp_list_pluck( $all, 'skip', 'id' );
$check( 'links: not to a page that is only a tool, unless it has a keyphrase', array( true, ! Site_Content::seo_of( array( $kept ) )[ $kept ]['phrases'], false ), array( $skip[ $tool ], $skip[ $kept ], $skip[ $b ] ) );
$check(
	'links: what a tool is',
	array( true, true, false, false, false, false ),
	array(
		Links::is_tool( "<!-- wp:shortcode -->\n[boxcoin-pay price=\"5\"]\n<!-- /wp:shortcode -->" ),
		Links::is_tool( '<p>' . str_repeat( 'رمز تازه ', 20 ) . '</p>[uap-reset-password]' ),
		Links::is_tool( '<p>' . str_repeat( 'رمز تازه ', 20 ) . '</p>[gallery ids="1"]' ),
		Links::is_tool( '[vc_row][vc_column_text]' . str_repeat( 'متن بلند ', 20 ) . '[/vc_column_text][/vc_row]' ),
		Links::is_tool( '<p>متن کوتاه</p>' ),
		Links::is_tool( '' ),
	)
);

$item = Links::item( $a );
$check( 'links: text and links of a post', array( 'post_content', $text, array( '/x' ) ), array( $item['fields'][0]['key'], $item['fields'][0]['text'], $item['hrefs'] ) );
$check( 'links: no drafts', null, Links::item( $draft ) );

$place = static function ( $text, $find, $target ) {
	$at = strpos( $text, $find );
	return array(
		'start'  => $at,
		'end'    => $at + strlen( $find ),
		'target' => $target,
	);
};
$field = static function ( $text, $links ) {
	return array(
		array(
			'key'   => 'post_content',
			'md5'   => md5( $text ),
			'links' => $links,
		),
	);
};
$run    = Backups::new_run();
$phrase = "ترازو{$z}ی ديجيتال";
$check( 'links: a changed text is refused', 'changed', Links::add( $a, $field( $text . ' ', array( $place( $text, $phrase, $b ) ) ), $run ) );
$check( 'links: not in a link', 'unsafe', Links::add( $a, $field( $text, array( $place( $text, 'بخرید', $b ) ) ), $run ) );
$check( 'links: not in a tag', 'unsafe', Links::add( $a, $field( $text, array( $place( $text, 'href', $b ) ) ), $run ) );
$check( 'links: not in a comment', 'unsafe', Links::add( $a, $field( $text, array( $place( $text, 'paragraph', $b ) ) ), $run ) );
$check( 'links: not to a draft', 'unsafe', Links::add( $a, $field( $text, array( $place( $text, $phrase, $draft ) ) ), $run ) );
$check( 'links: not to itself', 'unsafe', Links::add( $a, $field( $text, array( $place( $text, $phrase, $a ) ) ), $run ) );
$check( 'links: not two over each other', 'unsafe', Links::add( $a, $field( $text, array( $place( $text, $phrase, $b ), $place( $text, 'ديجيتال', 't' . $cat ) ) ), $run ) );
$half = $place( $text, $phrase, $b );
++$half['start'];
$check( 'links: not in the middle of a letter', 'unsafe', Links::add( $a, $field( $text, array( $half ) ), $run ) );
$check( 'links: nothing changed so far', array( $text, 0 ), array( get_post( $a )->post_content, count( Backups::rows( $run ) ) ) );

$check( 'links: added', 'done', Links::add( $a, $field( $text, array( $place( $text, $phrase, $b ), $place( $text, 'گل', 't' . $cat ) ) ), $run ) );
clean_post_cache( $a );
$want = str_replace( array( $phrase, 'بعد گل' ), array( '<a href="' . esc_url( get_permalink( $b ) ) . '">' . $phrase . '</a>', 'بعد <a href="' . esc_url( get_term_link( $cat, 'category' ) ) . '">گل</a>' ), $text );
$check( 'links: the text with the links, nothing else changed', $want, get_post( $a )->post_content );
$row = Backups::rows( $run )[0];
$check( 'links: backup and restore', array( 2, 'done', $text ), array( (int) $row['changes'], Backups::restore( (int) $row['id'] ), get_post( $a )->post_content ) );
Backups::delete( $run );

foreach ( array(
	'[box title="گل"]'          => false,
	'[box]گل[/box]'             => true,
	'<A HREF="x">گل'            => false,
	'<a href="x">y</a> گل'      => true,
	'<abbr>گل'                  => true,
	'<img alt="گل">'            => false,
	'<!-- a --> گل <!-- b -->'  => true,
	'۲ < ۳ گل'                  => true,
) as $html => $want ) {
	$check( 'links: place in ' . $html, $want, Links::is_place( $html, strpos( $html, 'گل' ), strpos( $html, 'گل' ) + 4 ) );
}

// The requests.
$call = static function ( $route, $body ) {
	$request = new WP_REST_Request( 'POST', '/seofa/v1/' . $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$check( 'links: request for texts', array( $a ), wp_list_pluck( $call( 'link_items', array( 'ids' => array( $a, $draft ) ) )->get_data(), 'id' ) );
$body   = array(
	'run'   => '',
	'posts' => array(
		array(
			'id'     => $a,
			'fields' => $field( $text, array( $place( $text, $phrase, $b ), $place( $text, 'گل', 't' . $cat ) ) ),
		),
	),
);
$answer = $call( 'add_links', $body )->get_data();
$check( 'links: request to add', 'done', $answer['results']->{$a} ?? '' );
Backups::delete( $answer['run'] );
$body['posts'][0]['fields'][0]['links'][0]['url'] = 'https://evil.example/';
$check( 'links: an address from the browser is refused', 400, $call( 'add_links', $body )->get_status() );
$writer = wp_insert_user(
	array(
		'user_login' => 'seofa_writer',
		'user_pass'  => wp_generate_password(),
		'role'       => 'author',
	)
);
wp_set_current_user( $writer );
$check( 'links: a writer gets the pages, but may not change the site', array( 200, 403, 403 ), array( $call( 'targets', array( 'page' => 1 ) )->get_status(), $call( 'link_items', array( 'ids' => array( $a ) ) )->get_status(), $call( 'add_links', array( 'posts' => array() ) )->get_status() ) );
wp_set_current_user( 0 );
$check( 'links: visitors get nothing', 401, $call( 'targets', array( 'page' => 1 ) )->get_status() );
wp_set_current_user( 1 );
$check( 'links: on for a site that updates', array( 1, 0 ), array( Settings::defaults()['links'], Settings::sanitize( array() )['links'] ) );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $writer );
wp_delete_nav_menu( $menu );
foreach ( array( $a, $b, $draft, $lock, $nav, $tool, $kept, $block ) as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_term( $cat, 'category' );
wp_delete_term( $empty, 'category' );
wp_set_current_user( $seofa_user );
