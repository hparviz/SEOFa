<?php
/**
 * F3 integration test — run inside WordPress (wp-load.php already required).
 * Writes results to $seofa_results_file as JSON: [ name, expected, got, pass ].
 *
 * @package SEOfa
 */

$results = array();
$check   = static function ( $name, $expected, $got ) use ( &$results ) {
	$results[] = array( $name, $expected, $got, $expected === $got );
};
$slug    = static function ( $id ) {
	return rawurldecode( (string) get_post_field( 'post_name', $id ) );
};
$insert  = static function ( $title, $status = 'publish', $extra = array() ) {
	return wp_insert_post(
		array_merge(
			array(
				'post_title'   => $title,
				'post_status'  => $status,
				'post_type'    => 'post',
				'post_content' => 'متن آزمایشی',
			),
			$extra
		)
	);
};

// 1–3. New published posts get Persian-friendly slugs.
$check( 'ZWNJ becomes a hyphen', 'لپ-تاپ-استوک', $slug( $insert( "لپ\u{200C}تاپ استوک" ) ) );
$check( 'Arabic yeh becomes Persian', 'ترازو-دیجیتال', $slug( $insert( 'ترازو ديجيتال' ) ) );
$check( 'English title untouched', 'english-title', $slug( $insert( 'English Title' ) ) );

// 4. Duplicate title stays unique.
$check( 'Duplicate gets suffix', 'لپ-تاپ-استوک-2', $slug( $insert( "لپ\u{200C}تاپ استوک" ) ) );

// 5. Draft keeps an empty slug, like WordPress.
$draft = $insert( "پیش\u{200C}نویس", 'draft' );
$check( 'Draft has no slug', '', $slug( $draft ) );

// 6. Publishing the draft creates the slug then.
wp_update_post( array( 'ID' => $draft, 'post_status' => 'publish' ) );
$check( 'Draft published gets fixed slug', 'پیش-نویس', $slug( $draft ) );

// 7–8. Posts created before SEOfa keep their slug on later updates.
remove_all_filters( 'wp_insert_post_data' );
$old_zwnj   = $insert( "قدیمی\u{200C}ها" );
$old_arabic = $insert( 'قديمي' );
$before_a   = $slug( $old_zwnj );
$before_b   = $slug( $old_arabic );
( new SEOfa\Slugs() )->register();

wp_update_post( array( 'ID' => $old_zwnj, 'post_title' => "قدیمی\u{200C}ها ویرایش شد" ) );
wp_update_post( array( 'ID' => $old_arabic, 'post_content' => 'محتوای جدید' ) );
$check( 'Existing ZWNJ-less slug unchanged on update', $before_a, $slug( $old_zwnj ) );
$check( 'Existing Arabic slug unchanged on update', $before_b, $slug( $old_arabic ) );

// 9. A slug the user types now is fixed too.
wp_update_post( array( 'ID' => $old_zwnj, 'post_name' => "خرید\u{200C}کالا" ) );
$check( 'User-typed slug with ZWNJ', 'خرید-کالا', $slug( $old_zwnj ) );

// 10. Filter switch turns the feature off.
remove_all_filters( 'wp_insert_post_data' );
add_filter( 'seofa_slugs_enabled', '__return_false' );
( new SEOfa\Slugs() )->register();
$check( 'Disabled via filter = WordPress default', 'خاموشروشن', $slug( $insert( "خاموش\u{200C}روشن" ) ) );

file_put_contents( $seofa_results_file, wp_json_encode( $results, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
