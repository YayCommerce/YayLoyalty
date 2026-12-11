---
id: B-8
title: A free product stays alone in the cart at 0 after the paid items are removed
status: fixed
severity: medium
editions: [pro]
found_in: 1.1.0
fixed_in: 1.1.1
branch: fix/b-8-a-free-product-stays-alone-in-the-cart-at-0-af
pr: 288
created: 2026-12-10
---
# B-8 A free product stays alone in the cart at 0 after the paid items are removed

## Symptoms
A shopper picks a free product reward, then removes the product they were buying. The cart keeps the free line alone at $0, its reward still applied. The line has no remove link, so the cart can't be emptied from the cart page.

## Environment
YayLoyalty Pro 1.1.0, WordPress 7.1.3, WooCommerce 11.2.1, classic cart page.

## Repro steps
1. As a customer with points, add a product to the cart.
2. On the cart page, pick a free product reward and click Add rewards.
3. Remove the product added in step 1.
4. The free line stays at $0, also after a reload.

## Root cause
`includes/Pro/Services/FreeProductRewardHandler.php:33-56`: `quote()` denies on price, stock and sold-individually only. It never checks that the cart still holds something the shopper added, so the quote stays allowed and `CouponProvider::sync_cart()` keeps the coupon that `RewardCartLines::reconcile()` keeps the line for. Confidence: high.

**Why now:** since free product rewards shipped (P-10, 1.1.0). The brainstorm and plans never covered a cart with only the gift.
**Blast radius:** every quote of a free product: the redeem card's rows, picking it, the totals run, the checkout check. The commit quotes without a cart and isn't affected.

## Fix options
1. Deny the quote when every cart line is a reward line (recommended): the existing drop path then takes off the coupon, the line and the pick, with its notice.
2. Remove the line in `RewardCartLines` alone: the coupon and the pick would stay behind.

## Regression test proposal
[integration] test_a_free_product_leaves_with_the_last_item_the_shopper_added (tests/php/integration/Engine/Redemption/RewardCartLinesTest.php): the line, coupon and pick all go, and the cart is empty.

## Fix
`FreeProductRewardHandler::quote()` now denies with `no_value` when the cart holds only reward lines. That is enough because every totals run re-quotes the picked rewards, and a denied one already loses its coupon, its line and its pick, with the notice "… was removed: this order no longer qualifies." A cart left stuck by the old code is cleared the next time it loads. Undo brings back the paid item, not the gift; the shopper can pick it again.

Verified: the two new cart tests fail without the fix and pass with it; on the Pro 1.1.0 zip plus this file, 14 browser checks pass (classic and block cart: last paid item removed, one of two removed, quantity set to 0, Undo, reload, checkout).
