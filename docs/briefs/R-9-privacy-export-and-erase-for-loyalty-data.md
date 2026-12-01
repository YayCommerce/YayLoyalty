---
item: R-9
title: Privacy export and erase for loyalty data
status: draft
lang: en
author: Trace Bui
created: 2026-12-01
---
# R-9 Privacy export and erase for loyalty data

<!-- yay:links -->
[R-9](../roadmap/sprint-2.md#r-9-privacy-export-and-erase-for-loyalty-data)
<!-- /yay:links -->

## In one line
Store owners can answer a privacy request from Tools › Export Personal Data and Tools › Erase Personal Data. The export includes the customer's loyalty data, and erasing anonymises it.

## Problem
- EU and UK stores must hand customers their data and erase it on request.
- YayLoyalty adds nothing to either Tools screen today: the export has no points, and erasing leaves loyalty data untouched.
- A deleted account keeps its email and name in the activity log, and nothing can remove them (our known issues list).

## What the user sees
1. The store owner runs Tools › Export Personal Data for the customer's email.
2. The export has a "Loyalty program" section: balance, pending points, points earned and spent, joined date. On Pro it also has tier, birthday and referral code.
3. "Loyalty points history": each points change with its date, points, the reason shown on My Points ("Order #1234", "Expired") and the note to the customer.
4. "Loyalty rewards redeemed" and "Loyalty activity" list each reward used and each activity log event.
5. On Pro, "Loyalty referrals" shows who referred them and the friends they referred, with emails partly hidden.
6. The store owner runs Tools › Erase Personal Data for the same email.
7. The result says, for example: "Loyalty record anonymised: 1,250 points kept in the store's totals, no longer linked to this customer."
8. The Customers list, the dashboard and the referral list show the old record as "Erased customer". If the person comes back, their account starts a new loyalty record from 0 points.

## Rules and edge cases
- The *account* is the WordPress user; the *loyalty record* is its points, history and details. Erasing detaches the record, it doesn't delete it. The old record keeps its balance and every history row's points, so the dashboard's points totals don't change. It's never linked to the person again.
- The person loses the old points. Their account gets a new loyalty record at 0, with a new joined date and referral code, the first time it would appear anywhere (they earn, or open My Points). Nothing carries over, and nobody can spend the old points.
- The anonymised record has no account link, birthday or notes. Both the note to the customer and the staff note go, since either can name the person.
- The old referral code stops working: a friend using its link or code gets no discount and nobody is credited. Past referrals stay in the store's records as "Erased customer".
- A deleted account is found by the email in its activity log entry. Erasing blanks that email and name; the entry stays and reads "Erased customer".
- An email with no loyalty data, or a second erase, finishes with no error and changes nothing.
- Free exports the Free data; Pro adds tier, birthday and referrals.

## Out of scope
- Deleting the WordPress account from the erase screen.
- A "download my data" button on My Account.
- Privacy policy text for Settings › Privacy.

## Done when
- [ ] On Pro, the export adds tier, birthday, referral code and referrals. On Free those are absent and the export still works.
- [ ] Tools › Export Personal Data includes a customer's points, history and activity; erasing anonymises their loyalty record while the store's points totals stay the same.
- [ ] After an erase, the old record shows as "Erased customer" on the Customers list with no name, email, birthday or notes, and the dashboard's points totals are unchanged.
- [ ] After an erase, the same account's My Points shows 0 points and a new referral code, and an order using the old code gets no referral discount.
- [ ] Erasing a deleted account's email removes its name and email from the activity log.
- [ ] Erasing twice, or an email with no loyalty data, finishes without an error; a customer with 5,000 history rows exports and erases on a host with a 30-second request limit.

## Open questions
- An order placed before the erase that completes or is refunded after it: does it touch the new profile? Leaning: no, it belongs to the old record.
- Should WooCommerce's "Retain personal data" settings also erase loyalty data automatically? Leaning: no, only an explicit erase request in 1.1.1.

## For developers
- Use WordPress core's paged exporter and eraser filters; WooCommerce's order exporter is the model.
- The `account_deleted` activity entry keeps email and name on purpose until an erase (`TODO(privacy-eraser)` in `CustomerActivityService`). Erase must clear it, not stop writing it.
- The anonymised record's balance chain must stay unbroken, and a new profile on the same account starts its own chain.
