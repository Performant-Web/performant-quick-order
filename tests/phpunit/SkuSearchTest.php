<?php
/**
 * SkuSearch tests (SPEC F3).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers GET performant-quick-order/v1/sku.
 */
class SkuSearchTest extends WP_UnitTestCase {

	/**
	 * Needs WooCommerce; registers routes.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Save a simple product.
	 *
	 * @param string $sku    SKU.
	 * @param array  $args   Optional: status, visibility.
	 * @return \WC_Product_Simple
	 */
	private function simple( string $sku, array $args = array() ): \WC_Product_Simple {
		$p = new \WC_Product_Simple();
		$p->set_name( 'Item ' . $sku );
		$p->set_sku( $sku );
		$p->set_status( $args['status'] ?? 'publish' );
		$p->set_catalog_visibility( $args['visibility'] ?? 'visible' );
		$p->save();
		return $p;
	}

	/**
	 * Run a search.
	 *
	 * @param string      $q     Query.
	 * @param string|null $nonce Nonce header; default a valid one.
	 * @return \WP_REST_Response
	 */
	private function search( string $q, ?string $nonce = null ) {
		$request = new WP_REST_Request( 'GET', '/performant-quick-order/v1/sku' );
		$request->set_param( 'q', $q );
		$nonce = $nonce ?? wp_create_nonce( 'wp_rest' );
		if ( '' !== $nonce ) {
			$request->set_header( 'X-WP-Nonce', $nonce );
		}
		return rest_do_request( $request );
	}

	/**
	 * Prefix search: 10 items, ascending, no other prefix.
	 */
	public function test_prefix_limit_and_order(): void {
		foreach ( array( 'AB-1', 'AB-10', 'AB-11', 'AB-12', 'AB-13', 'AB-14', 'AB-15', 'AB-16', 'AB-17', 'AB-18', 'AB-19', 'AB-2', 'XY-1' ) as $sku ) {
			$this->simple( $sku );
		}
		$data = $this->search( 'AB-1' )->get_data();
		$this->assertCount( 10, $data );
		$skus   = wp_list_pluck( $data, 'sku' );
		$sorted = $skus;
		sort( $sorted, SORT_STRING );
		$this->assertSame( $sorted, $skus );
		$this->assertSame( 'AB-1', $skus[0] );
		$this->assertNotContains( 'XY-1', $skus );
		$this->assertSame( 'simple', $data[0]['type'] );
	}

	/**
	 * Short q: empty, no query.
	 */
	public function test_short_query_runs_no_query(): void {
		global $wpdb;
		$this->simple( 'AB-1' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache; the search itself is what is counted.
		wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), $this->search( 'A' )->get_data() );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/**
	 * The minimum counts characters, not bytes: one 2-byte character is still short.
	 */
	public function test_minimum_counts_characters_not_bytes(): void {
		global $wpdb;
		$this->simple( 'AB-1' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache.
		$nonce  = wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), $this->search( "\u{00e9}", $nonce )->get_data() );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/**
	 * Only orderable, visible products.
	 */
	public function test_leaves_out_unorderable(): void {
		$this->simple( 'Q-DRAFT', array( 'status' => 'draft' ) );
		$this->simple( 'Q-PRIV', array( 'status' => 'private' ) );
		$this->simple( 'Q-HID', array( 'visibility' => 'hidden' ) );
		$this->simple( 'Q-SEARCH', array( 'visibility' => 'search' ) );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Parent' );
		$parent->set_sku( 'Q-PARENT' );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_sku( 'Q-VAR' );
		$variation->save();

		$skus = array();
		foreach ( $this->search( 'Q-' )->get_data() as $item ) {
			$skus[ $item['sku'] ] = $item['type'];
		}
		$this->assertSame(
			array(
				'Q-SEARCH' => 'simple',
				'Q-VAR'    => 'variation',
			),
			$skus
		);
		$this->assertSame( 'Q-VAR', $this->search( 'Q-VAR' )->get_data()[0]['sku'] );
	}

	/**
	 * Nonce required.
	 */
	public function test_nonce_required(): void {
		$this->assertSame( 403, $this->search( 'AB', '' )->get_status() );
		$this->assertSame( 403, $this->search( 'AB', wp_create_nonce( 'other' ) )->get_status() );
		$this->assertSame( 200, $this->search( 'AB' )->get_status() );
	}

	/**
	 * Logged-in-only gate.
	 */
	public function test_logged_in_only(): void {
		update_option( 'perfqo_logged_in_only', 'yes' );
		wp_set_current_user( 0 );
		$this->assertSame( 403, $this->search( 'AB' )->get_status() );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 200, $this->search( 'AB' )->get_status() );
	}

	/**
	 * One query, and the length bound.
	 */
	public function test_one_query_and_max_length(): void {
		global $wpdb;
		$this->simple( 'ONE-1' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache.
		$nonce  = wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->search( 'ONE', $nonce );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( 400, $this->search( str_repeat( 'a', 101 ) )->get_status() );
	}
}
