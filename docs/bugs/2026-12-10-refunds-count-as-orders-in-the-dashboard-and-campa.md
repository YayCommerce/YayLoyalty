---
id: B-9
title: Refunds count as orders in the dashboard and campaign performance
status: fixed
severity: medium
editions: [pro, lite]
found_in: 1.1.1-rc.1
fixed_in: 1.1.1
branch: fix/b-9-refunds-count-as-orders-in-the-dashboard-and-c
pr: 290
created: 2026-12-10
---
# B-9 Refunds count as orders in the dashboard and campaign performance

## Symptoms
After refunds, the Dashboard says "3 of 9 orders" redeemed points when the store has 6 paid orders. A purchase campaign's performance page says "of 0 completed orders" on a store that has some.

## Environment
YayLoyalty 1.1.1-rc.1 built zip, WordPress 7.2, WooCommerce 11.3.1, HPOS on, PHP 8. Seen in P-20's browser run.

## Repro steps
1. Complete six orders, redeem points on three, refund three lines as separate refunds.
2. Open the Dashboard: the redemption rate counts 9 orders.
3. Pro: open a purchase campaign's performance page: "of 0 completed orders".

## Root cause
`includes/Repositories/DashboardRepository.php:253`: `count_wc_orders()` calls `wc_get_orders()` without `type`, which then returns every order type, refunds (status `wc-completed`) included. `includes/Pro/Controllers/CampaignPerformanceRestController.php:213` asks for all time as `count_orders( 0, … )`, so the date range becomes `0...N`, which WooCommerce's HPOS query answers with no orders; `1...N` on the same store returns the right number. Confidence: high.

**Why now:** in 1.1.0 already; a store with refunds shows it.
**Blast radius:** the redemption rate, the dashboard notices about quiet or unusual days, and the campaign performance tile.

## Fix options
1. Ask for `shop_order` only, and start all time at 1 (recommended).
2. Count with SQL: duplicates what WooCommerce does for both storages.

## Regression test proposal
[integration] test_refunds_are_not_counted_as_orders (tests/php/integration/Repositories/DashboardOrderCountsTest.php). The `0...N` range only fails on HPOS, which the integration site doesn't run, so it gets a manual check: on an HPOS store the performance page's "of N completed orders" matches WooCommerce's Completed count.

## Fix
`count_wc_orders()` now asks for `shop_order` only, and the campaign page's all-time count starts at timestamp 1. Verified: the refund test fails without the fix (3 instead of 2) and passes with it; on the HPOS test site the same query answers 0 from `0...N` and 41 from `1...N`.
