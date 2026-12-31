<?php
/**
 * Run: php tests/php/run.php — unit tests for SEOfa\Normalizer (normalize, slugs, search) (no WordPress needed).
 *
 * @package SEOfa
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../../SEOFa/includes/class-normalizer.php';
require __DIR__ . '/../../SEOFa/includes/class-keyboard.php';

use SEOfa\Keyboard;
use SEOfa\Normalizer;

$fixture = json_decode( (string) file_get_contents( __DIR__ . '/../fixtures/normalize.json' ), true );
$failed  = 0;
$total   = 0;

foreach ( $fixture['cases'] as $case ) {
	foreach ( array( 'normalize', 'slug_source' ) as $method ) {
		++$total;
		$got = Normalizer::$method( $case['input'] );
		if ( $got !== $case[ $method ] ) {
			++$failed;
			echo 'FAIL ' . $method . '(' . json_encode( $case['input'], JSON_UNESCAPED_UNICODE ) . ') = ' . json_encode( $got, JSON_UNESCAPED_UNICODE ) . ', want ' . json_encode( $case[ $method ], JSON_UNESCAPED_UNICODE ) . "\n";
		}
	}
}

$spellings = array(
	array( true, "دستبند\u{200C}نقره", 'دست بند نقره' ),
	array( true, 'گلابي', ' گلابی ' ),
	array( true, 'سایز ۶', 'سایز6' ),
	array( true, 'MY CU BIC', 'mycubic' ),
	array( true, "طلا\u{00A0}سفید", 'طــلا سفید' ),
	array( false, 'سایز 6 5', 'سایز 65' ),
	array( false, 'C++', 'C' ),
	array( false, 'دستبند نقره', 'دستبندهای نقره' ),
	array( false, 'آرد', 'ارد' ),
);
foreach ( $spellings as list( $want, $a, $b ) ) {
	++$total;
	if ( ( Normalizer::spelling_key( $a ) === Normalizer::spelling_key( $b ) ) !== $want ) {
		++$failed;
		echo 'FAIL spelling_key(' . json_encode( array( $a, $b ), JSON_UNESCAPED_UNICODE ) . ")\n";
	}
}

$search = json_decode( (string) file_get_contents( __DIR__ . '/../fixtures/search.json' ), true );
foreach ( $search['cases'] as $case ) {
	++$total;
	$key  = Normalizer::search_key( $case['input'] );
	$stem = Normalizer::search_stem( $key );
	if ( $key !== $case['search_key'] || $stem !== $case['search_stem'] ) {
		++$failed;
		echo 'FAIL search(' . json_encode( $case['input'], JSON_UNESCAPED_UNICODE ) . ') = ' . json_encode( array( $key, $stem ), JSON_UNESCAPED_UNICODE ) . "\n";
	}
}

$checks = array(
	'has_arabic_script Persian'      => Normalizer::has_arabic_script( 'laptop لپ' ),
	'has_arabic_script Latin'        => ! Normalizer::has_arabic_script( 'laptop 2026' ),
	'needs_slug_fix detects ZWNJ'    => Normalizer::needs_slug_fix( "لپ\u{200C}تاپ" ),
	'needs_slug_fix detects Arabic'  => Normalizer::needs_slug_fix( 'ديجيتال' ),
	'needs_slug_fix ignores clean'   => ! Normalizer::needs_slug_fix( 'لپ-تاپ' ),
	'needs_slug_fix ignores encoded' => ! Normalizer::needs_slug_fix( '%d9%84%d9%be' ),
);
foreach ( $checks as $label => $ok ) {
	++$total;
	if ( ! $ok ) {
		++$failed;
		echo "FAIL $label\n";
	}
}

$keyboard = array(
	'jvhc,'          => 'ترازو',
	'JVHc,'          => 'ترآزو', // Shift+H is «آ».
	';jhf'           => 'کتاب',
	"',ad"           => 'گوشی',
	'g\\ jh\\'       => 'لپ تاپ',
	'gm jhm'         => 'لپ تاپ',
	'هحاخدث'         => 'iphone',
	'مشحفخح ششححمث'  => 'laptop aapple',
	'سشئسعدل'        => 'samsung',
	"لپ\u{200C}تاپ" => 'gmjhm',
	'hp'             => '', // Too short.
	'12345'          => '',
	'iphone گوشی'    => '', // Both alphabets.
	''               => '',
);
foreach ( $keyboard as $typed => $want ) {
	++$total;
	$got = Keyboard::convert( (string) $typed );
	if ( $got !== $want ) {
		++$failed;
		echo "FAIL Keyboard::convert($typed) = $got, want $want\n";
	}
}

foreach ( array(
	array( 'اشپزخانه', 'لوازم آشپز‌خانه', true ),
	array( 'آب', 'کتاب', false ),
	array( 'کتاب', "كـتابِ", true ),
	array( '143', 'عرض ۱۴۳', true ),
	array( '۱۴۳', 'عرض ١٤٣ و 143', true ),
	array( 'لپتاپ', "لپ\u{200C}تاپ", true ),
	array( 'لپتاپ', "لپ\u{00A0}تاپ", true ),
	array( 'مسولیت', 'مسئولیت', false ),
	array( 'c++(x)[1]|a.b\\^$', 'زبان c++(x)[۱]|a.b\\^$', true ),
	array( 'a.b', 'axb', false ),
) as $case ) {
	$checks[ 'pattern ' . $case[0] . ' in ' . $case[1] ] = ( 1 === preg_match( '/' . Normalizer::search_pattern( $case[0] ) . '/iu', $case[1] ) ) === $case[2];
}
foreach ( array( ';jhf', "',ad", 'n,vfdk', 'g\\ jh\\' ) as $typed ) {
	$checks[ "suspicious $typed" ] = Keyboard::is_suspicious( $typed );
}
foreach ( array( 'digital scale', 'red, blue', "men's shoes", 'usb-c', 'کتاب' ) as $typed ) {
	$checks[ "not suspicious $typed" ] = ! Keyboard::is_suspicious( $typed );
}
foreach ( array_slice( $checks, 6 ) as $label => $ok ) {
	++$total;
	if ( ! $ok ) {
		++$failed;
		echo "FAIL $label\n";
	}
}

echo ( $total - $failed ) . "/$total passed\n";
exit( $failed ? 1 : 0 );
