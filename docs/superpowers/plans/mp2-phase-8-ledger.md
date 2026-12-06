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

- **P8-R10: the Horizon `harvest` supervisor has its own Redis queue connection, `harvest`** (`config/queue.php`): the same `queues:harvest` list the jobs are pushed to, with `retry_after` 660 seconds. The plan's supervisor timeout is 600 seconds, and the shared `redis` connection hands a reserved job out again after 180, so a long run would otherwise start twice. Jobs are still dispatched on the default connection, so the tests' sync queue is unchanged. Cost if wrong: low; a job that crashes its worker waits 11 minutes before it is retried.

## Tasks

| Task | Commit | Result |
|---|---|---|
| Ledger | `a5ef7b2` | Baseline re-check recorded. |
| 8.1 Infrastructure | `78de9da` | DONE: connection `harvest` (`HARVEST_DB_*`, each falling back to its `DB_*` value, database `bookflix_harvest`), private disk `harvest-raw` (no `url`, `serve` false, local or its own bucket by `HARVEST_RAW_DRIVER`), `bookflix.harvest` config with every switch off, Horizon supervisor `harvest` (one process, timeout 600) in the defaults and both environments, and the six tables in `database/migrations/harvest`. Models on the harvest connection with enum, JSON and date casts; four factories (`Source::factory()->approved()`). `harvest:dispatch` is scheduled every minute behind `HARVEST_ENABLED`. `phpunit.xml` points the connection at `bookflix_harvest_test` and forces the harvester off; CI creates that database before the checks. `UsesHarvestDatabase` migrates it once per process and wraps each harvest test in a transaction. |
| 8.2 Source guard | `e2e7a59` | DONE: `bookflix.harvest.excluded_hosts` (the plan's 41 domains) and `excluded_names` (12 tools), both with `TODO(owner)`. `ExcludedSources::reason()` refuses a listed domain or any subdomain of one (lowercased, trailing dot dropped, international names in ASCII form), an address that is not https, and a name containing a listed tool. `Source` refuses on every save an excluded address, name, key or `vetting.file_hosts` entry, and a switch-on before approval; `canRun()` re-checks all of it from the row, so a raw `update` that sets `enabled` still never runs. `php artisan harvest:approve {key} --admin-email= [--enable]` (an active admin only) prints the vetting fields, stamps `terms_checked_at`, `approved_by` and `approved_at`, and switches on only with `--enable`. `HarvestSourceSeeder` adds `gutenberg` and `standardebooks`, off and unapproved, and never touches either on a second run. |
| 8.3 Adapters | `8d69c88` | DONE: `HarvestAdapter` contract with `HarvestBatch`, `HarvestFileOffer` and `RightsStatement`. `GutenbergAdapter` and `StandardEbooksAdapter` wrap the existing providers (records, normalizing and file offers come from them, unchanged); Gutenberg's rights come from the book's own RDF record through the new `GutenbergRights` (`url()`, `parse()`), which `FetchContentFile` now uses too, with the same messages. `DigitalComicMuseumAdapter` is the P8-R9 skeleton with its `TODO(owner)`: one JSON feed at `base_url` + `vetting.feed_path`, asked with If-None-Match and If-Modified-Since. `HarvestAdapters::for($source)` resolves `bookflix.harvest.adapters` by the source's `adapter` column. |

### Task notes

- **8.1** The two foreign keys inside the harvest database (to `sources` and `raw_records`) restrict deletes; a test reads `information_schema` and finds no other target, so nothing points at the app's tables. `files.raw_record_id`, `license_evidence.raw_record_id` and `promotions.raw_record_id` are unique (one file, one evidence row and one promotion per record). Caps are nullable on `sources`: null means `bookflix.harvest.default_caps`. `HarvestScheduler::dispatchDue()` is a stub returning `[]` until 8.4. The migration keeps the plan's `2026_11_27` name: it lives in its own directory and its own `migrations` table, so its date cannot sort before anything that already ran. `.env.example` gets blank `HARVEST_*` lines (the token is generated by the owner and kept in the host's environment only).
- **8.2** Beyond the plan's cases, the tests cover a port and user in the address, upper case with a trailing dot, an extra file host on an excluded site, a rename into an excluded tool, and a look-alike (`notlibgen.is.example.org`) that is **not** refused. `harvest:approve` also refuses a deactivated admin and an unknown key. Approval needs all three stamps (`isApproved()`), so a row with only `approved_at` set does not run.
- **8.3** The contract adds `forSource(Source): static` to the plan's interface: an adapter bound to its source knows the hosts that source's vetting lists, so the comics skeleton offers files only on its own host and `vetting.file_hosts`, and owns no host at all when unbound. One check, `FileHosts::allows()`, decides every file address: https on the default port, no credentials in it, a host on the adapter's list, and never a host on the F4 list (whatever vetting says). The comics feed path must stay on the source's own host (`//evil.example/...` is refused with `SourceRefused`), redirects are not followed, and a 304 keeps the stored validators. Gutenberg rights with no record (404), an unreadable record or no `dcterms:rights` element give a null statement (the gate sends it to review); several rights elements are joined, so a "Copyrighted" one is never hidden behind a public-domain one. `Source::since()` and `incrementalValue()` read `sources.incremental`.
