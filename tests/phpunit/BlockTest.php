<?php
/**
 * Blocks\Register: the performant/quick-order block prints what the shortcode prints (SPEC F1, §9).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Covers the block's registration and its render.
 */
class BlockTest extends WP_UnitTestCase {

	private const BLOCK = '<!-- wp:performant/quick-order /-->';

	public function set_up() {
		parent::set_up();
		delete_option( Access::OPTION );
		wp_set_current_user( 0 );
	}

	/**
	 * Remove what differs between two renders of the same form: the nonce value and the per-request
	 * id prefix (Renderer counts the forms it renders).
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private function normalise( string $html ): string {
		$html = (string) preg_replace( '/(name="perfqo_nonce"[^>]*value=")[^"]*"/', '$1N"', $html );
		return (string) preg_replace( '/perfqo-\d+/', 'perfqo-N', $html );
	}

	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'performant/quick-order' ) );
	}

	public function test_block_prints_the_same_form_as_the_shortcode() {
		$shortcode = trim( do_shortcode( '[perfqo_form]' ) );
		$block     = trim( do_blocks( self::BLOCK ) );

		$this->assertNotSame( '', $block );
		$this->assertStringContainsString( 'class="perfqo-form"', $block );
		$this->assertSame( $this->normalise( $shortcode ), $this->normalise( $block ) );
	}

	public function test_guest_gets_the_login_message_from_the_block_when_logged_in_only() {
		update_option( Access::OPTION, 'yes', false );
		wp_set_current_user( 0 );

		$block = do_blocks( self::BLOCK );

		$this->assertStringContainsString( 'Log in to order', $block );
		$this->assertStringNotContainsString( 'perfqo-form', $block );
		$this->assertSame( $this->normalise( do_shortcode( '[perfqo_form]' ) ), $this->normalise( $block ) );
	}
}
