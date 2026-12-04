---
item: R-26
title: Feature harmony: referral discount, unlicensed Pro and queued emails
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-26 Feature harmony: referral discount, unlicensed Pro and queued emails

<!-- yay:links -->
[R-26](../roadmap/sprint-3.md#r-26-feature-harmony-referral-discount-unlicensed-pro-and-queued-emails)
<!-- /yay:links -->

## In one line
Three cases get one clear behaviour: a friend removing the referral discount, Pro running without a licence key, and loyalty emails still waiting to send when the plugin is deactivated.

## Problem
- Referral discount: a friend who removes the automatic referral discount at checkout had no agreed behaviour.
- Pro without a key: today Pro with no active key hides everything on the storefront but keeps earning points and sending loyalty emails. Shoppers collect points they can't see or spend, and get emails about a program the site doesn't show.
- Queued emails: deactivating the plugin clears its scheduled jobs, including loyalty emails not sent yet (points adjusted, referral emails). Those customers never get them. Found while fixing the points-adjust email bug.
- Decided by the product owner on 2026-12-04.

## What the user sees
1. Referral: a referred friend removes the referral coupon on classic or block checkout. It stays off while their cart session lasts, even after changing the cart. In a new cart session (another browser, or after the session expires), it is applied again if the order still qualifies.
2. Pro without a key: the merchant never activated a licence key, or it was revoked or deactivated. We call this "paused".
3. While paused, the storefront shows nothing from YayLoyalty, as today. New events earn nothing: orders placed, sign-ups, reviews, birthdays and campaigns. No loyalty email goes out.
4. Every screen under YayCommerce › YayLoyalty shows a notice: "No active licence key: customers aren't earning points and loyalty emails are paused. Activate your key to resume." with a link to the licence screen.
5. When the key is activated again, work that started while it was active is finished (see the first rule). New events earn again from then on.
6. Queued emails: the merchant adjusts a customer's points with Notify on, then deactivates YayLoyalty before the email goes out. After reactivating, the email is sent.

## Rules and edge cases
- The pause rule: what started while the key was active is finished on activation; what started during the pause never earns.
- On activation, an order placed before the pause that completed during it earns its points, and a tier review that came due runs.
- On activation, a referral payout that came due during the pause is paid if the friend's order is still valid, and emails queued before the pause are sent.
- An expired key is not "no key": everything keeps working, as for every Yay Pro plugin.
- Refunds and cancellations during the pause still take back points at once, and an order refunded during the pause earns nothing on activation.
- Balances, tiers and history stay as they are during the pause, and expiry keeps running. Lite is never affected: it needs no key.
- Removing the referral coupon doesn't change whether the advocate gets paid when the order completes.
- A queued email more than 7 days past its send time when the key or plugin comes back is dropped, not sent late.

## Out of scope
- Points for orders placed while Pro had no key.
- A shopper-facing message about the pause.
- Changing the licence screen itself.

## Done when
- [ ] A friend who removes the referral coupon doesn't get it back in the same session, and gets it again in a new session when still eligible.
- [ ] While paused: an order placed and completed, and a new sign-up, earn nothing; no loyalty email is sent; every YayLoyalty admin screen shows the notice.
- [ ] An order placed before the pause and completed during it earns its points when the key is activated.
- [ ] A referral payout that came due during the pause is paid on activation.
- [ ] Pro with an expired (not revoked) key keeps earning and showing the storefront.
- [ ] A points-adjusted email queued before deactivation is sent after reactivation.

## Open questions
None

## For developers
- Decisions: BL-15 (with the pause rule above), BL-41 (keep queued emails), BL-14 follows its default.
- The current storefront gate is `ProgramGate::storefront_allowed()` filtered by Pro through `LicenseState::allows_features()`, which already ignores expiry.
- Deactivation clears the whole Action Scheduler group in `ExpiryRunner::unschedule_all()`.
