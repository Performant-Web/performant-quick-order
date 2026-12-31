=== Performant Quick Order for WooCommerce ===
Contributors: performantweb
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

It needs WooCommerce 11.2 or newer. Without WooCommerce, the plugin shows a notice on the Plugins screen and does nothing else.

== Frequently Asked Questions ==

= Does the mini-cart update after Add all to cart? =

Yes. The form is a full-page submit, so the page is drawn again from the cart: the Mini-Cart block shows the new count, and the classic cart and the Cart block list the added lines. WooCommerce's cart fragments script also refreshes on the page it loads. Other cart-fragments plugins are not tested.

= Why does my CSV say "The file could not be read"? =

A failed upload gives this message. If the form shows no "Upload a CSV" field, file uploads are off on the host; ask your host to turn them on.

Other messages about the file:

* "That file is not a CSV": only files ending in `.csv` are read.
* "That file is too large": the file is over 100 KB. The limit can be raised with the `perfqo_csv_max_bytes` filter, up to 1 MB. The host's `upload_max_filesize` setting also applies.
* "The file has no lines": the CSV has no rows to add.

= Does the CSV upload work with page caching? =

The form page sends no-cache headers and DONOTCACHEPAGE, so page caches that respect them should not store it. A logged-in customer's CSV upload on the form page was tested with a test page cache switched on: the lines reached the cart. Named cache plugins were not installed on the test site, so they were not tested, and neither were host upload limits.

= Can a developer change the suggestion text? =

Yes: the `perfqo_suggestion_label` filter receives the SKU, the product name and the product ID, and returns the text. Tags are stripped, and an empty result shows the default "SKU — name". There is no setting for it.

= Where does "Order again" appear? =

On My Account → Orders, as an "Order again" link on each completed or processing order, and on that order's page in My Account, as an "Order again" button. It does not appear on the thank-you page, in admin screens or in emails. The My Account page is the classic shortcode page; a block-based My Account page was not tested. If an order cannot be ordered again, the message is "You cannot order this again".

= Can buyers search by product ID or barcode? =

Yes. Typing a product's ID or its Global Unique ID (GTIN, UPC, EAN or ISBN) exactly in a row suggests that product first, and picking it fills the row with its SKU. Only products with a SKU are suggested, and the row still adds by SKU.

= Are out-of-stock products suggested? =

Only when WooCommerce allows it. If WooCommerce → Settings → Products → Inventory has "Hide out of stock items from the catalog" ticked, out-of-stock products are left out of the SKU suggestions and of a variable product's variation list. When it is not ticked, they are shown as before. The plugin has no setting of its own for this. Adding still goes through WooCommerce: a typed out-of-stock SKU is refused by WooCommerce.

== Screenshots ==

1. Suggestions under a SKU field: each product's image, SKU and name.

== Changelog ==

= 0.3.0 =
* In development.
* SKU suggestions show each product's image, SKU and name in a list that works by keyboard and screen reader, in place of the browser's plain list.
* SKU suggestions also find a product by its exact ID or Global Unique ID.
* Developers can change a suggestion's text with the `perfqo_suggestion_label` filter (SKU, name and product ID are passed in). The text is shown as plain text, and there is no setting for it.
* An "Add a row" button under the form's rows adds an empty row, up to the line limit. Without JavaScript the form keeps its five rows and paste box.
* Out-of-stock products and variations are left out of suggestions and the variation list when WooCommerce's "Hide out of stock items" setting is ticked.

= 0.2.0 =
* In development.
* CSV upload: a file of up to 100 KB, ending in `.csv`, is read in memory and never saved. Its rows count with the rows and the paste box toward the 100-line limit. When the host has PHP file uploads off, the form shows no file field; rows and the paste box still work.
* "Order again" in My Account: on your own completed or processing orders, each line goes through WooCommerce's add to cart. Nothing is stored.
* Variation list: suggestions for a variable product's SKU, and a "Choices:" hint under a refused variable product, without JavaScript.

= 0.1.0 =
* In development.
* SKU suggestions include published variable products, marked as variable, so a parent can be picked (variations stay listed too).
* The [perfqo_form] shortcode: five SKU and quantity rows, a paste box and an "Add all to cart" button, with each refused line shown again with its message; a "Log in to order" link instead when the form is limited to logged-in customers.
* Add all to cart: each line goes through WooCommerce's own add to cart in order; the page shows how many lines were added and keeps each refused line with its reason. Up to 100 lines at a time; an expired form adds nothing and keeps its rows.
* Pages that show the form send no-cache headers and DONOTCACHEPAGE, so page caches do not share one visitor's form nonce with others.
* A "Quick Order Form" block (performant/quick-order) in the block editor, printing the same form as the shortcode.
* WooCommerce → Settings → Products → "Only logged-in customers" (off by default): guests see a log-in link instead of the form. Stored without autoload.
* Site Health → Info: a "Performant Quick Order" section, copied by "Copy site info to clipboard", with the plugin and WooCommerce versions, the logged-in setting, the lines per submit and the kind of cart page. It holds no SKU, product name, user or email.
