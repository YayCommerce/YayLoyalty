---
item: R-46
title: Refund clawback uses the campaign's current settings, not those at award time
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-46 Refund clawback uses the campaign's current settings, not those at award time

<!-- yay:links -->
[R-46](../roadmap/v1.1.2.md#r-46-refund-clawback-uses-the-campaigns-current-settings-not-those-at-award-time)
<!-- /yay:links -->

## In one line
When an order is refunded, the points taken back follow the campaign settings and product categories from when the points were earned. Edits made since don't change them.

## Problem
- A purchase campaign can leave out products and categories (Excluded products, Excluded categories). A refund takes back points for the share of the counted lines that was refunded.
- Today that share is worked out with the campaign's exclusions and the products' categories as they are at refund time.
- Example from the review: an order has product X for $50 (excluded) and Y for $50 and earns 50 points on Y. The merchant later removes X from the exclusions and fully refunds X: 25 points are taken back, though Y wasn't refunded.
- The other way round, excluding a product after the award means refunding it takes back nothing.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper earns points on an order under a purchase campaign with some products excluded.
2. Later, the merchant edits the campaign's Excluded products or Excluded categories, or moves a product to another category.
3. The merchant refunds part of the order in WooCommerce.
4. The shopper's Ledger shows "Points reclaimed after a refund on order #N" for the share of the lines that earned points then.
5. Refunding only a line that was excluded then takes back nothing.

## Rules and edge cases
- Lite and Pro alike. Exclusions are set in the Pro campaign editor; a Lite store keeps any it had.
- The lines that counted are the ones counted at award time: the campaign's exclusions and each product's categories then.
- Each award on the order is checked on its own, so two campaigns on one order each follow their own settings.
- A campaign deleted since the award still uses its settings from award time.
- Other refund rules stay: a refund takes back a share of the points, and free rewards follow their own rule.
- Old data: points earned before 1.1.2 carry no record of the settings; see Open questions.

## Out of scope
- Changing how many points an order earns.
- Recomputing past refunds.
- Taking back points for tier bonuses or multipliers differently from today.

## Done when
- [ ] Changing a campaign's exclusions or a product's category after an award does not change how many points a later refund takes back.
- [ ] In the review's example, fully refunding X after removing its exclusion takes back 0 points.
- [ ] Excluding Y after the award and refunding Y fully takes back all 50 points.
- [ ] With the campaign unchanged, refunds take back the same points as in 1.1.1.
- [ ] Refunding a line in an order earned under a since-deleted campaign uses that campaign's settings from award time.

## Open questions
- For points earned before 1.1.2, with no record of the settings then, use today's settings (as now) or count every line? Leaning: today's settings, as in 1.1.1.

## For developers
- Cause: `includes/Engine/Earning/Reversal.php:235-253` `bases()` re-reads `find_campaign()`; `Engine/Points/BaseCalculator.php:44-52` `includes_line()`; `ContextFactory.php:287` live `wp_get_post_terms`. The ledger row stores only `campaign_id`.
- Fix hint: at award, record which order lines counted (e.g. order item meta or a small snapshot with the earn) and read it in `bases()`; keep today's path as fallback for rows without it.
