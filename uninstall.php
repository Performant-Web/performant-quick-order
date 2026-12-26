<?php
/**
 * Uninstall. Removes the one option, on every site. Products, orders and carts are never touched (SPEC §14).
 *
 * @package Performant\QuickOrder
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$perfqo_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $perfqo_site_ids as $perfqo_site_id ) {
		switch_to_blog( $perfqo_site_id );
		delete_option( 'perfqo_logged_in_only' );
		restore_current_blog();
	}
} else {
	delete_option( 'perfqo_logged_in_only' );
}
