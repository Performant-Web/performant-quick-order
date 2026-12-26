<?php
/**
 * SKU suggestions as you type (SPEC F3): the script, loaded with the form only.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Form;

/**
 * Registers and enqueues assets/js/suggest.js. Called by Renderer when it prints the form, so
 * no other page gets any of our code (Must never 7). The route URL and nonce travel as data
 * attributes on the form, so there is no inline script.
 */
final class Suggest {

	public const HANDLE = 'perfqo-suggest';

	/**
	 * Enqueue the script in the footer.
	 */
	public static function enqueue(): void {
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/suggest.js', PERFQO_FILE ),
			array(),
			PERFQO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * The data attributes the script reads from the form.
	 *
	 * @return string Escaped attribute string, with a leading space.
	 */
	public static function form_attributes(): string {
		return sprintf(
			' data-perfqo-rest="%s" data-perfqo-nonce="%s"',
			esc_url( rest_url( 'performant-quick-order/v1/sku' ) ),
			esc_attr( wp_create_nonce( 'wp_rest' ) )
		);
	}
}
