---
id: P-50
title: Segment names keep their first 60 letters in every language
status: in-progress
from: R-51
roadmap: R-51
design:
picture: skipped brief R-51 covers it
mockup:
type: fix
branch: fix/p-50-segment-names-keep-their-first-60-letters-in
pr:
editions: [pro, lite]
created: 2026-12-28
---
# P-50 Segment names keep their first 60 letters in every language

<!-- yay:links -->
[R-51](../roadmap/v1.1.2.md#r-51-saved-segment-names-in-vietnamese-or-other-non-latin-letters-are-cut-wrong-or-vanish) · [R-51 brief](../briefs/R-51-saved-segment-names-in-vietnamese-or-other-non-lat.md)
<!-- /yay:links -->

## Goal
A Pro merchant can name a saved customer segment in any language. The name keeps its first 60 letters, and the segment always shows in the list.

Done means the brief's four checks: a long Vietnamese name is saved at 60 letters and listed; a 60-character Chinese name saves whole; the Segment name field takes no more than 60 letters in any language; two names that share their first 40 letters both save.

## Decisions
- **What really happens** (reproduced on `dev-1.1.2` in a browser, 2026-12-28): `substr()` in `CustomerSegmentsHelper::sanitize_name()` can cut inside a letter. The option row then isn't written, no database error is reported, and the request still answers 200. The brief says the segment is stored and dropped on read; it is never stored. The fix is the same: no cut inside a letter.
- **A letter is what the reader sees as one**, as the brief's rule asks: an accent stored apart from its letter, or an emoji, belongs to one letter. PHP cuts with PCRE's `\X`, the field with `Intl.Segmenter`. Both gave the same 60 letters for Vietnamese (accents joined and apart), Chinese, Thai, Hindi and emoji on PHP 8.3. `mb_substr` and `maxLength` count the parts of a letter, so they could still drop an accent (developer). On PHP 7.4 one joined emoji (a family) counts differently; the name stays readable.
- `\X` needs no PHP extension, unlike `grapheme_substr()` (developer).
- The field cuts in its change handler, not while an input method is still composing a letter (Vietnamese, Chinese keyboards); it cuts when the composing ends (developer). Typing in the middle of a full name pushes its last letter out.
- A browser without `Intl.Segmenter` doesn't limit the field; the server still cuts (developer).
- The duplicate check needs no change: it already compares the whole stored name, ignoring case.

**Keeps working:** segments already saved, whose names are 60 bytes or less; the option's shape and schema version; saving, picking and removing segments; Lite, which has no saved segments.

**Not in this plan:** renaming a segment, the limits of 60 letters and 50 segments, a hint or counter under the field, bringing back segments that were never stored, other text limits (R-50).

## Tasks
- [x] T1 Cut the name after 60 letters instead of 60 bytes, and drop a space left at the end by the cut, in `sanitize_name()`. With its integration tests — `includes/Pro/Helpers/CustomerSegmentsHelper.php`, `tests/php/integration/Pro/Helpers/CustomerSegmentNameTest.php` (new) [size: S]
- [ ] T2 Keep the first 60 letters of what is typed or pasted in the Segment name field. The limit and the cut sit next to the segments API client, which already mirrors the PHP helper. With its js test — `apps/admin/src/pro/customers/customer-segments.api.ts`, `apps/admin/src/pro/customers/CustomersSaveSegmentDialog.tsx`, `tests/js/pro/customers/segment-name-limit.test.tsx` (new) [size: S]
- [ ] T3 Move the segment names row from candidate to covered and remove the byte `substr` question; correct the cause in the brief — `docs/knowledge/testing.md`, `docs/briefs/R-51-saved-segment-names-in-vietnamese-or-other-non-lat.md` [size: S]

## Verify
- [ ] A 72-letter Vietnamese name is stored with its first 60 letters and read back from the database after the cache is cleared; earlier segments stay (integration)
- [ ] The same name with its accents stored apart keeps 60 whole letters (integration)
- [ ] A 60-character Chinese name saves whole (integration)
- [ ] Two names that share their first 40 letters both save; the same name in another case is refused as a duplicate (integration)
- [ ] A segment with a 60-letter name can be removed (integration)
- [ ] A name whose 60th letter is a space is stored without it (integration)
- [ ] Pasting 72 Vietnamese letters leaves the first 60 in the field, and Save sends exactly those (js)
- [ ] The field leaves text alone while an input method is composing, and cuts it when that ends (js)
- [ ] `./scripts/run.sh build lite` → exit 0
- [ ] `./scripts/run.sh build pro` → exit 0
- [ ] With the Pro build, repeat the reproduction on the test site: Customers › Filter › a Balance range › "Save current filters as segment". The long Vietnamese name is picked and listed at 60 letters, the 60-character Chinese name is whole, the two names that share 40 letters both save, and all are there after a reload.

## Risks
- Typing with a Vietnamese or Chinese keyboard near the limit is the fragile part. The js test imitates it; a real keyboard needs a try by hand.
- Segments lost before the update can't come back, because they were never stored. The merchant saves them again.
- Names already cut to about 20 Chinese characters stay cut; renaming is out of scope.
- Roll back by reverting T1 and T2. Names saved meanwhile that are longer than 60 bytes would then be cut on read, or dropped from the list; no other data is involved.
