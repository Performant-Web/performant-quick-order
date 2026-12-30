<?php
/**
 * Variations route tests (SPEC F13).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Rest\Variations;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers GET performant-quick-order/v1/variations and Variations::of_parent().
 */
class VariationsTest extends WP_UnitTestCase {

	private const EMPTY_SHAPE = array(
		'variations'  => array(),
		'unorderable' => 0,
		'more'        => false,
	);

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
	 * Save a variable parent with a custom "Size" attribute.
	 *
	 * @param string $sku  SKU.
	 * @param array  $args Optional: status, visibility.
	 * @return \WC_Product_Variable
	 */
	private function parent( string $sku, array $args = array() ): \WC_Product_Variable {
		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Size' );
		$attr->set_options( array( 'Large', 'Small' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$p = new \WC_Product_Variable();
		$p->set_name( 'Parent ' . $sku );
		$p->set_sku( $sku );
		$p->set_attributes( array( $attr ) );
		$p->set_status( $args['status'] ?? 'publish' );
		$p->set_catalog_visibility( $args['visibility'] ?? 'visible' );
		$p->save();
		return $p;
	}

	/**
	 * Save a variation.
	 *
	 * @param int    $parent_id Parent.
	 * @param string $sku       SKU.
	 * @param array  $args      Optional: order, size, price, status, stock.
	 * @return int
	 */
	private function variation( int $parent_id, string $sku, array $args = array() ): int {
		$v = new \WC_Product_Variation();
		$v->set_parent_id( $parent_id );
		$v->set_sku( $sku );
		$v->set_menu_order( $args['order'] ?? 0 );
		$v->set_attributes( array( 'size' => $args['size'] ?? 'Large' ) );
		$v->set_regular_price( $args['price'] ?? '5' );
		$v->set_status( $args['status'] ?? 'publish' );
		$v->set_stock_status( $args['stock'] ?? 'instock' );
		$v->save();
		return $v->get_id();
	}

	/**
	 * Call the route.
	 *
	 * @param string      $sku   SKU.
	 * @param string|null $nonce Nonce; default a valid one.
	 * @return \WP_REST_Response
	 */
	private function get( string $sku, ?string $nonce = null ) {
		$request = new WP_REST_Request( 'GET', '/performant-quick-order/v1/variations' );
		$request->set_param( 'sku', $sku );
		$nonce = $nonce ?? wp_create_nonce( 'wp_rest' );
		if ( '' !== $nonce ) {
			$request->set_header( 'X-WP-Nonce', $nonce );
		}
		return rest_do_request( $request );
	}

	/**
	 * Menu order, attribute text, stock status.
	 */
	public function test_lists_in_menu_order(): void {
		$p    = $this->parent( 'AB-1' );
		$args = array(
			'order' => 2,
			'size'  => 'Small',
		);
		$this->variation( $p->get_id(), 'AB-1-C', $args );
		$args = array(
			'order' => 0,
			'size'  => 'Large',
		);
		$this->variation( $p->get_id(), 'AB-1-A', $args );
		$args = array(
			'order' => 1,
			'size'  => 'Large',
		);
		$this->variation( $p->get_id(), 'AB-1-B', $args );
		$data = $this->get( 'AB-1' )->get_data();
		$this->assertSame( array( 'AB-1-A', 'AB-1-B', 'AB-1-C' ), wp_list_pluck( $data['variations'], 'sku' ) );
		$this->assertSame( 'Small', $data['variations'][2]['attributes'] );
		$this->assertSame( 'instock', $data['variations'][0]['stock_status'] );
		$this->assertSame( 0, $data['unorderable'] );
		$this->assertFalse( $data['more'] );
	}

	/**
	 * A taxonomy attribute shows its term name, in the parent's attribute order.
	 */
	public function test_taxonomy_attribute_uses_term_name(): void {
		$def = array(
			'name' => 'Colour',
			'slug' => 'colour',
		);
		$tax = wc_create_attribute( $def );
		$this->assertNotWPError( $tax );
		register_taxonomy( 'pa_colour', 'product' );
		$term = wp_insert_term( 'Sky Blue', 'pa_colour', array( 'slug' => 'blue' ) );
		$this->assertNotWPError( $term );

		$colour = new \WC_Product_Attribute();
		$colour->set_id( (int) $tax );
		$colour->set_name( 'pa_colour' );
		$colour->set_options( array( (int) $term['term_id'] ) );
		$colour->set_variation( true );
		$size = new \WC_Product_Attribute();
		$size->set_name( 'Size' );
		$size->set_options( array( 'Large' ) );
		$size->set_variation( true );
		$p = new \WC_Product_Variable();
		$p->set_name( 'Mixed' );
		$p->set_sku( 'MX-1' );
		$p->set_attributes( array( $colour, $size ) );
		$p->save();

		$v = new \WC_Product_Variation();
		$v->set_parent_id( $p->get_id() );
		$v->set_sku( 'MX-1-A' );
		$v->set_attributes(
			array(
				'size'      => 'Large',
				'pa_colour' => 'blue',
			)
		);
		$v->set_regular_price( '3' );
		$v->save();

		$data = $this->get( 'MX-1' )->get_data();
		$this->assertSame( 'Sky Blue, Large', $data['variations'][0]['attributes'] );
	}

	/**
	 * Anything but one exact published, visible variable parent is empty.
	 */
	public function test_not_a_parent_is_empty(): void {
		$p = $this->parent( 'AB-1' );
		$this->variation( $p->get_id(), 'AB-1-A' );
		$simple = new \WC_Product_Simple();
		$simple->set_sku( 'SIMPLE-1' );
		$simple->save();
		$draft = $this->parent( 'DR-1', array( 'status' => 'draft' ) );
		$this->variation( $draft->get_id(), 'DR-1-A' );
		$hidden = $this->parent( 'HI-1', array( 'visibility' => 'hidden' ) );
		$this->variation( $hidden->get_id(), 'HI-1-A' );

		foreach ( array( 'AB', 'SIMPLE-1', 'DR-1', 'HI-1', 'NOPE-1' ) as $sku ) {
			$this->assertSame( self::EMPTY_SHAPE, $this->get( $sku )->get_data(), $sku );
		}
	}

	/**
	 * The stock code the route returns is the one WooCommerce holds for each variation.
	 */
	public function test_stock_code_matches_product(): void {
		$p   = $this->parent( 'ST-1' );
		$ids = array();
		foreach ( array( 'instock', 'outofstock', 'onbackorder' ) as $status ) {
			$ids[ $status ] = $this->variation( $p->get_id(), 'ST-1-' . $status, array( 'stock' => $status ) );
		}
		$listed = array_column( $this->get( 'ST-1' )->get_data()['variations'], 'stock_status', 'sku' );
		foreach ( $ids as $status => $id ) {
			$sku = 'ST-1-' . $status;
			$this->assertSame( wc_get_product( $id )->get_stock_status(), $listed[ $sku ], $sku );
			$this->assertSame( $status, $listed[ $sku ], $sku );
		}
	}

	/**
	 * Two parents with one SKU: nothing is guessed.
	 */
	public function test_shared_sku_is_empty(): void {
		$a = $this->parent( 'DUP-1' );
		$this->variation( $a->get_id(), 'DUP-1-A' );
		$b = $this->parent( 'DUP-2' );
		$this->variation( $b->get_id(), 'DUP-2-A' );
		global $wpdb;
		$wpdb->update( $wpdb->wc_product_meta_lookup, array( 'sku' => 'DUP-1' ), array( 'product_id' => $b->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( self::EMPTY_SHAPE, $this->get( 'DUP-1' )->get_data() );
	}

	/**
	 * Variations that would fail are counted, not listed; drafts are neither.
	 */
	public function test_unorderable_counted(): void {
		$p = $this->parent( 'UN-1' );
		$this->variation( $p->get_id(), 'UN-1-OK' );
		$this->variation( $p->get_id(), '' );
		$this->variation( $p->get_id(), 'UN-1-ANY', array( 'size' => '' ) );
		$this->variation( $p->get_id(), 'UN-1-FREE', array( 'price' => '' ) );
		$this->variation( $p->get_id(), 'UN-1-DRAFT', array( 'status' => 'private' ) );
		$data = $this->get( 'UN-1' )->get_data();
		$this->assertSame( array( 'UN-1-OK' ), wp_list_pluck( $data['variations'], 'sku' ) );
		$this->assertSame( 3, $data['unorderable'] );
	}

	/**
	 * Only unorderable variations: still counted.
	 */
	public function test_unorderable_counted_when_none_listed(): void {
		$p = $this->parent( 'ZZ-1' );
		$this->variation( $p->get_id(), 'ZZ-1-FREE', array( 'price' => '' ) );
		$data = $this->get( 'ZZ-1' )->get_data();
		$this->assertSame( array(), $data['variations'] );
		$this->assertSame( 1, $data['unorderable'] );
	}

	/**
	 * The limit and its filter clamp.
	 */
	public function test_limit(): void {
		$p = $this->parent( 'BIG-1' );
		for ( $i = 0; $i < 55; $i++ ) {
			$this->variation( $p->get_id(), sprintf( 'BIG-1-%02d', $i ), array( 'order' => $i ) );
		}
		$data = $this->get( 'BIG-1' )->get_data();
		$this->assertCount( 50, $data['variations'] );
		$this->assertTrue( $data['more'] );

		add_filter( 'perfqo_max_variations', static fn() => 500 );
		$this->assertSame( 100, Variations::max() );
		remove_all_filters( 'perfqo_max_variations' );
		add_filter( 'perfqo_max_variations', static fn() => 5 );
		$this->assertSame( 5, Variations::max() );
		$this->assertCount( 5, $this->get( 'BIG-1' )->get_data()['variations'] );
		remove_all_filters( 'perfqo_max_variations' );
	}

	/**
	 * Nonce and access.
	 */
	public function test_permissions(): void {
		$this->assertSame( 403, $this->get( 'AB-1', '' )->get_status() );
		$this->assertSame( 200, $this->get( 'AB-1' )->get_status() );
		update_option( 'perfqo_logged_in_only', 'yes' );
		wp_set_current_user( 0 );
		$this->assertSame( 403, $this->get( 'AB-1' )->get_status() );
	}

	/**
	 * Query budget: 0, at most 2, and 1 for of_parent().
	 */
	public function test_query_budget(): void {
		global $wpdb;
		$p = $this->parent( 'QB-1' );
		$this->variation( $p->get_id(), 'QB-1-A' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache.
		$nonce = wp_create_nonce( 'wp_rest' );

		$before = $wpdb->num_queries;
		$this->get( 'Q', $nonce );
		$this->assertSame( 0, $wpdb->num_queries - $before );

		$before = $wpdb->num_queries;
		$this->get( 'QB-1', $nonce );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before );

		$before = $wpdb->num_queries;
		Variations::of_parent( $p->get_id(), 50 );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	/**
	 * WooCommerce's "Hide out of stock items" ticked: out-of-stock variations are not listed and not counted as
	 * unorderable, the no-JavaScript reader follows the same rule, and it stays one query. Unticked: listed as before.
	 */
	public function test_hides_out_of_stock_variations_when_store_hides_them(): void {
		global $wpdb;
		$p = $this->parent( 'HV-1' );
		$this->variation( $p->get_id(), 'HV-1-IN', array( 'order' => 1 ) );
		$this->variation(
			$p->get_id(),
			'HV-1-OUT',
			array(
				'order' => 2,
				'stock' => 'outofstock',
			)
		);
		$this->variation(
			$p->get_id(),
			'',
			array(
				'order' => 3,
				'stock' => 'outofstock',
			)
		);
		$this->variation(
			$p->get_id(),
			'HV-1-BACK',
			array(
				'order' => 4,
				'stock' => 'onbackorder',
			)
		);

		update_option( 'woocommerce_hide_out_of_stock_items', 'yes' );
		$data = $this->get( 'HV-1' )->get_data();
		$this->assertSame( array( 'HV-1-IN', 'HV-1-BACK' ), wp_list_pluck( $data['variations'], 'sku' ) );
		$this->assertSame( 0, $data['unorderable'] );

		$before = $wpdb->num_queries;
		$hint   = Variations::of_parent( $p->get_id(), 50 );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( array( 'HV-1-IN', 'HV-1-BACK' ), wp_list_pluck( $hint['variations'], 'sku' ) );

		update_option( 'woocommerce_hide_out_of_stock_items', 'no' );
		$data = $this->get( 'HV-1' )->get_data();
		$this->assertSame( array( 'HV-1-IN', 'HV-1-OUT', 'HV-1-BACK' ), wp_list_pluck( $data['variations'], 'sku' ) );
		$this->assertSame( 'outofstock', $data['variations'][1]['stock_status'] );
		$this->assertSame( 1, $data['unorderable'] );
	}
}
