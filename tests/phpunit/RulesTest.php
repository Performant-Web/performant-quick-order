<?php
/**
 * Stock and Quantity Rules tests (SPEC F8).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Cart\Adder;
use WP_UnitTestCase;

/**
 * Refusals come from WooCommerce and from woocommerce_add_to_cart_validation.
 */
class RulesTest extends WP_UnitTestCase {

	/**
	 * Needs WooCommerce and a cart.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	/**
	 * A saved simple product.
	 *
	 * @param array $props Setters, name => value.
	 * @return \WC_Product_Simple
	 */
	private function simple( array $props = array() ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_regular_price( 10 );
		foreach ( $props as $name => $value ) {
			$product->{"set_$name"}( $value );
		}
		$product->save();
		return $product;
	}

	/**
	 * Resolver-shaped line.
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	private function line( \WC_Product $product ): array {
		return array(
			'product_id'   => $product->get_id(),
			'variation_id' => 0,
			'variation'    => array(),
		);
	}

	/**
	 * More than the stock, backorders off.
	 */
	public function test_more_than_stock_is_refused(): void {
		$product = $this->simple(
			array(
				'manage_stock'   => true,
				'stock_quantity' => 4,
				'backorders'     => 'no',
			)
		);
		$result  = ( new Adder() )->add( $this->line( $product ), 6 );
		$this->assertFalse( $result['added'] );
		$this->assertNotSame( '', $result['text'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * A stand-in for Performant Quantity Rules: minimum of 6.
	 */
	public function test_minimum_quantity_filter_refuses(): void {
		$stand_in = static function ( $passed, $product_id, $quantity ) {
			if ( $quantity < 6 ) {
				wc_add_notice( 'Minimum quantity is 6.', 'error' );
				return false;
			}
			return $passed;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $stand_in, 10, 3 );
		$product = $this->simple();
		$result  = ( new Adder() )->add( $this->line( $product ), 3 );
		remove_filter( 'woocommerce_add_to_cart_validation', $stand_in, 10 );

		$this->assertFalse( $result['added'] );
		$this->assertSame( 'Minimum quantity is 6.', $result['text'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * A sold-individually product already in the cart.
	 */
	public function test_sold_individually_already_in_cart_is_refused(): void {
		$product = $this->simple( array( 'sold_individually' => true ) );
		$adder   = new Adder();
		$this->assertTrue( $adder->add( $this->line( $product ), 1 )['added'] );
		$result = $adder->add( $this->line( $product ), 1 );
		$this->assertFalse( $result['added'] );
		$this->assertNotSame( '', $result['text'] );
		$this->assertSame( 1, array_values( WC()->cart->get_cart() )[0]['quantity'] );
	}
}
