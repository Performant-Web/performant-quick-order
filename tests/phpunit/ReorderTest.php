<?php
/**
 * Reorder tests (SPEC F12).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Orders\Reorder;
use WP_UnitTestCase;

/**
 * Covers Reorder::handle() and Reorder::maybe_handle().
 */
class ReorderTest extends WP_UnitTestCase {

	/**
	 * The signed-in customer.
	 *
	 * @var int
	 */
	private int $user;

	/**
	 * Needs WooCommerce, a cart and a customer.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
		Reorder::reset();
		$this->user = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $this->user );
	}

	/**
	 * Restore the request globals.
	 */
	public function tear_down() {
		$_POST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
		Reorder::reset();
		remove_all_filters( 'perfqo_reorder_statuses' );
		parent::tear_down();
	}

	/**
	 * A saved simple product.
	 *
	 * @param string $sku   SKU ('' for none).
	 * @param string $price Regular price.
	 * @return \WC_Product_Simple
	 */
	private function simple( string $sku, string $price = '10' ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Widget ' . $sku );
		if ( '' !== $sku ) {
			$product->set_sku( $sku );
		}
		$product->set_regular_price( $price );
		$product->save();
		return $product;
	}

	/**
	 * A variable product with one size variation.
	 *
	 * @return \WC_Product_Variation
	 */
	private function variation(): \WC_Product_Variation {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( 10 );
		$variation->set_sku( 'RO-VAR' );
		$variation->save();
		\WC_Product_Variable::sync( $parent->get_id() );
		return $variation;
	}

	/**
	 * A variable product with a taxonomy attribute (pa_size: small, medium) and one "small" variation.
	 *
	 * @return \WC_Product_Variation
	 */
	private function taxonomy_variation(): \WC_Product_Variation {
		register_taxonomy( 'pa_size', 'product' );
		$small     = wp_insert_term( 'small', 'pa_size' );
		$medium    = wp_insert_term( 'medium', 'pa_size' );
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'pa_size' );
		$attribute->set_options( array( (int) $small['term_id'], (int) $medium['term_id'] ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'pa_size' => 'small' ) );
		$variation->set_regular_price( 10 );
		$variation->set_sku( 'RO-PA' );
		$variation->save();
		\WC_Product_Variable::sync( $parent->get_id() );
		return $variation;
	}

	/**
	 * An order for the customer.
	 *
	 * @param array  $lines  Each array( product, qty ).
	 * @param string $status Order status.
	 * @param int    $owner  Customer id (0 = the signed-in one).
	 * @return \WC_Order
	 */
	private function order( array $lines, string $status = 'completed', int $owner = 0 ): \WC_Order {
		$order = wc_create_order( array( 'customer_id' => $owner ? $owner : $this->user ) );
		foreach ( $lines as $line ) {
			$order->add_product( $line[0], $line[1], isset( $line[2] ) ? $line[2] : array() );
		}
		$order->set_status( $status );
		$order->save();
		return $order;
	}

	/**
	 * Run a reorder with a valid nonce.
	 *
	 * @param \WC_Order $order The order.
	 * @return array
	 */
	private function reorder( \WC_Order $order ): array {
		return Reorder::handle( $order->get_id(), wp_create_nonce( 'perfqo_reorder_' . $order->get_id() ) );
	}

	/**
	 * Cart quantity for a product or variation id.
	 *
	 * @param int $id Id.
	 * @return int
	 */
	private function in_cart( int $id ): int {
		$total = 0;
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( in_array( $id, array( (int) $item['product_id'], (int) $item['variation_id'] ), true ) ) {
				$total += (int) $item['quantity'];
			}
		}
		return $total;
	}

	/**
	 * Simple and variation lines are added; shipping and fee items are not.
	 */
	public function test_lines_are_added_with_quantities_and_variation() {
		$simple    = $this->simple( 'RO-1' );
		$variation = $this->variation();
		$order     = $this->order(
			array(
				array( $simple, 2 ),
				array( $variation, 1, array( 'variation' => array( 'attribute_size' => 'S' ) ) ),
			)
		);
		$fee       = new \WC_Order_Item_Fee();
		$fee->set_name( 'Fee' );
		$fee->set_total( 5 );
		$order->add_item( $fee );
		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_method_title( 'Post' );
		$order->add_item( $shipping );
		$order->save();

		$result = $this->reorder( $order );

		$this->assertSame( 2, $result['added'] );
		$this->assertSame( array(), $result['failed'] );
		$this->assertSame( 2, $this->in_cart( $simple->get_id() ) );
		$this->assertSame( 1, $this->in_cart( $variation->get_id() ) );
		$this->assertCount( 2, WC()->cart->get_cart() );
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( $item['variation_id'] ) {
				$this->assertSame( array( 'attribute_size' => 'S' ), $item['variation'] );
			}
		}
		$this->assertSame( $result, Reorder::result() );
	}

	/**
	 * Trashed, draft and unpriced products are refused on their lines; the rest is added.
	 */
	public function test_unavailable_products_are_refused_alone() {
		$ok      = $this->simple( 'RO-OK' );
		$trashed = $this->simple( 'RO-TR' );
		$draft   = $this->simple( 'RO-DR' );
		$free    = $this->simple( 'RO-NP' );
		$nosku   = $this->simple( '' );
		$order   = $this->order(
			array(
				array( $trashed, 1 ),
				array( $draft, 1 ),
				array( $free, 1 ),
				array( $nosku, 1 ),
				array( $ok, 1 ),
			)
		);
		wp_trash_post( $trashed->get_id() );
		wp_update_post(
			array(
				'ID'          => $draft->get_id(),
				'post_status' => 'draft',
			)
		);
		$free = wc_get_product( $free->get_id() );
		$free->set_regular_price( '' );
		$free->save();
		wp_update_post(
			array(
				'ID'          => $nosku->get_id(),
				'post_status' => 'draft',
			)
		);

		$result = $this->reorder( $order );

		$this->assertSame( 1, $result['added'] );
		$this->assertSame( 'Line 1 (RO-TR): This product is no longer available', $result['failed'][0]['text'] );
		$this->assertSame( 'Line 2 (RO-DR): This product is no longer available', $result['failed'][1]['text'] );
		$this->assertSame( 'Line 3 (RO-NP): This product is no longer available', $result['failed'][2]['text'] );
		$this->assertSame( 'Line 4 (Widget ): This product is no longer available', $result['failed'][3]['text'] );
		$this->assertSame( 1, $this->in_cart( $ok->get_id() ) );
	}

	/**
	 * A variation whose attribute became "Any" needs a choice.
	 */
	public function test_variation_that_became_any_needs_choice() {
		$variation = $this->variation();
		$order     = $this->order( array( array( $variation, 1, array( 'variation' => array( 'attribute_size' => 'S' ) ) ) ) );
		$variation->set_attributes( array( 'size' => '' ) );
		$variation->save();

		$result = $this->reorder( $order );

		$this->assertSame( 0, $result['added'] );
		$this->assertStringContainsString( 'still needs a choice', $result['failed'][0]['text'] );
	}

	/**
	 * A taxonomy attribute is recorded on the order item under its own key (pa_size, the term slug),
	 * and the variation is added with that value.
	 */
	public function test_taxonomy_variation_value_is_recorded_and_added() {
		$variation = $this->taxonomy_variation();
		$order     = $this->order( array( array( $variation, 1, array( 'variation' => array( 'attribute_pa_size' => 'small' ) ) ) ) );
		$item      = current( $order->get_items( 'line_item' ) );
		$this->assertSame( 'small', $item->get_meta( 'pa_size', true ) );

		$result = $this->reorder( $order );

		$this->assertSame( 1, $result['added'] );
		$this->assertSame( array(), $result['failed'] );
		$cart = array_values( WC()->cart->get_cart() );
		$this->assertSame( $variation->get_id(), (int) $cart[0]['variation_id'] );
		$this->assertSame( array( 'attribute_pa_size' => 'small' ), $cart[0]['variation'] );
	}

	/**
	 * When the variation's own value has changed since the order, the recorded value is not swapped for
	 * the current one: WooCommerce refuses the mismatch on its line, so no wrong variation is added.
	 */
	public function test_changed_taxonomy_variation_is_refused_not_swapped() {
		$variation = $this->taxonomy_variation();
		$order     = $this->order( array( array( $variation, 1, array( 'variation' => array( 'attribute_pa_size' => 'small' ) ) ) ) );
		$variation->set_attributes( array( 'pa_size' => 'medium' ) );
		$variation->save();

		$result = $this->reorder( $order );

		$this->assertSame( 0, $result['added'] );
		$this->assertCount( 1, $result['failed'] );
		$this->assertSame( 1, $result['failed'][0]['line'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * A custom attribute with "Any" on the variation is refused even though the order item recorded a value.
	 */
	public function test_custom_any_variation_with_a_recorded_value_is_refused() {
		$variation = $this->variation();
		$order     = $this->order( array( array( $variation, 1, array( 'variation' => array( 'attribute_size' => 'M' ) ) ) ) );
		$item      = current( $order->get_items( 'line_item' ) );
		$this->assertSame( 'M', $item->get_meta( 'size', true ) );
		$variation->set_attributes( array( 'size' => '' ) );
		$variation->save();

		$result = $this->reorder( $order );

		$this->assertSame( 0, $result['added'] );
		$this->assertStringContainsString( 'still needs a choice', $result['failed'][0]['text'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * Ineligible requests all give the same text and add nothing.
	 */
	public function test_ineligible_requests_are_refused_the_same() {
		$product = $this->simple( 'RO-2' );
		$other   = self::factory()->user->create( array( 'role' => 'customer' ) );
		$theirs  = $this->order( array( array( $product, 1 ) ), 'completed', $other );
		$mine    = $this->order( array( array( $product, 1 ) ), 'cancelled' );
		$text    = 'You cannot order this again';

		$this->assertSame( $text, $this->reorder( $theirs )['notice'] );
		$this->assertSame( $text, Reorder::handle( 999999, wp_create_nonce( 'perfqo_reorder_999999' ) )['notice'] );
		$this->assertSame( $text, $this->reorder( $mine )['notice'] );
		wp_set_current_user( 0 );
		$this->assertSame( $text, $this->reorder( $mine )['notice'] );
		$this->assertCount( 0, WC()->cart->get_cart() );

		wp_set_current_user( $this->user );
		add_filter(
			'perfqo_reorder_statuses',
			static function () {
				return array( 'cancelled' );
			}
		);
		$this->assertSame( 1, $this->reorder( $mine )['added'] );
	}

	/**
	 * A bad nonce adds nothing.
	 */
	public function test_bad_nonce_is_expired() {
		$order  = $this->order( array( array( $this->simple( 'RO-3' ), 1 ) ) );
		$result = Reorder::handle( $order->get_id(), 'bad' );

		$this->assertSame( 'This form has expired. Press Add all to cart again.', $result['notice'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * Over 100 product lines adds nothing; an all-refused order leaves the cart as it was.
	 */
	public function test_too_many_lines_and_all_refused() {
		$product = $this->simple( 'RO-4' );
		$lines   = array();
		for ( $i = 0; $i < 101; $i++ ) {
			$lines[] = array( $product, 1 );
		}
		$result = $this->reorder( $this->order( $lines ) );
		$this->assertSame( 'Up to 100 lines at a time', $result['notice'] );
		$this->assertSame( 0, $result['added'] );
		$this->assertCount( 0, WC()->cart->get_cart() );

		$order = $this->order( array( array( $product, 1 ) ) );
		wp_trash_post( $product->get_id() );
		$result = $this->reorder( $order );
		$this->assertSame( 0, $result['added'] );
		$this->assertCount( 1, $result['failed'] );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	/**
	 * Nothing is stored on the order, in options or in notices.
	 */
	public function test_nothing_is_stored() {
		$order   = $this->order( array( array( $this->simple( 'RO-5' ), 1 ) ) );
		$meta    = count( $order->get_meta_data() );
		$notes   = count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) );
		$options = $this->option_rows();

		$this->reorder( $order );

		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( $meta, count( $fresh->get_meta_data() ) );
		$this->assertSame( $notes, count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) ) );
		$this->assertSame( array(), array_values( array_diff( $this->option_rows(), $options ) ) );
		$this->assertSame( array(), wc_get_notices() );
	}

	/**
	 * Option names now in the table, transients aside.
	 *
	 * @return array<int, string>
	 */
	private function option_rows(): array {
		global $wpdb;
		// Transients are WooCommerce's own caches (shipping method count), written by its add to cart, not ours.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reading rows is the test.
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' ORDER BY option_name" );
	}

	/**
	 * Other requests run no queries in maybe_handle().
	 */
	public function test_other_requests_run_no_queries() {
		global $wpdb;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$before                    = $wpdb->num_queries;
		Reorder::maybe_handle();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		Reorder::maybe_handle();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertNull( Reorder::result() );
	}

	/**
	 * Ten lines cost at most 30 queries beyond WooCommerce's own add to cart.
	 */
	public function test_ten_lines_stay_in_budget() {
		$ids   = array();
		$lines = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$product = $this->simple( 'RB-' . $i );
			$ids[]   = $product->get_id();
			$lines[] = array( $product, 1 );
		}
		$order = $this->order( $lines );

		$baseline = $this->cold_queries(
			static function () use ( $ids ) {
				foreach ( $ids as $id ) {
					WC()->cart->add_to_cart( $id, 1 );
				}
			}
		);
		WC()->cart->empty_cart();
		$total = $this->cold_queries( fn() => $this->reorder( $order ) );

		$this->assertCount( 10, WC()->cart->get_cart() );
		$this->assertLessThanOrEqual( 30, $total - $baseline, "reorder $total, WooCommerce alone $baseline" );
	}

	/**
	 * Queries run by a callback on a cold object cache.
	 *
	 * @param callable $call What to measure.
	 * @return int
	 */
	private function cold_queries( callable $call ): int {
		$count   = 0;
		$counter = static function ( $query ) use ( &$count ) {
			++$count;
			return $query;
		};
		wp_cache_flush();
		add_filter( 'query', $counter );
		$call();
		remove_filter( 'query', $counter );
		return $count;
	}
}
