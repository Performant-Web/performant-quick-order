<?php
/**
 * Test-only: the 50,000-product catalog of SPEC §10 for tests/e2e/request-times.spec.ts (#87).
 * tests/ never ships (.distignore).
 *
 * `wp eval-file <this file>` seeds it: 50,000 published simple products with SKUs PERF-00001 …
 * PERF-50000, written straight to wp_posts, wc_product_meta_lookup and the `simple` product_type term
 * in batched multi-row INSERTs (WooCommerce's classes would take far too long for 50,000), plus one
 * real variable parent PERF-VAR with 50 variations PERF-VAR-01 … PERF-VAR-50, each with a SKU and a
 * price, made through WooCommerce's classes. It removes any earlier copy first.
 *
 * `wp eval-file <this file> remove` deletes exactly those rows, by the PERF- SKU prefix, and prints
 * how many PERF- SKUs are left (0).
 *
 * @package Performant\QuickOrder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only fixture.

const PERFQO_CATALOG_SIZE   = 50000;
const PERFQO_CATALOG_BATCH  = 1000;
const PERFQO_CATALOG_PREFIX = 'PERF-';
const PERFQO_CATALOG_SLUG   = 'perf-catalog-';
const PERFQO_VARIATIONS     = 50;

/**
 * The term_taxonomy_id of a product_type term.
 *
 * @param string $slug The type: simple, variable.
 */
function perfqo_catalog_type_tt( string $slug ): int {
	$term = get_term_by( 'slug', $slug, 'product_type' );
	return $term ? (int) $term->term_taxonomy_id : 0;
}

/**
 * The bulk products: posts, then their lookup rows and product type, one batch at a time.
 */
function perfqo_catalog_seed_bulk(): void {
	global $wpdb;
	$now    = current_time( 'mysql' );
	$now_gm = current_time( 'mysql', true );
	$simple = perfqo_catalog_type_tt( 'simple' );
	for ( $start = 1; $start <= PERFQO_CATALOG_SIZE; $start += PERFQO_CATALOG_BATCH ) {
		$values = array();
		for ( $n = $start; $n < $start + PERFQO_CATALOG_BATCH && $n <= PERFQO_CATALOG_SIZE; $n++ ) {
			$number   = sprintf( '%05d', $n );
			$values[] = $wpdb->prepare(
				"( 1, %s, %s, '', %s, '', 'publish', 'closed', 'closed', %s, '', '', %s, %s, '', 'product' )",
				$now,
				$now_gm,
				'Perf product ' . $number,
				PERFQO_CATALOG_SLUG . $number,
				$now,
				$now_gm
			);
		}
		$wpdb->query(
			"INSERT INTO {$wpdb->posts} ( post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt,
				post_status, comment_status, ping_status, post_name, to_ping, pinged, post_modified, post_modified_gmt,
				post_content_filtered, post_type ) VALUES " . implode( ',', $values )
		);
	}

	$batch = $wpdb->prepare(
		"FROM {$wpdb->posts} WHERE post_type = 'product' AND post_name LIKE %s",
		$wpdb->esc_like( PERFQO_CATALOG_SLUG ) . '%'
	);
	$wpdb->query(
		"INSERT INTO {$wpdb->wc_product_meta_lookup} ( product_id, sku, `virtual`, downloadable, min_price, max_price,
			onsale, stock_quantity, stock_status, rating_count, average_rating, total_sales, tax_status, tax_class )
		SELECT ID, CONCAT( '" . PERFQO_CATALOG_PREFIX . "', RIGHT( post_name, 5 ) ), 0, 0, 5, 5, 0, NULL, 'instock', 0, 0, 0, 'taxable', '' $batch"
	);
	$wpdb->query( "INSERT INTO {$wpdb->term_relationships} ( object_id, term_taxonomy_id, term_order ) SELECT ID, $simple, 0 $batch" );
	wp_update_term_count_now( array( $simple ), 'product_type' );
}

/**
 * The variable parent PERF-VAR and its 50 variations, through WooCommerce's classes.
 */
function perfqo_catalog_seed_variable(): void {
	$options = array();
	for ( $n = 1; $n <= PERFQO_VARIATIONS; $n++ ) {
		$options[] = sprintf( 'S%02d', $n );
	}
	$attribute = new WC_Product_Attribute();
	$attribute->set_name( 'size' );
	$attribute->set_options( $options );
	$attribute->set_visible( true );
	$attribute->set_variation( true );

	$parent = new WC_Product_Variable();
	$parent->set_name( 'Perf variable' );
	$parent->set_sku( PERFQO_CATALOG_PREFIX . 'VAR' );
	$parent->set_status( 'publish' );
	$parent->set_attributes( array( $attribute ) );
	$parent_id = $parent->save();

	foreach ( $options as $n => $size ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_attributes( array( 'size' => $size ) );
		$variation->set_sku( sprintf( '%sVAR-%02d', PERFQO_CATALOG_PREFIX, $n + 1 ) );
		$variation->set_regular_price( '5' );
		$variation->set_status( 'publish' );
		$variation->save();
	}
	WC_Product_Variable::sync( $parent_id );
}

/**
 * Delete every product with a PERF- SKU: the variable parent through WooCommerce (its variations go
 * with it), the bulk rows directly.
 */
function perfqo_catalog_remove(): void {
	global $wpdb;
	$parent = wc_get_product( wc_get_product_id_by_sku( PERFQO_CATALOG_PREFIX . 'VAR' ) );
	if ( $parent ) {
		$parent->delete( true );
	}
	$ids = "SELECT product_id FROM {$wpdb->wc_product_meta_lookup} WHERE sku LIKE '" . esc_sql( $wpdb->esc_like( PERFQO_CATALOG_PREFIX ) ) . "%'";
	$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ( $ids )" );
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ( $ids )" );
	$wpdb->query( "DELETE p FROM {$wpdb->posts} p INNER JOIN {$wpdb->wc_product_meta_lookup} l ON l.product_id = p.ID WHERE l.sku LIKE '" . esc_sql( $wpdb->esc_like( PERFQO_CATALOG_PREFIX ) ) . "%'" );
	$wpdb->query( "DELETE FROM {$wpdb->wc_product_meta_lookup} WHERE sku LIKE '" . esc_sql( $wpdb->esc_like( PERFQO_CATALOG_PREFIX ) ) . "%'" );
	wp_update_term_count_now( array_filter( array( perfqo_catalog_type_tt( 'simple' ), perfqo_catalog_type_tt( 'variable' ) ) ), 'product_type' );
	wp_cache_flush();
}

/**
 * How many PERF- SKUs the lookup table holds.
 */
function perfqo_catalog_count(): int {
	global $wpdb;
	return (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->wc_product_meta_lookup} WHERE sku LIKE %s", $wpdb->esc_like( PERFQO_CATALOG_PREFIX ) . '%' )
	);
}

perfqo_catalog_remove();
if ( ! in_array( 'remove', (array) ( $args ?? array() ), true ) ) {
	perfqo_catalog_seed_bulk();
	perfqo_catalog_seed_variable();
	wp_cache_flush();
}
echo (int) perfqo_catalog_count();
