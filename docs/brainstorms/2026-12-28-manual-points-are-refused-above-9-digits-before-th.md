---
id: BS-35
title: Manual points are refused above 9 digits before they are cast
status: decided
from: R-56
decision: Refuse it at the request, and say so in the form
picture: skipped brief R-56 covers it
mockup:
created: 2026-12-28
---
# BS-35 Manual points are refused above 9 digits before they are cast

<!-- yay:links -->
[R-56](../roadmap/v1.1.2.md#r-56-adjust-points-accepts-numbers-too-large-to-store) · [R-56 brief](../briefs/R-56-adjust-points-accepts-numbers-too-large-to-store.md)
<!-- /yay:links -->

## Problem
A merchant who adjusts a customer's points, alone or in bulk, or grants an order's missing points can type or paste a number of any length. Import balances already stops at 9 digits (`ToolsImportRestController.php:22`); these two routes set no maximum (`CustomerRouteArgs.php:37-41`, `OrderPointsRouteArgs.php:23-28`).

WordPress's REST argument checks were run on 2026-12-28 with today's `points` argument, followed by the controller's `(int)` cast. Nothing was written, so the full save has not been reproduced on a site.

| Sent | Reaches the ledger as |
|---|---|
| 9999999999 (10 digits) | 9999999999, accepted as typed |
| 9999999999999999999 (19 digits) | -8446744073709551616 |
| 15000000000000000000 | -3446744073709551616 |
| -15000000000000000000 | **+3446744073709551616** |
| 18446744073709555712 (cast only) | **4096** |

- The sign flips from about 9.2 quintillion (19 digits), not from 10 digits. Between 10 and 18 digits the amount is stored as typed.
- It flips both ways: a very large removal becomes a very large gift.
- A wrapped value can also land on an ordinary number, so it can't be recognised after the cast.

## Direction
**Refuse it at the request, and say so in the form.** Size S, Lite and Pro alike.

- **Server:** both route args get a maximum of 999,999,999, and Adjust also a minimum of -999,999,999. WordPress checks the range before the controller casts the value. In the same check run, 999999999 and -999999999 passed and every larger number was refused. Grant keeps its minimum of 1.
- **One number in PHP:** the limit is a constant that both route args read, set to what Import's 9-digit pattern allows. Import itself is unchanged.
- **Adjust points dialog, single and bulk:** over the limit, the message shows under the amount and the submit button is off. This is one more rule in `submitBlockers()` (`customers-adjust-points.form-state.ts`), which both layouts already use, so a bulk run never starts. `adjustPointsSchema` gets the same range.
- **Order's Loyalty points box:** `order-missing-points.js` checks the limit before sending, with its own message beside the existing "Enter a whole number of points above 0."

**Don't use the number field's own `max`.** `NumberInputInput` replaces a larger value with the maximum when the field loses focus (`number-input.tsx`, `handleBlur`), so a mistyped amount would silently become 999,999,999.

The form messages are needed as well as the server limit: WordPress words its refusal "Invalid parameter(s): points" and puts the range only in the response's details.

Would change our mind: another caller of `LedgerService::adjust()` or `grant_for_order()` that takes a typed number. Today each has only its REST route.

## Discarded
- **Check in `LedgerService` only:** the value is already cast there, so 18446744073709555712 arrives as 4096 and passes.
- **Lower the amount to the limit:** the merchant would save an adjustment they did not type, and adjustments can't be edited or deleted.
- **Limit in the forms only:** a request sent outside the admin would still get through, which the brief rules out.

## Risks and edge cases
- Exactly 999,999,999 and -999,999,999 must still save; the +/- buttons can step past them, and the message must then appear.
- The amount is kept as direction plus size, so the check must cover removals too.
- A request with several customers does not exist: bulk sends one request per customer, so the dialog is what stops the run before the first one.
- Existing rows are not touched. A balance already damaged this way is not repaired.
- Out of scope, per the brief: a cap on the total balance. Repeated adjustments can still add up past 9 digits.

## Open questions
None.
