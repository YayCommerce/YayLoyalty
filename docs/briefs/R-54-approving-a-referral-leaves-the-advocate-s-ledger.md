---
item: R-54
title: Approving a referral leaves the advocate's ledger, activity and tier stale
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-54 Approving a referral leaves the advocate's ledger, activity and tier stale

<!-- yay:links -->
[R-54](../roadmap/v1.1.2.md#r-54-approving-a-referral-leaves-the-advocates-ledger-activity-and-tier-stale)
<!-- /yay:links -->

## In one line
After a Pro merchant approves a held referral, the advocate's points ledger, activity log, Customers row, tier and the Dashboard figures show the payout at once, not minutes later.

## Problem
- Pro merchants approve held referrals on YayCommerce › YayLoyalty › Referral › Approvals, often with the advocate's drawer open to check them.
- After Approve, the drawer's balance updates, but the Points ledger and Activity log tabs show no payout row. The Customers list and the tier card keep the old figures for up to 5 minutes.
- A merchant who checks the ledger may think the payout failed and pay the advocate again by hand with Adjust points.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. The merchant opens Referral › Approvals and clicks Approve on a held referral (or ticks several and clicks Approve selected).
2. The referral leaves the list and the waiting count drops, as today.
3. They open the advocate's drawer. The balance, the Points ledger tab and the Activity log tab all show the referral payout.
4. The tier card shows the advocate's current tier, including any change the payout caused.
5. On Customers, the advocate's row shows the new balance.
6. On the Dashboard, the figures include the payout.
7. Reject works the same way: the drawer's Referrals tab shows the rejected referral, and no balance changes.

## Rules and edge cases
- Every view of the advocate refreshes right after the decision, whether the drawer was open or opened later.
- Approve selected refreshes every advocate it paid.
- An approval refused because the referral changed in the meantime still refreshes the lists, as today.
- The Pro Ledger page shows the payout row too.
- The Dashboard figures refresh right after an approval, together with the Ledger, Activity, Customers and tier.
- Pro only: Lite has no referrals.

## Out of scope
- Refreshing a second browser tab left open on the same admin.
- Payouts made by the daily job when a hold ends; those already show on the next page load.

## Done when
- [ ] Right after approving a referral, the advocate's Ledger, Activity, Customers row and tier, and the Dashboard figures, show the payout.
- [ ] With the advocate's drawer open, Approve adds the payout row to its Points ledger tab without reopening it.
- [ ] Approve selected on two referrals of different advocates shows each payout in each drawer.
- [ ] Reject changes no balance and shows the rejected referral in the drawer's Referrals tab.

## Open questions
None

## For developers
- Cause: `apps/admin/src/pro/referral/referral.queries.ts:58-63` invalidates only `['referral','list']`, `['customer','referrals']` and `['customer','detail']`; the default staleTime is 5 minutes (`main.tsx:25`).
- Fix hint: call `invalidateCustomerViews(queryClient, advocateId)` for each paid advocate, plus the tier key (`TIER_KEY` in `pro/tiers/tiers.queries.ts`) and the Dashboard query keys.
