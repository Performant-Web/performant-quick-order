<?php
/**
 * Uninstall removes the option on every site and touches nothing else (SPEC §14).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use WP_UnitTestCase;

/**
 * Covers uninstall.php.
 */
class LifecycleTest extends WP_UnitTestCase {

	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// WordPress core's own constant, set by core when it runs uninstall.php.
			define( 'WP_UNINSTALL_PLUGIN', 'performant-quick-order/performant-quick-order.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
		include PERFQO_DIR . '/uninstall.php';
	}

	public function test_uninstall_removes_the_option_and_leaves_products_alone() {
		update_option( 'perfqo_logged_in_only', 'yes' );
		$product = new \WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_sku( 'LIFE-1' );
		$id = $product->save();

		$this->uninstall();

		$this->assertFalse( get_option( 'perfqo_logged_in_only' ) );
		$this->assertSame( 'LIFE-1', get_post_meta( $id, '_sku', true ) );
		$this->assertSame( 'LIFE-1', wc_get_product( $id )->get_sku() );
	}

	/**
	 * Every site of a network loses the option.
	 *
	 * @group ms-required
	 */
	public function test_uninstall_removes_the_option_on_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$other = self::factory()->blog->create();
		update_option( 'perfqo_logged_in_only', 'yes' );
		switch_to_blog( $other );
		update_option( 'perfqo_logged_in_only', 'yes' );
		restore_current_blog();

		$this->uninstall();

		$this->assertFalse( get_option( 'perfqo_logged_in_only' ) );
		switch_to_blog( $other );
		$this->assertFalse( get_option( 'perfqo_logged_in_only' ) );
		restore_current_blog();
	}
}
