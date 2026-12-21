<?php
/**
 * F2 integration test (site search). Loaded by tests/e2e/run.php, which defines $check.
 *
 * @package SEOfa
 */

$zwnj  = "\u{200C}";
$posts = array(
	'scale'    => array( 'ترازو دیجیتال آشپزخانه', 'بهترین ترازوهای دیجیتال برای خانه' ),
	'ezafe'    => array( 'راهنمای خرید', 'ترازوی آشپزخانه را چطور انتخاب کنیم' ),
	'kaf'      => array( 'آموزش', 'كتاب آموزش آشپزی' ),
	'zwnj'     => array( 'استوک', "خرید لپ{$zwnj}تاپ استوک" ),
	'joined'   => array( 'گیمینگ', 'لپتاپ گیمینگ' ),
	'spaced'   => array( 'دانشجویی', 'لپ تاپ دانشجویی' ),
	'tanwin'   => array( 'نکته', 'مثلاً این نکته' ),
	'english'  => array( 'Digital scale', 'A digital kitchen scale' ),
	'password' => array( 'محرمانه', 'كتاب محرمانه' ),
);
$ids = array();
foreach ( $posts as $key => $post ) {
	$ids[ $key ] = wp_insert_post(
		array(
			'post_title'    => $post[0],
			'post_content'  => $post[1],
			'post_status'   => 'publish',
			'post_type'     => 'post',
			'post_password' => 'password' === $key ? 'secret' : '',
		)
	);
}
$names = array_flip( $ids );

$find = static function ( $s, $extra = array() ) use ( $ids, $names ) {
	$query = new WP_Query(
		array_merge(
			array(
				's'                => $s,
				'post__in'         => array_values( $ids ),
				'post_type'        => 'post',
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'suppress_filters' => false,
			),
			$extra
		)
	);
	$found = array();
	foreach ( $query->posts as $id ) {
		$found[] = $names[ $id ];
	}
	return $found;
};
$sorted = static function ( $list ) {
	sort( $list );
	return $list;
};

wp_set_current_user( 0 ); // A visitor: password-protected posts are not searched.

$check( 'Search: plural «ترازوهای» finds ترازو, ترازوی', array( 'ezafe', 'scale' ), $sorted( $find( 'ترازوهای' ) ) );
$check( 'Search: ezafe «ترازوی» finds both', array( 'ezafe', 'scale' ), $sorted( $find( 'ترازوی' ) ) );
$check( 'Search: title match ranks first', 'scale', current( $find( 'ترازو' ) ) );
$check( 'Search: Persian «کتاب» finds Arabic «كتاب»', array( 'kaf' ), $find( 'کتاب' ) );
$check( 'Search: Arabic «ديجيتال» finds Persian', array( 'scale' ), $find( 'ديجيتال' ) );
$check( 'Search: «لپتاپ» finds all three spellings', array( 'joined', 'spaced', 'zwnj' ), $sorted( $find( 'لپتاپ' ) ) );
$check( 'Search: «لپ‌تاپ» (ZWNJ) finds all three', array( 'joined', 'spaced', 'zwnj' ), $sorted( $find( "لپ{$zwnj}تاپ" ) ) );
$check( 'Search: «لپ تاپ» (space) finds all three', array( 'joined', 'spaced', 'zwnj' ), $sorted( $find( 'لپ تاپ' ) ) );
$check( 'Search: «مثلا» finds «مثلاً»', array( 'tanwin' ), $find( 'مثلا' ) );
$check( 'Search: exclusion «لپتاپ -گیمینگ»', array( 'spaced', 'zwnj' ), $sorted( $find( 'لپتاپ -گیمینگ' ) ) );
$check( 'Search: English search untouched', array( 'english' ), $find( 'digital scale' ) );
$check( 'Search: only title column', array( 'scale' ), $find( 'ترازو', array( 'search_columns' => array( 'post_title' ) ) ) );

add_filter( 'seofa_search_query', '__return_false' );
// The plural only matches literally without SEOfa (holds for every MySQL collation and SQLite).
$check( 'Search: seofa_search_query=false is WordPress default', array( 'scale' ), $find( 'ترازوهای' ) );
remove_filter( 'seofa_search_query', '__return_false' );

foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}
