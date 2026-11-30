---
item: R-10
title: Referral overview report with click funnel
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-10 Referral overview report with click funnel

## In one line
A new Referral → Overview tab shows how link clicks became signups, orders and paid referrals over a date range. It also shows what those orders earned and what the programme cost, with a CSV export.

## Problem
- Merchants running the referral programme see each referral in Referral → Referrals, but not whether the programme pays off.
- The referral wireframe (artboard 1b, 2026-11-17) asks for a click → signup → order → completed funnel with revenue and cost tiles.
- Nothing records a click on a referral link today, so the funnel's first step can't be counted.

## What the user sees
1. The admin opens YayLoyalty → Referral. A new first tab, "Overview", sits before "Referrals", "Approvals" and "Settings".
2. A date range picker defaults to the last 30 days, with the presets of the customer drawer's date filter.
3. A funnel shows "Clicks", "Signups", "Qualifying orders" and "Completed", each with its count and its rate from the step before.
4. Tiles show "Referral revenue", "Programme cost", "Points paid" and "Cost per customer".
5. Changing the range updates the funnel and every tile.
6. "Export CSV" downloads one row per day of the range with the same figures.
7. First use, or a range with no activity: zeros, and the line "Clicks are counted from the day this update was installed."

## Rules and edge cases
- A click counts once per visitor per day, however many links they open. The visitor is recognised without keeping a readable IP address.
- A click counts only while the programme is live, the code belongs to a customer, and the visitor is signed out: the moments a link sets the referral cookie today.
- Qualifying orders are friends whose first order passed the rules (On hold, Rewarded or later Reversed). Completed are referrals paid (Rewarded).
- Each step counts on its own date, in the store's time zone: visit, signup, qualifying, payout. A rate can pass 100% and is shown as it is; with a zero step before it, the rate shows "—".
- Referral revenue is each friend's qualifying first order total after discounts, once, in the store currency. Later orders don't count.
- Programme cost is the referral discounts on qualifying orders plus the money value of the points paid. Without a points discount reward, the points part shows "—" with a hint. Cost per customer is Programme cost divided by Completed.
- A reversed referral leaves Completed, and its points and revenue leave the tiles. Rejected and Expired count in Signups only.
- The Overview is read-only. Lite has no Overview and records no clicks.

## Out of scope
- A breakdown or leaderboard by advocate.
- Charts over time; the CSV carries the daily figures.
- Clicks from before this update.
- The friends' later orders (lifetime value).

## Done when
- [ ] Referral → Overview shows Clicks, Signups, Qualifying orders and Completed with conversion rates, plus Referral revenue, Programme cost, Points paid and Cost per customer for the chosen range.
- [ ] Opening a referral link three times in one day from one signed-out browser adds 1 click. Opening it the next day adds 1 more.
- [ ] A friend signs up through a link and places a $60 qualifying first order that is later paid. The range covering those days shows one more Signup, Qualifying order and Completed, and $60.00 more revenue.
- [ ] A range with no activity shows zeros, no error, and the line naming when clicks started.
- [ ] Export CSV gives one row per day whose totals match the screen.
- [ ] In the Lite build, a referral link records nothing and there is no Overview tab.

## Open questions
- How long are clicks kept? Leaning: 90 days or the cookie window, whichever is longer; older ranges say "Clicks not available before {date}".
- Which value prices a point in Programme cost? Leaning: the points discount reward's rate, as My Account's "worth $10 to you" already does.
- Does Programme cost include the advocate's coupon reward (planned in the referral emails item) once it ships? Leaning: yes, at the coupon's face value.
- Should Overview become the default tab? Leaning: yes, as in the wireframe.

## For developers
- Visit records hold only a salted hash, never a raw IP (BS-3, BL-5), and are pruned on a schedule.
- A full-page cache that serves referral links without PHP misses clicks, as it misses the cookie today.
- A referral keeps only its current status and a few dates; counting by "day it qualified" or "day it was paid" may need those dates stored.
