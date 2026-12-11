# Release 1.1.1

[Roadmap](README.md) · [Items in 1.1.1](v1.1.1.md)

<!-- Written by hand: `yayh roadmap` never rewrites this file. Use plain words a leader or support can read: what people see, not class or table names. -->

## Goal
<!-- One paragraph: what this release is for, who gets what, and why these items. -->
1.1.1 is the stabilise-and-control release after the large 1.1.0. It adds no new loyalty features. It fixes what 1.1.0 promised but doesn't do (milestone campaigns that never pay, a Pro Custom CSS box that does nothing, which now applies safely), makes the 1.1.0 features give one predictable result when a store uses them together (tiers, renewals, the daily limit, referrals, licence expiry, queued emails), and gives merchants in both Lite and Pro control over every loyalty element shoppers see, placeable the same way as a shortcode, a block or a page builder widget. It adds privacy export and erase. Decided by the product owner on 2026-12-04: it ships at the end of Sprint 4 (~2027-01-07) instead of 2026-12-10, with no earlier release just for the milestone campaigns.

## Release criteria
<!-- Each line is something that must be true to ship, checked by /yay:release before it tags. Tick it when it's verified, with where (staging, a test site, the e2e run). -->
- [x] Every item in this version works end to end on a test site, for every edition it names — checklist parts C and D, 2026-12-10 and 11
- [x] First-order, Nth-order and spend-milestone campaigns pay once when the qualifying order completes, and a refund that takes the customer back under the milestone reverses them — scenario 1, first run on rc.1, again on rc.4
- [x] Tools › Export Personal Data includes a customer's loyalty data, and erasing anonymises it while the store's point totals stay the same — scenario 3 on rc.1
- [x] CSS a Pro merchant saves in Design › Custom CSS applies on the storefront, and parts that would load outside resources are removed on save — scenario 3 on rc.1, saved again on rc.4
- [x] Every award from one order uses the tier held when the order was placed, and a renewal whose campaign is skipped earns the normal order points, with tiers, renewals and the daily limit all on — scenario 2 on rc.1
- [x] A removed referral discount stays off for that cart session; Pro with no active key earns nothing for new events and sends no loyalty email, with an admin notice; when the key is activated, work started before the pause finishes (orders placed before it earn, due referral payouts are paid, queued emails go out); an expired key keeps everything working; a queued loyalty email survives deactivate and reactivate — scenario 3 on rc.1; the pause and the late order and payout again on rc.4
- [x] In Lite and Pro, each storefront element can be turned off on one settings screen, and the storefront follows on classic and block pages — parts A and D on rc.1; Lite's switches again on rc.4
- [x] A store upgraded from 1.1.0 shows exactly what it showed before until the merchant changes a display setting — Pro and Lite upgrades by upload on rc.4
- [x] The balance, ways to earn, ways to redeem and redeem card each exist as a shortcode, a block and an Elementor, Bricks and Divi widget with the same options, and render the same — scenario 3 on rc.1, Bricks and Divi included
- [x] One recorded [compatibility run](../releases/compat-checklist.md) (Lite and Pro, classic and block checkout, YayPricing and YayCurrency on and off) has no open failure — checklist, Runs, rc.4. Not run: activating a real licence
- [x] Lite contains no Pro-only feature, and the Lite zip passes the build validator — `validate-build.php` and Lite's screens on rc.4
- [x] Upgrading from 1.1.0 keeps every balance and ledger row — Pro and Lite upgrades by upload on rc.4: same balances and ledger rows

## Out of scope
<!-- What people might expect in this release, and where it goes instead (a later version, Later, dropped). -->
- Referral link and tier progress as shortcodes and blocks: 1.1.2 (R-30).
- Guest orders earning without typing an order number: 1.1.2 (R-23).
- Display-only fixes where features meet: how the order screen and emails label free rewards (BL-26, BL-27, BL-35), currency-sized defaults for new rewards (BL-38), the free product picker (BL-37): 1.1.2.
- Per-shopper display conditions (by role or tier) for each element: Later.
- Cut first if late: R-28 (the options beyond the redeem card block), then R-25.

## Risks
<!-- What could go wrong for merchants or shoppers, and what limits it. -->
| Risk | Impact | Mitigation |
|---|---|---|
| A new display setting defaults to off | Upgraded stores lose loyalty elements without noticing | Every new switch defaults to what the store shows today; an upgrade test from 1.1.0 data |
| Harmony decisions stall the work | Sprint 3 slips | Each open question has a proposal below; it applies unless someone objects within 2 working days |
| Too many switches | Merchants can't find the one they need | Group switches by page (product, cart, checkout, My Account) on one screen |
| Holiday sprint (Sprint 4) runs short | Release moves past 2027-01-07 | Parity and the compatibility run are the only Sprint 4 items; cut R-28's options first |
| Pausing earning for Pro with no key | Stores that never activated their key stop earning after upgrading | The admin notice on every YayLoyalty screen, and the 1.1.1 changelog says it plainly |

## Open questions
<!-- Each has a proposal that the work follows until someone answers it. Fill Answer (with who and when) once it's decided. -->
| # | Question | Proposal | Answer |
|---|---|---|---|
| 1 | Do the display switches ship in Lite too? | Yes, in both editions | Yes, both editions. Product owner, 2026-12-04 |
| 2 | Ship an early 1.1.1 just for the milestone campaigns? | No | No; 1.1.1 ships once at the end of Sprint 4. Product owner, 2026-12-04 |
| 3 | Which tier do all awards from one order use (BL-39)? | The tier the customer had when the order was placed | The tier when the order was placed. Product owner, 2026-12-04 |
| 4 | When the daily limit skips a renewal award that replaces order points, does the order earn its order points (BL-22)? | Yes, the order points, still under the daily limit | Yes, normal order points. Product owner, 2026-12-04 |
| 5 | When the friend removes the referral discount at checkout, does it come back (BL-14)? | No; it stays off for that checkout | No while the cart session lasts; back in a new session. Product owner, 2026-12-04 |
| 6 | Does Pro with no active key (never activated or revoked) also stop earning and loyalty emails (BL-15)? | Only hide the storefront | Stop earning and emails too; an expired key is not affected. Product owner, 2026-12-04; work started while the key was active (orders placed, due referral payouts, tier reviews, queued emails) finishes when the key is activated again |
| 7 | Do loyalty emails queued when the plugin is deactivated survive (BL-41)? | Keep them, drop any more than 7 days late | Keep them. Product owner, 2026-12-04 |
| 8 | Does the Custom CSS box get hidden or applied? | Apply it safely | Apply safely. Product owner, 2026-12-04 |
