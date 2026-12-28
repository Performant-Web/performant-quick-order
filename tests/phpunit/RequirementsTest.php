<?php
/**
 * Requirement checks: PHP 8.0+ and WordPress 6.8+ (DECISIONS.md row 29).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Requirements;
use WP_UnitTestCase;

/**
 * Covers Requirements::unmet().
 */
class RequirementsTest extends WP_UnitTestCase {

	public function test_minimums_match_the_spec() {
		$this->assertSame( '8.0', Requirements::MIN_PHP );
		$this->assertSame( '6.8', Requirements::MIN_WP );
	}

	public function test_supported_versions_have_no_unmet_requirements() {
		$this->assertSame( array(), Requirements::unmet( '8.0.0', '6.8' ) );
		$this->assertSame( array(), Requirements::unmet( '8.5.1', '7.2-alpha-61000' ) );
	}

	public function test_old_php_is_reported() {
		$unmet = Requirements::unmet( '7.4.33', '6.8' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '8.0', $unmet[0] );
	}

	public function test_old_php_notice_names_the_minimum_and_the_running_version() {
		$this->assertSame(
			array( sprintf( 'Performant Quick Order for WooCommerce needs PHP %1$s or newer; this site runs %2$s.', Requirements::MIN_PHP, '7.4.33' ) ),
			Requirements::unmet( '7.4.33', '6.8' )
		);
	}

	public function test_old_wordpress_is_reported() {
		$unmet = Requirements::unmet( '8.3.0', '6.7.2' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '6.8', $unmet[0] );
	}

	public function test_old_wordpress_notice_names_the_minimum_and_the_running_version() {
		$this->assertSame(
			array( sprintf( 'Performant Quick Order for WooCommerce needs WordPress %1$s or newer; this site runs %2$s.', Requirements::MIN_WP, '6.7.2' ) ),
			Requirements::unmet( '8.3.0', '6.7.2' )
		);
	}

	public function test_old_woocommerce_notice_names_the_minimum_and_the_running_version() {
		$this->assertSame(
			array( sprintf( 'Performant Quick Order for WooCommerce needs WooCommerce %1$s or newer; this site runs %2$s.', Requirements::MIN_WC, '11.1.0' ) ),
			Requirements::unmet_woocommerce( '11.1.0' )
		);
	}

	public function test_both_old_are_both_reported() {
		$this->assertCount( 2, Requirements::unmet( '7.4.0', '6.5' ) );
	}

	public function test_are_met_agrees_with_unmet() {
		$this->assertTrue( Requirements::are_met( '8.0.0', '6.8-RC1' ) );
		$this->assertFalse( Requirements::are_met( '7.4.33', '6.8' ) );
		$this->assertFalse( Requirements::are_met( '8.3.0', '6.7.2' ) );
	}

	public function test_plugin_header_matches_the_minimums() {
		$data = get_plugin_data( PERFQO_FILE, false, false );
		$this->assertSame( Requirements::MIN_PHP, $data['RequiresPHP'] );
		$this->assertSame( Requirements::MIN_WP, $data['RequiresWP'] );
	}

	public function test_missing_woocommerce_is_reported() {
		$unmet = Requirements::unmet_woocommerce( null );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( 'installed and active', $unmet[0] );
	}

	public function test_old_woocommerce_is_reported() {
		$unmet = Requirements::unmet_woocommerce( '11.1.0' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '11.2', $unmet[0] );
		$this->assertStringContainsString( '11.1.0', $unmet[0] );
	}

	public function test_supported_woocommerce_has_no_unmet_requirement() {
		$this->assertSame( array(), Requirements::unmet_woocommerce( '11.2.0' ) );
		$this->assertSame( array(), Requirements::unmet_woocommerce( '11.3.0-rc.1' ) );
	}

	public function test_wc_minimum_matches_the_plugin_header() {
		$header = file_get_contents( PERFQO_FILE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the local plugin header.
		$this->assertSame( 1, preg_match( '/^[ \t\/*#@]*WC requires at least:\s*(\S+)/mi', $header, $m ) );
		$this->assertSame( Requirements::MIN_WC, $m[1] );
	}
}
