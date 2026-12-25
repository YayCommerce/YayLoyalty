---
id: P-43
title: A refund takes back points by what the award counted
status: done
from: BS-32
roadmap: R-46
design:
picture: confirmed 2026-12-25
mockup:
type: fix
branch: fix/p-43-a-refund-takes-back-points-by-what-the-award
pr: 356
editions: [pro, lite]
created: 2026-12-25
---
# P-43 A refund takes back points by what the award counted

<!-- yay:links -->
[BS-32](../brainstorms/2026-12-25-a-refund-takes-back-points-by-what-the-award-count.md) · [R-46](../roadmap/v1.1.2.md#r-46-refund-clawback-uses-the-campaigns-current-settings-not-those-at-award-time) · [R-46 brief](../briefs/R-46-refund-clawback-uses-the-campaign-s-current-settin.md)
<!-- /yay:links -->

## Goal
A partial refund takes back the points the refunded items earned, whatever the merchant changed in the campaign or the catalog since the award.

Done means:
- Changing a campaign's exclusions or a product's category after the award doesn't change what a refund takes back.
- X (excluded) and Y at $50 each, 50 points earned: refunding X after its exclusion is removed takes back 0; refunding Y after it is excluded takes back 50.
- A campaign that counts tax takes back by the amount with tax: A $100 and B $100 + $20 tax, 220 points, refunding B with its tax takes back 120 and refunding A takes back 100. Switching tax on or off later changes nothing.
- Two awards on one order each take back only their own points, and several refunds never take back more than was awarded.
- With the campaign unchanged and no tax counted, refunds take back the same points as in 1.1.1.

## Decisions
- **The order remembers what each award left out, not each line's points** (BS-32, the user). The brief asked for line points; the results are the same in its examples.
- **A campaign that counts tax takes back by the amount with tax** (the user, 2026-12-25), even where 1.1.1 gave another number.
- **Orders awarded before the update get no special handling** (the user, 2026-12-25). A row without a record counts every line, without tax.
- **A new order meta `_yayloyalty_award_basis`**, ledger row id => `counted` (order item id => product id and scored amount) and `with_tax`, instead of more keys in `_yayloyalty_counted_refunds` (developer). That one is also written for referral rows and only when a refund came first. It names the counted items on every award, changed in review from only the ones left out: a product added to the order after the award earned nothing, so refunding it must take nothing. The product id finds a counted line that was removed and added again.
- **The basis is worked out where the points are**, in `BaseCalculator`, from the campaign and lines the award was scored with (developer). `ContextLineItem` gets the order item's id for it, optional because a cart or product line has none.
- **`Reversal` stops reading campaigns** (developer), so the "campaign is gone" warning and its campaign repository go.

**Keeps working:** a full refund, cancel or trash takes back everything; an amount that names no item takes back nothing after the award; refunds made before the award aren't taken twice; manual grants, referral rewards and milestone steps are shared as today; the rounding in `ClawbackMath`.

**Not in this plan:** how many points an order earns, tier bonuses and multipliers, free rewards, showing points per line, correcting orders already refunded.

## Picture
from BS-32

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

## Tasks
- [x] T1 Say what an award was worked out on: `ContextLineItem` gets an optional order item id, set by `ContextFactory::line_item()`; a new `BaseCalculator` method returns the item ids the campaign counted and whether it counted tax — `includes/Engine/Points/ContextLineItem.php`, `includes/Engine/Points/ContextFactory.php`, `includes/Engine/Points/BaseCalculator.php`, `tests/php/unit/Engine/Points/AwardBasisTest.php` (new) [size: S]
- [x] T2 Store it with the award: `EarningService::write_award()` passes it to `PendingPoints::mark_awarded()`, which saves it under the row's id in `_yayloyalty_award_basis`, with a reader beside `counted_refunds()`; subscriptions don't copy the meta to renewals — `includes/Engine/Earning/EarningService.php`, `includes/Engine/Earning/PendingPoints.php`, `includes/Integrations/Subscriptions/SubscriptionsIntegration.php` [size: S]
- [x] T3 Refund by it: `Reversal::bases()` and `refunded_by_line()` use the stored basis, with line tax when it counted, and share by the recorded amounts rather than the order's lines as they are now (changed in review, because staff and ERPs edit orders after the award); `ContextFactory::counted_refunds()` and `PendingPoints::counted_refunds()` carry each kept line's tax too; `product_lines()` and the campaign repository go from `Reversal` — `includes/Engine/Earning/Reversal.php`, `includes/Engine/Earning/PendingPoints.php`, `includes/Engine/Points/ContextFactory.php`, `includes/Engine/Points/BaseCalculator.php`, `tests/php/integration/Engine/Earning/RefundByAwardBasisTest.php` (new), `tests/php/integration/Pro/Referrals/ReferralReversalTest.php` [size: M]
- [x] T4 Update the docs: the new order meta and the clawback rule, the decision, the test rows — `docs/knowledge/architecture.md`, `docs/knowledge/decisions.md`, `docs/knowledge/helpers.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- The basis lists the lines counted, without those excluded by product or by category, and says whether tax counted (unit)
- After the award, X's exclusion is removed: refunding X takes back 0. Y is excluded, or moved to an excluded category: refunding Y takes back all 50, and half of Y takes back 25 (integration)
- Tax counted, two tax rates: refunding B with its tax takes back 120 of 220, refunding A takes back 100, refunding B's $100 without its tax takes back 100; the same after the tax switch is turned off, and an award without tax is unchanged after it is turned on (integration)
- Tax counted and a refund made before the award: a later refund takes only its own share, and deleting it gives the points back (integration)
- A purchase and a second campaign's award on one order: each row loses only its own share, and the refunds together never take more than each award (integration)
- The campaign row is gone from the database: refunding an excluded line takes back 0 (integration)
- An award without the record is shared over every line, without tax; a renewal order doesn't copy the meta (integration)
- A product added to the order after the award takes nothing back; a line refunded to the cent gives back all its points; an order cached while its award was saved is read again (integration)
- Lines removed and added again keep their part; a foreign order in a store without decimals is read to the cent; an award whose record can't be saved isn't written; a second award keeps the first one's record (integration)
- A counted product exchanged for another after the award doesn't raise the other lines' share, and refunding every product takes every point even with shipping kept; a line refunded and then removed stays refunded; an order created as completed, which earns before its lines have ids, is shared by its lines (integration)
- Refunds between two syncs add up, a refunded line put back at what is left isn't taken twice, a deleted product is still found, another line of a counted product takes nothing, and a line repriced since the award takes the same share of what it was scored on, also when part of it was refunded before the award; a refund keeps its share when the line is repriced after it, a free line priced later takes nothing, and a product deleted before the award is still found (integration)
- A manual grant and a referral reward on an order with an excluded product are shared over every line (integration)
- Renewal orders still earn, and a full and a partial refund take their points back: `renewal-campaign.spec.ts` (e2e)
- ✅ `composer test` → exit 0
- ✅ `vendor/bin/phpcs -n includes/Engine/Earning/Reversal.php includes/Engine/Earning/PendingPoints.php includes/Engine/Earning/EarningService.php includes/Engine/Points/BaseCalculator.php includes/Engine/Points/ContextFactory.php includes/Engine/Points/ContextLineItem.php includes/Integrations/Subscriptions/SubscriptionsIntegration.php` → exit 0
- ✅ On a Pro test site, exclude product X in the purchase campaign, complete an order with X and Y at $50 each, then take X off Excluded products and refund X on the order screen → the shopper's balance stays at 50. Refund half of Y → it drops to 25 — proof: a Playwright run on the campaign editor and the order screen → the ledger held 50 and -25, and for a taxed order 220 and -120 with the tax switch turned off after the award

## Risks
- **Every partial refund goes through this code**, in Lite and Pro. The existing refund tests (`RefundBeforeAwardTest`, `ReversalFlowTest`, `ReferralReversalTest`, the milestone and renewal tests) must pass, changed only where a stored shape gains the tax.
- **Orders awarded before the update with an excluded product:** a partial refund can take back the wrong number, even with the campaign unchanged. Accepted by the user; worth a line in the changelog.
- **A record that can't be saved** must fail the award with it, not leave points without a record: it is written in the award's transaction.
- **Roll back** by reverting the PR: 1.1.1 ignores the new meta and reads the campaign again.
