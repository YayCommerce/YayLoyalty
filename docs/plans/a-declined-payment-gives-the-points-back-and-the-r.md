---
id: P-26
title: A declined payment gives the points back and the retry spends them again
status: done
from: BS-17
roadmap: R-37
design:
picture: confirmed 2026-12-22
mockup:
type: fix
branch: fix/p-26-a-declined-payment-gives-the-points-back-and
pr: 329
editions: [pro, lite]
created: 2026-12-22
---
# P-26 A declined payment gives the points back and the retry spends them again

<!-- yay:links -->
[PR #329](https://github.com/YayCommerce/YayLoyalty/pull/329) · [BS-17](../brainstorms/2026-12-22-a-declined-payment-gives-the-points-back-and-the-r.md) · [R-37](../roadmap/v1.1.2.md#r-37-a-declined-payment-keeps-the-spent-points-and-the-retry-costs-full-price) · [R-37 brief](../briefs/R-37-a-declined-payment-keeps-the-spent-points-and-the.md)
<!-- /yay:links -->

## Goal
A declined card never costs a shopper their points or their discount, in Lite and Pro, on classic and block checkout. Done means every "Done when" line of the [R-37 brief](../briefs/R-37-a-declined-payment-keeps-the-spent-points-and-the.md) holds:
- When a payment fails, the points are back at once. The retry gets the discount only by spending them again, and the points end up spent once.
- Paying a Failed order from My Account › Orders › Pay takes the points again. With too few, Pay stops with a clear message and the discount is off the order.
- The Pro "Reward claimed" email goes out only once the order is Processing or Completed.

**Build it after P-27**, which takes a refused reward off the saved order.

## Decisions
- **Points go back on Failed and are spent again on each attempt** (BS-17, the user, 2026-12-22).
- **P-27 (R-38) ships first** (the user, 2026-12-22). Stopping Pay removes the discount from an order the shopper can pay a minute later; without P-27 a second click on Pay would give the free product away.
- **The same redemption row is reused on a retry**, not a new row per attempt as BS-17 suggested (developer). It returns to `applied` with the new quote, so reward statistics, refunds, the customer drawer and the order screen keep reading one row per reward. The ledger still shows every debit and return.
- **Ledger keys get a number from the second use on** (`flexible_discount_2`, `reward_5_2`), counted under the customer lock, as repeat reviews already do (developer). This also lifts today's limit for an order cancelled and restored several times, which stopped moving points after the first cycle.
- **An order paid late takes the points again only for a discount still on it** (developer), so an order whose discount was removed and paid in full is never debited.
- **The email waits on a mark written at the debit**, not on a "sent" mark (developer). Orders paid before the update carry no mark, so completing them doesn't send the email a second time.
- **A payment left Pending** (BL-61, the user, 2026-12-22): the retry counts the points that order holds; a changed cart returns them first.
- **Too few points on a retry** (BL-62, the user, 2026-12-22): stop, say so and remove the discount. Other checkouts keep lowering it.
- **"Points redeemed" on the dashboard counts what stayed spent** (the user, 2026-12-22). It adds up every debit today, so three declines and a payment on a 500-point order would show 2,000. Returned points come off on the day they come back, and a day or range never shows below 0.
- **Returned points keep the expiry dates they had** (BL-63, the user, 2026-12-22), after a failed payment, a cancel or a refund. Otherwise a failing card renews them for free. This is for batch expiry (Pro); in inactivity expiry placing an order still counts as activity. They return to their original lots, not to new ones, because the table allows one lot per ledger row (developer).
- **No separate design:** two messages on existing pages (BS-17).

**Keeps working:** one debit for a normal checkout and for a hook that fires twice; cancel, trash and refund; Failed orders from before the update, which hold their points and can be paid without a second debit; staff removing a coupon from an order.

**Not in this plan:** pending earned points on failed orders (R-42); cancelling unpaid orders on a timer; returning points of orders that failed before the update.

## Picture
from BS-17
```
Preview: A declined payment gives the points back (proposed, nothing built)
Rests on: brief R-37 (ready). As the brief says: Failed returns the points at once, the
  discount stays in the cart, a retry or My Account > Pay spends them again, the email waits for payment.
Checked: 8 statements against the code, 2 differ (the → lines)
Adds:
  - It works however many times the card is declined: every decline returns the points, every retry spends them.
  - Pay with too few points: the shopper stays on the Pay page and sees the new, higher total before paying.
    New message: "You no longer have enough Points for this discount, so it was removed. Check the new total."
  - A Failed order later marked paid by the gateway or staff takes the points again. If the balance is
    short, the order gets a note for the merchant, as restored Cancelled orders do today.
Data: no new table or setting. Each retry adds its own lines to the points history; a mark on the order
  stops the "Reward claimed" email going out twice.
→ product owner: some gateways leave a declined or abandoned payment Pending, not Failed (closing a
  PayPal-style page, say). The brief covers only Failed, so the points would stay spent and the retry
  could still lose its discount. Leaning: the retry counts the points that order holds, so the same cart
  keeps its discount and spends once. If the cart changed, the old order returns them first.
→ product owner: on a short balance, checkout today silently lowers the points discount and carries on.
  Leaning: follow the brief on a retry after a failure (stop, say so, remove it); leave other checkouts as is.
⚠️ Failed orders from before the update keep their points spent; nothing is returned retroactively.
```

## Tasks
- [x] T1 Let one order return and re-spend points any number of times. Accept a numbered redeem qualifier, count a redemption's rows of a type through `LedgerService`, and use the next number once the plain keys are taken. `Reversal::uncancelled()` acts only on a row whose coupon is still on the order. Remove `REASON_KEY_SPENT` and its two staff messages, which can no longer happen — `includes/Engine/Earning/IdempotencyKey.php`, `includes/Repositories/LedgerRepository.php`, `includes/Services/LedgerService.php`, `includes/Engine/Redemption/RedemptionDraft.php`, `includes/Engine/Redemption/Reversal.php`, `includes/Engine/Earning/Listeners/OrderReversalListener.php`, `includes/Engine/Admin/OrderCouponRemoval.php`, `tests/integration/Engine/Redemption/ReversalTest.php` [size: M]
- [x] T2 Make the commit debit again when the order's row is `cancelled`: `commit()`, `commit_rewards()` and `commit_all()` re-check the balance, then write the new quote onto that row and set it `applied`. Any other status still answers duplicate — `includes/Engine/Redemption/CommitWriter.php`, `includes/Repositories/RedemptionRepository.php` [size: M]
- [x] T3 Return the redeemed points when an order becomes Failed, with an order note, leaving earned and pending points alone. Debit them again when a Failed or Pending order whose points went back reaches on-hold, processing or completed without a new commit; a short balance leaves today's note for the merchant — `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Earning/Listeners/OrderReversalListener.php` [size: S]
- [x] T4 Take returned points off the dashboard's "Points redeemed" total and daily chart, by the same types as `lifetime_redeemed` — `includes/Repositories/DashboardRepository.php` [size: S]
- [x] T5 Put returned points back into the lots they were spent from, so they keep their dates: raise each lot's `remaining`, reopen it, and record the slice in `lot_allocations` under the return's ledger row. Take the redemption's newest debit first, less what earlier returns already gave back per lot. Only the part of the return above a zero balance goes back, and points with no recorded slice open a new lot, both as today — `includes/Services/LotService.php`, `includes/Repositories/LotRepository.php`, `includes/Services/LedgerService.php`, `includes/Engine/Redemption/Reversal.php`, `tests/php/unit/Services/LotServiceTest.php` [size: M] [after: T2]
- [x] T6 Keep the shopper's choice in the cart until the cart is emptied. `commit()` clears it only when refused; otherwise it remembers the order in a new session key and moves a Failed order to Pending before the gateway, so the next decline is a status change. Quotes and the card count the points the remembered order holds while it is unpaid and the shopper's own. A commit for a different order returns those points first — `includes/Engine/Redemption/SessionIntent.php`, `includes/Engine/Redemption/RedemptionService.php`, `includes/Engine/Redemption/CouponProvider.php`, `includes/Engine/Storefront/RedeemCard.php` [size: L] [after: T3]
- [x] T7 Stop a retry the balance no longer covers. While the remembered order is unpaid, a discount cut by the balance below what that order spent, or a picked reward the balance can't cover, leaves the cart, and checkout is refused once with the new message. Add the message for the points discount; rewards use P-27's. A refused commit uses the same two — `includes/Engine/Redemption/RedemptionService.php`, `includes/Engine/Redemption/CouponProvider.php` [size: M]
- [x] T8 Spend the points again on the classic Pay page: commit on `woocommerce_before_pay_action`, not when the terms box is unticked, and add an error notice when refused so no gateway runs. On `woocommerce_after_pay_action`, return what this request debited if the order is still Pending. The Store API Pay route commits through its existing hook; prove it and fix what differs — `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php`, `includes/Engine/Redemption/RedemptionService.php` [size: M]
- [x] T9 Send "Reward claimed" when the order is paid: `hold_receipt()` sets the order meta `_yayloyalty_reward_claimed_due` at the debit, and `send_receipt()` on the first Processing or Completed sends the email and deletes it. Accept a debit row that references a redemption, reading its order id. Keep the meta off subscription renewals — `includes/Pro/Emails/ProEmails.php`, `includes/Pro/Emails/RewardClaimedEmail.php`, `includes/Pro/YayLoyaltyPro.php`, `includes/Integrations/Subscriptions/SubscriptionsIntegration.php` [size: M] [after: T2]
- [x] T10 Add a test gateway to the e2e site that declines or approves on demand, and the browser specs for a decline and retry — `tests/e2e/mu-plugins/yayloyalty-e2e-gateway.php` (new), `tests/e2e/.wp-env.json` (its mapping), `tests/e2e/specs/redeem-declined-payment.spec.ts` (new) [size: M] [after: T8]
- [x] T11 Update the knowledge docs: Failed in the status routing, the commit and its numbered keys, the session and order meta keys, when `yayloyalty_points_redeemed` fires (each debit, not once per order), the new flow, and the decision that replaces BL-34 — `docs/knowledge/architecture.md`, `docs/knowledge/decisions.md`, `docs/knowledge/helpers.md`, `docs/knowledge/e2e.md` [size: S] [after: T9]

## Verify
- ✅ Three declines and then a payment on one order leave the points spent once and the balance right after every step, for the points discount, a picked reward, and both together (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ A hook that fires twice for one attempt debits once; a Failed order from before the update, with its points still held, is paid without a second debit (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ A Failed order later marked Processing debits again; with a short balance it gets the merchant's note; with its discount removed it debits nothing (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ An order cancelled and restored three times returns and debits the points each time, and refunding a retried order returns them once (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ In batch expiry, points spent from two lots with different dates return to those two lots, dates unchanged, after a decline, a cancel, and two part refunds, and the open lots always add up to the balance; points whose date has passed expire at the next daily run (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ After three declines and a payment of 500 points, the dashboard shows 500 redeemed, in the total and across the days of the chart; a day with only returns shows 0 (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ With the order left Pending, the same cart keeps its discount and spends once; a changed cart returns the old order's points before it spends (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ After a paid order empties the cart, the next cart starts with no discount (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ On a retry with too few points, checkout refuses with the message and the discount is gone; a first checkout with too few still lowers it (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ Pay on a Failed order debits before the gateway; too few points, unticked terms or an invalid payment method run no gateway and leave no points spent (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ Pay through the Store API route on a Failed order: enough points are debited once before the gateway; too few answer an error with the message, run no gateway and take the discount off the order (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ "Reward claimed" is sent once, on the first Processing or Completed: not on Pending, on-hold or Failed, and not for an order already Processing at the update (integration) — proof: `yayh test run integration` → OK, 526 tests
- ✅ Classic checkout: decline twice, then pay. The discount stays on screen, the charge is the discounted price, and the balance drops once (e2e) — proof: `yayh e2e run --grep @P-26` → 6 passed
- ✅ Block checkout: the same flow (e2e) — proof: `yayh e2e run --grep @P-26` → 6 passed
- ✅ Block checkout, a retry after a decline with too few points: the shopper sees the message and the new total before any charge (e2e) — proof: `yayh e2e run --grep @P-26` → 6 passed
- ✅ My Account › Orders › Pay with too few points shows "You no longer have enough Points for this discount, so it was removed. Check the new total." and the higher total (e2e) — proof: `yayh e2e run --grep @P-26` → 6 passed
- ✅ On WooCommerce 10.0, the oldest supported, decline and retry once on classic and once on block checkout: the discounted price is charged and `wp db query "SELECT type, points FROM wp_yayloyalty_ledger ORDER BY id DESC LIMIT 3"` shows redeem, refund_redeem, redeem (manual) — proof: `yayh e2e run --grep @P-26` on a site with WooCommerce 10.0.0 → 6 passed, and each order's rows alternate redeem -500, refund_redeem 500, ending on redeem
- ✅ `yayh test run all` → exit 0
- ❌ `composer test:integration` → exit 0. Can't pass on any branch: it needs a WordPress root, and 4 of its 33 files fail on the base code too. File by file in wp-env, the same 4 fail and the other 29 pass.
- ✅ `./scripts/run.sh build lite` → exit 0

## Risks
- **Money:** a mistake here gives a discount without a debit, or debits twice. T1, T2, T5 and T6 carry it, which is why the tests check the balance after every step.
- **Gateways that never say Failed:** the points stay with the Pending order until the shopper retries, pays, or the order is cancelled.
- **Express buttons on the Pay page** (PayPal, Apple Pay and others) may pay without the form, so T8 never runs. T3 then takes the points after the money is in; with too few, the shopper keeps the discount and the merchant gets a note. Blocking is not guaranteed for those gateways.
- **More "Failed order" emails:** on classic checkout each decline is now a status change, so WooCommerce may email the store on every one, not only the first. Block checkout already does.
- **Points can come back already expired:** in batch expiry, a refund long after the purchase returns points whose date has passed, and the next daily run removes them. The release note should tell merchants, as today they get a new date.
- **Dashboard history changes at the update:** past ranges drop by the points already returned for cancelled and refunded orders. The release note should say so.
- **Gateways that recalculate the cart mid-payment:** the counted points of T6 keep the discount steady; test it with the gateway of T10.
- **Balances can look higher for a moment** in the cart's points card, which counts the points an unpaid order holds, while My Points shows the real balance.
- **Emptying the cart now also drops the chosen points and rewards.** Today they stay in the session.
- **The email's balance** is the one right after the debit, so on an order paid much later it can be out of date.
- **Data:** no table, column or option changes, and nothing to migrate. One new order meta key (Pro) and one session key.
- **Roll back** by reverting the PR. Numbered ledger rows stay valid history. Unpaid orders whose points went back could then be paid with the discount and no debit, so check open Failed orders first.
