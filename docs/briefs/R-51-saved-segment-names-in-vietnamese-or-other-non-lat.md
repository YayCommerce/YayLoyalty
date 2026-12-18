---
item: R-51
title: Saved segment names in Vietnamese or other non-Latin letters are cut wrong or vanish
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-51 Saved segment names in Vietnamese or other non-Latin letters are cut wrong or vanish

<!-- yay:links -->
[R-51](../roadmap/v1.1.2.md#r-51-saved-segment-names-in-vietnamese-or-other-non-latin-letters-are-cut-wrong-or-vanish)
<!-- /yay:links -->

## In one line
A customer segment saved with a long Vietnamese, Chinese or other name keeps its first 60 letters intact. It always shows in the list.

## Problem
- Segment names are limited to 60, but the limit counts bytes, not letters. A Vietnamese or Chinese name can be cut after about 20 letters, sometimes in the middle of a letter.
- A name cut mid-letter is unreadable. The save looks fine, but the segment never appears under Saved segment, and the picker jumps to another segment.
- Two long names that begin the same way are refused with "A segment with that name already exists." even though they differ.
- The Segment name field gives no hint of the limit.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. In YayCommerce › YayLoyalty › Customers, a Pro merchant sets filters and clicks "Save current filters as segment".
2. In Segment name, the field stops taking text at 60 letters, whatever the language.
3. They click Save. The segment appears in the Saved segment list with exactly the name they typed, and is picked.
4. A name under 60 letters in Vietnamese with accents is saved whole, accents included.

## Rules and edge cases
- The 60 limit counts letters as the merchant reads them, in every language.
- A name is never cut in the middle of a letter.
- "A segment with that name already exists." shows only when the saved names really match, ignoring case.
- Pasting a longer name keeps the first 60 letters in the field, so what the merchant sees is what is saved.
- Pro only. Lite has no saved segments.
- Segments that vanished in 1.1.1: see Open questions.

## Out of scope
- Renaming a saved segment.
- Raising the 60-letter limit or the number of segments a store can save.

## Done when
- [ ] A segment saved with a long Vietnamese name appears in the list with its name cut at 60 letters, never lost.
- [ ] A Chinese name of 60 characters saves whole and appears in the list.
- [ ] The Segment name field takes no more than 60 letters in any language.
- [ ] Two names that share their first 40 letters but differ after that both save.

## Open questions
- Should 1.1.2 bring back segments saved in 1.1.1 that vanished because of a broken name, by dropping the broken last letter? Leaning: yes, so merchants get their segments back without saving them again.

## For developers
- Cause: `includes/Pro/Helpers/CustomerSegmentsHelper.php:75`, `substr( sanitize_text_field( $name ), 0, 60 )` cuts by bytes. On read, `sanitize_text_field()` blanks the invalid string and the segment is dropped; the request still returns 200.
- Save dialog `apps/admin/src/pro/customers/CustomersSaveSegmentDialog.tsx:68` has no limit.
- Fix hint: `mb_substr` on save, a matching `maxLength` in the dialog, and on read, repair a name that ends mid-letter instead of dropping the segment.
