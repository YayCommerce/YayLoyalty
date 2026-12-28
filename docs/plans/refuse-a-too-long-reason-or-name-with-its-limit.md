---
id: P-49
title: Refuse a too-long reason or name with its limit
status: done
from: BS-38
roadmap: R-50
design:
picture: skipped brief R-50 covers it
mockup:
type: fix
branch: fix/p-49-refuse-a-too-long-reason-or-name-with-its-lim
pr: 363
editions: [pro, lite]
created: 2026-12-28
---
# P-49 Refuse a too-long reason or name with its limit

<!-- yay:links -->
[BS-38](../brainstorms/2026-12-28-a-too-long-reason-or-name-is-refused-by-its-cleane.md) · [R-50](../roadmap/v1.1.2.md#r-50-text-longer-than-its-database-column-gives-a-generic-error) · [R-50 brief](../briefs/R-50-text-longer-than-its-database-column-gives-a-gener.md)
<!-- /yay:links -->

## Goal
A merchant who types too long a reason or name is told which field and what the limit is, instead of "An unexpected error occurred" ([R-50 brief](../briefs/R-50-text-longer-than-its-database-column-gives-a-gener.md)). Same in Free and Pro, wherever these fields appear. Done means:
- A reason over 500 characters, or a campaign or reward name over 191, is stopped in the form with "Use … characters or fewer."
- Exactly 500 and exactly 191 save, with spaces around them too.
- A 500-character Vietnamese reason saves and shows in full in the customer's activity.
- The same values sent without the form are refused with a message naming the field and its limit.

## Decisions
- **Limits 500 and 191, counted in characters after trimming; form wording "Use … characters or fewer."** (brief R-50).
- **Check the cleaned value on the server and in the form; no `maxLength` on the REST args and no `maxlength` on the inputs** (BS-38): the first counts outer spaces and hides the limit from the message, the second cuts a paste silently.
- **Server messages** (developer), 400 through `error_invalid_arguments()`: "The reason can have up to %s characters.", "The campaign name can have up to %s characters.", "The reward name can have up to %s characters."
- **When the form speaks** (BS-38): names in the two Pro editors on save, like "needs a name"; the reason as it is typed, with the submit button off, like R-56's points limit. No extra footer hint, since the message sits under the field. The Free Rewards screen has its own name field, not the Pro editor's: it shows the message as the name is typed and turns Save off, as it does for an empty name (developer).
- **One place for each limit** (developer): `LedgerEntry::NOTE_MAX`, `Campaign::NAME_MAX`, `Reward::NAME_MAX`, next to the existing `Tier::NAME_MAX`. Import's private 500 reads the first one.
- **Every "In the browser" check below is run live, with a screenshot and a database read where something is saved** (the user, 2026-12-28). Reading the code or a passing test doesn't count; one that can't be run is reported as not verified.

**Keeps working:** Import still cuts a note to 500; stored rows are untouched; an update that sends no name is not checked for one.

**Not in this plan:** the customer note's 120 limit and the order grant's 200, which already have one; the tier Name field.

## Tasks
- [x] T1 Refuse a reason over the limit in `adjust_points()`, beside the zero-points check, measured with `mb_strlen` on the cleaned note; add `LedgerEntry::NOTE_MAX` and use it in Import instead of its private constant. Integration tests — `includes/Models/LedgerEntry.php`, `includes/Controllers/CustomerRestController.php`, `includes/Controllers/ToolsImportRestController.php`, `tests/php/integration/Controllers/CustomerRestControllerTest.php` [size: S]
- [x] T2 Refuse a campaign or reward name over the limit on create and update, after `Text::name()`: one `name_error()` in the campaign controller that `create_item()` and `update_error()` both call and that also takes over "needs a name", and the existing `name_error()` in the reward one. Integration tests — `includes/Models/Campaign.php`, `includes/Models/Reward.php`, `includes/Controllers/CampaignRestController.php`, `includes/Controllers/RewardRestController.php`, `tests/php/integration/Controllers/CampaignRestControllerTest.php`, `tests/php/integration/Controllers/RewardRestControllerTest.php` [size: S]
- [x] T3 Add `isOverCharacterLimit(text, max)`, which trims and counts code points, and `characterLimitError(max)`; export `CAMPAIGN_NAME_MAX` and `REWARD_NAME_MAX` beside their schemas; add the rule to `name` in `campaignUpdateInputSchema` and `rewardFieldsSchema`, which both editors validate with. JS tests — `apps/admin/src/lib/helpers/text.helper.ts` (new), `apps/admin/src/lib/schema/campaign.schema.ts`, `apps/admin/src/lib/schema/reward.schema.ts`, `tests/js/lib/schema/name-limit.test.ts` (new) [size: S]
- [x] T4 Free Rewards screen: a name over `REWARD_NAME_MAX` shows the limit under the field and turns Save off, beside the empty-name rule. JS test — `apps/admin/src/pages/rewards/BuiltInRewardEditor.tsx`, `tests/js/pages/rewards/built-in-reward-name-limit.test.tsx` (new) [size: S] [after: T3]
- [x] T5 Show the limit under the reason and block the submit: a `reason_limit` key in `submitBlockers()`, the same rule on `note` in `adjustPointsSchema`, and a `FieldError` tied to the textarea with `aria-invalid` and `aria-describedby`, as the amount field does. JS tests — `apps/admin/src/lib/schema/customer.schema.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.form-state.ts`, `apps/admin/src/pages/customers/components/adjust-points/AdjustPointsReasonField.tsx`, `tests/js/pages/customers/adjust-reason-limit.test.tsx` (new) [size: S] [after: T3]
- [x] T6 Keep long text on the screen, found in the browser: a long name no longer stretches the Pro reward dialog, which pushed the message out of view, and a long reason without spaces wraps in the customer's activity — `apps/admin/src/pro/rewards/editor/RewardEditorModal.tsx`, `apps/admin/src/pro/rewards/editor/RewardEditor.tsx`, `apps/admin/src/pages/customers/drawer/tabs/DrawerTimeline.tsx` [size: S]
- [x] T7 Document the new helper, the limit constants and the tests — `docs/knowledge/helpers.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- ✅ Adjust with a 501-character reason: 400, the message names the reason and 500, and no ledger row is written. 500 characters, plain, Vietnamese, emoji, and with spaces around them: saved whole (integration) — proof: `yayh test run integration` → passed
- ✅ After a 500-character Vietnamese reason, the customer's activity entry holds all 500 characters (integration) — proof: `yayh test run integration` → passed
- ✅ Create and rename a campaign and a reward with 192 characters: 400, the message names the field and 191, nothing changes. 191 characters, emoji included: saved whole (integration) — proof: `yayh test run integration` → passed
- ✅ An update without a name, such as a pause, still saves (integration) — proof: `yayh test run integration` → passed
- ✅ Both name rules: 191 letters, 191 emoji and 191 letters with spaces around them pass; 192 give "Use 191 characters or fewer."; an empty name still says it needs one (js) — proof: `yayh test run js` → passed
- ✅ Free Rewards screen: 192 characters show "Use 191 characters or fewer." and Save can't be clicked; 191 emoji save (js) — proof: `yayh test run js` → passed
- ✅ `submitBlockers()`: 501 characters give `reason_limit`; 500, 500 emoji and 500 with spaces around them give nothing. The reason field shows "Use 500 characters or fewer." only over the limit (js) — proof: `yayh test run js` → passed
- ✅ The flows this touches still pass: `@flow-customer-adjust-points`, `@flow-reward-editor`, `@flow-campaign-condition-match`, `@smoke` (e2e) — proof: `yayh e2e run --grep …` → 11 passed
- ✅ In the browser, before the change: a 501-character reason and a 192-character name each give the generic error (the "before" shots) — proof: `before.cjs` in Chromium on the old build → "An unexpected error occurred. Reference: …" for all three
- ✅ In the browser, Customers → a customer → Adjust points: paste 501 characters and nothing is cut, the message shows under the reason and the button is off; delete one and the message goes and the button is back; save, and the whole text shows in the Activity tab — proof: live script on Pro → 501 kept, message and button as written, whole text in the Activity tab
- ✅ In the browser, the same dialog: 500 Vietnamese characters, 500 emoji, and 500 characters with spaces around them each save, and the text is whole in the Activity tab and in the database — proof: live script and a database read on Pro and Free → each saved and shown whole
- ✅ In the browser, the same dialog: with the reason over the limit, picking a quick reason clears the message; an empty reason still asks for one; closing and reopening the dialog shows no old message — proof: live script on Pro and Free → as written
- ✅ In the browser, Customers → select two customers → Adjust points: 501 characters block the button and no request is sent; 500 save for both — proof: live script on Pro (Free has no bulk selection) → no adjust request at 501; two rows of 500
- ✅ In the browser, Pro, Campaigns and Rewards, create and edit: a 192-character name shows the message under the field on save, the other fields keep their values and no request is sent; shortening it clears the message; 191 saves and is whole after a reload, also with 191 emoji — proof: live script and a database read on Pro → as written, Save as draft stopped too
- ✅ In the browser, Pro: Rewards → Duplicate a reward with a 191-character name: saving shows the message, and a shorter name saves — proof: live script on Pro → "(copy)" name stopped with the message on the screen; the shorter one saved
- ✅ In the browser, Free build: Rewards → Name with 192 characters shows the message and Save is off; Cancel brings the old name back; 191 saves. Customers → Adjust points stops a 501-character reason — proof: live script on a copy without `includes/Pro` → as written
- ✅ In the browser, at 375px wide: the message and a 500-character reason wrap inside the dialog and the Activity tab, and add no horizontal scroll (the quick reasons already overflow the dialog by 33px before this plan: BL-94) — proof: screenshots at 375px → both wrap; the dialog body is 374px wide in 341px before and after
- ✅ In the browser, a request sent from the page without the form, with 501 and 192 characters: 400 with the field and its limit, and nothing is written — proof: requests sent from the page → 400 with the field and limit, no row written, names unchanged

## Risks
- A form that counts differently from the server would block a valid text or let a bad one through to a toast. Both sides trim, count a run of spaces or line breaks as one, and count code points. One known gap: `sanitize_text_field()` stores a lone `<` as `&lt;`, so a reason near 500 with one is refused by the server, with the clear message; a bulk run of one reports every customer as failed, and nothing is written.
- A script that relied on the 500 answer now gets a 400. Nothing was saved in either case.
- No stored data changes, so reverting the commits is a full rollback.
