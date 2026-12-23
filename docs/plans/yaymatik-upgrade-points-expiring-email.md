---
id: P-14
title: YayMatik: upgrade the Points expiring soon email to a workflow
status: done
from: P-13
roadmap: 
design:
type: feat
branch: feat/p-14-yaymatik-upgrade-the-points-expiring-soon-ema
pr:
editions: [pro, lite]
created: 2026-12-22
---
# P-14 YayMatik: upgrade the Points expiring soon email to a workflow

<!-- yay:links -->
[branch `feat/p-14-yaymatik-upgrade-the-points-expiring-soon-ema`](https://github.com/YayCommerce/YayLoyalty/tree/feat/p-14-yaymatik-upgrade-the-points-expiring-soon-ema) · [P-13](yaymatik-extension-points-tier-triggers-and-award.md)
<!-- /yay:links -->

## Goal
A merchant can move the WooCommerce "Points expiring soon" email (`PointsExpiringSoonEmail`) to a YayMatik workflow. The customer gets the reminder once: never twice, never zero times.

Done means:
- YayLoyalty declares the email as a YayMatik feature.
- The email skips its send while a workflow sends it in its place.
- The Emails settings page shows who sends it.

This closes P-13 Risk "Two emails for one event" (D4) for this email.

**Boundary:** YayMatik is read-only, as in P-13.

**Spec:** YayMatik `docs/extension-api.md` §7.1. **Reference code:** YayMatik `dev/example-extension/acme-rewards.php`, section 8 (`points_email_draft()`, `send_points_email()`), and the notice in `designer.php`. YayMatik PR #82 added the API to 1.1.0.

## Findings
1. **One place sees every send.** `LoyaltyEmail::send_prepared()` sets `$this->object` to the customer, then calls `is_enabled()`. WooCommerce passes that object to the filter `woocommerce_email_enabled_yayloyalty_points_expiring_soon`. A filter there is the last check before `send()`, as the spec asks.
2. **The other `is_enabled()` calls have no object.** `ExpiryReminders::is_email_enabled()` (the claim) and `EmailsHelper::to_row()` (the Emails page switch) call it with `$this->object` null. A filter that acts only when the object is a `WP_User` leaves both alone. The merchant's switch keeps its value.
3. **The trigger already fires either way.** `TriggerListeners::on_points_expiring()` listens to `Emails::POINTS_EXPIRING_SOON_ACTION`. The email listens to its `_notification` relay. Skipping the send does not change the fire.
4. **The claim already covers a hand-over.** A handed-over workflow is active and uses `yayloyalty_points_expiring`, so `is_claiming_reminders()` returns true (P-13 D5). This is true also when the merchant switched the WooCommerce email off.
5. **The email body is not a setting.** Only `subject`, `heading` and `additional_content` are WooCommerce settings. The body comes from the template, with `expiring_text`, `keep_text`, the points value and the CTA. The draft must rebuild the body from the same sentences as merge tags.
6. **No `expiry_date` fact.** The trigger has `points` and `days_left` only. `{expiry_date}` can't map 1:1 (O1).
7. **`Pro` in a string breaks the Lite zip** (P-13 Findings 1). New strings avoid the word.

## Approach
All new PHP goes in `includes/Integrations/YayMatik/` and is attached after `ok()`, as P-13 does it. Without YayMatik, nothing is hooked.

1. **Feature** in `Declarations.php`:
   ```php
   $module->feature( 'yayloyalty_points_expiring_email', [
       'label'        => __( 'Points expiring soon email', 'yayloyalty' ),
       'triggers'     => [ 'yayloyalty_points_expiring' ],
       'settings_url' => <the Emails settings page of the YayLoyalty admin>,
       'draft'        => [ $handover, 'points_expiring_draft' ],
       'ideas'        => [ 3 lines, below ],
   ] );
   ```
   Ideas:
   - "Add a coupon when many points are about to expire"
   - "Send a second reminder 2 days before they expire"
   - "Give your top tier a different message"
2. **Guard** (new `Handover.php`): it filters `woocommerce_email_enabled_yayloyalty_points_expiring_soon` and returns `false` only when:
   - the email object is a `WP_User`, so a send is in progress (Findings 1, 2), **and**
   - `\YayMatik\Extension\YayMatik::is_replaced( 'yayloyalty_points_expiring_email' )` is true.

   Any other case returns the value it got. If YayMatik is unsure, `is_replaced()` returns false, so YayLoyalty sends.
3. **Draft** (`Handover::points_expiring_draft()`): the chain is `trigger yayloyalty_points_expiring → send_email`, with no condition, so it emails every customer (spec rule 4). It uses the current settings:
   - `subject` and `heading`: the WooCommerce setting, else the class default, with the placeholders mapped.
   - `message`: the greeting, `expiring_text`, `keep_text` (only in inactivity mode), `{{ site.shop_button }}`, then `additional_content`. Each part is a merge-tag sentence.

   | Placeholder | Merge tag |
   |---|---|
   | `{site_title}` | `{{ site.name }}` |
   | `{points}` | `{{ trigger.points }}` |
   | `{points_label}` | the store's plural label, written into the text when the draft is made |
   | `{expiry_date}` | O1 |
   | greeting name | `{{ customer.first_name \| default: "there" }}` |
4. **Emails page:** `EmailsHelper::to_row()` adds `handover` to the Points expiring soon row. Without YayMatik, or with an older YayMatik, the value is `null`. Otherwise it is:
   - `{ replaced, workflows: [ { name, url, active } ], upgrade_url }`

   `EmailsTable` shows one line under that row:
   - "Sent by YayMatik: <workflow>" with a link, when it is replaced.
   - "Create with YayMatik", linking to `upgrade_url`, when it is not (Decided: YayWholesale's wording).

   If the workflow is off, the row says that YayLoyalty sends it again.
5. **Older YayMatik:** `Module::feature()` came in YayMatik PR #82, and the API is still 1.1.0. On an older build, a `method_exists( $module, 'feature' )` check skips steps 1–4 (D2).

## Decisions
- **D1 The guard is a filter, not an edit in `PointsExpiringSoonEmail`.** All YayMatik code stays in `includes/Integrations/YayMatik/`, and nothing is hooked without YayMatik.
- **D2 Feature only when `method_exists( $module, 'feature' )`.** A YayMatik 1.1.0 build from before PR #82 then still loads the rest of the module, and the email sends as today.
- **D3 Only this email in P-14.** The other customer emails (`PointsEarnedEmail`, `PointsExpiredEmail`, `PointsAdjustedEmail`) follow the same pattern in a later plan. "Points earned" also needs a decision about automation awards (P-13 D4).
- **D4 A skipped send is not counted against the weekly cap.** It never reaches `send_to_customer()`. The workflow's email is YayMatik's, outside YayLoyalty's throttle.

## Open
- **O1 `{expiry_date}`.**
  - a. **(Recommended)** Write "in {{ trigger.days_left }} days" in the draft. The trigger contract stays the same as the scaffold (P-13 "Contract, never changed").
  - b. Add a `date` fact `expires_at` to the trigger. This needs a YayMatik ask to update the scaffold.
- **O2 Activity log.** A skipped send fires no `POINTS_EXPIRING_SOON_SENT_ACTION`, so the customer drawer shows no "Expiry reminder sent".
  - a. **(Recommended)** Accept it. YayMatik's run history shows the send.
  - b. Log "Reminder sent by YayMatik" when the guard skips the send. But YayMatik has not sent it yet at that time, so the log can be wrong.
- **O3 `docs_url`.** Is there a YayLoyalty + YayMatik docs page? If not, leave the key out.
- **O4 `settings_url`.** Use the YayLoyalty Emails settings page (where step 4 shows the state), or the WooCommerce email screen. Recommended: the YayLoyalty page.

## Decided
- O1 a: `{expiry_date}` and the body say "in {{ trigger.days_left }} days"; the trigger contract is unchanged. Batch mode says "will expire, starting in … days", since a batch claim can span several dates.
- O2 a: a skipped send logs no activity row.
- O3: no `docs_url`; there is no YayLoyalty + YayMatik docs page yet.
- O4: `settings_url` is the YayLoyalty Emails page (`admin.php?page=yayloyalty#/settings/emails`).
- `Handover::state()` checks `is_callable( handover / upgrade_url )` rather than `class_exists` + `method_exists`: same result, one check.
- Emails page, as YayWholesale does it: `EmailsHelper::to_row()` applies `yayloyalty_email_row`, and `Handover` adds `handover` there, so `Helpers/` never names the integration. The SPA shows a dismissible banner above the table (`components/integrated/YayMatik/HandoverBanner.tsx`, `HandoverLine.tsx`): "Sent by YayMatik: <workflows>", "Its YayMatik workflow is off, so YayLoyalty sends it: <workflow>", or "Sent by YayLoyalty." + "Create with YayMatik". Dismissing hides it until the page reloads.

## Tasks
- [x] T1 `Handover`: the filter (Approach 2) and `points_expiring_draft()` (Approach 3), attached after `ok()` in `Declarations` — `includes/Integrations/YayMatik/Handover.php` (new), `includes/Integrations/YayMatik/Declarations.php`, `tests/php/unit/Integrations/YayMatik/HandoverTest.php` (new) [size: M] [risk: 3]
  - filter: replaced + `WP_User` → false; replaced + no object → unchanged; not replaced → unchanged; merchant switched it off → stays off
  - draft: default settings, custom subject/heading/additional content, batch and inactivity mode, every placeholder mapped, no "Pro" in any string
- [x] T2 Feature declaration with the `method_exists` check (D2) — `includes/Integrations/YayMatik/Declarations.php`, `tests/php/unit/Integrations/YayMatik/DeclarationsTest.php` [size: S] [after: T1]
- [x] T3 Emails page state: `handover` on the row, built only when `class_exists( '\YayMatik\Extension\YayMatik' )` and the method exists; the SPA line under the row — `includes/Helpers/EmailsHelper.php`, `apps/admin/src/lib/schema/emails.schema.ts`, `apps/admin/src/pages/settings/EmailsTable.tsx`, `tests/js/…` [size: M] [after: T2]
- [x] T4 Docs: `integrations.md` (the hand-over replaces the "turn the WooCommerce email off" note for this email), `architecture.md` (the filter) — `docs/knowledge/integrations.md`, `docs/knowledge/architecture.md` [size: S] [risk: 1]

## Verify
- `yayh test run unit --id=P-14`, `yayh test run integration --id=P-14`, `yayh test run js --id=P-14` → exit 0
- `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- `vendor/bin/phpcs includes/Integrations/YayMatik includes/Helpers/EmailsHelper.php` → exit 0
- Integration: expiry due, workflow handed over → the reminder is claimed, `yayloyalty_points_expiring` fires once, no WooCommerce mail is sent (`pre_wp_mail` spy). Workflow turned off → the next due reminder sends the WooCommerce mail.
- `wp yaymatik extension check yayloyalty` → no problem.
- Both zips (Pro, then Lite) through `validate-build.php` → no FAIL.
- Browser, on a site with YayMatik `develop` (PR #82 included):
  1. YayLoyalty › Settings › Emails → "Create with YayMatik" on Points expiring soon.
  2. The draft opens with the converted subject, heading and body, and the ideas banner.
  3. Activate → "Send “Points expiring soon email” from this workflow only" is checked → Activate.
  4. Make a reminder due (`ExpiryRunner` via `wp eval`) → one email, from the workflow. The Emails page shows "Sent by YayMatik: <workflow>".
  5. Overview › Give back to YayLoyalty → the next reminder sends both emails.
  6. Deactivate → the next reminder sends only the WooCommerce email.

## Risks
- **The look changes.** The workflow email uses YayMatik's layout, not the YayLoyalty / YayMail design.
- **No activity row** for reminders a workflow sends (O2a).
- **A workflow with a condition before the email:** customers who don't match get no reminder. YayMatik's Activate dialog warns about this. The draft has no condition.
- **YayMatik before PR #82:** no feature and no state on the Emails page. Both emails still send, as today (D2).
