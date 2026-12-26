<?php
/**
 * Resolver tests (SPEC F5).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Lines\Resolver;
use WP_UnitTestCase;

/**
 * Covers Resolver::resolve().
 */
class ResolverTest extends WP_UnitTestCase {

	/**
	 * WooCommerce's tests need WooCommerce.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	/**
	 * A variable product with two size variations (SKUs given), saved.
	 *
	 * @param string $sku_one First variation's SKU.
	 * @param string $sku_two Second variation's SKU.
	 * @return \WC_Product_Variable
	 */
	private function variable( string $sku_one, string $sku_two = '' ): \WC_Product_Variable {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		foreach ( array(
			'S' => $sku_one,
			'M' => $sku_two,
		) as $size => $sku ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( 10 );
			if ( '' !== $sku ) {
				$variation->set_sku( $sku );
			}
			$variation->save();
		}
		\WC_Product_Variable::sync( $parent->get_id() );
		return wc_get_product( $parent->get_id() );
	}

	/**
	 * Resolve helper.
	 *
	 * @param string $sku SKU.
	 * @return array
	 */
	private function resolve( string $sku ): array {
		return ( new Resolver() )->resolve( $sku );
	}

	/**
	 * A simple product with a SKU.
	 *
	 * @param string $sku  SKU.
	 * @param array  $args Extra setters.
	 * @return \WC_Product_Simple
	 */
	private function simple( string $sku, array $args = array() ) {
		$product = new \WC_Product_Simple();
		$product->set_sku( $sku );
		$product->set_regular_price( 10 );
		foreach ( $args as $setter => $value ) {
			$product->$setter( $value );
		}
		$product->save();
		return $product;
	}

	public function test_simple_sku_resolves_and_is_trimmed() {
		$product  = $this->simple( 'SKU-1' );
		$expected = array(
			'product_id'   => $product->get_id(),
			'variation_id' => 0,
			'variation'    => array(),
		);
		$this->assertSame( $expected, $this->resolve( 'SKU-1' ) );
		$this->assertSame( $expected, $this->resolve( '  SKU-1  ' ) );
	}

	public function test_unknown_sku_is_not_found() {
		$this->assertSame( array( 'error' => 'not_found' ), $this->resolve( 'NOPE' ) );
	}

	public function test_variation_resolves_with_attributes() {
		$parent    = $this->variable( 'VAR-1' );
		$variation = wc_get_product( $parent->get_children()[0] );

		$result = $this->resolve( 'VAR-1' );
		$this->assertSame( $parent->get_id(), $result['product_id'] );
		$this->assertSame( $variation->get_id(), $result['variation_id'] );
		$this->assertSame( $variation->get_variation_attributes(), $result['variation'] );
		$this->assertNotEmpty( $result['variation'] );
	}

	public function test_variable_parent_is_refused() {
		$parent = $this->variable( '' );
		$parent->set_sku( 'PARENT-1' );
		$parent->save();
		$this->assertSame( array( 'error' => 'variable_parent' ), $this->resolve( 'PARENT-1' ) );
	}

	public function test_any_attribute_needs_choice() {
		$parent    = $this->variable( 'VAR-ANY' );
		$variation = wc_get_product( $parent->get_children()[0] );
		$variation->set_attributes( array( 'size' => '' ) );
		$variation->save();
		$this->assertSame( array( 'error' => 'needs_choice' ), $this->resolve( 'VAR-ANY' ) );
	}

	public function test_variation_of_draft_parent_is_not_found() {
		$parent    = $this->variable( 'VAR-D' );
		$variation = wc_get_product( $parent->get_children()[0] );
		$parent->set_status( 'draft' );
		$parent->save();
		$this->assertSame( array( 'error' => 'not_found' ), $this->resolve( 'VAR-D' ) );
	}

	public function test_variation_of_unpurchasable_parent() {
		$parent    = $this->variable( 'VAR-NP' );
		$variation = wc_get_product( $parent->get_children()[0] );
		add_filter( 'woocommerce_is_purchasable', '__return_false' );
		$result = $this->resolve( 'VAR-NP' );
		remove_filter( 'woocommerce_is_purchasable', '__return_false' );
		$this->assertSame( array( 'error' => 'not_purchasable' ), $result );
	}

	public function test_grouped_and_external_are_not_orderable() {
		$grouped = new \WC_Product_Grouped();
		$grouped->set_sku( 'GRP-1' );
		$grouped->save();
		$external = new \WC_Product_External();
		$external->set_sku( 'EXT-1' );
		$external->save();
		$this->assertSame( array( 'error' => 'not_orderable' ), $this->resolve( 'GRP-1' ) );
		$this->assertSame( array( 'error' => 'not_orderable' ), $this->resolve( 'EXT-1' ) );
	}

	public function test_non_public_products_are_not_found() {
		$this->simple( 'DRAFT-1', array( 'set_status' => 'draft' ) );
		$this->simple( 'PRIV-1', array( 'set_status' => 'private' ) );
		$this->simple( 'HID-1', array( 'set_catalog_visibility' => 'hidden' ) );
		foreach ( array( 'DRAFT-1', 'PRIV-1', 'HID-1' ) as $sku ) {
			$this->assertSame( array( 'error' => 'not_found' ), $this->resolve( $sku ), $sku );
		}
	}

	public function test_shop_only_resolves() {
		$product = $this->simple( 'SHOP-1', array( 'set_catalog_visibility' => 'catalog' ) );
		$this->assertSame( $product->get_id(), $this->resolve( 'SHOP-1' )['product_id'] );
	}

	public function test_shared_sku_is_ambiguous() {
		global $wpdb;
		$first  = $this->simple( 'DUP-1' );
		$second = $this->simple( 'DUP-2' );
		// Imports can write the lookup table directly; so does this test.
		$wpdb->update( $wpdb->wc_product_meta_lookup, array( 'sku' => 'DUP-1' ), array( 'product_id' => $second->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'error' => 'ambiguous' ), $this->resolve( 'DUP-1' ) );
		$this->assertNotSame( $first->get_id(), $second->get_id() );
	}

	public function test_filter_id_wins_over_lookup() {
		$this->simple( 'LOOK-1' );
		$other  = $this->simple( 'OTHER-1' );
		$cb     = static fn() => $other->get_id();
		add_filter( 'perfqo_resolve_sku', $cb );
		$result = $this->resolve( 'LOOK-1' );
		remove_filter( 'perfqo_resolve_sku', $cb );
		$this->assertSame( $other->get_id(), $result['product_id'] );
	}

	/**
	 * SPEC §10. A cold cache costs: the lookup, the post, its meta and the type and
	 * visibility terms; a variation loads its parent too. Options reloaded after the flush are WooCommerce's own and not counted.
	 */
	public function test_query_budget() {
		$this->simple( 'BUD-1' );
		$this->variable( 'BUD-V' );

		$budgets = array(
			'BUD-1' => 6,
			'BUD-V' => 12,
		);
		foreach ( $budgets as $sku => $budget ) {
			$count   = 0;
			$counter = static function ( $query ) use ( &$count ) {
				if ( false === strpos( $query, '_options' ) ) {
					++$count;
				}
				return $query;
			};
			wp_cache_flush();
			add_filter( 'query', $counter );
			$this->resolve( $sku );
			remove_filter( 'query', $counter );
			$this->assertLessThanOrEqual( $budget, $count, $sku );
		}
	}
}
