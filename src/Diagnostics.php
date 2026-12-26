<?php
/**
 * Diagnostics: the "Performant Quick Order" section in Site Health → Info (SPEC F10, §9 component 13).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder;

/**
 * Adds one section to the text that Site Health's "Copy site info to clipboard" button copies. Only versions and
 * the setting: no SKU, product name, user or email, because the text is pasted into support requests (SPEC §13).
 */
final class Diagnostics {

	/**
	 * The section's key in the debug information array.
	 */
	public const SECTION = 'performant-quick-order';

	/**
	 * Hook the section into Site Health. Called only in the admin (Plugin::boot), so the front end never loads it.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Add the section after WordPress's own sections.
	 *
	 * @param array<string,mixed> $info The sections Site Health has so far.
	 * @return array<string,mixed>
	 */
	public static function add_section( array $info ): array {
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Quick Order', 'performant-quick-order' ),
			'fields' => self::fields(),
		);
		return $info;
	}

	/**
	 * The section's fields, in the order Site Health shows them.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function fields(): array {
		return array(
			'plugin_version'      => self::field( __( 'Plugin version', 'performant-quick-order' ), PERFQO_VERSION ),
			'woocommerce_version' => self::field( __( 'WooCommerce version', 'performant-quick-order' ), self::woocommerce_version() ),
			'logged_in_only'      => self::field( __( 'Only logged-in customers', 'performant-quick-order' ), self::logged_in_only() ),
			'max_lines'           => self::field( __( 'Lines per submit', 'performant-quick-order' ), (string) Lines\Parser::max_lines() ),
			'cart_page'           => self::field( __( 'Cart page', 'performant-quick-order' ), self::cart_page() ),
		);
	}

	/**
	 * One field in the shape Site Health expects. None is marked private: none holds a secret.
	 *
	 * @param string $label The field's label.
	 * @param string $value The field's value.
	 * @return array<string,string>
	 */
	private static function field( string $label, string $value ): array {
		return array(
			'label' => $label,
			'value' => $value,
		);
	}

	/**
	 * The WooCommerce version, or a note that it is not loaded.
	 *
	 * @return string
	 */
	private static function woocommerce_version(): string {
		return defined( 'WC_VERSION' ) ? (string) WC_VERSION : __( 'Not active', 'performant-quick-order' );
	}

	/**
	 * Yes when the "Only logged-in customers" setting is ticked.
	 *
	 * @return string
	 */
	private static function logged_in_only(): string {
		return 'yes' === get_option( Access::OPTION, 'no' ) ? __( 'Yes', 'performant-quick-order' ) : __( 'No', 'performant-quick-order' );
	}

	/**
	 * Which kind of cart the shop's cart page holds: the block, the shortcode, or neither.
	 *
	 * @return string
	 */
	private static function cart_page(): string {
		$page = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'cart' ) : -1;
		$post = $page > 0 ? get_post( $page ) : null;

		if ( null === $post ) {
			return __( 'Not set', 'performant-quick-order' );
		}
		if ( has_block( 'woocommerce/cart', $post ) ) {
			return __( 'Cart block', 'performant-quick-order' );
		}
		if ( has_shortcode( $post->post_content, 'woocommerce_cart' ) ) {
			return __( 'Cart shortcode', 'performant-quick-order' );
		}
		return __( 'Not set', 'performant-quick-order' );
	}
}
