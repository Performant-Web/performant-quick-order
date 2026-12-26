<?php
/**
 * The Adder never bypasses WooCommerce (SPEC §6 Must never 3 and 6).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Cart\Adder;
use WP_UnitTestCase;

/**
 * Validation filters run, add_to_cart fires once per line, prices stay.
 */
class NoBypassTest extends WP_UnitTestCase {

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
	 * @return \WC_Product_Simple
	 */
	private function simple(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_regular_price( 10 );
		$product->save();
		return $product;
	}

	/**
	 * A validation filter returning false refuses the line.
	 */
	public function test_validation_filter_can_refuse(): void {
		add_filter( 'woocommerce_add_to_cart_validation', '__return_false' );
		$product = $this->simple();
		$result  = ( new Adder() )->add(
			array(
				'product_id'   => $product->get_id(),
				'variation_id' => 0,
				'variation'    => array(),
			),
			1
		);
		remove_filter( 'woocommerce_add_to_cart_validation', '__return_false' );

		$this->assertFalse( $result['added'] );
		$this->assertSame( '', $result['text'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * One woocommerce_add_to_cart per added line; price untouched.
	 */
	public function test_one_action_per_line_and_price_unchanged(): void {
		$product = $this->simple();
		$line    = array(
			'product_id'   => $product->get_id(),
			'variation_id' => 0,
			'variation'    => array(),
		);
		$price   = wc_get_product( $product->get_id() )->get_price();
		$count   = 0;
		$counter = static function () use ( &$count ) {
			++$count;
		};
		add_action( 'woocommerce_add_to_cart', $counter );
		$adder = new Adder();
		$adder->add( $line, 2 );
		$adder->add( $line, 1 );
		remove_action( 'woocommerce_add_to_cart', $counter );

		$this->assertSame( 2, $count );
		$this->assertSame( $price, wc_get_product( $product->get_id() )->get_price() );
	}
}
