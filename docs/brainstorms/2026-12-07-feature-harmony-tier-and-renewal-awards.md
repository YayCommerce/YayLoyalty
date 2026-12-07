---
id: BS-12
title: Feature harmony: tier and renewal awards
status: decided
from: R-25
decision: Snapshot the tier on the order at placement; renewal fallback on the limit refusal
picture: confirmed 2026-12-07
mockup:
created: 2026-12-07
---
# BS-12 Feature harmony: tier and renewal awards

<!-- yay:links -->
[R-25](../roadmap/v1.1.1.md#r-25-feature-harmony-tier-and-renewal-awards) · [R-25 brief](../briefs/R-25-feature-harmony-tier-and-renewal-awards.md)
<!-- /yay:links -->

## Problem
VIP tiers, renewal campaigns and the daily earning limit shipped separately in 1.1.0 (Pro). Used together, two cases give results a customer can't explain (brief R-25, decisions BL-39 and BL-22):

- **Tier per award.** A completed order writes its awards one after another: order points in `OrderListener::on_awardable()`, then renewal (when additive) and milestone steps on `yayloyalty_order_awarded` (`MilestoneAwards.php:44`). `TierLedgerListener` re-evaluates the tier after each committed row, and `TierMultiplier::forget()` drops the cached multiplier on `yayloyalty_tier_changed` (`TierMultiplier.php:28-34`). So an order whose own points promote the customer pays its later awards at the new tier.
- **Renewal skipped.** With "instead of order points" (`replace_purchase`), `RenewalTriggers::filter()` drops the purchase trigger when the renewal campaign evaluates as paying (`RenewalTriggers.php:34-38`).

Checked against the code:
- A renewal campaign skipped by its **conditions or dates** already keeps order points today: `evaluate()` returns no paying campaign, so purchase stays (`RenewalTriggers.php:34-38`). The brief's Problem says it earns nothing; only the order note is missing.
- The **daily limit** clamps at write time, under the lock (`DailyEarningLimit.php:41-61`), after the purchase trigger was already dropped. It refuses an award entirely only when 0 is left today, so the fallback order points are also clamped to 0. The fallback changes the note, not the number, while the limit works this way.
- **Gates** (`ProgramGate`) block purchase and renewal alike, so there's no gate-only fallback case.
- **Refunds** already take back each row's own points (`Reversal.php:54,83,126`; `ClawbackMath::owed()`), so the multiplier a row got is what comes back.

## Picture
Rests on: brief R-25 (ready). As the brief says: steps 1–6, every rule, done when 1–5.
Checked: 9 statements against the code, 2 differ (marked → product owner)
Adds: an order note naming the tier the order earns at: "Points for this order use the Gold tier (×1.5), the tier held when it was placed."
Adds: when no renewal campaign applies, a note: "No renewal campaign applied (its conditions or dates). This renewal earns order points instead."
Data: the tier and its multiplier at placement, as order meta (tierless stored as "no tier"); kept on uninstall like the other order meta; orders without it behave as today.
→ product owner: conditions/dates already fall back to order points today; only the note is new. Leaning: keep it, add the note.
→ product owner: the daily-limit fallback always pays 0, because the limit refuses a renewal only when nothing is left. Leaning: build the fallback as the brief says and add the note.
⚠️ The multiplier is the one at placement: a tier edited or deleted before completion still pays the old factor.
⚠️ Tiers turned off before completion pay ×1. A renewal the limit holds back only partly counts as paid (no fallback).
⚠️ Renewal and admin-created orders record their tier when created, not at checkout.

## Direction
**Snapshot the tier on the order at placement; renewal fallback on the limit refusal.** Size M. Pro only.

1. **Tier snapshot** (new Pro class beside `TierMultiplier`, e.g. `OrderTierSnapshot`). Written once, never rewritten after the order is placed, as `OrderRateSnapshot` does for the currency rate:
   - classic checkout `woocommerce_checkout_create_order` and Store API `woocommerce_store_api_checkout_update_order_meta` (both save afterwards); the block draft is refreshed at place time, not when the checkout page opened;
   - `woocommerce_new_order` before `OrderListener` (priority < 10) for every other path: WooCommerce Subscriptions renewals, admin and REST orders. It also covers staging's preview.
   - Stores tier id + factor, or "none". Skips guests and tiers off.
2. **`TierMultiplier::for_context()`** reads the snapshot when the Context has an order with one, cached per order id; otherwise the live tier as today (pre-1.1.1 orders, non-order awards). A snapshot of "none" answers neutral. Tiers off → neutral (unchanged check first). `forget()` stays for non-order awards.
3. **Order note**, once per order, on award: which tier it earned at.
4. **Renewal fallback.** Pro subscribes to `EarningService::LIMITED_ACTION` (after commit): a renewal on a `replace_purchase` campaign refused entirely by the limit awards `PURCHASE` for the order through `EarningService::award()` (same idempotency key as a normal purchase, so a re-fire can't pay twice), clamped by what's left, and notes why. `RenewalTriggers` adds the "no renewal campaign applied" note when it keeps purchase on a renewal order because none pays.
5. Hard rule 4: everything attaches in `YayLoyaltyPro::boot()` before `EarningService::build()`. Hard rule 1: Lite gets no new seam.

Why: only a record made at placement can satisfy done-when 2 (a tier change between placing and completing). The order meta is the precedent already used for the currency rate and costs no schema change. What would change my mind: WooCommerce Subscriptions creating renewals without firing `woocommerce_new_order`. The snapshot is then taken on the first stage/award read instead, with that caveat in the note.

## Test cases
Layer per case (`reference/testing.md`): unit for pure picks, integration for orders, hooks, ledger rows and notes (wp-env, `wcs-renewal-stub.php` for renewals, extending `RenewalEarningTest`, `MilestoneEarningTest`). Setup unless said: tiers on, Gold ×1.5 at 1 000, Platinum ×2 at 1 170; customer at 1 150 points (Gold, 20 under Platinum); purchase 1 pt per 1 currency unit; order worth 100 points.

**A. Tier snapshot taken at placement**
| # | Case | Expect | Layer |
|---|---|---|---|
| A1 | Classic checkout order by Gold customer | Snapshot = Gold, 1.50 | integration |
| A2 | Block (Store API) order; draft created while Silver, placed after promotion to Gold | Snapshot = Gold (place time, not draft time) | integration |
| A3 | Admin-created order for a Gold customer | Snapshot = Gold | integration |
| A4 | Renewal order created by Subscriptions (stub) | Snapshot = tier at renewal creation | integration |
| A5 | Tierless customer | Snapshot = "none" | integration |
| A6 | Guest order | No snapshot | integration |
| A7 | Tiers off at placement | No snapshot | integration |
| A8 | Order re-saved / status changed after placement while tier changed | Snapshot unchanged | integration |

**B. Awards read the snapshot**
| # | Case | Expect | Layer |
|---|---|---|---|
| B1 | Brief example: 100 order points + 200 milestone, order promotes to Platinum | Rows 150 and 300, both tier = Gold 1.50; customer Platinum after | integration |
| B2 | Additive renewal (200) + order points on a promoting renewal order | 150 + 300, both Gold | integration |
| B3 | Replace renewal (200) on a promoting renewal order | One row 300 (Gold); customer Platinum after | integration |
| B4 | Next order after B1 | Earns at Platinum ×2 | integration |
| B5 | Tier changes between placing and completing (staff change, refund of another order, review sweep), up or down | Order still pays at snapshot tier | integration |
| B6 | Placed tierless, promoted to Gold before completion | Every award ×1, no tier on rows | integration |
| B7 | Tier's multiplier edited (1.5→1.75) before completion | Pays 1.50 | integration |
| B8 | Snapshot tier deleted before completion | Pays snapshot factor; row keeps tier id | integration |
| B9 | Tiers turned off before completion | ×1 | integration |
| B10 | Order placed before 1.1.1 (no meta) completes after upgrade | Today's behaviour: live tier per award | integration |
| B11 | Non-order award (review, sign-up, social) | Live tier, unchanged | integration |
| B12 | Bulk status change of 2 orders in one request, first promotes | Each order pays its own snapshot | integration |
| B13 | Pending points staged at placement | Staged amount uses the snapshot factor | integration |
| B14 | Snapshot read for a Context with an order id but a malformed/empty meta | Falls back to live tier, logs | unit |

**C. Caps and the daily limit with the multiplier**
| # | Case | Expect | Layer |
|---|---|---|---|
| C1 | Per-order cap 120, order 100 at Gold | 150 → capped 120 (cap after multiplier) | integration |
| C2 | Daily limit 200, B1 order | 150 then milestone clamped to 50; note "held back 250" | integration |
| C3 | Daily limit already used up, B1 order | Both refused; notes; tier not changed by 0-point rows | integration |

**D. Refunds**
| # | Case | Expect | Layer |
|---|---|---|---|
| D1 | Full refund of B1 order | Takes back exactly 150 and 300 | integration |
| D2 | 50% partial refund of B1 order | Order row: 75 back; milestone per its existing rule | integration |
| D3 | Refund drops customer back to Gold, then a new order | New order uses tier at its own placement | integration |
| D4 | Cancel then restore B1 order | Rows restored at the same amounts | integration |

**E. Renewal fallback**
| # | Case | Expect | Layer |
|---|---|---|---|
| E1 | Replace campaign, conditions don't match | Order points paid; note "no renewal campaign applied" | integration |
| E2 | Replace campaign outside its dates | Same as E1 | integration |
| E3 | Replace campaign, daily limit has 0 left | Renewal refused; purchase fallback runs, 0 written; notes say why | integration |
| E4 | Replace campaign, limit has 50 left (campaign 200) | Renewal pays 50 (partial counts as paid); no fallback | integration |
| E5 | Replace campaign pays in full | Only campaign points; no order points | integration |
| E6 | Campaign paused or deleted | Order points as if no campaign; no "skipped" note | integration |
| E7 | Additive campaign skipped by the limit | Unchanged: purchase already paid, no fallback | integration |
| E8 | E3 order re-fired as completed the next day (limit reset) | No double pay: one renewal or one purchase row, never both | integration |
| E9 | Opted-out customer / program off on a renewal | No award, no fallback, existing skip note | integration |
| E10 | E1 at Gold on a promoting renewal order | Order points use the snapshot factor (Gold) | integration |
| E11 | Subscriptions not active | No renewal trigger, no fallback hook effect | integration |

**F. Editions and upgrade**
| # | Case | Expect | Layer |
|---|---|---|---|
| F1 | Lite build | No snapshot meta, no notes; `validate-build.php` passes | manual (release check) |
| F2 | Downgrade Pro → Lite with snapshot meta on orders | Orders earn as Lite (×1), no error | integration |
| F3 | Browser: Gold customer checks out (block), admin completes, order notes and My Points show 150/300 | e2e (only a browser shows the full flow) |

## Discarded
- B. Pin the multiplier per order at completion: fails done-when 2 (a tier change between placing and completing still counts).
- C. Re-evaluate the tier only after all of an order's awards: same failure, and changes tier timing for every award.
- D. Rebuild the tier at the order date from tier history: edited and deleted tiers leave no exact history; heavier.
- Lite seam for the fallback (reorder triggers in `OrderListener`): Pro already has `LIMITED_ACTION`; no Lite change needed.

## Risks and edge cases
- Subscriptions may not fire `woocommerce_new_order` on every renewal path (early renewal, manual renewal); A4 must run against the real plugin once (manual) besides the stub.
- Block checkout: the draft order exists before placement; snapshot must refresh at place, never at draft (A2).
- E8 re-fire: a skipped award writes no row, so idempotency alone doesn't stop a later renewal + earlier fallback; the fallback must mark the order.
- PHP 7.4: no enums or `match` in the new class.
- Order meta is HPOS-safe only through `$order->update_meta_data()`.

## Open questions
- Does every Subscriptions renewal path fire `woocommerce_new_order`? Default: snapshot on first read when missing.
