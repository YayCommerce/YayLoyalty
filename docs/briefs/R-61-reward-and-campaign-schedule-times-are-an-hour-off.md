---
item: R-61
title: Reward and campaign schedule times are an hour off across daylight saving
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-61 Reward and campaign schedule times are an hour off across daylight saving

<!-- yay:links -->
[R-61](../roadmap/v1.1.2.md#r-61-reward-and-campaign-schedule-times-are-an-hour-off-across-daylight-saving)
<!-- /yay:links -->

## In one line
Rewards and campaigns scheduled across a daylight saving change start and end at the local time the merchant picked. Today they run an hour off.

## Problem
- Pro merchants whose site timezone is a city with daylight saving (Settings › General › Timezone, for example America/New_York).
- The Starts and Ends fields convert every date with today's UTC offset. A date in the other season lands an hour off.
- Example from the review: in December, a reward set to start 1 July 2027 at 00:00 goes live at 01:00 local time. The editor still shows 00:00, so the merchant can't see it.
- How we know: code review of v1.1.1, 2026-12-18. The conversion was traced in code.

## What the user sees
1. In YayCommerce › YayLoyalty › Rewards, the merchant opens a reward and sets Starts and Ends in the schedule fields, in any season.
2. The note under the fields still says the times are in the site's timezone (for example "Times are in America/New_York").
3. After saving and reopening, the fields show the same date and time the merchant picked.
4. The reward goes live and ends at exactly those local times on the storefront.
5. The campaign editor's "Status and schedule" card works the same way.

## Rules and edge cases
- Each date uses the timezone offset in force on that date, not today's.
- Sites set to a fixed offset (such as UTC+7) or UTC have no daylight saving and see no change.
- Pro only: the schedule fields are in Pro's reward and campaign editors.
- Schedules saved before 1.1.2 are not changed. After the update, the editor shows their real local start time, which may read an hour off from what the merchant typed; they re-save it if needed.

## Out of scope
- Daylight saving on the dashboard and campaign performance charts (accepted as is).
- Showing two time zones or a time zone picker in the editor.

## Done when
- [ ] A reward scheduled for a date on the other side of a daylight saving change starts at the local time the merchant picked.
- [ ] Reopening that reward shows the same Starts and Ends date and time that were saved.
- [ ] A campaign scheduled across the change starts and ends at the picked local times.
- [ ] On a site set to a fixed UTC offset, schedules behave exactly as in 1.1.1.

## Open questions
- Should 1.1.2 tell merchants that existing schedules may read an hour off (a notice or the changelog only)? Leaning: changelog only; we can't tell which saved schedules were affected, and most stores schedule within the same season.
- A time that doesn't exist on the spring-forward night (such as 02:30), or happens twice on the fall-back night: what do we save? Leaning: the first valid time after a missing one, and the first of a doubled one.

## For developers
- Cause: `apps/admin/src/components/ui/custom/schedule-fields.tsx`, `getSiteOffsetMinutes()` (~line 120) reads `getSettings().timezone.offset`, the current offset, and `siteLocalPartsToUtcString` / `utcStringToSiteLocalParts` use it for any date.
- Fix hint: convert with the site's timezone name (`timezone.string`) for that date. Stored dates stay UTC.
