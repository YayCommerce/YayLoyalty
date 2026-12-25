---
id: P-27
title: A refused points debit takes the reward off the saved order
status: done
from: R-38
roadmap: R-38
design:
picture: skipped brief R-38 covers it
mockup:
type: fix
branch: fix/p-27-a-refused-points-debit-takes-the-reward-off-t
pr: 328
editions: [pro, lite]
created: 2026-12-22
---
# P-27 A refused points debit takes the reward off the saved order

<!-- yay:links -->
[PR #328](https://github.com/YayCommerce/YayLoyalty/pull/328) · [R-38](../roadmap/v1.1.2.md#r-38-a-failed-points-debit-leaves-a-payable-order-with-the-free-product-or-shipping-still-at-0) · [R-38 brief](../briefs/R-38-a-failed-points-debit-leaves-a-payable-order-with.md)
<!-- /yay:links -->

## Goal
When the points can't be taken at checkout, no order is left payable with a free product or free shipping at 0, on classic and block checkout. Free products and free shipping are Pro rewards; the code that saves the order is shared with Lite. Done means every "Done when" line of the [R-38 brief](../briefs/R-38-a-failed-points-debit-leaves-a-payable-order-with.md) holds:
- Checkout shows a notice saying why and takes no payment.
- The saved Pending order has no reward product or shipping at 0, so My Account › Orders has nothing free left to pay.
- The cart has no reward line, and placing the order again charges normal prices.

## Decisions
- **Its own plan, before P-26** (the user, 2026-12-22). P-26 lets Pay remove a discount from an order the shopper can pay a minute later, which would give the free product away without this repair.
- **The free product line is removed from the saved order** and the shipping goes back to its original cost (BL-64, the user, 2026-12-22). The brief also says the product line goes "back to its normal price", but charging for the gift is out of its scope and the order must match the cart.
- **The message says the rewards were removed.** Today's "Remove one and try again" asks for something the refusal already did (developer).

**Keeps working:** a refused points discount with no free reward; a normal checkout with a free product or free shipping; a reward the store itself took away, which keeps its own message.

**Not in this plan:** stopping WooCommerce from saving the Pending order (the brief); declined payments and the Pay page (P-26).

## Tasks
- [x] T1 When a commit is refused, take each reward off the order together with its coupon: remove the free product lines, put the shipping's original cost and taxes back, recalculate and save — `includes/Engine/Redemption/RedemptionService.php`, `includes/Engine/Redemption/RewardCartLines.php`, `includes/Engine/Redemption/RewardShipping.php` [size: M]
- [x] T2 Tell the shopper and clear the cart. Most refusals come before any order is saved, where the picked reward used to stay and stop every later try: a submitted checkout now takes off the rewards the balance can't cover, and reading the cart still keeps them. That refusal and a commit refused for the balance use a new message, "You no longer have enough %s for your rewards, so they were removed. Check the new total.", also for a single reward that costs more than the balance. Both total the cart again, and the classic checkout redraws it — `includes/Engine/Redemption/RedemptionService.php`, `includes/Engine/Redemption/CommitWriter.php`, `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php`, `includes/Engine/Redemption/Adapters/StoreApiAdapter.php` [size: S]
- [x] T3 Update the redemption section on what a refused commit leaves behind — `docs/knowledge/architecture.md` [size: S]

## Verify
- ✅ A refused commit leaves no loyalty coupon, no free product line and no free shipping on the order, and its totals match, with prices entered with and without tax (integration) — proof: yayh test run integration --id=P-27 → 8 tests pass
- ✅ A reward refused because it was paused, not for the balance, is taken off the order the same way and keeps its own message (integration) — proof: yayh test run integration --id=P-27 → 8 tests pass
- ✅ After the refusal the cart has no free product and normal shipping, and placing the order again charges normal prices, on classic and block checkout (integration) — proof: yayh test run integration --id=P-27 → 8 tests pass; browser run → placed at $22.00 with $7 shipping on both checkouts
- ✅ Classic checkout: with a free product picked and the points spent in another tab, Place order shows the message, takes no payment, and the order in My Account › Orders lists no free product (manual) — proof: throwaway Playwright run on the wp-env site → message shown, total $15.00 → $22.00, no payment; the refused order is pending with 1 paid item, $7 shipping and no coupon (read from the order, not from the My Account page)
- ✅ Block checkout: the same steps give the same result (manual) — proof: the same Playwright run on the block checkout → same result
- ✅ `yayh test run all` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0

## Risks
- **Taxes:** shipping put back at the wrong basis would over- or undercharge a customer who pays that order. The integration check covers both tax settings.
- **Orders saved before the update** keep a free line at 0 if they were already refused. They can still be paid, so the release note should tell merchants to check old Pending orders.
- **Data:** no table, option or meta changes.
- **Roll back** by reverting the PR, which reopens the hole.
