<?php
/**
 * Run: php tests/php/run.php — unit tests for SEOfa\Normalizer (no WordPress needed).
 *
 * @package SEOfa
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../../includes/class-normalizer.php';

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

$checks = array(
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

echo ( $total - $failed ) . "/$total passed\n";
exit( $failed ? 1 : 0 );
