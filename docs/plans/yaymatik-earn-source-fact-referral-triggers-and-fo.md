---
id: P-15
title: YayMatik: earn source fact, referral triggers and four templates
status: ready
from: BS-9
roadmap: 
design:
picture: confirmed 2026-12-25
mockup:
type: feat
branch: feat/p-15-yaymatik-earn-source-fact-referral-triggers-a
pr:
editions: [pro, lite]
created: 2026-12-25
---
# P-15 YayMatik: earn source fact, referral triggers and four templates

<!-- yay:links -->
[BS-9](../brainstorms/2026-12-25-yaymatik-more-triggers-and-templates-earn-source-r.md) · [P-13](yaymatik-extension-points-tier-triggers-and-award.md) · [P-14](yaymatik-upgrade-points-expiring-email.md)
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
- **D1 `source` on the existing trigger** (the user, BS-9). It is added to `yayloyalty_points_earned`, not to a new trigger. Fallback, only if YayMatik refuses: a new trigger `yayloyalty_points_earned_for`.
- **D2 Both referral triggers run for the advocate** (the user, BS-9). Names: "Referred friend signed up" (`yayloyalty_referred_friend_signed_up`), "Referral points rewarded" (`yayloyalty_referral_points_rewarded`).
- **D3 The friend shows only as `friend_first_name`** (the user, BS-9). It is empty when the friend has none. Never their email.
- **D4 If/else, no `switch`** (the user, BS-9). "Points earned for an action" chains `condition` steps through `otherwise`.
- **D5 Lite stays free of Pro (Hard rule 1)** (developer). Lite reads referral data only through two Lite-named seams that Pro answers:
  - `yayloyalty_referral_created` gets a third argument, the advocate's user id. Pro already fires it; adding an argument breaks no listener.
  - New filter `yayloyalty_referral_friend_user_id` ( 0, referral id ): Pro returns the referral's friend.
  - New filter `yayloyalty_referral_program_live` ( false ): Pro returns `ReferralSettings::get()['enabled']`.
- **D6 Setup issues** (developer, as P-13 D1). Both referral triggers register in both editions. Not Pro: "Needs YayLoyalty PRO with the referral program turned on." Pro with the program off: "Turn on the referral program in YayLoyalty to use this trigger." Descriptions end with " (YayLoyalty PRO)".
- **D7 Source options** (developer). The enum lists the sources that start the trigger: order, signup, review, social, referral, birthday, milestone, renewal, automation. Their labels are written in `Adapter`. A source missing from the list still passes as its raw value.
- **D9 The Pro filters live in `ReferralAttribution`** (developer, while building T1): it already holds the referral repository, so `YayLoyaltyPro::boot()` is unchanged.
- **D10 Birthday coupon has no `otherwise`** (developer): points from another source do nothing. The "email on every branch" rule binds only a hand-over draft.
- **D11 "Points earned" can move to a workflow** (owner, 2026-12-25, while building). A second P-14 feature, `yayloyalty_points_earned_email` on the points earned trigger: an active workflow from Points balance email or Points earned for an action that the merchant hands it over to stops YayLoyalty's Points earned email. `Handover` takes both emails; the earned send's object is its `LedgerEntry`. The "Create with YayMatik" draft is the simplest: points earned → the email from its settings.
- **D12 A workflow standing in for "Points earned" emails only what the email would** (owner, 2026-12-25, from review). The trigger still fires for every award, but the hand-over draft, "Points balance email" and the last branch of "Points earned for an action" first check source is not birthday and not automation (`Handover::earned_email_condition()`). A staff grant starts the trigger only with notify ticked: the listener skips a row with an `actor_id`, and the grant endpoint fires `yayloyalty_order_points_granted` ( entry, notify ). The draft is no longer trigger → email alone; the email's refund and weekly-cap checks stay unmatched.
- **D8 "Referral points rewarded"** (developer). It starts from the advocate's EARN row with source `referral` and reference type `referral`, which `on_ledger_recorded()` already sees. "Customer earned points" still fires for the same row, with source Referral.

**Keeps working:** the three P-13 triggers, the action and the four templates, word for word; `yayloyalty_referral_created`'s first two arguments; the P-14 hand-over.

**Not in this plan:** Referral sent (BL-5), points for photos, an anniversary coupon, and handing "Birthday points" over to a workflow (P-14 D3).

## Picture
from BS-9

| Trigger | |
|---|---|
| Customer earned points (`points`, + `source`) | exists, fact new |
| Customer reached a tier (PRO), Points expiring soon | exist |
| Referred friend signed up (PRO): advocate; `friend_first_name` | new |
| Referral points rewarded (PRO): advocate; `points`, `friend_first_name` | new |

| Template | |
|---|---|
| Points balance email, Tier reward coupon, Points expiring reminder, Points waiting win-back | exist, unchanged |
| Points earned for an action: if/else on `trigger.source` (Order / Review / Sign-up / Social / else), an email on each branch | new |
| Birthday coupon: points earned, source Birthday → generate coupon → email | new |
| Your friend joined: Referred friend signed up → email the advocate | new |
| Referral reward: Referral points rewarded → generate coupon → email the advocate | new |

## Tasks
- [x] T1 Pro seams: `ReferralAttribution` passes the advocate id as a third argument of `yayloyalty_referral_created`, and its `register()` answers `yayloyalty_referral_friend_user_id` (the referral's friend, the value it got when there is none) and `yayloyalty_referral_program_live` — `includes/Pro/Referrals/ReferralAttribution.php` [size: S] [risk: 2]
- [x] T2 Listeners: `source` added to the points earned payload; `on_ledger_recorded()` also fires `yayloyalty_referral_points_rewarded` for a referral EARN row; new `on_referral_created()` fires `yayloyalty_referred_friend_signed_up` for the advocate; `friend_first_name` read through `get_userdata()` — `includes/Integrations/YayMatik/TriggerListeners.php`, `tests/php/unit/Integrations/YayMatik/TriggerListenersTest.php` [size: M] [after: T1] [risk: 3]
- [x] T3 Declarations: the `source` fact with `Adapter::source_options()`; the two referral triggers with `Adapter::referral_setup_issue()`; the four templates — `includes/Integrations/YayMatik/Declarations.php`, `includes/Integrations/YayMatik/Adapter.php`, `tests/php/unit/Integrations/YayMatik/DeclarationsTest.php`, `tests/php/unit/Integrations/YayMatik/AdapterTest.php` [size: M] [after: T2]
- [x] T4 Docs: `integrations.md` (the triggers, facts, templates and seams), `helpers.md` (the two filters, the action's new argument) — `docs/knowledge/integrations.md`, `docs/knowledge/helpers.md` [size: S]
- [x] T5 Hand-over of the Points earned email (D11): `Handover` keyed by email id, `is_replaced()` and `state()` take the feature, `points_earned_draft()`; the feature declared next to the expiring one; the template's "turn the email off" sentence dropped — `includes/Integrations/YayMatik/Handover.php`, `includes/Integrations/YayMatik/Declarations.php`, `tests/php/unit/Integrations/YayMatik/HandoverTest.php`, `tests/php/unit/Integrations/YayMatik/DeclarationsTest.php` [size: S] [after: T3]
- [x] T6 Match the email's skips (D12): `Handover::earned_email_condition()` in the draft and both templates; `TriggerListeners::on_order_points_granted()`; the grant endpoint's action — `includes/Integrations/YayMatik/Handover.php`, `includes/Integrations/YayMatik/Declarations.php`, `includes/Integrations/YayMatik/TriggerListeners.php`, `includes/Controllers/OrderPointsRestController.php`, `tests/php/unit/Integrations/YayMatik/` [size: S] [after: T5]

## Verify
- `yayh test run unit --id=P-15` → exit 0
- Points earned's payload carries the row's source; a referral EARN row also fires Referral points rewarded with the friend's first name; a referral created fires Referred friend signed up for the advocate; a friend with no first name gives `''`; no email is ever in a payload (unit)
- The `source` fact lists the nine sources with labels; the referral triggers' setup issue reads per edition and program state; every P-13 id, key and label is unchanged; every branch of Points earned for an action ends in `send_email`; no string has the word "Pro" outside "PRO" (unit)
- While a workflow holds `yayloyalty_points_earned_email`, the Points earned email skips a send of an award and keeps the merchant's switch otherwise; the expiring email is unaffected; the earned row on the Emails page carries `handover`; the draft is trigger → email with the merchant's text as merge tags (unit)
- The draft, "Points balance email" and the last branch of "Points earned for an action" skip birthday and automation; a staff grant starts the trigger once with notify and never without (unit)
- `vendor/bin/phpcs includes/Integrations/YayMatik includes/Pro/Referrals/ReferralAttribution.php` → exit 0
- `wp yaymatik extension check yayloyalty` on a site with YayMatik `develop` → no problem: the four templates pass YayMatik's own checks, the nested conditions included (manual)
- Both zips (Pro, then Lite) through `validate-build.php` → no FAIL: Lite names no Pro class (manual)
- Pro site, referral program live: a friend signs up from an advocate's link → one run of a "Your friend joined" workflow for the advocate, with the friend's first name in the email; the payout after the hold → one run of "Referral reward" (manual)
- Lite site: the step picker shows both referral triggers with "(YayLoyalty PRO)"; Activate is refused with the setup issue (manual)

## YayMatik asks
- **A1** Accept the `source` fact on `yayloyalty_points_earned`, and add it, the two referral triggers and the four templates to the scaffold (`dev/ecosystem/yayloyalty/YayLoyalty_YayMatik.php`), so the scaffold and the plugin stay the same.

## Risks
- **Two emails for one event.** Points earned is handed over (D11). Birthday coupon still emails beside the Birthday points email; that hand-over stays out (P-14 D3).
- **A third argument on a Pro action.** A listener registered with fewer accepted arguments still gets the first two.
- **Busy jobs.** The referral runner pays in daily batches of 100. YayMatik's ceiling (1,000 runs in 60 seconds) is far off.
- **Rollback:** no table, option or setting is added. Revert the commits. Workflows already made from the new triggers or templates then show YayMatik's "step no longer registered" state and stop sending. Nothing is stored.
