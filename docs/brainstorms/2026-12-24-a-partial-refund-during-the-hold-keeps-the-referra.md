---
id: BS-27
title: A partial refund during the hold keeps the referral
status: decided
from: R-43
decision: Re-check what is left of the order on each refund
picture: confirmed 2026-12-24
mockup:
created: 2026-12-24
---
# BS-27 A partial refund during the hold keeps the referral

<!-- yay:links -->
[R-43](../roadmap/v1.1.2.md#r-43-a-small-partial-refund-during-the-referral-hold-rejects-the-whole-referral) · [R-43 brief](../briefs/R-43-a-small-partial-refund-during-the-referral-hold-re.md)
<!-- /yay:links -->

## Problem
A friend's first order of $200 completes, and the merchant refunds $5 of shipping during the hold. The advocate loses the whole reward. Every refund fires `yayloyalty_order_reversed`, and `ReferralLifecycle::on_order_reversed()` rejects the held referral without looking at the amount (`includes/Pro/Referrals/ReferralLifecycle.php:54-66`). After the hold, the same refund only takes back a share.

Checked in the code on 2026-12-24 (read, not run):
- **Cancel, trash and the `refunded` status fire the same action** (`OrderReversalListener::restore_then_reverse()`), and must keep rejecting.
- **A refund after the payout would count the ones made during the hold again.** `award_flat()` records no counted refunds, so `Reversal::bases()` takes off every refund the order ever had. Today no referral is paid after a refund made during its hold, so this change makes it common.
- **The minimum check ignores refunds.** `ReferralQualifier::minimum_subtotal()` reads the order as placed.

## Picture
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

## Direction
**Re-check what is left of the order on each refund.** Size S.

- `ReferralLifecycle::on_order_reversed()` keeps a held referral when the order is still live and what is left passes the minimum. A cancelled, trashed or refunded order, or one with nothing left to earn on (`Reversal::left_nothing_to_earn()`), rejects as today.
- What is left is counted in one place, for this check and for the first one in `decide()`: each product line's subtotal times the share of the line the shopper keeps, from `KeptLines::after()`. It adds line tax when the cart shows prices with tax and converts to the base currency, as the minimum does now.
- The minimum comes from the referral's saved terms, not the live setting.
- The payout records the refunds that came before it in `_yayloyalty_counted_refunds`, as an order's own points already do, so `Reversal::refund()` takes only later ones.
- The Hold for hint changes to the brief's wording.

Why: it meets every done-when, uses the refund maths the plugin already has, and adds no stored setting.

What would change my mind: merchants who want a smaller order to pay a smaller reward. The brief leaves that out.

## Discarded
- **Check only when the hold ends:** less code, but the merchant would see On hold for an order already below the minimum, and the brief wants the rejection on the refund itself.
- **Never reject, pay a share of the reward:** fair, but the brief rules it out.
- **Subtract the refunded amount from the subtotal:** simpler, but it mixes a price after discounts with one before them, and counts refunded shipping.

## Risks and edge cases
- **Discounted lines:** a $100 item sold for $90 with $45 refunded counts as $50 left, by proportion.
- **An amount that names no item** is spread over the whole order, shipping included (`KeptLines`).
- **Old order copy on trash:** WordPress's own trash hook can hand over an order loaded before its status changed. The check must read the current status, on both kinds of order storage.
- **Several currencies:** compare in the base currency at the order's saved rate.
- **Rounding:** an order left at exactly the minimum passes.
- **A later refund of a paid referral** must still mark it Reversed once nothing is left of the reward.
- **Referrals paid before the update** have no counted refunds, and keep today's maths. None was paid after a refund made during its hold, but some may have had one before the order completed.
- `ReferralReversalTest::test_a_refund_during_the_hold_rejects_and_writes_no_referral_row` refunds $10 of a $60 order with a $50 minimum and expects a rejection. It describes the old rule and must change.

## Open questions
None. Referrals already rejected by a small refund are not brought back.
