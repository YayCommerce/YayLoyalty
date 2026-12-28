---
id: BL-75
title: Saved customer segments go back to the page-load list after leaving Customers
kind: deferred
status: planned:P-42
from: P-32
affects: []
default: 
decision:
created: 2026-12-23
settled: 2026-12-28
---
# BL-75 Saved customer segments go back to the page-load list after leaving Customers

<!-- yay:links -->
[P-32](../plans/saved-settings-and-design-stay-in-memory-for-the-w.md)
<!-- /yay:links -->

Pro only. The segment picker on Customers starts from `window.yayLoyaltyAdmin.segments` every time it opens (`apps/admin/src/pro/customers/customers-saved-segment-picker.ts:37`), and saving or removing a segment updates only that picker. So a merchant who saves a segment, opens another YayLoyalty page and returns without reloading shouldn't see it in the list; a removed one comes back. The server keeps the right list, and a reload shows it.

Found in the P-32 review by reading the code, not reproduced in a browser. It is the same kind of fault as R-40, but in component state, so P-32's `gcTime` can't fix it.

Likely fix: a segments query seeded and kept like `SETTINGS_QUERIES.main`, updated by the save and remove mutations. It fits next to R-51 and R-52, which touch saved segments.
