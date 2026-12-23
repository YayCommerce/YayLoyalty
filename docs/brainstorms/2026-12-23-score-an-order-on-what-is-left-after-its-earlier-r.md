---
id: BS-20
title: Score an order on what is left after its earlier refunds
status: decided
from: R-36
decision: Score on what is left
picture: confirmed 2026-12-23
mockup:
created: 2026-12-23
---
# BS-20 Score an order on what is left after its earlier refunds

<!-- yay:links -->
[R-36](../roadmap/v1.1.2.md#r-36-refunds-made-before-an-order-completes-still-earn-points) · [R-36 brief](../briefs/R-36-refunds-made-before-an-order-completes-still-earn.md)
<!-- /yay:links -->

## Problem
A merchant refunds an out-of-stock item while the order is Processing, then completes the rest. The refund finds no earn row, so it takes nothing back (`Reversal::refund()`), and completion scores the original line items (`ContextFactory::from_order()`). A $100 order with $40 refunded earns 100 points instead of 60. A refund made after completion is handled right.

Checked:
- Completion (`OrderListener::on_awardable()`) and the licence catch-up (`ResumeJob::run()`, through `AWARD_ACTION`) share the same award, so one fix covers both.
- The roadmap's hint, calling `Reversal::settle_earlier_refunds()` after the award, gives the right balance but writes +100 then -40. The order note says "Earned 100 points", and the Points earned email reads the row's own points (`PointsEarnedEmail::reported_points()`). The brief wants one smaller figure in the note, My Points, the Customers drawer and the email.

## Picture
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

## Direction
**Score on what is left.** Size M (the roadmap says S).

- The award scores each line net of the refunds stored so far: its own refunded amount, plus its share of any refunded amount that names no items. Product and category exclusions, the rate, rounding and caps then apply as usual.
- The refunds counted are remembered on the order, written with the earn row. `Reversal::refund()` leaves them out of both the original and the refunded base, so a later refund takes only its own share of the 60.
- An order whose refunds leave nothing (`Reversal::refund_state()`) is skipped before the award with its own reason and note. It fires no `yayloyalty_order_awarded`, so milestones and referrals don't pay on it.

Why: one earn row makes the note, My Points, the drawer, the email, the tier and the daily limit agree without touching any of them.

What would change my mind: a product owner who prefers to see the refund in the history as its own row. Then award-and-settle is a few lines.

## Discarded
- **Award in full, then claw back** (the roadmap's hint): least code, and a deleted refund restores its points, but the history shows +100 and -40, and the note and email say 100.
- **Award in full, claw back, and reword the note and email:** the history still shows two rows, and each reader needs its own correction.

## Risks and edge cases
- **Counting a refund twice.** `GuestOrders::settle()` and the admin grant (`OrderPointsRestController`) call `settle_earlier_refunds()` after their award. The guest path must find nothing left to take. The grant is a figure staff typed, so it needs its own check: the suggested figure must not be net and then reduced again.
- **Orders that earned before the upgrade** have nothing remembered: they must reverse exactly as today.
- Several refunds before and after completion, on the same line or different ones; rounding must not take more than the row holds.
- Tax: campaigns may earn on tax, so the refunded tax has to come off too.
- Deleting a refund after the award: one the award counted restores nothing, one made later restores its clawback.
- Refunds read from storage, not the cached totals, as `Reversal::refunds()` already does.
- An order fully refunded then completed appears as missing points on the orders list unless it is left out.
- A referral decided by the daily job (`ReferralLifecycle::settle()`) doesn't go through the award, so it needs the fully-refunded check too.
- Lite and Pro share the award; the Pro parts are the catch-up, milestones and referrals. Checkout type makes no difference.

## Open questions
None. The user settled both on 2026-12-23, without waiting for the product owner:
- BL-72: a refund of an amount only lowers the points of an order completed after it.
- BL-73: an order still earns when its refunds bring it under the campaign's minimum.
