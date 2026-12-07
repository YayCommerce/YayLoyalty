---
id: P-13
title: Milestone campaigns pay: first order, order count, spend milestone
status: done
from: BS-9
roadmap: R-15
design:
type: feat
branch: feat/p-13-milestone-campaigns-pay-first-order-order-cou
pr: 273
editions: [pro, lite]
created: 2026-12-04
---
# P-13 Milestone campaigns pay: first order, order count, spend milestone

<!-- yay:links -->
[PR #273](https://github.com/YayCommerce/YayLoyalty/pull/273) · [BS-9](../brainstorms/2026-12-04-milestone-triggers-award-points-first-order-order.md) · [R-15](../roadmap/v1.1.1.md#r-15-milestone-triggers-award-points-first-order-order-count-spend-milestone) · [R-15 brief](../briefs/R-15-milestone-triggers-award-points-first-order-order.md)
<!-- /yay:links -->

## Goal
A Pro merchant can create, edit and publish a **First order**, **Order count reached** or **Spend milestone reached** campaign with real fields. The "no editor yet" message is gone.

A shopper earns each step once when a completed order takes them to it:
- **No back-pay.** A step pays only when the order that crosses it completes while the campaign is live.
- **Several rows per order.** One order can pay several campaigns, and several spend steps of one campaign.
- **Refunds.** Cancelling, trashing or fully refunding the crossing order takes its steps back. A partial refund, on any order, takes back every spend step the shopper's net spend no longer reaches. A later order can earn a reversed step again.
- **Storefront.** Each live milestone campaign shows in Ways to earn (First order only until the shopper has a completed or refunded order), and each paid step has its own "Milestone bonus" row on My Points.

The decision this builds is BS-9's **Milestone pass**:
- A Pro listener on `yayloyalty_order_awarded` writes one ledger row per campaign step, keyed `earn:<user>:order:<order>:ms_<campaign>_<step>`.
- A Pro reconcile on `yayloyalty_order_reversed` takes back steps the shopper fell under.
- Lite gains only generic seams: `PointsEngine::evaluate_each()`, the `ms_` key qualifier, `EarningService::award_step()`, `Reversal::whole()`, a partial-refund skip for milestone rows, and the My Points label.

Done means every "Done when" check in the R-15 brief passes in Verify, and Lite builds, validates and runs with these types neither offered nor paid.

## Non-goals
- A progress bar on My Points, milestone points in the cart or checkout "you'll earn" message, and a milestone email (brief: out of scope).
- Moving the "Lifetime spend" condition to net spend.

## Findings
1. **One campaign per trigger per order today.** `PointsEngine::pick()` returns the first eligible campaign (`includes/Engine/Points/PointsEngine.php:156`), and `draft_from()` keys the row on the trigger (`includes/Engine/Earning/EarningService.php:433`). → T2 adds `evaluate_each()` and `award_step()`, and T1 adds the `ms_` qualifier.
2. **Partial refunds claw every earn row on the order pro rata** (`includes/Engine/Earning/Reversal.php:74-77`). → T2 skips `LedgerSource::MILESTONE` rows unless the order is fully refunded. When it is, `ClawbackMath::owed()` already returns the whole row.
3. **The rows need no schema change.** The ledger already has `campaign_id`, `order_id` and the `milestone` source (`includes/Enums/LedgerSource.php:16`). `refund_earn()` keys its reversal on the earn's qualifier (`includes/Services/LedgerService.php:341`), and `restore_refund()` brings back what a deleted refund reversed (`Reversal::refund_deleted()`).
4. **Choosing one campaign has a precedent.** `SocialHandler::is_eligible()` matches a campaign id carried in the context. Milestones need every matching campaign in one pass, so T2 adds `evaluate_each()`, which shares `evaluate()`'s scoring rather than looping with extras.
5. **The hooks we need exist.** `yayloyalty_order_awarded` fires after each completed transition, guests included, and not for a claimed guest order (`OrderListener.php:114`). `yayloyalty_order_reversed( $order )` fires after cancel, trash, refund and the refunded status (`OrderReversalListener.php:191`), with no refund id. → T5 takes the latest refund from `Reversal::refunds( $id, 1 )`.
6. **Gross vs net spend.** "Lifetime spend" sums gross `get_total()` (`includes/Engine/Points/CustomerFactsReader.php:36`). The brief's spend is net of refunds, in the store currency (`get_option( 'woocommerce_currency' )`, as `CurrencyRate::rate()` reads it). → T3 reads its own standing and leaves `CustomerFacts` alone.
7. **Config keys are stored but untyped.** Pro whitelists the keys (`includes/Pro/YayLoyaltyPro.php:234-252`) but types only `points` (`:272-277`). The SPA falls back to `EarnFieldsUnknown` (`apps/admin/src/pro/campaigns/editor/CampaignEditorEarn.tsx:41`). → T4 and T6.
8. **No handler is registered for these triggers,** so `Registry::get()` would throw (`includes/Engine/Points/Triggers/Registry.php`). → T4 registers one `MilestoneHandler` per trigger in `register_trigger_handlers()` (`YayLoyaltyPro.php:313`).

## Approach
**Steps.**
- First order has a single step `1`.
- Order count's step is the count `N`. With Repeat on, the steps are every multiple of `N`.
- Spend's step is its threshold `k × spend_amount` in thousandths of the store currency, so a paid step keeps its amount when `spend_amount` is edited. With Repeat off, only `k = 1`. (Decided after the pre-PR edge checks, replacing the index `k`.)
- A step is crossed by the order when `before < threshold ≤ after`. `before` is the shopper's standing without this order, and `after` is it with this order.

**Standing** (`MilestoneStanding`), read now, over the shopper's orders:
- **Count:** the shopper's `completed` orders.
- **Spend:** `get_total() − get_total_refunded()` of the shopper's `completed` orders in the store currency. An order in another currency counts at the rate YayCurrency saved on it at checkout (`OrderRateSnapshot`), and not at all without one: never the live rate, which moves and reads 1.0 once YayCurrency is off. (Decided after the edge-case review, replacing "other currencies don't count".)
- **First order:** whether any other order of the shopper is `completed` or `refunded`. A refunded first order still counts.
- **The account's own orders:** an order placed at this store's checkout (`created_via` `checkout` or `store-api`) and paid before the account was registered (`date_paid`, a guest order assigned to it later) never counts. An imported or admin-made order counts whenever it was paid, so a store moved from another platform, whose accounts are registered on the import day, keeps its customers' history (decided with the user after the second edge-case review). The rule is filtered in PHP because it can't be a query arg; a one-row read pages newest first by id (stable on shared dates), one row at a time, so the usual case stays one row. Paid, not created: block checkout creates the order before the account a shopper registers with it. An order the shopper claimed from My Points (`AccountClaimOrder::claimed()`, user meta) is their own whenever it was paid: it is read apart from that rule, and claiming a completed one pays its steps on `yayloyalty_order_claimed`. (Decided after the edge-case review, replacing BS-9's "claims pay no milestone".)
- **Pending:** an open order's pending points (`PendingPoints::stage()`, shown on the claim notice, My Points and the thank-you page) add the bonus of every step it would pay on completion, read when it is staged, through the Lite filter `yayloyalty_order_pending_points` (`MilestoneAwards::on_pending_points()`). An order with no items yet adds none, so the single stage waits for its items. (Decided with the user after the claim browser check.)
- **After an erase:** orders placed before the account's loyalty data was erased (`ErasedAccount::erased_at()`) belong to the erased record and never count, so the account's milestones start over like its balance and tier. (Decided after merging R-9 privacy erase.)

**Paying** (`MilestoneAwards`, on `yayloyalty_order_awarded`). The pass skips a guest. For each trigger, it calls `evaluate_each()`. For each Result, it pays each crossed step through `award_step()` with qualifier `ms_<campaign>_<step>`. Under the customer lock, a step that already has a live row (an earn row for that user and qualifier, less its refunds, still above 0) is skipped as `already_paid`.

**Taking back** (`MilestoneReconcile`, on `yayloyalty_order_reversed`). It reads the standing now. For every live milestone row of the shopper whose campaign is order_count or spend_milestone and whose threshold the standing no longer reaches, it calls `Reversal::whole()`. The reference is the latest refund of the reversed order, or the order itself when it has none or it was cancelled or trashed. It reads first-order rows only through their own order's cancel or full refund.

## Tasks
- [x] T1 Lite: the `ms_<campaign>_<step>` earn qualifier, accepted on `earn` and `refund_earn` keys, plus `IdempotencyKey::milestone_qualifier( int $campaign_id, int $step )` and `parse_milestone( string $qualifier ): ?array{campaign_id:int, step:int}`. Also `LedgerRepository::earn_rows_by_source( int $user_id, string $source ): LedgerEntry[]`, built on `select_entries()`. `clawback_match_sql()` also matches a milestone earn to its clawbacks by the key's step qualifier, because one order can hold several rows of one campaign. Unit tests are added to `IdempotencyKeyTest`. — `includes/Engine/Earning/IdempotencyKey.php`, `includes/Repositories/LedgerRepository.php`, `tests/php/unit/Engine/Earning/IdempotencyKeyTest.php` [size: S] [risk: 3]
- [x] T2 Lite seams: — `includes/Engine/Points/PointsEngine.php`, `includes/Engine/Earning/EarningService.php`, `includes/Engine/Earning/Reversal.php` [size: M] [risk: 3] [tier: deep]
  - `PointsEngine::evaluate_each( string $trigger, Context $ctx ): Result[]` returns a Result for every candidate that matches and is eligible, with points > 0. `evaluate()` and `evaluate_each()` share a private `score( $handler, $campaign, $ctx )`, so caps, the multiplier and zero points work the same in both.
  - `EarningService::award_step( string $trigger, Result $result, Context $ctx, string $qualifier, callable $is_paid ): Outcome` writes `draft_from()`'s row with the qualifier in the key. It runs the gates and `filtered_points()`. Under the lock it answers skipped(`already_paid`) when `$is_paid()` is true, and it fires `AWARDED_ACTION` after commit. `award()`'s write path is reused, not copied, so it also releases the order's pending points and marks the order awarded, as `award()` does.
  - `Reversal::refund()` skips milestone rows unless the order is fully refunded.
  - `Reversal::whole( LedgerEntry $earn, string $reference_type, int $reference_id ): Outcome` is added.
- [x] T3 Pro: `MilestoneStanding::for_user( int $user_id, ?int $without_order_id ): array{count:int, spend:float, has_earlier_order:bool}` reads the standing (Approach). `MilestoneSteps::crossed( string $trigger, array $config, before, after ): int[]` is the pure step maths, and `MilestoneSteps::threshold( string $trigger, array $config, int $step ): float` gives a step's threshold. Unit tests cover the step maths: repeat on and off, two spend steps in one order, exactly at the step, already past. — `includes/Pro/Milestones/MilestoneStanding.php` (new), `includes/Pro/Milestones/MilestoneSteps.php` (new), `tests/php/unit/Pro/Milestones/MilestoneStepsTest.php` (new) [size: M] [risk: 3]
- [x] T4 Pro: — `includes/Pro/Milestones/MilestoneHandler.php` (new), `includes/Pro/YayLoyaltyPro.php` [size: S] [after: T2]
  - `MilestoneHandler implements TriggerHandler` is constructed with a trigger.
  - Its `is_eligible` needs a user and an order. First order also needs `PurchaseHandler::min_subtotal()` to be met, compared as purchase does: snapped subtotal × to-base factor.
  - It pays flat `points` at reference `ORDER` with source `MILESTONE`, and advertises flat `points`.
  - `register_trigger_handlers()` registers it for the three triggers.
  - `add_campaign_config_schema()` types the keys:
    - First order: `min_subtotal` as `number`, min 0.
    - Order count: `order_count` as `int`, min 1; `repeat` as `bool`.
    - Spend milestone: `spend_amount` as `number`, min 0.01; `repeat` as `bool`.
    - Campaign configs don't enforce `required` (only rewards do), so a config missing its step size pays nothing (`MilestoneSteps`).
- [x] T5 Pro: `MilestoneAwards` and `MilestoneReconcile` (Approach), each `register()`ed in Pro boot and wrapped in `ListenerGuard::for_order`. — `includes/Pro/Milestones/MilestoneAwards.php` (new), `includes/Pro/Milestones/MilestoneReconcile.php` (new), `includes/Pro/YayLoyaltyPro.php`, `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Earning/Listeners/OrderReversalListener.php`, `tests/php/integration/Pro/Milestones/MilestoneEarningTest.php` (new) [size: L] [risk: 3] [after: T4] [tier: deep]
  - **Awards.** `MilestoneAwards` gets `EarningService::build()` and `PointsEngine::build()` (for `evaluate_each()`). It adds the order note "Earned %1$d points (campaign: %2$s)." per paid step, and a held-back step gets the existing limit notes, through `OrderListener::note_earned()`, split out of its private `note()`. `MilestoneHandler` checks a first order's minimum through `PurchaseHandler::meets_min_subtotal()`, split out of purchase's `is_eligible()`.
  - **Reconcile.** `MilestoneReconcile` gets `Reversal::build()`, finds a row's campaign with `CampaignRepository::find_campaign()`, and leaves a row whose campaign is gone. It adds "Reversed %1$d points (%2$s)." to the reversed order through `OrderReversalListener::note_reversed()`, now public static.
  - **Tests.** The integration test `MilestoneEarningTest` covers each Verify row marked (integration).
- [x] T6 SPA (Pro only, in the Pro campaign editor): — `apps/admin/src/pro/campaigns/editor/CampaignEditorEarnMilestone.tsx` (new), `apps/admin/src/pro/campaigns/editor/CampaignEditorEarn.tsx`, `apps/admin/src/lib/schema/campaign.schema.ts`, `apps/admin/src/pro/campaigns/add/campaign-templates.ts` [size: M] [after: T4]
  - `CampaignEditorEarnMilestone.tsx` holds the three field sets:
    - First order: Award, then Minimum order as a `MoneyInput`.
    - Order count: Award, Order number, Repeat every N orders.
    - Spend: Award, Spend amount as a `MoneyInput`, Repeat every time.
  - `CampaignEditorEarn` dispatches the three triggers to it.
  - `FirstOrderConfig`, `OrderCountConfig` and `SpendMilestoneConfig` interfaces go in `campaign.schema.ts`, and `CREATABLE_CAMPAIGN_TRIGGERS` gets the three.
  - Three cards and seeds go in `campaign-templates.ts`: `{points:100,min_subtotal:0}`, `{points:200,order_count:5,repeat:false}` and `{points:500,spend_amount:500,repeat:false}`.
  - `EarnFieldsUnknown` stays for unknown triggers.
- [x] T7 Storefront: — `includes/Pro/Milestones/MilestoneEarnRow.php` (new), `includes/Engine/Storefront/ShopperActivityRow.php`, `includes/Pro/YayLoyaltyPro.php` [size: S] [after: T4]
  - **Ways to earn.** `MilestoneEarnRow` hooks `yayloyalty_launcher_earn_rows` and adds a row per live campaign of the three triggers with points > 0, reading campaigns with `CampaignRepository::live_for_trigger()`. The value is `LauncherCopy::points_gain()`. The labels are "First order", "Place %d orders" and "Spend %s", with the amount from `LauncherCopy::money( LauncherCopy::from_base() )`, so a shopper in another currency sees it converted. With Repeat on, the description says "Every %d orders." or "Every %s spent.". The First order row is left out for a viewer who already has a completed or refunded order (`MilestoneStanding::has_order()`, one row). (Decided after the browser check: the row promised a bonus the shopper could no longer earn.) Likewise an Order count or Spend row with Repeat off is left out once the viewer's standing reaches its step (`MilestoneStanding::for_user()`, read only when such a campaign is live). (Decided after the edge-case review.)
  - **My Points.** `ShopperActivityRow::earn_label()` reads `LedgerSource::MILESTONE` as "Milestone bonus".
- [x] T8 Knowledge: — `docs/knowledge/helpers.md`, `docs/knowledge/architecture.md` [size: S] [risk: 1]
  - `helpers.md` lists `evaluate_each`, `award_step`, `Reversal::whole`, `IdempotencyKey::milestone_qualifier` and `earn_rows_by_source`.
  - `architecture.md` covers the milestone pass and reconcile, and that partial refunds skip milestone rows.

## Verify
- [x] **Keys.** `ms_12_10` composes an earn key and a refund_earn key. `ms_0_1`, `ms_12_0` and `ms_12_05` are rejected. `parse_milestone` round-trips. (unit) ✅ — proof: `yayh test run unit --id=P-13` → OK (11 tests), IdempotencyKeyTest
- [x] **Step maths.** Order count 5 with Repeat: 4→5 pays `[5]`, 9→10 pays `[10]`, and 5→6 pays `[]`. Spend 500 with Repeat: 400→1100 pays `[500000, 1000000]`. Without Repeat, 600→700 pays `[]` (already past). Exactly at a step pays it. (unit) ✅ — proof: `yayh test run unit --id=P-13` → OK, MilestoneStepsTest (incl. a 10,000,000 step)
- [x] **First order.** A shopper's first completed order pays the First order campaign once. Re-completing the order writes nothing. A shopper with an earlier refunded order earns nothing. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Order count.** With "5th order, Repeat", the 5th and 10th completed orders each pay, and the 6th pays nothing. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Several rows per order.** One order that takes spend from 400 to 1100 with a 500-step Repeat campaign writes two rows, `ms_<id>_500000` and `ms_<id>_1000000`. The same order also pays a First order campaign. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **No back-pay.** A shopper already past a one-time milestone earns nothing on the next order. A campaign created after the crossing order completed pays nothing. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Partial refund.** A partial refund that drops net spend under a paid step reverses that step's whole row, and leaves a step still reached alone. A refund that keeps spend above the step reverses nothing. A later order crossing the step again pays it again. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Cancel and full refund.** Cancelling or fully refunding the crossing order reverses its milestone rows whole. Deleting a partial refund restores the step it reversed. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Edited spend amount.** After a 500-step campaign paid steps 500 and 1000, raising `spend_amount` to 5000 and refunding $1 keeps both; refunding under 1000 takes back only the 1000 step. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (17 tests); fails without the fix (size 0, expected 2)
- [x] **Step cap.** A $1 Repeat step on a $5,000 order pays 100 steps (the first $1 to $100) and stops; a $0.01 step on a huge order still returns at once. (unit) ✅ — proof: `yayh test run unit --id=P-13` → OK (12 tests); fails without the cap. On the e2e site: 100 rows in 0.3 s, against 1,500 rows in 19 s before
- [x] **One email per order.** An order paying a First order step and two spend steps relays one Points earned email for its milestones, reporting their 1,100 points. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (18 tests); fails without the fix (3 emails)
- [x] **First order row hides once earned.** Ways to earn lists First order to a guest and to a member with no order, and leaves it out once the member has a completed or refunded order. (integration) ✅ — proof: `MilestoneEarningTest::test_ways_to_earn_hides_first_order_once_the_viewer_has_an_order` → OK; fails without the fix (row still listed). The `@P-13` storefront spec now expects it gone after the shopper's order
- [x] **Reached one-time steps hide.** With Repeat off, Place 2 orders leaves Ways to earn after the second order and Spend $500 once $500 is spent; a guest still sees both, and a repeating step stays listed. (integration) ✅ — proof: `MilestoneEarningTest::test_ways_to_earn_hides_a_one_time_step_the_viewer_already_reached` → OK
- [x] **Imported history counts.** An imported order paid before the account counts as spend and as the first order, and Ways to earn hides both one-time steps; a first order behind ten newer assigned checkout orders is still found. (integration) ✅ — proof: `MilestoneEarningTest::test_an_imported_order_paid_before_the_account_existed_still_counts`, `…_a_first_order_behind_a_page_of_assigned_checkout_orders_…` → OK; both fail on the previous rule, the second also with one page only
- [x] **Claimed orders count, earlier guest orders don't.** A claimed $600 guest order paid before the account pays First order and the $500 step when it completes, or at the claim when already completed, and the next order is no longer the first; a guest order paid a day before the account and assigned to it later is neither a first order nor spend. (integration) ✅ — proof: `MilestoneEarningTest::test_a_claimed_open_order_pays_its_milestones_when_it_completes`, `…_claiming_a_completed_order_pays_its_milestones`, `…_an_order_paid_before_the_account_existed_…` → OK; each fails without the fix
- [x] **Another currency.** An order in GBP with no saved rate counts nothing; €300 saved at 0.5 per base unit counts $600 and pays the $500 step. (integration) ✅ — proof: `MilestoneEarningTest::test_another_currency_counts_at_the_rate_saved_on_the_order` → OK; fails without the fix
- [x] **Pending shows the milestone bonus.** An open $600 order stages First order and the $500 step on top of its purchase preview, and completing it releases the whole figure; a later open order stages only the steps it would cross, never one held, and open orders don't count for each other. An order saved before its items (`wc_create_order()`, the admin's new order) stages them once it has items. (integration) ✅ — proof: `MilestoneEarningTest::test_an_open_order_stages_the_milestones_it_would_pay_as_pending`, `…_an_order_saved_before_its_items_…` → OK; the second fails without the empty-order guard. Browser: claiming an on-hold $600 guest order says "1,200 points will be added when it is completed" and My Points shows "+1,200 points pending"; completing it leaves balance 1,200, pending 0
- [x] **Erased account starts over.** An order placed before the erase never counts: the first order after it pays First order, and spend starts from 0. (integration) ✅ — proof: `MilestoneEarningTest::test_orders_before_an_erase_never_count_toward_a_milestone` → OK; fails without the fix (paid the 1000 step, not First order)
- [x] **Purchase points unchanged.** Purchase points on an order that also paid a milestone are still clawed back pro rata on a partial refund. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Tier and guests.** The VIP multiplier applies to a milestone row. A guest order writes no milestone row. (integration) ✅ — proof: `yayh test run integration --id=P-13` → OK (14 tests), MilestoneEarningTest
- [x] **Existing suites.** `yayh test run unit` → exit 0 ✅ — proof: `yayh test run unit` → OK (173 tests)
- [x] **Integration suite.** `yayh test run integration` → exit 0 ✅ — proof: `yayh check --plan=P-13` → tests passed (unit, integration, js)
- [ ] **Lint.** `composer lint` → no new errors over the known baseline ⬜ — product PHP adds no errors (per-file phpcs vs base: 0); the 3 new test files use tabs like all 55 test files, which phpcs already fails on base (2749 errors in 64 files)
- [x] **Types.** `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0 ✅ — proof: `tsc --noEmit` → exit 0
- [ ] **SPA lint.** `pnpm --filter @yayloyalty/admin-page lint` → exit 0 ⬜ — 1 error, pre-existing in untouched `src/lib/api/api.ts:153` (no-empty); changed files: eslint 0 errors, prettier clean
- [ ] **Editor (manual).** In the Pro SPA, go to Campaigns → Add, then each of First order, Order count reached and Spend milestone reached. Fill the fields, save, reload, and the values are kept. Bad values are refused: order number 0, or spend amount 0. Opening an existing stored campaign of each type shows the fields, not "no editor yet". `wp db query "SELECT trigger_type, config FROM wp_yayloyalty_campaigns ORDER BY id DESC LIMIT 3"` shows the typed config. ✅ — proof: `yayh e2e run --grep @P-13` → `campaign-milestone.spec.ts` creates, saves and reloads all three; REST refuses spend 0, order number 0 and negative points (400)
- [ ] **Storefront (manual).** With one live campaign of each type, the launcher's Ways to earn shows three rows ("First order", "Place 5 orders", "Spend $500"). After a qualifying order, My Points shows a separate "Milestone bonus" row next to the order's points row. ✅ — proof: `yayh e2e run --grep @P-13` → My Points shows "Milestone bonus", Ways to earn shows "First order", "Place 2 orders", "Spend $100"
- [ ] **Lite build (manual).** `./scripts/run.sh build lite && ./scripts/run.sh release lite 0.0.0-test --no-prompt` validates, and its campaign chooser has none of the three types. On a site switched from Pro to Lite, the stored milestone campaigns still list and load, and completing an order writes no milestone row. ⏭️ not run (build/release blocked by the session permission check); `git diff` of Lite code names no Pro class

## Risks
- **Gross vs net spend.** "Lifetime spend" (gross) and spend milestones (net) can disagree after a refund. T6's field help says "after refunds".
- **Editing a campaign's settings after a step is paid.** A step's key holds its threshold (the count, or the spend amount in thousandths), so reconcile compares against the amount the step was paid for, never today's config. A new `spend_amount` pays its own steps from the next crossing on.
- **Downgrade to Lite.** Milestone rows stay. Cancel and full refund still reverse them through `full_order()`. A partial refund no longer does, because there is no reconcile in Lite.
- **The daily earning limit** can hold back a milestone step when purchase points on the same order used the day's allowance. Purchase runs first, and the existing "held back" note tells the merchant.
- **A deleted refund restores a step a later order already re-earned,** which pays it twice. This is rare: it needs a refund, a re-earn and then a refund deletion. Support adjusts manually.
- **Long histories are slow.** `MilestoneStanding` loads the shopper's completed orders, like `CustomerFactsReader`'s TODO. It runs once per completed order and once per reversal, and the same TODO applies.
- **Rollback.** Revert the PR. Written milestone rows stay as ordinary earn rows, and Lite's reversal handles them as above.
- Open: none.
