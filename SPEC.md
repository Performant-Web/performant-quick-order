# SPEC: Performant Quick Order for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-quick-order` (free on WordPress.org when the research checked it, 2026-12-25: the plugin page redirects to search; recheck before submission) |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-quick-order.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfqo_` (options, hooks, form fields); `perfqo-` (CSS classes, element ids); REST `performant-quick-order/v1`; namespace `Performant\QuickOrder`; shortcode `[perfqo_form]`; block `performant/quick-order`; CLI none |

## 1. One-liner

Type or paste SKUs and quantities, and add every line to the WooCommerce cart at once. Each bad line says why; the good ones still go in.

(144 characters.)

## 2. The problem and who has it

A trade buyer who reorders 30 products should not open 30 product pages. A store with such buyers needs one list where they enter or paste a SKU and a quantity per line. The free plugins for this either hold the basic job back or are catalog tables rather than SKU-and-quantity entry, and reviews say one overrides the add to cart.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Trade buyer (customer) | "Put my usual 30 SKUs in the cart in one go" | Paste, press one button, see the cart; every problem named on its line |
| Shop owner | "Let dealers order fast without breaking my stock and quantity rules" | Rules and stock still apply; no wrong item ever lands in the cart |
| Shop manager | "Put the form on a page and forget it" | A shortcode or block; no settings to learn |

## 3. Evidence: the pains we fix

From the 1–2★ review titles of the plugins in §4, read 2026-12-25 (about 15 titles; themes, not a measured sample). Source: the WordPress.org review pages `https://wordpress.org/support/plugin/<slug>/reviews/?filter=1` for each plugin in §4.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "Free version is very limited. This plugin is here for advertising only" | [reviews](https://wordpress.org/support/plugin/woocommerce-bulk-order-form/reviews/?filter=1) | The whole basic job is free: line rows, paste, search, per-line errors, add all (§7); no advertising in the admin |
| P2 | "Overides your add to cart" | [reviews](https://wordpress.org/support/plugin/woocommerce-bulk-order-form/reviews/?filter=2) | The product page's own add to cart is never touched; our form adds only on its own page (Must never 7, F1) |
| P3 | "This plugin breaks a lot"; "Cumbersome to use; unattractive layout" | [WooBeaver](https://wordpress.org/support/plugin/woo-product-table/reviews/?filter=1), [Product Table & List Builder](https://wordpress.org/support/plugin/wc-product-table-lite/reviews/?filter=1) | One small form in the theme's own styles; the cart call is WooCommerce's own, tested on classic and block carts (F2, F7) |
| P4 | "Annoying spam on admin area"; third-party chat that cannot be removed | [WooBeaver](https://wordpress.org/support/plugin/woo-product-table/reviews/?filter=1) | No admin notices, no outside code, no screen of our own (Must never 5, §13) |
| P5 | "Terrible support" | [Product Table & List Builder](https://wordpress.org/support/plugin/wc-product-table-lite/reviews/?filter=1) | Copy diagnostics in Site Health (CORE C8); the readme says where to ask |

## 4. Competitors and our angle

Public facts, from each plugin's wordpress.org listing and the WordPress.org plugin API, read 2026-12-25.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Bulk Order Form for WooCommerce](https://wordpress.org/plugins/woocommerce-bulk-order-form/) | 800+ | 2026-12-17 | 92% (19); 2 are 1–2★ | The one dedicated SKU-and-quantity form | Reviews: free version very limited; "overrides your add to cart" |
| [Product Table & List Builder](https://wordpress.org/plugins/wc-product-table-lite/) | 9,000+ | 2026-12-15 | 98% (254); 4 are 1–2★ | A product table with add to cart | A catalog table, not SKU entry; reviews: cumbersome, support |
| [Product Table by WooBeaver](https://wordpress.org/plugins/woo-product-table/) | 5,000+ | 2026-12-17 | 96% (295); 10 are 1–2★ | A product table | Reviews: breaks, admin spam, bundled chat |
| [Multiple Products to Cart](https://wordpress.org/plugins/multiple-products-to-cart-for-woocommerce/) | 300+ | 2026-12-17 | 96% (24) | Several products to the cart | Page not read |
| [B2BKing wholesale suite](https://wordpress.org/plugins/b2bking-wholesale-for-woocommerce/) | 10,000+ | 2026-12-24 | 98% (113); 2 are 1–2★ | A wholesale suite | The 2★ review: "Free version instantly too limited" |

**Our angle in one sentence:** a small, free quick order form that adds each line through WooCommerce's own add to cart, so stock and quantity rules hold, and tells the buyer exactly which lines failed and why.

**Parity with the closest competitor's free version** (Bulk Order Form for WooCommerce 3.8.1, the free build installed and read on 2026-12-30; its readme, shortcode and settings code were read, and §15 question 1 records the answer). Rows below the v0.2 ones are the free features the research's listing read missed.

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| A form of rows for products and quantities, added to the cart together | v0.1 | F1, F2 |
| Product search as you type | v0.1: SKU exact or prefix, at most 10 suggestions | F3 |
| Paste a list | v0.1: lines of "SKU, quantity" | F4 |
| Variable products | v0.1: a variation SKU adds that variation; a parent SKU is refused on its line | F5 |
| Shortcode | v0.1, and a block | F1 |
| Search by product title | not in the free plugin for now (decided #99): a `LIKE` search over titles cannot meet the §10 suggestion budget on 50,000 products, and an index is stored data; SKU lookup is the indexed path. Revisit only if users ask | §7 |
| CSV upload, attribute search, reorder from a past order, saved lists | later or not in v0.1 | §7 |
| CSV upload | **v0.2**: a file of "SKU, quantity" lines, read in memory and never saved | F11 |
| Reorder from a past order | **v0.2**: "Order again" on the customer's own orders in My Account | F12 |
| Attribute search | **v0.2**: for a variable parent SKU, list its variation SKUs with their attribute values, so the buyer picks one | F13 |
| Search by product ID, or by Global Unique ID | **v0.3**: the suggestion route also finds an exact product ID or Global Unique ID (F3); the lookup is indexed | §7 |
| Product images in the search results | **v0.3**: each suggestion shows the product's image, SKU and name in an accessible list (F3) | F3 |
| Four more label formats for a search result's product name | not doing as formats; a free filter `perfqo_suggestion_label` (v0.3), Mike 2026-12-31, #118 | §7 |
| An "Add New Row" button | **v0.3**: "Add a row" under the rows, up to the line limit; needs JavaScript (F1) | F1 |
| Exclude out-of-stock products from search | v0.3: follows WooCommerce's "Hide out of stock items" setting (F3, F13) | §7 |
| Include hidden products in search | not doing: a hidden product is never suggested (F3) | F3 |
| A price column, real-time totals, and a switch to hide prices | not doing (v1): prices and totals are the cart's (§7) | §7 |
| Labels for the columns and button, the number of rows, and turning off the jQuery UI CSS | not doing (v1): one option only (§7); a theme can restyle the `perfqo-` classes | §7, §9 |
| Include or exclude products, variations or categories; several forms, each with its own shortcode attributes | not doing (v1) | §7 |
| The prepopulated template; an add to cart button on each row; a choice of cart or checkout after an add; custom success and failure messages | Pro candidate (Mike, 2026-12-31, #118): the free build's settings page lists them as Pro | §4, §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Quick Order |
| Tags (up to 5) | quick order, bulk order, order form, sku, woocommerce |
| Other phrases for the readme | add many products to cart; paste SKUs; wholesale order form; reorder |

How these were chosen: "Quick Order Form" is what the research thought a buyer types, and "Bulk Order Form" is the name of the one dedicated competitor. WordPress.org search returned that competitor for both phrases, so the ranking could not tell them apart. The name keeps "Quick Order" and the readme carries "bulk order". Search volumes were not measured (NAMING rule 2 recheck: business file).

## 6. Must never

On top of STANDARDS §1. Checked against §4: the other plugins in §4 add products to the cart and show prices through WooCommerce; rules 1 to 3 are what a buyer expects of an order form.

1. **Add a wrong or partial line silently.** A line is added in full or not at all, and every line gets a visible result: added, or an error naming the line and the reason (F2, F6).
2. **Let one bad line block the others.** Lines are processed one by one; a failure is recorded and the next line goes on (F2).
3. **Set or change prices.** The form shows no price of its own and adds products at the price WooCommerce works out (F2).
4. **Store anything beyond the cart.** No table, no option beyond §9, no cookie, no post meta, no log of what was ordered (§13).
5. **Call an outside service, show an admin notice or use AI.** No request from the server or the browser to another host (§13).
6. **Bypass stock or Quantity Rules.** Each line goes through `WC()->cart->add_to_cart()`, so every `woocommerce_add_to_cart_validation` filter fires (F2, F8).
7. **Change the product page's add to cart.** Our script and form load only on a page with our shortcode or block (§10).
8. **Add a parent of a variable product.** It is refused on its line (F5); a choice of size or colour is never guessed.
9. **Do unbounded work.** At most 100 lines per submit and 10 suggestions per search (both filterable downwards or upwards to a hard cap of 500 lines); beyond the limit nothing is added and the page says so (F4).
10. **Let the form page be cached per user.** The page sends no-cache headers and `DONOTCACHEPAGE` (F9).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| A form (shortcode and block) of line rows: SKU or product search, and quantity | yes |
| A paste box for "SKU, quantity" lines | yes |
| Per-line error messages, with the good lines still added | yes |
| One "Add all to cart" through WooCommerce's own add to cart | yes |
| Variation SKU adds the variation; a variable parent SKU is refused on its line | yes |
| SKU search by exact or prefix, at most 10 suggestions | yes |
| An option to limit the form to logged-in customers | yes |
| Copy diagnostics, Site Health info | yes |

**v0.2** (written from the "later" items above; all free, no outside connection, no new stored data, no new dependency):

| Capability | In v0.2 |
| --- | --- |
| Upload a CSV of "SKU, quantity" lines on the form; the file is read in memory and never saved | **v0.2** (F11) |
| "Order again" on a customer's own past orders in My Account, through the same add to cart | **v0.2** (F12) |
| For a variable parent SKU, list its variation SKUs and attribute values (suggestion list, and under the refusal without JavaScript) | **v0.2** (F13) |

Decided in #99, not part of v0.2. **Title search** is not in the free plugin for now: it would need a stored index kept in sync on every product save, and a `LIKE` search cannot meet §10. Revisit only if users ask. **Saved lists** come after first-user feedback, if users ask: one user meta per customer (`perfqo_lists`, at most 10 lists of at most 100 lines, SKU and quantity only), logged-in customers only, with a WordPress privacy exporter and eraser for that meta, removed on uninstall on every site. Building them changes Must never 4, §13 and the matching AGENTS.md line, so that PR waits for Mike's approval. Until then both stay in the "Not doing (v1)" list below.

All free: no account, no card, no key.

**Not doing (v1), and why:**
- **Prices, totals or discounts on the form.** The cart shows them, and the plugin never sets a price (Must never 3).
- **Pro candidates (Pro repo, not built).** The prepopulated template, a button on each row, a cart or checkout choice after an add, and custom messages (§4).
- **A choice of attributes for a variable parent.** It is the hard part of this job; v0.1 refuses the line and names the variation SKUs' pattern in the message.
- **Title search, CSV upload, attribute search.** Later.
- **Saved lists and "order again" from a past order.** "Order again" is v0.2 (F12). Saved lists are later, after first-user feedback, if users ask (§7, #99).
- **A settings page.** One option, on WooCommerce → Settings → Products (§9).

## 8. User flows and acceptance criteria

Code under `src/`, namespace `Performant\QuickOrder`. v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lines\Parser`, `Lines\Resolver`, `Cart\Adder` with PHPUnit (F2, F4, F5). Milestone 2: `Form\Renderer`, `Form\Handler`, `Form\Cacheless` (F1, F6, F9). Milestone 3: `Rest\SkuSearch` (F3), `Blocks\Register`. Milestone 4: `Settings`, `Diagnostics`, `Lifecycle` (F10, §14).

**Words used below.** *A line*: one SKU and one quantity. *Added*: the product is in the cart after the call. *The form page*: any page with our shortcode or block.

**F1 The form.** Code: `Form\Renderer`, `Blocks\Register`; Add a row: `Form\Suggest`'s script.
- [ ] Given a page with `[perfqo_form]` or the block, when it is shown, then it holds 5 empty line rows (SKU field, quantity field defaulting to 1), a paste box, and one "Add all to cart" button, and works without JavaScript.
- [ ] Given the owner limits the form to logged-in customers and a guest opens the page, then the form is replaced by a "Log in to order" message with the login link, and a direct POST from a guest adds nothing.
- [ ] Given a theme with a block theme or a classic theme, then both render the form (CI matrix).
- [ ] Given JavaScript, when the buyer presses Add a row, then an empty row is added and focused, up to the line limit; without JavaScript there is no button (v0.3).

**F2 Add all to cart.** Code: `Cart\Adder`, `Form\Handler`.
- [ ] Given three valid lines, when the buyer presses the button, then each is added through WooCommerce's add to cart with its quantity, and a summary says "3 lines added" with a link to the cart.
- [ ] Given two valid lines and one unknown SKU, then the two are added, the third is not, and the page shows that line's input again with "SKU not found".
- [ ] Given a line whose product is out of stock, or for which the add is refused by any validation, then the line shows WooCommerce's refusal text and the cart is unchanged for that line.
- [ ] Given the same SKU on two lines, then both are processed in order, and the cart holds their sum if WooCommerce allows it.
- [ ] Given a refused line, then the cart's quantity for that product is equal before and after it.

**F3 SKU search.** Code: `Rest\SkuSearch`, `Form\Suggest`.
- [ ] Given the buyer types "AB-1", when the script asks `GET /performant-quick-order/v1/sku?q=AB-1`, then it returns at most 10 products whose SKU equals or starts with it, each with SKU, name, type, and the address of a small image or an empty string, ordered by SKU.
- [ ] Given a product's ID or Global Unique ID typed exactly, then it is suggested first, with its SKU (v0.3); a product with no SKU is never suggested.
- [ ] Given WooCommerce's "Hide out of stock items" is ticked (v0.3), then an out-of-stock product or variable parent is not suggested; an on-backorder one is. Unticked, all are suggested. No setting of our own.
- [ ] Given suggestions, then each shows the product's image, SKU and name, and the list works by keyboard and screen reader (v0.3): a WAI-ARIA combobox with a listbox drawn by `Form\Suggest`, no `<datalist>`; Down and Up move, Enter picks, Escape closes; a polite live region says how many there are. A product with no image gets an empty space of the same size.
- [ ] Given a query of fewer than 2 characters, then it returns nothing and makes no query.
- [ ] Given a catalog of 50,000 products, then the lookup uses the SKU column of `wc_product_meta_lookup` and stays within §10.
- [ ] Given a draft, private or hidden product, then it is never suggested; and given a request without a valid nonce or, when limited, a login, then it is refused with 403.
- [ ] Given JavaScript is off, then typing a full SKU still works through F2.

**F4 Paste a list.** Code: `Lines\Parser`.
- [ ] Given the paste box holds `AB-1, 3` and `CD-2 5` and `EF-3`, then the lines are read as SKU and quantity separated by a comma, a tab or a space; a line with no quantity means 1.
- [ ] Given blank lines, then they are skipped; given leading and trailing spaces, then they are trimmed; given a quantity like `2.5`, `0`, `-1` or `abc`, then that line is refused with "Quantity must be a whole number of 1 or more" and the others go on.
- [ ] Given a spreadsheet paste that stripped a leading zero from a SKU, then the SKU is looked up as pasted and nothing is guessed; the error says "SKU not found".
- [ ] Given 101 lines, then none is added and the page says "Up to 100 lines at a time".
- [ ] Given rows and a paste box both filled, then the rows come first, then the pasted lines.

**F5 Variable products.** Code: `Lines\Resolver`.
- [ ] Given a variation SKU, then the variation is added with its attributes (the parent id, the variation id, its attribute values).
- [ ] Given the SKU of a variable parent, then the line is refused with "This is a product with choices. Enter the SKU of the size or colour you want." and nothing is added.
- [ ] Given a variation whose attributes include "Any", then it is refused with a message that the line needs a choice.
- [ ] Given a variation of a parent that is not purchasable, then the line is refused.
- [ ] Given grouped, external or other non-simple products, then the line is refused with "This product cannot be ordered here"; a simple product is added.

**F6 Per-line messages.** Code: `Form\Handler`, `Messages`.
- [ ] Given any refused line, then its message names the line number and the SKU, is shown next to the line when the form re-opens with only the failed lines, and is announced to a screen reader.
- [ ] Given every line is added, then the form is empty again.
- [ ] Given a line is refused, then the buyer's typed values on that line are kept.
- [ ] Given the form's nonce has expired, then nothing is added, the rows come back as typed and the form says "This form has expired. Press Add all to cart again."

**F7 Classic and block cart.**
- [ ] Given the Cart block and the classic cart shortcode, then after F2 both show the added lines, and the mini-cart count refreshes.

**F8 Stock and Quantity Rules.**
- [ ] Given a product with stock 4 and backorders off, when the line asks for 6, then the line is refused with WooCommerce's message and nothing is added.
- [ ] Given Performant Quantity Rules is active with a minimum of 6, when the line asks for 3, then the line is refused with that plugin's message.
- [ ] Given a product sold individually already in the cart, then the line is refused.

**F9 No page caching.** Code: `Form\Cacheless`.
- [ ] Given the form page, when requested, then the response has `Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private` (WordPress core's `nocache_headers()` set, as sent on the dev stack 2026-12-28), `DONOTCACHEPAGE` is defined, and the nonce is a per-user nonce.
- [ ] Given a page cache plugin in the CI matrix, then two users never see each other's nonce.

**F10 Diagnostics and settings.**
- [ ] Given "Copy diagnostics" in Site Health → Info, then the text holds versions and the setting, and no SKU, name or email.
- [ ] Given the setting "Only logged-in customers" is ticked, then F1's second box holds.

### v0.2 flows

v0.2 is done when every box below is ticked. The v0.1 flows above stay as they are. The rules of §6 hold for every v0.2 flow.

**F11 CSV upload (v0.2).** Code: `Lines\CsvReader`, with `Form\Renderer` and `Form\Handler`.
- [ ] Given the form, then it has one "Upload a CSV" file field beside the paste box, and works without JavaScript (the form is multipart).
- [ ] Given a file of `AB-1,3` and `CD-2` (comma, semicolon or tab between the columns, a UTF-8 byte order mark allowed), then the lines are read as SKU and quantity, a line with no quantity means 1, and a first line of `sku,quantity` (any case) is skipped as a header.
- [ ] Given rows, the paste box and a file all filled, then the order is rows, pasted lines, file lines, and the 100-line limit (`perfqo_max_lines`) counts all three together.
- [ ] Given the same bad lines as F4 (a quantity of `2.5`, `0`, `-1`, `abc`; blank lines; trailing spaces), then they get the same messages and the other lines go on.
- [ ] Given a file that is not a CSV (checked by extension and by reading it as text; the browser's type is not trusted), too large (over 100 KB, `perfqo_csv_max_bytes`, hard cap 1 MB), empty, unreadable or that failed to upload, then nothing is added from the whole form and the page says which: "That file is not a CSV", "That file is too large", "The file has no lines", "The file could not be read".
- [ ] Given no file is chosen, then the field is ignored and nothing is said.
- [ ] Given a guest and the form limited to logged-in customers, or a missing or expired nonce, then the file is not opened, nothing is added, and the F1 or F6 message shows.
- [ ] Given any upload, then the file stays in PHP's temporary location, is not moved, not added to the media library and not stored in any option or meta, and a cell that starts with `=`, `+`, `-` or `@` is only looked up as a SKU and shown escaped.

**F12 Order again (v0.2).** Code: `Orders\Button`, `Orders\Reorder`.
- [ ] Given a logged-in customer on My Account → Orders or an order's page, when the order is theirs and its status is completed or processing (`perfqo_reorder_statuses`), then an "Order again" button is shown. A guest, another customer's order and any other status show no button.
- [ ] Given the button is pressed, then each product line of the order goes through `Cart\Adder` with the quantity ordered (refunds are not subtracted), at today's price and stock; shipping, fee and tax lines are skipped; and a summary of added lines and per-line messages shows on the same page, with a link to the cart.
- [ ] Given a product that is deleted, unpublished or no longer purchasable, then that line is refused with "This product is no longer available" and the others go on.
- [ ] Given a variation line, then the variation and the attribute values recorded on the order item are added; given a variation whose attributes cannot be read or include "Any", then the line is refused as in F5.
- [ ] Given an order with more than 100 product lines, then none is added and the page says "Up to 100 lines at a time".
- [ ] Given an order that is not the buyer's, does not exist, or a guest POST, then nothing is added and the message is the same for all three: "You cannot order this again" (no hint whether the order exists).
- [ ] Given an expired nonce, then nothing is added and the message is the one in F6.
- [ ] Given an order whose every line is refused, then the summary says "0 lines added" with each reason, and the cart is unchanged.
- [ ] Given the action, then nothing about it is stored: no order meta, no note, no log.

**F13 Variation list (v0.2).** Code: `Rest\Variations`, `Form\VariationPicker`, and a hint from `Form\Handler`.
- [ ] Given the buyer picks a variable parent in the suggestions, when the script asks `GET /performant-quick-order/v1/variations?sku=AB-1`, then it returns up to 50 published, purchasable variations of that parent (`perfqo_max_variations`, hard cap 100), each with its SKU, its attribute values as text and its stock status, ordered by menu order; picking one fills the row's SKU. Nothing is ever chosen for the buyer.
- [ ] Given a SKU that is not an exact match for a published, visible variable parent, or a query under 2 characters, then it returns an empty list and the picker says "No choices for this SKU".
- [ ] Given variations with no SKU of their own, then they are left out and the picker says how many "cannot be ordered here".
- [ ] Given WooCommerce's "Hide out of stock items" is ticked (v0.3), then out-of-stock variations are left out and are not counted as "cannot be ordered here"; unticked, they are listed with "Out of stock".
- [ ] Given more variations than the limit, then the first ones show and the picker says "Showing the first 50".
- [ ] Given a request without a valid nonce or, when limited, a login, then it is refused with 403.
- [ ] Given JavaScript is off and a line holds a variable parent SKU, then the F5 message is unchanged and under it a list of up to 10 variation SKUs with their attribute values is shown (message code `variation_hint`, filterable through `perfqo_message`).

## 9. Design

**Components** (one job each):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Lines\Parser` | Turns rows and pasted text into lines (SKU, quantity), with per-line errors | WordPress |
| 2 | `Lines\Resolver` | Finds the product for a SKU; decides simple, variation or refused | WooCommerce |
| 3 | `Cart\Adder` | Adds one resolved line through `WC()->cart->add_to_cart()` and captures its refusal | 2 |
| 4 | `Form\Renderer` | The shortcode and block markup, and the result summary | 5 |
| 5 | `Form\Handler` | Verifies the nonce and access, runs F2, and re-opens the form with failed lines | 1, 3, 6 |
| 6 | `Messages` | The line messages, filterable | WordPress |
| 7 | `Form\Cacheless` | No-cache headers and `DONOTCACHEPAGE` on the form page | 4 |
| 8 | `Rest\SkuSearch` | The suggestion route | 2 |
| 9 | `Form\Suggest` | The small script for suggestions and Add a row, loaded only on the form page | 8 |
| 10 | `Blocks\Register` | Registers the block | 4 |
| 11 | `Access` | Who may use the form (everyone, or logged-in customers) | 12 |
| 12 | `Settings` | The one option | WordPress |
| 13 | `Diagnostics` | Copy diagnostics and the Site Health info section (CORE C8) | 12 |
| 14 | `Lifecycle` (in code: `Requirements` for the requirement check, `uninstall.php` for uninstall; no activation or deactivation hook) | Requirement check, uninstall (CORE C1, C12) | WordPress |
| 15 | **v0.2** `Lines\CsvReader` | Reads an uploaded CSV in memory into lines (SKU, quantity), with file-level and per-line errors; never saves the file | 1 |
| 16 | **v0.2** `Orders\Button` | The "Order again" button on My Account → Orders and the order page, for the customer's own eligible orders | 11 |
| 17 | **v0.2** `Orders\Reorder` | Verifies nonce and ownership, turns an order's product lines into lines, runs them through `Cart\Adder`, returns the summary | 2, 3, 6, 11 |
| 18 | **v0.2** `Rest\Variations` | The variation list route for a variable parent SKU | 2, 11 |
| 19 | **v0.2** `Form\VariationPicker` | The small script that shows the variation list and fills the row; loaded only on the form page | 18 |

v0.2 adds no setting and no stored data. Form\Renderer, Form\Handler and Messages gain the file field, the combined line count and the `variation_hint` message.

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Only logged-in customers | option `perfqo_logged_in_only` (autoload off) | off | Yes |

No tables, no meta, no transients, no cron.

**Hooks and REST:** one route, `GET /performant-quick-order/v1/sku` with `q`; permission callback is `Access` plus a REST nonce; response at most 10 items. The form posts to the same page with a nonce (`perfqo_add`). Filters: `perfqo_max_lines` (default 100, hard cap 500), `perfqo_message` (text, code, line), `perfqo_resolve_sku` (lets another plugin map an extra code to a product id; used by nothing in v0.1). v0.3 (#118): `perfqo_suggestion_label` (label, sku, name, product id) changes a suggestion's text; each suggestion carries its `label` ("SKU — name" by default; tags stripped; an empty result falls back to the default). WooCommerce hooks to verify before use (§15): `woocommerce_add_to_cart_validation`, `woocommerce_add_to_cart_sold_individually_found_in_cart`, `wc_get_notices`.

**Admin UI:** no screen of our own. The one option sits in WooCommerce → Settings → Products. No menu, no notice.

**Component → flows map** (QUALITY.md §8, item 6):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Lines/Parser` | F4, F6 | guest, customer |
| `src/Lines/Resolver` | F2, F5 | guest, customer |
| `src/Cart/Adder` | F2, F7, F8 | guest, customer |
| `src/Form/Renderer`, `src/Blocks/Register` | F1, F6 | guest, customer, administrator |
| `src/Form/Handler`, `src/Messages` | F2, F6 | guest, customer |
| `src/Form/Cacheless` | F9 | guest, customer |
| `src/Rest/SkuSearch`, `src/Form/Suggest` | F3 | guest, customer |
| `src/Access`, `src/Settings` | F1, F10 | guest, customer, administrator |
| `src/Diagnostics` | F10 | administrator, shop_manager |
| `src/Requirements`, `uninstall.php` | §14 | administrator |
| `src/Lines/CsvReader` (v0.2) | F11 | guest, customer |
| `src/Orders/Button`, `src/Orders/Reorder` (v0.2) | F12 | customer |
| `src/Rest/Variations`, `src/Form/VariationPicker` (v0.2) | F13 | guest, customer |

**v0.2 hooks and REST:** one more route, `GET /performant-quick-order/v1/variations` with `sku`; same permission as the suggestion route, at most 50 items. The order button posts to the My Account page with the nonce `perfqo_reorder_<order id>`. New filters: `perfqo_csv_max_bytes` (default 102400, hard cap 1 MB), `perfqo_reorder_statuses` (default completed, processing), `perfqo_max_variations` (default 50, hard cap 100). WooCommerce hooks to verify before use (§15): `woocommerce_my_account_my_orders_actions`, `woocommerce_order_details_after_order_table`.

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no form (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| The form page | ≤ +1 query (the option, autoload off, cold cache); script under 4 KB, loaded only here | a test counting queries and bytes |
| A suggestion request | 1 query, at most 10 rows, on the indexed SKU column; ≤ 50 ms on a 50,000-product fixture, judged nightly | a REST test; the nightly measure |
| Adding a list | ≤ 3 queries per line beyond WooCommerce's own, at most 100 lines; within 2 seconds for 100 lines on the large fixture, judged nightly | a test on that request |
| Our admin screen | none; the setting adds 0 queries outside WooCommerce settings | |
| Background work | none | |
| **v0.2** The form page with the file field | still ≤ +1 query; the file field adds 0 queries and no script; `Form\VariationPicker` under 2 KB, loaded only on the form page | the same query and byte test as the form page |
| **v0.2** A CSV upload | file read ≤ 100 KB in memory; 0 queries to read it; adding its lines is the "adding a list" budget above, counted together with rows and paste | the `LimitsTest` and a test on that request |
| **v0.2** A variation list request | ≤ 2 queries (the parent by SKU, its variations), at most 50 rows; ≤ 50 ms on a fixture of a parent with 50 variations in a 50,000-product catalog, judged nightly | a REST test; the nightly measure |
| **v0.2** My Account → Orders and the order page | +0 queries and 0 bytes of script from the button (it is a plain form button using the order WooCommerce already loaded); no load on any other page | a test counting queries and bytes |
| **v0.2** Order again | ≤ 3 queries per line beyond WooCommerce's own, at most 100 lines; within 2 seconds for 100 lines on the large fixture, judged nightly | a test on that request |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: WooCommerce with the Cart and Checkout blocks and the classic shortcodes; Performant Quantity Rules (honoured; the form beside Request a Quote and Purchase Orders needs no code of theirs); a page cache plugin; a cart-fragments plugin (the mini-cart refreshes after the add; §15 question 3).
- Multisite: supported per site; network activation behaves as activation on each site.
- Block editor, classic editor: a block and a shortcode. No widget.
- WooCommerce: HPOS and block checkout declared compatible; the plugin writes only the cart. "Order again" (v0.2) reads the signed-in customer's own orders and writes nothing.
- Not part of Customer Portal.
- **v0.2:** the "Order again" button uses WooCommerce's classic My Account endpoints; whether a block-based account page is covered is §15 question 6. When the host's PHP file uploads are off, the form shows no file field; rows and the paste box still work (§15 question 7).

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1 | Playwright `form.spec` | Everything in §7 works with no key or account |
| P2, Must never 7 | PHPUnit `NoGlobalAssetsTest` | A page with no form loads none of our code and the product page's add to cart is unchanged |
| P3, F7 | Playwright `classic-cart.spec`, `block-cart.spec` | The added lines show in both carts |
| P4, P5 | PHPUnit `DiagnosticsTest`; scan for admin notices | No notice; diagnostics hold no SKU |
| F2, Must never 1 and 2 | PHPUnit `AdderTest`; Playwright `add-all.spec` | Good lines added, bad lines refused with a message, cart quantity unchanged for a refused line |
| F3 | PHPUnit `SkuSearchTest` | At most 10, exact or prefix, no draft or hidden product, nonce enforced, query count |
| F4 | PHPUnit `ParserTest` | Separators, blank lines, bad quantities, 101 lines |
| F5 | PHPUnit `ResolverTest` | Variation adds, parent refused, "Any" attribute refused, non-simple refused |
| F6 | Playwright `line-errors.spec` | Messages by line, values kept, screen reader announcement |
| F8 | PHPUnit `RulesTest` with Performant Quantity Rules active | Minimum and stock refusals apply |
| F9 | PHPUnit `CachelessTest`; Playwright with a page cache | Headers present; no shared nonce |
| Must never 6 | PHPUnit `NoBypassTest` | Every add goes through `add_to_cart` |
| Must never 9 | PHPUnit `LimitsTest` | 101 lines add nothing |
| §14 | PHPUnit `LifecycleTest` | Uninstall removes the option |

**v0.2 tests:**

| Flow | Test (type, file) | Passes when |
| --- | --- | --- |
| F11 | PHPUnit `CsvReaderTest` | Separators, header, byte order mark, blank lines, bad quantities, a non-CSV, too large, empty; nothing written to disk, options or meta |
| F11 | PHPUnit `LimitsTest` (extended); Playwright `csv-upload.spec` | Rows plus paste plus file over 100 add nothing; a good file adds its lines with per-line messages |
| F11 | PHPUnit `NoBypassTest` (extended) | CSV lines go through `add_to_cart` |
| F11 | PHPUnit `RendererTest` | With file uploads off, no file field; rows, paste box and button still print |
| F12 | PHPUnit `ReorderTest` | Own order only; same message for another's, a missing one and a guest; deleted product refused on its line; variation lines; over 100 lines; nothing stored |
| F12 | PHPUnit `ButtonTest` | Shown only for the owner and the eligible statuses; 0 extra queries |
| F12 | Playwright `order-again.spec` | The button adds the lines and the summary shows on My Account |
| F13 | PHPUnit `VariationsTest` | Exact parent SKU only, no draft or hidden parent, no SKU-less variation, limit, nonce, query count |
| F13 | Playwright `variation-picker.spec` | Picking a variation fills the row; without JavaScript the hint lists the variation SKUs |

Edge cases to test: a SKU with trailing spaces; a leading zero lost in a spreadsheet; two products sharing a SKU in imported data (the line is refused as ambiguous); the same SKU on several lines; a negative or decimal quantity; a very large quantity; a hidden or draft product; a variation of an unpublished parent; a guest when the form is limited; a cart-fragments plugin; WooCommerce deactivated (a notice on the Plugins screen, no fatal error); a theme that hides the shortcode output; multisite.

## 13. Privacy, security and outside connections

- **External requests:** none. No telemetry.
- **Personal data:** none stored. The cart stays in WooCommerce's own session. No exporter or eraser is needed.
- **Security:** the form needs a per-user nonce; the REST route needs a REST nonce and, when limited, a login; SKUs are sanitised with `sanitize_text_field`, and a quantity must be digits only, a whole number of 1 or more (F4); all messages are escaped on output; only published, visible products are resolved.
- **v0.2:** an uploaded CSV is read from PHP's temporary file in memory and discarded with the request; it is not moved, stored or logged, and its type is decided by reading it. "Order again" reads only the signed-in customer's own order, checks ownership on the server, and stores nothing about the action. No new personal data is stored, no exporter or eraser is needed, and there is still no outside request.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** a requirement check that shows a notice on the Plugins screen, and does nothing else, when WooCommerce is missing or too old.
- **Upgrade:** none needed from 0.1; later versions add, never rename.
- **v0.2 upgrade and uninstall:** v0.2 adds no option, table or meta, so nothing migrates and the uninstall list does not change.
- **Deactivate:** nothing stored in carts changes, and the option stays. The block prints nothing. The shortcode is no longer registered, so its text `[perfqo_form]` shows as plain text on any page that still holds it (checked on the dev stack, 2026-12-28); remove it from pages before deactivating. The form, the SKU and variation routes and "Order again" stop, as they are registered only when the plugin boots. See `docs/ROLLBACK.md`.
- **Uninstall:** removes the option on every site of a network. Products, orders and carts are never touched.

## 15. Open questions

1. The developer reads the free build of the closest competitor before the first release and corrects the parity table if it lists a free feature that is missing (§4). **Answered (#100):** read on 2026-12-30 from `woocommerce-bulk-order-form` 3.8.1 (the stable tag, released 2026-12-17; its readme, shortcode handler and settings code). The free build has features the listing read did not show: search by product ID and Global Unique ID, product images in results, four more label formats, an add row button, a price column and totals, labels and row count, excluding out-of-stock products, lists and categories, and several shortcode forms. Each is now a row in §4: later, not doing (v1), or Pro candidate. Nothing was copied; the rows list features only. **Answered (#118, Mike, 2026-12-31):** no label formats, a filter instead (`perfqo_suggestion_label`); the per-row add to cart button stays a Pro candidate; #109 accepted as merged.
2. WooCommerce's `add_to_cart` returns false and stores the reason as a notice: the developer confirms how to capture that text per line on the current release and the one before it, without leaving notices on the next page.
3. Whether a cart-fragments plugin refreshes the mini-cart after a full-page POST: the developer tests with the common ones and records the result in the readme.
4. Whether `wc_product_meta_lookup` has a usable index for prefix search on the SKU column on both supported releases; if not, the developer says what index is needed before any query is written. **Answered (#65):** `wc_product_meta_lookup` has a `sku` index whose first column is `sku` (a 50-character prefix key) on WooCommerce 11.4.1, the dev image's release; `IndexTest` checks it on every WooCommerce in the CI matrix (10.7.1 and 11.3.2) as well, so no index is missing and none is added.
5. **v0.2.** How WooCommerce records a variation's attribute values on an order item, and whether they are enough for `Lines\Resolver` to add the same variation; the developer checks on the current release and the one before it. **Answered (#62):** WooCommerce stores each attribute as order item meta under its key with the `attribute_` prefix removed (`WC_Order_Item_Product::set_variation()`, WooCommerce 11.4.1, the dev image's release), and `Orders\Reorder` reads it back. Those values are enough to add the same variation, and a variation whose value changed since the order is refused by WooCommerce's cart validation, not swapped. `ReorderTest` proves this on the dev image and on the CI companion releases (10.7.1 and 11.3.2).
6. **v0.2.** Whether `woocommerce_my_account_my_orders_actions` and `woocommerce_order_details_after_order_table` exist and behave the same on both supported releases, and whether a block-based My Account page needs another hook; the developer confirms and records which pages show the button. **Answered (#52):** both hooks exist with the same arguments on WooCommerce 11.3.0 and 11.4.1 (`wc_get_account_orders_actions()` applies the filter; `order/order-details.php` fires the action), and WooCommerce's My Account page is still the classic `[woocommerce_my_account]` templates on both, with no block-based account page. The button shows on My Account → Orders (a link to the order's page) and on the order's page in My Account (the form); not on the thank-you page.
7. **v0.2.** What happens to a multipart POST on the form page under the page-cache plugins in the CI matrix and with common hosts' upload limits (`file_uploads`, `upload_max_filesize`); the developer tests and records it in the readme. **Answered (#97):** a logged-in customer's "Upload a CSV" POST on the form page, with the test page cache (`tests/e2e/fixtures/page-cache.php`) switched on, adds its lines to the cart; `page-cache.spec.ts` proves this ("a logged-in CSV upload on the form page reaches the cart behind the test cache"). The form page was a cache miss in that run, but the test does not show that our marker caused it: WooCommerce also marks pages with `DONOTCACHEPAGE` for visitors who have a session, and the marker itself is covered by `CachelessTest`. The host's upload limits are not tested here (php.ini settings); named cache plugins were not installed. The readme FAQ says the same. **Answered (#96):** with PHP file uploads off, the form shows no file field and the rows, paste box and button still work (`Form\Renderer::file_uploads_on()`; `RendererTest` proves it).
8. **v0.2.** Which index serves "the variations of a parent" on both supported releases (the parent id on the posts table, or `wc_product_meta_lookup`); the developer says if an index is missing before any query is written. **Answered (#65):** the posts table serves it: `wp_posts` has a single-column `post_parent` index on WooCommerce 11.4.1, the dev image's release, and `IndexTest` checks it on every WooCommerce in the CI matrix (10.7.1 and 11.3.2). `Rest\Variations` therefore reads `wp_posts` and does not depend on `wc_product_meta_lookup` for this.

## 16. Sources

- Factory `research/performant-quick-order.md`: WordPress.org plugin API and review pages (`/support/plugin/<slug>/reviews/?filter=1`), read 2026-12-25.
- The five plugin listings linked in §4, read 2026-12-25 through the research.
