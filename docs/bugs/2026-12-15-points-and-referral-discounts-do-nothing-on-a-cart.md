---
id: B-21
title: Points and referral discounts do nothing on a cart with a subscription
status: fixed
severity: high
editions: [lite, pro]
found_in: 1.1.1
fixed_in: 1.1.1
branch: fix/b-21-loyalty-with-subscriptions-carts-and-renewals
pr:
created: 2026-12-15
---
# B-21 Points and referral discounts do nothing on a cart with a subscription

<!-- yay:links -->
[branch `fix/b-21-loyalty-with-subscriptions-carts-and-renewals`](https://github.com/YayCommerce/YayLoyalty/tree/fix/b-21-loyalty-with-subscriptions-carts-and-renewals)
<!-- /yay:links -->

## Symptoms
With a WooCommerce Subscriptions product in the cart, "Add rewards" answers without an error but nothing comes off, and the card goes back to its unpicked state. The referred friend's discount never shows. Classic and block checkout, also when the cart holds an ordinary product too. A merchant's own coupon works on the same cart.

## Environment
YayLoyalty 1.1.1, WooCommerce 11.2.1, WooCommerce Subscriptions 9.4.1, HPOS on and off. The points part is in Lite too, and the same listener is in 1.0.0.

## Repro steps
1. A customer with enough points for a reward adds a subscription product to the cart.
2. On checkout, tick Points discount and press Add rewards.
3. The total stays the same. With an ordinary product it drops.

## Root cause
Subscriptions totals later renewals on a clone of the cart and takes every one-time coupon off it with `WC_Cart::remove_coupon()` (`WC_Subscriptions_Coupon::remove_coupons()`). That fires `woocommerce_removed_coupon`, which `CouponProvider::on_removed()` (`includes/Engine/Redemption/CouponProvider.php`) and `ReferralCartSync::on_removed()` (`includes/Pro/Referrals/ReferralCartSync.php`) read as the shopper's own removal, so they clear the picked points, or mark the discount declined for the session. Confidence: high. A trace showed the code still on the shopper's cart, with the removal coming from `calculate_subscription_totals()`.

**Blast radius:** once the discount stays, every hook that edits a cart also runs on the clone, whose total is what each renewal charges. Guarding only `on_removed()` would put the discount back on the clone and take it off every renewal.

## Fix
`SubscriptionsIntegration` (`includes/Integrations/Subscriptions/`) says whether a cart is a recurring one or its totals are running. `CouponProvider`, `ReferralCartSync` and `RewardShipping` leave it alone, so the discount comes off the first payment only. A subscription can't be given as a free product: its renewals would be free for good.

Verified with `SubscriptionCartTest` and `ReferralCartSyncTest` (fail without the fix), and on real Subscriptions 9.4.1 in classic and block checkout: points, free shipping and referral discounts come off the first order, while the subscription and its renewal charge the full price and shipping. Points also work on an early renewal.
