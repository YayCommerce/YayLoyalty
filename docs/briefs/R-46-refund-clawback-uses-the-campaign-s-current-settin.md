---
item: R-46
title: Refund clawback uses the campaign's current settings, not those at award time
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-46 Refund clawback uses the campaign's current settings, not those at award time

<!-- yay:links -->
[R-46](../roadmap/v1.1.2.md#r-46-refund-clawback-uses-the-campaigns-current-settings-not-those-at-award-time)
<!-- /yay:links -->

## In one line
From 1.1.2, each order line keeps the points it earned, and a refund takes back that line's share. Later edits to campaigns or categories don't change it.

## Problem
- A purchase campaign can leave out products and categories (Excluded products, Excluded categories). A refund takes back points for the share of the counted lines that was refunded.
- Today that share is worked out with the campaign's exclusions and the products' categories as they are at refund time.
- Example from the review: an order has product X for $50 (excluded) and Y for $50 and earns 50 points on Y. The merchant later removes X from the exclusions and fully refunds X: 25 points are taken back, though Y wasn't refunded.
- The other way round, excluding a product after the award means refunding it takes back nothing.
- How others do it: WP Swings stores points per item and caps the clawback. WPLoyalty and YITH store what was earned. The old WooCommerce Points & Rewards used current settings and later fixed "Partial refund deducts incorrect number of points".
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper earns points on an order under a purchase campaign with some products excluded.
2. Later, the merchant edits the campaign's Excluded products or Excluded categories, or moves a product to another category.
3. The merchant refunds part of the order in WooCommerce.
4. The shopper's Ledger shows "Points reclaimed after a refund on order #N" for the refunded share of the points each refunded line earned.
5. Refunding only a line that earned nothing takes back nothing.

## Rules and edge cases
- Lite and Pro alike. Exclusions are set in the Pro campaign editor; a Lite store keeps any it had.
- When an order earns, each line's points are kept with the order.
- A refund takes back the refunded share of each refunded line's points, never more than the order earned in total.
- Each award on the order is kept on its own, so two campaigns on one order each take back only their own points.
- A campaign deleted since the award doesn't matter: the kept line points are used.
- Free rewards follow their own rule, as today.
- Old data: points earned before 1.1.2 have no kept line points, so their refunds use the current settings, as in 1.1.1.

## Out of scope
- Changing how many points an order earns.
- Recomputing past refunds.
- Taking back points for tier bonuses or multipliers differently from today.

## Done when
- [ ] Changing a campaign's exclusions or a product's category after an award does not change how many points a later refund takes back.
- [ ] In the review's example, fully refunding X after removing its exclusion takes back 0 points.
- [ ] Excluding Y after the award and refunding Y fully takes back all 50 points.
- [ ] With the campaign unchanged, refunds take back the same points as in 1.1.1.
- [ ] Refunding a line in an order earned under a since-deleted campaign takes back that line's share of what it earned.
- [ ] Several refunds on one order never take back more than the order earned.
- [ ] Refunding an order that earned before 1.1.2 takes back points as in 1.1.1.

## Open questions
None.

## For developers
- Cause: `includes/Engine/Earning/Reversal.php:235-253` `bases()` re-reads `find_campaign()`; `Engine/Points/BaseCalculator.php:44-52` `includes_line()`; `ContextFactory.php:287` live `wp_get_post_terms`. The ledger row stores only `campaign_id`.
- Fix hint: at award, store each line's earned points (e.g. order item meta per award) and read them in `bases()`; cap total reclaim at the award; keep today's path as fallback for awards without them.
