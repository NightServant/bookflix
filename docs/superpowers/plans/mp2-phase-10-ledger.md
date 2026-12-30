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
- **P10-R14: a cover's surface step is a border on `::after`, clear at rest.** The plan's inset ring would be painted under the picture, and a hairline that always shows would change every cover on the site. Cost if wrong: one class.
- **P10-R15: two transitions that only repaint stay: the hero fan's `filter` and the edge fade's mask lengths.** Neither moves the layout, and both are on the tokens. Cost if wrong: two lines.
- **P10-R16: on a touch screen the Top 10's titles always show.** They came up on hover only, so a touch reader never saw them. The plan's `:focus-within` rule is left out, because nothing in that row takes focus. Cost if wrong: one media query.
- **P10-R17: no `x-save-check`: the "Saved." line from Phase 4 is the saved check.** `<x-settings.toggle-status>` already sits beside every switch and every Save button in Settings, in a live region of a fixed height. A second mark next to it would say the same thing twice. It keeps its three seconds, not the plan's 1.5, so the words can be read. Cost if wrong: one component.
- **P10-R18: the fields that check themselves are the name, the email and the headline in Settings.** No text field in Settings or the sign-in pages was validated live. These three have a rule a reader can break; the bio has only a length. The check runs when the reader leaves the field, never while they type, and Save still validates everything. The sign-up form stays as it is, because an answer about a taken address there would tell anyone who has an account. Cost if wrong: three attributes.
- **P10-R19: one CSS rule and one click guard, not an attribute on each trigger.** The plan adds `wire:loading.attr="disabled"` to every offender. `disabled` takes the focus away from someone on the keyboard, a spinner beside a label moves the page, and the next plain button would need both again. Livewire 4 already marks the control that started an action with `data-loading`; the rule and `resources/js/busy.js` read that mark. The scan holds every trigger to an element they reach. Cost if wrong: about 60 attributes.

## Tasks

| Task | Commit | Result |
|---|---|---|
| 10.1 Tokens, literals, reduced motion | `100d5d1` | DONE: `--motion-slow` is 300ms; new tokens for the stagger, the skeleton delay, the press and lift scales and the cross-fade easing. `MOTION` in `motion.js` is their twin, easings included. Every literal duration in the CSS, the views and the scripts now reads a token. One rule in the base layer makes every transition and animation instant under reduced motion. `MotionTokensTest` 7 (all failed before the change), `tests/Browser/MotionTest.php` 4 (the same); Components and Unit 523, LandingTest 44, HomeTest 14, ReaderChromeTest 24. |
| 10.2 Hover, focus and press | `49cd4ab` | DONE: `press` (0.98) on every `x-cta`; `lift` (1.04) on cover tiles, the Top 10 and the hero fan, for the mouse and for the keyboard, with a 1px border step. A hover only counts on a device that has one. The Top 10 shows its titles on touch screens. MotionTest 8, HomeTest 14, HomeRecommendationsTest 15, AccessibilityTest 7, CoverTileTest 5; Unit and Components with the landing feature file 293. |
| 10.3 Micro-interactions | `4e918e6` | DONE: "Saved." comes with a green check that pops in; the name, the email and the headline in Settings check themselves when left, with a green check or the error at once, and save nothing; the heart pops on the click that makes a favorite. `FieldCheckTest` 11 (new), MotionTest +4; Settings, Components and Unit 696, Library 482, Forms 55; browser: SettingsPageTest 18, SettingsTogglesTest 6, StoryPageTest 14, PreferencesPageTest 4, LibraryFlowTest 2. |
| 10.4 Loading states | `597666b` | DONE: a plain control dims at once and shows a spinner after 300ms, in the same box; no busy control takes a second click or key press, and none loses the focus. `WireLoadingCoverageTest` 14 (new) scans all 158 triggers, MotionTest +2. Admin 347, Reviews with Settings, Platforms and Components 538; browser: StaffPickEditorTest 2, SettingsSecurityTest 10, LibraryPageTest 12, LibraryFlowTest 2. |

### Task notes

- **10.1** A bare `transition-*` class now runs on the tokens too, through Tailwind's `--default-transition-duration`. The reduced-motion rule sets the transition delay to zero as well, or a zero-length change would still wait for its delay; it leaves an animation's delay alone, because that is what holds a skeleton back in Task 10.5. The reader's bars fade in 150ms where they took 200ms, and `ReaderChromeTest` says so. The Usage page's meters fill in 300ms (they took 700ms). `DESIGN.md` names the new values.
- **10.2** `lift` and `press` are two utilities in `app.css`, so a new tile or button takes the state by name. Under reduced motion neither moves; the border step still shows which tile is meant. The hero fan's buttons, the collection rows and the Discover covers had a hover state and no keyboard one; they have both now.
- **10.3** The heart's pop is decided on the server: `justFavorited` is true only in the answer to that click, so opening a story that is already a favorite plays nothing. The switch already slid and changed colour; a test now says so.
- **10.4** What the scan found. 25 plain `<button>`, 14 `x-chip`, 23 sortable column headings, 12 menu items and 2 links ran an action and showed nothing: the pager, the Library's status tabs and filters, the search chips, the collection's up, down and remove, the assistant's file and depth buttons and its archive, the licence and staff-pick rows, every admin filter tab and every sortable heading. All 20 `wire:submit` forms already had an `x-cta` submit button. Six more called the server from Alpine, where Livewire cannot tell which button did it, and now name their action: turn off two-factor, remove a passkey, view and regenerate the recovery codes, move a file to another story, and save an episode.
