---
id: P-52
title: Every change to points refreshes the same screens
status: done
from: BS-40
roadmap: R-54
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-52-every-change-to-points-refreshes-the-same-scr
pr: 365
editions: [pro, lite]
created: 2026-12-28
---
# P-52 Every change to points refreshes the same screens

<!-- yay:links -->
[BS-40](../brainstorms/2026-12-28-every-change-to-points-refreshes-the-same-screens.md) · [R-54](../roadmap/v1.1.2.md#r-54-approving-a-referral-leaves-the-advocates-ledger-activity-and-tier-stale) · [R-54 brief](../briefs/R-54-approving-a-referral-leaves-the-advocate-s-ledger.md)
<!-- /yay:links -->

## Goal
After an admin action that moves points, every screen of the admin shows the new figures when it is next looked at, without reloading the page.

Done means:
- Right after approving a referral, the advocate's Points ledger, Activity log, Customers row and tier card, the Ledger page and the Dashboard show the payout. A drawer seen before the approval shows it too when opened again.
- Approve selected on two advocates shows each payout in each drawer.
- Rejecting a referral moves no points and shows it as rejected in the drawer's Referrals tab.
- Adjust points (one or several customers) and import refresh the same screens.

## Decisions
- **One shared refresh, for more than referrals** (the user, BS-40). Adjust points and import leave the tier card or the Dashboard old for the same reason; both were seen in a browser on 2026-12-28.
- **The brief's "with the drawer open, Approve adds the row" is checked as close, approve, open again** (the user, BS-40). The drawer covers the page and blocks the Approve button.
- **It refreshes by group, not by customer id** (BS-40): everything under `['customer']`, `['tier']` and `['dashboard']`. Only open screens send a request. A trial build passed 63 of 63 browser checks, against 39 today.
- `['tier']` is written as a plain string in `lib/`, because `TIER_KEY` lives in `src/pro/` and must not reach Lite. `['customer', 'store-ledger']` is already written that way (developer).
- The refresh runs when an action fails as well as when it succeeds. Bulk runs, import and approvals already did; adjusting one customer and removing a tier did not, so a save whose answer was lost left the old balance and invited a second one (added after the browser checks, 2026-12-28). The approval still waits for the referral lists before its toast, and does not wait for the rest (developer).

**Keeps working:** the unsent rows an expired session leaves ticked in Approvals and in the import preview; the bulk adjust preview, which already reloads after a run; removing a manual tier, which is right today; Lite, where `['tier']` matches nothing.

**Not in this plan:** a second browser tab, payouts by the daily job (both out of scope in the brief), and removing `useAssignCustomerTierMutation`, which no screen calls any more.

## Picture
From BS-40, confirmed 2026-12-28:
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

## Tasks
- [x] T1 Replace `invalidateCustomerViews()` with one function that marks everything under `['customer']`, `['tier']` and `['dashboard']` as out of date. Call it from both Adjust points mutations, `refreshBalances()` of the import, the referral decision (which keeps refreshing `['referral', 'list']`) and the two manual tier mutations. With its js test — `apps/admin/src/lib/queries/customer.queries.ts`, `apps/admin/src/pages/tools/tools-import.use-import.ts`, `apps/admin/src/pro/referral/referral.queries.ts`, `apps/admin/src/pro/tiers/tiers.queries.ts`, `tests/js/lib/queries/points-views-refresh.test.tsx` (new) [size: S]
- [x] T2 Add a browser test to the approvals flow: with tiers on, look at two advocates' drawers and the Dashboard, approve both with Approve selected, then look again without a reload — `tests/e2e/specs/referral-approvals.spec.ts` [size: S]
- [x] T3 Document that every write that moves points calls the shared refresh, and add the new tests to the coverage tables — `docs/knowledge/admin-spa.md`, `docs/knowledge/helpers.md`, `docs/knowledge/testing.md`, `docs/knowledge/e2e.md` [size: S]

## Verify
The js checks run the real mutations on a real query cache with only the API client mocked, and read which cached screens are out of date afterwards.
- ✅ Approving a referral marks the advocate's ledger, activity, detail and referrals, the Customers list, the Ledger page, the tier card, the referral lists and both Dashboard requests (js) — proof: `yayh test run js --id=P-52` → 6 passed; 5 of them failed without the fix
- ✅ An approval the server refuses with a 409 marks the same screens (js) — proof: `yayh test run js --id=P-52` → 6 passed; 5 of them failed without the fix
- ✅ Rejecting a referral marks the drawer's Referrals tab and the referral lists (js) — proof: `yayh test run js --id=P-52` → 6 passed; this one also passes without the fix, it guards what already worked
- ✅ Adjusting one customer marks the tier card and the Dashboard as well as the customer's screens (js) — proof: `yayh test run js --id=P-52` → 6 passed; 5 of them failed without the fix
- ✅ Adjusting one customer whose answer is lost still marks all of them (js) — proof: `yayh test run js --id=P-52` → 7 passed; this one failed without the fix
- ✅ Adjusting several, with one of them failing, still marks all of them (js) — proof: `yayh test run js --id=P-52` → 6 passed; 5 of them failed without the fix
- ✅ An import that stops halfway still marks the tier card, the customer screens and the Dashboard (js) — proof: `yayh test run js --id=P-52` → 6 passed; 5 of them failed without the fix
- ✅ Unrelated cached data, such as campaigns and settings, is left alone (js) — proof: `yayh test run js --id=P-52` → 6 passed; 5 of them failed without the fix
- ✅ After Approve selected on two advocates, each drawer seen before shows the payout in its Points ledger, the change in its Activity log and the new tier, and the Dashboard's Points issued went up, with no page reload (e2e) — proof: `yayh e2e run --grep "@P-52"` → passed; on the old build it failed with the Dashboard 2,000 points short
- ✅ `yayh e2e run --grep "@flow-referral-approvals|@flow-customer-adjust-points|@flow-tools-import"` → exit 0
- ✅ `yayh test run js` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ With the Lite build on the test site: open the Dashboard, then Customers › a customer › Adjust points, add 900, and go back to the Dashboard by its menu link. Points issued is 900 higher, and no request to `/tiers` or `/customers/<id>/tier` was sent. — proof: Playwright on the Lite build → 6,090 before, 6,990 after, 0 tier requests of 12
- ✅ With the Pro build on the test site, repeat BS-40's seven actions (approve one, approve two, reject, adjust one, adjust two, import two, remove a manual tier): every screen shows the new figures. — proof: Playwright on the Pro build → 63 of 63 screen checks right, against 39 of 63 on the old build
- ✅ With every request 3 seconds slower, approve, adjust and import, also leaving the page or opening the drawer before the answer: each screen ends on the new figures. — proof: Playwright with the Pro build → right 2.5 to 6.3 seconds later; the old figures show until the reload answers

## Risks
- A screen seen before shows its old figures for a moment while it reloads: under 0.2 seconds locally, about 3 seconds when each request takes 3.
- Adjust points in an open drawer sends three more small requests (tier card, tier list, Referrals tab).
- A later write that moves points can still forget the call; the note in `admin-spa.md` is the only guard.
- P-51 (CSV import) is being built at the same time and changes `tools-import.use-import.ts` and the same docs tables. It leaves `refreshBalances()` alone, so whichever merges second has small conflicts to settle, then runs both plans' import tests.
- Nothing is stored, so rolling back is reverting T1.
