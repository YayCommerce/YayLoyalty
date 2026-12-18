---
item: R-57
title: Network deactivation leaves scheduled jobs on every other site
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-57 Network deactivation leaves scheduled jobs on every other site

<!-- yay:links -->
[R-57](../roadmap/v1.1.2.md#r-57-network-deactivation-leaves-scheduled-jobs-on-every-other-site)
<!-- /yay:links -->

## In one line
Deactivating YayLoyalty for a whole multisite network stops its daily jobs on every site, not only the main one, so nothing keeps running and failing.

## Problem
- Network admins can activate YayLoyalty for every site at once and later click Network Deactivate on Network Admin › Plugins.
- Today only the site the admin is on loses its YayLoyalty jobs. Every other site keeps its daily expiry job and, in Pro, its birthday, referral, tier and licence jobs. With the plugin off they run every day and pile up as failed actions in WooCommerce › Status › Scheduled Actions.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. The network admin opens Network Admin › Plugins and clicks Network Deactivate under YayLoyalty.
2. On any site of the network, WooCommerce › Status › Scheduled Actions shows no pending YayLoyalty action.
3. Loyalty emails waiting to send are held on every site, as they are on a single site.
4. When the plugin is activated again, each site schedules its jobs again on its next page load, as today.

## Rules and edge cases
- Everything a single-site deactivation does happens on every site of the network.
- Networks with more than 100 sites are covered, as network activation already is.
- Deactivating on one site of a network, where the plugin was activated per site, changes only that site.
- Same in Lite and Pro; Pro's extra jobs are included.
- Loyalty data on each site is kept, as today.
- Sites deactivated in 1.1.1 keep their leftover jobs: a deactivated plugin can't clean them. See Open questions.

## Out of scope
- Removing data on uninstall.
- Cleaning the failed-action history already in Scheduled Actions.

## Done when
- [ ] After a network-wide deactivation no YayLoyalty scheduled job is left on any site of the network.
- [ ] Pending YayLoyalty emails are held on every site after the network deactivation.
- [ ] Deactivating on one site leaves the other sites' jobs running.
- [ ] After network activation again, each site's daily jobs return.

## Open questions
- Networks that deactivated in 1.1.1 still have the old jobs. Should the readme tell admins to cancel them in Scheduled Actions? Leaning: yes, one line in the 1.1.2 changelog.

## For developers
- Cause: `includes/Engine/ActDeact.php:133-141` (v1.1.1) `deactivate()` ignores `$network_wide` and calls `ExpiryRunner::unschedule_group()` once, on the current blog; activation loops every blog (`activate_network()`).
- Jobs left: `yayloyalty_expiry_run`, `yayloyalty_birthday_run`, `yayloyalty_referral_run`, `yayloyalty_tier_run`, `yayloyalty_pro_resume_run`.
- Fix hint: loop the blogs as `activate_network()` does, with `switch_to_blog` in try/finally, running the whole single-site deactivation on each.
