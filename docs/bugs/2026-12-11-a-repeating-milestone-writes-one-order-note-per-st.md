---
id: B-16
title: A repeating milestone writes one order note per step
status: fixed
severity: low
editions: [pro]
found_in: 1.1.1-rc.2
fixed_in: 1.1.1
branch: fix/b-16-a-repeating-milestone-writes-one-order-note-p
pr: 297
created: 2026-12-11
---
# B-16 A repeating milestone writes one order note per step

## Symptoms
A $1,760 order that passes 35 steps of "300 points every $50" gets one order note per step.

## Environment
YayLoyalty 1.1.1-rc.2 built zips, WordPress 7.2, WooCommerce 11.3.1. Found in P-20's browser run.

## Repro steps
1. Add a spend milestone of $50, repeating.
2. Complete a $1,760 order.
3. Read its notes.

## Root cause
`includes/Pro/Milestones/MilestoneAwards.php:94`: `award()` calls `OrderListener::note_earned()` inside the loop over the steps. Confidence: high.

**Why now:** since repeating milestones shipped (1.1.0).
**Blast radius:** every note of earned points: purchases, renewals, and the daily limit's "held back" note.

## Fix options
1. One note per campaign, with its total (recommended).

## Regression test proposal
[integration] an order that crosses several steps of one campaign gets one note with their total.

## Fix
An order crossing several steps of a repeating milestone got one order note per step. It now gets one note with the total.

- `OrderListener::note_earned()` takes several outcomes and writes one note.
- `MilestoneAwards` notes once per campaign, also when a later step fails.

Verified: `yayh test run integration`: 351 OK. The new test failed without the fix (4 notes instead of 2).

Decided:
- One note per campaign, so two milestones on one order still read apart. The ledger keeps one row per step.
