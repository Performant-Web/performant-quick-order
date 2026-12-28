<?php
/**
 * Diagnostics: the "Performant Quick Order" section in Site Health → Info (SPEC F10, §9 component 13, §13).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Diagnostics;
use WP_UnitTestCase;

/**
 * Covers the section's fields, that it holds nothing personal, and that the front end never attaches it.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Diagnostics::register();
	}

	public function tear_down() {
		remove_all_filters( 'debug_information' );
		delete_option( Access::OPTION );
		delete_option( 'woocommerce_cart_page_id' );
		remove_all_filters( 'perfqo_max_lines' );
		parent::tear_down();
	}

	/**
	 * The section as Site Health builds it.
	 *
	 * @return array<string,mixed>
	 */
	private function section(): array {
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook, read as it runs.
		return $info[ Diagnostics::SECTION ];
	}

	/**
	 * The value of one field of the section.
	 *
	 * @param string $key The field's key.
	 * @return string
	 */
	private function value( string $key ): string {
		return (string) $this->section()['fields'][ $key ]['value'];
	}

	public function test_section_holds_the_five_fields_in_order() {
		$this->assertSame(
			array( 'plugin_version', 'woocommerce_version', 'logged_in_only', 'max_lines', 'cart_page' ),
			array_keys( $this->section()['fields'] )
		);
		$this->assertSame( 'Performant Quick Order', $this->section()['label'] );
	}

	public function test_plugin_version_is_the_version_constant() {
		$this->assertSame( PERFQO_VERSION, $this->value( 'plugin_version' ) );
	}

	public function test_woocommerce_version_is_the_running_wc_version() {
		if ( ! defined( 'WC_VERSION' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->assertSame( WC_VERSION, $this->value( 'woocommerce_version' ) );
	}

	public function test_setting_reads_no_when_unset() {
		delete_option( Access::OPTION );
		$this->assertSame( 'No', $this->value( 'logged_in_only' ) );
	}

	public function test_setting_reads_yes_when_yes() {
		update_option( Access::OPTION, 'yes', false );
		$this->assertSame( 'Yes', $this->value( 'logged_in_only' ) );
	}

	public function test_lines_per_submit_is_the_capped_filter_result() {
		$this->assertSame( '100', $this->value( 'max_lines' ) );

		add_filter( 'perfqo_max_lines', static fn() => 900 );
		$this->assertSame( '500', $this->value( 'max_lines' ) );
	}

	public function test_cart_page_reads_not_set_without_a_cart_page() {
		delete_option( 'woocommerce_cart_page_id' );
		$this->assertSame( 'Not set', $this->value( 'cart_page' ) );
	}

	public function test_cart_page_reads_cart_block_or_shortcode() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}

		$block = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:woocommerce/cart /-->',
			)
		);
		update_option( 'woocommerce_cart_page_id', $block );
		$this->assertSame( 'Cart block', $this->value( 'cart_page' ) );

		$shortcode = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[woocommerce_cart]',
			)
		);
		update_option( 'woocommerce_cart_page_id', $shortcode );
		$this->assertSame( 'Cart shortcode', $this->value( 'cart_page' ) );
	}

	public function test_section_holds_no_sku_name_or_email() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();

		$product = new \WC_Product_Simple();
		$product->set_name( 'Secret Widget' );
		$product->set_sku( 'SECRET-SKU-1' );
		$product->set_regular_price( '10' );
		$product->set_status( 'publish' );
		$product->save();

		$customer = self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => 'diag@example.com',
			)
		);
		wp_set_current_user( $customer );
		WC()->cart->add_to_cart( $product->get_id(), 1 );

		$text = serialize( $this->section() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Only compared as text, never unserialized.
		$this->assertStringNotContainsString( 'SECRET-SKU-1', $text );
		$this->assertStringNotContainsString( 'Secret Widget', $text );
		$this->assertStringNotContainsString( 'diag@example.com', $text );

		WC()->cart->empty_cart();
	}

	public function test_nothing_is_attached_before_register() {
		remove_all_filters( 'debug_information' );
		$this->assertFalse( has_filter( 'debug_information', array( Diagnostics::class, 'add_section' ) ) );

		Diagnostics::register();
		$this->assertNotFalse( has_filter( 'debug_information', array( Diagnostics::class, 'add_section' ) ) );
	}
}
