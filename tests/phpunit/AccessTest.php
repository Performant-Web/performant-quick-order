<?php
/**
 * Access: who may use the form (SPEC F1 box 2).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use WP_UnitTestCase;

/**
 * Covers Access::can_use() and the shortcode's login message.
 */
class AccessTest extends WP_UnitTestCase {

	public function test_guest_can_use_when_option_missing() {
		delete_option( 'perfqo_logged_in_only' );
		wp_set_current_user( 0 );
		$this->assertTrue( Access::can_use() );
	}

	public function test_guest_can_use_when_option_no() {
		update_option( 'perfqo_logged_in_only', 'no', false );
		wp_set_current_user( 0 );
		$this->assertTrue( Access::can_use() );
		$this->assertStringContainsString( '<form', do_shortcode( '[perfqo_form]' ) );
	}

	public function test_guest_gets_login_link_and_no_form_when_limited() {
		update_option( 'perfqo_logged_in_only', 'yes', false );
		wp_set_current_user( 0 );
		$this->assertFalse( Access::can_use() );

		$html = do_shortcode( '[perfqo_form]' );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertMatchesRegularExpression( '#<p class="perfqo-login"><a href="[^"]+">Log in to order</a></p>#', $html );
	}

	public function test_customer_gets_the_form_when_limited() {
		update_option( 'perfqo_logged_in_only', 'yes', false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertTrue( Access::can_use() );
		$this->assertStringContainsString( '<form', do_shortcode( '[perfqo_form]' ) );
	}

	public function test_login_link_goes_to_my_account_page_when_it_exists() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'My account',
			)
		);
		update_option( 'woocommerce_myaccount_page_id', $page );
		update_option( 'perfqo_logged_in_only', 'yes', false );
		wp_set_current_user( 0 );

		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $page ) ) . '"', do_shortcode( '[perfqo_form]' ) );
	}

	public function test_login_link_falls_back_to_wp_login() {
		delete_option( 'woocommerce_myaccount_page_id' );
		update_option( 'perfqo_logged_in_only', 'yes', false );
		wp_set_current_user( 0 );

		$this->assertStringContainsString( 'wp-login.php', do_shortcode( '[perfqo_form]' ) );
	}
}
