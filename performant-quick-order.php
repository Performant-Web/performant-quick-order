<?php
/**
 * Plugin Name:       Performant Quick Order for WooCommerce
 * Description:       Type or paste SKUs and quantities, and add every line to the WooCommerce cart at once. Each bad line says why; the good ones still go in.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.4.1
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-quick-order
 *
 * @package Performant\QuickOrder
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFQO_VERSION', '0.1.0' );
define( 'PERFQO_FILE', __FILE__ );
define( 'PERFQO_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\QuickOrder\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\QuickOrder\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\QuickOrder\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\QuickOrder\Plugin::class, 'boot' ) );
