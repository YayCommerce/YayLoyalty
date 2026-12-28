---
id: BL-95
title: An emoji in a segment name crashes the Customers page on WordPress 7.1.3
kind: deferred
status: planned:P-56
from: P-50
affects: []
default: 
decision:
created: 2026-12-28
settled: 2026-12-28
---
# BL-95 An emoji in a segment name crashes the Customers page on WordPress 7.1.3

<!-- yay:links -->
[P-50](../plans/segment-names-keep-their-first-60-letters-in-every.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm BL-95.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->

Pro only, and not caused by P-50, which doesn't change the picker. Seen 2026-12-28 in Chrome 159 with WordPress 7.1.3; the same Chrome on WordPress 7.2 doesn't load the script, so the page isn't affected there.

- **Repro:** Customers, save a segment named "😀 VIP", reload, open Saved segment, pick it. The page is replaced by "500 Failed to execute 'removeChild' on 'Node'". Reloading brings the page back, but the segment can't be picked, so it can't be removed either.
- **Cause:** when WordPress decides the browser lacks its newest emoji, its script `twemoji.js` swaps emoji text for `<img>` inside the page. React then can't find the text node it drew. With the script blocked, the same steps work in Chromium, Firefox and WebKit.
- **Checked too:** an emoji in a customer's name in the Customers table doesn't crash when searching or leaving the page. Campaign, reward and tier names in pickers weren't tried.
- **Likely fix:** keep WordPress's script off the admin app, for example with its `wp-exclude-emoji` class on the app root and on the portals, or by not printing the script on this page. It fits R-64.
