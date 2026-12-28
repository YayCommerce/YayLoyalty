---
id: BL-93
title: Admin dates show in the viewer's timezone when WordPress's date library lacks the site's zone
kind: deferred
status: open
from: P-47
affects: []
default: leave as in 1.1.1
decision:
created: 2026-12-28
---
# BL-93 Admin dates show in the viewer's timezone when WordPress's date library lacks the site's zone

<!-- yay:links -->
[P-47](../plans/schedules-run-at-the-local-time-picked.md)
<!-- /yay:links -->

On a site whose timezone PHP knows but WordPress's bundled date library doesn't, `dateI18n` falls back to the viewer's own time zone. WordPress 7.2 ships 2023 data, so America/Coyhaique (Chile, added in 2025) is one. Every date the admin SPA shows is then the viewer's time, off by hours for someone elsewhere. Seen in P-47: the Starts field said 00:00 and the sentence below it 12:00, for a viewer in Tokyo.

P-47 fixed only what is stored and shown in the schedule fields (`formatSiteTime` in `apps/admin/src/lib/helpers/format.helper.ts`). The rest goes through `formatWPDate`, `formatWPTime`, and the `dateI18n` calls in `csv.helper.ts` and `customer-drawer.ledger-export.ts`; sending them through the same fallback would fix it. It waited because it was there before, touches every admin date, and needs a rare timezone.
