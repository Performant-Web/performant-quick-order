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

	/**
	 * Every file line passes validation and add_to_cart once; the price is unchanged.
	 */
	public function test_file_lines_use_the_same_path(): void {
		$product = $this->simple();
		$product->set_sku( 'NB-1' );
		$product->save();
		$price = wc_get_product( $product->get_id() )->get_price();

		$validated = 0;
		$added     = 0;
		$v         = static function ( $ok ) use ( &$validated ) {
			++$validated;
			return $ok;
		};
		$a         = static function () use ( &$added ) {
			++$added;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $v );
		add_action( 'woocommerce_add_to_cart', $a );

		$path = get_temp_dir() . 'perfqo-nb.csv';
		file_put_contents( $path, "NB-1,1\nNB-1,2" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$reader = new class() extends \Performant\QuickOrder\Lines\CsvReader {
			protected function is_upload( string $path ): bool {
				return file_exists( $path );
			}
		};
		$result = \Performant\QuickOrder\Form\Handler::handle(
			array(
				'perfqo_add'   => '1',
				'perfqo_nonce' => wp_create_nonce( 'perfqo_add' ),
			),
			array(
				'name'     => 'o.csv',
				'tmp_name' => $path,
				'size'     => 13,
				'error'    => UPLOAD_ERR_OK,
			),
			$reader
		);
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		remove_filter( 'woocommerce_add_to_cart_validation', $v );
		remove_action( 'woocommerce_add_to_cart', $a );

		$this->assertSame( 2, $result['added'] );
		$this->assertSame( 2, $validated );
		$this->assertSame( 2, $added );
		$this->assertSame( $price, wc_get_product( $product->get_id() )->get_price() );
		\Performant\QuickOrder\Form\Handler::reset();
	}
}
