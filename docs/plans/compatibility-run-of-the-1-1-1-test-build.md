---
id: P-20
title: Compatibility run of the 1.1.1 test build
status: done
from: BS-16
roadmap: R-29
design:
picture: skipped nothing visible
mockup:
type: chore
branch: chore/p-20-compatibility-run-of-the-1-1-1-test-build
pr: 299
checked: 71f80d8c
editions: [pro, lite]
created: 2026-12-10
---
# P-20 Compatibility run of the 1.1.1 test build

<!-- yay:links -->
[PR #299](https://github.com/YayCommerce/YayLoyalty/pull/299) · [BS-16](../brainstorms/2026-12-10-compatibility-matrix-before-tagging.md) · [R-29](../roadmap/v1.1.1.md#r-29-compatibility-matrix-before-tagging) · [R-29 brief](../briefs/R-29-compatibility-matrix-before-tagging.md)
<!-- /yay:links -->

## Goal
Before 1.1.1 is tagged, the Lite and Pro zips built by `scripts/run.sh` are installed on a clean test site and the whole plugin is driven in a browser, with its features **switched on together**. Every failure leaves with a proven cause, and is fixed, or waiting on a decision the user was asked for.

Done means:
- `docs/releases/compat-checklist.md` holds every screen, scenario and setup below, each marked with date, site, zip sha256 and the evidence seen.
- The brief's done-when holds: every applicable cell is marked for the release candidate, no fail without a shipped fix or a written acceptance, and the 1.1.0 upgrade passes.
- The same store also runs beside YayCurrency, YayMail, YayPricing, YayExtra, YayWholesale and YayCheckout, alone or grouped as T9 says, and all six at once.

## Decisions
- D1 One checklist, the existing specs on the zip, the rest by hand (BS-16).
- D2 Scope is wider than the R-29 brief: every screen and function, and YayMail, YayExtra, YayWholesale and YayCheckout besides YayPricing and YayCurrency (user, 2026-12-10). The brief lists other Yay plugins as out of scope and stays unedited; the checklist marks those rows "beyond the brief".
- D3 **Features are tested together, not one by one** (user, 2026-12-10). One store has everything on, and a scenario crosses many features in a single order or customer; the brief's cells are marked from the scenario step that shows them. This replaces BS-16's "fresh customer and reset per cell": what one feature leaves behind for the next is what's being tested. Fresh customers start only at a scenario's beginning.
- D4 **Only what was seen counts** (user, 2026-12-10). A pass needs the screen, order, ledger row or email looked at on the zip site in this run. Reading code never marks a cell, and neither does a pass on the source site or in an old plan. What can't be run is marked `not run` with the reason.
- D5 When a step fails: reproduce it, then turn features off one at a time until it passes, to name the pair that clashes. The cause is written down with `file:line` **and** the run that confirms it (user, 2026-12-10).
- D6 Simple means: proven cause, one or two files, about 30 lines, one obvious right result, and no change to stored data, points or money rules, or what Lite offers. Simple is fixed at once with `/yay:fix` on its own `B-<n>` branch and PR. Anything else: stop on that failure, ask the user with 2-3 options and a pick, and go on with scenarios it doesn't touch (user for the rule, developer for the threshold).
- D7 Zips come from `scripts/run.sh release pro|lite 1.1.1-rc.<n> --no-prompt`, Pro first (user). Built in the plan's worktree, so the version stamp never touches the main checkout; it is reverted, not committed. Retests use a throwaway worktree of `dev-1.1.1` plus the open fix branches; the final marks come from a build of `dev-1.1.1` with the fixes merged.
- D8 The test site is its own wp-env folder that installs the zips through WordPress, not `yayh release ui --keep`: that one maps the zip's folder over the plugin, carries the source checkout's mapping into the Pro site's config, and can't show a real upload or upgrade (developer).
- D9 WordPress 7.2 and WooCommerce 11.3.1, the versions the readme claims (BS-16); HPOS on, one Pro scenario repeated with it off. Twenty Twenty-Five for block pages, Storefront for classic.
- D10 Partner versions: from WordPress.org YayCurrency 3.3.5, YayMail 4.4.8, YayExtra 2.1.1, Yay Wholesale B2B 1.2.6, YayCheckout 1.0.0; on this machine YayPricing Pro 3.6.0, YayMail Pro 4.4.9, WooCommerce Subscriptions 9.4.1. None is committed (developer).
- D11 Emails are checked by capturing them: a test-only mu-plugin stores each message instead of sending it, so "email sent" is a pass condition after all (developer).
- D12 The browser is Playwright's Chromium, with each step's screenshot looked at; Claude in Chrome for what can't be scripted. The scripts are throwaway, since automating each cell is out of the brief's scope. Evidence goes in `.yay/reports/R-29/` (gitignored) (developer).

- D13 Bricks 2.4.5, Divi 4.27.1 (the Divi theme) and Elementor Pro 4.4.0 join T7's placements, from the user's own copies, never committed (user, 2026-12-10). `ds-divi-widget-builder.zip` is a Divi add-on and isn't needed.
- D14 open (BL-59): the order note's wording when a limit holds back one campaign; kept as it is.
- D15 a WP_DEBUG notice at the upgrade, also in 1.1.0, is fixed by B-18 (user, 2026-12-11).

**Not in this plan:** real payment gateways, the other Yay plugins (YaySMTP, YaySwatches, YayReviews, YayBoost and so on), cutting the release.

## Coverage

**The checklist (T1)**
- Marks are the words `pass`, `fail B-<n>`, `n/a`, `not run`, `todo`. Expected numbers come from the readme, roadmap items and briefs, never from the code: code-derived numbers would pass any bug.
- **A Screens.** Pro and Lite: Dashboard, Customers and drawer, Campaigns (list, add, create, edit, performance), Rewards (list, modal per type), Settings (General, Expiry, Design, Emails), Tools, setup wizard, order screen and Orders list, Reviews, Plugins row and Licenses. Pro only: Ledger, Tiers, Referral (Referrals, Approvals, Settings). Storefront: shop, product, cart, checkout, thank-you, My Points, Referrals, launcher, guest and member. Each: opens, saves, survives a reload, empty and full state, 1280px and 375px, no console or PHP error; plus shop manager and customer access.
- **B The brief's matrix.** 14 flows by 6 columns and the upgrade row, as BS-16 splits them.
- **C Scenarios (T5-T8).** **D New in 1.1.1**, one row per done-when of R-8, R-9, R-15 and R-24 to R-28, and one per fixed bug B-4 to B-8, each naming the scenario that proves it. **E Partner plugins (T9).**

**Scenario 1 (T5)**
- A friend follows a referral link and signs up. Their first order carries the friend's discount, a points discount, a free product, free shipping and a merchant's coupon at once; paid items are removed and re-added mid-cart, and the friend's discount is removed. Completing it crosses first order, order count and spend milestone, meets the daily limit and promotes the tier. Every number then has to agree in cart, order, email, My Points, launcher, ledger, customer drawer and dashboard. The advocate's payout is held, approved and paid. Then a partial and a full refund, and the refund deleted.

**Scenario 3 (T7)**
- **Display:** all four placements, as shortcode, block, Elementor, Bricks and Divi element with different options, on one cart and one checkout page beside the built-in cards, under custom CSS with unsafe lines, while the Design switches go off and on; redeem in one card, watch the others, the launcher and the totals.
- **Licence:** place orders, leave a referral payout due and emails queued, remove the key, complete and place more, deactivate and reactivate the plugin, put the key back; nothing pays twice. An expired key keeps working.
- **Privacy:** export then erase a customer with a tier, expiring lots, a held referral and an open order; complete and refund that order; store totals don't move.
- **Data:** import balances, adjust, expire and remind, segments, CSV exports, in the middle of the above.

**Partner plugins (T9)**
- In this order: YayPricing (block) and YayCurrency in a second currency (classic), alone, as the brief's columns need; then YayMail, YayExtra, YayWholesale and YayCheckout together; then **all six at once**; then all six with Lite. A failure is narrowed down by turning plugins off one at a time.
- What each must show. YayCurrency: points and rewards right in both currencies, refund included. YayPricing: a cart rule and a loyalty-condition rule beside rewards, the free line untouched. YayMail 4.4.8: each loyalty email in its editor and as captured; then Pro 4.4.9 activates cleanly. YayExtra: points on a product with a paid option. YayWholesale: points and rewards at a wholesale price and role. YayCheckout: redeem card and friend's discount on its checkout. Also: the shared YayCommerce menu keeps every plugin.

## Tasks
- [x] T1 Write the checklist with no marks: parts A-E (Coverage), each step with its exact expected numbers worked out before the run, and the known open notes beside their rows (BL-9, BL-26, BL-27, BL-36, BL-48, BL-52, BL-56), so they aren't filed again — `docs/releases/compat-checklist.md` (new), linked from `docs/roadmap/release-1.1.1.md` [size: M]
- [x] T2 Build the test site: a wp-env folder with no YayLoyalty mapping, `release/` readable inside it, and the mail capture; the specs and seed take the site folder and plugin folder from the environment (`E2E_SITE_DIR`, `E2E_PLUGIN`), defaulting to today's values — `tests/e2e/zip-site/.wp-env.json` (new), `tests/e2e/zip-site/mu-plugins/mail-capture.php` (new), `tests/e2e/fixtures/test.ts` (`wp()`), `tests/e2e/bin/setup-env.sh`, `.gitignore` [size: M]
  - Paid and local plugins are zips in the gitignored `release/partners/`, unpacked inactive by `install.sh`. `WP_HTTP_BLOCK_EXTERNAL` stays on: YayCurrency rates are typed by hand.
  - If the specs need more than half a day to run here, drop them and run those cells by hand (BS-16).
- [x] T3 Build `1.1.1-rc.1` Pro then Lite with `scripts/run.sh`, put both in a bundle with their sha256, and upload each through Plugins › Add New on an empty site: activates, no PHP error, right name and version, Lite shows no Pro feature — `release/` [size: S]
- [x] T4 Make the everything-on Pro store through the screens, then run part A on it — `docs/releases/compat-checklist.md` (new) [size: L]
  - On together: tiers with Gold ×1.5 and Platinum ×2; every campaign type, with any/all conditions; a daily limit; batch expiry; referral with discount, minimum, hold and approval; points discount, coupon, free shipping and free product rewards, one of them tier-gated; custom CSS; every Design switch on; all emails on. Then run the existing specs against it once.
- [x] T5 Scenario 1, one customer's whole life, on block checkout, then classic, then block again with HPOS off (Coverage) — `docs/releases/compat-checklist.md` (new) [size: L]
- [x] T6 Scenario 2, subscriptions with tiers and limits: renewal campaigns that replace order points, one that misses its conditions, the daily limit used up, an early renewal from My Account, a tier change between placing and paying, a retry, a refund. Real WooCommerce Subscriptions — `docs/releases/compat-checklist.md` (new) [size: M]
- [x] T7 Scenario 3, the 1.1.1 changes crossing each other, on T5's customers (Coverage) — `docs/releases/compat-checklist.md` (new) [size: L]
- [x] T8 Lite on a wiped site (the loop on both checkouts, with placements, switches, refunds, expiry, import and privacy together), then upgrades: Pro and Lite 1.1.0 stores built through the screens and upgraded by upload, and Lite → Pro → Lite — `docs/releases/compat-checklist.md` (new) [size: L]
  - The Pro 1.1.0 store holds balances, a tier, a held referral and one reward of each type, used and unused. Before and after: same balances, ledger rows and storefront.
- [x] T9 Partner plugins on the everything-on Pro store, each time repeating T5's big order (Coverage) — `docs/releases/compat-checklist.md` (new) [size: L]
- [x] T10 Settle the failures as D5 and D6 say; build the next rc; rerun each failed step, and the whole scenario it sits in when the fix touched earning, redemption or tiers — `docs/bugs/` [size: L]
- [x] T11 Final pass on the zip of `dev-1.1.1` with the fixes merged: marks stamped with its sha256, knowledge updated (the zip site, emails can now be asserted), the results summed up for the release brief — `docs/releases/compat-checklist.md` (new), `docs/knowledge/e2e.md`, `docs/roadmap/release-1.1.1.md` [size: M] [risk: 1]

## Verify
- ✅ `php scripts/validate-build.php "$(ls -t release/yayloyalty-pro-1.1.1-rc.*.zip | head -1)" pro` → exit 0
- ✅ `php scripts/validate-build.php "$(ls -t release/yayloyalty-lite-1.1.1-rc.*.zip | head -1)" lite` → exit 0
- ✅ `! grep -nE '\| *todo *\|' docs/releases/compat-checklist.md` → exit 0
- ✅ `! grep -nE '\| *fail' docs/releases/compat-checklist.md | grep -vE 'B-[0-9]+|BL-[0-9]+'` → exit 0
- ✅ On the zip site: Plugins shows YayLoyalty Pro 1.1.1-rc.<n>, and the sha256 in the checklist equals `shasum -a 256` of that zip. — proof: `shasum -a 256` of both rc.4 zips → equal to the checklist; Plugins screen → YayLoyalty Pro Version 1.1.1-rc.4 (`final/six_plugins_php.png`)
- ✅ On the zip site, all six partners active: open the product, cart, checkout, My Points and YayLoyalty Dashboard → each opens, T5's big order completes with the checklist's numbers, and `debug.log` has no error from YayLoyalty. — proof: `final/six-pages.log` → product, cart, checkout, My Points and Dashboard open; `final/six-big.log` → the big order is €57.20 and earns 565, and its refund returns 1100; no YayLoyalty line in `debug.log`
- ✅ Pick any three `pass` marks in the checklist → each has a screenshot or a command output in `.yay/reports/R-29/` showing the expected number. — proof: `final/big-block.log` → $88.00 and 580 points; `final/fin2.log` → 0 while paused, 240 once after; `final/lite-pre.txt` and `lite-post.txt` → identical
- ✅ With `E2E_SITE_DIR` and `E2E_PLUGIN` unset, `yayh e2e run --grep @smoke` → passes on the source site as before. — proof: `yayh e2e run --grep @smoke` → 5 passed (`final/smoke.log`)

## Risks
- **Combined scenarios hide which feature broke.** D5's switch-off step answers it, at the cost of time per failure.
- **Size.** BS-16 counted about a day for the matrix alone; every screen and six partners make it about three (judgment). If time runs out before 2027-01-07, cut from the end: all six with Lite, then YayExtra, YayWholesale and YayCheckout, never the brief's matrix or the upgrades.
- **A wrong expected number reads as a bug.** Two sources that disagree is a question for the user, not a fix.
- **Placeholder licence:** the real licence server is never reached, so a real activation is `not run` and left for a person.
- **YayPricing Pro is a working copy with local edits,** not a release zip: confirm any failure there on a clean one before blaming YayLoyalty.
- **Roll back:** nothing here changes the product. Delete the test site (`/yay:cleanup`) and revert the one PR; each fix is its own PR.
