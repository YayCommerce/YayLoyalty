---
id: P-39
title: Points discount matches what WooCommerce allows on tax-inclusive prices
status: done
from: BS-29
roadmap: R-48
design:
picture: confirmed 2026-12-24
mockup:
type: fix
branch: fix/p-39-points-discount-matches-what-woocommerce-allo
pr: 350
editions: [pro, lite]
created: 2026-12-24
---
# P-39 Points discount matches what WooCommerce allows on tax-inclusive prices

<!-- yay:links -->
[PR #350](https://github.com/YayCommerce/YayLoyalty/pull/350) · [BS-29](../brainstorms/2026-12-24-points-discount-matches-what-woocommerce-allows-on.md) · [R-48](../roadmap/v1.1.2.md#r-48-vat-exempt-shoppers-cant-check-out-with-the-auto-max-points-discount) · [R-48 brief](../briefs/R-48-vat-exempt-shoppers-can-t-check-out-with-the-auto.md)
<!-- /yay:links -->

## Goal
On a store that enters prices with tax, the points discount offered in the cart is one the order accepts, for every shopper ([R-48 brief](../briefs/R-48-vat-exempt-shoppers-can-t-check-out-with-the-auto.md)). Done means:
- A VAT-exempt shopper places the order with the auto-max points discount, on classic and block checkout.
- A shopper abroad whose tax rate differs from the store's places it too, with the most their own order allows.
- The points and discount on the card match the discount on the order and the points taken from the balance.
- With "Customers enter an amount", "You can use up to ..." is an amount the order accepts.
- A shopper with the store's own tax rate gets the same discount as in 1.1.1, and is no longer refused when the tax rounds down.

## Decisions
- **Quote from the amounts WooCommerce discounts** (BS-29, direction A). Each cart item's price is adjusted with WooCommerce's own arithmetic and unrounded taxes. `wc_get_price_including_tax()` is not used: it rounds each tax and was a cent off in a quarter or more of the prices tried with two rates.
- **Shoppers abroad are fixed too, not only exempt ones** (the user, 2026-12-24).
- **The home shopper refused by tax rounding is fixed here** (the user, 2026-12-24). Found while planning: at 20% VAT, a cart of 86.00 covered by points is refused on both checkouts, because `items_subtotal()` adds the line's rounded tax (71.666667 + 14.33 = 85.996667). A shopper abroad with a tax rate needs the same line: with the cart side alone, 5 of 32 prices tried were still refused.
- **Each line counts in whole cents on both sides** (developer, from the code review): WooCommerce takes a coupon off each line in whole cents, so a foreign cart of three or more lines could still be quoted a cent too much.
- **A cent WooCommerce loses on the coupon line is put back** (user, 2026-12-25): it rounds the line's discount and tax down apart, so 9.57 at 20% reads 9.56. The shopper got the full discount but paid one point less, and with a step of 5 or 15 the order was refused. `ContextFactory::points_discount_of()` takes the cart's own amount when the line is at most one cent under it.
- **The commit's check stays as strict as it is** (developer): both sides get exact amounts, so no tolerance is added.
- **Sequential coupons are ordered as entered, from WooCommerce 11.2** (QA review, 2026-12-25): with "Calculate coupon discounts sequentially" on, WooCommerce 11.2 breaks a tie between two coupons of one type by the order they were entered, earlier versions by amount. `ContextFactory::in_cart_order()` always used the amount, so 15% then 7.5% on 21.11 was quoted 16.60 where the order allows 16.59, and the order was refused.
- **The reward quote memo keys on the adjusted prices** (developer), so an address or exemption changed during the request is quoted again.

**Keeps working:** stores that enter prices without tax, `woocommerce_adjust_non_base_location_prices` returning false, `woocommerce_cart_totals_get_item_tax_rates` filters, other currencies, merchant coupons, free product and free shipping rewards.

**Not in this plan:** who is VAT exempt; the Total discount cap (both out of scope in the brief).

## Picture
From BS-29, with the last line changed on 2026-12-24.
- **Shopper, VAT exempt** (50.00 with 22% tax, 40.98 without, increment 100): the card shows 4,000 points = 40.00 off, the total shows the same, Place order works and 4,000 points are spent.
- **Shopper abroad with another tax rate:** the most the points can take is what their own order allows (40.00 with no tax, 45.00 at 10%, 53.00 at 30%).
- **"Customers enter an amount":** "You can use up to ..." shows the same limit.
- **Free:** the points discount. **Pro:** also the fixed and percent coupon rewards, alone or with the points discount.
- **Data:** nothing stored. No new setting or text.
- **Shopper with the store's own tax rate:** the same discount as today; the order that was refused when the tax rounds down (86.00 at 20%) goes through. Stores that enter prices without tax: no change.

## Tasks
- [x] T1 Quote the cart from WooCommerce's adjusted prices: a new public static `ContextFactory::cart_discounts( \WC_Cart $cart ): \WC_Discounts`, next to `in_cart_order()`. It returns the cart's `WC_Discounts`; when `wc_prices_include_tax()`, each taxable item's price is first adjusted as `WC_Cart_Totals::remove_item_base_taxes()` (exempt) and `adjust_non_base_location_price()` (other rate) do, in cents with unrounded taxes, honouring the two WooCommerce filters above; the item handed to the rates filter carries `tax_class`, `taxable` and `price_includes_tax` as WooCommerce's does. `discountable_amount()` sums those items, each in whole cents, and dry-runs the merchant coupons on them; `RewardCoupons::probe()` uses it too — `includes/Engine/Rewards/ContextFactory.php`, `includes/Engine/Redemption/RewardCoupons.php`, `tests/php/integration/Engine/Redemption/TaxInclusiveCheckoutTest.php` (new) [size: M]
- [x] T2 Take the order's ceiling from unrounded taxes: `ContextFactory::items_subtotal()` adds the sum of the line's `get_taxes()['subtotal']`, each line then rounded to whole cents, instead of `get_subtotal_tax()` when prices include tax — `includes/Engine/Rewards/ContextFactory.php`, `tests/php/integration/Engine/Redemption/TaxInclusiveCheckoutTest.php` [size: S]
- [x] T3 Key the reward quotes on the adjusted prices: `RedemptionService::cart_key()` reads key, quantity and price from `ContextFactory::cart_discounts()`'s items instead of `get_price()` — `includes/Engine/Redemption/RedemptionService.php`, `tests/php/integration/Engine/Redemption/TaxInclusiveCheckoutTest.php` [size: S]
- [x] T4 Update the docs: `cart_discounts()` in helpers (use it for any coupon dry run on the cart), the quote base and memo key in architecture, the new test's Coverage row in testing — `docs/knowledge/helpers.md`, `docs/knowledge/architecture.md`, `docs/knowledge/testing.md` [size: S]

## Verify
Every checkout below runs WooCommerce's real classic (`process_checkout()`) or block (Store API) checkout, on a store in GB with prices entered with tax.
- ✅ VAT exempt, 50.00 at 22%, auto max, increment 100: the order is placed on both checkouts with 40.00 off; card, order and points spent (4,000) agree (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ Abroad with no tax, 10% and 30%: placed on both checkouts with 40.00, 45.00 and 53.00 off, points to match (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ "Customers enter an amount": the "You can use up to ..." amount, typed as is, is placed for each of those shoppers; a larger amount is lowered to it; 2,000 stays 2,000 (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ Home shopper: 50.00 at 22% still gets 50.00 off; 86.00 at 20% gets 86.00 off and is placed; without the change the second is refused (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ For each kind of shopper, tax rounded per line and at subtotal, one and two tax rates, one to five lines with quantities above 1, and a non-taxable product in the cart: the quote's base equals the cart's own subtotal plus unrounded tax, each line in whole cents, and the commit takes the quoted points (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ A fixed coupon, a capped percent coupon and a merchant percent coupon beside the points discount: the order is placed and the discounts match the card, for exempt and abroad shoppers (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ With `woocommerce_adjust_non_base_location_prices` false, a shopper abroad is quoted on the entered price and the order is placed (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ Prices entered without tax: the same quote with and without the exemption (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ The shopper becomes exempt, then moves abroad, within one request: the picked rewards and the points are quoted again each time (integration) — proof: `yayh test run integration --id=P-39` → 37 tests OK
- ✅ `yayh test run integration` → exit 0
- ✅ `yayh test run unit` → exit 0
- ✅ Redeeming at block cart and checkout, and at classic, still works: `specs/redeem-block-checkout.spec.ts`, `specs/redeem-classic-checkout.spec.ts` (e2e) — proof: `yayh e2e run --grep "@flow-redeem-block-checkout|@flow-redeem-classic-checkout"` → passed
- ✅ In the browser, prices with 22% GB tax and no US rate: tick the points discount at block checkout, change the country from GB to US → the card drops from 50.00 to 40.00 off with the total and the order places; the same at classic checkout. — proof: a temporary Playwright script on both checkouts → total $0.00 with GB, $0.98 with US, order placed, balance 9,000 to 5,000 (before the whole-cent commit)
- ✅ Home shopper, 20% tax: 9.57 off costs 957 points in steps of 1, and 9.45 off is placed in steps of 5 and 15, on both checkouts (integration) — proof: the new test failed before the change (956 points; refused), then `yayh test run integration` → 858 tests OK; 2,560 random carts in steps of 1 and 5 → 0 refused, 0 off by a point
- ✅ Without `includes/Pro`, as the Lite build ships: the points discount orders above are placed — proof: the P-39 tests with that folder moved aside → the 35 points-discount tests passed, the 4 coupon-reward tests need Pro
- ✅ Sequential discounts, 15% then 7.5% and the reverse, prices with and without tax, home and VAT exempt: placed on both checkouts for the points quoted (integration) — proof: `test_sequential_coupons_are_quoted_in_the_order_they_were_entered`, which fails without the change
- ⏭️ `./scripts/run.sh release lite <version> --no-prompt` passes its zip checks: not run, it needs an explicit request for a build

## Risks
- The price adjustment copies WooCommerce's arithmetic. If WooCommerce changes it, quotes drift and orders are refused again; the test against the cart's own totals fails first.
- Quotes run many times a request, and each now reads tax rates. WooCommerce caches them, so no query is expected per quote.
- The lost cent is read back from the coupon amount WooCommerce keeps on the order line (`coupon_info`, through `WC_Coupon::set_short_info()`). An order line without it is read as before.
- An order whose lines have a tax total but no per-rate taxes would lose its tax from the ceiling. WooCommerce's checkouts always store both; the integration suite's hand-built orders cover the rest.
- Roll back by reverting the PR: nothing is stored.
