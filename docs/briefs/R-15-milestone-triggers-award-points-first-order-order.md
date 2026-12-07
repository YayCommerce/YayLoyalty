---
item: R-15
title: Milestone triggers award points: first order, order count, spend milestone
status: ready
lang: en
author: Trace Bui
created: 2026-12-01
---
# R-15 Milestone triggers award points: first order, order count, spend milestone

<!-- yay:links -->
[R-15](../roadmap/sprint-2.md#r-15-milestone-triggers-award-points-first-order-order-count-spend-milestone)
<!-- /yay:links -->

## In one line
Pro's "First order", "Order count reached" and "Spend milestone reached" campaigns get real settings and pay their points when a completed order reaches the milestone.

## Problem
- Merchants can publish these three campaign types today, but nothing ever awards them.
- The editor even says "This build has no editor for this trigger yet".
- So a store promises "200 points on your first order" and shoppers never get it. Found while building the referral program.

## What the user sees
1. The merchant adds a campaign and picks "First order", "Order count reached" or "Spend milestone reached".
2. First order: "Points" and an optional "Minimum order subtotal" (products before coupon discounts, shipping and tax, the same as the purchase campaign's minimum; empty means any amount).
3. Order count reached: "Points", "Number of orders" (say 5) and a "Repeat" switch. Off pays at the 5th order only; on pays at the 5th, 10th, 15th…
4. Spend milestone reached: "Points", "Total spend" in the store currency (say $500) and the same "Repeat" switch ($500, $1,000, $1,500…).
5. Conditions, dates and status work as on every campaign.
6. When a logged-in shopper's order reaches Completed, each milestone it reaches pays, next to the purchase points.
7. My Points shows the bonus as its own row named after the campaign, and the order notes say what was paid.
8. Ways to earn lists each active milestone campaign: "Earn 200 points on your first order", "Earn 50 points on every 5th order", "Earn 300 points when you've spent $500".

## Rules and edge cases
- A step is reached when the count or total is at or past it. Milestones count all of the shopper's completed orders, even ones from before the campaign.
- No back-pay: a step pays only when an order that completes while the campaign is published and within its dates takes the shopper to it. A one-time milestone already passed never pays; with Repeat on, the next step does.
- First order means the first completed order ever on the account. An earlier refunded order still counts as the first.
- Each step pays once per shopper per campaign, however often the order is re-completed.
- One order can pay several campaigns, and several spend steps of one campaign.
- Spend is the full order total, shipping and tax included, in the store currency, like the "Lifetime spend" condition. An order in another currency counts at the YayCurrency rate saved on it at checkout; one without a saved rate doesn't count.
- Cancelling, trashing or fully refunding the order that crossed a step takes that step's points back. A partial refund takes them back only if total spend drops under the step. A later order can earn the step again.
- The VIP tier multiplier applies, as it does to every campaign. Guests earn nothing, as with purchase points: a guest order placed at the store's checkout, paid before the account existed and assigned to it later, pays no milestone and doesn't count toward one; imported and admin-made orders count whenever they were paid. A guest order the shopper claims from My Points is their own: it counts and pays its milestones, at the claim when it is already completed, else when it completes. Lite doesn't offer these types; saved campaigns stay stored.

## Out of scope
- A progress bar on My Points.
- Milestone points in the cart or checkout "you'll earn" message.
- A milestone email to the shopper.

## Done when
- [ ] A merchant can create, edit and publish each type with its fields, and the "no editor yet" message is gone.
- [ ] A shopper earns a first-order, Nth-order or spend-milestone campaign's points once when the qualifying order completes, and a refund that takes them back under the milestone reverses them.
- [ ] With repeat on, a shopper earns at the 5th and 10th order, and an order crossing two spend steps pays both.
- [ ] A shopper already past a one-time milestone, or with an earlier completed (even refunded) order for First order, earns nothing.
- [ ] A partial refund that drops total spend under a paid step takes that step's points back; a later order crossing it again pays it again.
- [ ] Each active milestone campaign appears in Ways to earn, and its bonus has its own row on My Points.

## Open questions
None

## For developers
- Stored config keys must keep working: first_order `points`, `min_subtotal`; order_count `points`, `order_count`, `repeat`; spend_milestone `points`, `spend_amount`, `repeat`. From BL-6 (P-3).
- `min_subtotal` reads the order subtotal the same way the purchase campaign's minimum does (`ContextFactory.php`), so both fields mean one thing.
- The editor today falls back to `EarnFieldsUnknown` in `CampaignEditorEarn.tsx`; Ways to earn rows follow `BirthdayEarnRow` / `SocialEarnRow`.
- Only `completed` awards (known gotcha), so a store that leaves orders in Processing never reaches a milestone.
