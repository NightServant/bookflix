# Masterplan 2, Phase 8: the owner's harvest pilot runbook

**The agent has not run any of this.** No harvest database was created outside the test suite, no source was approved or enabled, `HARVEST_ENABLED` was never set, and nothing was fetched from a real source. Every step below is for the owner, in this order, and the pilot ends at the **stop** in step 10.

The pilot follows F5's rollout: one source, a batch of about 50 titles, a report, then the owner's decision. Project Gutenberg is the pilot unless a comics source (Comic Book Plus or Digital Comic Museum) passes the F3 checklist for automated access first; read `docs/superpowers/plans/mp2-phase-8-vetting.md`. If neither comics source allows automated access, comics become admin-run manual imports.

## 1. Create the harvest database

On the machine (or staging database server) the pilot uses:

```bash
createdb bookflix_harvest
```

F5 asks for a separate Neon project for the harvester and a separate private bucket for its files. That is a Needs-decision item in the ledger; for a local pilot the database above and the local `harvest-raw` disk are enough.

## 2. Set the environment

In the host's environment (never in a committed file, never pasted into a chat):

- `HARVEST_DB_HOST`, `HARVEST_DB_PORT`, `HARVEST_DB_DATABASE`, `HARVEST_DB_USERNAME`, `HARVEST_DB_PASSWORD`: each falls back to its `DB_*` value; the database defaults to `bookflix_harvest`.
- `HARVEST_CONTACT_EMAIL`: a real address the sources can write to. It goes into the harvester's User-Agent, and nothing runs without it.
- `HARVEST_SERVICE_TOKEN`: a token you generate yourself, at least 16 characters, for example with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Keep it in the environment only. While it is unset the internal API answers 503.
- `HARVEST_API_URL`: leave empty while the harvester runs inside the app (the admin screen then reads the harvest database directly).
- `HARVEST_AUTO_APPROVE`: leave it false. With the default scanner it never fires anyway (D2-12).
- `HARVEST_RAW_DRIVER`: `local` for the pilot.
- `HARVEST_ENABLED`: leave it false until step 7.

## 3. Create the tables

```bash
php artisan migrate --database=harvest --path=database/migrations/harvest
```

## 4. Add the first sources

```bash
php artisan db:seed --class=HarvestSourceSeeder
```

This adds `gutenberg` and `standardebooks`, both switched off and unapproved. Running it again never changes their approval or switches.

## 5. Read the vetting note and fill the unknowns

For the pilot source, check what the notes leave as `unknown, owner to check`: the robots policy and terms (for Gutenberg, the robot policy for the catalogue file, the RDF records and the EPUB downloads; whether to use a mirror), and the jurisdiction. Record what you find in the vetting notes or the source's `vetting` column.

## 6. Cap the pilot at 50 titles

The default cap is 50 files and 2048 MB (`bookflix.harvest.default_caps`), used while the source's own `max_files` and `max_bytes` are empty. To set the pilot's cap on the source itself:

```bash
psql bookflix_harvest -c "update sources set max_files = 50 where key = 'gutenberg'"
```

A run stops queueing downloads at the cap and its report says `capped`.

## 7. Owner approval, then switch on

**Owner approval** is this command, run by you with your own admin address. It prints the vetting fields, stamps the approval, and switches the source on only because of `--enable`:

```bash
php artisan harvest:approve gutenberg --admin-email=<owner address> --enable
```

Then set `HARVEST_ENABLED=true` in the environment and restart the app's processes so they read it.

## 8. Run the scheduler and the harvest queue

```bash
php artisan schedule:work
```

```bash
php artisan horizon
```

The scheduler runs `harvest:dispatch` every minute, which starts a run of each due source. Horizon's `harvest` supervisor works the `harvest` queue (one process). A first Gutenberg walk goes page by page at 10 requests a minute: each run that uses up its requests ends `deferred` and the next one carries on a minute later (P8-R12).

## 9. Watch it

- Horizon's dashboard (behind admin sign-in) for the `harvest` queue.
- Admin, Reading files: the "Harvested files" section lists ready files with their licence evidence and a "Not scanned" badge, and items whose licence needs your call.
- Admin, Overview: a source paused by its circuit breaker shows in the work queue.

## 10. Stop and read the report

Once a run reports `capped` (or the walk ends), **stop**: set `HARVEST_ENABLED=false` and restart, so nothing more is scheduled and every harvest job does nothing. Then read what the pilot did, in the harvest database:

```bash
psql bookflix_harvest -c "select id, status, counts, report->'projected'->>'line' as projected from harvest_runs order by id desc limit 10"
```

```bash
psql bookflix_harvest -c "select state, count(*) from raw_records group by state order by state"
```

```bash
psql bookflix_harvest -c "select status, scan_status, count(*) from files group by status, scan_status"
```

```bash
psql bookflix_harvest -c "select failure_reason, count(*) from files where status in ('failed', 'quarantined') group by failure_reason"
```

That gives the counts, the failures, the duplicates (`raw_records.state = 'duplicate'`, with `payload->'duplicate_of'` saying what each duplicates) and the projected cost line, which says "storage price not set" until a price per GB is configured. Classification results exist only for items an admin verifies into the catalogue, so they come from whatever you choose to verify on Reading files.

No promotion to production, extra source, larger batch, auto-approve or deployment of the harvester happens without the owner's written approval.

## Switching it off again

- `HARVEST_ENABLED=false` stops the schedule and every harvest job (P8-R11).
- To pause one source: `psql bookflix_harvest -c "update sources set paused_at = now() where key = 'gutenberg'"`.
- A source is never deleted by these steps, and nothing in production is touched until an admin clicks Verify.

## Later: the harvester as its own service

When the harvester runs elsewhere (P8-R3), set the same `HARVEST_SERVICE_TOKEN` on both sides and `HARVEST_API_URL` on the app to the harvester's `https://…/internal/harvest`. That mode is tested with faked HTTP only; try it against the real deployment before relying on it.
