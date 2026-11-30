---
item: R-20
title: Label adjustments that don't count toward tier points
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-20 Label adjustments that don't count toward tier points

## In one line
In the customer drawer, a staff points adjustment that was kept out of tier points says so, so support can tell why a customer's tier didn't move.

## Problem
- Staff can now untick "Count toward tier points" when adjusting points, to leave a customer's tier and tier progress unchanged.
- Afterwards, that adjustment looks exactly like one that counted, in both the drawer's Points ledger and its Activity log.
- Support then sees a balance that rose with no tier change, and no reason on screen. This was left out when the option shipped, and logged for later.

## What the user sees
1. Pro, tiers on: an admin opens Customers → a customer → Adjust points, adds 1,000 points with "Count toward tier points" unticked, and saves.
2. In the drawer's "Points ledger", that row shows its usual description and points, plus a muted line "Not counted toward tier points".
3. In the drawer's "Activity log", the matching "Points adjusted" row shows "+1,000 · "Goodwill" · not counted toward tier points".
4. An adjustment saved with the box ticked looks exactly as it does today, with no new line.
5. When the adjustment also has a customer description, both lines show: "Customer sees: …" first, then the tier line.

## Rules and edge cases
- The label shows on any staff adjustment that doesn't count toward tier points, including a balance-only one (with "Adjust lifetime totals too" unticked), since those never count either.
- Adjustments made before the option existed get the label by the same rule: balance-only ones show it, others don't.
- The label shows only in Pro with tiers turned on. With tiers off, or in Lite, rows look as today.
- Removing points works the same way: a −500 adjustment kept out of tier points carries the label.
- Only staff adjustments get the label. Earned, redeemed, expired and imported rows are unchanged.
- The customer never sees this label: My Account and emails are unchanged.

## Out of scope
- The store-wide Ledger page and the drawer's "Export ledger" CSV.
- Changing whether an existing adjustment counts; the label only reports it.
- The customer's own points history.

## Done when
- [ ] Pro with tiers on: an adjustment saved with "Count toward tier points" unticked shows "Not counted toward tier points" in the drawer's Points ledger.
- [ ] The same adjustment's row in the drawer's Activity log ends with "not counted toward tier points".
- [ ] An adjustment saved with the box ticked shows no new line in either tab.
- [ ] A balance-only adjustment shows the label. An earned-points row never does.
- [ ] With tiers turned off, or in the Lite build, no row shows the label.

## Open questions
- Should a balance-only adjustment carry the tier label, given it already differs from a full one? Leaning: yes; to a tester the two look the same today, and the label is the one place that says why the tier didn't move.
- Should the store-wide Ledger page get the same label? Leaning: not in this item; it has no tier context. It waits for a request.

## For developers
- Settles BL-24 (deferred from P-9).
- The ledger row already stores the choice. Rows with no stored choice follow their type, as the tier evaluator does, so the label matches what tiers actually counted.
