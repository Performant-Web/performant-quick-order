<?php
/**
 * The variation list for a picked variable parent (SPEC F13): the script, loaded with the form only.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Form;

/**
 * Registers and enqueues assets/js/variation-picker.js. Called by Renderer when it prints the
 * form, so no other page gets it (Must never 7). The route URL and the texts travel as data
 * attributes on the form: no inline script, and no translation files to load.
 */
final class VariationPicker {

	public const HANDLE = 'perfqo-variation-picker';

	/**
	 * Enqueue the script in the footer.
	 */
	public static function enqueue(): void {
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/variation-picker.js', PERFQO_FILE ),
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
		$texts = array(
			'none'        => __( 'No choices for this SKU', 'performant-quick-order' ),
			/* translators: %d: number of variations that have no SKU of their own. */
			'unorderable' => __( '%d cannot be ordered here', 'performant-quick-order' ),
			/* translators: %d: number of variations listed. */
			'more'        => __( 'Showing the first %d', 'performant-quick-order' ),
			'instock'     => __( 'In stock', 'performant-quick-order' ),
			'outofstock'  => __( 'Out of stock', 'performant-quick-order' ),
			'onbackorder' => __( 'On backorder', 'performant-quick-order' ),
		);

		$html = sprintf( ' data-perfqo-variations="%s"', esc_url( rest_url( 'performant-quick-order/v1/variations' ) ) );
		foreach ( $texts as $key => $text ) {
			$html .= sprintf( ' data-perfqo-text-%s="%s"', $key, esc_attr( $text ) );
		}
		return $html;
	}
}
