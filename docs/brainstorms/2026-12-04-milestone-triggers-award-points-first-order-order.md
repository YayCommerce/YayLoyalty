---
id: BS-9
title: Milestone triggers award points: first order, order count, spend milestone
status: decided
from: R-15
decision: Milestone pass
created: 2026-12-04
---
# BS-9 Milestone triggers award points: first order, order count, spend milestone

<!-- yay:links -->
[R-15](../roadmap/sprint-2.md#r-15-milestone-triggers-award-points-first-order-order-count-spend-milestone) · [R-15 brief](../briefs/R-15-milestone-triggers-award-points-first-order-order.md)
<!-- /yay:links -->

## Problem
Pro lists "First order", "Order count reached" and "Spend milestone reached" as campaign types (`includes/Pro/YayLoyaltyPro.php:91`, config keys at `:234`), but nothing pays them (BL-6). The editor shows "no editor yet" (`apps/admin/src/pro/campaigns/editor/CampaignEditorEarn.tsx:41`). So a merchant can publish a campaign that never pays. The R-15 brief sets the rules: no back-pay, each step paid once per shopper per campaign, one order can pay several campaigns and several spend steps, and a refund that takes the shopper back under a step takes that step back.

What the code does today, and why the obvious fit fails:
- **One campaign per trigger per order.** `PointsEngine::pick()` returns the first matching campaign, highest priority first (`includes/Engine/Points/PointsEngine.php:156`). The earn key is `earn:<user>:order:<id>:<trigger>` (`includes/Engine/Earning/EarningService.php:433`). An order can therefore write one row per trigger. The brief needs one row per campaign step: two order-count campaigns, or two spend steps crossed by one order.
- **Partial refunds claw back in proportion.** `Reversal::refund()` takes every earn row on the order (`includes/Engine/Earning/Reversal.php:74`) and claws back `ClawbackMath::owed()` (`:77`). A milestone bonus must come back whole, and only once total spend drops under the step. A refund of a different, earlier order can also cause that drop.
- **Lifetime spend counts the gross total.** `CustomerFactsReader` sums `get_total()` over completed orders (`includes/Engine/Points/CustomerFactsReader.php:36`) and ignores refunds. The brief's spend after a partial refund is net.
- **Ledger columns we can use.** The ledger already has `campaign_id` and `order_id` columns, and `LedgerSource::MILESTONE` exists, so the rows need no schema change.
- **Hooks we can use.** Two internal hooks exist: `yayloyalty_order_awarded` (`includes/Engine/Earning/Listeners/OrderListener.php:114`) and `yayloyalty_order_reversed` (`OrderReversalListener.php:191`). Renewals already fits on `yayloyalty_order_award_triggers` (`OrderListener.php:169`). Renewals can use the single-row model because it pays once per order.

Assumptions (no question asked; the brief settles the rules):
- **Spend.** Spend is the order total minus its refunds, counted only in the store currency, over the shopper's completed orders.
- **Order count.** It counts completed orders. A cancelled or fully refunded order stops counting, so the step it crossed comes back.
- **Steps.** First order is a single step 1. Order count's steps are `N`, then `2N`, `3N`… when Repeat is on. Spend's steps are `k × spend_amount`.
- **First order's `min_subtotal`.** It stays as a gate on the qualifying order, and the key is already whitelisted.

## Direction
**A Pro milestone pass after the order award, paying one row per campaign step, with a reconcile on reversal.** Size **L**.

How it works:
1. **The award pass.** A Pro `MilestoneAwards` hooks `yayloyalty_order_awarded`, which fires after the order's purchase award. For each live first_order / order_count / spend_milestone campaign whose conditions match, it reads the shopper's standing before this order and after it. The step list is the steps with `before < step ≤ after`. That is the no-back-pay rule: only the order that crosses a step pays it.
2. **The engine seam.** Lite gains one generic engine method, `PointsEngine::evaluate_each( trigger, ctx )`. It returns a Result for every eligible matching campaign rather than the first. Conditions, caps and the VIP multiplier then apply as they do for every campaign. Lite does not name Pro.
3. **The ledger row.** `EarningService` writes one row per step through a variant of `award()`. That variant takes a qualifier `ms_<campaign>_<step>` instead of the trigger: the key is `earn:7:order:1234:ms_12_10`. `IdempotencyKey` accepts that qualifier for earn and refund_earn rows, like `reward_<id>` for redeem. The row carries `campaign_id`, `order_id` and source `milestone`.
4. **Once per shopper.** Under the customer lock, a step that already has a live row for this user and campaign (earned minus refunded > 0) is skipped. A step whose row was reversed can be earned by a later order, because that order has its own key. Re-completing the same order collides on its key and stays a duplicate.
5. **Reversal.**
   - `Reversal::refund()` skips rows with source `milestone`, so no proportional clawback reaches them.
   - Pro hooks `yayloyalty_order_reversed` and recomputes standing. It reverses every live milestone row whose step the shopper no longer reaches, on whichever order crossed it, with the refund or order as reference.
   - Cancel and trash keep going through `full_order()`, which already reverses the crossing order's rows whole.
   - Deleting a refund restores its rows through `refund_rows_for_refund()` unchanged.
6. **Admin and storefront.**
   - The SPA gets three field sets in `CampaignEditorEarn` (points, min_subtotal; points, order_count, repeat; points, spend_amount, repeat), and the TypeScript schema types them.
   - Pro's `add_campaign_config_schema` types the new keys.
   - A `MilestoneEarnRow` adds a Ways to earn row per active campaign, the way `BirthdayEarnRow` does.
   - The My Points row shows the campaign name for source `milestone`.

Why this one: it is the only direction that meets every rule in the brief without adding a table or bending the engine's one-winner-per-trigger rule for purchase. It reuses the ledger, the key guard, gates, conditions and the multiplier. Pro attaches through filters and actions; Lite gains one generic engine method, one key qualifier and one skip in `Reversal`.

What would change my mind:
- **If "one campaign per type pays per order" were acceptable.** Then the Discarded "three TriggerHandlers" fit is S–M and much simpler.
- **If reading standing gets slow on long histories.** `CustomerFactsReader` loads every order, with a TODO already noted. A small progress table could then earn its place.

## Discarded
- **Three TriggerHandlers on `yayloyalty_order_award_triggers`, like renewals.** One row per order per trigger means one campaign and one step per order. It breaks "several campaigns" and "both spend steps", and it can't take back a single step.
- **Change `PointsEngine::evaluate()` to stack every matching campaign for every trigger.** It changes how purchase, signup and review pay today, a customer-visible change to Lite outside R-15.
- **Reference the campaign (`earn:7:campaign:12:step_10`), like social.** It is once per shopper for good: after a reversal the same key blocks a later order from earning the step again, which the brief requires.
- **A Pro `milestone_progress` table of paid steps.** That is a second source of truth beside the ledger, a migration, and drift on refunds. The ledger already holds campaign, order and points.

## Risks and edge cases
- **Net vs gross spend.** The "Lifetime spend" condition counts gross totals and the milestone counts net. A shopper can match one and not the other after a refund. Say so in the field help, or move both to net in a later item.
- **A refund on an earlier order.** It can pull total spend under a step a later order crossed. The reconcile reverses that later order's row, and the note lands on the refunded order.
- **Downgrade to Lite.** Milestone rows stay in the ledger. A cancel still reverses them through `full_order()`, but a partial refund no longer does, because Lite skips them and has no reconcile. Campaigns stay stored (`all_known()`).
- **The earning limit (Pro).** Milestone rows go through `AWARD_POINTS_FILTER`, so a limit reached by the purchase points of the same order can hold a milestone back. Purchase runs first, then milestones.
- **First order on an old store.** "First completed order ever" counts orders from before the plugin. A shopper with older orders never qualifies, and that is intended.
- **Re-completing an order whose step was reversed.** The order's key blocks it, and it is noted the way purchase is. Re-paying needs a later order or a manual adjustment.
- **Guests earn nothing.** A guest order claimed later (BS-8) does not fire `yayloyalty_order_awarded`, so it pays no milestone. That matches "Guests earn nothing".
- **Key length.** `earn:<20>:order:<20>:ms_<20>_<10>` fits `IdempotencyKey::MAX_LENGTH` (96).

## Open questions
None. Decided: a guest order claimed later (BS-8) pays no milestone, as for every Pro order trigger today.
