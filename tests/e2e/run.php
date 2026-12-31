<?php
/**
 * End-to-end tests inside a real WordPress with SEOfa active.
 *
 * WordPress Playground (SQLite): tests/e2e/blueprint.json sets $seofa_results_file and requires this file.
 * MySQL (CI):                    wp eval-file tests/e2e/run.php
 *
 * Each check is [ name, expected, got, pass ]. Failures make WP-CLI exit with an error.
 *
 * @package SEOfa
 */

$seofa_results = array();
$check         = static function ( $name, $expected, $got ) use ( &$seofa_results ) {
	$seofa_results[] = array( $name, $expected, $got, $expected === $got );
};

require __DIR__ . '/search.php';
require __DIR__ . '/site.php';
require __DIR__ . '/terms.php';
require __DIR__ . '/duplicates.php';
require __DIR__ . '/images.php';
require __DIR__ . '/links.php';
require __DIR__ . '/slugs.php'; // Last: it re-registers the slug filter.

$seofa_failed = array_filter(
	$seofa_results,
	static function ( $r ) {
		return ! $r[3];
	}
);

if ( ! empty( $seofa_results_file ) ) {
	file_put_contents( $seofa_results_file, wp_json_encode( $seofa_results, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
}
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	foreach ( $seofa_results as $r ) {
		WP_CLI::log( ( $r[3] ? 'PASS ' : 'FAIL ' ) . $r[0] . ( $r[3] ? '' : ' — want ' . wp_json_encode( $r[1], JSON_UNESCAPED_UNICODE ) . ', got ' . wp_json_encode( $r[2], JSON_UNESCAPED_UNICODE ) ) );
	}
	$seofa_passed = count( $seofa_results ) - count( $seofa_failed );
	if ( $seofa_failed ) {
		WP_CLI::error( $seofa_passed . '/' . count( $seofa_results ) . ' passed' );
	}
	WP_CLI::success( $seofa_passed . '/' . count( $seofa_results ) . ' passed' );
}
