---
item: R-12
title: Referral fraud flags and monthly cap
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-12 Referral fraud flags and monthly cap

## In one line
Referrals that look like one person inviting themselves, or an advocate past a monthly limit, wait for the merchant in Approvals instead of paying automatically when the hold ends.

## Problem
- Every referral that clears the hold pays itself. Only same account and same billing email are blocked.
- A customer can open a second account on a matching work domain, or from the same device, and collect the points.
- The referral wireframe (artboards 1a and 1c, 2026-11-17) asks for email-domain and device checks plus a per-advocate monthly cap, held for review.

## What the user sees
1. Referral → Settings gains a section "6 Fraud controls". It has "Flag a shared email domain" and "Flag a shared network", both on by default, and "Monthly cap per advocate", empty for no cap.
2. A friend's first order qualifies. A check matches, so the referral turns On hold with a "Flagged" chip.
3. Referral → Approvals lists it with "Flagged" under "Why it is here". The matched checks are spelled out: "Same email domain (acme.com)", "Same network as the advocate" or "Over the monthly cap (5 of 5 this month)".
4. When the hold ends, a flagged referral stays in Approvals. Only Approve or Reject moves it.
5. Selecting all rows and choosing "Approve selected" skips flagged rows, with the toast "Paid 3 referrals. 2 flagged referrals need a one-by-one review."
6. The advocate's My Account → Referrals shows "Under review" for a flagged referral, never the reason.
7. Referral → Referrals shows the same "Flagged" chip, and a "Flagged" filter.

## Rules and edge cases
- Checks run once, when the friend's first order qualifies. A referral already on hold or paid at upgrade is never re-checked.
- The domain check compares the friend's and advocate's account emails, exact domain only. Public email providers (gmail.com, outlook.com and the like) never count as a matching domain.
- The network check compares the friend's signup and first order against the advocate's own recent orders. No readable IP address is kept.
- The cap counts referrals paid or on hold for that advocate in the current calendar month, in the store's time zone. The referral that would go over the cap is flagged, not rejected.
- A flagged referral with a 0-day hold is still held for review, not paid.
- When several checks match, all are listed. Approving a flagged referral pays it, cap or not, and clears the flag. Rejecting uses today's reasons. "Reject selected" may include flagged rows.
- Turning a check off doesn't unflag existing ones.
- Lite has none of this.

## Out of scope
- Blocking the friend's discount; the friend keeps it, as with any rejected referral today.
- Device fingerprinting or third-party fraud services.
- Flagging at signup or on link clicks.

## Done when
- [ ] With the domain check on, a friend at "sam@acme.com" referred by "marta@acme.com" whose first order qualifies is held as Flagged in Approvals with "Same email domain (acme.com)". The advocate sees "Under review".
- [ ] A friend whose first order comes from the advocate's network is flagged with "Same network as the advocate". With the check off, they aren't.
- [ ] With a cap of 2, an advocate's third qualifying referral in a month is flagged "Over the monthly cap".
- [ ] When the hold ends, a flagged referral is still in Approvals and unpaid. An unflagged one pays as today.
- [ ] "Approve selected" with flagged rows selected pays only the unflagged ones and says how many were skipped.
- [ ] Approving a flagged referral one by one pays the advocate and shows Rewarded.

## Open questions
- Does the monthly cap default to empty (no cap)? Leaning: yes, as the open decision on capping paid referrals defaults to.
- Is "network" a match on the friend's order IP against the advocate's own orders from the last 90 days? Leaning: yes. Comparing link-click IPs too waits for click tracking in the referral report item.
- Is the public provider list fixed, or editable by the merchant? Leaning: a fixed built-in list in this item; editing waits for a support request.
- Does "Flagged" need its own status, or is it a mark on On hold? Leaning: a mark on On hold, so counts and existing filters don't change.

## For developers
- BL-8 (cap, default "No cap") settles with this item.
- The release run pays every due hold today; it must skip flagged ones.
- Hold-end and bulk approve both go through the payout claim; the flag check belongs before both.
