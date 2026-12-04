# Bookflix: handoff for a local session

Written 2026-12-04 (about 15:20 UTC) at the end of Masterplan 2, Phase 6, for a Claude Code session on the owner's own computer (macOS, Laravel Herd). Read this first, then the master plan and the next phase's plan.

## First: check that everything is green

When this was written, Phase 6 (PR #48) was approved by the owner to merge once its CI is green, but CI was still running. Check before doing anything else:

1. Fetch: `git fetch origin`.
2. Is #48 merged? `gh pr view 48 --json state,mergedAt,headRefOid` (or `gh api repos/NightServant/bookflix/pulls/48 --jq '.state, .merged, .head.sha'`).
   - **Merged:** `git switch main && git pull`. `main` now holds Phases 1 to 6. Go to "Working a phase".
   - **Open:** look at its checks: `gh pr checks 48` (or `gh api repos/NightServant/bookflix/commits/<head sha>/check-runs --jq '.check_runs[] | "\(.name) \(.status) \(.conclusion)"'`). There are five: `ci` (Pint, PHPStan, Unit and Feature, about 9 minutes), `browser` (every file under `tests/Browser`, about 50 minutes), `browser-gate` (seconds after `browser`), `security` and `ml`.
     - All five `success` and the PR mergeable: the owner said yes to the merge on 2026-12-04, so it may be squash-merged with the title "Masterplan 2, Phase 6: pages, SEO and trust (#48)". Check with the owner first if anything has changed since.
     - Still running: wait. Don't push to `mp2-phase-6-pages-seo` while it runs, because a push restarts the 50-minute browser job.
     - A check `failure`: open its log (`gh run view --log-failed`, or the job's page), reproduce the test locally on the matching database (see "Running the checks"), fix it on `mp2-phase-6-pages-seo`, run that file and the gate, then push. Never skip or disable a test.
3. Is anything else red on `main`? `gh api repos/NightServant/bookflix/commits/main/check-runs --jq '.check_runs[] | "\(.name) \(.conclusion)"'`.
4. **Who has which phase.** The cloud session was carrying on with Phase 7 on `mp2-phase-7-reader-uploads` (this file arrived on that branch). Before starting work, check that branch (`git log origin/mp2-phase-7-reader-uploads --oneline -10`) and any open PR on it, and agree with the owner which session takes which phase. Two sessions must never push to one branch.

State at writing:

| Item | State |
|---|---|
| PR #47 (Phase 5) | Merged, `e2c11a0` on `main` |
| PR #48 (Phase 6) | Open, head `a5c8f5b` (`main` merged in, tree unchanged). Local gate on `b1ab735`: 4032 tests passed. CI: `security` and `ml` green; `ci`, `browser` and `browser-gate` running, expected done around 16:00 UTC |
| Phase 7 | Baseline re-check done (recorded in its ledger on `mp2-phase-7-reader-uploads`); tasks 7.1 to 7.10 not started |

## Where things stand

| Phase | Branch | PR | State |
|---|---|---|---|
| 1 Security | `mp2-phase-1-security` | #42 | Merged |
| 2 Broken and mobile | `mp2-phase-2-broken-mobile` | #43 | Merged |
| 3 Legal (+ Philippine law follow-up) | `mp2-phase-3-legal`, `mp2-phase-3-ph-law` | #44, #45 | Merged |
| 4 Landing and settings | `mp2-phase-4-landing-settings` | #46 | Merged |
| 5 Admin redesign | `mp2-phase-5-admin` | #47 | Merged |
| 6 Pages, SEO and trust | `mp2-phase-6-pages-seo` | #48 | Open, merge approved once green (see above) |
| 7 Reader and your own files | `mp2-phase-7-reader-uploads` | not opened | Next (cloud session) |
| 8 Harvest system and sources | `mp2-phase-8-harvest` | not opened | After 7 |
| 9 Official platforms and creator licensing | `mp2-phase-9-platforms-licensing` | not opened | After 8 |
| 10 Motion, design-tells audit, final report | `mp2-phase-10-motion-report` | not opened | Last |

`main` was at `e2c11a0` (Phase 5) when this was written. Leave PR #3 alone.

The documents, in reading order:

1. `docs/superpowers/plans/2026-11-26-bookflix-masterplan-2.md`: global constraints, owner decisions (D2-*), the cross-phase registry (F.0).
2. The next phase's plan: `docs/superpowers/plans/mp2-phase-7-reader-uploads.md`, then `mp2-phase-8-harvest.md`, `mp2-phase-9-platforms-licensing.md`, `mp2-phase-10-motion-report.md`.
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
- **Phase 7 decisions waiting:** S3 direct upload needs `league/flysystem-aws-s3-v3` (not installed); resumable uploads; `.fbz` files.
- **Speed Insights:** if "for SEO" meant page speed (Core Web Vitals), that is Vercel Speed Insights, a separate switch.
