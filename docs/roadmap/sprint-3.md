## Sprint 3 (2026-12-11 → 2026-12-24)

Goal: Referral growth: the landing page with sharing and code at checkout, and the overview report; plus referral events in the activity timeline, tier-point labels on adjustments, and balance export for the largest stores.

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
- acceptance: Orders WooCommerce links to a customer's account earn their points, a guest's thank-you page and order emails offer a create-an-account link that claims the order with no number to type, and a merchant can set how many days back guest orders may be added (no limit by default); an account whose email only matches, with no order number, key or verified email, can't take someone else's order
