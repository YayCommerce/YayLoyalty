---
id: BL-94
title: Long names and the phone layout overflow in admin lists
kind: deferred
status: planned:P-51
from: P-49
affects: []
default: 
decision:
created: 2026-12-28
settled: 2026-12-28
---
# BL-94 Long names and the phone layout overflow in admin lists

<!-- yay:links -->
[P-49](../plans/refuse-a-too-long-reason-or-name-with-its-limit.md)
<!-- /yay:links -->

Seen in the browser while testing P-49, on the build before it too. Nothing is lost or blocked, so it waits.

- **Rewards and Campaigns lists:** a long name stretches its column, so the other columns are only reached by scrolling the table sideways (`RewardTableRow.tsx`, `CampaignTable.tsx`).
- **Campaign editor:** a long name without spaces runs off the page title.
- **Adjust points at 375px:** the four quick reasons are 374px wide in a 341px dialog, so its body scrolls sideways (`AdjustPointsReasonField.tsx`).
- **Import preview on Tools at 375px:** the row filter (All, Ready, Errors, Already imported) is wider than the card (`ToolsImportPreview.tsx`), seen while testing P-51.

P-49 fixed only what hid its own message or part of a saved reason: the reward dialog and the customer's activity.
