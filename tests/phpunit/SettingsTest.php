<?php
/**
 * Settings: the "Only logged-in customers" checkbox in WooCommerce → Settings → Products (SPEC F10, §9 component 12).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Settings;
use WP_UnitTestCase;

/**
 * Covers the field's shape, that WooCommerce's save stores it unautoloaded, and that registering it costs no queries.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Settings::register();
	}

	public function tear_down() {
		remove_all_filters( 'woocommerce_get_settings_products' );
		unset( $_POST[ Access::OPTION ] );
		parent::tear_down();
	}

	/**
	 * The General section's fields, as WooCommerce builds them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function general_fields(): array {
		return apply_filters( 'woocommerce_get_settings_products', array(), '' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook, read as they run it.
	}

	/**
	 * The field with the plugin's option id, or null.
	 *
	 * @param array<int,array<string,mixed>> $fields The section's fields.
	 * @return array<string,mixed>|null
	 */
	private function option_field( array $fields ): ?array {
		foreach ( $fields as $field ) {
			if ( isset( $field['id'] ) && Access::OPTION === $field['id'] ) {
				return $field;
			}
		}
		return null;
	}

	public function test_general_section_has_the_checkbox_off_by_default_and_not_autoloaded() {
		$field = $this->option_field( $this->general_fields() );

		$this->assertNotNull( $field, 'the checkbox is in the General section' );
		$this->assertSame( 'checkbox', $field['type'] );
		$this->assertSame( 'no', $field['default'] );
		$this->assertFalse( $field['autoload'] );
		$this->assertSame( 'Only logged-in customers', $field['desc'] );
	}

	public function test_checkbox_is_not_added_to_the_inventory_section() {
		$fields = apply_filters( 'woocommerce_get_settings_products', array(), 'inventory' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.

		$this->assertNull( $this->option_field( $fields ) );
	}

	public function test_checkbox_sits_before_the_section_end_marker() {
		$existing = array(
			array(
				'type' => 'title',
				'id'   => 'general',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'general',
			),
		);
		$fields   = apply_filters( 'woocommerce_get_settings_products', $existing, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.

		$this->assertSame( 'sectionend', end( $fields )['type'], 'the section still ends with its sectionend row' );
		$this->assertNotNull( $this->option_field( array_slice( $fields, 0, -1 ) ) );
	}

	public function test_saving_the_ticked_box_stores_yes_unautoloaded_and_limits_guests() {
		if ( ! class_exists( 'WC_Admin_Settings' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}

		$_POST[ Access::OPTION ] = 'yes';
		\WC_Admin_Settings::save_fields( $this->general_fields() );

		$this->assertSame( 'yes', get_option( Access::OPTION ) );

		// Read the row itself: WordPress 6.6+ writes 'off', older releases 'no'. Either way it is not autoloaded.
		global $wpdb;
		$autoload = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the autoload column has no API.
			$wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Access::OPTION )
		);
		$this->assertNotContains( $autoload, array( 'yes', 'on', 'auto-on' ), 'the option is stored with autoload off' );

		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( Access::OPTION, wp_load_alloptions() );

		wp_set_current_user( 0 );
		$this->assertFalse( Access::can_use() );
	}

	public function test_registering_runs_no_queries() {
		global $wpdb;
		$before = $wpdb->num_queries;

		Settings::register();

		$this->assertSame( $before, $wpdb->num_queries, 'hooking the field reads nothing from the database' );
	}
}
