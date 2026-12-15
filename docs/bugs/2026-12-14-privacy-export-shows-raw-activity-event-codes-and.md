---
id: B-19
title: Privacy export shows raw activity event codes and JSON
status: fixed
severity: low
editions: [free, pro]
found_in: 1.1.1
fixed_in: 1.1.1
branch: fix/b-19-privacy-export-shows-raw-activity-event-codes
pr: 304
created: 2026-12-14
---
# B-19 Privacy export shows raw activity event codes and JSON

## Symptoms
In Tools › Export Personal Data, the shopper's "Loyalty activity" group reads `Event: membership_started` and `Details: {"points":80,"source":"order"}`: an internal code and a JSON string in a file the shopper receives.

## Environment
YayLoyalty 1.1.1 (Pro and Lite zips), WordPress 7.2, WooCommerce 11.3.1, PHP 8.2. Any theme or checkout.

## Repro steps
1. A customer earns their first points (a completed order), so a `membership_started` activity row exists.
2. Tools › Export Personal Data for their email, or call the `yayloyalty` exporter callback.
3. The "Loyalty activity" item shows `membership_started` and a JSON string.

## Root cause
`includes/Engine/Privacy/PersonalDataExporter.php:187-188` writes `(string) $event['event_type']` and `wp_json_encode( $event['data'] )` as the item's values. PHP has no readable label for an `ActivityEvent`: the titles and sub-lines exist only in the admin SPA (`apps/admin/src/pages/customers/drawer/customer-drawer.activity.copy.ts`). Confidence: high.

**Why now:** the exporter was added in 1.1.1 by P-14 (`2c8c1e3b`).
**Blast radius:** only the personal data export. The activity rows shoppers can export are the ones not marked staff only: `membership_started`, `earning_limited`, `expiring_soon_email_sent`, `account_deleted` (`includes/Services/CustomerActivityService.php`).

## Fix options
1. (recommended) In the exporter, print the event's title and a sentence for its details with the admin drawer's wording, and nothing for data it has no sentence for.
2. Drop the Details field. Loses the points and dates the shopper is owed.

## Regression test proposal
[unit] `tests/php/unit/` exporter activity rows: a `membership_started` row exports "Membership started" and "80 points", and no value contains `{` or an event code.

## Fix
`PersonalDataExporter::activity()` now prints `activity_title()` (the event's name, in the admin Activity log's words) and `activity_details()` (a sentence for each event a shopper can export: points for membership started, held-back points with the order number for earning limited, the reminder window and deadline for expiring soon, the email and frozen balance for account deleted; nothing for the rest). Points go through `SettingsHelper::points_text()`/`format_number()`, so the merchant's points label, "1 point" and the store's separators apply. An unknown event exports an empty name, never the code. Enough because these two values were the only place the raw data reached the export.

Verified: `PrivacyExportTest::test_activity_rows_read_as_words_not_event_codes_or_json` (integration, @group B-19) fails on `dev-1.1.1` (`Failed asserting that null is identical to '120 points'`) and passes with the fix; the 16 privacy tests and `yayh check` tests (unit, integration, js) pass. `composer lint` fails with its known baseline; the changed exporter is phpcs-clean.
