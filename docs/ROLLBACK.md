# Rolling back Performant Quick Order for WooCommerce

This note is for site owners and whoever manages the site. Every claim below was checked against the code on `main` and, where it says so, on the dev stack (2026-12-28).

## Before you change anything

- Take a backup of the site's database. The plugin keeps one option (below), but a backup is the safe first step for any plugin change.
- Keep the zip of the version you are running, so you can put it back.

## Go back to the previous version

1. Get the previous version's zip. Each release attaches its zip (QUALITY §9); the release notes say where it is.
2. Remove the form from any page that holds it, or accept that its text will show (see "What deactivating stops").
3. Deactivate the plugin: on the Plugins screen, or `wp plugin deactivate performant-quick-order`.
4. Delete it, then upload the previous zip and activate it: on the Plugins screen, or `wp plugin install <previous-zip> --force --activate`.
5. Open a page with the form and check that it shows.

There is no earlier public release yet, so for the first release "previous version" means: deactivate and delete the plugin.

**No data step is needed between versions.** Later versions add, never rename (SPEC §14), and v0.2 adds no option, table or meta. Going back from v0.2 to v0.1 loses no data; the CSV upload and "Order again" simply go away with the newer version.

## What the plugin stores

| Where | What | Removed by deactivating | Removed by uninstalling |
| --- | --- | --- | --- |
| Option `perfqo_logged_in_only` | The "Only logged-in customers" setting, one per site, not autoloaded, off by default (`src/Settings.php`, `src/Access.php`) | No, it stays | Yes, on every site of a network (`uninstall.php`; `tests/phpunit/LifecycleTest.php`) |
| Database tables | None | n/a | n/a |
| Post, order, user or product meta | None: no meta write in `src/` | n/a | n/a |
| Transients and scheduled events | None: no `set_transient` and no cron call in `src/` | n/a | n/a |
| Files | None. A CSV upload is read from PHP's temporary file in memory and discarded at the end of the request (`src/Lines/CsvReader.php`) | n/a | n/a |
| Cookies | None of the plugin's own | n/a | n/a |
| The cart | Lines added through WooCommerce's add to cart are ordinary cart items in WooCommerce's cart session | Not changed | Not changed |
| Products and orders | Never written (read only for "Order again") | Not changed | Not changed |

## What deactivating stops

Deactivating means the plugin does not boot (`src/Plugin.php`), so these stop. The rest of the site is unchanged, and the option stays.

- **The form.** The block prints nothing. The shortcode is no longer registered, so `[perfqo_form]` appears as plain text on any page that still holds it. This was checked on the dev stack with `do_shortcode()` and `do_blocks()` while the plugin was deactivated (2026-12-28). Remove the shortcode from pages first if that matters.
- **Add all to cart.** Form posts are no longer handled.
- **The SKU and variation search routes** under `/wp-json/performant-quick-order/v1/`, which are registered at boot.
- **"Order again"** on My Account, and the reorder handling.
- **The "Only logged-in customers" checkbox** on WooCommerce → Settings → Products. The saved value stays in the option.
- **The Site Health section** "Performant Quick Order".
- **The no-cache headers** on pages that show the form.

## What uninstalling does

It deletes the option `perfqo_logged_in_only` on each site. Nothing else is removed. Products, orders and carts are never touched.
