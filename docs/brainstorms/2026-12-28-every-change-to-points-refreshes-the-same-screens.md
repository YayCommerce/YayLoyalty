---
id: BS-40
title: Every change to points refreshes the same screens
status: decided
from: R-54
decision: One shared refresh for every write that moves points
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-40 Every change to points refreshes the same screens

<!-- yay:links -->
[R-54](../roadmap/v1.1.2.md#r-54-approving-a-referral-leaves-the-advocates-ledger-activity-and-tier-stale) · [R-54 brief](../briefs/R-54-approving-a-referral-leaves-the-advocate-s-ledger.md)
<!-- /yay:links -->

## Problem
A Pro merchant approves a held referral and then checks the advocate: the balance moved, but the ledger is empty. They may think the payout failed and pay again by hand. The brief's report was reproduced in a browser on 2026-12-28 (Pro build, tiers on, 1,000 points), moving between screens without reloading the page:

| After Approve | Shows |
|---|---|
| Drawer balance, Referrals tab | the payout |
| Points ledger and Activity log tabs | still empty, while their counts say 1 and 2 |
| Tier card | "No tier", 0 tier points |
| Ledger page, Customers, Dashboard | no request sent, so the old rows and figures |
| Approve selected on two advocates | both drawers wrong the same way |

**Cause:** every write lists by hand the screens to refresh, and each list misses some. The referral decision refreshes three keys (`apps/admin/src/pro/referral/referral.queries.ts:58-63`); everything else stays cached for 5 minutes (`main.tsx:26`), the Dashboard for 1.

**The same gap elsewhere,** each action run in the browser on the same day:

| Action | Still old afterwards |
|---|---|
| Adjust points, one customer (`customer.queries.ts:120-129`) | tier card, Dashboard |
| Adjust points, several (`customer.queries.ts:153-156`) | tier card, Dashboard |
| Import (`tools-import.use-import.ts:99-102`) | tier card |
| Remove a manual tier (`tiers.queries.ts:108-115`) | nothing: already right |
| Reject a referral | nothing: already right |

The admin no longer has a control to assign a tier, only to remove one (`useAssignCustomerTierMutation` has no caller).

The server is right in each case: its own Dashboard cache is dropped on every ledger write (`includes/Engine/RestAPI.php:46`).

## Picture
```
Merchant approves or rejects a referral (one, or several selected):
  The drawer, Customers, Ledger and Dashboard all show the payout,
  without reloading the page.

Also: Adjust points (one or several customers) and import refresh the
  same screens, so the tier card and the Dashboard are right at once
  there too. Removing a manual tier stays right, as today.

Free: the Dashboard is right after Adjust points and import
Pro:  plus referrals, tiers and the Ledger page
Data: nothing new stored
```
Confirmed with it, where it differs from the brief:
- **Drawer open while approving:** the brief's second check can't be done as written. The drawer covers the page and blocks the Approve button (tried in the browser). It reads: open the drawer, close it, approve, open it again, and the payout row is there.
- **Wider than referrals:** Adjust points and import are fixed too, since the cause is the same.

## Direction
**One shared refresh for every write that moves points.** Size S, admin app only, Lite and Pro.

- One function in `lib/queries/customer.queries.ts` replaces `invalidateCustomerViews()`. It marks everything under `['customer']`, `['tier']` and `['dashboard']` as out of date. Those prefixes already cover the drawer tabs, the Customers list, the Ledger page, the tier card and both Dashboard requests.
- The referral decision (which also keeps refreshing `['referral', 'list']`), both Adjust points and import call it. The manual tier writes call it too, in place of the function it replaces.
- It takes no customer id. Only screens that are open send a request; the others load when next opened, so naming each customer would save nothing worth the extra code.
- The referral decision still refreshes when it is refused, and still waits for its lists before the toast, as today.
- In Lite the `['tier']` key matches nothing. The key is a plain string there, as `['customer', 'store-ledger']` already is, so no Pro code reaches Lite.

**Tried before deciding:** a throwaway build with this change and one without it went through the same seven actions on the same site (approve one, approve two, reject, adjust one, adjust two, import two, remove a manual tier), each followed by the Dashboard, Ledger page, Customers row and every affected drawer tab.

| Build | Right | Old |
|---|---|---|
| Today | 39 of 63 | 24 |
| With the shared refresh | 63 of 63 | 0 |

- Approving sends the same requests as today. Adjust points in an open drawer sends three more: the tier card, the tier list and the Referrals tab.
- Not tried: the Lite build, a refused approval, and a partly failed bulk run or import.

Would change our mind: an admin screen that stays open during these writes and is slow to load, which would then reload on each one of a bulk run.

## Discarded
- **Fix the referral decision only:** the smallest change, but Adjust points, which a merchant uses to check or correct a payout, stays wrong.
- **The brief's hint, refresh each paid advocate by id:** passes ids through the bulk run and refreshes the same open screens.
- **Stop caching, load every screen on each visit:** no write can miss one, but it adds requests to every page change.

## Risks and edge cases
- A screen seen before can show its old figures for a moment while it reloads, as after Adjust points today. On the local test site that was under 0.2 seconds; a slow host will show it longer.
- Approve selected sends its referrals ten at a time, and each one refreshes the open lists. That is so today; no list is added on the Approvals screen.
- A partly failed bulk run or import moved real points, so the refresh must run on failure too, as it does today.
- Reject moves no points; refreshing after it is harmless and shows the rejected referral.
- Out of scope, per the brief: a second browser tab, and payouts made by the daily job.

## Open questions
None.
