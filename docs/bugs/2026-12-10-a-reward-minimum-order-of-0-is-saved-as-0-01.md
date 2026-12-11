---
id: B-12
title: A reward minimum order of 0 is saved as 0.01
status: fixed
severity: medium
editions: [pro]
found_in: 1.1.1-rc.1
fixed_in: 1.1.1
branch: fix/b-12-a-reward-minimum-order-of-0-is-saved-as-0-01
pr: 293
created: 2026-12-10
---
# B-12 A reward minimum order of 0 is saved as 0.01

## Symptoms
A merchant types 0 in a reward's "Minimum order" to mean none. The field turns into 0.01, and shoppers read "On orders over $0.01" ("€0" for a EUR shopper).

## Environment
YayLoyalty 1.1.1-rc.1 built zip, WordPress 7.2, WooCommerce 11.3.1, HPOS on, PHP 8. Seen in P-20's browser run.

## Repro steps
1. Rewards › Add a fixed coupon, type 0 in Minimum order, leave the field, save.
2. Open the launcher as a customer.

## Root cause
`apps/admin/src/components/ui/custom/amount-inputs.tsx:87`: `OptionalMoneyInput` fixes `min` at 0.01 and raises a typed 0 to it on blur, although the server accepts 0 for `min_order`. `includes/Engine/Storefront/LauncherCopy.php:99` shows the "On orders over" line whenever `min_order` is set, 0 included. Confidence: high.

**Why now:** since Pro reward types shipped.
**Blast radius:** "Maximum discount" uses the same input; there 0.01 is right, since the server refuses a cap of 0.

## Fix options
1. Let the minimum order be 0, and show the line only above 0 (recommended).
2. Turn 0 into empty while typing: "0.50" could no longer be typed.

## Regression test proposal
[integration] test_a_minimum_order_of_zero_shows_no_line for LauncherCopy; manual check: type 0, leave, save, reload shows 0.

## Fix
The Minimum order field accepts 0, and the launcher and My Points show "On orders over …" only above 0. Rewards already saved with 0.01 keep it until edited. Verified: the new test fails without the fix ("On orders over $0") and passes with it.
