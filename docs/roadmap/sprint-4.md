## Sprint 4 (2026-12-25 → 2027-01-07)

Goal: Holiday sprint, kept light: shortcode, block and widget parity with a redeem card block, then the compatibility run, and ship 1.1.1 (~2027-01-07).

### R-4 Referral program
- status: done
- size: L
- editions: pro
- why: requested 2026-11-13 for 1.1; the referral trigger and customers.referral_code are reserved but not offered (CampaignTrigger::REFERRAL)
- acceptance: A customer copies their referral link from My Account → Referrals; a new customer who signs up through it gets the merchant's discount applied automatically on a qualifying first order, and once that order completes and the hold passes the advocate gets the points (the merchant can pay early or reject from Approvals); self-referrals, orders under the minimum, and orders refunded during the hold earn nothing
- target: 1.1.0
- note: Scope phased 2026-11-17 from the referral wireframe (1a-1g): 1.1.0 is the core slice in BS-3 'Revised' and UX-2; the report, landing page/sharing, fraud flags, emails and Lite upsell are R-10..R-14
- started: 2026-11-17
- built: 2026-11-18
- merged: 2026-11-18

### R-28 Shortcode, block and widget parity with a redeem card block
- status: todo
- size: L
- target: 1.1.1
- editions: free, pro
- why: requested 2026-12-04 for 1.1.1: the redeem card has Elementor, Bricks and Divi widgets but no WordPress block, and shortcodes, blocks and widgets take different options
- acceptance: Each placement (balance, ways to earn, ways to redeem, redeem card) exists as a shortcode, a block and an Elementor, Bricks and Divi widget with the same options (title, which parts show), and renders the same in each; a placement on a page where the program is off renders nothing
- brief: docs/briefs/R-28-shortcode-block-and-widget-parity-with-a-redeem-ca.md

### R-29 Compatibility matrix before tagging
- status: todo
- size: M
- target: 1.1.1
- editions: free, pro
- why: requested 2026-12-04 for 1.1.1: features must stay compatible; every bug fixed since 1.1.0 sat where two features or a checkout and an integration meet
- acceptance: Before 1.1.1 is tagged, one recorded run covers Lite and Pro, classic and block checkout, with YayPricing and YayCurrency on and off, across earning, redeeming, tiers, referrals and free rewards, with no open failure
- brief: docs/briefs/R-29-compatibility-matrix-before-tagging.md
