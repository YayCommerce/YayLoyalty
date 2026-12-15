---
id: P-16
title: Feature harmony: tier and renewal awards
status: done
from: BS-12
roadmap: R-25
design:
picture: confirmed 2026-12-07
mockup:
type: feat
branch: feat/p-16-feature-harmony-tier-and-renewal-awards
pr: 279
editions: [pro, lite]
created: 2026-12-07
---
# P-16 Feature harmony: tier and renewal awards

<!-- yay:links -->
[PR #279](https://github.com/YayCommerce/YayLoyalty/pull/279) · [BS-12](../brainstorms/2026-12-07-feature-harmony-tier-and-renewal-awards.md) · [R-25](../roadmap/v1.1.1.md#r-25-feature-harmony-tier-and-renewal-awards) · [R-25 brief](../briefs/R-25-feature-harmony-tier-and-renewal-awards.md)
<!-- /yay:links -->

## Goal
When tiers, renewal campaigns and the daily limit are on together, an order pays a predictable amount (Pro). Built as BS-12 decided: the tier and multiplier the customer held when the order was placed are saved on the order, and every award from that order uses them. A renewal on an "instead of order points" campaign that the daily limit refuses falls back to the normal order points, and the order notes say why.

Done means the brief's done-when:
- With the example (Gold ×1.5, 20 under Platinum ×2, 100 order points + 200 milestone), the order pays 150 and 300, and the customer is Platinum afterwards.
- A tier change between placing and completing an order doesn't change that order's multiplier.
- A full refund of that order takes back exactly 150 and 300.
- A renewal on a replacing campaign skipped by the daily limit or a condition earns the normal order points, within what's left of the limit, and an order note says why.
- A renewal the campaign pays earns only the campaign's points.

Orders placed before 1.1.1 (no saved tier) and awards not tied to an order keep today's behaviour. Lite doesn't change.

## Picture
from BS-12

Rests on: brief R-25 (ready). As the brief says: steps 1–6, every rule, done when 1–5.
Checked: 9 statements against the code, 2 differ (marked → product owner)
Adds: an order note naming the tier the order earns at: "Points for this order use the Gold tier (×1.5), the tier held when it was placed."
Adds: when no renewal campaign applies, a note: "No renewal campaign applied (its conditions or dates). This renewal earns order points instead."
Data: the tier and its multiplier at placement, as order meta (tierless stored as "no tier"); kept on uninstall like the other order meta; orders without it behave as today.
→ product owner: conditions/dates already fall back to order points today; only the note is new. Decided 2026-12-08: keep it, add the note. (BL-49)
→ product owner: the daily-limit fallback always pays 0, because the limit refuses a renewal only when nothing is left. Decided 2026-12-08: no fallback; the limit's own note says why nothing was earned. (BL-50)
⚠️ The multiplier is the one at placement: a tier edited or deleted before completion still pays the old factor.
⚠️ Tiers turned off before completion pay ×1. A renewal the limit holds back only partly counts as paid (no fallback).
⚠️ Renewal and admin-created orders record their tier when created, not at checkout. An unpaid order (pending or failed) checked out again takes the tier held then (decided 2026-12-08); an automatic payment or retry keeps the saved tier.

## Tasks
- [x] T1 Order tier snapshot. New `OrderTierSnapshot` in Pro. It saves order meta `_yayloyalty_order_tier` = `{tier_id: int|null, multiplier: "1.50"}`, and a tierless customer gets `{tier_id: null, multiplier: "1.00"}`. Skipped for guests and when `TierEvaluator::is_enabled()` is false. The tier comes from `CustomerRepository::find_by_user_id()` + `TierRepository::find_live()`, through `TierMultiplier::read()`, made public so the read isn't written twice. The meta-only save on `woocommerce_new_order` reuses `PendingPoints::save_meta()`, made public static. Hooks: `woocommerce_checkout_create_order` (classic; WooCommerce saves after) and `woocommerce_store_api_checkout_update_order_meta` (block; saved after), and `woocommerce_new_order` at priority 1, before WooCommerce's order attribution (2) and `OrderListener` (10), for every other path (Subscriptions renewals, admin, REST),  The snapshot also holds the `user_id` it was taken for; `read( $order, $user_id )` ignores it for another customer (a reassigned order earns at the live tier). It is kept out of the meta Subscriptions copies to subscriptions and renewals (`wc_subscriptions_{subscription,renewal_order,resubscribe_order}_data`), so each renewal takes its own. Write rule: write when the order has no snapshot, or while its status is `checkout-draft`, so the block draft is refreshed at place time and never after. `read( \WC_Order ): ?Multiplier` returns the saved factor and tier, or null for no or malformed meta (logged). Wire it in `YayLoyaltyPro::boot()` next to `TierMultiplier`. — `includes/Pro/Services/OrderTierSnapshot.php` (new), `includes/Pro/Services/TierMultiplier.php`, `includes/Pro/YayLoyaltyPro.php` [size: M] [risk: 3]
- [x] T2 Awards read the snapshot. `TierMultiplier::for_context()` keeps the tiers-off check first. Then, when `$ctx->get_order_id()` names an order with a snapshot, it answers the snapshot's Multiplier, `Multiplier::none()` for a tierless one, cached per order id for the request. Otherwise it reads the live tier, as today. Update the class docblock to the new rule. — `includes/Pro/Services/TierMultiplier.php` [size: S] [after: T1] [risk: 3]
- [x] T3 Tier order note. On `EarningService::AWARDED_ACTION`, for an awarded row with an `order_id` and a `tier_id`, add once per order per request: "Points for this order use the %1$s tier (×%2$s), the tier held when it was placed." Tier name from `TierRepository::names_by_id()` (deleted tiers included, as `LedgerItemTierNames::attach()` uses it); factor trimmed as `LauncherCopy::tier_multiplier()` trims it ("1.5", "2"). Only when the row's tier is the order's snapshot, so an order placed before 1.1.1 gets no note. A re-fired award writes no row, so it adds no note. — `includes/Pro/Services/OrderTierSnapshot.php` (new in T1) [size: S] [after: T2] [risk: 1]
- [x] T4 (removed after review by BL-50: no fallback, `RenewalFallback` deleted) Renewal fallback on the daily limit. New `RenewalFallback` on `EarningService::LIMITED_ACTION`. When the trigger is `RENEWAL`, the outcome is `SKIPPED` with `REASON_LIMIT_REACHED`, the order is a renewal, and the evaluation's campaign has `replace_purchase`, it runs `EarningService::build()->award( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) )` (the purchase's own idempotency key), then notes "The renewal campaign %s was skipped: the daily earning limit is reached. This renewal earns order points instead." with `OrderListener::note_earned()` when it paid, or "… Order points were held back by the limit too." when the limit refused it as well. A partial cut (awarded) doesn't fall back. Wired in `YayLoyaltyPro::boot()`. — `includes/Pro/Renewals/RenewalFallback.php` (new), `includes/Pro/YayLoyaltyPro.php` [size: M] [risk: 3]
- [x] T5 Renewal triggers: note and no double pay. In `RenewalTriggers::filter()`:
  - When a replacing campaign pays but the order already has an `ORDER`-source earn row (`LedgerRepository::earn_rows_for_order()`, from an earlier fallback), keep `PURCHASE` and drop `RENEWAL`, so one order never holds both.
  - When no campaign pays, at least one non-archived renewal campaign with `Status::ACTIVE` and `replace_purchase` exists (`CampaignRepository::all_non_archived()`), the order has no earn rows yet, and no gate refuses the purchase (`EarningService::gate_reason()`), add once per order the note "No renewal campaign applied (its conditions or dates). This renewal earns order points instead." Paused and draft campaigns add no note.
  — `includes/Pro/Renewals/RenewalTriggers.php` [size: S] [after: T4] [risk: 3]
- [x] T6 Tests for groups A–F of BS-12's test cases, tagged `@group P-16`:
  - New `tests/php/integration/Pro/Tiers/OrderTierAwardsTest.php` covers A1–A8, B1–B13, C1–C3 and D1–D4. Tiers are seeded through `TierRepository` with `tiers_enabled` on.
  - E1–E11 extend `tests/php/integration/Pro/Renewals/RenewalEarningTest.php`, using `wcs-renewal-stub.php`. The stub can't be unloaded, so E11 is an order without renewal meta under a used-up limit.
  - B14 is a unit test of `OrderTierSnapshot::read()` on malformed meta.
  - F2 is an integration test: an order with the meta, completed with Pro unhooked, earns ×1 with no error.
  — `tests/php/integration/Pro/Tiers/OrderTierAwardsTest.php` (new), `tests/php/integration/Pro/Renewals/RenewalEarningTest.php`, `tests/php/unit/Pro/Services/OrderTierSnapshotTest.php` (new) [size: L] [after: T5]
- [x] T7 Browser spec F3. A Gold customer places a block-checkout order, the admin completes it, and the order notes show the tier note with 150 and 300. Tagged P-16. — `tests/e2e/specs/order-tier-awards.spec.ts` (new) [size: M] [after: T6]
- [x] T8 Knowledge. In `architecture.md`, add `_yayloyalty_order_tier` to the order-meta list and the tier-at-placement rule to the earning section. In `integrations.md`, note the Subscriptions renewal path for the snapshot and the fallback. — `docs/knowledge/architecture.md`, `docs/knowledge/integrations.md` [size: S] [risk: 1]

## Verify
- ✅ B1: the brief's example order pays 150 and 300, both rows tier Gold 1.50, and the customer is Platinum afterwards (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), test_the_brief_example_pays_150_and_300_and_promotes_after
- ✅ B5–B9: a tier change, multiplier edit or tier delete between placing and completing keeps the snapshot factor; tiers off pays ×1; placed tierless pays ×1 (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), the tier-change, edited, deleted, tiers-off and tierless tests (fail with the snapshot read disabled)
- ✅ A1–A8: the snapshot is written at classic, block (place, not draft), admin and renewal creation, never for guests or with tiers off, and never rewritten after placement (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), the classic, block draft, admin/renewal, guest/tiers-off, never-rewritten and Subscriptions-copy tests
- ✅ B10, B11: orders without the meta and non-order awards use the live tier, as today (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), test_an_order_without_a_snapshot_reads_the_live_tier_per_award, test_an_award_without_an_order_reads_the_live_tier
- ✅ B12, B13: two orders in one request each pay their own snapshot; staged pending uses it (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), test_two_orders_in_one_request_…, test_pending_points_stage_at_the_placed_tier
- ✅ B14: malformed meta falls back to the live tier and logs (unit) — proof: yayh test run unit --id=P-16 → OrderTierSnapshotTest 8 tests OK
- ✅ C1–C3: the per-order cap applies after the multiplier, and the daily limit clamps each award in order (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), per-order cap, daily-limit clamp and used-up limit tests
- ✅ D1–D4: a full refund takes back 150 and 300; a partial and a cancel take back each row's own points, and a restore pays nothing again (OrderListener never re-awards reversed rows) (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), the refund, half-refund and cancel tests
- ✅ E1–E3: a replacing renewal skipped by conditions or dates earns order points with the note; one the limit refuses earns nothing, with the limit's note (BL-50) (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), RenewalEarningTest conditions, dates and limit tests (fail with T4/T5 reverted)
- ✅ E4–E7, E9–E11: partial cut, paid campaign, paused campaign, additive campaign, opted-out customer, tier on a fallback and no Subscriptions all behave as BS-12 lists (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), RenewalEarningTest partial-cut, paying, paused, additive, opted-out, placed-tier and non-renewal tests
- ✅ E8: a renewal refused one day and re-completed the next never holds both a renewal and an order row (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), test_a_refused_renewal_re_completed_…, test_a_renewal_that_earned_order_points_never_also_earns_the_renewal
- ✅ F2: an order with the snapshot meta completes on Lite at ×1 with no error (integration) — proof: yayh test run integration --id=P-16 → OK (39 tests), test_without_the_tier_multiplier_a_snapshot_order_pays_x1
- ✅ F3: block checkout → completed order shows the tier note and 150/300 in the order notes (e2e) — proof: yayh e2e run --grep "@P-16|@smoke" → 6 passed
- ✅ Subscriptions renewal paths with the real WooCommerce Subscriptions 9.4.1: an early renewal from My Account keeps its placed tier and falls back once (e2e, skipped without Subscriptions); a failed renewal paid on retry keeps the tier of its creation and pays once (manual) — proof: yayh e2e run --grep "@P-16|@smoke|@flow-renewal-campaign" → 12 passed, 1 skipped (Subscriptions on), 11 passed, 2 skipped (off); `wp eval-file` retry script → 6/6 PASS
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run integration` → exit 0
- ✅ `composer lint` → no new errors over the known baseline — proof: the 6 changed product PHP files: vendor/bin/phpcs → exit 0; the repo-wide run fails on the known baseline (known-issues) in files this branch doesn't touch
- ✅ `./scripts/run.sh release lite 1.1.1 --no-prompt` → exit 0, `validate-build.php` passes, and the Lite zip has no `OrderTierSnapshot` or `RenewalFallback` — proof: exit 0 with the validator; unzip -l release/yayloyalty-lite-1.1.1.zip | grep OrderTierSnapshot|RenewalFallback|/Pro/ → 0

## Risks
- Money and ledger: a wrong snapshot pays the wrong points on every Pro order. To roll back, unhook `OrderTierSnapshot` and every order falls back to the live tier. The meta stays harmless.
- Subscriptions renewal paths (early renewal, manual renewal, the retry system) must all fire `woocommerce_new_order`. The stub can't prove that: check it once by hand on a site with WooCommerce Subscriptions. A renewal without a snapshot earns at the live tier (today's behaviour).
- Block checkout creates the draft before placement. The write rule (no snapshot, or status `checkout-draft`) depends on the draft still being `checkout-draft` when `woocommerce_store_api_checkout_update_order_meta` fires on place (A2 proves it).
- `woocommerce_new_order` saving meta must not trigger a second `woocommerce_new_order` or `woocommerce_update_order` storm. Use `save_meta_data()` with the HPOS should-save filter off, as `PendingPoints::save_meta()` does.
- Hard rule 4: both new classes attach in `YayLoyaltyPro::boot()`, before `EarningService::build()`.
- PHP 7.4: no enums, `match` or typed union properties in the new classes.
- Settled: BL-49 decided (keep the behaviour, add the note, T5).
- Settled: BL-50 decided (no limit fallback; T4 removed).
- Decided 2026-12-08: an order placed as a guest and assigned later earns at the live tier; a pending or failed order checked out again takes the tier held then.
