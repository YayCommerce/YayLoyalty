---
id: P-42
title: A tier filter with no live tier matches no one
status: in-progress
from: BS-31
roadmap: R-52
design:
picture: confirmed 2026-12-25
mockup:
type: fix
branch: fix/p-42-a-tier-filter-with-no-live-tier-matches-no-on
pr:
editions: [pro, lite]
created: 2026-12-25
---
# P-42 A tier filter with no live tier matches no one

<!-- yay:links -->
[BS-31](../brainstorms/2026-12-25-a-tier-filter-with-no-live-tier-matches-no-one.md) · [R-52](../roadmap/v1.1.2.md#r-52-deleting-a-tier-makes-segments-that-filter-on-it-match-everyone) · [R-52 brief](../briefs/R-52-deleting-a-tier-makes-segments-that-filter-on-it-m.md)
<!-- /yay:links -->

## Goal
Picking a saved segment never lists customers the merchant didn't ask for. When its tier was deleted, or tiers are off, the segment matches no one and the page says why, so Adjust points can't reach the whole store by mistake.

Done means:
- A segment on a deleted tier only is empty from the moment the tier is deleted, and the Tier filter reads "Tier no longer exists".
- A segment on a deleted tier plus a live tier lists only the live tier's members.
- With tiers off, a segment that filters on a tier is empty, and works again when tiers are back on.
- Saving or removing another segment doesn't change what a segment filters on.
- The Delete tier dialog lists the segments that filter on the tier, and the delete still works.
- A segment with no deleted tier lists the same customers as in 1.1.1.

## Decisions
- **The server decides which tiers count, and a tier filter left with nothing matches nobody** (BS-31, picked by the user). The list, the export and the Adjust points preview all build their criteria in `CustomerRowFilters::to_criteria()`.
- **A separate `tier_match_none` criteria flag** (developer). An empty `tier_ids` already means "no filter"; reusing it is how the bug happened.
- **With tiers off, any tier filter matches nobody**, "No tier" included (the user, 2026-12-25).
- **The page decides on its own that a tier is deleted**, by comparing with the loaded tier list, so the REST answer gets no new flag (developer; the brief's hint suggested one). Until the list has loaded, or when it fails, nothing is labelled as deleted.
- **The segments move to the query cache**, seeded from the page load as the main settings are, so the picker and the Delete tier dialog read one list (developer).
- **The note goes above the empty state**, which keeps its "Clear all filters" button and suggestions (developer).

**Keeps working:** the segments option keeps its shape and schema version; `?tier=` in the page address; Lite still drops a tier filter from the address, since it has no tiers.

**Not in this plan:** blocking the delete, editing a segment in place, restoring a filter already lost, segment names in non-Latin letters (R-51).

## Picture
from BS-31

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

## Tasks
- [ ] T1 Match only live tiers: `to_criteria()` drops ids that aren't live and sets `tier_match_none` when a sent tier filter has nothing left or tiers are off; `where_fragments()` turns the flag into a condition no row meets — `includes/Controllers/CustomerRowFilters.php`, `includes/Repositories/CustomerRepository.php`, `tests/php/integration/Controllers/CustomerTierFilterTest.php` (new) [size: M]
- [ ] T2 Keep deleted tier ids in a segment: `sanitize_filters()` keeps `none` and any whole-number id on read and write, and `tier_tokens()` goes — `includes/Pro/Helpers/CustomerSegmentsHelper.php`, `tests/php/integration/Pro/Helpers/CustomerSegmentsHelperTest.php` (new) [size: S]
- [ ] T3 One segment list in the query cache, read by the picker and updated by save and remove — `apps/admin/src/pro/customers/customer-segments.queries.ts` (new), `apps/admin/src/pro/customers/customers-saved-segment-picker.ts`, `apps/admin/src/pro/customers/CustomersSaveSegmentDialog.tsx` [size: S]
- [ ] T4 Customers page: in Pro send the tier filter also while tiers are off, label a deleted tier in the filter and its text summary, show the deleted-tier or tiers-off note above the empty state — `apps/admin/src/pages/customers/CustomersPage.tsx`, `apps/admin/src/pages/customers/components/CustomersScreen.tsx`, `apps/admin/src/pro/customers/CustomersTierFilter.tsx`, `apps/admin/src/pro/index.ts`, `tests/js/pro/customers/segment-deleted-tier.test.tsx` (new) [size: M]
- [ ] T5 Delete tier dialog lists the segments that filter on the tier; deleting a tier or changing the tier settings refreshes the cached customer lists — `apps/admin/src/pro/tiers/TierCatalog.tsx`, `apps/admin/src/pro/tiers/tiers.queries.ts`, `tests/js/pro/tiers/tier-delete-segments.test.tsx` (new) [size: S]
- [ ] T6 Update the docs: the tier filter rule and what a segment stores, the shared segment list, the `CustomerSegmentsHelper` test row — `docs/knowledge/architecture.md`, `docs/knowledge/admin-spa.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- Tier deleted while a customer still holds its id: the list, the export ids and the Adjust points preview all return nobody; deleted plus live returns only the live tier's members; deleted plus "No tier" returns only customers without a tier; deleted plus a Balance range returns nobody (integration)
- Tiers off: any tier filter returns nobody, and no tier filter returns the same customers as before (integration)
- A tier filter of only unusable values returns nobody, and an empty one returns everyone (integration)
- A segment on a deleted tier keeps its id after another segment is saved and after one is removed (integration)
- Picking a segment on a deleted tier sends its id, shows "Tier no longer exists" and "No customers match until you pick another tier."; nothing is labelled while the tier list is loading or failed (js)
- Tiers off: the picked segment stays selected, its tier is sent, and the page shows "Tiers are off. Turn them on to use this segment." (js)
- The Delete tier dialog lists a segment saved in the same visit, and Delete still sends the request (js)
- `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- `vendor/bin/phpcs -n includes/Controllers/CustomerRowFilters.php includes/Repositories/CustomerRepository.php includes/Pro/Helpers/CustomerSegmentsHelper.php` → exit 0
- `./scripts/run.sh build lite` → exit 0
- On a Pro test site, save "Gold members" (Tier: Gold) and "Gold and Silver", then open Tiers and delete Gold → the dialog names both segments and the delete works. In Customers, "Gold members" is empty with the note, and "Gold and Silver" lists Silver members with "Silver" and "Tier no longer exists" in the Filter panel. Turn tiers off → "Gold and Silver" is empty with the tiers-off note; turn them on → its Silver members are back.

## Risks
- **"No filter" and "matches nothing" mixed up again** would bring the bug back, or empty the Customers list for every store. The two integration checks on empty and unusable values guard it.
- **Lite and Pro share `CustomerRowFilters`:** it may read the tiers table and the setting, but must not name Pro code.
- **A segment that already lost its filter** still lists everyone; the merchant has to make it again. Worth a line in the changelog.
- **Tiers off hides the Tier filter**, so a tier picked before stays active unseen. The note and "Clear all filters" are the way out.
- Roll back by reverting the PR: 1.1.1 reads the stored segments and drops deleted ids as it does today.
