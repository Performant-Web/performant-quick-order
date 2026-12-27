<?php
/**
 * Test-only page cache (SPEC F9 box 2, #68). tests/ never ships (.distignore).
 *
 * tests/e2e/page-cache.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it afterwards. It stands in for a page cache plugin, which the sandbox cannot install,
 * and follows the rule every common cache keeps: on a front-end GET with no query string, it serves
 * a stored copy keyed by the request URI when one exists. Otherwise it stores the page at the end
 * of the request, unless DONOTCACHEPAGE is defined or the status is not 200.
 *
 * It caches logged-in requests too: that is the worst case, a misconfigured cache. Every response
 * carries X-Perfqo-Cache: hit or miss, so the spec can tell what was served.
 *
 * @package Performant\QuickOrder
 */

if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || '' !== ( $_SERVER['QUERY_STRING'] ?? '' ) ) {
	return;
}

$perfqo_cache_uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
$perfqo_cache_dir = WP_CONTENT_DIR . '/perfqo-page-cache';
$perfqo_cache_key = $perfqo_cache_dir . '/' . md5( $perfqo_cache_uri ) . '.html';

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- a test-only cache, served before WordPress has loaded.
if ( is_file( $perfqo_cache_key ) ) {
	header( 'X-Perfqo-Cache: hit' );
	readfile( $perfqo_cache_key );
	exit;
}
// phpcs:enable

header( 'X-Perfqo-Cache: miss' );

ob_start(
	static function ( string $html, int $phase ) use ( $perfqo_cache_dir, $perfqo_cache_key ): string {
		// The final chunk arrives at shutdown, when DONOTCACHEPAGE (set on template_redirect) is known.
		if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) || defined( 'DONOTCACHEPAGE' ) || 200 !== http_response_code() ) {
			return $html;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- a test-only cache store.
		if ( ! is_dir( $perfqo_cache_dir ) ) {
			mkdir( $perfqo_cache_dir, 0777, true );
		}
		file_put_contents( $perfqo_cache_key, $html );
		// phpcs:enable
		return $html;
	}
);
