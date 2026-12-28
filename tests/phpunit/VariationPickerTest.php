<?php
/**
 * Form\VariationPicker: the script loads with the form only (SPEC F13).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Form\Renderer;
use Performant\QuickOrder\Form\VariationPicker;
use WP_UnitTestCase;

/**
 * Covers VariationPicker::enqueue() and form_attributes() through Renderer::render().
 */
class VariationPickerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_dequeue_script( VariationPicker::HANDLE );
		wp_set_current_user( 0 );
		delete_option( 'perfqo_logged_in_only' );
	}

	public function test_form_enqueues_script_and_prints_escaped_data(): void {
		$html = Renderer::render();
		$this->assertTrue( wp_script_is( VariationPicker::HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( 'data-perfqo-variations="', $html );
		foreach ( array( 'none', 'unorderable', 'more', 'instock', 'outofstock', 'onbackorder' ) as $key ) {
			$this->assertStringContainsString( ' data-perfqo-text-' . $key . '="', $html );
		}
		$this->assertStringContainsString( 'data-perfqo-text-none="No choices for this SKU"', $html );
	}

	public function test_texts_are_escaped(): void {
		add_filter(
			'gettext',
			static fn( $text ) => 'No choices for this SKU' === $text ? 'a"b<c' : $text
		);
		$attrs = VariationPicker::form_attributes();
		$this->assertStringContainsString( 'data-perfqo-text-none="a&quot;b&lt;c"', $attrs );
	}

	public function test_login_message_does_not_enqueue(): void {
		update_option( 'perfqo_logged_in_only', 'yes', false );
		Renderer::render();
		$this->assertFalse( wp_script_is( VariationPicker::HANDLE, 'enqueued' ) );
	}

	/**
	 * Each WooCommerce stock status code gets its own word: the buyer reads these as the shop's stock.
	 */
	public function test_stock_words_match_status_codes(): void {
		$attrs = VariationPicker::form_attributes();
		$this->assertStringContainsString( ' data-perfqo-text-instock="In stock"', $attrs );
		$this->assertStringContainsString( ' data-perfqo-text-outofstock="Out of stock"', $attrs );
		$this->assertStringContainsString( ' data-perfqo-text-onbackorder="On backorder"', $attrs );
	}

	public function test_script_is_under_2kb(): void {
		$this->assertLessThan( 2048, filesize( PERFQO_DIR . '/assets/js/variation-picker.js' ) );
	}
}
