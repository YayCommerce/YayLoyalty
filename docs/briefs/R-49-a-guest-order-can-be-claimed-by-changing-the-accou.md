---
item: R-49
title: A guest order can be claimed by changing the account email to the buyer's
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-49 A guest order can be claimed by changing the account email to the buyer's

<!-- yay:links -->
[R-49](../roadmap/v1.1.2.md#r-49-a-guest-order-can-be-claimed-by-changing-the-account-email-to-the-buyers)
<!-- /yay:links -->

## In one line
Guest orders join an account, with their points, only after the shopper proves they own the order's email. A matching account email alone is never enough.

## Problem
- The "Missing points from a guest order?" form on My Account › My Points adds an order when its billing email equals the account email.
- WooCommerce lets a signed-in shopper change their email in Account details without confirming it.
- So anyone can set their email to a guest buyer's, type order numbers one after another into the form, and take each match. They then see the buyer's address, phone and items under My Account › Orders, and earn the points.
- How others do it: WooCommerce 11 links guest orders only after the email is confirmed (24-hour key). WPLoyalty and WP Swings match by email with no check (same hole). LoyaltyLion credits past guest orders at sign-up within a look-back window.
- How we know: code review of v1.1.1, 2026-12-18. Confirmed in our code; not yet reproduced on a site.

## What the user sees
1. On WooCommerce 11.0 or newer: when WooCommerce confirms the shopper's email, their past guest orders join the account and their points are added, shown in My Points.
2. On WooCommerce 10: a signed-in shopper types an order number under "Missing points from a guest order?" and clicks Claim points.
3. The order is not added yet. The notice reads: "Check your email. If the order matches your account, the link we sent will add it and its points."
4. The notice is the same whether or not the order exists or matches, so the form reveals nothing about anyone's orders.
5. Signed in to the account that asked, the link adds the order and shows today's confirmation, with the points earned or pending.
6. Someone who only changed their account email to the buyer's never confirms it, so the order stays a guest order.

## Rules and edge cases
- A matching account email alone never adds an order or its points.
- WooCommerce 11.0+: points follow WooCommerce's own email confirmation.
- WooCommerce 10.x: YayLoyalty sends its own confirmation link. It is sent only for a guest order whose billing email matches the account email, and that can still earn.
- The link works once, only for the account that asked, only while that account's email still matches the order, and expires after 24 hours, like WooCommerce's.
- At most one confirmation email per order per hour, and a daily cap per account. Requests over the limit show the same notice and send nothing.
- The email reads: subject "Add your order #[order] to your rewards"; text "Someone signed in to [site] asked to add this order to their rewards account. If that was you, click below within 24 hours. If not, ignore this email."; button "Add my order". The guest-orders item in this version uses the same email.
- Same in Lite and Pro.

## Out of scope
- Making WooCommerce confirm a changed account email.

## Done when
- [ ] A shopper who changes their account email to a guest buyer's address cannot claim that buyer's orders or see their details.
- [ ] On WooCommerce 11.0+, guest orders' points are added only after WooCommerce confirms the shopper's email.
- [ ] On WooCommerce 10, Claim points on a matching guest order sends an email to the order's billing address and adds nothing yet.
- [ ] Opening that link while signed in to the same account adds the order and shows the usual confirmation.
- [ ] A wrong, missing or someone else's order number shows the same notice as a correct one.
- [ ] The link opened from another account, a second time, or after 24 hours, adds nothing.
- [ ] A second Claim points on the same order within an hour sends no new email, and the notice stays the same.

## Open questions
None

## For developers
- Cause: `Engine/Storefront/AccountClaimOrder.php:76-95`: the only proof is billing email equal to account email.
- WooCommerce 11.0+: hook `woocommerce_customer_email_verified` / `woocommerce_update_new_customer_past_order`; 10.x: own link.
- Build with R-23 (`docs/briefs/R-23-…`): its claim link carries the order key and may replace the email-match claim.
