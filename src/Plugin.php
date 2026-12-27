<?php
/**
 * Plugin entry point.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// WooCommerce loads after us, so it is known only now. Without it: a notice and nothing else (SPEC §14).
		if ( Requirements::unmet_woocommerce( defined( 'WC_VERSION' ) ? WC_VERSION : null ) ) {
			add_action( 'admin_notices', array( Requirements::class, 'render_woocommerce_notice' ) );
			return;
		}

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		Form\Renderer::register();
		Form\Handler::register();
		Orders\Reorder::register();
		Orders\Button::register();
		Form\Cacheless::register();
		Rest\SkuSearch::register();
		Rest\Variations::register();
		Blocks\Register::register();

		// The setting lives on WooCommerce's settings screen, so the front end never loads it (SPEC §10).
		if ( is_admin() ) {
			Settings::register();
			Diagnostics::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfqo_loaded' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFQO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFQO_FILE, true );
		}
	}
}
