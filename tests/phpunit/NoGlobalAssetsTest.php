<?php
/**
 * No page without the form gets any of our code (P2, Must never 7).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use WP_UnitTestCase;

/**
 * Front-end pages that don't print the form.
 */
class NoGlobalAssetsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_dequeue_script( 'perfqo-suggest' );
		wp_dequeue_script( 'perfqo-variation-picker' );
	}

	private function assert_no_perfqo_assets(): void {
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		foreach ( array( wp_scripts(), wp_styles() ) as $assets ) {
			foreach ( $assets->queue as $handle ) {
				$this->assertStringNotContainsString( 'perfqo', (string) $handle );
			}
		}
	}

	public function test_page_without_form_has_no_assets(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assert_no_perfqo_assets();
	}

	public function test_product_page_has_no_assets_and_no_add_to_cart_hooks(): void {
		if ( ! post_type_exists( 'product' ) ) {
			register_post_type( 'product', array( 'public' => true ) );
		}
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assert_no_perfqo_assets();

		global $wp_filter;
		foreach ( $wp_filter as $name => $hook ) {
			if ( false === strpos( (string) $name, 'add_to_cart' ) ) {
				continue;
			}
			foreach ( $hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $cb ) {
					$fn  = $cb['function'];
					$cls = is_array( $fn ) ? ( is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0] ) : '';
					$this->assertStringNotContainsString( 'Performant\\QuickOrder', $cls, "Our callback is on $name" );
				}
			}
		}
	}
}
