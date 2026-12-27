<?php
/**
 * F2 integration test (site search). Loaded by tests/e2e/run.php, which defines $check.
 *
 * @package SEOfa
 */

global $wpdb; // wp eval-file runs this file inside a function.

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
	'madda'    => array( 'لیوان', 'عرض 143 سانت، آبمیوه خوری' ),
	'long'     => array( 'بلند', str_repeat( 'خر خ تر ', 60000 ) . ' یخچال فريزر' ),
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

// Both ways to compare: a regular expression, and replacements for old databases and very long texts.
$check( 'Search: the database understands the patterns', true, SEOfa\Search::can_match() );
$check( 'Search: «ابمیوه» finds «آبمیوه»', array( 'madda' ), $find( 'ابمیوه' ) );
$check( 'Search: «۱۴۳» finds «143»', array( 'madda' ), $find( '۱۴۳' ) );
foreach ( array( '__return_true', '__return_false' ) as $way ) {
	add_filter( 'seofa_search_regexp', $way );
	$label = 'Search (' . ( '__return_true' === $way ? 'patterns' : 'replacements' ) . '): ';
	$check( $label . 'a very long text', array( 'long' ), $find( 'یخچال فریزر' ) );
	$check( $label . 'not in a very long text', array(), $find( 'خریدار' ) );
	$check( $label . 'spellings', array( 'joined', 'spaced', 'zwnj' ), $sorted( $find( 'لپتاپ' ) ) );
	$check( $label . 'exclusion', array( 'spaced', 'zwnj' ), $sorted( $find( 'لپتاپ -گیمینگ' ) ) );
	$check( $label . 'exact', array( 'madda' ), $find( 'ليوان', array( 'exact' => true ) ) );
	$check( $label . 'signs', array(), $find( 'ترازو.*[(' ) );
	remove_filter( 'seofa_search_regexp', $way );
}
$check( 'Search: no database error', '', $wpdb->last_error );

add_filter( 'seofa_search_query', '__return_false' );
// The plural only matches literally without SEOfa (holds for every MySQL collation and SQLite).
$check( 'Search: seofa_search_query=false is WordPress default', array( 'scale' ), $find( 'ترازوهای' ) );
remove_filter( 'seofa_search_query', '__return_false' );

// Synonyms.
$seofa_old = get_option( SEOfa\Settings::OPTION );
$settings  = static function ( $change ) {
	update_option( SEOfa\Settings::OPTION, SEOfa\Settings::sanitize( array_merge( SEOfa\Settings::all(), $change ) ) );
};
$check( 'Synonyms: cleaned', array( 'موبایل، گوشی، تلفن همراه', 'لپ تاپ، Laptop' ), SEOfa\Settings::synonyms( "موبایل,گوشی ، تلفن همراه، گوشي\nتنها\n\nلپ تاپ = Laptop\n<b></b>،،" ) );
$settings( array( 'synonyms' => "ترازو، باسکول، وسیله وزن کشی\nلپ تاپ، notebook\nkitchen، مطبخ" ) );
$check( 'Synonyms: «باسکول» finds ترازو', array( 'ezafe', 'scale' ), $sorted( $find( 'باسکول' ) ) );
$check( 'Synonyms: plural and Arabic kaf «باسكول‌ها»', array( 'ezafe', 'scale' ), $sorted( $find( "باسكول{$zwnj}ها" ) ) );
$check( 'Synonyms: phrase of three words', array( 'ezafe', 'scale' ), $sorted( $find( 'وسیله وزن کشی' ) ) );
$check( 'Synonyms: phrase and another word', array( 'scale' ), $find( 'وسیله وزن کشی دیجیتال' ) );
$check( 'Synonyms: half of the phrase is not a synonym', array(), $find( 'وزن کشی' ) );
$check( 'Synonyms: Latin word «Notebook»', array( 'joined', 'spaced', 'zwnj' ), $sorted( $find( 'Notebook' ) ) );
$check( 'Synonyms: with exclusion', array( 'spaced', 'zwnj' ), $sorted( $find( 'notebook -گیمینگ' ) ) );
$check( 'Synonyms: Persian finds Latin', array( 'english' ), $find( 'مطبخ' ) );
$check( 'Synonyms: title match still first', 'scale', current( $find( 'باسکول' ) ) );
$check( 'Synonyms: other searches unchanged', array( 'english' ), $find( 'digital scale' ) );

// The page view of a visitor: keyboard layout and report.
SEOfa\Search_Report::install();
SEOfa\Search_Report::clear();
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh) Safari/605';
$seofa_screen = $GLOBALS['current_screen'] ?? null;
unset( $GLOBALS['current_screen'] );
$visit = static function ( $s, $vars = array() ) use ( $ids, $names ) {
	global $wp_query, $wp_the_query;
	$before       = array( $wp_query, $wp_the_query );
	$wp_the_query = new WP_Query(); // phpcs:ignore
	$wp_query     = $wp_the_query; // phpcs:ignore
	$_GET['s']    = wp_slash( $s );
	$flag         = new ReflectionProperty( SEOfa\Search::class, 'converted' );
	if ( PHP_VERSION_ID < 80100 ) {
		$flag->setAccessible( true );
	}
	$flag->setValue( null, false );
	$wp_query->query( array_merge( array( 's' => wp_slash( $s ), 'post_type' => 'post', 'post__in' => array_values( $ids ) ), $vars ) );
	( new SEOfa\Search_Report() )->record_request();
	$found = array();
	foreach ( $wp_query->posts as $post ) {
		$found[] = $names[ $post->ID ];
	}
	sort( $found );
	$out = array( $found, $wp_query->get( 's' ), (int) $wp_query->found_posts );
	unset( $_GET['s'] );
	list( $wp_query, $wp_the_query ) = $before; // phpcs:ignore
	return $out;
};
if ( ! is_admin() ) {
	$check( 'Keyboard: «jvhc,» finds ترازو', array( array( 'ezafe', 'scale' ), 'ترازو', 2 ), $visit( 'jvhc,' ) );
	$check( 'Keyboard: «g\ jh\» finds لپ تاپ', array( array( 'joined', 'spaced', 'zwnj' ), 'لپ تاپ', 3 ), $visit( 'g\\ jh\\' ) );
	$check( 'Keyboard: «یهلهفشم» finds digital', array( array( 'english' ), 'digital', 1 ), $visit( 'یهلهفشم' ) );
	$check( 'Keyboard: number of results over pages', array( 1, 'لپ تاپ', 3 ), array_replace( $r = $visit( 'g\\ jh\\', array( 'posts_per_page' => 1 ) ), array( count( $r[0] ) ) ) );
	$check( 'Keyboard: nothing in either layout', array( array(), 'xqzwv', 0 ), $visit( 'xqzwv' ) );
	$check( 'Keyboard: letters inside a word do not count', array( array(), 'vhc,', 0 ), $visit( 'vhc,' ) );
	wp_update_post(
		array(
			'ID'           => $ids['tanwin'],
			'post_content' => "مثلاً این نکته 'dldk'",
		)
	);
	$check( 'Keyboard: «\'dldk\'» is not English, even with a result', array( array( 'joined' ), 'گیمینگ', 1 ), $visit( "'dldk'" ) );
	$check( 'Keyboard: a comma in English stays', array( array( 'english' ), 'digital,scale', 1 ), $visit( 'digital,scale' ) );
	$check( 'Keyboard: a search with results stays', array( array( 'english' ), 'digital', 1 ), $visit( 'digital' ) );
	$visit( 'ترازوها' );
	$visit( 'ترازو', array( 'paged' => 2 ) );
	$visit( '09121234567' );
	$visit( '۰۹۱۲ ۱۲۳ ۴۵۶۷ علی' );
	$visit( 'ali@example.com' );
	$visit( '<b>' );
	$_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
	$visit( 'ربات' );
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh) Safari/605';
	wp_set_current_user( 1 );
	$visit( 'مدیر' );
	wp_set_current_user( 0 );

	$report = SEOfa\Search_Report::read( 30 );
	$list   = static function ( $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['term'] ] = array( (int) $row['searches'], (int) $row['results'], (int) $row['converted'] );
		}
		ksort( $out );
		return $out;
	};
	$check( 'Report: totals', array( 10, 7, 2, 5 ), array( $report['total'], $report['different'], $report['missing'], $report['converted'] ) );
	$check(
		'Report: searches, without personal data, robots and the team',
		array(
			'digital'       => array( 2, 1, 1 ),
			'digital,scale' => array( 1, 1, 0 ),
			'vhc,'          => array( 1, 0, 0 ),
			'xqzwv'         => array( 1, 0, 0 ),
			'ترازو'         => array( 2, 2, 1 ),
			'لپ تاپ'        => array( 2, 3, 2 ),
			'گیمینگ'        => array( 1, 1, 1 ),
		),
		$list( $report['top'] )
	);
	$check( 'Report: found nothing', array( 'vhc,', 'xqzwv' ), array_keys( $list( $report['none'] ) ) );

	// Another day: old searches are deleted, the newest number of results counts.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET day = %s WHERE term = %s', SEOfa\Search_Report::table(), wp_date( 'Y-m-d', time() - 10 * DAY_IN_SECONDS ), 'xqzwv' ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET day = %s WHERE term = %s', SEOfa\Search_Report::table(), wp_date( 'Y-m-d', time() - 95 * DAY_IN_SECONDS ), 'vhc,' ) );
	SEOfa\Search_Report::record( 'xqzwv', 4 );
	$check( 'Report: last 7 days', array( 1, 4, 0 ), $list( SEOfa\Search_Report::read( 7 )['top'] )['xqzwv'] );
	$check( 'Report: two days together, now with results', array( 2, 4, 0 ), $list( SEOfa\Search_Report::read( 30 )['top'] )['xqzwv'] );
	$check( 'Report: older than 90 days is gone', 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE term = %s', SEOfa\Search_Report::table(), 'vhc,' ) ) );
	SEOfa\Search_Report::clear();
	$check( 'Report: cleared', 0, SEOfa\Search_Report::read( 90 )['total'] );
}
$check( 'Report: the tests of a visitor ran', false, is_admin() );
if ( $seofa_screen ) {
	$GLOBALS['current_screen'] = $seofa_screen; // phpcs:ignore
}
false === $seofa_old ? delete_option( SEOfa\Settings::OPTION ) : update_option( SEOfa\Settings::OPTION, $seofa_old );

foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}
