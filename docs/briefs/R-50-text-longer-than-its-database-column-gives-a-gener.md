---
item: R-50
title: Text longer than its database column gives a generic error
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-50 Text longer than its database column gives a generic error

<!-- yay:links -->
[R-50](../roadmap/v1.1.2.md#r-50-text-longer-than-its-database-column-gives-a-generic-error)
<!-- /yay:links -->

## In one line
A reason or a name that is too long is stopped in the form with "Use … characters or fewer.", instead of failing on save with a generic error.

## Problem
- The Reason (internal) box in Adjust points takes any length, but only 500 characters can be stored.
- Campaign and reward names take any length, but only 191 characters can be stored.
- A merchant who pastes a long reason or name clicks save and gets "An unexpected error occurred. Reference: …". Nothing says what to change, and the adjustment or the campaign is not saved.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. In YayCommerce › YayLoyalty › Customers, the merchant opens Adjust points and pastes a 600-character reason.
2. Under the box they read "Use 500 characters or fewer." The submit button can't be used until the reason is shorter.
3. They shorten it and submit. The adjustment saves as today.
4. In Campaigns, a Name over 191 characters shows "Use 191 characters or fewer." under the field and the campaign can't be saved until it is shorter.
5. The same happens for a reward's name in Rewards, in the Reward name or Name field.

## Rules and edge cases
- Limits are counted in characters, not bytes: 500 Vietnamese or emoji characters fit in a reason.
- The message uses the same words as the tier Name field already does: "Use … characters or fewer."
- Adjust points for several customers at once uses the same reason limit.
- If a too-long value gets past the form, the save is refused with a message naming the field and its limit, never the generic error.
- Leading and trailing spaces don't count.
- Same in Lite and Pro, for every place these fields appear.
- No old data to repair: too-long values were never saved.

## Out of scope
- Raising the stored limits.
- Cutting text on save without telling the merchant. Tools › Import keeps cutting a note to 500 characters, as today.

## Done when
- [ ] A reason over 500 characters or a name over 191 is stopped in the form with a clear message, never a generic error.
- [ ] A reason of exactly 500 characters, and a name of exactly 191, save.
- [ ] A 500-character reason in Vietnamese saves and shows in full in the customer's activity.
- [ ] A too-long reason or name sent without the form, for example by a script, is refused with a message naming the field and its limit.

## Open questions
- Are other admin text fields over their stored size too? Leaning: list them in the plan and give each the same limit and message.

## For developers
- Cause: `Controllers/Schemas/CustomerRouteArgs.php:44-49`, the adjust `note` has no `maxLength`, while `ledger.note` is `varchar(500)`. `CampaignRestController.php:164` and `RewardRestController.php:162` take names with no limit into `varchar(191)` columns.
- SPA: `AdjustPointsReasonField.tsx:35` and the name inputs have no limit. Reuse the tier form's pattern (`tier-catalog.form.ts`, `TIER_LIMITS.nameMax`).
- The DB refusal ends as a `QueryException` and a 500 from `exec_write`. A custom `sanitize_callback` drops the default `maxLength` check, so validate explicitly, as `customer_note` does.
