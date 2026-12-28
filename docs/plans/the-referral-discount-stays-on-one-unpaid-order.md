---
id: P-44
title: The referral discount stays on one unpaid order
status: done
from: BS-33
roadmap: R-59
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-44-the-referral-discount-stays-on-one-unpaid-ord
pr: 357
editions: [pro, lite]
created: 2026-12-28
---
# P-44 The referral discount stays on one unpaid order

<!-- yay:links -->
[BS-33](../brainstorms/2026-12-28-the-referral-discount-stays-on-one-unpaid-order.md) · [R-59](../roadmap/v1.1.2.md#r-59-the-friends-referral-discount-works-on-more-than-one-unpaid-order) · [R-59 brief](../briefs/R-59-the-friend-s-referral-discount-works-on-more-than.md)
<!-- /yay:links -->

## Goal
A referred friend gets "Referral discount" on one order only ([R-59 brief](../briefs/R-59-the-friend-s-referral-discount-works-on-more-than.md)), and the store can still sell them more at full price. Done means:
- While an earlier discounted order is unpaid, a second cart gets no referral discount and a notice names that order. Checkout still works, at full price.
- The earlier order can still be paid from My Account › Orders › Pay with its discount.
- Once that order is cancelled or fails, the next cart gets the discount again while the referral is open and unexpired.
- Trying the same cart again after leaving the payment page keeps the discount.
- An order that still carries the discount after another order used it loses the discount when the friend pays it, before any charge.

## Decisions
- **The second checkout goes on at full price with a notice** (user, BS-33). The brief refuses it.
- **Check in the cart and again when an existing order is paid** (user, BS-33).
- **The Pay page takes the discount off and shows the new total; the next click pays** (user, BS-33).
- **An unpaid order doesn't count while its products, variations and quantities match the cart** (user, BS-33; developer: without asking the session which order it is, because block checkout lost that id in a test run and the shopper lost the discount). The total is left out on purpose: shipping and tax move while the shopper fills in the address.
- **Any status counts as a use except `failed`, `cancelled`, trash and `checkout-draft`** (brief R-59). So a refunded order and another plugin's own statuses keep the use. Only an order the friend can still pay gets the notice, since the others can't be paid or cancelled.
- **No billing email match** (user, BS-33). The code already needs the friend's own login; a test proves a guest with the friend's email gets nothing.
- **The points discount spends nothing once an error notice has stopped the payment** (developer). WooCommerce itself takes no payment while one exists, so this fits any plugin's error, and Lite needs no mention of Pro.
- **The notice is worked out when the page renders, by the same method that decides the cart's code** (developer), so the two can't disagree.

**Keeps working:** the discount taken off by the friend stays off for the session; an individual-use coupon still displaces it; subscriptions' recurring carts; block checkout sign-up (`apply_to_signup_order()`); an order past checkout keeps its code when an admin edits it; the advocate's payout.

**Not in this plan:** two orders paid at the same time through gateway pages already open (accepted, BS-33); limits per address or device; when WooCommerce cancels unpaid orders.

## Picture
from BS-33, confirmed by the user on 2026-12-28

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

## Tasks
- [x] T1 Count an unpaid order as a use of the discount. A new class finds the friend's other orders that carry `ReferralCoupon::code_for()`, in any status but `failed`, `cancelled`, trash and `checkout-draft`. For the cart it leaves out an unpaid order whose products, variations and quantities, summed over lines, match the cart. `ReferralCoupon::is_usable()` refuses when it finds one, after its existing checks, so the extra query runs only for a friend with an open referral. Tests in both order storages — `includes/Pro/Referrals/ReferralDiscountOrders.php` (new), `includes/Pro/Referrals/ReferralCoupon.php`, `includes/Pro/Referrals/ReferralCartSync.php`, `tests/php/integration/Pro/Referrals/ReferralCouponTest.php`, `tests/php/integration/Pro/Referrals/ReferralCartSyncTest.php` [size: M]
- [x] T2 Show the notice. `ReferralCartSync` answers which payable order keeps the discount off this cart: only when that is the sole reason (`wanted_code()` would otherwise give the code). Print it with `wc_print_notice()` and a link to the order's view page on `woocommerce_before_cart`, `woocommerce_before_checkout_form`, and before the `render_block_woocommerce/cart` and `render_block_woocommerce/checkout` content, never on the order-pay and order-received pages. Never queue it with `wc_add_notice()` — `includes/Pro/Referrals/ReferralUnpaidNotice.php` (new), `includes/Pro/Referrals/ReferralCartSync.php`, `includes/Pro/YayLoyaltyPro.php`, `tests/php/integration/Pro/Referrals/ReferralCartSyncTest.php` [size: S]
- [x] T3 Check again when an existing order is paid. On `woocommerce_before_pay_action` and `woocommerce_store_api_checkout_order_processed`, both before the points adapters (priority 10): when another order carrying the code already used it (T1's statuses, `pending` left out), remove the code from this order, then add the error notice, or throw a `RouteException` with 409 in the Store API. In `ClassicCheckoutAdapter::before_pay()`, return before spending when an error notice exists — `includes/Pro/Referrals/ReferralPayGuard.php` (new), `includes/Pro/YayLoyaltyPro.php`, `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php`, `tests/php/integration/Pro/Referrals/ReferralPayGuardTest.php` (new), `tests/php/integration/Engine/Redemption/DeclinedPaymentTestCase.php`, `tests/php/integration/Engine/Redemption/PayOrderTest.php` [size: M] [after: T1]
- [x] T4 Prove it in a browser. Give the test gateway a `leave` answer that sends the shopper away with the order still `pending`, and add the flows below to the referral checkout spec, classic and block — `tests/e2e/mu-plugins/yayloyalty-e2e-gateway.php`, `tests/e2e/specs/referral-checkout.spec.ts` [size: S] [after: T3]
- [x] T5 Bring the docs in line: the referral lifecycle line (what counts as a use, the notice, the Pay page check), the coverage rows, the flow row and the gateway's `leave` answer — `docs/knowledge/architecture.md`, `docs/knowledge/testing.md`, `docs/knowledge/e2e.md` [size: S]

## Verify
The discount is $10 off and the first order is $60 unless said otherwise.
- ✅ With order #1 `pending`, a changed cart carries no referral code; cancelled, failed or trashed, it does again; an abandoned `checkout-draft` never counts. On both order storages (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ A refunded order that carried the discount keeps the use, and shows no notice (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ A `pending` order with the same cart keeps the code, also when the session lost the order. A changed quantity, another product, or another variation of the same product drops it; the same variation, and one product split over two lines, keep it (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ A guest whose billing email is the friend's gets no referral discount (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ The notice names order #1 and links to it; none when the friend removed the discount, when the cart is under the minimum, or when an individual-use coupon is on it (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ Order #1 can be paid with its discount while order #2, at full price, is unpaid or paid (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ Same products with another shipping method: checkout creates a second order with the discount. Once one is paid, paying the other takes its discount off first, with an error and the new total (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ A `failed` order is paid after another order used the discount: the first try removes it and charges nothing, the second pays the full price, on the Pay page and through the Store API. On both order storages (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ The same on an order that also has a points discount: the points discount stays, and the stopped click writes no row to the points history (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ An admin editing a completed order that carries the code keeps its discount (integration) — proof: `yayh test run integration` → 965 tests, no failure, 1 skipped
- ✅ In classic and block checkout: leave order #1 at the gateway, add an item, see one notice and the full price, reload and still see one, visit the shop and see none, cancel order #1 and see the discount again (e2e) — proof: `yayh e2e run --grep "@flow-referral-checkout|…"` → exit 0, both checkouts
- ✅ In classic and block checkout: leave order #1 at the gateway and place the same cart again: it keeps its discount (e2e) — proof: `yayh e2e run --grep "@flow-referral-checkout|…"` → exit 0, both checkouts
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run integration` → exit 0
- ✅ `yayh e2e run --grep "@flow-referral-checkout|@flow-redeem-declined-payment|@flow-redeem-classic-checkout|@flow-redeem-block-checkout|@smoke"` → exit 0
- ✅ `vendor/bin/phpcs includes/Pro/Referrals includes/Pro/YayLoyaltyPro.php includes/Engine/Redemption/Adapters` → exit 0
- ✅ The notice and the Pay page message read well at 375px wide, in classic and block checkout (manual) — proof: Playwright screenshots at 375px of cart, checkout and the Pay page → message readable, no sideways scroll

## Risks
- **An ordinary retry loses the discount.** The likeliest regression: a plugin that adds or swaps order lines makes an unchanged cart look changed. The shopper then sees the notice and the full price; order #1 can still be paid with its discount.
- **Two unpaid orders for the same products can both carry the discount,** after another shipping method or when WooCommerce forgets the first order. Once one is paid, the Pay page takes it off the other.
- **Order #1 can hold the discount for long.** WooCommerce cancels unpaid orders by itself only with stock management on and a hold time set. The notice links to the order, where the friend can pay or cancel.
- **`before_pay()` ships in Lite too.** Points must still be spent on a normal payment: the declined payment tests and spec guard it.
- **Orders already in the store:** a friend with two unpaid discounted orders today can pay one with the discount; the other loses it on the Pay page.
- **Two gateway pages open at once** can still both be paid. Accepted.
- Data changes: none. No option, table, meta key or setting, so nothing to migrate or uninstall. Roll back by reverting the PR.
