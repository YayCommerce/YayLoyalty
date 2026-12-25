---
id: BS-32
title: A refund takes back points by what the award counted
status: decided
from: R-46
decision: Remember what each award left out
picture: confirmed 2026-12-25
mockup:
created: 2026-12-25
---
# BS-32 A refund takes back points by what the award counted

<!-- yay:links -->
[R-46](../roadmap/v1.1.2.md#r-46-refund-clawback-uses-the-campaigns-current-settings-not-those-at-award-time) · [R-46 brief](../briefs/R-46-refund-clawback-uses-the-campaign-s-current-settin.md)
<!-- /yay:links -->

## Problem
A purchase campaign can leave out products and categories, and can count tax. After a partial refund, the shopper loses the wrong number of points when any of that changed since the award. `Reversal::bases()` reads the campaign and the products' categories as they are when the refund comes (`includes/Engine/Earning/Reversal.php:249-272`, `BaseCalculator::includes_line()`, `ContextFactory::category_ids()`).

Checked in the code on 2026-12-25 (read, not run):
- **The full refund is right already.** `ClawbackMath::owed()` takes back the whole award whatever the lines say.
- **Tax is wrong even when nothing changed.** `BaseCalculator::compute()` adds line tax when the campaign counts it, but `bases()` shares by line totals without tax. Lines with different tax rates lose the wrong share.
- **A campaign that awarded points can't be deleted in the admin**, only archived (`CampaignRestController.php:335`, `is_deletable()`). The brief's deleted campaign happens only outside the admin.
- **An order already remembers things per award:** `_yayloyalty_counted_refunds` is keyed by ledger row (`PendingPoints::set_counted_refunds()`).

## Picture
Confirmed by the user on 2026-12-25. Rests on brief R-46 (ready), except the lines under it.
```
Merchant: no new screen or setting. Editing Excluded products, Excluded categories
or the campaign's tax switch only affects later awards.

Example 1: X $50 (excluded) and Y $50, the shopper earned 50 points
  Then the merchant...                Refunds   Today   After
  takes X off the exclusions          X         -25     0
  excludes Y                          Y         0       -50
  moves Y to an excluded category     Y         0       -50
  changes nothing                     half Y    -25     -25

Example 2: the campaign counts tax, 1 point per $1
  A $100 without tax, B $100 + $20 tax, the shopper earned 220 points
  Refunds                             Today     After
  B and its tax ($120)                -110      -120
  A ($100)                            -110      -100
  One tax rate for all, tax refunded too: the same as today.

Shopper, Ledger: still "Points reclaimed after a refund on order #N", with the right number.

Free and Pro: the same. Exclusions are edited in Pro only; the tax switch is in both.

Data: when points are awarded, the order remembers which lines did NOT count and
whether tax counted, per award. With no line left out and no tax, nothing is stored.

Done when:
  - The cases above give the "After" column.
  - Switching tax on or off after the award doesn't change what is taken back.
  - Two campaigns on one order each take back only their own points.
  - Several refunds never take back more than was awarded.
```
Decided by the user, beyond or against the brief:
- The order remembers which lines were left out, not each line's points. A right result matters more than the brief's wording.
- A campaign that counts tax may take back a different number than 1.1.1 did, because 1.1.1 was wrong there.
- Orders awarded before the update get no special handling: every line counts, without tax. The plugin is new and has few users.

## Direction
**Remember what each award left out.** Size S.

- When an award is written for an order, `EarningService::write_award()` has the campaign it was scored with and the order's lines. The lines that campaign left out, and whether it counted tax, are saved on the order under the new ledger row's id, in the same transaction (`PendingPoints::mark_awarded()`).
- `Reversal::bases()` reads that instead of the campaign. No record means every line counts, without tax, which is also right for manual grants and referral rewards.
- With tax counted, both the scored amount and the refunded amount include line tax. The totals kept for refunds made before the award (`counted_refunds()`) must then hold the tax too.
- The formula in `ClawbackMath` stays, so rounding and the cap at the award don't change.

Why: it fixes the cause (a refund reading live settings), stores nothing on most orders, and needs no rounding per line.

What would change my mind: a need to show merchants the points of each line.

## Discarded
- **Keep each line's points, as the brief says:** tier multipliers, the daily limit and rounding would have to be split over the lines, for the same result in the brief's examples.
- **Save the campaign's settings at the award:** also needs every product's categories at that time, so it stores the most.
- **Leave the tax formula alone:** the user prefers the right number over matching 1.1.1.

## Risks and edge cases
- **Orders awarded before the update** that had an excluded product: a partial refund can take back the wrong number, even with the campaign unchanged. Accepted by the user.
- **Orders waiting at the update** are safe: the record is written when they are awarded.
- **Only the amount refunded, tax left out:** in a campaign that counts tax, refunding B's $100 without its $20 takes back 100 points, not 120.
- **Refunds made before the award** already lower what was scored; they must not be taken again.
- **A line added to the order after the award** counts, as today.
- **Subscriptions:** a renewal must not copy the record (`SubscriptionsIntegration::ORDER_POINTS_META`).
- **Trade-in lines below 0** and amounts that name no item keep today's rules (`KeptLines`).
- **Two awards on one order at once:** the record must be written on the order as it is in the database, so neither is lost.
- **Editions:** `Reversal` and `EarningService` are shared, so Lite and Pro get the same fix.

## Open questions
None.
