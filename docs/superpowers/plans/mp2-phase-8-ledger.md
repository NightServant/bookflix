# Masterplan 2, Phase 8 ledger: harvest system and sources

Plan: `mp2-phase-8-harvest.md`. Branch `mp2-phase-8-harvest`, from `main` at `4c8f892` (Phase 7, PR #49, merged 2026-12-06), so nothing is stacked. Append-only. Built without subagents (owner rule), so the plan's subagent instructions do not apply.

## Session setup (cloud container, 2026-12-06)

- **PHP.** The container shipped PHP 8.3.6, and the lock needs 8.4 (Symfony 8). Neither the Ubuntu PPA nor php.net was reachable, so PHP 8.4.28 was compiled from the source tarball inside the official `php:8.4-cli` image into `/opt/php84`, with the extensions CI uses (pdo_pgsql, intl, gd, zip, bcmath, gmp, sodium, pcntl and the rest). No `redis` extension: the tests run on array and sync drivers.
- **Postgres.** 16 with `postgresql-16-pgvector` from Ubuntu, not CI's 17 image. Databases `bookflix_test`, `bookflix_test_browser` and `bookflix_harvest_test`.
- **Composer.** GitHub archive downloads are refused here (only this repository is reachable through the GitHub API), but plain git reads of public repositories work, so every package was installed from its locked git source (`composer install --prefer-source`). `phpstan/phpstan` has no source in the lock; its locked commit (`6155239b`) was cloned from its public repository and handed to Composer as the archive of that commit. No mirror and no change to `composer.json` or the lock.
- **No `.env`.** The owner's rule keeps `.env` untouched, and this container has none. Each test command gets a throwaway `APP_KEY` from the process environment (never written to a file). Every local test then prints one "`.env`: No such file" warning from phpdotenv; the exit code is still 0 and CI (which copies `.env.example`) does not see it.

## Baseline re-check (2026-12-06, on `4c8f892`)

| Step | Found |
|---|---|
| 1 No harvest code | `grep -rni harvest app config routes database`: one comment only, `app/Admin/WorkQueue.php:12` ("the Overview still opens when (say) a harvest database is down"), written in Phase 5 for this phase. No class, config, route or migration. |
| 2 Providers | `GutenbergProvider` and `StandardEbooksProvider` both `implements MetadataProvider, OffersContentFiles`. |
| 3 FetchContentFile | Still has the private `rights()` (line 221), `download()` (249) and `send()` (297), plus `requirePublicDomain()` (198), which builds the RDF address inline. |
| 4 Routes | `admin.content` (GET `admin/content`) and `admin.content.preview`; no route named `internal.*`. |
| 5 F9 baseline | `tests/Feature/Social/StoryReviewsTest.php:156` asserts `'4.1 / 5'`. |
| 6 Earlier phases | `interface WorkQueueSource` at `app/Admin/Contracts/WorkQueueSource.php:11`; `content_sources.jurisdiction` from `2026_12_04_140000_add_jurisdiction_to_content_sources_table.php`. Both present, so nothing stops the phase. |

## Rulings

P8-R1 to P8-R9 are in the plan, with their costs. Rulings made while building follow, numbered on.

## Tasks

| Task | Commit | Result |
|---|---|---|

### Task notes
