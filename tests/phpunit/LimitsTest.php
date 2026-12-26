<?php
/**
 * The line limit through the Handler (SPEC §6 Must never 9).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Form\Handler;
use WP_UnitTestCase;

/**
 * Past the limit nothing is added; at the limit everything is.
 */
class LimitsTest extends WP_UnitTestCase {

	/**
	 * Needs WooCommerce and an empty cart.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
		Handler::reset();

		$product = new \WC_Product_Simple();
		$product->set_name( 'Bolt' );
		$product->set_sku( 'LIM-1' );
		$product->set_regular_price( 1 );
		$product->save();
	}

	/**
	 * Forget the result, so later tests render an empty form.
	 */
	public function tear_down() {
		Handler::reset();
		parent::tear_down();
	}

	/**
	 * A POST with $count pasted lines of the same valid SKU.
	 *
	 * @param int $count Lines.
	 * @return array
	 */
	private function post( int $count ): array {
		return array(
			'perfqo_add'   => '1',
			'perfqo_nonce' => wp_create_nonce( 'perfqo_add' ),
			'perfqo_paste' => implode( "\n", array_fill( 0, $count, 'LIM-1, 1' ) ),
		);
	}

	/**
	 * 101 lines add nothing and say why.
	 */
	public function test_101_lines_add_nothing() {
		$result = Handler::handle( $this->post( 101 ) );

		$this->assertSame( 0, $result['added'] );
		$this->assertSame( 'Up to 100 lines at a time', $result['notice'] );
		$this->assertTrue( WC()->cart->is_empty() );
	}

	/**
	 * 100 lines add 100.
	 */
	public function test_100_lines_add_100() {
		$result = Handler::handle( $this->post( 100 ) );

		$this->assertSame( 100, $result['added'] );
		$this->assertNull( $result['notice'] );
		$this->assertSame( 100, WC()->cart->get_cart_contents_count() );
	}
}
