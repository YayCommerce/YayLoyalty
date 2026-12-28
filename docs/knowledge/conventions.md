---
area: conventions
updated: 2026-12-28
updated_ref: d06c19b5
covers: [includes/Utils/, includes/Models/AbstractModel.php, includes/Helpers/SettingsHelper.php, includes/Controllers/BaseRestController.php, includes/Enums/]
---

# Conventions

> Update when: a house rule for money, dates, Pro data, TypeScript copies, wire shapes or hooks changes.

## Money and points

- Money is a **string** in PHP and bound as `%s`, never `%f` (`includes/Models/AbstractModel.php`). DB columns are `decimal(19,4)`.
- All points math goes through `Utils\PointsMath`: snap float error before comparing (`snap`), round **once per order, never per line** (`round_points`), floor discounts so they never exceed what pays for them (`floor_to_decimals`).
- Exchange rates come only from `Utils\CurrencyRate` (units of currency per base unit). It never rounds; callers round once.
- `apps/admin/src/lib/points-math/` copies `PointsMath` for the SPA. Change both together.

## Dates

- Every stored DATETIME is **UTC**. Use `Utils\Dates::now()` (`gmdate`), never `current_time()`.
- Convert to the site timezone only for display (`Dates::to_site_tz`, `to_site_date`). Site-day boundaries use `site_day_start`, `site_day_to_utc` (DST-safe).
- `'0000-00-00 00:00:00'` is compared by name (`Dates::ZERO`) because `strtotime` parses it.
- In the SPA, parse stored datetimes with `utcToDate` (`apps/admin/src/lib/helpers/format.helper.ts`); a bare `new Date()` reads local time. A site-local time goes through `sitePartsToStored`, which uses the offset of its own date: WordPress's `timezone.offset` is today's, an hour off for the other season.

## Pro data in Lite

- Pro values (trigger and reward type constants) stay in Lite enums, and Lite's `all_known()` lists stay unfiltered, so a downgraded site still accepts stored Pro rows. Pro widens lists through filters; never add a strip marker.
- Pro data lives in Lite tables and options; Lite ignores what it doesn't offer. The exception is a Pro-only feature with no Lite counterpart (referral): its table (`referrals`) and option (`yayloyalty_referral_settings`) are Pro's own, added through `yayloyalty_table_schemas` and installed by `ProInstaller`.
- SPA zod schemas accept Pro values too (`ALL_KNOWN_REWARD_TYPES`).

## Settings and stored JSON

- Read settings with `SettingsHelper::get_settings()`; save with `update_settings()`, which writes only the sent fields over what's stored. Unknown keys are dropped both ways; defaults are translated, so they're never stored.
- JSON columns are LONGTEXT stamped with `schema_version`, written with `Utils\Json::encode` / `encode_list` and read with `decode` / `decode_list`, which never throw. A `conditions` column goes through `Utils\ConditionMatch::encode` / `decode` instead.

## Wire shapes and TypeScript copies

- Items and settings are snake_case on the wire; the paginated envelope is camelCase. Nothing converts casing.
- A TypeScript copy of a PHP shape lives in `apps/admin/src/lib/schema/` or `src/types/` and starts with a "Mirrors `<PHP class/constant>`" docblock. Changing the PHP side means grepping for `Mirrors` and updating the copy.
- Text sent to the SPA is plain (`Utils\Text::plain`); the SPA never renders server HTML. Reward and campaign names are cleaned on save (`Utils\Text::name`), but older rows can hold tags, so escape a name wherever it is printed as HTML.

## Code shape

- PHP 7.4: typed properties are fine; no enums (`Enums/` are constant classes), `match`, `readonly`, promoted properties, nullsafe, named arguments or union types.
- New hook handlers on WooCommerce events run inside `ListenerGuard` (`includes/Engine/Earning/Listeners/ListenerGuard.php`).
- New ledger writes go through `LedgerService` with a key from `IdempotencyKey`, inside `Transaction::run`.
- Filters named in Engine are mostly documented as "Internal seam, not a public API": Pro attaches through them. Don't promise them to third parties.
- Hook names are `yayloyalty_*`; constants `YAYLOYALTY_*`; options, transients and meta keys `yayloyalty_*` (private meta `_yayloyalty_*`).
- Admin script and style handles are declared in `includes/Engine/Register/ScriptName.php`.
- Logging: `Utils\Log::error|warning|debug` (WooCommerce logger source `yayloyalty`); `debug` is silent unless `WP_DEBUG`.

## Tests

Layers, helpers and the coverage map are in [testing.md](testing.md).

## Checks

Commands that prove a rule someone already broke twice; run them where the line says.
- Before tagging a release, boot each zip headless so a Lite activation fatal can't pass: `YAYLOYALTY_WP_CLI="wp --path=<test site>" YAYLOYALTY_WP_CLI_ARGS="--skip-plugins=yayloyalty" php scripts/validate-build.php release/yayloyalty-lite-<v>.zip lite --require-boot` → exit 0 (same for the Pro zip). `run.sh release` skips the boot check without `YAYLOYALTY_WP_CLI` (lessons 2026-11-17, 2026-11-20: the Lite build implemented the stripped `LicenseConfigAdapter`, fixed in `a0e917f`).
