---
id: BL-84
title: Does Save with an expired session also open the WordPress login popup?
kind: decision
status: decided
from: R-45
affects: []
default: Yes, with the brief's message and Log in link behind it
decision: Yes: Save opens the WordPress login popup, with the brief's message and Log in link behind it (the user, 2026-12-25)
created: 2026-12-25
settled: 2026-12-25
---
# BL-84 Does Save with an expired session also open the WordPress login popup?

<!-- yay:links -->
[R-45](../roadmap/v1.1.2.md#r-45-an-expired-session-reloads-the-admin-mid-save-and-loses-unsaved-edits) · [R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)
<!-- /yay:links -->

The R-45 brief asks for a message with a "Log in" link that opens a new tab. The developer picked a direction that also opens WordPress's own login popup on Save, so the merchant can log in without leaving the page. The brief's message and link stay behind it, because the popup can be closed or turned off.

Options: popup and message (default), or the message alone (smaller, as the brief says). The product owner owns the brief and has not seen this.
