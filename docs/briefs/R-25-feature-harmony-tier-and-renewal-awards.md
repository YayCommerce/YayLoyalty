---
item: R-25
title: Feature harmony: tier and renewal awards
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-25 Feature harmony: tier and renewal awards

<!-- yay:links -->
[R-25](../roadmap/sprint-3.md#r-25-feature-harmony-tier-and-renewal-awards)
<!-- /yay:links -->

## In one line
When tiers, subscription renewals and the daily earning limit are on together, an order pays a predictable amount. One tier counts for the whole order, and a renewal never earns nothing.

## Problem
- 1.1.0 shipped VIP tiers, renewal campaigns and the daily limit separately; two cases where they meet were left open.
- Tier per award: one order can write several awards (order points, a renewal or milestone bonus). If the order's own points promote the customer, later awards from the same order pay at the new tier, so the result depends on write order. A customer can't tell why two awards on one order use different multipliers.
- Renewal skipped: a renewal campaign can be set to pay "instead of order points". When a condition or the daily limit skips it, the renewal order gets no points at all. A normal order would have earned.
- Both decided by the product owner on 2026-12-04.

## What the user sees
Pro only (tiers and renewals are Pro).
1. A Gold customer (×1.5) is 20 points under Platinum (×2). They place an order worth 100 points, and it completes.
2. Every award from that order uses Gold's ×1.5: 100 order points pay 150, and a 200-point milestone bonus from the same order pays 300, not 400. The customer moves up to Platinum after that.
3. Their next order earns at Platinum's ×2.
4. A subscriber's renewal order completes. The merchant's renewal campaign "200 points instead of order points" is skipped because the customer already hit today's limit, or doesn't meet the campaign's conditions.
5. The renewal order earns the normal order points instead, capped by what is left of the daily limit (possibly 0 when the limit is used up).
6. The order notes say the renewal campaign was skipped and why, and what the order earned instead.

## Rules and edge cases
- "Tier when the order was placed" is the tier the customer held at the moment the order was created, not when it completed.
- An order placed by a customer with no tier pays every award at ×1. Orders placed before 1.1.1 keep today's behaviour (the tier when each award is written).
- A tier change between placing and completing (a refund of another order, a staff change, a review) doesn't change that order's multiplier.
- A refund takes back exactly what each award paid, at the multiplier it got.
- The per-order points cap applies after the multiplier, as today.
- Renewal fallback applies only when the renewal campaign is set to replace order points and is skipped by its conditions, its dates or the daily limit. A paused or deleted campaign is not "skipped": order points apply as if no campaign existed, as today.
- The fallback order points follow the normal purchase rules (rate, rounding, minimums, tier multiplier, daily limit).
- A renewal that the campaign does pay earns only the campaign's points, as today.

## Out of scope
- Re-paying past orders that were paid at a different tier or earned nothing.
- Changing how tiers are evaluated or reviewed.
- Renewal campaigns that add to order points (already work).

## Done when
- [ ] With the example above, the order pays 150 and 300 points, and the customer is Platinum afterwards.
- [ ] A tier change between placing and completing an order doesn't change that order's multiplier.
- [ ] Fully refunding that order takes back exactly 150 and 300.
- [ ] A renewal whose campaign replaces order points, but is skipped by the daily limit or a condition, earns the normal order points within what's left of the limit. An order note says why.
- [ ] A renewal the campaign pays still earns only the campaign's points.

## Open questions
None

## For developers
- Decisions: BL-39 and BL-22 (both decided 2026-12-04). The order's tier needs to be recorded at order creation to survive later changes.
- Pro hooks must attach before `EarningService::build()` runs (hard rule 4).
