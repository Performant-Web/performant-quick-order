<?php
/**
 * Handler tests (SPEC F2, F6, F1 box 2).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Form\Handler;
use Performant\QuickOrder\Lines\CsvReader;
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
	 * Rows added with "Add a row" post like the first five (F1): seven rows add seven lines, in order.
	 */
	public function test_seven_rows_add_seven_lines_in_row_order() {
		$skus = array();
		$ids  = array();
		for ( $n = 1; $n <= 7; $n++ ) {
			$skus[] = 'HR-' . $n;
			$ids[]  = $this->simple( 'HR-' . $n )->get_id();
		}

		$result = Handler::handle( $this->post( $skus, array( '1', '2', '3', '4', '5', '6', '7' ) ) );

		$this->assertSame( 7, $result['added'] );
		$this->assertSame( array(), $result['failed'] );
		$in_cart = array_values(
			array_map(
				static fn( $item ) => array( $item['product_id'], $item['quantity'] ),
				WC()->cart->get_cart()
			)
		);
		$this->assertSame( array_map( null, $ids, range( 1, 7 ) ), $in_cart );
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
	 * A saved variable product with variations.
	 *
	 * @param string $sku    Parent SKU.
	 * @param array  $skus   Variation SKUs ('' for none), in menu order.
	 * @return \WC_Product_Variable
	 */
	private function variable( string $sku, array $skus ): \WC_Product_Variable {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'size' );
		$attribute->set_options( array_map( static fn( $i ) => 'v' . $i, array_keys( $skus ) ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_sku( $sku );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		foreach ( $skus as $i => $variation_sku ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => 'v' . $i ) );
			$variation->set_regular_price( 10 );
			$variation->set_menu_order( $i );
			if ( '' !== $variation_sku ) {
				$variation->set_sku( $variation_sku );
			}
			$variation->save();
		}
		\WC_Product_Variable::sync( $parent->get_id() );
		return $parent;
	}

	public function test_variable_parent_lists_its_first_ten_variations() {
		$skus = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$skus[] = 'HV-' . $i;
		}
		$this->variable( 'HVP-1', $skus );

		$result = Handler::handle( $this->post( array( 'HVP-1' ), array( '1' ) ) );

		$this->assertSame( 0, $result['added'] );
		$this->assertStringContainsString( 'product with choices', $result['failed'][0]['text'] );
		$expected = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$expected[] = "HV-$i (v$i)";
		}
		$this->assertSame( 'Choices: ' . implode( ', ', $expected ), $result['failed'][0]['hint'] );
	}

	public function test_variable_parent_without_orderable_variations_has_no_hint() {
		$this->variable( 'HVP-2', array( '', '' ) );

		$result = Handler::handle( $this->post( array( 'HVP-2' ), array( '1' ) ) );

		$this->assertSame( '', $result['failed'][0]['hint'] );
	}

	public function test_other_failed_lines_have_an_empty_hint() {
		$this->simple( 'HS-1', array( 'stock_status' => 'outofstock' ) );

		$result = Handler::handle( $this->post( array( 'HS-1', 'NOPE' ), array( '1', '1' ) ) );

		$this->assertSame( '', $result['failed'][0]['hint'] );
		$this->assertSame( '', $result['failed'][1]['hint'] );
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

	/**
	 * A reader that trusts written temp files and records its calls.
	 *
	 * @return CsvReader
	 */
	private function spy_reader(): CsvReader {
		return new class() extends CsvReader {
			/**
			 * Times read() was called.
			 *
			 * @var int
			 */
			public int $calls = 0;

			public function read( array $file ): array {
				++$this->calls;
				return parent::read( $file );
			}

			protected function is_upload( string $path ): bool {
				return file_exists( $path );
			}
		};
	}

	/**
	 * A $_FILES entry for a temp file with this content.
	 *
	 * @param string $content File bytes.
	 * @param string $name    Client name.
	 * @param int    $error   Upload error.
	 * @return array
	 */
	private function upload( string $content, string $name = 'o.csv', int $error = UPLOAD_ERR_OK ): array {
		$path = get_temp_dir() . 'perfqo-h-' . wp_generate_password( 8, false ) . '.csv';
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array(
			'name'     => $name,
			'tmp_name' => $path,
			'size'     => strlen( $content ),
			'error'    => $error,
		);
	}

	public function test_file_lines_follow_rows_and_a_bad_quantity_fails_alone() {
		$a = $this->simple( 'HF-1' );
		$b = $this->simple( 'HF-2' );
		$c = $this->simple( 'HF-3' );

		$result = Handler::handle( $this->post( array( 'HF-1' ), array( '1' ) ), $this->upload( "HF-2,3\nHF-3,abc" ), $this->spy_reader() );

		$this->assertSame( 2, $result['added'] );
		$this->assertSame( 3, $this->in_cart( $b->get_id() ) );
		$this->assertSame( 0, $this->in_cart( $c->get_id() ) );
		$this->assertSame( 'Line 3 (HF-3): Quantity must be a whole number of 1 or more', $result['failed'][0]['text'] );
		$this->assertSame( 'abc', $result['failed'][0]['raw_qty'] );
		$this->assertSame( 1, $this->in_cart( $a->get_id() ) );
	}

	public function test_three_lines_in_order_rows_then_file() {
		$this->simple( 'HG-1' );
		$this->simple( 'HG-2' );
		$this->simple( 'HG-3' );

		$result = Handler::handle( $this->post( array( 'HG-1' ), array( '1' ) ), $this->upload( "HG-2,3\nHG-3" ), $this->spy_reader() );

		$this->assertSame( 3, $result['added'] );
		$skus = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$skus[] = $item['data']->get_sku();
		}
		$this->assertSame( array( 'HG-1', 'HG-2', 'HG-3' ), $skus );
	}

	public function test_no_file_behaves_as_before() {
		$this->simple( 'HH-1' );
		$no_file = array(
			'name'     => '',
			'tmp_name' => '',
			'size'     => 0,
			'error'    => UPLOAD_ERR_NO_FILE,
		);
		foreach ( array( array(), $no_file ) as $file ) {
			WC()->cart->empty_cart();
			$result = Handler::handle( $this->post( array( 'HH-1' ), array( '1' ) ), $file, $this->spy_reader() );
			$this->assertSame( 1, $result['added'] );
			$this->assertNull( $result['notice'] );
		}
	}

	/**
	 * A file error adds nothing and keeps the rows.
	 *
	 * @dataProvider file_errors
	 *
	 * @param array  $file Entry.
	 * @param string $text Expected notice.
	 */
	public function test_a_file_error_adds_nothing_and_keeps_the_rows( array $file, string $text ) {
		$this->simple( 'HI-1' );
		$this->simple( 'HI-2' );

		$result = Handler::handle( $this->post( array( 'HI-1', 'HI-2' ), array( '1', '2' ) ), $file, $this->spy_reader() );

		$this->assertSame( 0, $result['added'] );
		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertSame( $text, $result['notice'] );
		$this->assertCount( 2, $result['failed'] );
		$this->assertSame( 'HI-2', $result['failed'][1]['sku'] );
		$this->assertSame( '2', $result['failed'][1]['raw_qty'] );
		$this->assertSame( '', $result['failed'][1]['text'] );
	}

	public function file_errors(): array {
		return array(
			'xlsx'    => array( $this->upload( "HI-1,1\n", 'o.xlsx' ), 'That file is not a CSV' ),
			'200 KB'  => array( $this->upload( str_repeat( 'a', 200 * 1024 ) ), 'That file is too large' ),
			'header'  => array( $this->upload( "sku,quantity\n" ), 'The file has no lines' ),
			'partial' => array( $this->upload( 'x', 'o.csv', UPLOAD_ERR_PARTIAL ), 'The file could not be read' ),
		);
	}

	public function test_the_file_is_not_opened_without_a_nonce_or_access() {
		$this->simple( 'HJ-1' );
		$file = $this->upload( 'HJ-1,1' );

		$reader = $this->spy_reader();
		$post   = array_merge( $this->post( array( 'HJ-1' ), array( '1' ) ), array( 'perfqo_nonce' => 'bad' ) );
		$result = Handler::handle( $post, $file, $reader );
		$this->assertSame( 0, $reader->calls );
		$this->assertSame( 0, $result['added'] );
		$this->assertTrue( WC()->cart->is_empty() );

		wp_set_current_user( 0 );
		update_option( \Performant\QuickOrder\Access::OPTION, 'yes' );
		$reader = $this->spy_reader();
		$this->assertNull( Handler::handle( $this->post( array( 'HJ-1' ), array( '1' ) ), $file, $reader ) );
		delete_option( \Performant\QuickOrder\Access::OPTION );
		$this->assertSame( 0, $reader->calls );
		$this->assertTrue( WC()->cart->is_empty() );
	}
}
