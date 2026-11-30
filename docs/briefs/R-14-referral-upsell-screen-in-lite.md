---
item: R-14
title: Referral upsell screen in Lite
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-14 Referral upsell screen in Lite

## In one line
Lite merchants see a locked Referral item in the YayLoyalty header that opens a screen showing what Pro's referral programme does, with one Upgrade button. Shoppers see nothing new.

## Problem
- The referral programme is Pro only, and Lite hides every trace of it: no menu item, and its address shows the "page not found" screen.
- A Lite merchant can't discover that Pro offers referrals. The referral wireframe (artboard 1f, 2026-11-17) asks for an upsell screen.

## What the user sees
1. In Lite, the YayLoyalty header shows "Referral" between Rewards and Tools, with the small "Pro" badge other locked features use.
2. Clicking it opens a single screen, with no tabs, titled "Referral" and the "Pro" badge.
3. The screen has a short line: "Customers invite friends with their own link. Friends get a first-order discount, and the customer earns points once the order completes."
4. Below it, a sample of the Referral overview: three tiles ("Referred friends 108", "Rewarded referrals 84", "Referral revenue $12,480") under a visible note "Example figures for illustration".
5. Then a still picture of the advocate's My Account → Referrals card, with its offer and Copy link, marked the same way.
6. One "Upgrade" button, the yellow one other locked features use, opens the YayLoyalty Pro page in a new tab.
7. A user without view access sees no Referral item, as for other menu items.

## Rules and edge cases
- Every figure on the screen is fixed sample text labelled as illustrative. Nothing reads the store's customers, orders or referrals.
- There is one Upgrade button on the screen; no second call to action.
- The storefront shows nothing referral-related in Lite: no My Account tab, no "Refer a friend" row, no checkout discount, no launcher card.
- Old addresses of the Pro tabs (Referrals, Approvals, Settings) open this same screen in Lite instead of "page not found".
- The customer drawer's Referrals tab keeps its current Pro badge and upgrade surface; this item doesn't change it.
- A site downgraded from Pro keeps its referral data untouched and unused, and sees this screen.
- Pro is unchanged: its Referral item and tabs work as today.

## Out of scope
- A trial or a working preview of the programme in Lite.
- Upsells for other Pro features (tiers, segments).
- Any storefront change.

## Done when
- [ ] In the Lite build, the YayLoyalty header shows "Referral" with the "Pro" badge, and clicking it opens the upsell screen.
- [ ] The screen's figures carry the note "Example figures for illustration", and the screen has exactly one "Upgrade" button, which opens the Pro page in a new tab.
- [ ] In Lite, opening the old Referrals, Approvals or Settings address shows the upsell screen.
- [ ] In Lite, My Account has no Referrals tab, Ways to earn has no "Refer a friend" row, and a link with a referral code sets nothing.
- [ ] In the Pro build, the Referral item opens the real tabs and no upsell shows.

## Open questions
- Is the sample a drawn picture or live-looking parts of the real screens? Leaning: real screen parts filled with fixed sample text, so it matches Pro's look and translates.
- Does a downgraded site with real referrals see a different line, such as "Your 108 referrals are kept. Upgrade to see them"? Leaning: no; the same screen for everyone keeps it simple.

## For developers
- Hard rule 2: the upsell lives outside the Pro folder and must ship no Pro code into Lite; the build validator must still pass.
- The upgrade link is the one the existing upgrade badge and button already use.
