# Masterplan 2, Phase 10 ledger: motion, design-tells audit and final report

Plan: `mp2-phase-10-motion-report.md`. Branch `mp2-phase-10-motion-report`, stacked on Phase 9's tip `51213a6` (D2-24), because Phase 9 (PR #56) is open and unmerged. Append-only. Built without subagents (owner rule), so the plan's subagent instructions do not apply. The old `phase-10-ledger.md` belongs to Masterplan 1.

The cloud container's setup is the one in the Phase 9 ledger (PHP 8.4, Postgres 17 with pgvector, the preinstalled Chromium, a throwaway `APP_KEY` in the process environment).

## Baseline re-check (2026-12-30, on `51213a6`)

| Step | Found |
|---|---|
| Tokens | `--motion-fast` 150, `--motion-base` 250, `--motion-slow` 400 and `--ease-out-bookflix`, at `app.css:88-91`. Phases 4 to 9 added none. |
| Literal durations | As the plan lists, moved a few lines (`app.css` 449, 475, 670, 741, 750; `landing.css` 50, 51, 252; `switch.blade.php` 30, 39; `charts.js` 41; `book-scene.js` 488; `motion.js`). New since the plan: `usage-fill` 700ms (`app.css` 810), the assistant's dots and caret (778 to 831), `admin-charts.js` 71, `assistant-attach.js` 114, `toggle-status.blade.php` 13. |
| Unguarded transitions | Five `transition-colors` (landing header, pager, admin tabs, two staff-pick switches, the two-factor dialog) and two `transition-opacity` in Flux's toast. |
| Livewire triggers | 159 lines with `wire:click` or `wire:submit` (118 when the plan was written); `wire:loading` is used 24 times in 12 files. |
| Skeletons | None. The only hits are the `subject-tile` comment and `animate-pulse` in the recovery codes. |
| Reveals | Six, as listed: `scattered`, `shelf`, `series/⚡show:170`, `stories/⚡show:416`, `discover/⚡index:283` and `:327`. No parallax. |
| Progress bar | `config/livewire.php` reads `#2299dd`. Livewire 4.4.8 has `wire:transition.navigate` (`livewire.esm.js:15200`). |
| Dialogs | 21 views use `flux:modal` or `x-dialog`, `x-confirm-dialog` among them; the command palette is the only `x-dialog`. |
| Existing guards | `RedForCtasOnlyTest` and `NoRawColorsTest`: 9 passed. `tests/Browser/AccessibilityTest.php`: 7 passed. |
| Fonts (for H) | `vite.config.js` loads Instrument Sans from Bunny; `--font-sans` begins with `'Netflix Sans'` and does not name Instrument Sans. |

## Rulings

P10-R1 to P10-R12 are in the plan, with their costs. Rulings made while building follow, numbered on.
- **P10-R13: the assistant's three dots and typing caret join P10-R2's list of ambient loops.** They came after the plan was written (PR #51). They show that an answer is on its way, answer nothing the reader did, and are still under reduced motion. Cost if wrong: none.

## Tasks

| Task | Commit | Result |
|---|---|---|
| 10.1 Tokens, literals, reduced motion | `100d5d1` | DONE: `--motion-slow` is 300ms; new tokens for the stagger, the skeleton delay, the press and lift scales and the cross-fade easing. `MOTION` in `motion.js` is their twin, easings included. Every literal duration in the CSS, the views and the scripts now reads a token. One rule in the base layer makes every transition and animation instant under reduced motion. `MotionTokensTest` 7 (all failed before the change), `tests/Browser/MotionTest.php` 4 (the same); Components and Unit 523, LandingTest 44, HomeTest 14, ReaderChromeTest 24. |

### Task notes

- **10.1** A bare `transition-*` class now runs on the tokens too, through Tailwind's `--default-transition-duration`. The reduced-motion rule sets the transition delay to zero as well, or a zero-length change would still wait for its delay; it leaves an animation's delay alone, because that is what holds a skeleton back in Task 10.5. The reader's bars fade in 150ms where they took 200ms, and `ReaderChromeTest` says so. The Usage page's meters fill in 300ms (they took 700ms). `DESIGN.md` names the new values.
