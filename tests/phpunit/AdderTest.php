<?php
/**
 * Adder tests (SPEC F2).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Cart\Adder;
use WP_UnitTestCase;

/**
 * Covers Adder::add().
 */
class AdderTest extends WP_UnitTestCase {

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
	 * Resolver-shaped line for a product.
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
	 * A saved simple product.
	 *
	 * @param array $props Extra setters, name => value.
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
	 * Quantity in the cart for a product.
	 *
	 * @param int $id Product id.
	 * @return int
	 */
	private function in_cart( int $id ): int {
		$total = 0;
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === $id ) {
				$total += (int) $item['quantity'];
			}
		}
		return $total;
	}

	/**
	 * A simple product is added.
	 */
	public function test_simple_product_is_added(): void {
		$product = $this->simple();
		$result  = ( new Adder() )->add( $this->line( $product ), 3 );
		$this->assertTrue( $result['added'] );
		$this->assertSame( 3, $this->in_cart( $product->get_id() ) );
	}

	/**
	 * A variation is added with its attributes.
	 */
	public function test_variation_is_added_with_attributes(): void {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( 10 );
		$variation->save();
		\WC_Product_Variable::sync( $parent->get_id() );

		$result = ( new Adder() )->add(
			array(
				'product_id'   => $parent->get_id(),
				'variation_id' => $variation->get_id(),
				'variation'    => array( 'attribute_size' => 'S' ),
			),
			1
		);
		$this->assertTrue( $result['added'] );
		$item = array_values( WC()->cart->get_cart() )[0];
		$this->assertSame( $variation->get_id(), $item['variation_id'] );
		$this->assertSame( 'S', $item['variation']['attribute_size'] );
	}

	/**
	 * Two calls for the same product add up.
	 */
	public function test_same_product_twice_sums(): void {
		$product = $this->simple();
		$adder   = new Adder();
		$adder->add( $this->line( $product ), 2 );
		$adder->add( $this->line( $product ), 3 );
		$this->assertSame( 5, $this->in_cart( $product->get_id() ) );
	}

	/**
	 * A refusal gives WooCommerce's text and leaves no notice.
	 */
	public function test_out_of_stock_is_refused_without_notice(): void {
		$product = $this->simple(
			array(
				'manage_stock'   => true,
				'stock_quantity' => 0,
				'stock_status'   => 'outofstock',
			)
		);
		wc_add_notice( 'Earlier notice', 'notice' );
		$before = wc_get_notices();

		$result = ( new Adder() )->add( $this->line( $product ), 1 );

		$this->assertFalse( $result['added'] );
		$this->assertStringContainsString( 'out of stock', $result['text'] );
		$this->assertSame( 0, $this->in_cart( $product->get_id() ) );
		$this->assertSame( $before, wc_get_notices() );
	}

	/**
	 * The validation filter runs exactly once per simple-product line (#22, SPEC §6 Must never 6).
	 */
	public function test_validation_filter_runs_once_per_simple_line(): void {
		$product = $this->simple();
		$count   = 0;
		$counter = static function ( $passed ) use ( &$count ) {
			++$count;
			return $passed;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $counter, 10, 5 );

		$adder = new Adder();
		$adder->add( $this->line( $product ), 2 );
		$adder->add( $this->line( $product ), 1 );
		remove_filter( 'woocommerce_add_to_cart_validation', $counter, 10 );

		$this->assertSame( 2, $count );
	}

	/**
	 * The validation filter runs exactly once per variation line (#22, SPEC §6 Must never 6).
	 */
	public function test_validation_filter_runs_once_per_variation_line(): void {
		$line    = $this->variation_line();
		$count   = 0;
		$counter = static function ( $passed ) use ( &$count ) {
			++$count;
			return $passed;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $counter, 10, 5 );

		$result = ( new Adder() )->add( $line, 1 );
		remove_filter( 'woocommerce_add_to_cart_validation', $counter, 10 );

		$this->assertTrue( $result['added'] );
		$this->assertSame( 1, $count );
	}

	/**
	 * A refusing callback that adds one notice gives its message once and leaves no notice (#22).
	 */
	public function test_refusing_filter_message_appears_once_and_no_notice_left(): void {
		$product = $this->simple();
		$refuse  = static function () {
			wc_add_notice( 'Minimum quantity is 6.', 'error' );
			return false;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $refuse, 10, 5 );
		$before = wc_get_notices();

		$result = ( new Adder() )->add( $this->line( $product ), 1 );
		remove_filter( 'woocommerce_add_to_cart_validation', $refuse, 10 );

		$this->assertFalse( $result['added'] );
		$this->assertSame( 'Minimum quantity is 6.', $result['text'] );
		$this->assertSame( 0, $this->in_cart( $product->get_id() ) );
		$this->assertSame( $before, wc_get_notices() );
	}

	/**
	 * A saved variable parent with one size variation, as a resolver line.
	 *
	 * @return array
	 */
	private function variation_line(): array {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( 10 );
		$variation->save();
		\WC_Product_Variable::sync( $parent->get_id() );

		return array(
			'product_id'   => $parent->get_id(),
			'variation_id' => $variation->get_id(),
			'variation'    => array( 'attribute_size' => 'S' ),
		);
	}
}
