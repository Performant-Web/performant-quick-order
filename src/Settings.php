<?php
/**
 * The "Only logged-in customers" option, shown in WooCommerce → Settings → Products (SPEC F10, §9 component 12).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder;

/**
 * Adds one checkbox to the Products tab's General section. WooCommerce saves it through its own settings API,
 * so there is no screen, menu or notice of ours (SPEC §9).
 */
final class Settings {

	/**
	 * Hook the field into WooCommerce's Products settings. Called only in the admin (Plugin::boot), so the front
	 * end never loads it.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_settings_products', array( self::class, 'add_fields' ), 10, 2 );
	}

	/**
	 * Add the field to the General section (the '' section) only, before its sectionend row.
	 *
	 * @param array<int,array<string,mixed>> $settings The fields WooCommerce has for the section so far.
	 * @param string                         $section  The section being built: '' for General, 'inventory', 'downloadable', ...
	 * @return array<int,array<string,mixed>>
	 */
	public static function add_fields( array $settings, string $section ): array {
		if ( '' !== $section ) {
			return $settings;
		}

		// WooCommerce's sectionend row closes the section, so the new fields go in front of it.
		$end = count( $settings ) - 1;
		if ( $end < 0 || 'sectionend' !== ( $settings[ $end ]['type'] ?? '' ) ) {
			return array_merge( $settings, self::fields() );
		}

		return array_merge( array_slice( $settings, 0, $end ), self::fields(), array_slice( $settings, $end ) );
	}

	/**
	 * The title row and the checkbox. The text is admin text, named by SPEC §9.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function fields(): array {
		return array(
			array(
				'title' => __( 'Quick order form', 'performant-quick-order' ),
				'type'  => 'title',
				'id'    => 'perfqo_quick_order_options',
			),
			array(
				'title'    => __( 'Who may order', 'performant-quick-order' ),
				'type'     => 'checkbox',
				'id'       => Access::OPTION,
				'desc'     => __( 'Only logged-in customers', 'performant-quick-order' ),
				'desc_tip' => __( 'Guests see a link to log in instead of the form.', 'performant-quick-order' ),
				'default'  => 'no',
				'autoload' => false,
			),
		);
	}
}
