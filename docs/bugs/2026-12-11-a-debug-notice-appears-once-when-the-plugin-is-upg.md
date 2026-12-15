---
id: B-18
title: A debug notice appears once when the plugin is upgraded
status: fixed
severity: low
editions: [pro, lite]
found_in: 1.0.0
fixed_in: 1.1.1
branch: fix/b-18-a-debug-notice-appears-once-when-the-plugin-i
pr: 300
created: 2026-12-11
---
# B-18 A debug notice appears once when the plugin is upgraded

<!-- yay:links -->
[PR #300](https://github.com/YayCommerce/YayLoyalty/pull/300)
<!-- /yay:links -->

## Symptoms
With `WP_DEBUG` on, the first request after an upgrade logs "Function _load_textdomain_just_in_time was called incorrectly. Translation loading for the `yayloyalty` domain was triggered too early." Nothing else goes wrong.

## Environment
YayLoyalty 1.1.0 upgraded to 1.1.1-rc.4, Lite and Pro, WordPress 7.2. Found in P-20's browser run (BL-58).

## Repro steps
1. Turn `WP_DEBUG` and `WP_DEBUG_LOG` on.
2. `wp option update yayloyalty_db_version 1.1.0`, then open any page.
3. Read `wp-content/debug.log`.

## Root cause
`Installer::maybe_upgrade()` runs on `plugins_loaded` (`yayloyalty.php:118`), before WordPress may load translations. Every upgrade re-runs the seed step, which translates the names of the built-in rows (`includes/Database/Installer.php:128`, `:172`) before `seed_builtin_by_slug()` (`AbstractRepository.php:142`) sees that they exist and drops them. Confirmed by a backtrace on the rc.4 site. Confidence: high.

**Why now:** since 1.0.0; WordPress reports it from 6.7.
**Blast radius:** a fresh install, which must still seed every built-in row, with its translated name.

## Fix options
1. Skip a built-in row that exists before translating its name (recommended): the install order stays the same.
2. Move the upgrade to `init`: changes when the tables are ready for everything that boots before it.

## Regression test proposal
[integration] re-running the install translates none of the plugin's strings, and a missing built-in row is seeded again (`tests/php/integration/Database/InstallerSeedTest.php`).

## Fix
The seed step skips a built-in campaign or reward that is already there before it translates the name (`includes/Database/Installer.php`). The install order is unchanged.

Verified: the zips upgraded from 1.1.0 by upload log no notice in Pro and Lite, where rc.4 logs one, and keep the same data; a fresh install still seeds every row.

**Left as it is:** a store that jumps from 1.0.0, or that installed without WooCommerce, can still log it once, because those rows have to be created then.
