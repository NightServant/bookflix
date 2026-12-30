# Masterplan 2, Phase 9 ledger: official platforms and creator licensing

Plan: `mp2-phase-9-platforms-licensing.md`. Branch `mp2-phase-9-platforms-licensing`, from `main` at `3776f2c` (Phase 8, PR #52), so nothing is stacked. Append-only. Built without subagents (owner rule), so the plan's subagent instructions do not apply.

## Session setup (cloud container, 2026-12-29)

- **PHP.** The container shipped PHP 8.3.6 and the lock needs 8.4 (Symfony 8), so PHP 8.4.28 came from the ondrej/php PPA with the extensions CI uses (no `redis`: the tests run on array and sync drivers).
- **Postgres.** 17 with `postgresql-17-pgvector` from PGDG, CI's version. Besides the databases CI uses, the suite has numbered copies so that parts of it can run at the same time, each worker on its own pair (never two runs on one database).
- **Browser tests.** Playwright 1.64.1 asks for Chromium build 1248 and the container has 1243 preinstalled; a symlink directory outside the repository points one at the other. Nothing was downloaded.
- **`.env`.** A verbatim copy of `.env.example`, gitignored, with `APP_KEY` left empty. Commands get a throwaway `APP_KEY` from the process environment.
- **Baseline suite on `main`:** 4,450 passed, 0 failed (Unit and Feature). `tests/Browser/AdminShellTest.php`: 5 passed.

## Baseline re-check (2026-12-29, on `3776f2c`)

| Step | Found |
|---|---|
| 1 `external_link` readers | `AccessType`, `ContentAccessGate` (31, 57: never streamed), `SourceChooser` (82, 94) and the admin Reading files page (431). `where-to-read.blade.php` renders what `SourceChooser::linksFrom()` returns. Still the only readers. |
| 2 Gate, upload, chooser | `ContentAccessGate::allows(?User, ContentSource)` already takes a guest (Phase 7), who gets verified public-domain files only through `allowsGuest()`. `UploadContentSource::detect()` is still private. `SourceChooser` has `for`, `fromLoaded`, `readable`, `links`, `linksFrom`. |
| 3 Routes | `publish`, `admin.applications` and `admin.licenses` are free. `settings.edit`, `legal.privacy` and `legal.terms` exist. |
| 4 Crisis region | `App\Ai\Safety\CrisisResources::regionFor(?Request $request = null): string` at line 17, from the browser language only, `default` when it has no entry. |
| 5 Settings page | `resources/views/pages/settings/⚡index.blade.php` embeds one Livewire component per section (`⚡profile`, `⚡preferences`, `⚡privacy`, `⚡security`) inside `x-settings.section`. |
| 6 Work queue | `WorkQueueItem(string $area, string $severity, string $label, int $count, ?CarbonInterface $oldestAt, string $status, string $ctaLabel, string $ctaUrl)`. Pages use `App\Livewire\AdminTablePage` (which uses the `AdminTable` trait); `x-admin.tabs` is driven by `config('bookflix.admin_navigation')`. |
| 7 Missing schema | No `notifications` table; no `country` or `email_new_episodes` on `profiles`. |
| 8 Continue Reading tile | `resources/views/pages/home/⚡index.blade.php:306-310`. |

## Rulings

P9-R1 to P9-R11 are in the plan, with their costs. Rulings made while building follow, numbered on.

- **P9-R12: migrations are named with the date they were written** (`2026_12_29_...`), not the plan's `2026_11_27_...`. Migrations dated up to 2026-12-06 have already run on `main`; a new one that sorts before them runs out of order on a fresh database. Cost if wrong: none, the names carry no meaning.
- **P9-R13: a merge of duplicate stories moves `platform_links` and `user_follows` with the story.** The plan does not mention merges; without this a reader's follow and progress would stay on a deleted row. One row per platform (and reader) survives, and a follow keeps the further of the two episodes. Cost if wrong: low.
- **P9-R14: an old "Where to read" row is hidden only when the page shows a `platform_links` row for that platform.** The plan hides it as soon as the platform is confirmed; a row verified after the copy ran has no copy yet, and the story would lose its only link. Cost if wrong: none seen.
- **P9-R15: a reader who follows a story and also has a file for it keeps the follow controls on the story page**, in a small "Following" card, while the "Where to read" card stays hidden as before. Otherwise adding a file would hide their place in the series and the return prompt. Cost if wrong: low.
- **P9-R16** `bookflix:check-new-episodes` starts by copying newly verified "Where to read" links into `platform_links` (`CopyExternalLinks`). No page creates platform links, so without this a link verified after the migration could never be followed.
- **P9-R17** The episode number is a release count, not the platform's own: MangaUpdates counts releases anywhere and can be ahead of the official platform. The plan's source is kept (scraping a platform is ruled out); the owner should know a notice can come early. Needs decision, with the official feeds.
- **P9-R18** The email switch (9.5) and the country (9.6) are in Settings › Privacy (`pages::settings.privacy`), not in `pages::settings.index` as the plan names: since Phase 4 the index only embeds its sections, and Privacy is the one whose settings save the moment they change.
- **P9-R19** A reader whose saved country has no helplines of its own gets the international directory, where the plan falls back to the browser's languages. They have said where they are, so a US number shown because their browser is in American English would be wrong at the worst moment.
- **P9-R20** (9.8) A licence can be edited by an admin; saving stamps them as its approver again. There is no delete: an ended licence stays on record.
- **P9-R21** (9.9) No retention period was decided for applications, so nothing deletes them by itself and the policy says so: a period is the owner's to choose (Needs decision below). Emails to and from applicants are the admin's own; the app sends none.

## Platform research (P9 Task 9.1, step 3e)

Nothing here was read from a platform's page: the owner supplies each fact, and a platform stays hidden until its row is filled and the owner says so. Setting `confirmed` to true is a separate commit after that.

| key | official site (owner supplies) | URL structure of a series page | stable episode URL? (template or none) | terms checked by (initials) / date | official feed or API | decision (confirmed) |
|---|---|---|---|---|---|---|
| `webtoon` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `tapas` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `tappytoon` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `lezhin` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `manta` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `manga-plus` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `shonen-jump` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `k-manga` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `comikey` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `globalcomix` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `marvel-unlimited` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `dc-universe-infinite` | pending owner | pending owner | pending owner | pending owner | pending owner | false |
| `kindle-comixology` | pending owner | pending owner | pending owner | pending owner | pending owner | false |

## Tasks

| Task | Commit | Result |
|---|---|---|
| 9.1 Schema and registry | `75a8a37` | DONE: tables `platform_links` and `user_follows`, Laravel's `notifications`, columns `profiles.country` and `profiles.email_new_episodes` (default false). Models `PlatformLink` (`episodeUrl()`) and `UserFollow` (`link()`, `nextEpisode()`) with factories. `config('bookflix.platforms')` lists the 13 platforms, every one `confirmed => false`, hosts under a `TODO(owner)`. `PlatformRegistry` adds `keyFor(url)` to the plan's methods. Research table above, every row pending. |
| 9.2 Where to read, follow, continue | `ebb6915` | DONE: `CopyExternalLinks::run()` copies verified links on a known platform into `platform_links` (called by the migration; idempotent; never touches `content_sources`). The "Where to read" card lists confirmed platforms first, by name as text. `<livewire:platform-follow>` follows (library, as Reading), unfollows, turns the notice off, and links to the next episode in a new tab, or to the series page with the note. Every action asks the registry, checks the reader, the write limit and whether they may see the story. |
| 9.3 Return prompt and progress | `d774c67` | DONE: `FollowProgress` (`opened`, `answer`, `setEpisode`). The "Continue on" click records the episode and draws nothing (`skipRender`); "Did you finish Episode 43?" shows on a later load of the story page or the Library, or in the same tab when it is looked at again, and either answer ends it. The episode can also be typed in. A follow that is another reader's is a 404. `tests/Browser/PlatformFollowTest.php`: 2 passed; StoryPageTest 14, LibraryPageTest 12. |
| 9.4 One library, three labels | `938c56d` | DONE: `ReadingPlace::labels()` says "Your file", "Reads in Bookflix" or "On Tapas" for each story of a list, in at most 3 queries. The Library shows it under each tile and in each row, Continue Reading on Home after the chapter or page. Continue Reading counts a followed series as read when the reader last said how far they got. LibraryPageTest 12 and HomeTest 14 in the browser. |
| 9.5 New-episode notices | `e4efc25` | DONE: `NewEpisodes::check()` reads the newest episode from MangaUpdates (`latest_chapter`), then AniList (`chapters`), and `bookflix:check-new-episodes` runs it every six hours. Followers with notices on get an in-app notice, and an email only if they turned that on. The Library lists unread notices with a "Continue on" link. The privacy policy has a "Followed series" section. `tests/Browser/PlatformFollowTest.php`: 3 passed; LibraryPageTest 12. |
| 9.6 Reader country | `d432676` | DONE: Settings › Privacy has "Your Country" (249 assigned codes, saved the moment it changes, "Not set" clears it). Ask's helplines follow the saved country before the browser's languages. The country and the email switch are in the data export and the privacy policy. SettingsPageTest 18 and SettingsTogglesTest 6 in the browser. |
| 9.7 Licence records and the gate | `8910133` | DONE: `content_licenses` and `content_license_media`; `App\Licensing\LicenseGate`, asked by `ContentAccessGate` for every licensed file. A licence counts from its first day to the end of its last, once approved, and where it covers the reader's saved country. A stream address signed before the end stops with it. |
| 9.8 Admin licences | `4407979` | DONE: Admin › Catalog has a "Licences" tab: record or correct a licence, choose its stories, keep the signed PDF on the private disk (a signed address, made for one admin, opens it), and upload the file of a covered story. `bookflix:expire-licenses` runs daily at 01:10: it closes the files of an ended licence and tells the admins once, by email and in the database, when one ends within 21 days. Both show on the Overview's work queue. AdminShellTest 5 in the browser. |
| 9.9 Publish on Bookflix | `1a2c4f9` | DONE: `/publish` is a public form on the landing layout (name, email, work, links, rights held, a confirmation), linked from the footer. It stores what was typed, then redirects to a thank-you page shown once. Five an hour per address, 256 KB at most. Admin › Catalog has an "Applications" tab: what waits, one application in full as plain text, its status and an admin note, with who and when. Pending ones show on the work queue. `PublishPageTest` 5, AdminShellTest 6, LandingTest 44 in the browser. |

### Task notes

- **9.1** `matches()` also refuses an address with a user part (`https://webtoons.com@evil.example/`). The host lists are what is generally known, not read from any page; two are wider than the platform itself (`viz.com` for Shonen Jump, `marvel.com` for Marvel Unlimited), which matters only once the owner confirms them. The privacy inventory gained a "Followed series" group, because `DataInventoryTest` names any table that points at an account.
- **9.2** The episode address is checked against the platform's hosts too, so a template that leads elsewhere falls back to the series page. `where-to-read` shows an old `external_link` row on a confirmed platform while the story has no `platform_links` row for it (P9-R14). Following a story refreshes the library controls on the same page (`library-changed`). "Export my data" gained `follows.json`, and the settings and privacy texts name it. `SourceChooser::links()` had no caller left and was removed.
- **9.3** The tab asks the server again only when its own link was used (`left`), so ordinary tab switching costs no request. The Library shows at most five questions, the latest first, each with the story and platform; stories behind the mature gate and platforms no longer confirmed are left out. Finishing an episode moves a wanted, paused or abandoned story to Reading, as `LogProgress` does, and touches the entry otherwise; a story taken out of the library stays out. Typing an episode at or past the opened one answers the question too.
- **9.4** `SourceChooser::readableAmong()` reads the files of a whole list, and whether each story has a mature genre, in one query; `Media::rememberMatureGenre()` hands the gate that answer, so the gate still decides every file and asks nothing per story. `LibraryPageTest`'s query budgets rose by the one query per render this costs (16 to 18 on the grid, 20 to 22 on the list, 16 to 17 on the shelves). The plan's "touch the entry so Continue Reading orders it first" did nothing for a reader with other progress (nulls sorted last), so the order now takes the later of the reading progress and, for a followed series with a known episode, the entry's own time.
- **9.5** P9-R6 confirmed: MangaUpdates' published API description lists `latest_chapter` as an integer on a series, and `AniListProvider` already asks for `chapters`; both reach `ProviderRecord::payload` unchanged. Only a provider an admin enabled is asked, only for a series someone follows with notices on, once per story and run, and inside the provider's own requests per minute (`ProviderBudget`, taken out of `RefreshOutsideReviews` so both use one rule). A failing provider leaves the series first in line; five failures in a row, or a rate limit, end the run. A lower number from a second source is never mixed in when the first one fails, which would announce an episode twice. Deactivated accounts and readers the story is hidden from get nothing. Notices are deleted after 90 days (`bookflix.privacy.notice_days`) and with the account (no foreign key, so `PurgeDeactivatedAccounts` does it). The paragraph about creator applications goes into the policy with 9.9, when there is something to describe. `legal.updated_at` is now 30 December 2026.
- **9.6** The names come from PHP's `intl`, which the app already needs for its number formats, so nothing new is installed. Bookflix never guesses the country from an IP address (D2-21), and the setting says so.
- **9.7** Guests can read a file licensed worldwide (D2-25: "Phase 9 adds worldwide-licensed works"); one with no licence record stays closed to them, and the two sentences about reading without an account now say so. Merging a duplicate moves its licences too: without that, the merged story would have had none on record and counted as open. `Media::licenses` is loaded once for a list, so `ReadingPlace` stays at three queries plus one when any file is licensed. The agreement and the revenue terms are hidden from the model's array form. `BOOKFLIX_LICENSE_DISK=s3` keeps agreements in the private bucket on a host whose own disk does not last (the plan's local disk is the default).
- **9.8** The plan has no way to correct a licence, so the same form edits one (P9-R20). A story taken off its only licence would have had none on record and counted as open (P9-R7), so its licensed files are closed on save; the expiry job uses the same step, `WithdrawUncoveredFiles`. A later end date clears both stamps, and the message says closed files must be verified again under Reading files. The agreement is checked by its first bytes as well as its type. `UploadContentSource::keep()` holds the checks both uploads share, so a licensed file has the same format, size and copy-protection rules as a reader's own but no storage quota. Old notices of every kind are now pruned after 90 days, not only the new-episode ones. The plan's agreement test signed an address with no admin in it; ours names the admin, as the file preview does.
- **9.9** The POST has no route name: Laravel cannot cache two routes with one name, and `route:cache` was run to check. The form is plain HTML with native labels, so it works without scripts; the page is sent `no-store`, which is what makes the back button show an empty form. The phone's "Get started" bar is left off this page so it does not lie over the form's own red button. The links an applicant types are never clickable for an admin. The privacy policy says what is kept and that it stays until the applicant asks for it to be deleted (P9-R21). The Catalog group now has five tabs, so on a phone the current one is scrolled into view.

## Phase exit (2026-12-30, cloud container)

| Step | Result |
|---|---|
| Update from `main` | `origin/main` is still `3776f2c` (PR #52), the commit this branch started from. Nothing to merge. |
| Full gate (`composer test`) on `1a2c4f9`, after a VACUUM of the test databases | Pint passed (1,021 files); PHPStan passed with no errors; Unit and Feature: 4,606 passed, 0 failed, in 817 s. The baseline on `main` was 4,450 passed. |
| `npm run build` | Passes. |
| Browser, one file at a time on their own database | `PlatformFollowTest` 3, `PublishPageTest` 5, `StoryPageTest` 14, `LibraryPageTest` 12, `HomeTest` 14, `AdminShellTest` 6, `LandingTest` 44, `NoHorizontalScrollTest` 39: all passed. Run earlier, after the task that touched them: `LandingMenuTest` 10, `AdminLayoutTest` 69, `SettingsPageTest` 18, `SettingsTogglesTest` 6. |
| Whole-branch review | `git diff main...HEAD` read against the five Review Focus items (118 files, 5,965 lines added), by hand under the no-subagent rule. No finding, so there is no fix wave commit; what the review could have found was fixed inside its own task (see 9.7 and 9.8). Details below. |
| Screenshots | Before (`main`) and after, at 375, 768 and 1280 px, in `docs/screenshots/mp2-phase-9/`, with made-up data. Webtoon and Tapas are confirmed in the pictures only, to show what a confirmed platform looks like. |

### Exit notes

- **Review Focus.**
  1. **The return prompt.** The "Continue on" click records the episode and draws nothing (`skipRender`), so the question cannot appear in the click that opened the platform. Either answer clears `opened_episode`, so it is asked once. Every action looks the follow up through the signed-in reader's own follows, and another reader's id is a 404.
  2. **An unconfirmed platform.** Every page that shows a platform gets its rows from `PlatformRegistry` (`visible`, `confirmed`, `matches`), which also checks the address against the platform's hosts. With all 13 unconfirmed, the story page does not even query the table.
  3. **A licensed file after its licence.** The stream, the comic pages, the reader, Continue Reading, the Library labels and saved progress all ask `ContentAccessGate`, which asks `App\Licensing\LicenseGate` for every licensed file, on every request. An address signed while the licence ran stops working with it. The only path without the gate is the admins' own preview.
  4. **The expiry job.** `WithdrawUncoveredFiles` closes a file only when no approved, running licence still covers its story. The warning is stamped on the licence, so it goes out once; a later end date clears the stamp.
  5. **Notices.** They go to a story's followers with notices on, who have not read that episode, whose account is active and who may see the story. Email also needs the switch in Settings (off by default) and a verified address. One notice per story and episode; read or not, they are deleted after 90 days.
- **Two classes called LicenseGate.** `App\Harvest\LicenseGate` (Phase 8) decides whether a harvested file may enter the catalogue. `App\Licensing\LicenseGate` (this phase) decides whether a reader may open a licensed file today, from their country. Neither uses the other, and this branch changes nothing under `app/Harvest`.
- **Tests that can fail by chance.** Neither comes from this branch, and both passed in the full gate. `AdminUsersTest`, "the search, the role and the status narrow the accounts together", fails when a random email happens to contain "ada" (seen once; 3 re-runs passed). `ShelfBuilderTest`, "mature stories never reach a reader", compares ids as text at line 154 and can match by coincidence.
- **Rulings.** P9-R1 to P9-R11 are in the plan with their costs; P9-R12 to P9-R21 are above.
- **Needs decision**, each with a recommendation:
  1. **Confirming each of the 13 platforms.** All stay `confirmed => false`, so readers see none of them. Recommendation: fill the research table for Webtoon, Tapas and Manga Plus first (their terms allow linking or do not, and whether an episode address is stable), and confirm one at a time, each as its own commit.
  2. **Official feeds.** No platform has one on record (`feed_url_template` is null everywhere), so new episodes come from MangaUpdates and AniList. Their count is of releases anywhere, so a notice can come before the official platform has the episode (P9-R17). Recommendation: launch with it, say so in the notice if readers are confused, and add an official feed when a platform documents one.
  3. **How long applications are kept (P9-R21).** Nothing deletes them today, and the privacy policy says so. Recommendation: delete declined ones after 12 months, and give admins a delete button for a request to erase one sooner.
  4. **Where signed agreements live.** They go on the private `licenses` disk, which is the server's own disk by default. Recommendation: set `BOOKFLIX_LICENSE_DISK=s3` in production, because a host that replaces its disk on each deploy would lose them.
  5. **Files after a licence is extended (P9-R9).** The expiry job closes the files; extending the licence does not open them again. An admin verifies each one under Reading files. Recommendation: keep it, since a person then looks at the file again.
- **TODO(owner)**, left in the code:
  - `config/bookflix.php`, `platforms`: the host lists are unverified. `viz.com` and `marvel.com` are wider than the platform itself.
  - `resources/views/legal/sections/followed-series.blade.php`: legal review of the "Followed series" section. The new "Publishing applications" entry in the list of collected data needs the same.
  - `resources/views/publish/show.blade.php` and `thanks.blade.php`: the response time, what happens next, and the licence terms. No contract, revenue or legal wording was written.
