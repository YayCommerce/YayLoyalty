---
id: B-13
title: Orders list logs a PHP warning when an order has a refund
status: fixed
severity: low
editions: [pro, lite]
found_in: 1.1.1-rc.1
fixed_in: 1.1.1
branch: fix/b-13-orders-list-logs-a-php-warning-when-an-order
pr: 294
created: 2026-12-10
---
# B-13 Orders list logs a PHP warning when an order has a refund

## Symptoms
With debug on, opening WooCommerce › Orders logs `PHP Warning: Object of class Automattic\WooCommerce\Admin\Overrides\OrderRefund could not be converted to int`.

## Environment
YayLoyalty 1.1.1-rc.1 built zip, WordPress 7.2, WooCommerce 11.3.1, HPOS on, PHP 8. Seen in P-20's browser run.

## Repro steps
1. Refund an order.
2. Open WooCommerce › Orders with WP_DEBUG_LOG on.

## Root cause
`includes/Engine/Admin/OrderMissingPoints.php:136`: `prime_from_results()` reads `get_id()` from `WC_Order` only and casts anything else to int. The screen also runs queries that return `WC_Order_Refund` objects, which extend `WC_Abstract_Order`, not `WC_Order`. Confidence: high.

**Why now:** since the "points missing" column shipped; a store with refunds on the page shows it.
**Blast radius:** the "points missing" column on the HPOS orders list.

## Fix options
1. Read the id from any `WC_Abstract_Order` (recommended).
2. Skip refunds: their id is harmless in the query.

## Regression test proposal
[integration] test_a_list_with_a_refund_primes_without_a_warning (tests/php/integration/Engine/Admin/OrderMissingPointsTest.php).

## Fix
The id is read from any `WC_Abstract_Order`, so a refund counts too. Verified: the new test fails without the fix with the same conversion error and passes with it.
