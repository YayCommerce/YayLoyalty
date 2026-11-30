---
item: R-13
title: Referral emails and advocate coupon reward
status: ready
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-13 Referral emails and advocate coupon reward

## In one line
Advocates get an email when a friend joins, when their reward is on the way and when it's paid, and the friend gets a welcome with their discount. A merchant can reward advocates with a coupon instead of points.

## Problem
- Today an advocate hears nothing until the generic "Points earned" email arrives at payout. A friend joining, or a reward waiting out the hold, goes unseen unless they check My Account.
- The friend isn't told their first-order discount is waiting.
- Some merchants would rather give a store coupon than points (wireframe artboard 1a, 2026-11-17); today the advocate's reward is points only.

## What the user sees
1. Settings → Emails lists four new emails, with the usual on/off, test and template actions.
2. "Referral: friend joined" goes to the advocate: "A friend joined through your link. You'll get your reward once their first order completes."
3. "Referral: welcome" goes to the friend at signup: "Welcome! Your $10 off your first order over $50 is ready. It's applied at checkout until 30 Dec."
4. "Referral: reward on the way" goes to the advocate: "Your friend's order is complete. Your reward arrives on 19 Sept."
5. "Referral: reward paid" goes to the advocate: "You got 1,000 points for referring a friend."
6. Referral → Settings, section "2 What the advocate gets", becomes a choice: "Points" (today's field) or "Coupon". "Coupon" shows "Coupon value" (fixed or percentage) and "Coupon expires" (days after it's issued).
7. The preview rail, My Account → Referrals ("You earned: $10 off · code AB12CD"), Ways to earn and the paid email name the coupon: "Give $10, get $10 off".
8. A paid coupon referral gives the advocate a real single-use WooCommerce coupon, listed in Marketing → Coupons and locked to their email. The "Reward paid" email carries its code and expiry.

## Rules and edge cases
- No email names or shows the friend; they all say "a friend" (decided 2026-11-30).
- A referral keeps the one reward it was created under, never both. New referrals default to "Points"; changing it affects new referrals only.
- The advocate's coupon has no minimum order.
- "Reward paid" replaces "Points earned" for a referral payout. With a 0-day hold, "Reward on the way" is skipped.
- The friend's welcome email is a fourth email, sent once at signup, with the discount, minimum and expiry from their referral (decided 2026-11-30).
- Each email follows today's weekly email limit and a customer's opt-out; a skipped email isn't replaced.
- A full refund disables an unused advocate coupon. A used one stays used; the referral turns Reversed as today.
- Rejected, flagged and expired referrals send no email. Lite lists none of these emails.

## Out of scope
- A reminder to the friend before their discount expires.
- An email for a rejected or reversed referral.
- Letting the advocate choose their reward.

## Done when
- [ ] Settings → Emails lists "Referral: friend joined", "Referral: welcome", "Referral: reward on the way" and "Referral: reward paid", each can be turned off and sent as a test.
- [ ] A friend signs up through Marta's link: Marta gets "friend joined" and the friend gets "welcome" with their discount. Neither email to Marta names the friend.
- [ ] When the order completes with a 14-day hold Marta gets "reward on the way" with the date, and at payout "reward paid", with no separate "Points earned" email.
- [ ] With "Coupon" set to $10 fixed, a paid referral creates a $10 single-use coupon in Marketing → Coupons locked to the advocate's email. The email shows its code and expiry, and no points are added.
- [ ] The Settings preview, My Account → Referrals and Ways to earn name the coupon while "Coupon" is chosen.
- [ ] A referral created under "Points" still pays points after the setting changes to "Coupon".

## Open questions
None

## For developers
- Deferred WooCommerce emails serialise their arguments: pass ids, as the other loyalty emails do.
- YayMail registers each loyalty email; the new ones should appear there too.
