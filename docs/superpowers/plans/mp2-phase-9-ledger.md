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

### Task notes

- **9.1** `matches()` also refuses an address with a user part (`https://webtoons.com@evil.example/`). The host lists are what is generally known, not read from any page; two are wider than the platform itself (`viz.com` for Shonen Jump, `marvel.com` for Marvel Unlimited), which matters only once the owner confirms them. The privacy inventory gained a "Followed series" group, because `DataInventoryTest` names any table that points at an account.
- **9.2** The episode address is checked against the platform's hosts too, so a template that leads elsewhere falls back to the series page. `where-to-read` shows an old `external_link` row on a confirmed platform while the story has no `platform_links` row for it (P9-R14). Following a story refreshes the library controls on the same page (`library-changed`). "Export my data" gained `follows.json`, and the settings and privacy texts name it. `SourceChooser::links()` had no caller left and was removed.
- **9.3** The tab asks the server again only when its own link was used (`left`), so ordinary tab switching costs no request. The Library shows at most five questions, the latest first, each with the story and platform; stories behind the mature gate and platforms no longer confirmed are left out. Finishing an episode moves a wanted, paused or abandoned story to Reading, as `LogProgress` does, and touches the entry otherwise; a story taken out of the library stays out. Typing an episode at or past the opened one answers the question too.
- **9.4** `SourceChooser::readableAmong()` reads the files of a whole list, and whether each story has a mature genre, in one query; `Media::rememberMatureGenre()` hands the gate that answer, so the gate still decides every file and asks nothing per story. `LibraryPageTest`'s query budgets rose by the one query per render this costs (16 to 18 on the grid, 20 to 22 on the list, 16 to 17 on the shelves). The plan's "touch the entry so Continue Reading orders it first" did nothing for a reader with other progress (nulls sorted last), so the order now takes the later of the reading progress and, for a followed series with a known episode, the entry's own time.
