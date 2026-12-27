=== Performant Quick Order for WooCommerce ===
Tags: quick order, bulk order, order form, sku, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Type or paste SKUs and quantities, and add every line to the WooCommerce cart at once. Each bad line says why; the good ones still go in.

== Description ==

Performant Quick Order for WooCommerce is in development and not yet released.

== Frequently Asked Questions ==

= Does the mini-cart update after Add all to cart? =

Yes. The form is a full-page submit, so the page is drawn again from the cart: the Mini-Cart block shows the new count, and the classic cart and the Cart block list the added lines. WooCommerce's cart fragments script also refreshes on the page it loads. Other cart-fragments plugins are not tested.

== Changelog ==

= 0.1.0 =
* In development.
* SKU suggestions include published variable products, marked as variable, so a parent can be picked (variations stay listed too).
* The [perfqo_form] shortcode: five SKU and quantity rows, a paste box and an "Add all to cart" button, with each refused line shown again with its message; a "Log in to order" link instead when the form is limited to logged-in customers.
* Add all to cart: each line goes through WooCommerce's own add to cart in order; the page shows how many lines were added and keeps each refused line with its reason. Up to 100 lines at a time; an expired form adds nothing and keeps its rows.
* Pages that show the form send no-cache headers and DONOTCACHEPAGE, so page caches do not share one visitor's form nonce with others.
* A "Quick Order Form" block (performant/quick-order) in the block editor, printing the same form as the shortcode.
* WooCommerce → Settings → Products → "Only logged-in customers" (off by default): guests see a log-in link instead of the form. Stored without autoload.
* Site Health → Info: a "Performant Quick Order" section, copied by "Copy site info to clipboard", with the plugin and WooCommerce versions, the logged-in setting, the lines per submit and the kind of cart page. It holds no SKU, product name, user or email.
