<?php
/**
 * Form\Suggest: the script loads with the form only (SPEC F3).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Form\Renderer;
use Performant\QuickOrder\Form\Suggest;
use WP_UnitTestCase;

/**
 * Covers Suggest::enqueue() through Renderer::render().
 */
class SuggestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_dequeue_script( Suggest::HANDLE );
		wp_set_current_user( 0 );
		delete_option( 'perfqo_logged_in_only' );
	}

	public function test_form_enqueues_script_and_prints_data(): void {
		$html = Renderer::render();
		$this->assertTrue( wp_script_is( Suggest::HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( 'data-perfqo-rest="', $html );
		$this->assertStringContainsString( 'data-perfqo-nonce="', $html );
		$this->assertStringContainsString( 'data-perfqo-text-found="Suggestions: %d"', $html );
		$this->assertStringNotContainsString( '<datalist', $html );
	}

	public function test_login_message_does_not_enqueue(): void {
		update_option( 'perfqo_logged_in_only', 'yes', false );
		Renderer::render();
		$this->assertFalse( wp_script_is( Suggest::HANDLE, 'enqueued' ) );
	}

	public function test_script_is_under_4kb(): void {
		$this->assertLessThan( 4096, filesize( PERFQO_DIR . '/assets/js/suggest.js' ) );
	}

	/**
	 * A pick stores the item's type on the field, and the picker reads it there, not from a
	 * datalist option, so it can tell a variable parent was picked (SPEC F13).
	 */
	public function test_pick_carries_type_onto_the_field_for_the_picker(): void {
		$suggest = (string) file_get_contents( PERFQO_DIR . '/assets/js/suggest.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$picker  = (string) file_get_contents( PERFQO_DIR . '/assets/js/variation-picker.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertStringContainsString( 'i.dataset.perfqoType', $suggest );
		$this->assertStringContainsString( 'i.dataset.perfqoType', $picker );
		$this->assertStringNotContainsString( '.list', $picker );
	}
}
