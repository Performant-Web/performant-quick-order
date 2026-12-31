<?php
/**
 * The suggestion label and its filter perfqo_suggestion_label (SPEC §9, #118).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers the label key of each suggestion from GET performant-quick-order/v1/sku.
 */
class SkuSearchLabelTest extends WP_UnitTestCase {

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
	 * Drop the filters a test added.
	 */
	public function tear_down() {
		remove_all_filters( 'perfqo_suggestion_label' );
		parent::tear_down();
	}

	/**
	 * Save a simple product with the title "Item {sku}".
	 *
	 * @param string $sku SKU.
	 * @return \WC_Product_Simple
	 */
	private function simple( string $sku ): \WC_Product_Simple {
		$p = new \WC_Product_Simple();
		$p->set_name( 'Item ' . $sku );
		$p->set_sku( $sku );
		$p->save();
		return $p;
	}

	/**
	 * Run a search with a valid nonce.
	 *
	 * @param string $q Query.
	 * @return \WP_REST_Response
	 */
	private function search( string $q ) {
		$request = new WP_REST_Request( 'GET', '/performant-quick-order/v1/sku' );
		$request->set_param( 'q', $q );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		return rest_do_request( $request );
	}

	/**
	 * With no filter, the label is "SKU — name", as the list showed before.
	 */
	public function test_default_label_is_sku_dash_name(): void {
		$this->simple( 'LB-1' );
		$data = $this->search( 'LB-1' )->get_data();
		$this->assertSame( 'LB-1 — Item LB-1', $data[0]['label'] );
	}

	/**
	 * A filter's markup is stripped: the label is text, never HTML.
	 */
	public function test_filter_label_has_its_tags_stripped(): void {
		add_filter(
			'perfqo_suggestion_label',
			static fn( $label, $sku ) => '<b>X</b> ' . $sku,
			10,
			2
		);
		$this->simple( 'LB-2' );
		$data = $this->search( 'LB-2' )->get_data();
		$this->assertSame( 'X LB-2', $data[0]['label'] );
	}

	/**
	 * An empty label from the filter falls back to "SKU — name".
	 */
	public function test_empty_filter_label_falls_back(): void {
		add_filter( 'perfqo_suggestion_label', static fn() => '', 10, 2 );
		$this->simple( 'LB-3' );
		$data = $this->search( 'LB-3' )->get_data();
		$this->assertSame( 'LB-3 — Item LB-3', $data[0]['label'] );
	}

	/**
	 * The filter gets the SKU, the name and the product ID.
	 */
	public function test_filter_gets_sku_name_and_product_id(): void {
		$seen = array();
		add_filter(
			'perfqo_suggestion_label',
			static function ( $label, $sku, $name, $product_id ) use ( &$seen ) {
				$seen = array( $sku, $name, $product_id );
				return $label;
			},
			10,
			4
		);
		$p = $this->simple( 'LB-4' );
		$this->search( 'LB-4' );
		$this->assertSame( array( 'LB-4', 'Item LB-4', $p->get_id() ), $seen );
	}

	/**
	 * Still one query with the filter on.
	 */
	public function test_one_query_with_filter(): void {
		global $wpdb;
		add_filter( 'perfqo_suggestion_label', static fn( $label ) => $label, 10, 4 );
		$this->simple( 'LB-5' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache.
		$nonce   = wp_create_nonce( 'wp_rest' );
		$before  = $wpdb->num_queries;
		$request = new WP_REST_Request( 'GET', '/performant-quick-order/v1/sku' );
		$request->set_param( 'q', 'LB-5' );
		$request->set_header( 'X-WP-Nonce', $nonce );
		rest_do_request( $request );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}
}
