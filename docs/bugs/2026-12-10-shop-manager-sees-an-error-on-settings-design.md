---
id: B-11
title: Shop manager sees an error on Settings Design
status: fixed
severity: medium
editions: [pro, lite]
found_in: 1.1.1-rc.1
fixed_in: 1.1.1
branch: fix/b-11-shop-manager-sees-an-error-on-settings-design
pr: 292
created: 2026-12-10
---
# B-11 Shop manager sees an error on Settings Design

## Symptoms
A shop manager opens Settings › Design: an error toast appears and the launcher preview stays empty.

## Environment
YayLoyalty 1.1.1-rc.1 built zip, WordPress 7.2, WooCommerce 11.3.1, HPOS on, PHP 8. Seen in P-20's browser run.

## Repro steps
1. Log in as a user with the Shop manager role.
2. Open YayLoyalty › Settings › Design.

## Root cause
`includes/Controllers/DesignRestController.php:57`: `POST /design/preview` requires `Capabilities::MANAGE_SETTINGS`, while reading the same screen (`GET /design`, line 30) requires `Capabilities::VIEW`. A shop manager has VIEW only, so the preview answers 403. Confidence: high.

**Why now:** since the launcher preview shipped.
**Blast radius:** the setup wizard's preview (administrators only, unchanged). The preview stores nothing.

## Fix options
1. Require VIEW, as reading the design does (recommended).
2. Hide the preview from shop managers: they keep a screen without its main part.

## Regression test proposal
[integration] test_a_shop_manager_can_preview_the_design (tests/php/integration/Controllers/DesignRestControllerTest.php).

## Fix
The preview now requires VIEW, like reading the design; saving and resetting still require MANAGE_SETTINGS. Verified: the new test fails without the fix (403) and passes with it.
