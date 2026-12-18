---
item: R-58
title: Editing a birthday across the new year pays birthday points twice in a few days
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-58 Editing a birthday across the new year pays birthday points twice in a few days

<!-- yay:links -->
[R-58](../roadmap/v1.1.2.md#r-58-editing-a-birthday-across-the-new-year-pays-birthday-points-twice-in-a-few-days)
<!-- /yay:links -->

## In one line
A Pro shopper who changes their birthday after being paid gets no second Birthday bonus until about a year later, however close the new date is.

## Problem
- Pro merchants run a Birthday campaign; shoppers add their birthday in My Account › Account details and earn a Birthday bonus once a year.
- A shopper paid on 31 December who changes their birthday to 1 January is paid again the next day. With Award early set to 7 days, a shopper paid in June who changes their birthday to 2 January on 26 December is paid again that day.
- The campaign promises "Once a year", and nothing limits how often a birthday can be edited.
- How others do it: Smile pays once per 365 days and allows free edits. WP Swings locks the date after the first entry. LoyaltyLion and Yotpo pay once per calendar year and let only staff edit.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper is paid their Birthday bonus and sees it in My Points.
2. They change their birthday in My Account › Account details. The new date saves as today.
3. If their last Birthday bonus was less than 12 months before the new birthday, no bonus is paid for it. One line shows on save: "Birthday points come once every 12 months. Your next ones arrive on [date]."
4. The next birthday at least 12 months after the last bonus pays as usual, early if Award early is set.
5. The merchant sees one Birthday bonus row in the customer's Points ledger for that period.

## Rules and edge cases
- A birthday pays only when the last Birthday bonus came at least 12 months before that birthday's date.
- Award early doesn't change this: a shopper paid on their birthday last year is paid early this year.
- A merchant who raises Award early between two years doesn't cost the shopper a year.
- A shopper who never received a bonus is paid as today.
- Shoppers can still edit their birthday at any time. No new setting.
- The line on save shows only when the 12-month gap pushes the next bonus later. Its date is the day the next bonus will be paid, Award early included.
- Pro only: Lite has no Birthday campaign.

## Out of scope
- Limiting how often a shopper may edit their birthday.
- Letting the merchant edit a shopper's birthday in the admin.
- A new setting for the gap between bonuses.

## Done when
- [ ] A shopper who changes their birthday after being paid gets no second birthday payment within the same 12 months.
- [ ] Paid on 31 December, a change to 1 January pays nothing on 1 January and pays the following year.
- [ ] With Award early at 7 days, a shopper paid on last year's birthday is paid 7 days early this year.
- [ ] A shopper who adds their birthday for the first time is paid at their first birthday.
- [ ] A birthday change that falls within 12 months of the last bonus shows "Birthday points come once every 12 months. Your next ones arrive on [date]." with the right date; other changes show no such line.

## Open questions
None

## For developers
- Cause: the payout key is the year of the next birthday, not of the payment (`includes/Pro/Birthday/BirthdayRunner.php:90-96`, `BirthdayHandler.php:15-17` and `:55-59`), so a new date in another year makes a new key. The docblock promises once a year however often the birthday is edited.
- Fix hint: before paying, look up the customer's latest birthday ledger row and skip when it is less than 12 months before the birthday due.
