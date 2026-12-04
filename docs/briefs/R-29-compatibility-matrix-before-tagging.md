---
item: R-29
title: Compatibility matrix before tagging
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-29 Compatibility matrix before tagging

<!-- yay:links -->
[R-29](../roadmap/sprint-4.md#r-29-compatibility-matrix-before-tagging)
<!-- /yay:links -->

## In one line
Before 1.1.1 ships, one recorded test run proves the main loyalty flows work in every edition and checkout, with and without YayPricing and YayCurrency.

## Problem
- Every bug fixed since 1.1.0 sat where two features, or a feature and a checkout or integration, meet. Each feature's own tests passed.
- There is no single list of combinations to check before a release, so each release re-discovers them.
- In the first sprint, a manual edge-case run on a test site found a bug and five gaps the automated tests had missed. Requested by the product owner on 2026-12-04.

## What the user sees
This item is for the team, not merchants. The visible result is a release that works when several features are on at once.
1. The tester opens the 1.1.1 compatibility checklist: one row per flow, six setup columns.
2. Columns: Lite classic checkout; Lite block checkout; Pro classic; Pro block; Pro block with a YayPricing cart discount rule; Pro classic with YayCurrency paying in a second currency.
3. Flows: earn on a completed order; redeem points as a discount; coupon, free shipping and free product rewards; tier multiplier on earning.
4. More flows: a referred friend's discount and the advocate's payout; a full and a partial refund; a subscription renewal; the daily earning limit; the new visibility switches; the placements.
5. Pro-only flows are run only in Pro columns.
6. For each cell the tester marks pass, fail with a bug id, or not applicable, with the date and site.
7. Cells covered by an existing browser test can be marked from that test's run.

## Rules and edge cases
- The run uses the 1.1.1 test build sent to QA, not a development copy. A pass means the flow does what the readme and its roadmap item promise.
- A failure is either fixed before release, or accepted by the product owner in the release brief's open questions, with a bug or backlog note.
- The checklist is kept with the plugin's docs, so 1.1.2 and later releases reuse and extend it.
- One extra row: upgrade a 1.1.0 store holding balances, a tier, a pending referral and one reward of each type; all of it survives.

## Out of scope
- Automating every cell as a browser test.
- Themes and page builders beyond the defaults (Storefront and Twenty Twenty-Five).
- Other Yay plugins than YayPricing and YayCurrency.

## Done when
- [ ] A checklist with the flows and setups above is saved with the plugin's docs.
- [ ] Every applicable cell is marked for the 1.1.1 release candidate, with date and site.
- [ ] No cell is marked fail without a shipped fix or a written acceptance by the product owner.
- [ ] The upgrade row from a 1.1.0 store with data passes.

## Open questions
None

## For developers
- Existing browser specs to reuse: `tests/e2e/specs/` (redeem classic and block, earn on completed order, referral checkout, renewal campaign, launcher, page builder Elementor and others); flows in `docs/knowledge/e2e.md`.
- `/yay:release` checks the release brief's criteria; link the checklist from `release-1.1.1.md`.
- Keep the checklist at `docs/releases/compat-checklist.md`, a column of marks per release; the test build is `/yay:release --bundle`.
