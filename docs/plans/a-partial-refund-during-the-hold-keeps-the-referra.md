---
id: P-37
title: A partial refund during the hold keeps the referral
status: done
from: BS-27
roadmap: R-43
design:
picture: confirmed 2026-12-24
mockup:
type: fix
branch: fix/p-37-a-partial-refund-during-the-hold-keeps-the-re
pr: 345
editions: [pro, lite]
created: 2026-12-24
---
# P-37 A partial refund during the hold keeps the referral

<!-- yay:links -->
[PR #345](https://github.com/YayCommerce/YayLoyalty/pull/345) · [BS-27](../brainstorms/2026-12-24-a-partial-refund-during-the-hold-keeps-the-referra.md) · [R-43](../roadmap/v1.1.2.md#r-43-a-small-partial-refund-during-the-referral-hold-rejects-the-whole-referral) · [R-43 brief](../briefs/R-43-a-small-partial-refund-during-the-referral-hold-re.md)
<!-- /yay:links -->

## Goal
A partial refund during the hold costs the advocate their reward only when it takes the friend's order below the Minimum order ([R-43 brief](../briefs/R-43-a-small-partial-refund-during-the-referral-hold-re.md)). Done means:
- A refund that leaves the order at or above the minimum keeps the referral On hold with the same release date, and the advocate is paid in full when the hold ends.
- A refund that takes it below, on its own or together with earlier ones, rejects the referral with "Order refunded during the hold". So do a full refund, a cancel and the trash.
- With Minimum order 0, a partial refund keeps the referral; a refund of every product rejects it.
- After the payout, a new refund takes back only its own share.
- The Hold for hint has the brief's wording.

## Picture
from BS-27

Confirmed by the user on 2026-12-24. Rests on brief R-43 (ready): its steps, rules and done when stand.
```
Each refund during the hold counts what is left of the order again, and compares
it with the Minimum order saved on that referral.

  Minimum order $50, first order $200, On hold
  refund $5 of shipping      $200 left   stays On hold, same release date
  refund a $100 item         $100 left   stays On hold
  refund a $60 item           $40 left   Rejected "Order refunded during the hold"
  cancel or trash the order              Rejected, as today

Also fixed: what is taken back AFTER the payout
  Reward 1,000 points. $50 refunded during the hold, paid, then $10 refunded:
  without the fix   300 points taken back (the old $50 is counted again)
  with it            66 points taken back (the new $10 of the $150 that was left)

Free: no referrals      Pro: as above
Data: no new table or setting. The refunds made before the payout are noted in the
order data the plugin already keeps.
```
Decided by the user, beyond the brief:
- Minimum order 0, every product refunded and only shipping kept: the referral is **rejected**. The brief says only a full refund rejects.
- Refunds made before the order completes **count** in the first minimum check too. An order left below the minimum is rejected as not qualifying.

## Decisions
- **Re-check what is left of the order on each refund** (user, BS-27).
- **Minimum order 0 with every product refunded rejects, even if shipping is kept** (user, BS-27).
- **Refunds made before the order completes count in the first check** (user, BS-27). An order left below the minimum, or with no product left, is rejected with the existing "not qualifying" reason.
- **What is left keeps the price before discounts, by proportion** (user, BS-27): each line's subtotal times the share of the line the shopper keeps.
- **The payout notes the refunds before it in the meta an order's own points already use** (developer), `_yayloyalty_counted_refunds`, keyed by ledger row. A referral row then loses only later refunds, as a share of what was left when it was paid.
- **The payout checks an order with refunds again** (developer, from the review): a payout can run between a refund being saved and its hook, and would then pay in full and count the refund as already taken. An order with no refund isn't checked again, so a changed tax display can't reject it.
- **Whole units refunded count as their exact part** (developer, from the review): refunding one of two $50 items to the cent can leave $49.99 by amount. An amount entered without a quantity counts as entered.
- **Already rejected referrals stay rejected, and paid ones keep today's maths** (user, BS-27).

## Tasks
- [x] T1 Count what is left, and use it for both checks. In `ReferralQualifier`, make `minimum_subtotal()` take refunds off: per product line, the subtotal (plus its tax when the cart shows prices with tax) times the line's kept total over its ordered total from `KeptLines::after( $order, Reversal::refunds( $id ) )`, or the whole line when its total is 0. Move the minimum comparison out of `check()` into one method both callers use, with the same rounding. In `ReferralLifecycle::on_order_reversed()`, keep a held referral only when the order's status is not `trash` or one of `OrderStatus::no_points()`, `Reversal::left_nothing_to_earn()` is false, and what is left in the base currency meets the `min_order` of the referral's terms; otherwise reject as today. In `decide()`, replace `Reversal::is_all_refunded()` with `left_nothing_to_earn()`. Change the old $10 refund test to the new rule and update the docblocks — `includes/Pro/Referrals/ReferralQualifier.php`, `includes/Pro/Referrals/ReferralLifecycle.php`, `tests/php/integration/Pro/Referrals/ReferralReversalTest.php`, `tests/php/unit/Pro/Referrals/ReferralQualifierTest.php` [size: S]
- [x] T2 Take back only later refunds after the payout. Split the `_yayloyalty_counted_refunds` write out of `PendingPoints::mark_awarded()` into its own public method, which `mark_awarded()` keeps calling. In `ReferralPayout::pay()`, when the row is awarded and inside the same transaction, call it for the friend's order with that row's id and the `Context::EXTRA_COUNTED_REFUNDS` of `ContextFactory::from_order( $order )`; an order with no refund writes nothing. It must not touch the order's own earned points or campaign — `includes/Engine/Earning/PendingPoints.php`, `includes/Pro/Referrals/ReferralPayout.php`, `tests/php/integration/Pro/Referrals/ReferralReversalTest.php` [size: S] (needs T1)
- [x] T3 Change the Hold for hint to "0 pays as soon as the order completes. A full refund during the hold, or one that takes the order below the minimum, cancels the reward." — `apps/admin/src/pro/referral/settings/referral-settings.copy.ts` [size: S]
- [x] T4 Bring the docs in line: the refund rule and the counted refunds in the referral lifecycle line, a sentence in the 2026-11-18 payout decision, the coverage row — `docs/knowledge/architecture.md`, `docs/knowledge/decisions.md`, `docs/knowledge/testing.md` [size: S]

## Verify
Orders have a $50 minimum and a 1,000-point reward unless said otherwise.
- ✅ A $5 shipping refund, then a $100 item refund, on a $200 order: On hold with the same release date, then paid 1,000 points when the hold ends (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ A refund that takes the order below the minimum rejects with the "refunded during the hold" reason and writes no referral row; an order left at exactly the minimum stays (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ Two refunds that together take it below: rejected on the second one (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ Minimum 0: a partial refund keeps it; a full refund, and every product refunded with shipping kept, reject it (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ A cancel, the trash and the `refunded` status set by hand still reject, the trash on both kinds of order storage (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ An order refunded below the minimum before it completes is rejected as not qualifying (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ A $100 item sold for $90 with $45 refunded counts as $50 left; with a cart that shows tax, its tax counts too (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ $50 of products refunded during the hold of a $200 order, paid, then $10 refunded: 66 points taken back, and the order's own earned points are unchanged. A full refund after that takes the rest and marks the referral reversed (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ A payout that runs before a refund's check rejects the referral and pays nothing (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ Ten lines that round up to the minimum in the cart qualify; a refund of only the tax, or only the price, takes off just that (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ The minimum comparison: below, equal, and a rounding hair below (unit) — proof: `yayh test run unit` → 336 tests OK
- ✅ An order in another currency is compared at its saved rate (integration) — proof: `yayh test run integration` → 762 tests, no failure, 1 skipped
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run integration` → exit 0
- ✅ `vendor/bin/phpcs includes/Pro/Referrals includes/Engine/Earning` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ✅ Pro and Lite builds pass, and the new hint is in the Pro build only (manual) — proof: `./scripts/run.sh build pro` and `build lite` → exit 0; the hint text is in the Pro files and not in the Lite ones
- ✅ In wp-admin, Referral › Referral settings shows the new hint, and a held referral still shows On hold with its date after a small refund made on the order screen, on order tables (manual) — proof: Playwright screenshots on the wp-env site → hint shown; $5 off a $60 order: On hold, same date; $6 more: Rejected, "Order refunded during the hold". After the review fixes, 21 cases driven in a browser on order tables and on post storage → all as in the Picture
- ✅ The specs `referral-settings` and `referral-approvals` still pass (e2e) — proof: `yayh e2e run --grep "@flow-referral-settings|@flow-referral-approvals|@smoke"` → 10 passed

## Risks
- **Old order copy on trash.** WordPress's trash hook could hand over an order loaded before its status changed, and the referral would be kept. The trash test covers both storages; if one fails, read the order again there.
- **An amount that names no item** is spread over the whole order, shipping included, so a $10 amount-only refund on an order with shipping lowers the products by a little less than $10.
- **T2 touches the method every purchase award uses.** Its behaviour must not change: `RefundBeforeAwardTest` guards it.
- **A refund whose check fails** (a database error) is only logged, and the referral stays On hold until the payout checks it again.
- **Merchants see more referrals paid.** That is the fix; the hint says when a refund cancels.
- No new option, table or setting. Roll back by reverting the PR: counted refunds already stored keep working, since `Reversal` reads them today.
