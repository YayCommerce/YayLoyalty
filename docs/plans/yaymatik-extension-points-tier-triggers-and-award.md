---
id: P-13
title: YayMatik extension: points, tier, triggers and award action
status: in-progress
from: 
roadmap: 
design:
type: feat
branch: feat/p-13-yaymatik-extension-points-tier-triggers-and-a
pr:
editions: [pro, lite]
created: 2026-12-02
---
# P-13 YayMatik extension: points, tier, triggers and award action

<!-- yay:links -->
[branch `feat/p-13-yaymatik-extension-points-tier-triggers-and-a`](https://github.com/YayCommerce/YayLoyalty/tree/feat/p-13-yaymatik-extension-points-tier-triggers-and-a)
<!-- /yay:links -->

## Goal
YayLoyalty ships its own YayMatik extension, in both editions, in place of YayMatik's scaffold. A YayMatik workflow can then:
- read a customer's points balance and tier
- start on "points earned", "tier reached" and "points expiring"
- award points, once per step even when the step is retried or the run is replayed

Done means YayMatik's value-stack checks pass with the real YayLoyalty installed in place of the scaffold.

**Boundary:** YayMatik (`wp-content/plugins/YayAutomation`) is read-only. Whatever it should change is listed under YayMatik asks.

**Contract, never changed:** every id, key, label and template of `dev/ecosystem/yayloyalty/YayLoyalty_YayMatik.php`, with module id `yayloyalty` and `requires_api` `1.1`. The copy differs from the scaffold only in:
- the namespace, logo path and phpcs line
- the tier trigger's `setup_issue` and description suffix
- one line that attaches the listeners after `ok()`

## Findings
1. **"Pro" in a string breaks the Lite zip.** `scripts/validate-build.php` counts `\bPro\b` in all PHP code but comments and allows it only in `includes/YayLoyalty.php`. The tier texts therefore say "PRO" (D1).
2. **`award_flat()` checks the gates before the key.** A retry after the customer opted out, or after the program was paused, would come back Skipped instead of with the first result. The new `award_automation()` looks the key up first.
3. **`LedgerService::earn()` refuses a row without a key,** and `record()` is private. So an award outside a run, where `key()` is `''`, is skipped instead of written.
4. **Automation rows would use up the daily earning limit** without a change (D8).
5. **A CSV import's tier change has the reason `adjustment`,** so the reason list alone doesn't keep it out (D7). The sweep itself can't fire the tier trigger: `sweep_one()` only uses `placement`, `threshold_change`, `mode_change` and `tier_deleted`.
6. **The registry is built on every request** (`Dispatcher::listen_active()` on `init` 0), so the module is registered before an Action Scheduler expiry run asks. Attaching the listeners and the expiry filter after `ok()` is enough, and without YayMatik nothing is hooked.
7. **No new `LedgerService` construction site.** The adapter uses `EarningService::build()`, lazily, inside `handle`, which is after Pro's gates are attached (hard rule 4).
8. **The SPA rejects an unknown ledger source** (`z.enum( LEDGER_SOURCES )`), so T1 and T3 ship in the same release.
9. **In unit tests `is_pro()` is always true,** because the autoloader finds `includes/Pro/`. The adapter takes the edition as an optional constructor argument.

## Fake callback → real code
| Fake adapter | Real adapter |
|---|---|
| `customer_points( $customer )`: user meta | `CustomerReader::find_by_user_id()` → `get_balance()`. Guest or no row → 0. Creates no row |
| `tier_options()`: Bronze, Silver, Gold | `TierRepository::live()` as `(string) id ⇒ name` (PHP stores the keys as ints; YayMatik casts them back) |
| `customer_tier( $customer )`: by balance | The row's `tier_id` as a string. `''` for a guest, a missing row, no tier, Lite, or `tiers_enabled` off |
| `award_points( $config, $step )`: option as ledger | Guest → `skip`; `is_test()` → `skip`; `key()` is `''` → `skip`; then `EarningService::award_automation()`. Awarded or duplicate → `done()` from the row (`points`, `balance_after`). Gate → `skip()` with its sentence. Exception → logged, `fail()` |
| `GRANTS` option keyed by `key()` | The ledger's UNIQUE `idempotency_key`: `earn:<user>:automation:<53-bit hash of key()>:automation` |
| none | `tier_setup_issue(): string` |
| none (`ecosystem-fire` stands in) | `TriggerListeners`: three `do_action( 'yaymatik_fire', … )` |
| `load.php` | One `add_action( 'yaymatik_register', … )` in `includes/YayLoyalty.php` step 1 |

## Decisions
- **D1 Tier parts on Lite or with tiers off:** the tier field, trigger and template register in both editions, as in the scaffold.
  - `setup_issue` on `yayloyalty_tier_reached` returns `''` only when `YayLoyalty::is_pro()` and `tiers_enabled` are both true. Otherwise YayMatik keeps the template, lets *Use template* make a draft, and refuses Activate with the sentence.
  - Not Pro: "Needs YayLoyalty PRO with tiers turned on." Pro with tiers off: "Turn on tiers in YayLoyalty to use this trigger." The trigger's description ends with " (YayLoyalty PRO)".
  - "PRO", not "Pro": `validate-build.php` fails a Lite zip on the word "Pro" (Findings 1).
- **D2 Tier reached:** only an upward move (no previous tier, or the new tier's threshold is higher), and only for reasons `earn`, `adjustment` and `manual`. Never `placement`, `mode_change`, `threshold_change` or `tier_deleted`. A deleted previous tier is compared by the threshold its row kept, not its rank, because deleting a tier renumbers the live ones; an id with no row counts as no tier. Never when the reached tier's threshold is 0: that is the starting tier (Bronze at 0 points), so a new customer's first points don't send the tier coupon.
- **D3 Points earned:** every EARN row with points above 0, automation awards included, except tier entry bonuses (source `tier_bonus`). So a threshold change that pays bonuses in a sweep starts no runs. Manual ADJUST and CSV import rows don't fire it. YayMatik's loop guard stops a workflow restarting itself.
- **D4 Emails:** an automation award sends no YayLoyalty "Points earned" email; the workflow sends its own. The WooCommerce "Points earned" and "Points expiring soon" emails stay as they are. `integrations.md` tells merchants who use the matching templates to turn the WooCommerce email off.
- **D5 Expiry reminders:** also claimed while the WooCommerce email is off, once the module registered with YayMatik (`ok()`), through a Lite filter in `ExpiryReminders`, but only when an active workflow uses `yayloyalty_points_expiring` (`YayMatik::is_trigger_active()`, guarded with `is_callable()`). Without that check (YayMatik before its plan 042) they are always claimed. With the email on they are claimed whatever the check says, since the email needs the claim.
- **D6 PHPStan:** run once from a throwaway config that isn't committed, and report the result. Adding PHPStan to the repo is later work, outside this plan.
- **D7 CSV import:** never starts "tier reached", although its tier change has the reason `adjustment`. Staff adjustments, bulk adjust included, still do.
- **D8 Daily earning limit:** workflow awards don't count toward Pro's limit and aren't capped by it, like referral payouts.

## Tasks
- [x] T1 `AUTOMATION` values: `ReferenceType::AUTOMATION` and `LedgerSource::AUTOMATION` (both in `all()`), and `IdempotencyKey::AUTOMATION` with `for_automation( user, reference_id )`, accepted only on an EARN key with that reference type (as `TIER_BONUS` is with `TIER`), and that reference type accepts no other qualifier — `includes/Enums/ReferenceType.php`, `includes/Enums/LedgerSource.php`, `includes/Engine/Earning/IdempotencyKey.php`, `tests/php/unit/Engine/Earning/IdempotencyKeyTest.php` [size: S] [risk: 3]
- [x] T2 `EarningService::award_automation( int $user_id, int $points, int $reference_id ): Outcome`: the existing row first (`Outcome::duplicate`), then `award_flat()` with `ContextFactory::from_user()` and no order id. `LedgerService` gets the read `find_by_key()`. `points_earned_on_site_day( …, null )` leaves source `automation` out — `includes/Engine/Earning/EarningService.php`, `includes/Services/LedgerService.php`, `includes/Repositories/LedgerRepository.php`, `tests/php/integration/Engine/Earning/AwardAutomationTest.php` (new) [size: M] [risk: 3]
- [x] T3 SPA mirrors: `'automation'` in `LEDGER_SOURCES`, and the label "Awarded by a workflow" in `describeEarn()`. The storefront needs nothing: `ShopperActivityRow` already reads an unlisted source as "Points earned" — `apps/admin/src/lib/schema/ledger.schema.ts`, `apps/admin/src/lib/helpers/ledger.helper.ts`, `tests/js/lib/helpers/ledger.helper.test.ts` (new) [size: S] [after: T1]
- [x] T4 Adapter: the scaffold's public methods and signatures plus `tier_setup_issue()`. Optional constructor arguments (customers reader, award callable, edition) default to the real ones, so `new Adapter()` works and unit tests need no database. The reference id is `max( 1, hexdec( first 14 hex digits of sha256( key ) ) >> 3 )`; an empty key returns `skip()` with "Points are awarded only inside a workflow run." before anything is hashed or written. One translated sentence each for `program_paused`, `opted_out`, `excluded_role` and any other reason — `includes/Integrations/YayMatik/Adapter.php` (new), `tests/php/unit/Integrations/YayMatik/AdapterTest.php` (new) [size: M] [after: T2] [risk: 3]
- [x] T5 Declarations and boot: copy the scaffold's declarations, text domain `yayloyalty`, without the TextDomainMismatch line. Logo from `YAYLOYALTY_PLUGIN_URL`, a copy of the scaffold's one-colour SVG (YayMatik draws it as a mask, so the existing PNG doesn't fit). Add `setup_issue` and " (YayLoyalty PRO)" to the tier trigger. Hook `yaymatik_register` next to the other integrations, with no `class_exists`. Name YayMatik classes only in docblocks, and only `YayMatik\Extension\*` — `includes/Integrations/YayMatik/Declarations.php` (new), `assets/images/logo/yayloyalty-mark.svg` (new), `includes/YayLoyalty.php` [size: M] [after: T4]
- [x] T6 Trigger listeners, attached by the declarations after `ok()`, each inside `ListenerGuard` — `includes/Integrations/YayMatik/TriggerListeners.php` (new), `includes/Integrations/YayMatik/Declarations.php`, `tests/php/unit/Integrations/YayMatik/TriggerListenersTest.php` (new) [size: M] [after: T5] [risk: 3]
  - `yayloyalty_ledger_recorded` → `yayloyalty_points_earned`: EARN, source not `tier_bonus`, points above 0, user above 0; `points` is the row's points, `event_id` the row's id (Y6)
  - `yayloyalty_tier_changed` → `yayloyalty_tier_reached`: upward by `TierRepository::find_many()` thresholds, to a tier above 0 points, reasons `earn`, `adjustment` and `manual`, `tier` is `(string) $to_tier_id`. An `adjustment` for the user of the last import row is ignored; a `tier_bonus` row doesn't reset that memory, because its event comes between the import row and the tier change
  - `Emails::POINTS_EXPIRING_SOON_ACTION` → `yayloyalty_points_expiring`: `points`, and `days_left = max( 1, ceil( seconds to expires_at / DAY_IN_SECONDS ) )`
- [x] T7 Expiry claim filter `yayloyalty_claim_expiry_reminders` (`ExpiryReminders::CLAIM_FILTER`), default `is_email_enabled()`, still asked only when someone is due. The listeners answer true when an active workflow uses the trigger, or when YayMatik can't say (D5). With the email off, `PointsExpiringSoonEmail` still sends nothing — `includes/Engine/Expiry/ExpiryReminders.php`, `includes/Integrations/YayMatik/TriggerListeners.php`, `tests/php/integration/Engine/Expiry/ExpiryClaimFilterTest.php` (new) [size: S] [risk: 3]
- [x] T8 Docs — `docs/knowledge/integrations.md`, `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `docs/knowledge/testing.md` [size: S] [risk: 1]
  - `integrations.md`: the YayMatik row (detected by `yaymatik_register`, files) and the two-emails note of D4
  - `architecture.md`: the new enum values and key, the expiry filter, the listeners, the daily-limit exclusion. It also says `LedgerService` is built in five places; its docblock lists six
  - `helpers.md` and `testing.md`: `award_automation()`, the filter, the new tests in Coverage

## Verify
- ✅ `yayh test run unit --id=P-13` → exit 0
- ✅ `yayh test run integration --id=P-13` → exit 0
- ✅ `yayh test run js --id=P-13` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ❌ `pnpm --filter @yayloyalty/admin-page lint` → exit 0 — fails the same on `dev`: `no-empty` at `apps/admin/src/lib/api/api.ts:153`, a file this branch leaves alone
- ✅ `vendor/bin/phpcs includes/Integrations/YayMatik` → exit 0
- ✅ `award_points`: guest, `is_test`, no key (skipped, nothing awarded), gate skip, exception, and a duplicate returning the first outputs (unit)
- ✅ `IdempotencyKey` accepts the new qualifier only with the new reference type, on an EARN key (unit)
- ✅ Data fields: guest, missing row, tiers off, Lite with `tiers_enabled` left on (unit)
- ✅ `tier_setup_issue`: Lite, Pro with tiers off, Pro with tiers on (unit)
- ✅ Listeners: EARN only, and not a `tier_bonus` row; tier upward only, never to a tier at 0 points, again after a drop and a climb back, by reason list, and not for an import row, also when it paid an entry bonus; two equal awards carry different `event_id`s; reminders are claimed for an active workflow, for the email, or when YayMatik has no check; `days_left` rounds up and is at least 1; nothing is hooked unless the module registered (unit)
- ✅ One EARN row per step key across a retry and a replay, also after the customer opted out in between; balance, lots and tier points correct; a refund of an unrelated order leaves it alone; the award doesn't count toward today's earning limit (integration)
- ✅ Expiry: with the email off, a due reminder is claimed and relayed once the filter says so, and not claimed without it (integration)
- ✅ A ledger row with source `automation` parses and reads "Awarded by a workflow" (js)
- ✅ PHPStan, once, from a config outside both repos, level 5, with YayMatik's `stubs/yaymatik-extension-api.php` in `scanFiles`, on `includes/Integrations/YayMatik`: report the result (manual) — level 5: no errors
- ✅ Both zips, Pro first: `./scripts/run.sh release pro <version> --no-prompt`, then `lite`. Then `YAYLOYALTY_WP_CLI="wp --path=<test site>" YAYLOYALTY_WP_CLI_ARGS="--skip-plugins=yayloyalty" php scripts/validate-build.php <zip> <lite|pro> --require-boot` → no FAIL for either. The release stamps the version in the working tree; don't commit that (manual) — 1.1.0: Pro 20 and Lite 24 checks passed, boot included
- ✅ Value stack on YayMatik's wp-env site (manual): — all 32 value cells PASS with the Lite zip and with the Pro zip, `yayloyalty: installed`
  1. Its plugin folder must be named exactly `yayloyalty`, or `check-ecosystem` runs the scaffold. The Lite zip unpacks to that; the Pro zip unpacks to `yayloyalty-pro`, so rename it. A local `YayLoyalty` folder doesn't count either.
  2. Unzip outside both repos, then `docker cp <dir>/yayloyalty <YayMatik's wp-env cli container>:/var/www/html/wp-content/plugins/`. Nothing is written to the YayMatik checkout.
  3. From the YayMatik checkout: `pnpm wp-env run cli wp plugin activate yayloyalty`, then `pnpm wp-env run cli wp eval '\YayLoyalty\Helpers\SettingsHelper::update_settings( [ "enabled" => true ] );'` (a fresh install starts paused). Role `customer` must not be excluded. On Pro, keep tiers off or without entry bonuses: the cells add about 1,000 points to one customer, and a bonus would break "points awarded once per run".
  4. `./run.sh check-ecosystem --wp-env` → every `value` line PASS, and the last lines say `yayloyalty: installed`. Run it with Lite, then with Pro.
- ✅ `wp yaymatik extension check yayloyalty` on the dev site → no problem. There, set `YAYMATIK_IS_DEVELOPMENT` to true and add the guarded `YAYMATIK_DEV_ECOSYSTEM_OFF` `yayloyalty` (manual) — no problems with Pro and with Lite, on this worktree's wp-env site
- ✅ `./run.sh ecosystem-fire <trigger> --wp-env` for `yayloyalty_points_earned`, `yayloyalty_tier_reached` and `yayloyalty_points_expiring`, each with its template's workflow active → the run completes. The tier one needs Pro with tiers on, since Lite refuses Activate. If the scaffold loads beside the plugin, YayLoyalty registers first, and YayMatik records one diagnostic for the scaffold (manual) — each run completed, with Pro, tiers on and each workflow made and activated in the editor
- ✅ The real listeners, which `ecosystem-fire` bypasses: with the points balance workflow active, complete a customer's order → one run, whose `points` is that order's points (manual) — a 20-point order started one run with `points` 20; a CSV import started no tier run
- ✅ Lite site, YayMatik › Workflows: the step picker shows "Customer reached a tier" with "(YayLoyalty PRO)" in its description. Use template "Tier reward coupon" → a draft opens. Activate → refused with "Needs YayLoyalty PRO with tiers turned on." (manual) — as described. The picker cuts the line at "(YayLoyalty PR…"; its tooltip shows all of it
- ✅ Template "Points waiting win-back", with Pro and YayMatik Pro: it activates, and YayMatik's inactive sweep on two customers whose last order is 92 days old emails only the one with points (manual)

## YayMatik asks
Reported to YayMatik, not worked around here. All fixed in its `develop`: Y1–Y5 by its plan 041, Y6 and Y7 by its plan 042. The Extension API is still 1.1.0.
- **Y1** (fixed, 041) An enum fact printed its raw value in a merge tag, so `{{ trigger.tier }}` gave the tier id. It now prints the option's label.
- **Y2** (fixed, 041) The scaffold has the same `setup_issue` on `yayloyalty_tier_reached`.
- **Y3** (fixed, 041) The sample `'silver'` isn't among YayLoyalty's options, whose keys are tier ids. Enum samples now print an option's label.
- **Y4** (fixed, 041) `LOOP_LIMIT` counted all of a workflow's runs started by other runs, so one workflow that awards points to many customers could switch off an active "points earned" workflow. It now counts per subject.
- **Y5** (fixed, 041) `check-ecosystem` found a product only by the folder `yayloyalty`. It now finds `yayloyalty-pro` too.
- **Y6** (fixed, 042) `Dispatcher::collect()` drops a second event with the same payload in one request, so two equal awards to one customer started one "points earned" run. `yaymatik_fire` now takes an optional `event_id`; the listener sends the ledger row's id.
- **Y7** (fixed, 042) `YayMatik::is_trigger_active()` says whether an active workflow uses a trigger. The expiry claim filter asks it (D5).

## Risks
- **Two emails for one event** (D4), until the merchant turns the WooCommerce one off.
- **A second tier coupon** (D2): a customer who drops a tier and climbs back starts "tier reached" again and gets the coupon again. A workflow condition handles it.
- **YayMatik 1.1 without its plans 041 and 042:** two equal awards to one customer in one request start one run, and the unknown `event_id` is dropped with a diagnostic; with the email off, a reminder is claimed even when no workflow uses the trigger; the tier coupon email reads "Welcome to 3". The points themselves are right.
- **Busy triggers:** YayMatik also turns a workflow off after 1,000 runs in 60 seconds. Expiry, birthday and referral jobs work in batches of 100, so only a very large store's daily run could reach it.
- **YayMatik older than API 1.1** (1.0.0, for example) refuses the module with a diagnostic. Expected; nothing is hooked then.
- **Rollback:** no table, option or setting is added. After a downgrade, balances stay right, but the older admin rejects the source `automation`, so a ledger list holding such a row fails to load. Awards are found by `source = 'automation'` and can be reversed with manual adjustments.
