---
id: P-57
title: YayMatik: earn source fact, referral triggers and four templates
status: ready
from: BS-45
roadmap: 
design:
picture: confirmed 2026-12-25
mockup:
type: feat
branch: feat/p-57-yaymatik-earn-source-and-referral-triggers
pr: 354
editions: [pro, lite]
created: 2026-12-25
---
# P-57 YayMatik: earn source fact, referral triggers and four templates

<!-- yay:links -->
[BS-45](../brainstorms/2026-12-25-yaymatik-more-triggers-and-templates-earn-source-r.md) · [P-13](yaymatik-extension-points-tier-triggers-and-award.md) · [P-14](yaymatik-upgrade-points-expiring-email.md)
<!-- /yay:links -->

## Goal
In YayMatik, a merchant can build workflows that know why a customer earned points, react to the referral program, and start from four new YayLoyalty templates.

Done means:
- "Customer earned points" has a `source` fact (Order, Sign-up, Review, Social, Referral, Birthday…). A condition on it picks one action.
- Two new triggers (PRO) run for the advocate: "Referred friend signed up" and "Referral points rewarded". Each has the friend's first name.
- Four new templates: "Points earned for an action", "Birthday coupon", "Your friend joined" and "Referral reward".
- Every existing id, key, label and template is unchanged (P-13 contract). Workflows built on them keep running.

**Boundary:** YayMatik is read-only, as in P-13 and P-14. What it must accept goes under YayMatik asks.

## Decisions
- **D1 `source` on the existing trigger** (the user, BS-45). It is added to `yayloyalty_points_earned`, not to a new trigger. Fallback, only if YayMatik refuses: a new trigger `yayloyalty_points_earned_for`.
- **D2 Both referral triggers run for the advocate** (the user, BS-45). Names: "Referred friend signed up" (`yayloyalty_referred_friend_signed_up`), "Referral points rewarded" (`yayloyalty_referral_points_rewarded`).
- **D3 The friend never reaches the run** (owner, 2026-12-25, from review; was `friend_first_name`, BS-45). YayMatik's API allows no personal data in facts but an email, since a name would escape the friend's data erase; the templates say "a friend".
- **D4 If/else, no `switch`** (the user, BS-45). "Points earned for an action" chains `condition` steps through `otherwise`.
- **D5 Lite stays free of Pro (Hard rule 1)** (developer). Lite reads referral data only through two Lite-named seams that Pro answers:
  - `yayloyalty_referral_created` gets a third argument, the advocate's user id. Pro already fires it; adding an argument breaks no listener.
  - New filter `yayloyalty_referral_program_live` ( false ): Pro returns `ReferralSettings::get()['enabled']`.
- **D6 Setup issues** (developer, as P-13 D1). Both referral triggers register in both editions. Not Pro: "Needs YayLoyalty PRO with the referral program turned on." Pro with the loyalty program off: "Turn on the loyalty program in YayLoyalty to use this trigger." With the referral program off: "Turn on the referral program in YayLoyalty to use this trigger." Descriptions end with " (YayLoyalty PRO)".
- **D7 Source options** (developer; narrowed by D16). The enum lists the sources that start the trigger: order, signup, review, social, milestone, renewal. Their labels are written in `Adapter`. A source missing from the list still passes as its raw value.
- **D9 The Pro filter lives in `ReferralAttribution`** (developer, while building T1), so `YayLoyaltyPro::boot()` is unchanged.
- **D10 Birthday coupon starts from its own trigger** (owner, 2026-12-25, from review; was a condition on Customer earned points). "Customer got birthday points" (`yayloyalty_birthday_points`, PRO) fires beside Customer earned points for a birthday row and is in no hand-over feature, so YayMatik never offers Birthday coupon the Points earned email, which it would send for birthdays only (extension API §7.1 rule 4).
- **D11 "Points earned" can move to a workflow** (owner, 2026-12-25, while building). A second P-14 feature, `yayloyalty_points_earned_email` on the points earned trigger: an active workflow from Points balance email or Points earned for an action that the merchant hands it over to stops YayLoyalty's Points earned email. `Handover` takes both emails; the earned send's object is its `LedgerEntry`. The "Create with YayMatik" draft is the simplest: points earned → the email from its settings.
- **D12 A workflow standing in for "Points earned" emails only what the email would** (owner, 2026-12-25, from review; its template conditions replaced by D16, the staff grant kept). The trigger still fired for every award, but the hand-over draft, "Points balance email" and the last branch of "Points earned for an action" first checked source was not birthday and not automation (`Handover::earned_email_condition()`). A staff grant starts the trigger only with notify ticked: the listener skips a row with an `actor_id`, and the grant endpoint fires `yayloyalty_order_points_granted` ( entry, notify ). The draft is no longer trigger → email alone; the email's refund and weekly-cap checks stay unmatched. By the letter of §7.1 rule 4 these templates narrow; the rows they skip are the ones the email never sends, so no customer loses an email. To confirm with the YayMatik team.
- **D13 A referral payout's email can move to "Referral reward"** (owner, 2026-12-25, from review). Feature `yayloyalty_referral_reward_email` on the referral points rewarded trigger, no draft. While it is held, the Points earned email skips a referral payout's row only. Not automatic on an active referral workflow: handing over is the owner's choice in YayMatik. Since D16 the earned feature never covers a referral payout.
- **D14 The weekly email limit covers a workflow's sends** (owner, 2026-12-28; was "said, not applied", BL-98). YayMatik asks `yaymatik_email_hold` before an email step sends and fires `yaymatik_email_sent` after, with the features the workflow holds; `Handover` holds a capped feature's send at the limit and counts every held feature's send. The Emails page note and `capped` are gone. Needs the YayMatik change in A2.
- **D15 Referral copy and advocates** (owner, 2026-12-25, from review). "Your friend joined" promises points "once their first qualifying order is confirmed" (hold days, minimum order, a reward limit). "Referred friend signed up" starts only for an advocate `ProgramGate` would pay: program on, not opted out, no excluded role; a daily limit doesn't stop it, since the payout comes later.
- **D16 "Customer earned points" is for an action only** (owner, 2026-12-25, from code review). It starts for order, signup, review, social, milestone and renewal; birthday and referral awards start only their own triggers and a workflow's award (automation) starts none, so no "Points from a workflow" trigger. The draft and both templates go back to trigger → email, every branch emailing (§7.1 rule 4). An order's milestones start it once with their total (`yayloyalty_milestones_awarded`), as the email sends one. "Referred friend signed up" skips an advocate at the referral reward limit (`yayloyalty_referral_advocate_capped`).
- **D17 "Birthday points" can move to a workflow** (owner, 2026-12-28; replaces P-14 D3 for this email). Feature `yayloyalty_birthday_points_email` on "Customer got birthday points", with a draft (`points_birthday_draft()`: trigger → the email from its settings, as Points earned's). Birthday coupon (coupon → email, no branch) overlaps it, so a merchant running it hands the email over and the customer gets one birthday email, not two. Named by its email id, so Lite never names the Pro class. This feature and the referral one are declared only on PRO; the birthday trigger's setup issue also checks the loyalty program and a live birthday campaign (from code review). Who sends referral payouts shows in the Referral page's dialog (D18), not on the Emails page.
- **D18 Referral workflows on the Referral page** (owner, 2026-12-28). An "Improve with YayMatik" button beside the Referral tabs opens a dialog: Referral reward (who sends the payout email, an active workflow on the trigger that wasn't handed it, or its template) and Your friend joined (an active workflow uses the trigger, or its template). Data from `Handover::add_referral_workflows()` in the localized admin data; hidden without YayMatik. The referral program's own state stays out: Activate already refuses it. The Tiers page has the same button (page header) with Tier reward coupon only (`Handover::add_tier_workflows()`); the dialog is shared in `components/integrated/YayMatik/`, the Pro dialogs live in `src/pro/integrated/YayMatik/` (Hard rule 2).
- **D8 "Referral points rewarded"** (developer). It starts from the advocate's EARN row with source `referral` and reference type `referral`, which `on_ledger_recorded()` already sees. Since D16 "Customer earned points" doesn't fire for it.

**Keeps working:** the three P-13 triggers, the action and the four templates (Points balance email gains D12's check); `yayloyalty_referral_created`'s first two arguments; the P-14 hand-over.

**Not in this plan:** Referral sent (BL-5), points for photos, an anniversary coupon, and handing "Birthday points" over to a workflow (P-14 D3).

## Picture
from BS-45

| Trigger | |
|---|---|
| Customer earned points (`points`, + `source`) | exists, fact new |
| Customer reached a tier (PRO), Points expiring soon | exist |
| Customer got birthday points (PRO): `points` | new (D10) |
| Referred friend signed up (PRO): advocate | new |
| Referral points rewarded (PRO): advocate; `points` | new |

| Template | |
|---|---|
| Points balance email, Tier reward coupon, Points expiring reminder, Points waiting win-back | exist, unchanged |
| Points earned for an action: if/else on `trigger.source` (Order / Review / Sign-up / Social / else), an email on each branch | new |
| Birthday coupon: Customer got birthday points → generate coupon → email | new |
| Your friend joined: Referred friend signed up → email the advocate | new |
| Referral reward: Referral points rewarded → generate coupon → email the advocate | new |

## Tasks
- [x] T1 Pro seams: `ReferralAttribution` passes the advocate id as a third argument of `yayloyalty_referral_created`, and its `register()` answers `yayloyalty_referral_friend_user_id` (the referral's friend, the value it got when there is none) and `yayloyalty_referral_program_live` — `includes/Pro/Referrals/ReferralAttribution.php` [size: S] [risk: 2]
- [x] T2 Listeners: `source` added to the points earned payload; `on_ledger_recorded()` also fires `yayloyalty_referral_points_rewarded` for a referral EARN row; new `on_referral_created()` fires `yayloyalty_referred_friend_signed_up` for the advocate; `friend_first_name` read through `get_userdata()` — `includes/Integrations/YayMatik/TriggerListeners.php`, `tests/php/unit/Integrations/YayMatik/TriggerListenersTest.php` [size: M] [after: T1] [risk: 3]
- [x] T3 Declarations: the `source` fact with `Adapter::source_options()`; the two referral triggers with `Adapter::referral_setup_issue()`; the four templates — `includes/Integrations/YayMatik/Declarations.php`, `includes/Integrations/YayMatik/Adapter.php`, `tests/php/unit/Integrations/YayMatik/DeclarationsTest.php`, `tests/php/unit/Integrations/YayMatik/AdapterTest.php` [size: M] [after: T2]
- [x] T4 Docs: `integrations.md` (the triggers, facts, templates and seams), `helpers.md` (the two filters, the action's new argument) — `docs/knowledge/integrations.md`, `docs/knowledge/helpers.md` [size: S]
- [x] T5 Hand-over of the Points earned email (D11): `Handover` keyed by email id, `is_replaced()` and `state()` take the feature, `points_earned_draft()`; the feature declared next to the expiring one; the template's "turn the email off" sentence dropped — `includes/Integrations/YayMatik/Handover.php`, `includes/Integrations/YayMatik/Declarations.php`, `tests/php/unit/Integrations/YayMatik/HandoverTest.php`, `tests/php/unit/Integrations/YayMatik/DeclarationsTest.php` [size: S] [after: T3]
- [x] T6 Match the email's skips (D12): `Handover::earned_email_condition()` in the draft and both templates; `TriggerListeners::on_order_points_granted()`; the grant endpoint's action — `includes/Integrations/YayMatik/Handover.php`, `includes/Integrations/YayMatik/Declarations.php`, `includes/Integrations/YayMatik/TriggerListeners.php`, `includes/Controllers/OrderPointsRestController.php`, `tests/php/unit/Integrations/YayMatik/` [size: S] [after: T5]
- [x] T7 Review fixes (D3, D10, D13–D15): the friend's name dropped with its filter; the birthday trigger and Birthday coupon on it; `yayloyalty_referral_reward_email`; `capped` and the banner note; the referral copy; `TriggerListeners::can_earn()` and the loyalty program in `referral_setup_issue()` — `includes/Integrations/YayMatik/`, `includes/Pro/Referrals/ReferralAttribution.php`, `includes/Engine/Emails/LoyaltyEmail.php`, `apps/admin/src/components/integrated/YayMatik/`, `tests/php/unit/Integrations/YayMatik/`, `tests/js/components/integrated/YayMatik/` [size: M] [after: T6]
- [x] T11 Referral page dialog (D18): `Handover::add_referral_workflows()`, `ReferralWorkflowsDialog`, `toReferralWorkflowLines()` — `includes/Integrations/YayMatik/Handover.php`, `apps/admin/src/pro/referral/`, `apps/admin/src/types/localize.type.ts`, `tests/php/unit/Integrations/YayMatik/HandoverTest.php`, `tests/js/pro/referral/referral-workflows.test.ts` [size: S] [after: T10]
- [x] T10 Birthday points hand-over (D17): the feature, the email id and its trigger in `Handover`, the cap, `points_birthday_draft()` — `includes/Integrations/YayMatik/Handover.php`, `includes/Integrations/YayMatik/Declarations.php`, `tests/php/unit/Integrations/YayMatik/` [size: S] [after: T9]
- [x] T9 Weekly limit on workflow sends (D14): `Handover::hold_capped_send()` and `count_send()`, `capped` dropped from the hand-over state and the banner — `includes/Integrations/YayMatik/Handover.php`, `apps/admin/src/components/integrated/YayMatik/`, `apps/admin/src/lib/schema/emails.schema.ts`, `tests/php/unit/Integrations/YayMatik/HandoverTest.php`, `tests/js/components/integrated/YayMatik/` [size: S] [after: T8]
- [x] T8 Action-only points earned (D16): the own-trigger sources left out, milestones once per order, `Handover::earned_email_condition()` removed, the referral payout skipped only by its feature, the advocate cap filter — `includes/Integrations/YayMatik/`, `includes/Engine/Emails/`, `includes/Repositories/LedgerRepository.php`, `includes/Pro/Referrals/ReferralAttribution.php`, `tests/php/unit/Integrations/YayMatik/` [size: M] [after: T7]

## Verify
- `yayh test run unit --id=P-57` → exit 0
- Points earned's payload carries the row's source and starts for none of birthday, referral or automation; a referral EARN row fires Referral points rewarded; a birthday row fires Customer got birthday points; an order's milestones start Points earned once with their total; a referral created fires Referred friend signed up for an advocate who can earn and not for one opted out, excluded, at the reward limit or with the program paused; no payload carries the friend (unit)
- The `source` fact lists the six action sources with labels; the referral triggers' setup issue reads per edition and program state; every P-13 id, key and label is unchanged; every branch of Points earned for an action ends in `send_email`; no string has the word "Pro" outside "PRO" (unit)
- While a workflow holds `yayloyalty_points_earned_email`, the Points earned email skips a send of an award and keeps the merchant's switch otherwise; the expiring email is unaffected; the earned row on the Emails page carries `handover`; the draft is trigger → email with the merchant's text as merge tags (unit)
- The Birthday points email is skipped while `yayloyalty_birthday_points_email` is held and not while only the earned feature is; its draft is trigger → email with the merchant's text as merge tags (unit)
- A referral payout's Points earned email is skipped while `yayloyalty_referral_reward_email` is held, also when the earned feature is, and an order award's is not; a workflow holding Points earned or the referral payout is held at the weekly limit and every held feature's send is counted (unit)
- The draft and "Points balance email" are trigger → email; a staff grant starts the trigger once with notify and never without (unit)
- `vendor/bin/phpcs includes/Integrations/YayMatik includes/Pro/Referrals/ReferralAttribution.php` → exit 0
- `wp yaymatik extension check yayloyalty` on a site with YayMatik `develop` → no problem: the four templates pass YayMatik's own checks, the nested conditions included (manual)
- Both zips (Pro, then Lite) through `validate-build.php` → no FAIL: Lite names no Pro class (manual)
- Pro site, referral program live: a friend signs up from an advocate's link → one run of a "Your friend joined" workflow for the advocate; the payout after the hold → one run of "Referral reward" (manual)
- Lite site: the step picker shows both referral triggers with "(YayLoyalty PRO)"; Activate is refused with the setup issue (manual)

## YayMatik asks
- **A1** Accept the `source` fact on `yayloyalty_points_earned`, and add it, the three new triggers, the two new features and the four templates to the scaffold (`dev/ecosystem/yayloyalty/YayLoyalty_YayMatik.php`), so the scaffold and the plugin stay the same.
- **A2** Ship hooks `yaymatik_email_hold` ( reason, send ) and `yaymatik_email_sent` ( send ), `send` carrying `to`, `audience`, `workflow_id`, `features`, `mark` (`EmailDelivery::deliver()`, `Handovers::held_by()`, `Scope::workflow_id()`). In YayMatik PR #118.

## Risks
- **Two emails for one event.** Points earned is handed over (D11), a referral payout's too (D13), Birthday points too (D17). Two active workflows on one trigger still both email.
- **A third argument on a Pro action.** A listener registered with fewer accepted arguments still gets the first two.
- **Busy jobs.** The referral runner pays in daily batches of 100. YayMatik's ceiling (1,000 runs in 60 seconds) is far off.
- **Rollback:** no table, option or setting is added. Revert the commits. Workflows already made from the new triggers or templates then show YayMatik's "step no longer registered" state and stop sending. Nothing is stored.
