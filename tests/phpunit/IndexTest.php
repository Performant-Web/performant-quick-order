<?php
/**
 * Index tests (SPEC §15 questions 4 and 8).
 *
 * Proves, on whichever WooCommerce release the suite runs on, that the two
 * indexes the lookups rely on exist. Runs in CI on the oldest and newest
 * supported releases, so the answer stays true when WooCommerce changes.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use WP_UnitTestCase;

/**
 * Covers the index assumptions behind Rest\SkuSearch and Rest\Variations.
 */
final class IndexTest extends WP_UnitTestCase {

	/**
	 * Needs WooCommerce; its lookup table exists only with WooCommerce.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	/**
	 * The SKU prefix search reads wc_product_meta_lookup.sku through an index.
	 */
	public function test_lookup_table_has_index_starting_with_sku(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'wc_product_meta_lookup';

		$this->assertTrue(
			$this->has_index_starting_with( $table, 'sku' ),
			"No index on {$table} starts with the sku column."
		);
	}

	/**
	 * The Global Unique ID search reads wc_product_meta_lookup.global_unique_id through an index.
	 */
	public function test_lookup_table_has_index_starting_with_global_unique_id(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'wc_product_meta_lookup';

		$this->assertTrue(
			$this->has_index_starting_with( $table, 'global_unique_id' ),
			"No index on {$table} starts with the global_unique_id column."
		);
	}

	/**
	 * The variations of a parent are found by post_parent on the posts table.
	 */
	public function test_posts_table_has_index_starting_with_post_parent(): void {
		global $wpdb;

		$this->assertTrue(
			$this->has_index_starting_with( $wpdb->posts, 'post_parent' ),
			"No index on {$wpdb->posts} starts with the post_parent column."
		);
	}

	/**
	 * True when some index on the table has the column as its first key part.
	 *
	 * @param string $table  Table name, from $wpdb only (never user input).
	 * @param string $column Column name.
	 * @return bool
	 */
	private function has_index_starting_with( string $table, string $column ): bool {
		global $wpdb;
		// SHOW INDEX cannot take a placeholder for the table name; the name comes from $wpdb.
		$rows = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $rows as $row ) {
			if ( 1 === (int) $row['Seq_in_index'] && $column === $row['Column_name'] ) {
				return true;
			}
		}
		return false;
	}
}
