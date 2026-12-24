---
id: BS-29
title: Points discount matches what WooCommerce allows on tax-inclusive prices
status: decided
from: R-48
decision: A. Quote from the amounts WooCommerce discounts
picture: confirmed 2026-12-24
mockup:
created: 2026-12-24
---
# BS-29 Points discount matches what WooCommerce allows on tax-inclusive prices

<!-- yay:links -->
[R-48](../roadmap/v1.1.2.md#r-48-vat-exempt-shoppers-cant-check-out-with-the-auto-max-points-discount) · [R-48 brief](../briefs/R-48-vat-exempt-shoppers-can-t-check-out-with-the-auto.md)
<!-- /yay:links -->

## Problem
On a store that enters prices with tax, a VAT-exempt shopper who ticks the points discount can't place the order. The card quotes a discount on the tax-inclusive price, WooCommerce caps the coupon on the price it really charges, and the commit refuses the mismatch. In auto-max mode there is no field to lower the amount.

**Reproduced on 2026-12-24** in the wp-env tests site (WooCommerce 11.2.1, block checkout route), with a store in GB at 22%, a 50.00 cart and increment 100:

| Shopper | Card today | Order today | Card with the fix tried |
|---|---|---|---|
| Same country, pays tax | 50.00 | placed | 50.00, placed |
| VAT exempt | 50.00 | 409 | 40.00, placed, 4,000 points |
| Abroad, no tax rate | 50.00 | 409 | 40.00, placed |
| Abroad, 10% | 50.00 | 409 | 45.00, placed |
| Abroad, 30% | 50.00 | placed | 53.00, placed |

Classic checkout (`WC_Checkout::process_checkout()`) and "Customers enter an amount" were run the same day, 5 shoppers on both checkouts, on the current code and with direction A's arithmetic tried:

- Classic refuses and places the same orders as block, with the same amounts.
- "Customers enter an amount" is hit too: the card says "You can use up to 5,000" and refuses the order for that amount, or for more, for exempt, no-tax and 10% shoppers. Typing a smaller amount (2,000) works, so these shoppers have a way out that auto-max doesn't give.
- With the fix tried, the limit reads 4,000 / 4,000 / 4,500 / 5,300 and every order is placed, with card, order and points spent equal.

Cause, wider than the brief says: `ContextFactory::discountable_amount()` sums `get_price() * quantity`. `WC_Cart_Totals::calculate_item_subtotals()` first adjusts that price: it removes the store's tax for an exempt shopper, and swaps the store's tax for the shopper's own when their rates differ. The order side (`ContextFactory::items_subtotal()`) reads WooCommerce's result, so it is right for whole-cent taxes. Planning found one gap: it adds the line's rounded tax, so a home shopper's order can be refused too (P-39).

The same gap is in `RewardCoupons::probe()`, which dry-runs the Pro fixed and percent coupons on the unadjusted price. In the same runs, combining either with the points discount was refused for exempt, no-tax and 10% shoppers, and placed with the fix.

Answer given (product owner, 2026-12-24): fix both groups, exempt shoppers and shoppers whose tax rate differs from the store's. This replaces the brief's "shoppers who pay tax keep today's amounts" for the second group only.

## Picture
- **Shopper, VAT exempt** (50.00 with tax, 40.98 without, increment 100): the card shows 4,000 points = 40.00 off, the total shows the same, Place order works and 4,000 points are spent.
- **Shopper abroad with another tax rate:** the most the points can take is what their own order allows (40.00 with no tax, 45.00 at 10%, 53.00 at 30%).
- **Shopper with the store's own tax rate:** the same discount; an order refused because the tax rounds down (86.00 at 20%) goes through (added 2026-12-24 while planning, confirmed by the user). Stores that enter prices without tax: no change.
- **"Customers enter an amount":** "You can use up to ..." shows the same limit.
- **Free:** the points discount. **Pro:** also the fixed and percent coupon rewards, alone or with the points discount.
- **Data:** nothing stored. No new setting or text.
- **Done when:** the brief's four checks pass, and a shopper abroad with a lower rate places the order too.

## Direction
**A. Quote from the amounts WooCommerce discounts** (size S). One shared method builds the `WC_Discounts` for the cart with each item's price adjusted as `WC_Cart_Totals` adjusts it, and both `discountable_amount()` and `RewardCoupons::probe()` use it. It repeats WooCommerce's arithmetic with the public `WC_Tax::calc_tax()`, `get_base_tax_rates()` and `get_rates()`, and honours `woocommerce_adjust_non_base_location_prices` and `woocommerce_cart_totals_get_item_tax_rates`. The commit's check stays as it is.

Why: one cause, one place, and cart and order agree to the cent. `WC_Cart_Totals` is `final` with protected methods, so its own code can't be called.

`RedemptionService::cart_key()` keeps reward quotes for the request by price and coupons only. It must also change with the shopper's exemption and tax location, or a quote made before the address is updated is reused.

What would change my mind: WooCommerce offering a public way to read the adjusted item prices.

## Discarded
- **B. `wc_get_price_including_tax()` per item:** shorter, and the version tried in the table above, but it rounds each tax. Over 1,000 random prices per case it was a cent off in 24-42% of them with two tax rates, and in 25% for a taxed shopper abroad with one. On an increment boundary that can still refuse the order.
- **C. Lower the discount at Place order instead of refusing:** the shopper would get a different discount from the one on the card, which the brief rules out.
- **D. Exempt shoppers only:** the brief to the letter, but shoppers abroad with a lower rate stay blocked by the same line. The product owner chose both.

## Risks and edge cases
- The arithmetic is a copy of WooCommerce's: if WooCommerce changes it, the two drift. An integration test should compare the quote with the cart's own totals for each kind of shopper, so a drift fails a test.
- Both checkouts were run on the server only; how the card redraws in the browser was not looked at.
- Merchant coupons are dry-run on the same items, so they must see the adjusted prices as well.
- Carts mixing taxable and non-taxable products, reduced rates, several rates, quantities above 1, and free reward lines priced 0.
- The address or the exemption can change in the middle of checkout: the card must follow on the next recalculation.
- No stored data, no upgrade step. Free and Pro both; the coupon rewards exist only in Pro.

## Open questions
None.
