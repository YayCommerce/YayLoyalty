---
id: BL-80
title: Remember how the cart showed tax when a referral hold starts
kind: deferred
status: open
from: P-37
affects: []
default: each refund check reads the store's tax display as it is now
decision:
created: 2026-12-24
---

# Remember how the cart showed tax when a referral hold starts

<!-- yay:links -->
[P-37](../plans/a-partial-refund-during-the-hold-keeps-the-referra.md)
<!-- /yay:links -->

`ReferralQualifier::kept_base()` reads `woocommerce_tax_display_cart` on every refund and at a payout with refunds. An order of $45 plus $9 tax qualifies for a $50 minimum while the cart shows tax. If the store switches to prices without tax during the hold and then refunds anything, even shipping, the referral is rejected at $45.

Rare: it needs a changed store setting and a refund in the same hold. The fix is to store the display used when the hold starts with the referral's terms and read it back in the later checks.
