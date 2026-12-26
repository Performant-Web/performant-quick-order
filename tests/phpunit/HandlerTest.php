<?php
/**
 * Handler tests (SPEC F2, F6, F1 box 2).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Form\Handler;
use WP_UnitTestCase;

/**
 * Covers Handler::handle() and Handler::maybe_handle().
 */
class HandlerTest extends WP_UnitTestCase {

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
	}

	/**
	 * Restore the request globals.
	 */
	public function tear_down() {
		$_POST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
		Handler::reset();
		parent::tear_down();
	}

	/**
	 * A saved simple product with a SKU.
	 *
	 * @param string $sku   SKU.
	 * @param array  $props Extra setters, name => value.
	 * @return \WC_Product_Simple
	 */
	private function simple( string $sku, array $props = array() ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Widget ' . $sku );
		$product->set_sku( $sku );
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
	 * A posted form with a valid nonce.
	 *
	 * @param array  $skus  Row SKUs.
	 * @param array  $qtys  Row quantities.
	 * @param string $paste Paste box.
	 * @return array
	 */
	private function post( array $skus, array $qtys, string $paste = '' ): array {
		return array(
			'perfqo_add'   => '1',
			'perfqo_nonce' => wp_create_nonce( 'perfqo_add' ),
			'perfqo_sku'   => $skus,
			'perfqo_qty'   => $qtys,
			'perfqo_paste' => $paste,
		);
	}

	/**
	 * Three valid lines add three items with their quantities.
	 */
	public function test_three_valid_lines_are_added() {
		$a = $this->simple( 'HA-1' );
		$b = $this->simple( 'HA-2' );
		$c = $this->simple( 'HA-3' );

		$result = Handler::handle( $this->post( array( 'HA-1', 'HA-2', 'HA-3' ), array( '1', '2', '3' ) ) );

		$this->assertSame( 3, $result['added'] );
		$this->assertSame( array(), $result['failed'] );
		$this->assertNull( $result['notice'] );
		$this->assertSame( 1, $this->in_cart( $a->get_id() ) );
		$this->assertSame( 2, $this->in_cart( $b->get_id() ) );
		$this->assertSame( 3, $this->in_cart( $c->get_id() ) );
		$this->assertSame( $result, Handler::result() );
	}

	/**
	 * An unknown SKU fails alone, with its line and SKU, and keeps what was typed.
	 */
	public function test_unknown_sku_fails_alone() {
		$this->simple( 'HB-1' );
		$this->simple( 'HB-2' );

		$result = Handler::handle( $this->post( array( 'HB-1', 'HB-2' ), array( '1', '1' ), 'NOPE-1, 4' ) );

		$this->assertSame( 2, $result['added'] );
		$this->assertCount( 1, $result['failed'] );
		$this->assertSame( 'Line 3 (NOPE-1): SKU not found', $result['failed'][0]['text'] );
		$this->assertSame( 'NOPE-1', $result['failed'][0]['sku'] );
		$this->assertSame( '4', $result['failed'][0]['raw_qty'] );
		$this->assertSame( 3, $result['failed'][0]['line'] );
	}

	/**
	 * A bad quantity between two valid lines fails alone.
	 */
	public function test_bad_quantity_fails_alone() {
		$a = $this->simple( 'HC-1' );
		$b = $this->simple( 'HC-2' );
		$c = $this->simple( 'HC-3' );

		$result = Handler::handle( $this->post( array( 'HC-1', 'HC-2', 'HC-3' ), array( '1', 'abc', '2' ) ) );

		$this->assertSame( 2, $result['added'] );
		$this->assertCount( 1, $result['failed'] );
		$this->assertSame( 2, $result['failed'][0]['line'] );
		$this->assertStringStartsWith( 'Line 2 (HC-2): ', $result['failed'][0]['text'] );
		$this->assertSame( 0, $this->in_cart( $b->get_id() ) );
		$this->assertSame( 1, $this->in_cart( $a->get_id() ) );
		$this->assertSame( 2, $this->in_cart( $c->get_id() ) );
	}

	/**
	 * A bad nonce adds nothing, sets the expired notice and keeps the rows.
	 */
	public function test_bad_nonce_adds_nothing_and_keeps_rows() {
		$this->simple( 'HD-1' );
		$post                 = $this->post( array( 'HD-1' ), array( '2' ) );
		$post['perfqo_nonce'] = 'not-a-nonce';

		$result = Handler::handle( $post );

		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertSame( 0, $result['added'] );
		$this->assertSame( 'This form has expired. Press Add all to cart again.', $result['notice'] );
		$this->assertSame( 'HD-1', $result['failed'][0]['sku'] );
		$this->assertSame( '2', $result['failed'][0]['raw_qty'] );
	}

	/**
	 * Limited to logged-in customers, a guest's POST adds nothing, even with a valid guest nonce.
	 */
	public function test_guest_adds_nothing_when_limited() {
		$this->simple( 'HE-1' );
		update_option( Access::OPTION, 'yes' );
		wp_set_current_user( 0 );

		$result = Handler::handle( $this->post( array( 'HE-1' ), array( '1' ) ) );

		$this->assertNull( $result );
		$this->assertTrue( WC()->cart->is_empty() );
	}

	/**
	 * A GET, or a POST without perfqo_add, leaves the cart and the result alone.
	 */
	public function test_get_or_post_without_add_is_ignored() {
		$this->simple( 'HF-1' );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = $this->post( array( 'HF-1' ), array( '1' ) );
		Handler::maybe_handle();
		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertNull( Handler::result() );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		unset( $_POST['perfqo_add'] );
		Handler::maybe_handle();
		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertNull( Handler::result() );
	}

	/**
	 * A real POST is handled through the hook's callback.
	 */
	public function test_post_with_add_is_handled() {
		$a                         = $this->simple( 'HG-1' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $this->post( array( 'HG-1' ), array( '2' ) );

		Handler::maybe_handle();

		$this->assertSame( 2, $this->in_cart( $a->get_id() ) );
		$this->assertSame( 1, Handler::result()['added'] );
	}

	/**
	 * Out of stock: the cart is unchanged, WooCommerce's text is shown and no notice is left behind.
	 */
	public function test_out_of_stock_shows_woocommerce_text_and_leaves_no_notice() {
		$product = $this->simple( 'HH-1', array( 'stock_status' => 'outofstock' ) );

		$result = Handler::handle( $this->post( array( 'HH-1' ), array( '1' ) ) );

		$this->assertSame( 0, $this->in_cart( $product->get_id() ) );
		$this->assertSame( 0, $result['added'] );
		$this->assertStringStartsWith( 'Line 1 (HH-1): ', $result['failed'][0]['text'] );
		$this->assertStringContainsString( 'out of stock', $result['failed'][0]['text'] );
		$this->assertSame( 0, wc_notice_count() );
	}

	/**
	 * Arrays of rows that are not strings are treated as empty.
	 */
	public function test_non_array_rows_are_empty() {
		$post               = $this->post( array(), array() );
		$post['perfqo_sku'] = 'HI-1';

		$result = Handler::handle( $post );

		$this->assertSame( 0, $result['added'] );
		$this->assertSame( array(), $result['failed'] );
		$this->assertTrue( WC()->cart->is_empty() );
	}
}
