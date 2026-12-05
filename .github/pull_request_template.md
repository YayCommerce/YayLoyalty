<!-- Title: conventional header, e.g. feat(checkout): add express buttons -->

## What and why
<!-- One paragraph. Link the artifact: P-<n> for a plan, B-<n> for a bug, R-<n> for a roadmap item. -->

## Picture
<!-- What was promised, so the build is reviewed against it: the plan's confirmed ## Picture (or "Rests on: brief R-<n>" and the lines the direction added), the mockup path, and each question sent to the product owner (BL-<n>, the default built). "none: nothing customers see" when the preview was skipped. -->

## Changes
-

## Worth a closer look
<!-- The 2–5 places where the reasoning is subtle or the risk sits (risk-3 tasks first): path:line (or the function), what it does and why it's done that way. Not a list of every change. "nothing unusual" if none. -->
-

## Verified
<!-- The exact commands you ran and the UI checks you did, with the result. "Tests: none" is fine when the plan has no test-layer checks. -->
- [ ] lint / typecheck / tests that apply
- [ ] manual check:

## Not verified
<!-- What wasn't run here and why (no browser, no Docker, one order storage only, one edition), and what someone must do before merging. "none" if everything ran. -->

## How to test
<!-- Numbered steps a reviewer can follow on a test site: where to click or which command, the input, and what they should see. Include one edge case. -->
1.

## Decided
<!-- The choices made where the plan or request was silent (names other code will use, defaults, where it hooks in, scope), one line each with its proof: "because <file:line, an id, or judgment: why>". "none" if none. -->

## Open decisions and later work
<!-- Backlog notes this branch wrote, left open or settled: BL-<n>, the question or the work, and the default built. "none" if none. -->

## Review
<!-- yay:bug-reviewer (correctness, security, compat, editions, data) and yay:code-reviewer (reuse, comments), plus `yayh review diff`: findings fixed (one line each), findings answered with the reason, open questions for the human reviewer. "clean" if none. -->

## Editions
<!-- pro, lite: which ones does this touch? -->

## Notes for release
<!-- Customer-facing one-liner for the changelog, or "internal". -->
