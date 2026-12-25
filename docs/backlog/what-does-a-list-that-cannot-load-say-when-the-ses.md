---
id: BL-85
title: What does a list that cannot load say when the session has expired?
kind: decision
status: decided
from: R-45
affects: []
default: Session expired. Log in, then try again. With a Log in link and Try again, and no popup
decision: A list says "Session expired. Log in, then try again." with a Log in link, and opens no popup (the user, 2026-12-25)
created: 2026-12-25
settled: 2026-12-25
---
# BL-85 What does a list that cannot load say when the session has expired?

<!-- yay:links -->
[R-45](../roadmap/v1.1.2.md#r-45-an-expired-session-reloads-the-admin-mid-save-and-loses-unsaved-edits) · [R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)
<!-- /yay:links -->

The R-45 brief says lists that only load data show the same message as Save. That message says "save again" and "Nothing was lost", which doesn't fit a list where nothing was edited.

Options: the reworded message (default), or the Save message word for word. The product owner owns the wording.
