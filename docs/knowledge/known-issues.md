---
area: known-issues
updated: 2026-12-29
updated_ref: 13ce888c
covers: [phpcs.xml.dist, YayLoyaltyPluginAdapter.php, tests/integration/bootstrap.php, includes/Pro/YayLoyaltyPro.php, includes/Engine/ActDeact.php, includes/Engine/Emails/EmailThrottle.php, includes/Engine/Storefront/, includes/Engine/Earning/Listeners/, includes/Services/CustomerActivityService.php, includes/Helpers/DesignSchema.php]
---

# Known issues

> Update when: a check starts or stops failing on `dev`, a gotcha is found or fixed, or an open question is answered.

## Checks that fail on `dev`

| Check | Result on `dev` (2026-11-12) | Cause |
|---|---|---|
| `composer lint` | Fails: 23 errors, 4 warnings in 5 product files, and over 11,000 in `tests/` | The `tests/` ones are nearly all tab indents and the `YayTests` namespace. All 23 product errors are `Generic.WhiteSpace.DisallowTabIndent` in `YayLoyaltyPluginAdapter.php`. The warnings are parameters named `list` / `default` (`Universal.NamingConventions.NoReservedKeywordParameterNames`) in `CustomerRowFilters`, `CustomerItemSchema`, `CampaignConditionSet`, `RewardConditionSet` |
| `composer test` | Passes: 70 tests, 185 assertions | — |

Judge a failing check against these numbers: if it fails the same way on `dev`, it was already failing.

phpcs runs `PHPCompatibilityWP` with `testVersion 7.4-`, but it doesn't flag PHP 8-only syntax, and the dev tooling runs on PHP 8. CI only runs `php -l` on 7.4 (`.github/workflows/php.yml`). Review is the gate for the PHP 7.4 floor.

## Unfinished or missing

- `CustomerFactsReader` loads every paid order of a customer to compute facts: `TODO(customer-facts-query)` in `includes/Engine/Points/CustomerFactsReader.php`.

## Gotchas

- **Only `completed` orders award points.** A store that leaves orders in `processing` shows pending points but never earns (`includes/Enums/OrderStatus.php`). Intentional.
- **`woocommerce_new_order` fires before line items are saved.** `OrderListener` scores the hook's own `$order` object; a fresh read would have no lines.
- **WooCommerce saves an admin-created order again inside `woocommerce_new_order`.** `OrderAttributionController::maybe_set_admin_source` (priority 2) calls `$order->save()`, which runs the status change, so an order saved straight to completed is awarded during that hook. A `woocommerce_new_order` handler that must run before the award, like `OrderTierSnapshot::on_new_order`, hooks at priority 1.
- **Signup points are for self-registration only.** Users created by an admin, an import, WP-CLI, cron or Action Scheduler earn nothing (`Engine/Earning/Listeners/SignupListener.php`).
- **An order reversed and then re-completed is not re-awarded.** `OrderListener` adds an order note asking for a manual adjustment.
- **`EmailThrottle` isn't atomic**: racing sends can exceed the weekly cap by one (`includes/Engine/Emails/EmailThrottle.php`).
- **Full-page caches serve stale balances and nonces** on the redeem card and launcher (`includes/Engine/Storefront/RedeemCard.php`).
- **Never memoize `Table::name()`**: it reads `$wpdb->prefix` each call so multisite `switch_to_blog()` and the integration suite's scratch prefix work.
- **Every version bump re-runs `Installer::install()`** (`maybe_upgrade` compares with `===`), so migrations must be idempotent.
- **A Pro hook attached after `RedemptionService::build()` or `EarningService::build()` is never applied** (see [architecture.md § Boot](architecture.md#boot)).
- **`./scripts/run.sh release` stamps the version in the working tree**, so a release leaves `yayloyalty.php` and `readme.txt` modified.
- **`WC_Cart::remove_coupons()` fires no hook**, so `CouponProvider::on_removed()` never sees "remove all coupons"; a coupon that a `woocommerce_before_calculate_totals` sync re-adds from session state comes straight back. The Store API case is handled in `StoreApiAdapter::watch_remove_all_coupons()` (B-2), which fires `yayloyalty_cart_coupons_removed_all` so another re-adding sync (the Pro referral coupon) can stand down too.
- **The integration suite needs the plugin active on the site it runs in** and bails with exit 1 otherwise; on a Local site set `YAYLOYALTY_TEST_SOCKET` to the site's mysqld socket (header of `tests/integration/bootstrap.php`).
- **Gate an admin SPA screen's error state on `isLoadingError`, not `isError`.** With `retry: false` (`apps/admin/src/main.tsx`), a single failed background refetch, such as the window-focus refetch after `staleTime` on a slow host, sets `isError` while the cached `data` is still there. A screen that checks `isError` throws away the loaded data and unmounts editor forms, losing unsaved edits (B-7). Keep `isError` only for the 404 check (`isNotFoundError`) and for inline errors that leave the form mounted. `resolveQueryLoad` (`components/layout/resolve-query-load.tsx`) does this.
- **A cart discount can vanish between the cart and checkout right after a login on the WordPress login page** (WooCommerce and Action Scheduler, not YayLoyalty). Login redirects through `/wp-admin/`, where Action Scheduler starts its async queue runner (`admin-ajax.php?action=as_async_request_queue_runner`) as a loopback request carrying the shopper's cookies. That request loads their WooCommerce session, can run for seconds, and saves its old copy at shutdown, over whatever the shopper changed meanwhile: a points discount, a reward or a plain coupon. Seen on the zip site in 1.1.1 QA: about 1 in 6 classic checkouts lost the points discount, and with YayLoyalty off a plain `fixed_cart` coupon was lost 2 times in 10. The session row's `session_expiry` going back by a few seconds is the sign. A browser spec that logs in and spends within seconds can fail this way: log in from storage state, or wait for the queue runner to finish, before blaming the redeem flow.
- **YayCurrency caches its currency list in the `yay_currencies_transient` transient.** A currency inserted straight into the database (a seed or a test) still converts product prices, which YayCurrency reads by the id in the `yay_currency_widget` cookie, but `YayCurrencyRates::live_rate()` reads the cached list, finds nothing and falls back to rate 1.0: the redeem card then offers €5 for 500 points instead of €4.50. Delete the transient after seeding. Its own settings screen clears it on save.
- **The points card has no width of its own** (`container-type: inline-size` in `assets/storefront/account/points-card.css`), so a parent that sizes itself to its content collapses it. A new page builder needs its wrapper in the full-width rule in that file, as Elementor and Bricks have (B-25).

## Open questions

- Older docs said an integration run can exit 0 without proving it ran. The bootstrap bails with exit 1 on every misconfiguration it checks, so the mechanism is unconfirmed.
- Whether `settings.api.ts` should move to zod parsing like the other API modules.
- Nothing enforces that a route's cap in `apps/admin/src/router.tsx` matches its `HeaderMenu` item; only a comment says so.
