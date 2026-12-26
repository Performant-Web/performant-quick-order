<?php
/**
 * Adder: one resolved line through WooCommerce's add_to_cart (SPEC F2, F8).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Cart;

/**
 * Adds a line the way the product page does, so every validation filter,
 * stock check and Quantity Rule runs. Never sets prices or writes the cart directly.
 */
class Adder {

	/**
	 * Add one resolved line.
	 *
	 * @param array<string,mixed> $resolved Resolver::resolve()'s success shape.
	 * @param int                 $qty      Quantity.
	 * @return array{added: bool, text: string}
	 */
	public function add( array $resolved, int $qty ): array {
		$before = wc_get_notices();

		$product_id   = (int) ( $resolved['product_id'] ?? 0 );
		$variation_id = (int) ( $resolved['variation_id'] ?? 0 );
		$variation    = (array) ( $resolved['variation'] ?? array() );

		// WC_Cart::add_to_cart() does not run this filter; WooCommerce's own form handler does, before calling it.
		// So the Adder runs it too, or Quantity Rules and stock-style validators are skipped (SPEC §6 Must never 6).
		// AdderTest proves it runs once per line (#22); if a release ever runs it inside add_to_cart, that test fails.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $qty, $variation_id, $variation );
		$key    = $passed ? WC()->cart->add_to_cart( $product_id, $qty, $variation_id, $variation ) : false;

		$after = wc_get_notices();
		$text  = $key ? '' : $this->new_errors( $before, $after );

		// Neither our refusals nor another plugin's notices belong on the next page: the form shows its own summary.
		wc_set_notices( $before );

		return array(
			'added' => (bool) $key,
			'text'  => $text,
		);
	}

	/**
	 * The error notices added since $before, as plain text.
	 *
	 * @param array<string,mixed> $before Notices before the call.
	 * @param array<string,mixed> $after  Notices after the call.
	 * @return string
	 */
	private function new_errors( array $before, array $after ): string {
		$old   = isset( $before['error'] ) ? count( $before['error'] ) : 0;
		$new   = array_slice( $after['error'] ?? array(), $old );
		$texts = array();
		foreach ( $new as $notice ) {
			$message = is_array( $notice ) ? ( $notice['notice'] ?? '' ) : (string) $notice;
			$message = trim( wp_strip_all_tags( $message ) );
			if ( '' !== $message ) {
				$texts[] = $message;
			}
		}
		return implode( ' ', $texts );
	}
}
