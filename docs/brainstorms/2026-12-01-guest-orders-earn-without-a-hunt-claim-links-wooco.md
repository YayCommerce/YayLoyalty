---
id: BS-8
title: Guest orders earn without a hunt: claim links, WooCommerce order linking and a cut-off
status: decided
from: R-23
decision: Links + WooCommerce linking + cut-off
created: 2026-12-01
---
# BS-8 Guest orders earn without a hunt: claim links, WooCommerce order linking and a cut-off

<!-- yay:links -->
[R-23](../roadmap/sprint-3.md#r-23-guest-orders-earn-without-a-hunt-claim-links-woocommerce-order-linking-and-a-cut-off) · [R-23 brief](../briefs/R-23-guest-orders-earn-without-a-hunt-claim-links-wooco.md)
<!-- /yay:links -->

## Problem
Shoppers who check out as guests earn nothing when the order completes (`docs/knowledge/architecture.md` Gates). Their only way to get the points is the "claim an order" form on My Account › My Points: they type an order number, and it's accepted when the order's billing email matches the account email (`includes/Engine/Storefront/AccountClaimOrder.php:66-111`). This came from the plugin review on 2026-12-01 (item 11). It reported three problems; the code confirms them, and the third has a different cause than it looked:

- **Few shoppers find it.** Nothing points a guest at the claim. The thank-you page shows points only to the signed-in owner (`ThankYouPoints.php:57`), and no email mentions it.
- **No age limit.** Any non-failed order the email ever placed can be claimed, and it earns at today's campaigns and multiplier (`AccountClaimOrder.php:77-128` awards through `OrderListener::on_awardable()`), including orders from before the program existed.
- **"Already in your account" orders can never earn.** WooCommerce itself links a guest's past orders to their account in two cases. It does this when the customer verifies their email (`woocommerce_customer_email_verified` → `wc_update_new_customer_past_orders()`, `woocommerce/src/Internal/CustomerEmailVerification/CustomerEmailVerification.php:41`), and when an admin clicks "link previous orders" (`woocommerce/includes/admin/reports/class-wc-report-customer-list.php:54`). Either way it sets the order's customer and fires `woocommerce_update_new_customer_past_order` per order (`woocommerce/includes/wc-user-functions.php:325-370`). YayLoyalty doesn't listen. The order changes owner with no status change, so `OrderListener` never sees it. The claim then refuses it because `customer_id === user_id` (`AccountClaimOrder.php:90`), and it never earns.

**Assumptions checked:**
- **Account emails aren't verified** by WordPress or by default in WooCommerce. The order number is the only proof a shopper owns a guest order. The review's suggestion, "list claimable orders on My Points", drops that proof. Anyone who registers with someone else's email would see that person's order numbers, dates and totals, and could take their points.
- **WooCommerce's order key** (`wc_order_…`, in every guest's order-received URL and order email) is a secret only the buyer has. It's stronger proof than the order number.
- **Orders placed while signed in during a paused program** also never earned. Paying them later would undo the pause, so they stay out, the same no-back-pay rule as the milestone campaigns (R-15 brief).

## Direction
**Prove ownership with what the buyer already has, link automatically when WooCommerce links, and stop claims at a merchant cut-off.** Three parts:

1. **WooCommerce's own linking earns.** Hook `woocommerce_update_new_customer_past_order`. Treat each linked order exactly like a successful claim: award it if completed, stage it if pending or on-hold, and settle earlier refunds. That's `AccountClaimOrder::claim()`'s tail from `set_customer_id()` on, moved into one shared method both paths call. This fixes "already in your account" for every order WooCommerce links, with no shopper action. The same cut-off and status rules apply.
2. **A claim link for guests.** On the thank-you page and in the customer's processing and completed order emails (processing is the one every guest gets right away; the points still arrive on completion), a guest with no account sees one line, for example "Create an account with this email to earn 180 points for this order". The link carries the order key. After sign-in or registration, My Points accepts the key as proof and claims the order: same billing-email check, no number to type. The order-number form stays as the fallback for older orders.
3. **A merchant cut-off.** A new setting in Settings › General, "Guest orders can be added for", in days. It's empty by default (no limit), so existing stores keep today's behaviour until the merchant sets one. The plugin stores no install date, so "before the program existed" can't be enforced; the day window is the only limit. Orders created before that window can't be claimed, linked for points or paid through a claim link. The claim says why ("This order is too old to earn points").

Size: **M** (one shared claim method, a hook, the thank-you/email line, the key-based claim route, one setting).

Why this one: it fixes all three problems without lowering the proof bar. Two of the three fixes need no shopper action at all: WooCommerce linking, and the link landing straight in their inbox.

What would change my mind: if the merchant base mostly runs WooCommerce's email verification, part 1 alone carries most of the value and part 2 could wait.

## Discarded
- **List the email's guest orders on My Points with one-click claims** (the review's suggestion): account emails aren't verified, so it shows and gives away a stranger's orders to anyone registering with their email.
- **Auto-claim every guest order with the email at registration:** same unverified-email hole, and with no shopper action it can't even be noticed.
- **Hold guest points by email until an account appears** (a new ledger state keyed on email): new storage and expiry rules for money nobody can see, for what the claim link already does.
- **Only a cut-off, no discovery:** fixes the liability but leaves the earning gap, the main complaint.

## Risks and edge cases
- **Existing data:** stores already have claimable old guest orders. With no limit by default they stay claimable, as today; a merchant who wants old orders kept out sets a window. WooCommerce linking (part 1) pays every eligible linked order unless a window is set.
- **Earning rates:** a claim or link pays at today's campaigns, as the claim does now. The cut-off bounds how far back.
- **Refunds:** an order refunded or cancelled before linking earns nothing; `settle_earlier_refunds()` already handles partial refunds before the claim.
- **Referrals:** BL-9 decided a claimed guest order doesn't count as the friend's first order. Linking and claim links must follow the same rule.
- **Bulk linking:** `wc_update_new_customer_past_orders()` links every past order of the email in one request (`limit => -1`). Each award is a ledger transaction, so a customer with hundreds of guest orders could slow verification. The cut-off limits it; heavy cases may need to defer to Action Scheduler.
- **Editions:** all of it is Lite. Emails go through WooCommerce's own templates, so YayMail-customised emails need their hook checked.
- **Caching:** the thank-you line is per order and per guest, so it must not be cached across visitors (order-received pages aren't cached by default).
- **Sequential order numbers:** the fallback form already maps them through `woocommerce_shortcode_order_tracking_order_id`.

## Open questions
None. Settled 2026-12-01: the cut-off has no limit by default, and the claim-link line goes in both the processing and completed emails.
