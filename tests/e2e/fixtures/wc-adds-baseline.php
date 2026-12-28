<?php
/**
 * Test-only baseline for tests/e2e/list-times.spec.ts (#88). tests/ never ships (.distignore).
 *
 * A POST carrying `perfqo_baseline` (comma-separated product ids) adds each product once with
 * WooCommerce's own add_to_cart(), at template_redirect like our handlers, and nothing else. The
 * spec measures that request with the perf harness on the same page our request goes to, so the
 * difference is what our lines cost beyond WooCommerce's own adds (the idea of LineBudgetTest).
 *
 * @package Performant\QuickOrder
 */

add_action(
	'template_redirect',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- a test-only fixture.
		$ids = isset( $_POST['perfqo_baseline'] ) ? (string) wp_unslash( $_POST['perfqo_baseline'] ) : '';
		if ( '' === $ids || ! function_exists( 'WC' ) || null === WC()->cart ) {
			return;
		}
		foreach ( array_map( 'absint', explode( ',', $ids ) ) as $id ) {
			WC()->cart->add_to_cart( $id, 1 );
		}
	}
);
