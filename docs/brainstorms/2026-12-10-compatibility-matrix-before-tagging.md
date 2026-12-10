---
id: BS-16
title: Compatibility matrix before tagging
status: decided
from: R-29
decision: One checklist, existing specs on the QA zip, the rest by hand
picture: skipped brief R-29 covers it
mockup:
created: 2026-12-10
---
# BS-16 Compatibility matrix before tagging

<!-- yay:links -->
[R-29](../roadmap/v1.1.1.md#r-29-compatibility-matrix-before-tagging) · [R-29 brief](../briefs/R-29-compatibility-matrix-before-tagging.md)
<!-- /yay:links -->

## Problem
Every bug fixed since 1.1.0 sat where two features, or a checkout and an integration, meet (B-8 is the latest). Each release rediscovers which combinations to check. The brief (ready) decides the rows, the six columns, the rules and done when; this file only decides how the run is made.

What I checked:
- **The brief's two rules collide today.** It wants the run on the QA test build, and lets an existing browser test mark a cell. But the browser site runs the source checkout (`tests/e2e/.wp-env.json` maps `../..`), so a green spec says nothing about the zip.
- **The specs can nearly run on the zip.** The address already comes from `E2E_BASE_URL` (`tests/e2e/playwright.config.ts`). What ties them to the source site is WP-CLI's fixed working folder (`tests/e2e/fixtures/test.ts`) and the seed's `wp plugin activate yayloyalty`: the Pro zip's folder is `yayloyalty-pro`.
- **The zip site exists.** `yayh release ui <zip> out=<dir> --keep` starts a separate wp-env site from the zip, and `YAY_UI_PLUGINS` / `YAY_UI_THEMES` add plugins and themes to it. It drops the e2e seed, so the site starts empty.
- **The run would use older versions than we claim.** The browser site pins WordPress 7.1.3 and WooCommerce 11.2.1; the readme and plugin header claim 7.2 and 11.3.1.
- **The partner plugins are on this machine:** YayPricing Pro 3.6.0, YayCurrency 3.3.5, WooCommerce Subscriptions 9.4.1 (a downloaded zip). The 1.1.0 zips for the upgrade row are in `release/`.

## Direction
**One checklist, existing specs on the zip, the rest by hand.** Size M, as on the roadmap: S of preparation, then about a day of running.

1. **The checklist**, `docs/releases/compat-checklist.md`: the brief's flows split into 14 rows so each has one result (earn, points discount, coupon reward, free shipping, free product, tier multiplier, friend's discount, advocate payout, full refund, partial refund, renewal, daily limit, visibility switches, placements), by the brief's 6 columns. Eight rows are Pro only, so 16 of the 84 cells are not applicable and **68 are run**, plus the upgrade row. Each row says the steps and the exact result expected. Marks go in one section per release, with the date, site, zip sha256 and versions.
2. **Specs on the zip site.** Let the fixture's working folder and the seed's plugin folder come from the environment, defaulting to today's values. A spec marks only the columns it really visits; a pass on the source site marks nothing.
3. **The run**, one site state at a time: Pro block and classic, then YayPricing on, then YayCurrency on alone, then Lite on a wiped site (so Pro data can't hide a Lite fault), then the upgrade from the 1.1.0 zip. WordPress and WooCommerce at the versions the readme claims.
4. **A failure** becomes a bug (`/yay:debug`), and its cell is run again on the next test build. A fix that touches earning or redemption reruns the whole column, not the one cell.

Steps 1 and 2 can start now. Step 3 waits for the test build only: R-28, whose block and options the placements row tests, is merged (#286).

**Why this one:** it's the only way to meet both of the brief's rules, and the next release reuses everything but the marks.
**What would change my mind:** if the specs need more than about half a day to run on the zip site, drop step 2 and run every cell by hand.

## Discarded
- **Mark cells from today's spec runs:** free, but those test the source checkout, which the brief rules out.
- **Every cell by hand:** no test code to touch, but it repeats what the specs already prove, at every release.
- **A browser test per cell:** the brief puts it out of scope.

## Risks and edge cases
- **Not covered by the six columns:** YayPricing on classic, YayCurrency on block, either one in Lite, both at once. The brief chose this; the checklist says so, so a pass isn't read as more.
- **Known open notes will look like failures:** BL-26 and BL-27 (how orders treat free rewards) are deferred to 1.1.2. List them on the checklist beside their rows, so a tester doesn't file them again; the product owner still accepts them in writing.
- **Cells leak into each other** on a shared site: a daily limit, a tier or a switch left on changes the next row. Use a fresh customer per cell and put the setting back.
- **Licence:** the zip site needs the placeholder licence the e2e seed stores, or Pro shows its Licenses page and hides the storefront.
- **Renewal:** the repo's spec uses a stand-in for WooCommerce Subscriptions. The cell counts only with the real plugin, which must not be committed.
- **Upgrade row:** balances, a tier, a pending referral and one reward of each type need Pro. Also upgrade a Lite 1.1.0 store with balances: both editions ship. Create the data on 1.1.0 through the screens, never by inserting rows.
- **Not browser-checkable here:** the site has no mailer, so "email sent" isn't a pass condition in any row.

## Open questions
None
