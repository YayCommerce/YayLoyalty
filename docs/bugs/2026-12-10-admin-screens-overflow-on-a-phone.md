---
id: B-10
title: Admin screens overflow on a phone
status: fixed
severity: low
editions: [pro, lite]
found_in: 1.1.1-rc.1
fixed_in: 1.1.1
branch: fix/b-10-admin-screens-overflow-on-a-phone
pr: 291
created: 2026-12-10
---
# B-10 Admin screens overflow on a phone

## Symptoms
At 375px wide, admin screens scroll sideways: Dashboard, Tiers and Settings › Emails in Pro; Dashboard, Rewards and Settings › Emails in Lite. Emails also does at 1280px, by 11px, and its Throttle field is squashed.

## Environment
YayLoyalty 1.1.1-rc.1 built zips, WordPress 7.2, WooCommerce 11.3.1, Chromium.

## Repro steps
1. Open the listed screens at 375px wide (Emails also at 1280px).
2. The page is wider than the window.

## Root cause
A grid or table that can't get narrower than its content. `apps/admin/src/pages/dashboard/components/DashboardPanel.tsx:8` (`DASHBOARD_ROW`) and `pages/tiers/TiersPage.tsx:17` set columns from `lg` up only, so below it the one implicit column is as wide as the widest table. `DashboardRecentActivity.tsx` and `EmailsTable.tsx` put a `whitespace-nowrap` table in a box that doesn't scroll. `components/ui/custom/config-field.tsx:21` keeps a 14rem label column at any width. Confidence: high.

**Why now:** since these screens shipped; nobody checked a phone width.
**Blast radius:** every use of `ConfigField`: Lite's built-in reward and campaign cards.

## Fix options
1. Let each of these shrink, and scroll the tables inside their box (recommended).
2. Hide the overflow on the page shell: cuts the content off instead.

## Regression test proposal
none: layout only a browser shows. Manual check: at 375px and 1280px, no screen listed above scrolls sideways.

## Fix
The grids and the label column collapse to one column on a small screen, the two tables scroll inside their card, and the email descriptions wrap. Verified on the built SPA of both editions: the page is exactly as wide as the window on Dashboard, Tiers, Rewards, Campaigns, Customers, Tools and every Settings tab at 375px, and on Dashboard, Tiers, Rewards and Emails at 1280px. Before the fix: +318, +229, +548 (Pro) and +285, +95, +496 (Lite).
