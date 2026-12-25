---
id: BL-86
title: What do blocked and unreadable answers from the server say?
kind: decision
status: decided
from: R-45
affects: []
default: Blocked: Your host or a security plugin blocked this request. Try again, or ask them to allow it. Unreadable success: The server's answer could not be read. Check whether your change was saved.
decision: As built: one text for a blocked request, one for an unreadable success (the user, 2026-12-25)
created: 2026-12-25
settled: 2026-12-25
---
# BL-86 What do blocked and unreadable answers from the server say?

<!-- yay:links -->
[R-45](../roadmap/v1.1.2.md#r-45-an-expired-session-reloads-the-admin-mid-save-and-loses-unsaved-edits) · [R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)
<!-- /yay:links -->

The R-45 brief says a request blocked with an HTML page says it was blocked, but gives no exact words. It also doesn't cover a success status with a body that isn't JSON, for example a PHP notice printed before it: the change may have been saved, so "blocked" would be wrong.

The product owner owns the wording of both.
