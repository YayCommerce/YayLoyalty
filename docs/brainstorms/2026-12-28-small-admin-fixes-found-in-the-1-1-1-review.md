---
id: BS-44
title: Small admin fixes found in the 1.1.1 review
status: decided
from: R-64
decision: The page sends the points it showed
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-44 Small admin fixes found in the 1.1.1 review

<!-- yay:links -->
[R-64](../roadmap/v1.1.2.md#r-64-small-admin-fixes-found-in-the-111-review) · [R-64 brief](../briefs/R-64-small-admin-fixes-found-in-the-1-1-1-review.md)
<!-- /yay:links -->

## Problem
Merchants and shoppers hit seven small faults the 1.1.1 review found. All were reproduced on 2026-12-28 (WordPress 7.1.3, WooCommerce 11.2.1, Pro build), in a browser unless the table says otherwise.

| # | Fault | Result |
|---|---|---|
| 1 | Points discount shrinks quietly | Classic checkout showed $4.00 with 600 points; the balance fell to 100 and the order was placed at $9.00 with no notice (`RedemptionService::checkout_error()` returns null when any points apply) |
| 2 | Lists stop at 100 rows | 125 campaigns read "100 campaigns"; with 121 rewards, a search for "Reward 119" found nothing |
| 3 | Spend amount 0 | Save answers "The campaign config has an unknown key or a value of the wrong type." |
| 4 | Role with capitals | The condition is stored as `wholesale_vip` and never matches `Wholesale_VIP` (run in PHP) |
| 5 | Counts | "1 program members" seen; the campaign and import counts read in the code only |
| 6 | Lint | One error, the empty `catch {}` at `apps/admin/src/lib/api/api.ts:229` |
| 7 | Search, then a filter at once | The box keeps "zzz", the request has no `search`; after 900 ms both are sent |

Found beyond the brief:
- **Block checkout is half covered.** WooCommerce rejects a higher total itself when the page sends `expected_total`. That is in 11.1.0 and 11.2.0, not in 11.0.0 or 10.0.0, and the plugin supports 10.0. With `expected_total` stripped from the request, the block order went through at $9.00 quietly.
- **Below the minimum, the shopper is stuck.** With 50 points left the page shows the full $10.00, yet every Place order is refused until the discount is unticked, in both checkouts.
- **A balance that rises is spent quietly too.** The page showed 300 points off, the balance rose to 600, and the order took all 600, in both checkouts.
- **The 100-row limit causes a false warning.** Campaigns said customers aren't earning on purchases while an active purchase campaign sat past row 100.
- **The role fault is in two more places.** A role in `excluded_roles` with capitals isn't excluded (run in PHP). The launcher's `hide_for_roles` fails the same way (`LauncherVisibility.php:22`): hidden for Customer, still shown for Wholesale_VIP. The condition picker shows `wholesale_vip` instead of the role's name.
- **On WooCommerce 10.x the block checkout can charge too few points.** With 100 points applied, the shopper changes them to 600 on the checkout page and places the order: $6.00 off, 100 points debited. Seen on 10.0.0 and 10.8.0, with one shopper and one tab; 11.0.0 and 11.2.1 debit 600, and so does 11.2.1 after a declined payment. Cause: 10.x makes the draft order when the page opens, and `OrderController::update_line_items_from_cart()` rewrites its coupon lines only when the list of codes changes, not their amounts. The commit reads the points from that old line.
- **BL-95:** an emoji in a segment name crashes Customers. Reproduced again here with the browser's emoji support test made to fail.

## Picture
```
Checkout, classic and block:
  page shows 600 points, $6 off, total $4.00; the balance is now 100
  Place order -> not placed
    "Your points discount changed from $6.00 to $1.00.
     Check the new total and place your order again."
    total $9.00
  Place order -> placed at $9.00

  balance below the minimum -> the discount is taken off, total $10.00,
                               and the next Place order goes through
  balance went up           -> stopped once as well, with the new amount

Campaigns   125 campaigns   every row loaded, no false "aren't earning" warning
Rewards     121 rewards     a count is added; paging stays in the browser

Spend milestone   Spend amount [0]
                  Enter an amount above 0.        <- nothing saved
Customer role     [Wholesale VIP x]               <- the name, and it matches
Customers         1 program member                search and filter both kept
```

- **Free and Pro:** the lists and Spend amount are Pro. Checkout, counts, lint, search, and the excluded and launcher roles are in both. Role conditions and segments (BL-95) are Pro.
- **Data:** nothing stored changes.
- **Done when:** the brief's checks, plus: the block checkout stops on WooCommerce 10.0 too; a balance below the minimum doesn't leave the shopper stuck; a balance that rose stops the order once; an excluded role with capitals is excluded; a segment with an emoji can be picked and removed; on WooCommerce 10.x, points changed at the block checkout are debited in full.

Confirmed by the user, beyond the brief's words: the order also stops when the points go **up**, so points the shopper hasn't seen are never spent, and BL-95 is part of this work.

## Direction
**The page sends the points it showed (M).**

1. **Checkout:** the card's row carries the points applied when it was drawn, and Place order sends them: a hidden field in the classic form, extension data in the block checkout. The value goes out even when the card's switch hides the card. `refuse_checkout()` compares it with the quote made for the order; any difference stops the order once and the refreshed page carries the new value. Nothing left to apply clears the choice, as `REASON_DISCOUNT_REMOVED` already does. A request without the value (a custom client) behaves as today.
   - The Store API drops extension data that isn't declared, so the plugin registers `shown_points` on the checkout endpoint.
   - Before the points are debited, the draft order's loyalty coupon lines take the cart's current amounts (`woocommerce_store_api_checkout_update_order_meta`). Without this, WooCommerce 10.x debits the wrong points.
   - Tried as a throwaway patch, then undone. On 10.0.0 and 11.2.1: 600 to 100, 600 to 50 and 300 to 600 points each stopped once with one notice, and the second Place order charged the total shown and debited the matching points. Changing 100 to 600 points on the page debited 600 on 10.0.0 and 10.8.0. The classic checkout did the same on 11.2.1.
   - With a picked reward as well (classic and block on 11.2.1, block on 10.0.0): 600 to 300, 600 to 50 and 600 to 900 points each stopped once and went through the second time. That needs the existing refusal to run first and the points to be compared after it, in one pass: a lost reward keeps its own message, and points that no longer apply are cleared with it.
   - The specs for classic, block and declined payment (9 tests) passed on 11.2.1 with the trial in place.
2. **Lists:** load through the existing `fetchAllPages()`, for the two tables and the other readers of the same list: `BuiltInCampaignList` and the drawer's campaign names.
3. **Spend amount:** a check in the campaign form, with the message Referral settings already uses.
4. **Roles:** compare without letter case for conditions, excluded roles and launcher roles, so stored values work as they are; the pickers match names the same way.
5. **Counts:** `_n` for every count in the admin that has a noun and one form, not only the brief's three screens.
6. **Lint:** the empty `catch` says why it is empty.
7. **Search:** a filter change commits the search in the box instead of dropping it, on Customers and in the drawer tabs, which use the same debounce.
8. **BL-95:** keep WordPress's emoji script off the admin app's page. Tried by removing `print_emoji_detection_script` from `admin_print_scripts` on that page: the segment could be picked and cleared again.

Why: only the page knows what the shopper saw. The session holds the request, and with auto max that is "everything", not an amount.

Would change our mind: nothing known. The one doubt, whether the block checkout can send its own data on WooCommerce 10.0, was tried and works.

## Discarded
- **Remember the shown points in the session:** less code, but a shopper's tabs and devices share one session, so another tab's refresh would hide the change.
- **Rely on WooCommerce's own check:** nothing for classic checkout, WooCommerce 11.0 and older, or a balance that went up.
- **Raise the server's 100-row cap:** it guards every list route, and only moves the limit.
- **Store roles with their own case:** saved conditions would stay broken until edited.

## Risks and edge cases
- A cart, coupon or shipping change also moves the discount; the page refreshes for those, so the value it sends must be the one from its last refresh, or orders would stop for nothing.
- One notice, not two, when WooCommerce 11.1+ rejects the total as well (seen on 11.2.1 with the trial).
- Orders already placed on WooCommerce 10.x with too few points debited stay as they are.
- A declined payment and its retry already have their own rule (`is_short_retry()`); the new check must not stop that retry a second time.
- Express payment buttons may not send the value; they behave as today.
- Excluding a role with capitals starts to work on update: those members stop earning and spending, which is what the merchant set.
- Dragging Rewards or Campaigns past 100 rows now sends every id; check the reorder routes accept them.
- Emoji: Chrome 159 with WordPress 7.1.3 shows BL-95; WordPress 7.2 doesn't load the script there.

## Open questions
- None.
