<?php
/**
 * Per-line query budget (SPEC §10).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Cart\Adder;
use Performant\QuickOrder\Lines\Resolver;
use WP_UnitTestCase;

/**
 * Covers the cost of one line.
 */
class LineBudgetTest extends WP_UnitTestCase {

	/**
	 * Needs WooCommerce and a cart.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	/**
	 * Queries run by a callback on a cold object cache. Nothing is skipped, _options included.
	 *
	 * @param callable $call What to measure.
	 * @return int
	 */
	private function cold_queries( callable $call ): int {
		$count   = 0;
		$counter = static function ( $query ) use ( &$count ) {
			++$count;
			return $query;
		};
		wp_cache_flush();
		add_filter( 'query', $counter );
		$call();
		remove_filter( 'query', $counter );
		return $count;
	}

	/**
	 * SPEC §10: "≤ 3 queries per line beyond WooCommerce's own", issue #19. A line is
	 * resolve + add; WooCommerce's own cost is add_to_cart() alone for the same product,
	 * equally cold. The difference is what we add.
	 *
	 * @param string $kind 'simple', 'variation' or 'variable_parent'.
	 * @dataProvider kinds
	 */
	public function test_line_costs_at_most_three_queries_beyond_woocommerce( string $kind ) {
		if ( 'simple' === $kind ) {
			$product = new \WC_Product_Simple();
			$product->set_regular_price( 10 );
			$product->set_sku( 'BUD-1' );
			$product->save();
			$sku       = 'BUD-1';
			$parent_id = $product->get_id();
			$var_id    = 0;
			$attrs     = array();
		} elseif ( 'variable_parent' === $kind ) {
			$this->assert_variable_parent_hint_budget();
			return;
		} else {
			$attribute = new \WC_Product_Attribute();
			$attribute->set_name( 'size' );
			$attribute->set_options( array( 'S', 'M' ) );
			$attribute->set_visible( true );
			$attribute->set_variation( true );
			$parent = new \WC_Product_Variable();
			$parent->set_attributes( array( $attribute ) );
			$parent->save();
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => 'S' ) );
			$variation->set_regular_price( 10 );
			$variation->set_sku( 'BUD-V' );
			$variation->save();
			\WC_Product_Variable::sync( $parent->get_id() );
			$sku       = 'BUD-V';
			$parent_id = $parent->get_id();
			$var_id    = $variation->get_id();
			$attrs     = array( 'attribute_size' => 'S' );
		}

		$baseline = $this->cold_queries(
			static function () use ( $parent_id, $var_id, $attrs ) {
				WC()->cart->add_to_cart( $parent_id, 1, $var_id, $attrs );
			}
		);
		WC()->cart->empty_cart();
		wc_clear_notices();

		$line = $this->cold_queries(
			function () use ( $sku ) {
				$resolved = ( new Resolver() )->resolve( $sku );
				( new Adder() )->add( $resolved, 1 );
			}
		);

		$this->assertCount( 1, WC()->cart->get_cart(), 'The line was added.' );
		$this->assertLessThanOrEqual( 3, $line - $baseline, "line $line, WooCommerce alone $baseline" );
	}

	/**
	 * A refused variable parent with its hint: the lookup, the parent, and of_parent().
	 */
	private function assert_variable_parent_hint_budget(): void {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_sku( 'BUD-P' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( 10 );
		$variation->set_sku( 'BUD-PV' );
		$variation->save();
		\WC_Product_Variable::sync( $parent->get_id() );

		// WooCommerce's own cost here is loading the parent product.
		$parent_id = $parent->get_id();
		$baseline  = $this->cold_queries(
			static function () use ( $parent_id ) {
				wc_get_product( $parent_id );
			}
		);

		$queries = $this->cold_queries(
			static function () {
				$resolved = ( new Resolver() )->resolve( 'BUD-P' );
				\Performant\QuickOrder\Rest\Variations::of_parent( (int) $resolved['product_id'], 10 );
			}
		);
		$this->assertLessThanOrEqual(
			3,
			$queries - $baseline,
			sprintf( 'queries %d, baseline %d', $queries, $baseline )
		);
	}

	/**
	 * Cases.
	 *
	 * @return array
	 */
	public function kinds(): array {
		return array(
			'simple'                    => array( 'simple' ),
			'variation'                 => array( 'variation' ),
			'variable parent with hint' => array( 'variable_parent' ),
		);
	}
}
