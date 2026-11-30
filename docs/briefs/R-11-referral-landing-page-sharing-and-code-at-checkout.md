---
item: R-11
title: Referral landing page, sharing and code at checkout
status: ready
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-11 Referral landing page, sharing and code at checkout

## In one line
A friend who opens a referral link lands on a page that explains the offer. Advocates share from My Account or the launcher, and a friend who lost the link types the code in a "Referral code" field at checkout.

## Problem
- A referral link opens the home page with no word about the offer (wireframe artboard 1g, 2026-11-17).
- Advocates can only copy a long link: no share buttons, no code to read out (artboards 1d, 1e).
- A friend who lost the link's cookie, or switched device, can't be credited.

## What the user sees
1. Referral → Settings gains "Share buttons": tick any of Email, WhatsApp, Facebook and X (all on by default).
2. Marta's My Account → Referrals shows a short link ending in her code "BERGSTROM-4K2", and the code, each with Copy. Below are the ticked share buttons, and on a phone one "Share" button for the share sheet.
3. Signed in, Marta opens the launcher. A "Refer a friend" card shows the offer heading, Copy link and Share.
4. Her friend opens the link. A landing page in the store's theme reads "Marta sent you $10 off your first order", with the offer sentence, "Create account" and "Start shopping".
5. Other path: a friend without the link ticks "Create an account" at checkout and types "BERGSTROM-4K2" in a new "Referral code" field. The total shows "Referral discount −$10.00" and the account is credited to Marta.
6. A typed code wins over a cookie from another advocate's link.

## Rules and edge cases
- The landing page and the typed code follow today's rules: programme live, an existing customer's code, first order only, minimum order, never yourself.
- An unknown code or the programme off sends the link to the home page. Codes ignore letter case.
- The "Referral code" field is separate from the coupon field, in classic and block checkout, and shows while the programme is live (decided 2026-11-30).
- A guest typing a code without an account sees "Create an account at checkout to use a referral code". A customer with a past order sees "Referral codes are for new customers". One who signed up within the cookie window, with no referral or order, is credited.
- New referral codes never match an existing store coupon code. Saving a store coupon whose code matches a referral code shows a warning (decided 2026-11-30).
- With no share button ticked, only Copy and the phone's "Share" show (decided 2026-11-30).
- With account creation off on My Account, the landing page hides "Create account".
- Links copied before this update keep working; every screen shows the short link from now on. Lite shows nothing.

## Out of scope
- A page editor for the landing page.
- Share networks beyond the four.
- Codes the customer chooses themselves.

## Done when
- [ ] Opening a short link signed out shows the landing page with the advocate's first name, the offer and "Create account". Signing up from it creates a Pending referral for that advocate.
- [ ] My Account → Referrals and the launcher card show the short link, the code and only the share buttons ticked in Settings. On a phone, "Share" opens the share sheet with the link.
- [ ] A new shopper who creates an account at checkout and types a valid code in "Referral code" gets "Referral discount" on a qualifying cart, in classic and block checkout. Typing advocate B's code after opening advocate A's link credits B.
- [ ] A guest without an account, or a customer with a past order, typing a code sees the matching message and no discount.
- [ ] Saving a store coupon with the text of an existing referral code shows the clash warning.
- [ ] An unknown code link, or any link with the programme off, lands on the home page. Links copied before this update still credit the advocate.

## Open questions
None

## For developers
- The short link needs a rewrite rule; the Referrals endpoint already keeps its own rewrite stamp.
- Block checkout creates the account after the order. The typed code must be credited the same way the cookie is there today.
