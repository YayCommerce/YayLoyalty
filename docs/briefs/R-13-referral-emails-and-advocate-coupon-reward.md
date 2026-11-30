---
item: R-13
title: Referral emails and advocate coupon reward
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-13 Referral emails and advocate coupon reward

## In one line
Advocates get an email when a friend joins, when their reward is on the way and when it's paid. A merchant can reward advocates with a coupon instead of points.

## Problem
- Today an advocate hears nothing until the generic "Points earned" email arrives at payout. A friend joining, or a reward waiting out the hold, goes unseen unless they check My Account.
- Some merchants would rather give a store coupon than points (wireframe artboard 1a, 2026-11-17); today the advocate's reward is points only.

## What the user sees
1. Settings → Emails lists three new emails going to the customer, with the usual on/off, test and template actions.
2. "Referral: friend joined" reads "Sam joined through your link. You'll get your reward once their first order completes."
3. "Referral: reward on the way" reads "Sam's order is complete. Your reward arrives on 19 Sept."
4. "Referral: reward paid" reads "You got 1,000 points for referring Sam."
5. Referral → Settings, section "2 What the advocate gets", becomes a choice: "Points" (today's field) or "Coupon".
6. Choosing "Coupon" shows "Coupon value" (fixed amount or percentage) and "Coupon expires" (days after it's issued). The points field hides.
7. The preview rail, My Account → Referrals, the "Refer a friend" row in Ways to earn and the paid email all name the coupon: "Give $10, get $10 off".
8. When a coupon referral is paid, the advocate gets a real single-use WooCommerce coupon, listed in Marketing → Coupons and locked to their email (decided). The "Reward paid" email carries its code and expiry date.
9. My Account → Referrals shows the coupon under "You earned" ("$10 off · code AB12CD") in place of points.

## Rules and edge cases
- A referral keeps the one reward it was created under, never both. Switching points to coupon changes new referrals only, as every referral setting does today.
- "Reward paid" replaces "Points earned" for a referral payout, so the advocate gets one email, not two.
- New referrals default to "Points". For a coupon referral, the emails say "your $10 off coupon" in place of points.
- "Reward on the way" is skipped when the hold is 0 days; "Reward paid" goes out instead.
- Each email follows today's weekly email limit and a customer's opt-out; a skipped email isn't replaced by another.
- A full refund after a coupon was issued disables the coupon if it's unused. A used coupon stays used; the referral turns Reversed as today.
- Rejected, flagged and expired referrals send no email.
- Lite lists none of these emails, as the rest of the referral programme.

## Out of scope
- A reminder to the friend before their discount expires.
- An email for a rejected or reversed referral.
- Paying the advocate both points and a coupon, or letting the advocate choose.

## Done when
- [ ] Settings → Emails lists "Referral: friend joined", "Referral: reward on the way" and "Referral: reward paid", each can be turned off and sent as a test.
- [ ] A friend signs up through Marta's link and Marta gets "friend joined". When the order completes with a 14-day hold she gets "reward on the way" with the date, and at payout "reward paid".
- [ ] A points referral payout sends "reward paid" and no separate "Points earned" email.
- [ ] With "Coupon" set to $10 fixed, a paid referral gives the advocate a working $10 single-use coupon for their own email. Their email shows its code and expiry, and no points are added.
- [ ] The Settings preview, My Account → Referrals and Ways to earn name the coupon, never points, while "Coupon" is chosen.
- [ ] A referral created under "Points" still pays points after the setting changes to "Coupon".

## Open questions
- Who receives "friend joined": only the advocate, or also a welcome to the friend? Leaning: the advocate only, as the acceptance lists. The item's reason says friends should hear too; a friend welcome email with their discount would be a fourth email.
- Is there a minimum order for the advocate's coupon? Leaning: no minimum in this item.
- Should "friend joined" name the friend? Leaning: first name only, never the email.

## For developers
- Deferred WooCommerce emails serialise their arguments: pass ids, as the other loyalty emails do.
- YayMail registers each loyalty email; the new ones should appear there too.
