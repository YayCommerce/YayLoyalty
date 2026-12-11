---
id: BL-58
title: A WP_DEBUG notice once at the upgrade: built-in names are translated before init
kind: deferred
status: done
from: P-20
affects: []
default: leave it; the notice is harmless
decision: B-18
created: 2026-12-11
settled: 2026-12-11
---
# BL-58 A WP_DEBUG notice once at the upgrade: built-in names are translated before init

<!-- yay:links -->
[P-20](../plans/compatibility-run-of-the-1-1-1-test-build.md)
<!-- /yay:links -->

Seen on the rc.4 run: with `WP_DEBUG` on, the first request after an upgrade logs `_load_textdomain_just_in_time was called incorrectly` for `yayloyalty`. Nothing breaks: the names are only used to seed missing rows.

- **Cause (traced):** `Installer::maybe_upgrade()` runs on `plugins_loaded`, and `seed_builtin_campaigns()` and `seed_builtin_reward()` translate their names there, before `init`. 1.1.0 has the same code.
- **Where:** `includes/Database/Installer.php`.
- **Why it waits:** the fix moves part of the install or seed step, so both upgrades have to be tested again, for one line in a debug log.
