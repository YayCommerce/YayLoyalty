---
id: BS-37
title: Schedule times use the offset of the date picked
status: decided
from: R-61
decision: Convert per date with WordPress's date library
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-37 Schedule times use the offset of the date picked

<!-- yay:links -->
[R-61](../roadmap/v1.1.2.md#r-61-reward-and-campaign-schedule-times-are-an-hour-off-across-daylight-saving) · [R-61 brief](../briefs/R-61-reward-and-campaign-schedule-times-are-an-hour-off.md)
<!-- /yay:links -->

## Problem
On a Pro store whose timezone is a city with daylight saving, a reward or campaign scheduled for the other season runs an hour off. In December, a New York store picks 1 July 2027 at 00:00 and it goes live at 01:00. In summer, picking 15 January at 00:00 makes it live at 23:00 on 14 January.

Cause: `getSiteOffsetMinutes()` (`apps/admin/src/components/ui/custom/schedule-fields.tsx:119`) reads `timezone.offset`, the site's offset today, and `siteLocalPartsToUtcString` and `utcStringToSiteLocalParts` use it for every date. Reading back makes the same mistake in reverse, so the field still shows 00:00. Storage and the live check (`includes/Enums/Status.php:48`) are right.

Checked by running the current functions in Node, not in a browser:
- **The wrong hour is visible in one place.** The brief says the merchant can't see it. The sentence under the fields goes through `dateI18n`, which knows daylight saving, and says 01:00.
- **The "ending as ... closes" day is also wrong near a change.** `formatDayBeforeStoredMoment` takes off 24 hours, but the spring change day has 23. An end of 15 March 2027 00:00 in New York says 13 March instead of 14 March.

## Picture
```
Rests on: brief R-61 (ready). As the brief says: each date uses the offset in force on
that date; reopening shows what was saved; fixed offsets such as UTC+7 see no change;
Pro only.
Checked: 7 statements against the code, 1 differs

Merchant, Rewards > edit a reward > Starts / Ends (campaigns the same), New York site:
  In December, picks      Starts [July 1, 2027] [00:00]
  Today:  the field says 00:00, the sentence below says 01:00, it goes live at 01:00
  After:  the field, the sentence and the live time are all 00:00

The night of the change (rule already in the brief):
  02:30 on March 14, 2027 (doesn't exist)   -> the field becomes 03:00
  01:30 on November 7, 2027 (happens twice) -> the first one
  Places that change at midnight, such as Chile: 00:00 that day -> the field becomes 01:00

Added, not in the brief:
  The day in "ending as ... closes" is right near a change too: March 14, not March 13.

Free: unchanged      Pro: as above
Data: no table, column or option added or changed. Still stored in UTC.

Schedules already saved an hour off are not rewritten: the data can't tell which ones
are wrong. After the update the field shows the real time (01:00) and the merchant
can correct it.
```

## Direction
**Convert with WordPress's own date library, per date.** Size S, almost all in `schedule-fields.tsx`.
- Stored UTC to the field: format the instant with `dateI18n`, the same function as the sentence below, so the two can't disagree.
- Field to stored UTC: try the offsets in force just before and just after the picked time, and keep the earliest instant that reads back as that time. When none does, take the first valid minute after the gap.
- The last day: step back a moment from the exclusive end, not 24 hours.

Why this one: the fault is only in the field, and `@wordpress/date` is already loaded, so there is no new library and no API change. A prototype gave the right time in all 15 cases tried: 5 daylight saving zones, Ho Chi Minh City, UTC and 3 fixed offsets. `getDate()` from the same library isn't enough alone: it turns 02:30 into 03:30, and the brief wants 03:00.

What would change my mind: another client writing local times to the REST API. Then the conversion belongs on the server.

## Discarded
- **Send local times and convert in PHP:** changes the REST contract and the schedule checks of both rewards and campaigns, for a fault that is only in the field.
- **The browser's own time zones (`Intl`):** its zone data can differ from WordPress's, so the field and the sentence could disagree again.

## Risks and edge cases
- **Typing on the day of the change:** the field may jump to 03:00 as soon as "02" is typed, before the rest. Needs a try in a real browser.
- **Saved schedules:** opening and saving one without touching its dates must keep the stored value as it is.
- **Fixed offsets, including half hours (UTC+5:45, UTC-3:30) and UTC:** must give exactly the 1.1.1 result.
- **The second 01:30 on the autumn night** can't be picked. Accepted by the brief's rule.
- **Lite:** the file sits in shared components, but only Pro's editors import it.

## Open questions
- None.
