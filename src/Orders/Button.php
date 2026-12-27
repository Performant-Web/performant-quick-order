<?php
/**
 * "Order again" in My Account, and the summary after a reorder (SPEC F12 boxes 1 and 2).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Orders;

use Performant\QuickOrder\Form\Renderer;
use WC_Order;

/**
 * Prints the button on an eligible order's page, links to it from the Orders list and shows
 * Reorder's result on the page it posts back to. Reads only the order WooCommerce already loaded:
 * no queries, no script, no style (SPEC §10).
 */
final class Button {

	/**
	 * The form's id, which the Orders list entry links to.
	 */
	private const ANCHOR = 'perfqo-reorder';

	/**
	 * Hook the classic My Account templates. Other pages never run these hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'list_action' ), 10, 2 );
		// Before WooCommerce's own button (10), so removing it takes effect in this same run.
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render_form' ), 9 );
		// After WooCommerce's notices (5), before the endpoint's content (10).
		add_action( 'woocommerce_account_content', array( self::class, 'render_summary' ), 7 );
	}

	/**
	 * Whether the signed-in customer may order this order again.
	 *
	 * @param WC_Order $order The order WooCommerce loaded.
	 * @return bool
	 */
	public static function eligible( WC_Order $order ): bool {
		return is_user_logged_in()
			&& (int) $order->get_customer_id() === get_current_user_id()
			&& $order->has_status( Reorder::statuses() );
	}

	/**
	 * Add "Order again" to the Orders list. WooCommerce renders that column as links, so it leads
	 * to the order's page and its button, which posts. Not added on the order's page itself, where
	 * WooCommerce shows the same actions and the button is already there.
	 *
	 * @param mixed $actions The list's actions.
	 * @param mixed $order   The order.
	 * @return mixed
	 */
	public static function list_action( $actions, $order ) {
		if ( ! is_array( $actions ) || ! $order instanceof WC_Order
			|| ! is_wc_endpoint_url( 'orders' ) || ! self::eligible( $order ) ) {
			return $actions;
		}
		$actions['perfqo_order_again'] = array(
			'url'  => $order->get_view_order_url() . '#' . self::ANCHOR,
			'name' => __( 'Order again', 'performant-quick-order' ),
		);
		return $actions;
	}

	/**
	 * The button on the order's page in My Account. It replaces WooCommerce's own "Order again"
	 * there, so the buyer sees one, the one that reports every line.
	 *
	 * @param mixed $order The order.
	 */
	public static function render_form( $order ): void {
		if ( ! $order instanceof WC_Order || ! is_wc_endpoint_url( 'view-order' ) || ! self::eligible( $order ) ) {
			return;
		}
		remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );

		$id = $order->get_id();
		printf(
			'<form method="post" action="%1$s" class="%2$s" id="%2$s"><input type="hidden" name="perfqo_reorder" value="%3$d">%4$s<p><button type="submit" class="button wp-element-button">%5$s</button></p></form>',
			esc_url( $order->get_view_order_url() ),
			esc_attr( self::ANCHOR ),
			(int) $id,
			wp_nonce_field( 'perfqo_reorder_' . $id, 'perfqo_reorder_nonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's escaped markup.
			esc_html__( 'Order again', 'performant-quick-order' )
		);
	}

	/**
	 * The result of this request's reorder, on the page the button posted to.
	 */
	public static function render_summary(): void {
		$result = Reorder::result();
		if ( null === $result ) {
			return;
		}
		echo Renderer::summary( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Renderer::summary().
	}
}
