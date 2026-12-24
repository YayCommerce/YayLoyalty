---
id: B-23
title: Deleting a network user keeps their name and email on one site only
status: fixed
severity: medium
editions: [pro, lite]
found_in: 1.0.0
fixed_in:
branch: fix/b-23-deleting-a-network-user-keeps-their-name-and
pr: 341
created: 2026-12-24
---
# B-23 Deleting a network user keeps their name and email on one site only

<!-- yay:links -->
[branch `fix/b-23-deleting-a-network-user-keeps-their-name-and`](https://github.com/YayCommerce/YayLoyalty/tree/fix/b-23-deleting-a-network-user-keeps-their-name-and)
<!-- /yay:links -->

## Symptoms
On a multisite network, after a user is deleted from the whole network, every site but the one the deletion ran on shows their loyalty record as "?" in Customers, with no name or email. Tools › Erase Personal Data with their email on such a site says the erasure is complete, but the loyalty record stays on the old user id.

## Environment
dev-1.1.2 at 18d89a90, Pro, network-active; WordPress 7.1.3 multisite (subdirectories), WooCommerce 11.2.1, PHP 8.2.

## Repro steps
1. On a network with two sites and YayLoyalty network-active, give one user points on both sites.
2. Network Admin › Users: delete the user.
3. On site 2, open YayLoyalty › Customers: the row is "?".
4. On site 2, erase the user's email under Tools › Erase Personal Data: the record is still there with its points.

## Root cause
Confidence: high, reproduced. WordPress fires `wpmu_delete_user` once, on the current site. `includes/Engine/CustomerActivityListener.php:69` wrote the `account_deleted` snapshot through `$wpdb->prefix`, so only for that site. `PersonalDataEraser::user_ids_for()` finds a deleted account only through that snapshot, and `CustomerListFormatter` takes its name from there.

**Why now:** since the listener was written (in 1.0.0); found while testing P-34 on multisite.
**Blast radius:** the deleted customer's name in Customers and the drawer, and the privacy export and erase by email. Single sites use `delete_user` and are not affected.

## Fix options
1. Capture the deletion on every site of the network (done).
2. Look for the snapshot on other sites when erasing: leaves the names missing.

## Regression test proposal
[integration] `CustomerActivityListenerTest` — a network deletion is kept on every site with a record, also one the user had already left. Runs with `WP_MULTISITE=1`, and is skipped in the normal single-site run.

## Fix
`on_wpmu_delete_user()` runs the capture on every site that holds a record for the user (`CustomerRepository::site_ids_with()`) and where the plugin is active, on that site's own network; the site the deletion runs on is always captured, as before. Finding them takes one indexed query per site, with no switch, so a large network stays usable.

Verified: the test fails without the fix and passes with it; the full integration suite passes. In a browser, before: "?" on site 2, and the record stayed after the erase. After: name and email shown, and the erase moved the record to an anonymous id, also for a user removed from site 2 before the deletion.

Not covered:
- Sites already in this state stay so: the email is gone there. See the backlog note linked to this bug.
- A site where the plugin is off gets no copy of the email, because its eraser is off too; its record stays without a name.
- A site that runs the other edition from another folder counts as off.
- A site that runs the plugin on its own, when the deletion runs on a site where the plugin is not active: no plugin code runs then.
