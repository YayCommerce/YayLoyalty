---
item: R-49
title: A guest order can be claimed by changing the account email to the buyer's
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-49 A guest order can be claimed by changing the account email to the buyer's

<!-- yay:links -->
[R-49](../roadmap/v1.1.2.md#r-49-a-guest-order-can-be-claimed-by-changing-the-account-email-to-the-buyers)
<!-- /yay:links -->

## In one line
Claiming a guest order from My Points needs proof that the shopper reads the order's email inbox. Then nobody can take a stranger's order, points and address by changing their account email.

## Problem
- The "Missing points from a guest order?" form on My Account › My Points adds an order when its billing email equals the account email.
- WooCommerce lets a signed-in shopper change their email in Account details without confirming it.
- So anyone can set their email to a guest buyer's, type order numbers one after another into the form, and take each match. They then see the buyer's address, phone and items under My Account › Orders, and earn the points.
- How we know: code review of v1.1.1, 2026-12-18. Confirmed in our code; not yet reproduced on a site.

## What the user sees
1. A signed-in shopper types an order number under "Missing points from a guest order?" and clicks Claim points.
2. The order is not added yet. The notice says an email was sent to the address on the order, with a link to add it.
3. The notice is the same whether or not the order exists or matches, so the form reveals nothing about anyone's orders.
4. The email goes to the order's billing address. Its button opens My Account.
5. Signed in to the account that asked, the link adds the order and shows today's confirmation that the order is now in the account, with the points earned or pending.
6. Someone who only changed their account email to the buyer's never gets the email, so the order stays a guest order.

## Rules and edge cases
- A matching account email alone never adds an order through the claim form.
- The email is sent only for a guest order whose billing email matches the account email, and that can still earn.
- The link works once, only for the account that asked, and only while that account's email still matches the order.
- Repeated requests for the same order don't send a flood of emails.
- Orders WooCommerce itself links to an account, and the claim link in the order email, follow the guest-orders item in this version.
- Same in Lite and Pro.
- Orders already taken before 1.1.2 are not moved back. Each claim left the order note "Claimed by the customer from My Account → My Points." for the merchant to check.

## Out of scope
- Making WooCommerce confirm a changed account email.
- Finding and reversing past wrongful claims automatically.

## Done when
- [ ] A shopper who changes their account email to a guest buyer's address cannot claim that buyer's orders or see their details.
- [ ] Claim points on a matching guest order sends an email to the order's billing address and adds nothing yet.
- [ ] Opening that link while signed in to the same account adds the order and shows the usual confirmation.
- [ ] A wrong, missing or someone else's order number shows the same notice as a correct one.
- [ ] The link opened from another account, or a second time, adds nothing.

## Open questions
- Email link, or asking for a detail only the buyer knows (such as billing postcode)? Leaning: email link; it reuses the claim link the guest-orders item adds to order emails.
- How many claim emails per order and per account? Leaning: one per order per hour, and a daily cap per account.
- Exact notice and email wording. Leaning: write it with the guest-orders item so both read the same.

## For developers
- Cause: `Engine/Storefront/AccountClaimOrder.php:76-95`: the only proof is billing email equal to account email.
- Coordinate with R-23 (`docs/briefs/R-23-…`): its claim link carries the order key and may replace the email-match claim.
