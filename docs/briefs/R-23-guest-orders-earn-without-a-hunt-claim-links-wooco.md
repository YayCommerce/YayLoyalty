---
item: R-23
title: Guest orders earn without a hunt: claim links, WooCommerce order linking and a cut-off
status: ready
lang: en
author: Trace Bui
created: 2026-12-01
---
# R-23 Guest orders earn without a hunt: claim links, WooCommerce order linking and a cut-off

<!-- yay:links -->
[R-23](../roadmap/sprint-3.md#r-23-guest-orders-earn-without-a-hunt-claim-links-woocommerce-order-linking-and-a-cut-off)
<!-- /yay:links -->

## In one line
Guest shoppers get their points without hunting for a form: WooCommerce-linked orders earn, an email link claims the order in one click, and merchants can cap how old a claimable order may be.

## Problem
- Guests earn nothing at checkout. Today the only way to get the points is typing an order number on My Account › My Points, and few shoppers find it.
- WooCommerce sometimes attaches a guest's past orders to their account itself (email verification, or staff's "link previous orders"). Those orders never earn, and the form refuses them.
- Any old order can be claimed, even one from before the store had a loyalty program.

## What the user sees
1. After checkout, a guest's thank-you page shows "Create an account with this email to earn 180 points for this order", with a button.
2. The same line is in their "Processing order" and "Completed order" emails.
3. The button opens My Account. After they sign in or register with the order's email, they land on My Points with "Order #1234 is now in your account. You earned 180 points." (or "…will be added when it is completed" for an open order).
4. When WooCommerce attaches a shopper's guest orders to their account, those orders' points appear on My Points with no action.
5. The "claim an order" form on My Points stays, for orders without a claim link.
6. The merchant sets Settings › General › "Guest orders can be added for" to a number of days. Empty or 0 means no limit.
7. An older order shows "This order is too old to earn points" on a claim, and earns nothing when attached.

## Rules and edge cases
- The claim link carries the order's private key, which only the buyer has. Opened while already signed in with the order's email, it claims at once. Signed in with another email, or for an order that belongs to another account, it's refused.
- A matching email alone, without the order number, claim link or WooCommerce attaching it, never claims an order.
- The line shows only for guest orders that can still earn: not cancelled, refunded or failed, and not while the program is off. Pending and on-hold orders show it; their points arrive on completion.
- The points shown are what the order earns at today's campaigns. Every path uses today's claim rules: a completed order earns now, an open one shows as pending, a refund made earlier is taken off. An order earns once, whichever path gets there first.
- An order qualifies when it was created at most that many days ago, in the store's timezone; one exactly N days old still counts. The limit and the program switch apply to every path. With no limit set, existing stores behave as today.
- A claimed or linked guest order never counts as a referred friend's first order, the same as claims today.
- Orders placed by a signed-in customer while the program was paused stay unpaid; this is only for guest orders.

## Out of scope
- Listing a shopper's guest orders by email on My Points: emails aren't verified, so it would reveal strangers' orders.
- Awarding points automatically to every guest order with the email at registration.
- Paying orders placed while the program was paused.

## Done when
- [ ] A guest's thank-you page and processing and completed emails show the line with the order's points. After sign-in or registration with that email, the button claims the order and shows the confirmation.
- [ ] Guest orders earn without typing an order number: WooCommerce-linked orders earn, and a claim link in the order email claims the order.
- [ ] When WooCommerce attaches completed guest orders to an account (staff's "link previous orders", or email verification where WooCommerce offers it), their points appear on My Points.
- [ ] With the limit at 30 days, a 40-day-old order is refused by the form and the claim link, and earns nothing when attached.
- [ ] Signed in with a different email than the order's, the link is refused.
- [ ] Claiming the same order twice, by link then form, earns once.

## Open questions
None

## For developers
- Hook `woocommerce_update_new_customer_past_order` (fired per order by `wc_update_new_customer_past_orders()`, which runs on `woocommerce_customer_email_verified` and the admin "link previous orders").
- Share one claim tail from `AccountClaimOrder::claim()` (from `set_customer_id()` on) between the form, the link and the hook; it refuses `customer_id === user_id` today (`AccountClaimOrder.php:90`).
- `wc_update_new_customer_past_orders()` links every past order in one request (`limit => -1`); with no limit set, a customer with many guest orders makes many ledger writes there.
- Emails: the line must also show when YayMail customises the processing and completed emails.
- Testing: "link previous orders" is in WooCommerce's Customers list report; email verification exists only in WooCommerce versions that ship it, or fire `woocommerce_customer_email_verified`. Backdate an order by editing its created date.
- Background and discarded options: BS-8.
