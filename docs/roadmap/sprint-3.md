## Sprint 3 (2026-12-11 → 2026-12-24)

Goal: 1.1.1: features agree when used together (tiers, renewals, referrals, licence, queued emails) and merchants control every storefront element from one settings screen; plus guest orders earn for 1.1.2.

### R-3 Page builder widgets for Elementor, Bricks and Divi
- status: done
- size: L
- editions: pro, lite
- why: requested 2026-11-13 for 1.1; the balance, ways to earn, ways to redeem and redeem card exist only as blocks and shortcodes today
- acceptance: In Elementor, Bricks and Divi a merchant drags in the points balance, ways to earn, ways to redeem and redeem card widgets, sees a live preview in the builder, and they render the same as the shortcodes; a site without the builder loads no builder code
- target: 1.1.0
- started: 2026-11-16
- built: 2026-11-16
- merged: 2026-11-16

### R-23 Guest orders earn without a hunt: claim links, WooCommerce order linking and a cut-off
- status: todo
- size: M
- target: 1.1.2
- editions: free, pro
- from: BS-8
- why: Plugin review 2026-12-01 (BS-8): guests earn only by typing an order number on My Points, orders WooCommerce links to the account never earn, and claims have no age limit
- acceptance: Guest orders earn without typing an order number: WooCommerce-linked orders earn, and a claim link in the order email claims the order
- brief: docs/briefs/R-23-guest-orders-earn-without-a-hunt-claim-links-wooco.md

### R-25 Feature harmony: tier and renewal awards
- status: todo
- size: M
- target: 1.1.1
- editions: pro
- from: BL-39
- why: requested 2026-12-04 for 1.1.1: features must agree when used together; open decisions BL-39 (which tier one order's awards use) and BL-22 (renewal skipped by a gate or the daily limit earns nothing)
- acceptance: Every award from one order uses the tier the customer had when the order was placed, even when that order promotes them; a renewal whose campaign is skipped by a condition or the daily limit earns the normal order points instead of nothing
- brief: docs/briefs/R-25-feature-harmony-tier-and-renewal-awards.md

### R-26 Feature harmony: referral discount, unlicensed Pro and queued emails
- status: todo
- size: M
- target: 1.1.1
- editions: free, pro
- from: BL-14
- why: requested 2026-12-04 for 1.1.1: open decisions BL-14 (friend removes the referral discount), BL-15 (what unlicensed Pro still does) and BL-41 (deactivating drops queued loyalty emails)
- acceptance: A removed referral discount stays off for that cart session; Pro with no active key earns nothing for new events and sends no loyalty email, with an admin notice; on activation, work started before the pause finishes (orders placed before it earn, due referral payouts are paid, queued emails go out); queued emails also survive deactivate and reactivate
- brief: docs/briefs/R-26-feature-harmony-referral-discount-unlicensed-pro-a.md

### R-27 Storefront display settings
- status: todo
- size: L
- target: 1.1.1
- editions: free, pro
- why: requested 2026-12-04 for 1.1.1: admins can toggle only the product and thank-you messages; the launcher can't be turned off, the redeem card always shows on cart and checkout, and My Points sections can't be hidden
- acceptance: On Design › Visibility, in Lite and Pro, a merchant turns off the launcher, the redeem card on cart and on checkout separately, the new-points notice, and each My Points section, and the storefront follows on classic and block pages; an upgraded store shows exactly what it showed before
- brief: docs/briefs/R-27-storefront-display-settings.md
