---
id: BS-31
title: A tier filter with no live tier matches no one
status: decided
from: R-52
decision: The server decides which tiers count
picture: confirmed 2026-12-25
mockup:
created: 2026-12-25
---
# BS-31 A tier filter with no live tier matches no one

<!-- yay:links -->
[R-52](../roadmap/v1.1.2.md#r-52-deleting-a-tier-makes-segments-that-filter-on-it-match-everyone) · [R-52 brief](../briefs/R-52-deleting-a-tier-makes-segments-that-filter-on-it-m.md)
<!-- /yay:links -->

## Problem
A Pro merchant saves a segment such as "Gold members", then deletes Gold. Reading the segment keeps only live tier ids (`CustomerSegmentsHelper.php:208-219`), so its tier filter becomes empty, and an empty filter means every customer. Adjust points on the whole segment then changes balances the merchant never meant to touch. Segments are used on the Customers page only.

Found by reading the code on 2026-12-25, not reproduced on a site:
- **The filter is lost for good.** Saving or removing any segment writes the cleaned list back (`append_segment()`, `remove_segment()`), so the deleted id is gone from the option too.
- **A deleted tier can still match.** Deleting is a soft delete that only requests a tier review. The SQL compares ids (`CustomerRepository.php:1015-1020`), so customers not reviewed yet still match the deleted tier.
- **Tiers turned off.** The Customers page then drops the tier filter (`CustomersPage.tsx:23-25`), and picking "Gold members" falls back to "All customers" with no tier filter.
- **A tier filter with only unusable values also means no filter** (`CustomerRowFilters::tier_tokens()`).

The user put the first three in R-52's scope on 2026-12-25; the brief does not mention them.

## Picture
```
Rests on: brief R-52 (ready). Its steps, rules and "Done when" stay as written.
Checked: 8 statements against the code, 2 differ

Adds:
  Gold just deleted, customers not reviewed yet
    Pick "Gold members": empty at once, even though customers still hold Gold.

  Gold deleted, then another segment is saved or removed
    "Gold members" keeps its filter on the deleted Gold.

  Tiers off, then pick "Gold members"
    Saved segment: [Gold members v]   Remove segment
    Note: "Tiers are off. Turn them on to use this segment."
    The list is empty and Adjust points has nobody to adjust.
    Tiers back on: the segment works as before.

  Delete tier dialog
    Delete "Gold"?
    These saved segments filter on this tier: Gold members, VIP spring
    [Cancel] [Delete]
    Includes a segment saved a moment ago, without a page reload.

Free: unchanged      Pro: everything above
Data: the existing segments option, which now keeps deleted tier ids. No migration.

Assumptions, confirmed by the user:
  Tiers off: a segment with any tier value is empty, "No tier" and other filters included.
  "Tiers are off. Turn them on to use this segment." is new wording, not from the brief.
  A segment that already lost its filter can't be restored; the merchant makes it again.
```

Where the code differs from the brief:
- The Tier filter sits in the Filter panel, closed by default, so the merchant sees the note first and "Tier no longer exists" after opening the panel.
- An unknown tier matches no one only once no customer still holds its id.

## Direction
**The server decides which tiers count.** Size M (the roadmap says S; the three added cases and the shared segment list make up the difference).

- **Matching:** the criteria built by `CustomerRowFilters::to_criteria()` keep only live tiers. A tier filter that was sent but has nothing left to match, or any tier filter while tiers are off, matches no customer. The list, the export and the Adjust points preview all build their criteria there.
- **Storage:** `CustomerSegmentsHelper` keeps well-formed tier ids on read and write, whether or not the tier is live.
- **Customers page:** sends the tier filter as chosen, tiers on or off. A chosen id missing from the loaded tier list reads "Tier no longer exists". The note above the empty list says why: deleted tier or tiers off.
- **Delete tier dialog:** lists the segments that filter on the tier. The picker and the dialog share one segment list; today the picker keeps its own copy, read from the page load.

Why: one rule in one place covers every action on a segment, and a wrong or old filter fails to nobody instead of everybody.

What would change my mind: another caller that needs to list customers by a deleted tier. None was found.

## Discarded
- **Only keep the deleted id in the segment** (the brief's hint): smaller, but the segment can still list former Gold customers until the review reaches them, and tiers off is not covered.
- **Disable a broken segment in the picker:** simple, but the merchant couldn't remove it, and Gold plus Silver would stop working, against the brief.

## Risks and edge cases
- `CustomerRowFilters` ships in Lite: it may read the tiers table and the setting, but must not name Pro code.
- "No filter" (empty) and "a filter that matches nothing" must stay distinct all the way to the SQL, or the bug returns.
- While the tier list is loading or failed to load, no tier may be labelled as deleted.
- Gold (deleted) plus "No tier" still lists customers without a tier while tiers are on. Those who held Gold join it only after their review.
- A tier filter in the page address (`?tier=`) follows the same rule.
- The "drop a filter" suggestions on an empty list must not replace the note.
- A segment without a tier filter lists the same customers as in 1.1.1.
- Segments still stored with the deleted id, not rewritten since, work again after the update.

## Open questions
None
