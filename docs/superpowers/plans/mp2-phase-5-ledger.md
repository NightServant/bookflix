# Masterplan 2, Phase 5 ledger: admin redesign

Plan: `mp2-phase-5-admin.md`. Branch `mp2-phase-5-admin` from `main` at 2b2b03c (Phase 4 merged as #46). Append-only.

## Baseline re-check (2026-12-04, on `main` at 2b2b03c)

| Check | Result |
|---|---|
| Admin routes | 13 `admin.*` routes in `routes/admin.php`: `index`, `providers`, `media.index`, `media.edit`, `duplicates`, `classifications`, `staff-picks`, `content`, `content.preview`, `models`, `models.compare`, `users`, `moderation`. `settings.edit` exists (Phase 4); `profile.edit` and `security.edit` are redirects into it, not pages. |
| Navigation and drawer | `admin_navigation` had ten items in four groups; Phase 2's drawer (focus to the first link on open, Escape gives focus back, scroll lock) in `layouts/admin.blade.php` kept; it had no focus trap (P5-R31). |
| Buttons on admin pages | 30 `wire:confirm` or `<flux:button` in `resources/views/pages/admin`. `x-cta` variants across `resources/views`: 5 danger, 12 light, 15 outline, 69 secondary (the plan's Part A counts were older: 5, 7, 18, 73). |
| Fortify | No `updateProfileInformation` feature; `app/Actions/Fortify` holds `CreateNewUser` and `ResetUserPassword` only (P5-R4 holds). |
| Settings save method | `updateProfileInformation` on `pages::settings.profile`; security actions go through `$store.passwordGate` and `<x-settings.password-dialog>` (D2-18). |
| Tests at 25 a page | `AdminUsersTest` ("the list is paginated at 25") and `ClassificationReviewTest`: both now 10. |
| `tests/Browser/NoHorizontalScrollTest.php` | Present (Phase 2). |

After the phase: 0 `wire:confirm` or `<flux:button` under `pages/admin`; `x-cta` variants 7 danger, 9 light (reader and settings views only), 28 outline, 6 primary, 80 secondary.

## Owner answers

- The owner asked for the phase to be started and finished in one run after #46 merged (2026-12-04). No question was put to them; the defaults below apply and the open items are listed as Needs decision in the PR.
- Phase 4's "Remove the change password section in settings. We will use it WITH auth logic flow." is applied to the admin settings page too (P5-R13).
- "In admin tables' toolbar, remove the background color and border of the card." (2026-12-04, after the PR opened): applied as P5-R34.
- (2026-12-04, on the open PR) "Stat Cards in Group and Chart should have the same height in Admin Table view. Apply one column behavior if neccessary (small or default laptop screens)." Applied as P5-R39. "Toolbar must need rearrangement in search, dropdown and status filters because it is broken in small and default laptop screens. Search bar and multiselection tab at first row and dropdown filters in second row with left alignment, not right." Applied as P5-R38. "Stat Cards in overview page should be four, not five." Applied as P5-R37. "Avatar profile section should be centered in the app sidebar." Applied as P5-R36.
- (2026-12-04, on the open PR) "I also request to largen the numbers in stat cards. Swap the following: Dropdown - first row Multi-selection tab - second row Succeed word is broken into two words in the sync page." Applied as P5-R40 (larger figures, "Succeeded" whole) and P5-R41 (dropdowns on the first row, status tabs on the second), which replaces P5-R38's row order.

## Rulings

- **P5-R13 Admin settings has no change password.** The plan's A6 list has "change password", but the owner removed it from settings in Phase 4 (P4-R20) in favour of the reset flow. An admin changes their password the same way a reader does. *Cost:* none; it is the owner's call already made.
- **P5-R11 (as built) Security is the settings page's own section, embedded.** The admin settings page renders the reader settings page's Security section (two-factor, passkeys, sessions) behind the same password dialog, so admins keep passkey management. The plan's Needs decision on admin passkeys is therefore closed. *Cost:* none.
- **P5-R14 No deactivate on admin settings.** A6 does not list it, and an admin deactivating their own account from the admin area is a lock-out risk; the reader Account section is not embedded. *Cost:* low.
- **P5-R15 The trait resets the page through `updatedAdminTable`.** Livewire calls a trait's `updated<TraitName>` hook for every property change, so pages keep their own `updated()` free; a change to the search, the sort or a filter property goes back to page 1. *Cost:* none.
- **P5-R16 The work queue sorts by severity, then waiting before clear, then oldest first, then label.** Rows with no oldest date (a never-synced provider) come after dated ones, and the label makes the order stable. *Cost:* none.
- **P5-R17 Overview query budget 28 cold, 5 warm (was 25 and 2 in the plan).** Measured 25 queries cold (the counts, five figures, four 30-day charts, the work queue) and 2 warm (the work queue's sync and reading-file rows, which are not cached); each budget is the measure plus 3. *Cost:* none.
- **P5-R18 Staff picks uses the trait; its editor's story search is `storySearch`.** The trait owns `search` (`q`) for the table, so the editor's own search moved to `storySearch` (its Escape handler and `wire:model` follow). *Cost:* none.
- **P5-R19 `ordered()` and `paginated()` also take a query builder.** Reports lists reported things grouped from `reports` (a `toBase()` aggregate), not models, so the trait's two helpers accept `Illuminate\Database\Query\Builder` as well; PHPStan types both paths. *Cost:* none.
- **P5-R20 Reading files' "Awaiting" figure leaves out failed imports.** `ContentSource::awaitingVerification()` is a file an admin has not vouched for (never a reader's own upload); the Awaiting figure and the Overview's queue row both add "not failed", so a failed import is counted once, under Failed, and the queue row equals the figure. The Unverified tab still lists failed imports too, as it did before the phase. *Cost:* none.
- **P5-R21 Reports' "actioned" is labelled "Hidden".** What an admin does to a report is hide the reported thing; the status value stays `actioned` in the data and the query string. *Cost:* none.
- **P5-R22 Users query budget 4 (was 3).** The figures now come from one aggregate query on top of the list, its count and the chart. *Cost:* none.
- **P5-R23 The table footer's noun follows the count.** `x-admin-table` takes `noun` as `one|many` and picks with `trans_choice`, so one row reads "of 1 staff pick". *Cost:* none.
- **P5-R24 The comparison page needed no change.** It already uses the admin layout; the Operations destination and its Models tab stay current there. *Cost:* none.
- **P5-R25 The accessibility audit of the new pages is the extended `AdminShellTest` list.** `/admin/media`, `/admin/users`, `/admin/reports` and `/admin/settings` joined its audit list rather than a second audit loop in `AdminLayoutTest`. *Cost:* none.
- **P5-R26 One primary per surface.** A page has one primary button; a dialog or flyout over it is its own surface and has its own (Staff picks: New staff pick on the page, Save in the editor; admin settings: Save in the name dialog). *Cost:* none.
- **P5-R27 Admin table pages extend `App\Livewire\AdminTablePage`.** As in P4-R12, PHPStan reads `app/` only, so a trait used only from single-file components is reported as unused and never analysed. The abstract base class uses `AdminTable`, so the trait is checked at level 7; the pages and the test probe extend it. *Cost:* none.
- **P5-R28 `DailySeries::count` reads only known timestamps.** The column was the one unbound part of its SQL; it is now one of six named columns (`created_at`, `updated_at`, `reviewed_at`, `verified_at`, `started_at`, `handled_at`), each with a fixed expression, instead of any lower-case name. *Cost:* a new chart on another column adds one line.
- **P5-R29 A chart's hidden table sits in a hidden box, and long names are shortened on the axis.** A `<table class="sr-only">` is never narrower than its widest cell, so a 100-character staff pick name widened the page at every width (`AdminLayoutTest` found it). The table now sits in an `sr-only` box, its first column is named by the card's `axis` (Day unless given, Staff pick on Staff picks), and axis labels over 18 characters end in an ellipsis; the tooltip and the table keep the whole name. *Cost:* none.
- **P5-R30 Hide leads with `exclamation-triangle`.** D2-26 allows only `trash` or `exclamation-triangle` on a danger button; Reports' Hide had `eye-slash`. A static test now reads every danger button on the admin pages. *Cost:* none.
- **P5-R31 The phone drawer traps focus for real.** Phase 2's drawer test tabbed 14 times and checked focus was still inside; it passed only because the old sidebar had more than 14 tab stops. With five destinations focus walked out to the page behind. While the drawer is open below 1024px, Tab and Shift+Tab now wrap between its first and last control, and the skip link, top bar and main area are `inert`; closing it, growing the window or navigating clears both. *Cost:* none.
- **P5-R32 The pager is a little tighter below 640px; long pipeline names wrap in their button.** Ten rows a page gives Media a pager, which was 17px too wide at 320 inside the admin gutter, and "Run Embeddings and summaries" was 12px too wide (`NoHorizontalScrollTest`, which also checks 320). The shared pager's gap and button padding shrink under `sm` (reader pages get the same, slightly tighter pager on phones); the Models run buttons may wrap. *Cost:* none.
- **P5-R33 The Overview's sync row says "Last sync partial" after a partial run.** It said "Healthy" beside a "Last sync: Partial" figure. A partial run is still not a failure (P5-R10), so the row stays `info`. *Cost:* none.
- **P5-R34 The admin table toolbar has no card.** By the owner's request, `x-admin-toolbar` has no fill, border, radius or padding; its search and filters sit straight on the page and line up with the table's left edge. A component test holds it. *Cost:* none.
- **P5-R35 A phone card's muted lines use the subtle ink.** CI's `SocialPagesTest` audit found Reports' "Oldest 3 seconds ago" in `text-ink-muted` (#808080) on a phone card's fill (#232323): 3.97:1, under AA's 4.5:1 for 14px text. Below 768px, an admin table card's column labels and any `text-ink-muted` line inside it now use `ink-subtle`, as a stat card's subtext does; the desktop table is unchanged. The same test's Hide step now confirms in the dialog Hide opens (A4), a step it never reached before. *Cost:* none.
- **P5-R36 The sidebar's account block is centred.** The avatar, the name and the Settings and Sign out row sit on the sidebar's centre line (owner). *Cost:* none.
- **P5-R37 The Overview has four figures.** Stories, Awaiting review, Readers and Last sync, four a row from 1280px and two a row below it (owner: four, not five). "Sources enabled" is the one left out: it is the least actionable of the five, and the Sync page keeps it as its first figure. This narrows A5's list of five. *Cost:* none.
- **P5-R38 The toolbar is two rows.** *Row order replaced by P5-R41.* The first row holds the search and the status tabs; the second holds the dropdowns (and Media's "Show removed and merged" checkbox) from the left edge, never pushed right (owner). The search is 12 to 18rem wide and gives way first, so Sync's five tabs still fit beside it at 1024px. Pages pass the second row as the toolbar's `filters` slot; `AdminTablePatternTest` holds every table page to it and `AdminLayoutTest` measures it at 1024, 1280 and 1400. *Cost:* none.
- **P5-R39 Figures and chart: side by side from 1536px at one height, one column below.** From 1536px the cards' column and the chart are the same height (the cards' rows share it). Below that, on small and default laptop screens, the cards come first and the chart runs the full width under them (owner: one column if necessary). The cards make one row from 1280px; at 1024 to 1279px they stay two a row, because a quarter of the width breaks a figure like "Succeeded" mid-word. Every card is the height of the tallest (`auto-rows-fr`, or flex in the one row). *Cost:* none.
- **P5-R40 A figure is sized to its card and never split.** The number in a stat card is 18% of the card's width (a container query unit), from 1.75rem up to 3rem, where it was a fixed 1.875rem; the card's measured minimum is about 184px wide, so every figure is now 33px or more (48px on a phone, 33 to 39px at 1280 to 1536px). It no longer breaks anywhere in a word (`wrap-anywhere` is gone): "Succeeded" fits whole in the narrowest card (5.45em of text in 5.56em, measured in Inter, the widest of the stack's fallbacks), and a value of several words may still wrap at a space. Phones get one card a row, since two a row at 375px is what split "Succeeded" (owner). `AdminLayoutTest` measures every figure on Overview, Sync, Users and Models at 375, 1024, 1280, 1400 and 1536px: larger than 30px, on one line, nothing overflowing. *Cost:* the Overview and table heads grow taller on a phone (four cards stacked instead of two rows).
- **P5-R41 The toolbar's first row is the search and the dropdowns; the status tabs are the second.** The dropdowns (and Media's "Show removed and merged" checkbox) follow the search from the left on the first row and wrap under it when the row is full; the status tabs sit on their own row below, from the left edge (owner: dropdown first row, tabs second). A page with no search and no dropdown has only the tabs row. `AdminTablePatternTest` holds every table page to the order and `AdminLayoutTest` measures it on Reports, Sync and Users at 1024, 1280 and 1400px. *Cost:* none.
- **P5-R8 (unchanged) "Active readers" is omitted.** No last-seen column exists and none is added; the fourth Overview chart is sign-ups. **Needs decision** if the owner wants active readers tracked.

## Task log

| Task | Commits | Notes |
|---|---|---|
| 5.1 Components and DailySeries | 44012aa | `x-admin.stat-card`, `chart-card`, `figures`, `tabs`, `x-confirm-dialog`, `x-cta` outline, toolbar and table upgrades; Chart.js in a lazy `admin-charts` chunk with token colours and an `sr-only` table. |
| 5.2 AdminTable trait | 9147fd1 | Ten rows, whitelisted sort, `q`, filters in the query string, back to page 1 on a search, sort or filter change (P5-R15), `%` and `_` escaped. |
| 5.3 Duplicates, Classification | 466399d | |
| 5.4 Media, Reading files, Staff picks | e635a85 | P5-R18, P5-R20; Remove and Delete ask in a dialog. |
| 5.5 Sync, Models | d055378 | P5-R7. |
| 5.6 Users, Reports | a7b08dc | P5-R19, P5-R21, P5-R22; `AdminTablePatternTest` holds every admin page to the pattern. |
| 5.7 Overview | 8bdf458 | P5-R16, P5-R17; one failing source logs and drops out without blanking the page. |
| 5.8 Sidebar, tabs, admin settings | f09e086 | P5-R11, P5-R13, P5-R14; the `User` model refuses an admin's own email change from any path. |
| 5.9 Layout at 375 to 1280 | 3d7f2ec | `AdminLayoutTest` (44 path and width cases, the chart and card layout, truncation); P5-R29. |
| Static analysis | 03bbf75 | P5-R27, P5-R28; `composer test`'s PHPStan step had failed on the trait and the work-queue types. |
| Review fixes | 9329b45, 5b9fa1f, fe172e2, 5cc09ae | P5-R30, P5-R31, P5-R33, P5-R32. |
| Owner request: toolbar | 61b3fff | P5-R34; Overview, Users, Reports and Sync screenshots retaken; `AdminLayoutTest` 46 and `NoHorizontalScrollTest` 35 pass. |
| CI: phone card contrast | 59438f5 | P5-R35; `SocialPagesTest` 4 and `AdminShellTest` 5 pass. |
| Owner changes: figures, toolbar, Overview, sidebar | c9d52eb | P5-R36 to P5-R39; Admin and Components feature tests 582, `AdminLayoutTest` 49, `NoHorizontalScrollTest` 35, `AdminShellTest` and `PhoneNavigationTest` 13, `SocialPagesTest` and `StaffPickEditorTest` 6 pass. Screenshots retaken, with 1536px added. |
| Owner changes: larger figures, toolbar rows swapped | f058303 | P5-R40, P5-R41; Admin and Components feature tests 582, `AdminLayoutTest` 69 pass. Overview, Users, Reports and Sync screenshots retaken at 375, 1280 and 1536px. |

## Screenshots

`docs/screenshots/mp2-phase-5/`: Overview, Users, Reports, Sync and Settings at 375 and 1280 (full page), Overview, Users, Reports and Sync at 1536, and the open phone drawer, from the dev database with factory-only data (no real account). The sidebar's border stops at the window's height in a full-page shot because the sidebar is sticky; on screen it runs the full height.

## Phase exit (2026-12-04)

- `composer test` (Pint, PHPStan level 7, Unit and Feature): passed, 3811 tests in 1011 s.
- Browser files, one at a time on `bookflix_test_browser`, all passing: `AdminLayoutTest` 46, `AdminShellTest` 5, `StaffPickEditorTest` 2, `CspTest`, `Components/CtaTest`, `NoHorizontalScrollTest` 35, `PhoneNavigationTest` 8.
- Whole-branch self-review against A4, A5, A6 and the plan: findings fixed in 03bbf75 (static analysis), 9329b45 (Hide icon, `isVerified` doc), 5b9fa1f (drawer trap), fe172e2 (sync row), 5cc09ae (320px).
- Needs decision: active readers on the Overview (P5-R8). Admin passkeys: closed (P5-R11).
