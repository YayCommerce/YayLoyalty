---
id: B-15
title: After a downgrade to Lite a partial refund leaves milestone points
status: fixed
severity: low
editions: [lite]
found_in: 1.1.1-rc.2
fixed_in: 1.1.1
branch: fix/b-15-after-a-downgrade-to-lite-a-partial-refund-le
pr: 296
created: 2026-12-11
---
# B-15 After a downgrade to Lite a partial refund leaves milestone points

## Symptoms
A store goes from Pro to Lite. A partial refund of an order takes back its order points, but not the milestone points that order paid.

## Environment
YayLoyalty 1.1.1-rc.2 built zips, WordPress 7.2, WooCommerce 11.3.1. Found in P-20's browser run.

## Repro steps
1. Pro: an order pays order points and a milestone.
2. Switch to Lite.
3. Refund part of the order: only order points are taken back.

## Root cause
`includes/Engine/Earning/Reversal.php:76`: `refund()` skips milestone rows until the order is fully refunded and leaves them to Pro's `MilestoneReconcile`, which Lite doesn't have. The product owner decided on 2026-12-11 that Lite takes them back. Confidence: high.

**Why now:** since milestones shipped (1.1.0).
**Blast radius:** Pro must keep taking a step back whole, only when it is no longer reached. A full refund or cancel already takes everything back in Lite.

## Fix options
1. Without Pro, take the refunded share back, as for order points (recommended).
2. Take every milestone point back on any refund: a $10 refund of a $1,000 order would cost them all.

## Regression test proposal
[integration] with Pro's hook removed, a partial refund takes the same share of both rows; with it, the existing Pro tests still pass.

## Fix
After a downgrade from Pro to Lite, a partial refund left milestone points with the shopper, because only Pro takes them back. Lite now takes back the refunded share.

- `Earning\Reversal::refund()` leaves milestone rows alone only when something else handles them.
- New internal filter `yayloyalty_milestones_reconciled`, default false; Pro answers true, so Pro is unchanged.

Verified: `yayh test run integration`: 351 OK. The new test failed without the fix (0 points taken instead of 125).

Decided:
- Pro rata, not whole: a small refund shouldn't cost every milestone point, and Lite can't tell which steps are still reached.
