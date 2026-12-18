---
item: R-43
title: A small partial refund during the referral hold rejects the whole referral
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-43 A small partial refund during the referral hold rejects the whole referral

<!-- yay:links -->
[R-43](../roadmap/v1.1.2.md#r-43-a-small-partial-refund-during-the-referral-hold-rejects-the-whole-referral)
<!-- /yay:links -->

## In one line
A partial refund on a referred friend's first order during the hold rejects the referral only when it takes the order below the Minimum order. A small refund no longer costs the advocate their reward.

## Problem
- In Pro, a referral waits on hold for the days set in Referral › Referral settings › Hold for after the friend's order completes. The hint says "A refund during the hold cancels the reward."
- Today any refund, even refunding shipping on a large order, rejects the referral for good, with the reason "Order refunded during the hold".
- After the hold, the same refund only takes back a share of the advocate's points, so the hold is stricter than the payout.
- Example from the review: the friend's first order of $200 completes, the merchant refunds $5 shipping during a 14-day hold, and the advocate never gets paid.
- How others do it: Yotpo reverses only when the purchase drops below the minimum spend. WooCommerce "Affiliate and Referral" keeps the reward pending on a partial refund and rejects on a full one. Smile removes the matching amount.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A friend's first order completes; in Referral, the referral shows On hold with "releases" and its date.
2. The merchant refunds part of the order during the hold, leaving it at or above the Minimum order.
3. The referral stays On hold and keeps the same release date.
4. When the hold ends, the advocate gets their points in full, shown in their Ledger.
5. If a refund takes the order below the Minimum order, or refunds it fully, the referral shows Rejected with "Order refunded during the hold", as today.
6. The Hold for hint now reads that a refund cancels the reward only when it takes the order below the minimum, or refunds it fully.

## Rules and edge cases
- Pro only; Lite has no referrals.
- Each refund during the hold re-checks what's left of the order, after all its refunds so far, against the Minimum order.
- What's left is counted the same way the Minimum order counts the friend's order for the discount (before discounts, without shipping).
- With Minimum order 0, only a full refund rejects the referral.
- A referral already paid behaves as today: a refund takes back a share of the advocate's points.
- Deleting a refund does not bring back a referral it rejected.
- Old data: referrals rejected in 1.1.1 by a small refund stay rejected; see Open questions.

## Out of scope
- Paying the advocate less because of a partial refund during the hold.
- Undoing a rejection when a refund is deleted.
- Changing how the friend's discount or the hold length work.

## Done when
- [ ] A partial refund during the hold that leaves the friend's order above the minimum keeps the referral on hold, and the advocate is paid when the hold ends.
- [ ] A refund that takes the order below the Minimum order rejects the referral with "Order refunded during the hold".
- [ ] With Minimum order 0, a partial refund keeps the referral on hold and a full refund rejects it.
- [ ] Two small refunds that together take the order below the minimum reject the referral on the second one.
- [ ] The Hold for hint describes the new rule.

## Open questions
- Should 1.1.2 put back on hold, or let the merchant approve, referrals rejected in 1.1.1 by a refund that left them above the minimum? Leaning: no automatic repair; note it in the changelog.
- Exact new hint text. Leaning: "0 pays as soon as the order completes. A refund that takes the order below the minimum, or a full refund, cancels the reward."

## For developers
- Cause: `includes/Pro/Referrals/ReferralLifecycle.php:54-66` rejects any on-hold referral on `yayloyalty_order_reversed`; `Engine/Earning/Listeners/OrderReversalListener.php:48-69, :176-191` fires it for every refund, partial or not.
- Minimum comes from the referral's `terms` snapshot, not live settings. Post-payout clawback: `docs/knowledge/decisions.md` (2026-11-18).
