---
item: R-19
title: Referral events in the customer activity timeline
status: ready
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-19 Referral events in the customer activity timeline

## In one line
A customer's Activity log in the admin drawer shows when they joined through someone's referral, and when a referral they made joined, was paid, rejected, reversed or expired.

## Problem
- Support answering "where are my referral points?" opens the customer drawer, but the Activity log says nothing about referrals.
- The only trace today is an "Earned from a referral" line in the Points ledger, and only once paid. A rejection or reversal leaves no dated record on the customer.
- This was left out when the referral programme was built, and logged for later.

## What the user sees
1. The admin opens Customers → a customer → "Activity log".
2. For a friend who signed up through a link: "Joined through a referral", with "Referred by Marta Bergström" under it, linking to Marta's drawer.
3. For the advocate, a paid referral adds "Referral rewarded", with "Sam K. · 1,000 points" and the order number under it.
4. A rejected one adds "Referral rejected", with "Sam K. · Not a genuine referral".
5. A reversed one adds "Referral reversed", with "Sam K. · order refunded".
6. A rejection by staff names who did it: "Sam K. · Not a genuine referral · by Lan".
7. The Activity log's "Type" filter lists the six new types.
8. A customer with no referral activity sees the timeline as today.

## Rules and edge cases
- Each row is dated when the event happened, from this update on; there is no backfill. A partial refund adds no row.
- The advocate's log also gets "Friend joined", reading "A friend joined through your link", without naming the friend.
- An expired referral adds "Referral expired" on the advocate's log (decided 2026-11-30).
- Automatic rejections get a row too, with their reason: self-referral, didn't meet the rules, refunded during the hold, advocate can't earn.
- An approve-early and a hold-end payout both show "Referral rewarded"; staff approval adds "approved by {name}".
- In the rewarded, rejected and reversed rows, the friend is named by first name and last initial, linking to their drawer, never by email.
- A referral whose friend account was deleted still shows its rows, with "deleted customer" in place of the name.
- A site that never used referrals shows nothing new; the filter lists the new types on Pro. A site downgraded to Lite still shows stored rows with their titles.

## Out of scope
- Rows for a referral put on hold.
- Showing these events to the customer on My Account.
- Backfilling rows for referrals from before this update.

## Done when
- [ ] A friend who signs up through Marta's link shows "Joined through a referral" with "Referred by Marta Bergström" in their Activity log. Marta's shows "A friend joined through your link".
- [ ] When that referral is paid, early or at hold end, Marta's Activity log shows "Referral rewarded" with the friend, points and order.
- [ ] Rejecting a held referral from Approvals with "Not a genuine referral" shows "Referral rejected" with that reason and the staff name on the advocate.
- [ ] Fully refunding a paid referral's order shows "Referral reversed" on the advocate, and a referral that expires shows "Referral expired".
- [ ] A customer of a site that never used referrals sees an unchanged Activity log, and the six new types appear in the "Type" filter.

## Open questions
None

## For developers
- Settles BL-10 and BL-12.
- The timeline is append-only; the Lite build must keep recognising the stored types (hard rule 6).
