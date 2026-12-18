---
item: R-52
title: Deleting a tier makes segments that filter on it match everyone
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-52 Deleting a tier makes segments that filter on it match everyone

<!-- yay:links -->
[R-52](../roadmap/v1.1.2.md#r-52-deleting-a-tier-makes-segments-that-filter-on-it-match-everyone)
<!-- /yay:links -->

## In one line
A saved customer segment that filters on a tier the merchant later deleted matches no one and says the tier was deleted, instead of quietly listing every customer.

## Problem
- A Pro merchant saves a segment such as "Gold members" with the Tier filter set to Gold, then deletes the Gold tier in Tiers.
- Picking that segment under Saved segment now drops the tier filter, so it lists every customer.
- Adjust points on the whole segment then changes the balance of customers the merchant never meant to touch.
- This also breaks the rule the Customers list already follows elsewhere: an unknown tier matches no one.
- How others do it: WPLoyalty blocks deleting a reward a campaign uses; Smile and Yotpo require turning the VIP program off before deleting a tier; WP Swings deletes silently.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. In YayCommerce › YayLoyalty › Tiers, the merchant deletes Gold. The Delete tier dialog lists the segments that filter on it, such as "Gold members", and still allows the delete.
2. In Customers, they pick "Gold members" under Saved segment.
3. The list is empty. The Tier filter reads "Deleted tier" where Gold was.
4. A short note above the empty list says the segment filters on a tier that was deleted, so no customer matches.
5. Adjust points for the segment has nobody to adjust.
6. A segment that filters on Gold and Silver lists only Silver members, and the filter shows "Silver, Deleted tier".

## Rules and edge cases
- A deleted tier in a segment matches no customer. It is never dropped from the filter.
- Other filters in the segment (Balance range, Expiring soon, No tier) work as before.
- The merchant can remove the deleted tier from the filter and save the result as a new segment, or remove the segment.
- The Delete tier dialog warns but never blocks.
- Pro only. Lite has no tiers or saved segments.
- Segments saved before 1.1.2 get this behavior when the deleted tier is still stored with them. See Open questions for the rest.

## Out of scope
- Blocking tier deletion while a segment uses it, as rewards do today.
- Turning tiers off before a delete.
- Editing a saved segment in place.

## Done when
- [ ] A segment that filters on a deleted tier matches no customer, and the merchant can see why.
- [ ] The segment's Tier filter shows "Deleted tier" and the note explains it.
- [ ] A segment on a deleted tier plus a live tier lists only the live tier's members.
- [ ] Adjust points on a segment with only a deleted tier adjusts nobody.
- [ ] The Delete tier dialog lists the segments that filter on the tier, and the delete still works.
- [ ] Segments with no deleted tier list the same customers as in 1.1.1.

## Open questions
- Saving or removing another segment may have already erased the deleted tier from older segments, which then can't be told apart from "all customers". Leaning: check in the plan; if so, accept it and mention it in the changelog.
- Exact words for "Deleted tier" and the note. Leaning: "Deleted tier" and "This segment filters on a tier that was deleted, so no customer matches."

## For developers
- Cause: `includes/Pro/Helpers/CustomerSegmentsHelper.php:199-216`, `sanitize_filters()` keeps only `tier_tokens()` (live tier ids) when reading a segment.
- This contradicts `CustomerRowFilters.php:133` ("unknown tier matches no row").
- Fix hint: keep unknown tier ids on read and let the row filter match none for them; send the SPA a flag for each deleted id so it can label it.
