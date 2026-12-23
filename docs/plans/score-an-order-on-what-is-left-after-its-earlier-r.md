---
id: P-30
title: Score an order on what is left after its earlier refunds
status: done
from: BS-20
roadmap: R-36
design:
picture: confirmed 2026-12-23
mockup:
type: fix
branch: fix/p-30-score-an-order-on-what-is-left-after-its-earl
pr: 334
editions: [pro, lite]
created: 2026-12-23
---
# P-30 Score an order on what is left after its earlier refunds

<!-- yay:links -->
[PR #334](https://github.com/YayCommerce/YayLoyalty/pull/334) · [BS-20](../brainstorms/2026-12-23-score-an-order-on-what-is-left-after-its-earlier-r.md) · [R-36](../roadmap/v1.1.2.md#r-36-refunds-made-before-an-order-completes-still-earn-points) · [R-36 brief](../briefs/R-36-refunds-made-before-an-order-completes-still-earn.md)
<!-- /yay:links -->

## Goal
A refund made before an order completes lowers the points the order earns ([R-36 brief](../briefs/R-36-refunds-made-before-an-order-completes-still-earn.md)). Done means:
- A $100 order with $40 refunded, then Completed, earns 60 points at 1 point per $1, in a single row: the order note, My Points, the Customers drawer and the Points earned email all say 60.
- The same holds for an order awarded after a licence pause (Pro).
- An order fully refunded before completion earns nothing.
- A refund made after completion takes points back as before.

## Decisions
- **Score on what is left, not award then claw back** (BS-20, the user). The roadmap's hint, `settle_earlier_refunds()`, would show +100 and -40.
- **A refunded amount with no items picked is spread over what is left of the whole order**, shipping and tax included (BL-72, the user). After completion it still takes nothing back.
- **The campaign's minimum and conditions read the order as placed** (BL-73, the user).
- **The order remembers, per earn row, which refunds that row already counted** (developer). A later refund then takes only its own share, and a row written before the update has nothing remembered and reverses as today.
- **A campaign's cap applies after the refund** (the user): with a cap of 50, $60 kept still earns 50.
- **A manual grant is net too** (the user, 2026-12-23, after review; it first kept the full figure and took the share off after). The suggestion leaves the refunds out, and what staff enter is not reduced: a refund of an amount only was never taken off, so a grant gave 100 where an award gives 60.
- **An order whose products are all refunded, shipping kept, isn't missing points** (the user, 2026-12-23): its note says so, and the badge and grant box go.
- **A renewal campaign's flat points shrink by the refunded share** (developer), rounded as a refund after completion does.
- **Milestones and referrals check for a fully refunded order themselves** (developer). BS-20 held back `yayloyalty_order_awarded`, but the claimed-order hook and the daily referral job would miss that.
- **Deleting a refund the award counted gives no points back** (BS-20); the merchant adjusts by hand.

**Keeps working:** refunds after completion, deleted refunds, cancel and trash; orders that earned before the update; guest orders joining an account; the points discount an order used, which refunds give back separately.

**Not in this plan:** the "Missing points" list filter still lists fully refunded orders (only the badge goes), since leaving them out needs a heavy query; a partial refund made before completion doesn't reject a referral.

## Picture
From BS-20, confirmed by the user on 2026-12-23.
```
Score an order on what is left after its earlier refunds (proposed, nothing built)
Rests on: brief R-36 (ready). Its flow, rules and done when hold.

Example, 1 point per $1: a $100 order, $40 refunded, then Completed
  Order note, My Points and email: 60 points, in a single row (not +100 then -40)
Adds:
  - Fully refunded, then Completed: no points row, no email. Order note:
    "No points earned: the order was fully refunded."
    Pro: that order pays no milestone bonus and no referral reward either.
  - Another $30 refunded after Completed: takes 30, 30 points left (the $40 isn't taken again)
  - A guest order that joins an account: also a single row of 60
Data: the order remembers which refunds its award already counted. Past orders are not recalculated.
Decided: a refund of an amount with no items picked counts before
   completion, spread over the whole order; after completion it takes nothing, as today.
Decided: a campaign with an $80 minimum and $60 kept still earns 60;
   the minimum is checked on the order as placed.
Assumption: deleting a refund the award already counted gives no points back; the merchant adjusts by hand.
```

## Tasks
- [x] T1 Add `KeptLines`: from an order and its refunds, each product line's total and tax left, the unpicked amounts spread over the rest, and the share of all lines kept — `includes/Engine/Earning/KeptLines.php` (new) [size: S]
- [x] T2 `Reversal::refund()` leaves the refunds an earn row counted out of its base and of what was refunded. They are read from the new order meta `_yayloyalty_counted_refunds` (earn row id to the refund ids and the line totals they left), which Subscriptions doesn't copy to a renewal — `includes/Engine/Earning/Reversal.php`, `includes/Engine/Earning/PendingPoints.php`, `includes/Integrations/Subscriptions/SubscriptionsIntegration.php` [size: M]
- [x] T3 `ContextFactory::from_order()` scores the kept lines and names the refunds counted; the award saves them with its row. `GuestOrders::settle()` drops its clawback, since its award is already net — `includes/Engine/Points/ContextFactory.php`, `includes/Engine/Points/Context.php`, `includes/Engine/Earning/EarningService.php`, `includes/Engine/Earning/PendingPoints.php`, `includes/Engine/Earning/GuestOrders.php`, `includes/YayLoyalty.php` [size: M]
- [x] T4 An order its refunds leave empty isn't awarded: a note says why, pending points are released, and the orders list badge, the grant box and the catch-up leave it alone — `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Earning/EarningService.php`, `includes/Engine/Earning/Reversal.php`, `includes/Engine/Admin/OrderMissingPoints.php` [size: S]
- [x] T5 Pro: a fully refunded order pays no milestone and rejects its referral as not qualifying, and doesn't count toward an order-count milestone; renewal flat points shrink by the refunded share — `includes/Pro/Milestones/MilestoneAwards.php`, `includes/Pro/Milestones/MilestoneStanding.php`, `includes/Pro/Referrals/ReferralLifecycle.php`, `includes/Pro/Renewals/RenewalHandler.php` [size: S]
- [x] T7 The manual grant suggests the net figure and saves the refunds it counted, so `settle_earlier_refunds()` goes; `Reversal::left_nothing_to_earn()` covers an order that keeps only shipping or fees — `includes/Engine/Earning/EarningService.php`, `includes/Engine/Earning/Reversal.php`, `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Admin/OrderMissingPoints.php`, `includes/Controllers/OrderPointsRestController.php` [size: S]
- [x] T6 Update the knowledge docs — `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `docs/knowledge/decisions.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- ✅ $40 of $100 refunded, then Completed: one row of 60, the order note and the Points earned email say 60 (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ The kept amount is right for a picked line, an amount only, both together, tax and shipping, and an excluded product (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ After that award, another $30 refunded leaves 30, refunding the rest leaves 0, and deleting the later refund restores its points (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ Fully refunded, then Completed: no row, no email, the note says why, no Missing badge, and a $0 order with no refund isn't taken for one (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ $60 kept with an $80 minimum still earns 60 (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ A row with nothing remembered, and refunds made only after completion, reverse as before (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ An order awarded after a licence pause, and a guest order joining an account, each earn one row of 60 (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ A fully refunded order pays no milestone and rejects its referral; a renewal's flat points shrink by the refunded share (integration) — proof: yayh test run integration → 617 tests pass, 28 of them P-30's
- ✅ A manual grant after a refund, of a line or an amount only, suggests and keeps 60; a later refund takes only its own share (integration) — proof: yayh test run integration → 621 tests pass
- ✅ Every product refunded with shipping kept: the note says so, no Missing badge or grant box, and deleting the refund brings them back (integration) — proof: yayh test run integration → 621 tests pass
- ✅ `yayh test run all` → exit 0
- ✅ `composer test` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0

## Risks
- **Taking one refund twice** is the worst failure: the shopper would lose points they earned. T2 ships before T3, in the same PR, and the tests mix refunds before and after completion.
- **Points already awarded too high** before the update stay as they are.
- **Data:** one new order meta, empty until an order with an earlier refund earns. No table or option. It stays on uninstall, like the plugin's other order meta.
- **Roll back** by reverting the PR. A later refund on an order awarded meanwhile would then count its earlier refunds again and take too many points.
