---
id: B-22
title: A renewal takes its first order's pending points and currency rate
status: fixed
severity: medium
editions: [lite, pro]
found_in: 1.1.1
fixed_in: 1.1.1
branch: fix/b-21-loyalty-with-subscriptions-carts-and-renewals
pr:
created: 2026-12-15
---
# B-22 A renewal takes its first order's pending points and currency rate

<!-- yay:links -->
[branch `fix/b-21-loyalty-with-subscriptions-carts-and-renewals`](https://github.com/YayCommerce/YayLoyalty/tree/fix/b-21-loyalty-with-subscriptions-carts-and-renewals)
<!-- /yay:links -->

## Symptoms
- A customer waiting for 100 points from an open order sees 40 pending after a subscription renewal completes. The balance is right.
- An open renewal shows its first order's pending points, even when its campaign gives renewal points instead.
- With YayCurrency, a renewal earns at the rate of the first order, not at the rate of the renewal.

## Environment
YayLoyalty 1.1.1, WooCommerce Subscriptions 9.4.1, HPOS on and off, for a subscription bought through classic or block checkout. Reported as BL-51 and dropped then as not reproduced.

## Repro steps
1. Buy a $60 subscription through checkout. The subscription carries `_yayloyalty_points_pending` = 60.
2. Place a $100 order and leave it on hold: the customer has 100 pending.
3. Let the subscription renew and complete the renewal: the customer has 40 pending.

## Root cause
Subscriptions copies an order's meta to its subscription and from there to each renewal. `OrderTierSnapshot` drops only its own key, so `PendingPoints::META_PENDING` (`includes/Engine/Earning/PendingPoints.php`) travels too. `stage()` then does nothing, because the figure exists, while `release()` subtracts points this order never added. `OrderRateSnapshot::META_KEY` travels the same way. Confidence: high (measured on a real site).

## Fix
`SubscriptionsIntegration::without_order_points()` drops the order's points meta from every copy, renewals included, so subscriptions that already carry it stop passing it on. `YayCurrencyIntegration::renew_copied_rate()` replaces the copied rate with today's. It isn't dropped, because milestone spend skips an order in another currency without a rate.

Verified with `SubscriptionCartTest::test_subscriptions_never_copies_an_orders_points` (fails without the fix), and on real Subscriptions: pending stays at 100, also for a subscription already carrying the figure; a €30 renewal at 0.8 saves 0.8 and earns 37. The rate has no automated test.

Pending totals already lowered on live stores are not corrected.
