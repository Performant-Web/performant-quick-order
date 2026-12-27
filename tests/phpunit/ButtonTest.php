<?php
/**
 * Order again button tests (SPEC F12 boxes 1 and 2).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Orders\Button;
use Performant\QuickOrder\Orders\Reorder;
use WP_UnitTestCase;

/**
 * Covers Orders\Button: the form on the order's page, the Orders list entry and the summary.
 */
class ButtonTest extends WP_UnitTestCase {

	/**
	 * The signed-in customer.
	 *
	 * @var int
	 */
	private int $user;

	/**
	 * The My Account page id before a test replaced it, if one did.
	 *
	 * @var mixed
	 */
	private $account_page = null;

	/**
	 * Needs WooCommerce and a signed-in customer.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Reorder::reset();
		$this->user = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $this->user );
	}

	/**
	 * Restore the endpoint, the filters and WooCommerce's own button.
	 */
	public function tear_down() {
		$this->endpoint( null );
		Reorder::reset();
		remove_all_filters( 'perfqo_reorder_statuses' );
		if ( null !== $this->account_page ) {
			update_option( 'woocommerce_myaccount_page_id', $this->account_page );
		}
		if ( ! has_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' ) ) {
			add_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
		}
		parent::tear_down();
	}

	/**
	 * Make the request a My Account endpoint (null: none).
	 *
	 * @param string|null $endpoint Endpoint slug.
	 */
	private function endpoint( ?string $endpoint ): void {
		global $wp;
		unset( $wp->query_vars['view-order'], $wp->query_vars['orders'] );
		if ( null !== $endpoint ) {
			$wp->query_vars[ $endpoint ] = 'view-order' === $endpoint ? '1' : '';
		}
	}

	/**
	 * An order with one product.
	 *
	 * @param string $status Order status.
	 * @param int    $owner  Customer id (0 = the signed-in one).
	 * @return \WC_Order
	 */
	private function order( string $status = 'completed', int $owner = 0 ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();
		$order = wc_create_order( array( 'customer_id' => $owner ? $owner : $this->user ) );
		$order->add_product( $product, 1 );
		$order->set_status( $status );
		$order->save();
		return wc_get_order( $order->get_id() );
	}

	/**
	 * What the order's page prints after the order table.
	 *
	 * @param \WC_Order $order The order.
	 * @return string
	 */
	private function view_html( \WC_Order $order ): string {
		$this->endpoint( 'view-order' );
		ob_start();
		Button::render_form( $order );
		return (string) ob_get_clean();
	}

	/**
	 * The Orders list's actions for the order.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string, mixed>
	 */
	private function list_actions( \WC_Order $order ): array {
		$this->endpoint( 'orders' );
		return Button::list_action( array(), $order );
	}

	/**
	 * The owner's completed and processing orders show the form and the list entry.
	 */
	public function test_owner_sees_button_on_eligible_orders() {
		foreach ( array( 'completed', 'processing' ) as $status ) {
			$order = $this->order( $status );
			$id    = $order->get_id();
			$html  = $this->view_html( $order );

			$this->assertStringContainsString( 'id="perfqo-reorder"', $html, $status );
			$this->assertStringContainsString( 'name="perfqo_reorder" value="' . $id . '"', $html, $status );
			$this->assertMatchesRegularExpression( '/name="perfqo_reorder_nonce" value="([^"]+)"/', $html );
			preg_match( '/name="perfqo_reorder_nonce" value="([^"]+)"/', $html, $nonce );
			$this->assertNotFalse( wp_verify_nonce( $nonce[1], 'perfqo_reorder_' . $id ), $status );
			$this->assertStringContainsString( '<button type="submit" class="button wp-element-button">Order again</button>', $html );
			$this->assertStringContainsString( 'action="' . esc_url( $order->get_view_order_url() ) . '"', $html );

			$actions = $this->list_actions( $order );
			$this->assertSame( 'Order again', $actions['perfqo_order_again']['name'], $status );
			$this->assertSame( $order->get_view_order_url() . '#perfqo-reorder', $actions['perfqo_order_again']['url'] );
		}
	}

	/**
	 * Pending, cancelled, another customer's order and a guest get nothing.
	 */
	public function test_ineligible_orders_show_nothing() {
		$other  = self::factory()->user->create( array( 'role' => 'customer' ) );
		$orders = array(
			$this->order( 'pending' ),
			$this->order( 'cancelled' ),
			$this->order( 'completed', $other ),
		);
		foreach ( $orders as $order ) {
			$this->assertSame( '', $this->view_html( $order ) );
			$this->assertSame( array(), $this->list_actions( $order ) );
		}

		$mine = $this->order( 'completed' );
		wp_set_current_user( 0 );
		$this->assertSame( '', $this->view_html( $mine ) );
		$this->assertSame( array(), $this->list_actions( $mine ) );
	}

	/**
	 * The statuses filter widens eligibility.
	 */
	public function test_statuses_filter_widens() {
		$order = $this->order( 'on-hold' );
		$this->assertSame( '', $this->view_html( $order ) );

		add_filter(
			'perfqo_reorder_statuses',
			static function ( $statuses ) {
				$statuses[] = 'on-hold';
				return $statuses;
			}
		);
		$this->assertStringContainsString( 'id="perfqo-reorder"', $this->view_html( $order ) );
		$this->assertArrayHasKey( 'perfqo_order_again', $this->list_actions( $order ) );
	}

	/**
	 * The form only prints on the view-order endpoint; the list entry is not added there (WooCommerce
	 * shows the same actions on the order's page, and the form is already on it).
	 */
	public function test_endpoints() {
		$order = $this->order();

		$this->endpoint( null );
		ob_start();
		Button::render_form( $order );
		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( array(), Button::list_action( array(), $order ) );

		$this->endpoint( 'view-order' );
		$this->assertSame( array(), Button::list_action( array(), $order ) );
	}

	/**
	 * The button and the list entry add no query and no script or style.
	 */
	public function test_no_queries_and_no_assets() {
		global $wpdb;
		$order   = $this->order();
		$scripts = wp_scripts()->queue;
		$styles  = wp_styles()->queue;
		// On a real My Account page the page exists and WooCommerce has built this URL for its own
		// "View" action before ours runs; the test site may not have the page, so make one.
		$this->account_page = get_option( 'woocommerce_myaccount_page_id' );
		$page               = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_myaccount_page_id', $page );
		$order->get_view_order_url();

		$queries = array();
		$log     = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $log );
		$before = $wpdb->num_queries;
		$this->view_html( $order );
		$this->list_actions( $order );
		$after = $wpdb->num_queries;
		remove_filter( 'query', $log );
		$this->assertSame( $before, $after, implode( "\n", $queries ) );
		$this->assertSame( $scripts, wp_scripts()->queue );
		$this->assertSame( $styles, wp_styles()->queue );
	}

	/**
	 * Ours replaces WooCommerce's order again button only where ours printed.
	 */
	public function test_woocommerce_button_replaced_only_where_ours_prints() {
		$hook = 'woocommerce_order_details_after_order_table';
		$this->assertNotFalse( has_action( $hook, 'woocommerce_order_again_button' ) );

		$this->view_html( $this->order( 'pending' ) );
		$this->assertNotFalse( has_action( $hook, 'woocommerce_order_again_button' ) );

		$this->endpoint( null );
		ob_start();
		Button::render_form( $this->order() );
		ob_end_clean();
		$this->assertNotFalse( has_action( $hook, 'woocommerce_order_again_button' ) );

		$this->view_html( $this->order() );
		$this->assertFalse( has_action( $hook, 'woocommerce_order_again_button' ) );
	}

	/**
	 * Register hooks ours before WooCommerce's button, so removing it takes effect in the same run.
	 */
	public function test_register_hooks() {
		Button::register();
		$this->assertSame( 10, has_filter( 'woocommerce_my_account_my_orders_actions', array( Button::class, 'list_action' ) ) );
		$this->assertLessThan( 10, has_action( 'woocommerce_order_details_after_order_table', array( Button::class, 'render_form' ) ) );
		$this->assertSame( 7, has_action( 'woocommerce_account_content', array( Button::class, 'render_summary' ) ) );
	}

	/**
	 * The summary after a reorder: count, cart link, notice and failed lines.
	 */
	public function test_summary() {
		ob_start();
		Button::render_summary();
		$this->assertSame( '', ob_get_clean() );

		$result = new \ReflectionProperty( Reorder::class, 'result' );
		$result->setAccessible( true );
		$result->setValue(
			null,
			array(
				'added'  => 1,
				'failed' => array(
					array(
						'line'    => 2,
						'sku'     => 'GONE',
						'raw_qty' => '1',
						'text'    => 'Line 2 (GONE): <no longer available>',
						'hint'    => '',
					),
				),
				'notice' => null,
			)
		);
		ob_start();
		Button::render_summary();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<div class="perfqo-summary" role="status">1 line added', $html );
		$this->assertStringContainsString( 'href="' . esc_url( wc_get_cart_url() ) . '"', $html );
		$this->assertStringContainsString( 'View cart', $html );
		$this->assertStringContainsString( '<ul class="perfqo-errors" role="alert"><li>Line 2 (GONE): &lt;no longer available&gt;</li></ul>', $html );
	}
}
