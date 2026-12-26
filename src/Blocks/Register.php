<?php
/**
 * Blocks\Register: the performant/quick-order block (SPEC F1, §9).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Blocks;

use Performant\QuickOrder\Form\Handler;
use Performant\QuickOrder\Form\Renderer;

/**
 * Registers the dynamic block from blocks/quick-order/block.json. Its render is the shortcode's
 * render, so the block and [perfqo_form] print the same form (SPEC F1).
 */
final class Register {

	/**
	 * Hook the registration on init, where block types are registered.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/**
	 * Register the block type from its folder.
	 */
	public static function register_block(): void {
		register_block_type(
			PERFQO_DIR . '/blocks/quick-order',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * The block's output on the front end: the same markup as the shortcode.
	 *
	 * @return string
	 */
	public static function render(): string {
		return Renderer::render( Handler::result() );
	}
}
