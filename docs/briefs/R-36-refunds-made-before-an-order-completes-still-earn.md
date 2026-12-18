---
item: R-36
title: Refunds made before an order completes still earn points
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-36 Refunds made before an order completes still earn points

<!-- yay:links -->
[R-36](../roadmap/v1.1.2.md#r-36-refunds-made-before-an-order-completes-still-earn-points)
<!-- /yay:links -->

## In one line
When a merchant refunds part of an order before marking it Completed, the shopper earns points only on what they kept, not on the full original order.

## Problem
- A merchant often refunds an out-of-stock item while the order is still Processing, then completes the rest.
- Today the refund finds no points to take back, and completing the order then awards points on the full original total.
- The same happens to orders completed during a Pro licence pause, which earn later when the licence is back.
- The plugin already settles earlier refunds when a guest claims an order from My Points or an admin awards an order by hand; normal completion skips that step.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper places a $100 order; it is Processing.
2. The merchant refunds a $40 item from the WooCommerce order screen.
3. The merchant marks the order Completed.
4. The order note reads "Earned … points" for the $60 kept, and the shopper's My Points history and the Customers drawer show the same figure.
5. The Points earned email, when on, states that smaller figure.

## Rules and edge cases
- Points are worked out on what is left after every refund made before the award, items and amounts alike.
- An order fully refunded before completion earns nothing.
- Refunds made after the award keep working as today: they take back points.
- An order completed during a licence pause and awarded after it follows the same rule (Pro).
- Same in Lite and Pro.
- Orders already over-awarded before 1.1.2 are not corrected by the update.

## Out of scope
- Finding and correcting orders already over-awarded.
- How refunds after completion take back points.

## Done when
- [ ] An order refunded in part before Completed earns only on what the shopper kept, also when it is awarded after a licence pause.
- [ ] A $100 Processing order with a $40 refund, then Completed, earns the points for $60 in the order note and My Points.
- [ ] An order fully refunded before completion earns no points.
- [ ] A refund made after completion still takes back points as before.

## Open questions
- Should 1.1.2 give merchants a way to find orders over-awarded this way? Leaning: no; mention it in the changelog and let merchants use Adjust points on the Customers page.

## For developers
- Cause: `OrderListener::on_awardable()` scores the original line items and never calls `Reversal::settle_earlier_refunds()` (`includes/Engine/Earning/Listeners/OrderListener.php:207-231`; scoring `Points/ContextFactory.php:40-52`). Same in `Pro/Licence/ResumeJob.php:80`.
- `settle_earlier_refunds()` (`Reversal.php:106`) is already called from `AccountClaimOrder.php:133` and `OrderPointsRestController.php:77`; the fix is likely the same call.
