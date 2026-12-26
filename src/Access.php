<?php
/**
 * Who may use the form.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder;

/**
 * The "Only logged-in customers" gate (SPEC F1 box 2, §9 component 11).
 */
final class Access {

	/**
	 * The option the setting is stored in, WooCommerce checkbox format ('yes' or 'no'), autoload off.
	 */
	public const OPTION = 'perfqo_logged_in_only';

	/**
	 * Whether the current visitor may use the form.
	 *
	 * @return bool
	 */
	public static function can_use(): bool {
		return 'yes' !== get_option( self::OPTION, 'no' ) || is_user_logged_in();
	}

	/**
	 * Where a guest logs in: the shop's My account page when it has one, else wp-login.php
	 * returning to this page.
	 *
	 * @return string
	 */
	public static function login_url(): string {
		if ( function_exists( 'wc_get_page_id' ) && function_exists( 'wc_get_page_permalink' ) && wc_get_page_id( 'myaccount' ) > 0 ) {
			return (string) wc_get_page_permalink( 'myaccount' );
		}
		$here = get_permalink();
		return wp_login_url( false !== $here ? $here : '' );
	}
}
