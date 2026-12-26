# SPEC: Performant Quick Order for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-quick-order` (free on WordPress.org when the research checked it, 2026-12-25: the plugin page redirects to search; recheck before submission) |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 |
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

**Parity with the closest competitor's free version** (Bulk Order Form for WooCommerce, listing read 2026-12-25 through the research; the plugin was not installed and its free and paid split was not read, so §15 question 1 asks the developer to check the free build before the first release).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| A form of rows for products and quantities, added to the cart together | v0.1 | F1, F2 |
| Product search as you type | v0.1: SKU exact or prefix, at most 10 suggestions | F3 |
| Paste a list | v0.1: lines of "SKU, quantity" | F4 |
| Variable products | v0.1: a variation SKU adds that variation; a parent SKU is refused on its line | F5 |
| Shortcode | v0.1, and a block | F1 |
| Search by product title | later: a title search over a large catalog needs a fast index; SKU lookup is the indexed path | §7 |
| CSV upload, attribute search, reorder from a past order, saved lists | later or not in v0.1 | §7 |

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

All free: no account, no card, no key.

**Not doing (v1), and why:**
- **Prices, totals or discounts on the form.** The cart shows them, and the plugin never sets a price (Must never 3).
- **A choice of attributes for a variable parent.** It is the hard part of this job; v0.1 refuses the line and names the variation SKUs' pattern in the message.
- **Title search, CSV upload, attribute search.** Later.
- **Saved lists and "order again" from a past order.** Later: they are a later feature of this plugin and are not in v0.1.
- **A settings page.** One option, on WooCommerce → Settings → Products (§9).

## 8. User flows and acceptance criteria

Code under `src/`, namespace `Performant\QuickOrder`. v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lines\Parser`, `Lines\Resolver`, `Cart\Adder` with PHPUnit (F2, F4, F5). Milestone 2: `Form\Renderer`, `Form\Handler`, `Form\Cacheless` (F1, F6, F9). Milestone 3: `Rest\SkuSearch` (F3), `Blocks\Register`. Milestone 4: `Settings`, `Diagnostics`, `Lifecycle` (F10, §14).

**Words used below.** *A line*: one SKU and one quantity. *Added*: the product is in the cart after the call. *The form page*: any page with our shortcode or block.

**F1 The form.** Code: `Form\Renderer`, `Blocks\Register`.
- [ ] Given a page with `[perfqo_form]` or the block, when it is shown, then it holds 5 empty line rows (SKU field, quantity field defaulting to 1), a paste box, and one "Add all to cart" button, and works without JavaScript.
- [ ] Given the owner limits the form to logged-in customers and a guest opens the page, then the form is replaced by a "Log in to order" message with the login link, and a direct POST from a guest adds nothing.
- [ ] Given a theme with a block theme or a classic theme, then both render the form (CI matrix).

**F2 Add all to cart.** Code: `Cart\Adder`, `Form\Handler`.
- [ ] Given three valid lines, when the buyer presses the button, then each is added through WooCommerce's add to cart with its quantity, and a summary says "3 lines added" with a link to the cart.
- [ ] Given two valid lines and one unknown SKU, then the two are added, the third is not, and the page shows that line's input again with "SKU not found".
- [ ] Given a line whose product is out of stock, or for which the add is refused by any validation, then the line shows WooCommerce's refusal text and the cart is unchanged for that line.
- [ ] Given the same SKU on two lines, then both are processed in order, and the cart holds their sum if WooCommerce allows it.
- [ ] Given a refused line, then the cart's quantity for that product is equal before and after it.

**F3 SKU search.** Code: `Rest\SkuSearch`, `Form\Suggest`.
- [ ] Given the buyer types "AB-1", when the script asks `GET /performant-quick-order/v1/sku?q=AB-1`, then it returns at most 10 products whose SKU equals or starts with it, each with SKU, name and type, ordered by SKU.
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
- [ ] Given the form page, when requested, then the response has `Cache-Control: no-cache, must-revalidate, max-age=0, private`, `DONOTCACHEPAGE` is defined, and the nonce is a per-user nonce.
- [ ] Given a page cache plugin in the CI matrix, then two users never see each other's nonce.

**F10 Diagnostics and settings.**
- [ ] Given "Copy diagnostics" in Site Health → Info, then the text holds versions and the setting, and no SKU, name or email.
- [ ] Given the setting "Only logged-in customers" is ticked, then F1's second box holds.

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
| 9 | `Form\Suggest` | The small script for suggestions, loaded only on the form page | 8 |
| 10 | `Blocks\Register` | Registers the block | 4 |
| 11 | `Access` | Who may use the form (everyone, or logged-in customers) | 12 |
| 12 | `Settings` | The one option | WordPress |
| 13 | `Diagnostics` | Copy diagnostics and the Site Health info section (CORE C8) | 12 |
| 14 | `Lifecycle` | Requirement check, activation, uninstall (CORE C1, C12) | WordPress |

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Only logged-in customers | option `perfqo_logged_in_only` (autoload off) | off | Yes |

No tables, no meta, no transients, no cron.

**Hooks and REST:** one route, `GET /performant-quick-order/v1/sku` with `q`; permission callback is `Access` plus a REST nonce; response at most 10 items. The form posts to the same page with a nonce (`perfqo_add`). Filters: `perfqo_max_lines` (default 100, hard cap 500), `perfqo_message` (text, code, line), `perfqo_resolve_sku` (lets another plugin map an extra code to a product id; used by nothing in v0.1). WooCommerce hooks to verify before use (§15): `woocommerce_add_to_cart_validation`, `woocommerce_add_to_cart_sold_individually_found_in_cart`, `wc_get_notices`.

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
| `src/Lifecycle` | §14 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no form (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| The form page | ≤ +1 query (the option, autoload off, cold cache); script under 4 KB, loaded only here | a test counting queries and bytes |
| A suggestion request | 1 query, at most 10 rows, on the indexed SKU column; ≤ 50 ms on a 50,000-product fixture, judged nightly | a REST test; the nightly measure |
| Adding a list | ≤ 3 queries per line beyond WooCommerce's own, at most 100 lines; within 2 seconds for 100 lines on the large fixture, judged nightly | a test on that request |
| Our admin screen | none; the setting adds 0 queries outside WooCommerce settings | |
| Background work | none | |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: WooCommerce with the Cart and Checkout blocks and the classic shortcodes; Performant Quantity Rules (honoured; the form beside Request a Quote and Purchase Orders needs no code of theirs); a page cache plugin; a cart-fragments plugin (the mini-cart refreshes after the add; §15 question 3).
- Multisite: supported per site; network activation behaves as activation on each site.
- Block editor, classic editor: a block and a shortcode. No widget.
- WooCommerce: HPOS and block checkout declared compatible; the plugin reads and writes only the cart.
- Not part of Customer Portal.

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

Edge cases to test: a SKU with trailing spaces; a leading zero lost in a spreadsheet; two products sharing a SKU in imported data (the line is refused as ambiguous); the same SKU on several lines; a negative or decimal quantity; a very large quantity; a hidden or draft product; a variation of an unpublished parent; a guest when the form is limited; a cart-fragments plugin; WooCommerce deactivated (a notice on the Plugins screen, no fatal error); a theme that hides the shortcode output; multisite.

## 13. Privacy, security and outside connections

- **External requests:** none. No telemetry.
- **Personal data:** none stored. The cart stays in WooCommerce's own session. No exporter or eraser is needed.
- **Security:** the form needs a per-user nonce; the REST route needs a REST nonce and, when limited, a login; SKUs are sanitised with `sanitize_text_field`, quantities cast to integers; all messages are escaped on output; only published, visible products are resolved.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** a requirement check that shows a notice on the Plugins screen, and does nothing else, when WooCommerce is missing or too old.
- **Upgrade:** none needed from 0.1; later versions add, never rename.
- **Deactivate:** nothing stored in carts changes; the shortcode prints nothing.
- **Uninstall:** removes the option. Products and orders are never touched.

## 15. Open questions

1. The developer reads the free build of the closest competitor before the first release and corrects the parity table if it lists a free feature that is missing (§4).
2. WooCommerce's `add_to_cart` returns false and stores the reason as a notice: the developer confirms how to capture that text per line on the current release and the one before it, without leaving notices on the next page.
3. Whether a cart-fragments plugin refreshes the mini-cart after a full-page POST: the developer tests with the common ones and records the result in the readme.
4. Whether `wc_product_meta_lookup` has a usable index for prefix search on the SKU column on both supported releases; if not, the developer says what index is needed before any query is written.

## 16. Sources

- Factory `research/performant-quick-order.md`: WordPress.org plugin API and review pages (`/support/plugin/<slug>/reviews/?filter=1`), read 2026-12-25.
- The five plugin listings linked in §4, read 2026-12-25 through the research.
