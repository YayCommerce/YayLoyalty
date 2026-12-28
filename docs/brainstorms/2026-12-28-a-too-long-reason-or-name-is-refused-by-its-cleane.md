---
id: BS-38
title: A too-long reason or name is refused by its cleaned length
status: decided
from: R-50
decision: Check the cleaned value, on the server and in the form
picture: skipped brief R-50 covers it
mockup:
created: 2026-12-28
---
# BS-38 A too-long reason or name is refused by its cleaned length

<!-- yay:links -->
[R-50](../roadmap/v1.1.2.md#r-50-text-longer-than-its-database-column-gives-a-generic-error) · [R-50 brief](../briefs/R-50-text-longer-than-its-database-column-gives-a-gener.md)
<!-- /yay:links -->

## Problem
A merchant who types a long reason in Adjust points, or a long campaign or reward name, gets "An unexpected error occurred. Reference: …" on save and can't tell which field to shorten. The columns hold 500 and 191 characters (`LedgerTable.php:40`, `CampaignsTable.php:22`, `RewardsTable.php:21`), but neither the forms (`customer.schema.ts:161`, `campaign.schema.ts:259`, `reward.schema.ts:120`) nor the routes (`CustomerRouteArgs.php:44-49`, both name schemas) check a maximum, so WordPress refuses the insert and `exec_write()` answers 500.

Checked on 2026-12-28 on a local site with WordPress's own field check, nothing written:

| Value | Result |
|---|---|
| Reason of 500 plain, Vietnamese or emoji characters | fits |
| Reason of 501, any of the three | refused: "may be too long" |
| Campaign or reward name of 191 / 192, any of the three | fits / refused |
| `maxLength` 500 on the route arg, 500 characters plus one space | refused, though the brief says spaces don't count |
| The message a REST `maxLength` gives at the top | "Invalid parameter(s): note", without the limit |
| 191 emoji measured by JavaScript's `length`, which zod's `max()` uses | 382 |

The last three rule out the usual shortcuts on both sides. The full save through the browser was not run.

## Direction
**Check the cleaned value, on the server and in the form.** Size S, Lite and Pro alike, no stored data changes.

- **Server:** the controllers measure the text after it is cleaned, with `mb_strlen`, and refuse with a 400 that names the field and its limit. Adjust does it at the top of `adjust_points()`, beside the zero-points check. Campaigns do it in `create_item()` and `update_error()`, rewards in `name_error()`, each beside the existing "needs a name" check. The admin already shows such a message as it is (`getApiErrorMessage()`).
- **Campaign and reward editors:** the name rule in the two zod schemas also refuses more than 191, with the tier Name field's words: "Use 191 characters or fewer." It shows under the field, where "needs a name" shows today. The Free Rewards screen edits its one reward's name in a form of its own (`BuiltInRewardEditor.tsx`), so it needs the same rule there. Free has no campaign name field.
- **Adjust points dialog, single and bulk:** over 500, "Use 500 characters or fewer." shows under the reason and the submit button is off. This is one more key in `submitBlockers()`, the way R-56 added the points limit, so a bulk run never starts.
- **Counting in the form:** trimmed, and by character (`[...text].length`), so emoji count as the database counts them.
- **No `maxlength` on the inputs.** The browser would cut a pasted text without telling the merchant, which the brief rules out, and it counts most emoji as two.

Would change our mind: another caller that sends typed text to `LedgerService::adjust()`. Today only this route does.

## Discarded
- **`maxLength` on the route args:** it measures before trimming, and its message is "Invalid parameter(s): note" with no limit.
- **Turn the database refusal into a readable message in `exec_write()`:** covers every column at once, but WordPress's error text is translated and can also mean invalid characters, so the field and limit would be guesses.
- **Limit in the forms only:** a script would still get the generic error, which the brief rules out.

## Risks and edge cases
- Exactly 500 and exactly 191 must save, with spaces around them too.
- `sanitize_text_field()` stores a lone `<` as `&lt;`, so a 499-character reason with one passes the form and is refused by the server. The merchant still gets the clear message, as a toast.
- Some emoji (families, flags, skin tones) are several characters to the database, so fewer than 500 of those fit. The form counts them the same way.
- Duplicating a reward adds "(copy)" to its name (`reward-editor.form.ts:134`), so a copy of a very long name opens over the limit and shows the message on save.
- Existing names already fit, so pausing or editing an old campaign or reward is never blocked.
- Import keeps cutting notes to 500 (`ToolsImportRestController.php:120`), per the brief.
- The tier Name input has a `maxlength`, so a longer paste there is cut silently. Not part of this item.

## Open questions
None.
