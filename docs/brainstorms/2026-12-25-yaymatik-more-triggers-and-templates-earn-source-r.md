---
id: BS-45
title: YayMatik: more triggers and templates (earn source, referral, birthday)
status: decided
from: P-13
decision: A: source fact, two referral triggers, four templates
picture: confirmed 2026-12-25
mockup:
created: 2026-12-25
---
# BS-45 YayMatik: more triggers and templates (earn source, referral, birthday)

<!-- yay:links -->
[P-13](../plans/yaymatik-extension-points-tier-triggers-and-award.md)
<!-- /yay:links -->

## Problem
P-13 gave YayMatik three YayLoyalty triggers (points earned, tier reached, points expiring), one action (Award points) and four templates. A merchant still can't:
- tell why points were earned. `yayloyalty_points_earned` carries only `points` and `event_id`, so a workflow can't thank a reviewer differently from a buyer.
- start a workflow from the referral program (Pro): a friend signing up, or the advocate being paid.
- send a birthday coupon from a workflow.

The request listed: triggers "Referral sent / signed up / rewarded" and "Earned for an action"; templates "Birthday or anniversary coupon", "Referral sent / signed up / rewarded" and "Points for actions (review, photo, share)". Checked against the code:
- Every ledger row has a `source` (`includes/Enums/LedgerSource.php`): `order`, `signup`, `review`, `social`, `referral`, `birthday`, `milestone`, `renewal`, `automation`…, so "earned for an action" is one fact, not a trigger per action.
- Referral signed up: `yayloyalty_referral_created` ( referral id, friend user id ) fires when a pending referral is created (`includes/Pro/Referrals/ReferralAttribution.php:22`).
- Referral rewarded: `ReferralPayout` writes an EARN row with source `referral` for the advocate (`includes/Pro/Referrals/ReferralPayout.php:84`), which `TriggerListeners::on_ledger_recorded()` already sees.
- Referral sent: nothing records a link being shared or opened (BL-5, R-10).
- Photo: YayLoyalty awards nothing for photos.
- Birthday: Pro's `BirthdayRunner` awards points with source `birthday`; YayMatik has no birthday trigger of its own.
- Anniversary: YayLoyalty stores no anniversary; a membership anniversary from `user_registered` belongs to YayMatik core.
- A "Thanks for your review" template would duplicate the Points balance email with a condition, and send a second email beside WooCommerce's Points earned email (`PointsEarnedEmail` says "You earned 50 Points for reviewing a product."). BL-99.
- YayMatik core has a `switch` step (`YayAutomation/includes/Workflow/Conditions/SwitchCases.php`), but an extension template can't use it yet: "a step with more than Yes / No paths can't be used in a template yet" (`tests/Unit/Extension/TemplateBuilderTest.php:161`). Templates chain `condition` steps with `then` / `otherwise`.

## Picture
Agreed in the conversation of 2026-12-25 (text, no mockup).

Triggers
| Trigger | |
|---|---|
| Customer earned points (`points`) | exists |
| ↳ new fact `source` (enum: Order, Sign-up, Review, Social, Birthday, Referral…) | new, YayMatik ask |
| Customer reached a tier (PRO) | exists |
| Points expiring soon | exists |
| Referred friend signed up (PRO): runs for the advocate | new |
| Referral points rewarded (PRO): runs for the advocate | new |

Actions: Award points exists; Send email and Generate coupon are YayMatik core. No new action.

Templates
| Template | |
|---|---|
| Points balance email, Tier reward coupon, Points expiring reminder, Points waiting win-back | exist, unchanged |
| Points earned for an action: if/else on `trigger.source` (Order / Review / Sign-up / Social / else), an email on every branch | new |
| Birthday coupon: points earned with source Birthday → generate coupon → email | new |
| Your friend joined: Referred friend signed up → email the advocate | new |
| Referral reward: Referral points rewarded → email the advocate, coupon optional | new |

```
Points earned for an action
Trigger: Customer earned points
└─ If source = Order        → Email "You earned {{ trigger.points }} points for your order…"
   Else if source = Review  → Email "Thanks for your review! Here are {{ trigger.points }} points…"
   Else if source = Sign-up → Email "Welcome! Your {{ trigger.points }} sign-up points…"
   Else if source = Social  → Email "Thanks for sharing…"
   Else                     → Email "You earned {{ trigger.points }} points. Balance {{ customer.yayloyalty_points }}"
```

## Direction
**A: a `source` fact on the existing trigger, two referral triggers, four templates.** Size M.

- **`source` fact** on `yayloyalty_points_earned`: an enum of the ledger sources that fire it, labelled in the merchant's words. `TriggerListeners::on_ledger_recorded()` adds the row's source to the payload it already fires. Existing workflows keep working: a fact is added, no id, key or label changes. This is a YayMatik ask, because P-13's contract mirrors YayMatik's scaffold.
- **Referral triggers** (Pro, declared in both editions with `setup_issue` on Lite, as the tier trigger, P-13 D1). The run's customer is the advocate. Both carry fact `friend_first_name` (empty when the friend has none), looked up by Pro from the referral; never the friend's email (decided 2026-12-25).
  - `yayloyalty_referred_friend_signed_up` "Referred friend signed up": from `yayloyalty_referral_created`. Pro looks up the advocate; Lite must not name Pro (Hard rule 1), so Pro fires a Lite-named action that `TriggerListeners` maps to `yaymatik_fire`.
  - `yayloyalty_referral_points_rewarded` "Referral points rewarded": from the advocate's EARN row with source `referral`, which Lite already sees; Pro adds the friend's first name. Facts `points`, `friend_first_name`.
- **Templates**, in `Declarations.php` beside the existing ones:
  - `yayloyalty_points_for_action` "Points earned for an action": the if/else chain above. Every branch ends in a customer email, so it can later be the draft that hands "Points earned" over to a workflow (P-14 D3, rule 4 of YayMatik §7.1).
  - Birthday coupon, Your friend joined, Referral reward: one trigger, optional coupon, one email each.
- Settles BL-99: "Points earned for an action" covers the review case.

What would change my mind: YayMatik refusing a new fact on an existing trigger. The fallback is a new trigger `yayloyalty_points_earned_for` with the `source` fact, leaving the old one as it is.

## Discarded
- B: one trigger per action (review earned, social earned, birthday, referral ×2). 5–6 near-identical triggers and listeners; the `source` fact does the same with one.
- C: templates on the existing trigger with conditions on `customer.*`. Without `source` they can't tell the actions apart.
- A `switch` step: not needed. If/else does the same, and a template can't use `switch` anyway.
- Thanks for your review as its own template: Points earned for an action covers it (BL-99).
- Referral sent: no data until link visits are recorded (BL-5).
- Points for photo: no such earning.
- Anniversary coupon: no anniversary data; YayMatik core's job.

## Risks and edge cases
- **Two emails for one event.** Points earned for an action, Birthday coupon and the referral templates email the customer beside YayLoyalty's own emails (Points earned, Birthday points). As with the Points balance email today, the merchant turns the WooCommerce email off, until the P-14 hand-over is done for those emails.
- **Editions.** Referral and birthday are Pro. Their triggers register in both editions; Lite refuses Activate through `setup_issue`, and texts say "PRO", since `validate-build.php` fails a Lite zip on "Pro". The Social branch never matches on Lite and breaks nothing.
- **Hard rule 1.** Lite's listeners must not name Pro classes: Pro fires Lite-named actions for the referral events.
- **Contract.** Every existing id, key, label and template stays as P-13 shipped it.
- **Privacy.** Both referral triggers run for the advocate (decided 2026-12-25); the friend shows only as a first name, never an email.
- **Busy jobs.** Birthday and referral payouts run in daily batches of 100; YayMatik's run ceiling (1,000 runs in 60 seconds) is reached only by a very large store (P-13 Risks).
- **Nesting.** Four `condition` steps nested in `otherwise` must pass YayMatik's `Validator`; check with `wp yaymatik extension check yayloyalty`.

## Open questions
- YayMatik ask: accept a `source` fact on `yayloyalty_points_earned`, and update the scaffold to match. Decided 2026-12-25: add it to the existing trigger; the new-trigger fallback only if YayMatik refuses.
