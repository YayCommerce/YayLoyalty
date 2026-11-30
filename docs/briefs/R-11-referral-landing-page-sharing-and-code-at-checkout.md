---
item: R-11
title: Referral landing page, sharing and code at checkout
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-11 Referral landing page, sharing and code at checkout

## In one line
A friend who opens a referral link lands on a page that explains the offer. Advocates share from My Account or the launcher, and a friend who lost the link can type the code at checkout.

## Problem
- A referral link opens the home page with no word about the offer (wireframe artboard 1g, 2026-11-17).
- Advocates can only copy a long link: no share buttons, no code to read out (artboards 1d, 1e).
- A friend who lost the link's cookie, or switched device, can't be credited.

## What the user sees
1. Marta's My Account → Referrals shows a short link ending in her code "BERGSTROM-4K2", and the code, each with Copy. Below: "Share by email", "WhatsApp", "Facebook", "X", and on a phone one "Share" button for the share sheet.
2. Signed in, Marta opens the launcher. A "Refer a friend" card shows the offer heading, Copy link and Share.
3. Her friend opens the link. A landing page in the store's theme reads "Marta sent you $10 off your first order", with the offer sentence, "Create account" and "Start shopping".
4. "Create account" opens WooCommerce's sign-up, credited to Marta as today.
5. Other path: a friend without the link ticks "Create an account" at checkout and types "BERGSTROM-4K2" in the coupon field. The total shows "Referral discount −$10.00" and the account is credited to Marta.
6. A typed code wins over a cookie from another advocate's link.

## Rules and edge cases
- The landing page and the typed code follow today's rules: programme live, code belongs to an existing customer, first order only, minimum order, never yourself.
- An unknown code, or the programme off, sends the link to the home page with nothing set.
- A signed-in visitor opening a link goes to the home page; existing customers are never credited.
- A guest typing a code without creating an account sees "Create an account at checkout to use a referral code."
- An existing customer with an order typing a code sees "Referral codes are for new customers." A code typed under the minimum sees the same message the minimum gives today.
- Codes ignore letter case. Removing the code, or dropping under the minimum, loses the discount as today.
- Links copied before this update keep working. My Account, the launcher and the customer drawer show the short link from now on.
- The share card shows wherever the Referrals tab shows today. Lite shows nothing.

## Out of scope
- A page editor for the landing page.
- Other share networks.
- Codes the customer chooses themselves.

## Done when
- [ ] Opening a short link signed out shows the landing page with the advocate's first name, the offer and "Create account". Signing up from it creates a Pending referral for that advocate.
- [ ] My Account → Referrals and the launcher card show the short link, the code and the share buttons. On a phone, "Share" opens the share sheet with the link.
- [ ] A new shopper who creates an account at checkout and types a valid code gets "Referral discount" on a qualifying cart, in classic and block checkout.
- [ ] A shopper who opened advocate A's link and types advocate B's code at checkout is credited to B.
- [ ] A guest without an account, or a customer with a past order, typing a code sees the matching message and no discount.
- [ ] An unknown code link, or any link with the programme off, lands on the home page. Links copied before this update still credit the advocate.

## Open questions
- Where is the code typed: in WooCommerce's coupon field, or a separate "Referral code" field? Leaning: the coupon field, which both checkouts already have.
- Does a customer who signed up recently, with no referral and no order yet, get credited by typing a code? Leaning: yes, within the cookie window from their signup.
- Which share buttons? Leaning: these four plus the share sheet, no setting.
- What if a store coupon has the same code as a customer's referral code? Leaning: the store coupon wins, and the referral code is never applied.
- What shows when WooCommerce account creation is turned off on My Account? Leaning: hide "Create account" and keep "Start shopping".

## For developers
- The short link needs a rewrite rule; the Referrals endpoint already keeps its own rewrite stamp.
- Block checkout creates the account after the order. The typed code must be credited the same way the cookie is there today.
