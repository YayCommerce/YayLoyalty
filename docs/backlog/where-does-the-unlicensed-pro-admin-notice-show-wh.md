---
id: BL-52
title: Where does the unlicensed-Pro admin notice show, when YayLoyalty's screens redirect to Licenses?
kind: decision
status: open
from: R-26
affects: [R-26, P-17]
default: A WordPress admin notice on the YayCommerce screens (Licenses included) and the Plugins screen; the licence screen itself is unchanged
decision:
created: 2026-12-08
---
# BL-52 Where does the unlicensed-Pro admin notice show, when YayLoyalty's screens redirect to Licenses?

<!-- yay:links -->
[R-26](../roadmap/v1.1.1.md#r-26-feature-harmony-referral-discount-unlicensed-pro-and-queued-emails) · [R-26 brief](../briefs/R-26-feature-harmony-referral-discount-unlicensed-pro-a.md) · [P-17](../plans/unlicensed-pro-pause-and-queued-emails-kept-across.md)
<!-- /yay:links -->

The R-26 brief asks for a notice on every YayLoyalty admin screen while Pro has no active key, but without a key AdminShell sends those screens to the Licenses page (`vendor-prefixed/src/Menu/PluginSubmenu.php:73`), and changing the licence screen is out of scope. Raised in [BS-13](../brainstorms/2026-12-08-feature-harmony-referral-discount-unlicensed-pro-a.md); the work follows the default until the product owner decides.
