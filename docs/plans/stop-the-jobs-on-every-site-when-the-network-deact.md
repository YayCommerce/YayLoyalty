---
id: P-55
title: Stop the jobs on every site when the network deactivates YayLoyalty
status: in-progress
from: BS-43
roadmap: R-57
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-55-stop-the-jobs-on-every-site-when-the-network
pr:
editions: [pro, lite]
created: 2026-12-28
---
# P-55 Stop the jobs on every site when the network deactivates YayLoyalty

<!-- yay:links -->
[BS-43](../brainstorms/2026-12-28-network-deactivation-stops-the-jobs-on-every-site.md) · [R-57](../roadmap/v1.1.2.md#r-57-network-deactivation-leaves-scheduled-jobs-on-every-other-site) · [R-57 brief](../briefs/R-57-network-deactivation-leaves-scheduled-jobs-on-ever.md)
<!-- /yay:links -->

## Goal
Deactivating YayLoyalty for a whole network stops its jobs and holds its pending emails on every site, not only the current one, in Free and Pro.

Done means (from the R-57 brief):
- after a network-wide deactivation, no YayLoyalty scheduled job is left on any site of the network;
- pending YayLoyalty emails are held on every site;
- deactivating on one site leaves the other sites' jobs running;
- after network activation again, each site's daily jobs return.

## Decisions
- A site that activated YayLoyalty itself keeps running it after the network deactivation. Its jobs come back on the next admin or cron load, and its held emails are queued again then (the user, BS-43).
- The shared loop asks only for the current network's sites. It goes through every network's sites today, which would stop jobs where the plugin stays on (developer).
- A site without Action Scheduler's tables skips the emails and jobs (BS-43). The check looks for the table, because a site can have WooCommerce files and no tables.
- A site that fails is logged with `Log::error()` and the loop goes on (BS-43). Activation keeps stopping on an error, as today.

**Keeps working:** single-site deactivation and activation; Pro replacing Lite, which deactivates Lite silently and keeps its jobs; a Pro licence pause, which still holds emails; points and customer data.

**Not in this plan:** removing data on uninstall; stopping jobs when WooCommerce isn't loaded on the site that runs the deactivation. Action Scheduler isn't there then, and a single site leaves its jobs the same way today. WordPress refuses to activate YayLoyalty without WooCommerce, so it takes turning WooCommerce off first.

## Picture
from BS-43

- After a network deactivation, every site has no YayLoyalty job left and its pending emails are held. After network activation, both come back on every site.
- **A site that had activated YayLoyalty itself before the network did:** WordPress leaves the plugin running there. Its jobs come back on the next admin or cron load, and its held emails are queued again at the same time, instead of waiting for the next activation and being dropped after 7 days.
- Data: nothing new is stored; points and customer data stay.
- Free and Pro: the same, Pro's own jobs included.
- A site without WooCommerce has no job tables: the jobs part is skipped there.
- A site that fails is logged, and the other sites are still done.

## Tasks
- [ ] T1 Do today's single-site deactivation on every site when WordPress says the network is deactivating: `deactivate()` takes the network flag, and shares `activate_network()`'s paged loop, limited to the current network — `includes/Engine/ActDeact.php`, `tests/php/integration/Engine/ActDeactTest.php` (new) [size: S]
- [x] T2 Release held emails when `ExpiryRunner::schedule()` finds its daily job missing — `includes/Engine/Expiry/ExpiryRunner.php`, `tests/php/integration/Engine/ActDeactTest.php` (new, with T1) [size: S]
- [ ] T3 Say what a network deactivation does and when held emails come back, and add the test to the Coverage table — `docs/knowledge/integrations.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- [ ] On a network, `deactivate( true )` leaves no job of the group on any site and holds each site's email; `deactivate( false )` changes only the current site (integration, with `WP_MULTISITE=1`)
- [ ] A site without the job tables causes no database error, a site that throws doesn't stop the next one, and a site on another network keeps its jobs (integration, with `WP_MULTISITE=1`)
- [ ] With the daily job missing, `schedule()` puts it back and queues the held email; with the job there, or while emails are held, the email stays held (integration)
- [ ] Live, Pro, a network of 4 sites (main, a second, one that activated the plugin itself, one without WooCommerce): Network Admin › Plugins › Network Deactivate leaves no job on the first three and holds their emails; the third gets both back after one admin page; nothing new in `debug.log`
- [ ] Live, Pro: Network Activate, then one admin page per site, brings the daily jobs and the emails back
- [ ] Live, Pro: with the plugin activated per site, Deactivate on one site leaves the others' jobs
- [ ] Live, Pro: with 105 sites, the last one also has no job left, and the time it took is noted
- [ ] Live, Free without `includes/Pro`: the first two live checks pass
- [ ] `yayh e2e run --grep @smoke` → passed

## Risks
- On a very large network the deactivation takes longer. Four sites took 0.02 s; the 105-site check gives a better number.
- The new tests need `WP_MULTISITE=1`, so the normal integration run skips the network ones; the command is in `docs/knowledge/testing.md`.
- Roll back by reverting the commits; nothing new is stored.
