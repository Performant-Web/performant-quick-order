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

	/**
	 * Rows, paste and file lines count together: 40 + 40 + 21 is refused, 40 + 40 + 20 is added.
	 */
	public function test_rows_paste_and_file_share_one_limit() {
		$reader = new class() extends \Performant\QuickOrder\Lines\CsvReader {
			protected function is_upload( string $path ): bool {
				return file_exists( $path );
			}
		};
		foreach ( array(
			21 => 0,
			20 => 100,
		) as $file_lines => $expected ) {
			WC()->cart->empty_cart();
			$content = implode( "\n", array_fill( 0, $file_lines, 'LIM-1,1' ) );
			$path    = get_temp_dir() . 'perfqo-l-' . $file_lines . '.csv';
			file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$post = array_merge(
				$this->post( 40 ),
				array(
					'perfqo_sku' => array_fill( 0, 40, 'LIM-1' ),
					'perfqo_qty' => array_fill( 0, 40, '1' ),
				)
			);
			$file = array(
				'name'     => 'o.csv',
				'tmp_name' => $path,
				'size'     => strlen( $content ),
				'error'    => UPLOAD_ERR_OK,
			);

			$result = Handler::handle( $post, $file, $reader );
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions

			$this->assertSame( $expected, $result['added'] );
			if ( 0 === $expected ) {
				$this->assertSame( 'Up to 100 lines at a time', $result['notice'] );
				$this->assertTrue( WC()->cart->is_empty() );
			} else {
				$this->assertSame( 100, WC()->cart->get_cart_contents_count() );
			}
		}
	}
}
