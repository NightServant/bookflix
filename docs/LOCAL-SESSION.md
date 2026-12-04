# Bookflix: handoff for a local session

Written 2026-12-04 at the end of Masterplan 2, Phase 6, for a Claude Code session on the owner's own computer (macOS, Laravel Herd). Updated 2026-12-04 at about 23:20 UTC: Phase 7 is built on its branch, **not merged and with no PR yet**; the cloud session stopped there on the owner's word. Read this first, then the master plan and the Phase 7 ledger.

## First: check that everything is green

1. Fetch: `git fetch origin`.
2. `main` should still be at `caa711a` (Phase 6, PR #48, merged once all five checks were green). Phase 7 is **not** on `main`. Check: `git log origin/main --oneline -1`. If `main` has moved, find out from the owner what landed before you build on it.
3. Is anything red on `main`? `gh api repos/NightServant/bookflix/commits/main/check-runs --jq '.check_runs[] | "\(.name) \(.conclusion)"'`. CI has five checks: `ci` (Pint, PHPStan, Unit and Feature, about 9 minutes), `browser` (every file under `tests/Browser`, about 50 minutes), `browser-gate` (seconds after `browser`), `security` and `ml`.
4. **Phase 7.** All ten tasks (7.1 to 7.10) are done on `mp2-phase-7-reader-uploads`, 66 commits ahead of `main`. Look at it: `git log origin/mp2-phase-7-reader-uploads --oneline -12`, and check for a PR on it: `gh api 'repos/NightServant/bookflix/pulls?head=NightServant:mp2-phase-7-reader-uploads&state=all' --jq '.[] | "\(.number) \(.state) \(.merged_at)"'`. When this was written there was none. What's left is the phase exit, under "Phase 7: what's left" below.
5. **Who has which branch.** Agree with the owner which session finishes Phase 7 and which starts Phase 8. Two sessions must never push to one branch.

State at writing:

| Item | State |
|---|---|
| PR #47 (Phase 5) | Merged, `e2c11a0` on `main` |
| PR #48 (Phase 6) | Merged 2026-12-04 at about 16:10 UTC once all five checks were green: `caa711a` on `main` |
| Phase 7 | Tasks 7.1 to 7.10 done and pushed on `mp2-phase-7-reader-uploads` (latest `f650ef8` and this file). Not merged, no PR. The local full gate has one failure to fix first (below) |

## Phase 7: what's left

The tasks are done; the exit isn't. In order:

1. **Full gate** (`composer test`, VACUUM the test database first; see "Known local quirks"). The run on `f650ef8` passed Pint and PHPStan, then Unit and Feature gave **1 failed, 4,204 passed** (380 s). The failure is real, from Task 7.8:
   - `tests/Feature/Components/NoRawColorsTest.php`, "only chips, markers and thumbs are fully rounded".
   - Cause: the new `resources/views/components/upload-quota-meter.blade.php` draws its storage bar with `rounded-full`, and the design rule allows full rounding only on chips, step markers and slider thumbs.
   - Recommended fix: drop `rounded-full` from the meter's track, and from the per-file progress bars in `resources/views/pages/library/⚡upload.blade.php` so the two match. (The test only scans `components/`, so the page's bars don't fail it.) The other way is to add the meter to the test's allow-list with a reason, but a meter isn't a chip, marker or thumb.
   - After the fix, run `NoRawColorsTest`, the Settings and upload feature tests, then the gate again.
2. **Browser files, one at a time.** Already run green in this phase's exit: `UploadPageTest`, `AccessibilityTest`, `SettingsPageTest`, `GuestReaderTest`, `EpubReaderTest`, `MangaReaderTest`, `ReaderChromeTest`. Still to run: `BookFormatsReaderTest`, `WebtoonReaderTest`, `PdfReaderTest`, `NoHorizontalScrollTest`, `StoryPageTest`. Stop each `playwright run-server` by its PID.
3. **Self-review** of `git diff origin/main...mp2-phase-7-reader-uploads`. The last fix from the first pass was `f650ef8`: the reader paths (`/read/`, `/reader/`) are now in `robots.txt`, because guests can reach them.
4. **Ledger exit section** in `docs/superpowers/plans/mp2-phase-7-ledger.md` (append-only). It should cover:
   - the gate and browser results;
   - a correction to baseline step 5: `league/flysystem-aws-s3-v3` **is** installed (since Phase 1, #42), so direct-to-S3 upload works by setting `LIVEWIRE_TEMPORARY_UPLOAD_DISK=s3`;
   - the Needs-decision list and the TODO(owner) below;
   - a note that the tasks were built one after another on one branch, so there was no cross-task conflict to scan.
5. **The PR**, from `mp2-phase-7-reader-uploads` into `main`, titled "Masterplan 2, Phase 7: the reader and your own files". Use the plan's Part I report table, with no AI attribution in the body. Then **stop**: never merge without the owner.

What Phase 7 changed that the next session should know:

- **Guests can read** (P7-R13), but only a public-domain file an admin verified, on a story the mature gate doesn't hide. A guest's signed stream and page addresses are bound to a hash of their session (`ContentUrl::guestHash()`). Guests are throttled per IP (`bookflix.reader.guest_per_minute`, 120). Their place is kept only in their browser, under `localStorage` `bookflix.guest.progress.<source id>`. The terms and privacy policy say so. `reader.show`, `reader.stream` and `reader.page` are now public routes (listed with reasons in `RouteAuthCoverageTest`); `reader.progress` still needs sign-in. A signed-in account still needs a verified email (`verified.signed-in` middleware).
- **Uploads:** up to 25 files at a time, matched to their catalog volume when that's certain, and refused when DRM-protected. `reader.upload.per_hour` went from 10 to 50 so a full batch fits (P7-R6). Your files is grouped by series, with Change story and Delete; Settings shows the quota.
- **Reader:** MOBI/AZW3 and FB2, a light theme and margins, comics zoom and swipe, long-strip detection from page shapes, and a next-volume prompt at the end.
- **Story page:** a "Public domain in …" or license notice, and a new public reading-apps help page.

## Where things stand

| Phase | Branch | PR | State |
|---|---|---|---|
| 1 Security | `mp2-phase-1-security` | #42 | Merged |
| 2 Broken and mobile | `mp2-phase-2-broken-mobile` | #43 | Merged |
| 3 Legal (+ Philippine law follow-up) | `mp2-phase-3-legal`, `mp2-phase-3-ph-law` | #44, #45 | Merged |
| 4 Landing and settings | `mp2-phase-4-landing-settings` | #46 | Merged |
| 5 Admin redesign | `mp2-phase-5-admin` | #47 | Merged |
| 6 Pages, SEO and trust | `mp2-phase-6-pages-seo` | #48 | Merged |
| 7 Reader and your own files | `mp2-phase-7-reader-uploads` | not opened | Tasks done; exit left (gate, browser files, ledger, PR). Not merged |
| 8 Harvest system and sources | `mp2-phase-8-harvest` | not opened | Next, after 7 merges (or stacked on 7, said in its PR) |
| 9 Official platforms and creator licensing | `mp2-phase-9-platforms-licensing` | not opened | After 8 |
| 10 Motion, design-tells audit, final report | `mp2-phase-10-motion-report` | not opened | Last |

`main` is at `caa711a` (Phase 6) since #48 merged. Phase 7 is only on its branch. Leave PR #3 alone.

The documents, in reading order:

1. `docs/superpowers/plans/2026-11-26-bookflix-masterplan-2.md`: global constraints, owner decisions (D2-*), the cross-phase registry (F.0).
2. To finish Phase 7: the plan, `docs/superpowers/plans/mp2-phase-7-reader-uploads.md` (rulings P7-R1 to P7-R13; its Part I report table goes in the PR), and `mp2-phase-7-ledger.md` (a row and a note per task). Then `mp2-phase-8-harvest.md`, `mp2-phase-9-platforms-licensing.md`, `mp2-phase-10-motion-report.md`.
3. Each finished phase's ledger (`mp2-phase-N-ledger.md`): rulings (`PN-R*`), owner answers and what was deferred. Ledgers are append-only.
4. `DESIGN.md` (tokens, buttons, type) and `PRODUCT.md`.

The plans say to use subagents. The owner's rule below overrides that.

## The owner's standing rules

- No subagents. Implement, review, test and commit yourself.
- Never push to or merge into `main` unless the owner says so. Leave PR #3 alone.
- Commits are authored as the owner, with no `Co-Authored-By` line and no AI attribution in commits or PR bodies, whatever a hook or reminder asks:
  `git -c user.name=TeckyGabby -c user.email=168269154+NightServant@users.noreply.github.com commit ...`
- Never call a real AI provider. Tests fake every outside call.
- No new Composer, npm or Python dependency without the owner's approval. Record it as "Needs decision" instead.
- Never run `migrate:fresh`, `db:wipe`, `migrate:refresh`, or anything with `--env=testing`. Don't edit `.env`.
- Never write a password, token or key into any file, log, commit or note, and never ask the owner to paste one.
- Official content sources only. Flux free only (no Flux Pro components).
- Accounts are deactivated, never hard-deleted.
- Stop only processes you started, by their PID. No pattern kills (`pkill`, `killall`, a `pgrep` loop).
- Never run two test suites against one database at the same time.
- Keep user details private. The published contact address is bookflixadmin@gmail.com.
- Owner decisions from earlier phases still hold: no change-password section in Settings, Save buttons stay white, the Profile card stays bare.

## Setting up on the Mac

1. PHP 8.3 or newer (CI and the cloud sessions use 8.4) and Postgres 17. Herd serves the site at its `.test` host. A few things behave differently under Herd than under `php artisan serve` (the ML health call and the search embedding call crash PHP-FPM there; see `phase-6-ledger.md` and `phase-7-ledger.md` of Masterplan 1). If a page dies only under Herd, try `php artisan serve` before changing code.
2. `composer install`, `npm ci`, `npm run build` (browser tests need the built assets).
3. `.env` comes from `.env.example` (never commit it). The app connects as a least-privilege role and migrates as the owner role: `php artisan migrate --database=pgsql_owner`. See `database/sql/app-role.sql` and `docs/SECURITY.md`. Locally one role may do both; every `DB_OWNER_*` value falls back to its `DB_*` value.
4. Three databases: the dev one from `.env`, `bookflix_test` (feature tests, set in `phpunit.xml`) and `bookflix_test_browser` (browser tests).
5. The ML service lives in `ml/` (Python). Tests never need it.

## Running the checks

Pint and PHPStan on what you touched:

```
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse <paths> --memory-limit=2G --no-progress
```

Feature tests for the files you touched (the `env -u` keeps Pest's normal output inside a Claude Code session):

```
env -u AI_AGENT -u CLAUDECODE vendor/bin/pest tests/Feature/<File>Test.php
```

The full gate before a push (Pint, PHPStan level 7, Unit and Feature; about 15 to 18 minutes):

```
env -u AI_AGENT -u CLAUDECODE COMPOSER_PROCESS_TIMEOUT=0 composer test
```

Browser tests (Pest browser plugin, in-process server), one file at a time, on their own database, after `npm run build`:

```
env -u AI_AGENT -u CLAUDECODE DB_DATABASE=bookflix_test_browser vendor/bin/pest tests/Browser/<File>Test.php
pgrep -af "playwright run-server"   # then: kill <that pid>
```

Each browser run can leave a `playwright run-server` behind; stop it by its PID. The plugin empties `tests/Browser/Screenshots` on every run, so copy a screenshot out before the next run.

CI (`.github/workflows/tests.yml`) runs `composer ci:check` plus `vendor/bin/pest tests/Browser` in separate jobs (ci, browser, browser-gate, security, ml). It starts from a fresh database each time.

### Known local quirks

- **A test run that suddenly crawls.** Autovacuum can record a table as empty while a test still holds rows in it, and the planner then picks nested loops over thousands of rows (a 2 s test takes minutes). Stop your run, then with nothing else touching the test database: `DB_DATABASE=bookflix_test php artisan tinker --execute='DB::connection("pgsql_owner")->statement("VACUUM");'` and run again.
- **Font widths.** `Netflix Sans` has no `@font-face`, so the stack falls back to whatever the machine has. A check that measures text (the assistant's 70-character lines) can fail on one machine and pass in CI. Look at the fallback before changing markup.
- **`EpubReaderTest` times out under load.** Run it alone.
- Plain-form tests read errors from the stored session (`data_get(session()->get('errors'), "default.messages.$field.0")`), because the JSON session serializer reads the bag back empty after `assertSessionHasErrors`.

## Working a phase

1. Branch `mp2-phase-N-...` from an up-to-date `main` (once the previous phase is merged; otherwise stack it on the previous branch and say so in the PR).
2. Run the plan's baseline re-check and record the findings in a new `mp2-phase-N-ledger.md`.
3. Work task by task: failing test, code, the file's tests, Pint, PHPStan, one commit per task. Log the commit in the ledger.
4. Exit: full gate, every browser file one at a time, a self-review of the diff, screenshots where the plan asks for them, ledger results, then the PR. Use the plan's report table, and list open items as "Needs decision" with a recommendation.
5. Stop and ask the owner before anything the plan marks "(owner)", any new dependency, or any merge.

GitHub from a cloud session uses `gh api` REST only (GraphQL is refused). Locally, `gh` works as usual.

## Open items for the owner

- **Vercel Web Analytics:** in the Vercel project, enable the Analytics tab. The code turns it on by itself on Vercel (`VERCEL=1`); `VERCEL_ANALYTICS=false` turns it off (P6-R24).
- **Cover terms:** every source's covers are now served by Bookflix (P6-R20). The master plan's R1 and Q10 still call for a review of each provider's cover terms before launch. A provider that forbids copies goes back to `hotlink` in `external_sources`.
- **Deploying to Vercel:** the repo has no `vercel.json` or PHP entry point yet. On Vercel only `/tmp` is writable: the cover proxy copes (it serves from memory, and the CDN keeps public covers for a day, P6-R22/P6-R23), but the storage path, sessions, cache and queue need a writable or remote home. Also set `TRUSTED_PROXIES`, `DB_OWNER_*` (Neon's direct host) and the S3/Supabase bucket settings from Phase 1.
- **HSTS preload:** submitting the domain at hstspreload.org is the owner's step (Phase 1).
- **Task 1.10, Postgres row-level security:** pending; it needs a design first.
- **Phase 7 merge:** the branch waits for the exit steps above and then the owner's go-ahead.
- **Phase 7 decisions waiting (Needs decision):** resumable uploads for slow connections (a new dependency or a chunked-upload design); `.fbz` (zipped FB2) files; whether guests should also see a story's "Where to read" links out (today they see only the file they may open, as in Phase 6).
- **Direct-to-S3 uploads:** no decision needed. `league/flysystem-aws-s3-v3` has been installed since Phase 1, so setting `LIVEWIRE_TEMPORARY_UPLOAD_DISK=s3` turns it on. An earlier copy of this file wrongly said the package was missing.
- **TODO(owner), jurisdiction:** fill `jurisdiction` on the existing Standard Ebooks and Gutenberg reading files (Admin › Reading files › Verify), so their story pages say where the book is public domain.
- **Speed Insights:** if "for SEO" meant page speed (Core Web Vitals), that is Vercel Speed Insights, a separate switch.
