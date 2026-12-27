<?php
/**
 * Order again: a customer's own past order through the same add to cart (SPEC F12).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Orders;

use Performant\QuickOrder\Cart\Adder;
use Performant\QuickOrder\Lines\Parser;
use Performant\QuickOrder\Lines\Resolver;
use Performant\QuickOrder\Messages;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Checks the nonce and ownership, turns an order's product lines into resolved lines and runs
 * each through Cart\Adder. One bad line never blocks the others (Must never 2). No price is read
 * (Must never 3) and nothing is stored (Must never 4): the result lives for this request only.
 *
 * @phpstan-import-type Result from \Performant\QuickOrder\Form\Renderer
 * @phpstan-import-type FailedLine from \Performant\QuickOrder\Form\Renderer
 */
final class Reorder {

	/**
	 * This request's result, or null when nothing was submitted.
	 *
	 * @var array|null
	 * @phpstan-var Result|null
	 */
	private static ?array $result = null;

	/**
	 * Hook the POST. WooCommerce's cart and session are loaded by template_redirect.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_handle' ) );
	}

	/**
	 * Handle the request when it is a POST with perfqo_reorder; any other request returns at once.
	 */
	public static function maybe_handle(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks the button was pressed; handle() verifies the nonce.
		if ( 'post' !== $method || ! isset( $_POST['perfqo_reorder'] ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle() verifies the nonce before anything is added.
		$order_id = absint( wp_unslash( $_POST['perfqo_reorder'] ) );
		$nonce    = isset( $_POST['perfqo_reorder_nonce'] ) && is_string( $_POST['perfqo_reorder_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['perfqo_reorder_nonce'] ) )
			: '';
		// phpcs:enable
		self::handle( $order_id, $nonce );
	}

	/**
	 * The order statuses that may be ordered again (shared with the button).
	 *
	 * @return array<int, string>
	 */
	public static function statuses(): array {
		$statuses = apply_filters( 'perfqo_reorder_statuses', array( 'completed', 'processing' ) );
		return is_array( $statuses ) ? array_values( array_filter( $statuses, 'is_string' ) ) : array();
	}

	/**
	 * The result of this request's reorder; null when there was none.
	 *
	 * @return array|null
	 * @phpstan-return Result|null
	 */
	public static function result(): ?array {
		return self::$result;
	}

	/**
	 * Forget the result (tests).
	 */
	public static function reset(): void {
		self::$result = null;
	}

	/**
	 * Run a reorder.
	 *
	 * @param int    $order_id The order to repeat.
	 * @param string $nonce    Nonce for perfqo_reorder_<order id>.
	 * @return array
	 * @phpstan-return Result
	 */
	public static function handle( int $order_id, string $nonce ): array {
		if ( ! is_user_logged_in() || ! function_exists( 'WC' ) || null === WC()->cart ) {
			return self::finish( 0, array(), Messages::text( 'cannot_reorder' ) );
		}
		if ( ! wp_verify_nonce( $nonce, 'perfqo_reorder_' . $order_id ) ) {
			return self::finish( 0, array(), Messages::text( 'expired' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order
			|| (int) $order->get_customer_id() !== get_current_user_id()
			|| ! $order->has_status( self::statuses() ) ) {
			return self::finish( 0, array(), Messages::text( 'cannot_reorder' ) );
		}

		$items = array_values( $order->get_items( 'line_item' ) );
		if ( count( $items ) > Parser::max_lines() ) {
			return self::finish( 0, array(), Messages::text( 'too_many' ) );
		}

		$resolver = new Resolver();
		$adder    = new Adder();
		$added    = 0;
		$failed   = array();
		foreach ( $items as $index => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$qty   = (int) $item->get_quantity();
			$line  = $index + 1;
			$pair  = self::add_item( $item, $line, $resolver, $adder );
			$text  = $pair[0];
			$label = $pair[1];
			if ( null === $text ) {
				++$added;
			} else {
				$failed[] = array(
					'line'    => $line,
					'sku'     => $label,
					'raw_qty' => (string) $qty,
					'text'    => $text,
					'hint'    => '',
				);
			}
		}

		return self::finish( $added, $failed, null );
	}

	/**
	 * Add one order line.
	 *
	 * @param WC_Order_Item_Product $item     The order line.
	 * @param int                   $line     1-based line number.
	 * @param Resolver              $resolver Resolver.
	 * @param Adder                 $adder    Adder.
	 * @return array{0: ?string, 1: string} Message (null when added) and the line's label.
	 */
	private static function add_item( WC_Order_Item_Product $item, int $line, Resolver $resolver, Adder $adder ): array {
		$product_id = (int) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
		$product    = $product_id > 0 ? wc_get_product( $product_id ) : false;
		$sku        = $product instanceof WC_Product ? $product->get_sku() : '';
		$label      = '' !== $sku ? $sku : $item->get_name();

		$code = self::refusal( $product, $resolver );
		if ( is_string( $code ) ) {
			return array( Messages::text( $code, $line, $label ), $label );
		}
		$resolved = $code;

		if ( $item->get_variation_id() > 0 ) {
			$resolved['variation'] = self::variation_values( $item, $resolved['variation'] ?? array() );
			if ( in_array( '', $resolved['variation'], true ) ) {
				return array( Messages::text( 'needs_choice', $line, $label ), $label );
			}
		}

		$outcome = $adder->add( $resolved, max( 1, (int) $item->get_quantity() ) );
		if ( $outcome['added'] ) {
			return array( null, $label );
		}
		return array( Messages::text( 'refused', $line, $label, $outcome['text'] ), $label );
	}

	/**
	 * Resolve a product: the error code (string) or the resolved line (array).
	 *
	 * @param WC_Product|false $product  The product, if it still exists.
	 * @param Resolver         $resolver Resolver.
	 * @return string|array<string,mixed>
	 */
	private static function refusal( $product, Resolver $resolver ) {
		if ( ! $product instanceof WC_Product ) {
			return 'no_longer_available';
		}
		$resolved = $resolver->resolve_product( $product );
		$error    = $resolved['error'] ?? '';
		if ( 'needs_choice' === $error ) {
			return 'needs_choice';
		}
		if ( '' !== $error ) {
			return in_array( $error, array( 'not_found', 'not_purchasable' ), true ) ? 'no_longer_available' : $error;
		}
		return $product->is_purchasable() ? $resolved : 'no_longer_available';
	}

	/**
	 * The attribute values the buyer ordered: the item's meta, else the variation's own value.
	 *
	 * WooCommerce stores them as item meta keyed without the "attribute_" prefix
	 * (WC_Order_Item_Product::set_variation()), and its own order-again reads them back the same way.
	 *
	 * @param WC_Order_Item_Product $item      The order line.
	 * @param array<string,string>  $variation The variation's own attributes, keyed attribute_*.
	 * @return array<string,string>
	 */
	private static function variation_values( WC_Order_Item_Product $item, array $variation ): array {
		$values = array();
		foreach ( $variation as $key => $own ) {
			$saved          = $item->get_meta( str_replace( 'attribute_', '', (string) $key ), true );
			$values[ $key ] = is_string( $saved ) && '' !== $saved ? wp_strip_all_tags( $saved ) : (string) $own;
		}
		return $values;
	}

	/**
	 * Keep the result for this request and return it.
	 *
	 * @param int         $added  Lines added.
	 * @param array       $failed Failed lines.
	 * @param string|null $notice Whole-request notice.
	 * @phpstan-param list<FailedLine> $failed
	 * @return array
	 * @phpstan-return Result
	 */
	private static function finish( int $added, array $failed, ?string $notice ): array {
		self::$result = array(
			'added'  => $added,
			'failed' => $failed,
			'notice' => $notice,
		);
		return self::$result;
	}
}
