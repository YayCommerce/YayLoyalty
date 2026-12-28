---
id: P-47
title: Schedules run at the local time picked
status: done
from: BS-37
roadmap: R-61
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-47-schedules-run-at-the-local-time-picked
pr: 361
editions: [pro, lite]
created: 2026-12-28
---
# P-47 Schedules run at the local time picked

<!-- yay:links -->
[BS-37](../brainstorms/2026-12-28-schedule-times-use-the-offset-of-the-date-picked.md) · [R-61](../roadmap/v1.1.2.md#r-61-reward-and-campaign-schedule-times-are-an-hour-off-across-daylight-saving) · [R-61 brief](../briefs/R-61-reward-and-campaign-schedule-times-are-an-hour-off.md)
<!-- /yay:links -->

## Goal
On a Pro store whose timezone has daylight saving, rewards and campaigns start and end at the local time the merchant picked, in any season ([R-61 brief](../briefs/R-61-reward-and-campaign-schedule-times-are-an-hour-off.md)). Done means:
- A reward scheduled for the other side of a daylight saving change starts at the local time picked.
- Reopening it shows the same Starts and Ends date and time.
- A campaign scheduled across the change starts and ends at the picked local times.
- A site on a fixed UTC offset behaves exactly as in 1.1.1.
- The day in "ending as ... closes" is the last day the schedule runs, near a change too.

## Decisions
- **Each date is converted with WordPress's date library, at the offset of that date** (user, BS-37). No new library, no REST change.
- **A time that doesn't exist becomes the first valid minute after it, and a time that happens twice is the first of the two** (brief R-61). The library's own `getDate()` turns 02:30 into 03:30, so it doesn't fit.
- **Schedules already saved an hour off are not rewritten** (user, BS-37). The field shows their real time.
- **Changing the site's timezone after saving keeps the moment and changes the time shown**, as today (developer, explained to the user).
- **The time field shows what is typed until the merchant leaves it, then the stored time** (developer). Otherwise typing "02" on the night of the change would turn into 03:00 before the rest is typed. The form and the sentence below still follow every keystroke.
- **What the merchant picked stays the base for the next keystroke or date** (developer, from the review). The stored time of a skipped hour can fall on the next day (Nuuk) or keep 01:00 after the date moves on (Santiago).
- **A zone WordPress's date library lacks keeps today's site offset, as in 1.1.1** (developer, from the review). WordPress 7.2 ships 2023 zone data, without America/Coyhaique, and reads such a zone as the browser's.
- **The conversions use the library's `date()`, not `dateI18n()`** (developer): the same zone rules, without the site language, since the result is read back as numbers.
- **The two conversions live in `format.helper.ts`, in place of `splitStoredDateTime` and `joinStoredDateTime`** (developer): the schedule fields were their only caller, and a test can import the helper without the component.

**Keeps working:** a schedule opened and saved without touching its dates keeps its stored value; clearing a date; "Always on"; the start-before-end check.

**Not in this plan:** daylight saving on the dashboard and performance charts; a time zone picker (both out of scope in the brief).

## Picture
from BS-37, confirmed by the user on 2026-12-28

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

## Tasks
- [x] T1 Convert schedule times at the offset of their own date. Two functions in `format.helper.ts`, stored UTC to the site's date and time and back, replace `splitStoredDateTime`, `joinStoredDateTime` and the component's `getSiteOffsetMinutes`, `utcStringToSiteLocalParts`, `siteLocalPartsToUtcString` and `utcMsToParts`. `ScheduleBoundField` calls them and shows the typed time until the field loses focus — `apps/admin/src/lib/helpers/format.helper.ts`, `apps/admin/src/components/ui/custom/schedule-fields.tsx`, `tests/js/lib/helpers/format.helper.test.ts`, `tests/js/components/ui/schedule-fields.test.tsx` (new) [size: S]
- [x] T2 Name the right last day in "ending as ... closes". `formatDayBeforeStoredMoment` becomes a function in `format.helper.ts` that formats the minute before the exclusive end, with no 24-hour step and no midnight check — `apps/admin/src/lib/helpers/format.helper.ts`, `apps/admin/src/components/ui/custom/schedule-fields.tsx`, `tests/js/lib/helpers/format.helper.test.ts` [size: S]
- [x] T3 Bring the docs in line: the helpers, the rule that a site-local time is converted at its own date's offset, and the coverage row — `docs/knowledge/helpers.md`, `docs/knowledge/conventions.md`, `docs/knowledge/testing.md` [size: S]

## Verify
The JS tests set the site's zone and today's offset with `setSettings()`, so they give the same result in any season and on any machine.
- ✅ With today's offset at winter and at summer, 1 July 2027 00:00 and 15 January 2027 00:00 in New York are stored as 04:00 and 05:00 UTC, and read back as picked; London, Kyiv and Lord Howe (a half-hour change) also read back as picked (js) — proof: `yayh test run js --id=P-47` → 32 passed, with the viewer in Tokyo and in New York
- ✅ 14 March 2027 02:30 in New York is stored as 03:00 EDT; 7 November 2027 01:30 as the first one, EDT; 5 September 2027 00:00 in Santiago as 01:00 that day (js) — proof: `yayh test run js --id=P-47` → 32 passed, with the viewer in Tokyo and in New York
- ✅ UTC, UTC+7, UTC+5:45, UTC-3:30 and Ho Chi Minh City give the same stored values as the 1.1.1 formula; no date gives null (js) — proof: `yayh test run js --id=P-47` → 32 passed, with the viewer in Tokyo and in New York
- ✅ An end of 15 March 2027 00:00 in New York closes on 14 March; an end at 10:00 closes the same day; an end on a day with no midnight in Santiago closes the day before (js) — proof: `yayh test run js --id=P-47` → 32 passed, with the viewer in Tokyo and in New York
- ✅ Typing 02:00 then 02:30 on the night of the change keeps what is typed and stores 03:00; typing 23:30 in Nuuk stops at 28 March 00:00; in Santiago, 5 then 6 September goes back to 00:00; a cleared field starts again at 00:00 (js) — proof: `yayh test run js --id=P-47` → 32 passed, with the viewer in Tokyo and in New York
- ✅ A zone the date library lacks keeps the site's offset, whatever the viewer's zone (js) — proof: `yayh test run js --id=P-47` → 32 passed, with the viewer in Tokyo and in New York
- ✅ `yayh test run js` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ✅ `cd apps/admin && npx eslint src/lib/helpers/format.helper.ts src/components/ui/custom/schedule-fields.tsx` → exit 0
- ✅ The reward editor, the campaign editor and the smoke flows still save and reload: `@flow-reward-editor`, `@flow-campaign-condition-match`, `@smoke` (e2e) — proof: `yayh e2e run --grep "@flow-reward-editor|@flow-campaign-condition-match|@smoke"` → 7 passed
- ✅ Browser, wp-env site set to New York, Rewards › edit a reward: pick a Starts and an Ends in the other season, save and reload. The fields and the sentence show the picked times. The stored value, read in the database, is the right UTC time, and `Status::is_live_at()` is false one minute before the picked start and true at it (manual) — proof: script in Chromium with the viewer in Vietnam → 1 July 2027 00:00 stored as 04:00 UTC, reopened as picked; not live at 23:59, live at 00:00
- ✅ Browser, a campaign's "Status and schedule" card: the same (manual) — proof: same script → same result
- ✅ Browser, on 14 March 2027: type 02:30, and separately 21:00. Typing is never interrupted. On leaving the field, the first shows 03:00 and the second 21:00 (manual) — proof: 24-hour clock → 02:30 shows 03:00 after leaving, 21:00 stays 21:00. A 12-hour (AM/PM) clock was not run
- ✅ Browser, a reward stored an hour off before the change: the field shows 01:00, and saving it untouched leaves the stored value as it was (manual) — proof: row at 05:00 UTC → field shows 01:00; renamed and saved, still 05:00 UTC
- ✅ Browser, after saving, change the site's timezone from New York to UTC+7: the stored value stays, and the field shows 11:00 for 1 July 2027 00:00 New York (manual) — proof: → stored 04:00 UTC unchanged, field shows 11:00

## Risks
- **A schedule moves on a site that was right.** The likeliest mistake is the sign or a half-hour offset. The fixed-offset cases compare with the old formula.
- **Old schedules look changed after the update.** A field that said 00:00 says 01:00. The reward already ran at 01:00; worth a line in the changelog.
- **WordPress's bundled zone data can be older than PHP's.** A country that has just changed its rules could be an hour off until WordPress updates. The sentence below the field has the same limit today.
- **Lite:** `format.helper.ts` is shared, so both builds are checked; no Lite screen uses the schedule fields.
- Data changes: none. No option, table, column or setting, and nothing to migrate or uninstall.
- **Roll back:** revert the PR. The hour's error comes back in the editor; saved schedules keep their moment.
