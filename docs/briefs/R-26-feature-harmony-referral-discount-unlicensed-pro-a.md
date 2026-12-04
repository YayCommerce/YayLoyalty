---
item: R-26
title: Feature harmony: referral discount, unlicensed Pro and queued emails
status: draft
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
- The licence behaviour was decided by the product owner on 2026-12-04; the referral case follows the default the team recorded.

## What the user sees
1. Referral: a referred friend at checkout removes the referral coupon, on classic or block checkout. It stays off while their cart session lasts, even after changing the cart. In a new cart session (another browser, or after the session expires), it is applied again if the order still qualifies.
2. Pro without a key: a merchant installs Pro and doesn't activate a licence key (or the key is revoked or deactivated).
3. The storefront shows nothing from YayLoyalty, as today. Nothing earns points: orders, sign-ups, reviews, birthdays, every campaign and referral payouts. No loyalty email is sent, checked when the email would go out.
4. Every screen under YayCommerce › YayLoyalty shows a notice: "No active licence key: customers aren't earning points and loyalty emails are paused. Activate your key to resume." with a link to the licence screen.
5. Once the key is activated, earning and emails resume for new events. Orders completed while it was off earn nothing; the merchant can add points by hand.
6. Queued emails: the merchant adjusts a customer's points with Notify on, then deactivates YayLoyalty before the email goes out. After reactivating, the email is sent.

## Rules and edge cases
- An expired key is not "no key": features keep working, as for every Yay Pro plugin. Only a key never activated, revoked or deactivated pauses earning.
- While paused, existing balances, tiers and history stay as they are; nothing expires early because of the pause, and expiry keeps running as configured.
- Refunds and cancellations of orders that earned before the pause still take their points back.
- Lite is never affected: it needs no key.
- Removing the referral coupon only stops it for that session; it doesn't change whether the advocate gets paid when the order completes.
- A queued loyalty email more than 7 days past its send time when the plugin comes back is dropped, not sent late.

## Out of scope
- Paying points for orders completed while Pro had no key.
- A shopper-facing message about the pause.
- Changing the licence screen itself.

## Done when
- [ ] A friend who removes the referral coupon doesn't get it back in the same session, and gets it again in a new session when still eligible.
- [ ] Pro with no active key: a completed order and a new sign-up earn nothing, no loyalty email is sent, and every YayLoyalty admin screen shows the notice.
- [ ] After activating the key, the next completed order earns and emails go out again; balances from before the pause are unchanged.
- [ ] Pro with an expired (not revoked) key keeps earning and showing the storefront.
- [ ] A points-adjusted email queued before deactivation is sent after reactivation.

## Open questions
- Should a referral payout that came due during the pause be paid on activation, or rejected? Leaning: paid on activation if the friend's order is still valid.

## For developers
- BL-15 decided 2026-12-04; BL-14 follows its default; BL-41 changes its recorded default (keep queued emails), which this brief supersedes.
- The current storefront gate is `ProgramGate::storefront_allowed()` filtered by Pro through `LicenseState::allows_features()`, which already ignores expiry.
- Deactivation clears the whole Action Scheduler group in `ExpiryRunner::unschedule_all()`.
