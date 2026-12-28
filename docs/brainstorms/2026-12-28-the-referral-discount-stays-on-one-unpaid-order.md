---
id: BS-33
title: The referral discount stays on one unpaid order
status: decided
from: R-59
decision: Check in the cart and again on the Pay page
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-33 The referral discount stays on one unpaid order

<!-- yay:links -->
[R-59](../roadmap/v1.1.2.md#r-59-the-friends-referral-discount-works-on-more-than-one-unpaid-order) · [R-59 brief](../briefs/R-59-the-friend-s-referral-discount-works-on-more-than.md)
<!-- /yay:links -->

## Problem
On a Pro store with the referral program on, a referred friend gets "Referral discount" on the first order. The friend can leave discounted order #1 unpaid, place discounted order #2, then pay both from My Account › Orders › Pay. The store gives the discount twice or more. The advocate's payout is not the problem: it is still decided once, by the friend's first order.

Cause: `ReferralCoupon::is_usable()` counts only paid and `on-hold` orders (`includes/Pro/Referrals/ReferralCoupon.php:139-150`), and nothing of ours checks again when an existing order is paid.

**Reproduced on 2026-12-28** in a browser on the repo's wp-env site (WordPress 7.1.3, WooCommerce 11.2.1, HPOS on), with a $10 discount and a test off-site gateway that leaves the order `pending`:

| Case | Result |
|---|---|
| Classic: leave order #1 unpaid, add an item, order again, pay both | Both paid with the discount: $50 and $60, $20 given instead of $10 |
| Block: the same | The same |
| Order #1 failed, order #2 paid with the discount, then pay order #1 | Both paid with the discount |
| Control: same cart sent again, classic and block | One order, discount kept. The fix must keep this |
| Control: new $60 cart after a paid order | No discount, as intended |

Also found:
- **A failed order can still be paid.** Failed gives the use back, so order #2 gets the discount, and then order #1 can be paid with its own. A check in the cart alone can't stop that.
- **The cart survives an unpaid checkout.** WooCommerce resumes the session's order only when the cart hash matches (`class-wc-checkout.php`), and the hash includes the total. Counting that order as a use would take the discount off a plain retry, change the total, and create a second order at full price.
- **Guests are already covered.** The code is valid in the cart only for the logged-in friend (`ReferralCoupon.php:85`), so the brief's guest case needs a test, not a billing email match.

The user chose on 2026-12-28: the second checkout is not refused, it goes on at full price with a notice.

## Picture
```
Rests on: brief R-59 (ready). As the brief says: Pro only, order #1 can still be
paid with its discount, and a failed, cancelled or trashed order gives the use back.
Checked: 7 statements against the code, 2 differ from the brief

Shopper, cart and checkout, while order #1 is unpaid:
  Subtotal                    $50
  (no "Referral discount" line)
  Total                       $50
  Notice: Your referral discount is on order #1, which isn't paid yet.
          Pay for that order, or cancel it to use the discount here. [View order #1]
  [Place order]   still works, at full price

Shopper, back from the payment page:
  Same cart: keeps the discount, it is a retry of order #1.
  Products or quantities changed: the notice above, no discount.

Shopper, My Account > Orders > Pay:
  First click: the discount comes off and nothing is charged.
    Error: The referral discount was already used on order #2, so it was removed
           from this order. Check the new total.
    Total: $60   [Pay for order]
  Second click: pays the full price. A points discount on the order stays.
  Only when another order with this discount is paid or on hold.

Merchant: no new setting      Free: unchanged
Data: nothing new stored

Assumptions, confirmed by the user:
  The notice shows when the cart or checkout page opens, classic and block. In the block
  cart, a quantity changed on the page takes the discount off at once, and the notice
  follows when checkout opens.
  The notice shows only when the cart would otherwise get the discount: minimum met,
  and the shopper didn't remove it.
  Two payment pages already open and paid at nearly the same time can still both go through.
```

Where this differs from the brief:
- The brief refuses the second checkout. The user decided it goes on without the discount, with a notice.
- The brief matches guests by billing email. The code already requires the friend's login.

## Direction
**Check in the cart and again on the Pay page.** Size S, close to M.

- **Cart and checkout:** `ReferralCoupon::is_usable()` also counts the friend's other `pending` orders that carry `yl-referral-{id}`. The session's own order (`order_awaiting_payment`, or `store_api_draft_order` in block checkout) is left out only while its products and quantities match the cart. `ReferralCartSync` already takes the code off without blocking checkout.
- **Notice:** printed from the current state when the page renders (`woocommerce_before_cart`, `woocommerce_before_checkout_form`, and the Cart and Checkout blocks' `render_block_` filters), not queued with `wc_add_notice()` on a totals run, which could repeat it or show it on another page. No JavaScript.
- **Pay page:** on `woocommerce_before_pay_action`, when another order carrying the code is paid or on hold, take the code off this order and add an error notice, so WooCommerce starts no payment and shows the new total. The points discount already does this when the balance is short (`RedemptionService::spend()`).
- **Paying an existing order through the Store API:** the same check on `woocommerce_store_api_checkout_order_processed`, answering with an error before payment.
- **Points on the same order:** the referral check runs before the points are spent, and a click it stopped must not spend them (see Risks).

Why: the cart check stops the ordinary case early and explains it. The Pay page check closes what the cart can't see. Neither blocks a sale at full price.

**Tried on 2026-12-28** as a throwaway prototype on the wp-env site, no product code changed. In classic and block checkout: a changed cart lost the discount and showed one notice; a reload or another page didn't repeat it; cancelling order #1 brought the discount back; a retry of the same cart kept it on one order; paying both orders gave one discount. The Pay page and the Store API took the discount off on the first try and charged full price on the second.

What would change my mind: if a gateway changes order items so an unchanged cart no longer matches its order.

## Discarded
- **Check only in the cart** (the brief's hint): smaller, but a failed order can still be paid with the discount after another order used it.
- **Cancel order #1 when order #2 is placed:** nothing for the shopper to do, but it can cancel an order whose payment is on its way.
- **Refuse to pay the older order on the Pay page:** the first version of this direction. A dead end for the shopper, against the choice to keep selling at full price.
- **Match the session's order by total as well:** shipping and tax change while the shopper fills in the address, so an ordinary retry could lose its discount.
- **Refuse the second checkout** (the brief): costs the store a sale it could make at full price.

## Risks and edge cases
- A retry in the same session must keep the discount in classic and block checkout; this is the likeliest regression.
- An abandoned `checkout-draft` order must not count as a use.
- WooCommerce cancels unpaid orders by itself only with stock management on and a hold time set. Otherwise order #1 holds the discount until it is paid or cancelled, so the notice must link to it.
- **Same products, another shipping method (a real gap, reproduced):** WooCommerce's cart hash includes the total, so it creates a second order, and both carry the discount (seen in classic and block). The Pay page check stops the one paid later (tried, it works).
- **Extra points history:** in the prototype, the stopped click on a failed order with points spent 500 points and gave them back at once. The balance was right, but the history gained a -500/+500 pair. The build must skip spending on that click.
- Matching products and quantities must handle variations and the same product on several lines. Not tried; see the tests below.
- Orders are looked up through WooCommerce's order API, so HPOS and the older storage should both work. Tried with HPOS on only; see the tests below.
- Order #1 keeps its discount when it is paid or edited, as today.
- A payment already open at the gateway can't be stopped, so two open payment pages can still give the discount twice. Not tried; accepted.

**Tests the plan must include:**
- A product with variations: the same variation retried keeps the discount; another variation of the same product counts as a changed cart.
- HPOS off (orders stored as posts): the cart check and the Pay page check both find the other order.
- Same products, another shipping method: two orders are created, and only one is paid with the discount.

**Not tried and not planned:** paying two orders at the same time through two gateway pages already open. Accepted above.

## Open questions
None
