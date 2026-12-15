---
id: BL-52
title: Where does the unlicensed-Pro admin notice show, when YayLoyalty's screens redirect to Licenses?
kind: decision
status: decided
from: R-26
affects: [R-26, P-17]
default: A WordPress admin notice rendered on the YayCommerce screens and Plugins, but only visible on Plugins: the Licenses page clears #wpbody-content and the YayLoyalty SPA's CSS hides .notice
decision: The Plugins screen is enough: the Licenses page already asks for activation, so no banner in the SPA
created: 2026-12-08
settled: 2026-12-15
---
# BL-52 Where does the unlicensed-Pro admin notice show, when YayLoyalty's screens redirect to Licenses?

<!-- yay:links -->
[R-26](../roadmap/v1.1.1.md#r-26-feature-harmony-referral-discount-unlicensed-pro-and-queued-emails) · [R-26 brief](../briefs/R-26-feature-harmony-referral-discount-unlicensed-pro-a.md) · [P-17](../plans/unlicensed-pro-pause-and-queued-emails-kept-across.md)
<!-- /yay:links -->

The R-26 brief asks for a notice on every YayLoyalty admin screen while Pro has no active key, but without a key AdminShell sends those screens to the Licenses page (`vendor-prefixed/src/Menu/PluginSubmenu.php:73`), and changing the licence screen is out of scope. Raised in [BS-13](../brainstorms/2026-12-08-feature-harmony-referral-discount-unlicensed-pro-a.md); the work follows the default until the product owner decides.

**Found in P-17's browser test (2026-12-08):** the built notice is visible only on the Plugins screen. AdminShell's Licenses page empties `#wpbody-content` with a script, which removes every admin notice (it shows its own "Please activate your license" line instead). The YayLoyalty SPA's stylesheet (`assets/dist/admin/style.css`) hides `.notice` on its page, and with no key that page redirects to Licenses anyway. A revoked key (`license: disabled`) keeps the SPA reachable, but the notice is still hidden there. Showing it on the YayCommerce screens would need a banner inside the SPA, or a change in AdminShell.
