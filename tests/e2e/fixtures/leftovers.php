<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\QuickOrder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfqo_like  = '%' . $wpdb->esc_like( 'perfqo' ) . '%';
$perfqo_found = array();
$perfqo_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfqo_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfqo_found[] = $where . ':' . $name;
	}
};

$perfqo_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfqo_sites as $perfqo_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfqo_site );
	}
	$perfqo_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfqo_like ) );
	$perfqo_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfqo_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfqo_hooks ) {
		foreach ( array_keys( (array) $perfqo_hooks ) as $perfqo_hook ) {
			if ( false !== strpos( (string) $perfqo_hook, 'perfqo' ) ) {
				$perfqo_found[] = 'cron:' . $perfqo_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfqo_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfqo' ) . '%' ) );
	$perfqo_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfqo_groups ) ) ) ) {
		$perfqo_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfqo_groups} WHERE slug LIKE %s", $perfqo_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfqo_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfqo_like ) );
}
$perfqo_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfqo_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfqo*' ) as $perfqo_path ) {
	$perfqo_found[] = 'uploads:' . basename( (string) $perfqo_path );
}

$perfqo_found = array_values( array_unique( $perfqo_found ) );
sort( $perfqo_found );
echo wp_json_encode( $perfqo_found );
