---
id: BS-43
title: Network deactivation stops the jobs on every site
status: decided
from: R-57
decision: Go through every site, as activation does, and let a site that still runs the plugin release its emails
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-43 Network deactivation stops the jobs on every site

<!-- yay:links -->
[R-57](../roadmap/v1.1.2.md#r-57-network-deactivation-leaves-scheduled-jobs-on-every-other-site) · [R-57 brief](../briefs/R-57-network-deactivation-leaves-scheduled-jobs-on-ever.md)
<!-- /yay:links -->

## Problem
A network admin who deactivates YayLoyalty for the whole network leaves its daily jobs scheduled on every site but the current one. The jobs keep running there and fail, and queued emails aren't held.

Cause: `ActDeact::deactivate()` (`includes/Engine/ActDeact.php:133-141`) works on the current site only and ignores the `$network_deactivating` argument WordPress passes, while `activate()` goes through every site (`activate_network()`, line 61).

Seen on 2026-12-28 on a wp-env network of 4 sites, Pro: after `wp plugin deactivate yayloyalty --network` the main site had no job left, and the second and third sites still had all 4 daily jobs.

## Picture
Rests on: brief R-57 (ready), as it says for the steps, rules and done when.

- After a network deactivation, every site has no YayLoyalty job left and its pending emails are held. After network activation, both come back on every site.
- **A site that had activated YayLoyalty itself before the network did** (not in the brief): WordPress leaves the plugin running there. Its jobs and emails go on without a break. (Changed while building P-55: they were going to stop and come back on the next admin or cron load.) Confirmed by the user on 2026-12-28.
- Data: nothing new is stored; points and customer data stay.
- Free and Pro: the same, Pro's own jobs included.
- A site without WooCommerce has no job tables: the jobs part is skipped there.
- A site that fails is logged, and the other sites are still done.

## Direction
**Go through every site, as activation does, and let a site that still runs the plugin release its emails.** Size S:
- `ActDeact::deactivate()` takes WordPress's network flag. When it's set, it does today's single-site work on every site, through the paged loop `activate_network()` already has, shared by both.
- A site without Action Scheduler's tables skips the emails and jobs; a failing site is logged and the loop goes on.
- `ExpiryRunner::schedule()`, which puts a missing daily job back, also calls `EmailQueue::release()` when the job was missing.

**Built differently in P-55** after its code review: the cleanup runs once WordPress has saved the plugin as off. By then each site's own activation is known, so such a site is skipped and `ExpiryRunner::schedule()` stays as it was. It also closes a gap where a request on a cleaned site scheduled its jobs again.

Why this one: it reuses the activation loop and today's deactivation, and Action Scheduler follows `switch_to_blog()`. A throwaway loop, run just before the network deactivation, left no job on any site and held each site's email; both came back after network activation.

What would change my mind: a network so large that the loop times out. Four sites took 0.02 s.

## Discarded
- Skip sites that activated the plugin themselves: the hook doesn't tell whether the current site keeps the plugin, so the main site could keep its jobs with the plugin off.
- Delete the rows with SQL on each site: goes around Action Scheduler and loses the pending emails.

## Risks and edge cases
- Without the table check, a site without WooCommerce logs two database errors (seen).
- Networks over 100 sites need the paged loop; not tried yet.
- When Pro replaces Lite, WordPress deactivates Lite silently, so this code doesn't run and the jobs stay for Pro, as today.
- `EmailQueue::release()` does nothing while emails are held, so a Pro licence pause still holds them.
- WordPress saves the plugin as inactive only after this code, so an uncaught error would leave it active.
- Tried on Pro only; Free needs its own check.
- Data changes: none.

## Open questions
None.
