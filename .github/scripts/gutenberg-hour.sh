#!/usr/bin/env bash
# One hourly run of the Gutenberg job (see .github/workflows/gutenberg.yml): download verified public-domain book files to the
# reader bucket and continue the catalogue walk, for about 50 minutes, then write the report to the job summary.
# The repository is public, so this script prints counts only: never a setting's value, an address or a title.
set -euo pipefail

WALK_MINUTES=${WALK_MINUTES:-30}      # no new catalogue run starts after this
STOP_MINUTES=${STOP_MINUTES:-52}      # downloads stop here (a catalogue run already going is always let finish)
QUEUE_LIMIT=${QUEUE_LIMIT:-700}       # about 45 minutes of downloads at 2 s a request
BUCKET_CAP_GB=${BUCKET_CAP_GB:-9.5}   # new files are verified only while the bucket would stay under this (B2 free tier: 10 GB)
SUMMARY=${GITHUB_STEP_SUMMARY:-/dev/stdout}
START=$(date +%s)
PROBLEMS=()
WALK_STATE="not finished"
WORKER_PID=""
LOCKED=0

# Runs PHP in the app and prints only the lines it marks with "OUT ", without the marker.
php_out() { php artisan tinker --execute="$1" 2>/dev/null | sed -n 's/^OUT //p'; }
minutes() { echo $(( ($(date +%s) - START) / 60 )); }

cleanup() {
  if [[ -n "$WORKER_PID" ]] && kill -0 "$WORKER_PID" 2>/dev/null; then
    kill -TERM "$WORKER_PID" && wait "$WORKER_PID" 2>/dev/null || true
  fi
  if [[ "$LOCKED" == 1 ]]; then
    php_out 'Cache::store("database")->lock("gutenberg-hourly")->forceRelease(); echo "OUT released", PHP_EOL;' >/dev/null || true
  fi
}
trap cleanup EXIT

report() {
  local json
  json=$(php_out '$g = App\Models\ExternalSource::where("key", "gutenberg")->first(); $q = fn () => App\Models\ContentSource::query(); $by = fn ($b) => $b->toBase()->selectRaw("status, count(*) c")->groupBy("status")->pluck("c", "status"); $tok = $g?->sync_cursor["resume"]["page_token"] ?? null; $left = null; $csv = "catalog-feeds/gutenberg/pg_catalog.csv"; if ($tok && Storage::disk("local")->exists($csv)) { $off = (int) explode(":", $tok)[1]; $h = fopen(Storage::disk("local")->path($csv), "r"); fgetcsv($h, null, ",", "\"", ""); $left = 0; while (($r = fgetcsv($h, null, ",", "\"", "")) !== false) { if (ftell($h) > $off && ($r[1] ?? "") === "Text") { $left++; } } } echo "OUT ", json_encode(["batch" => $by($q()->whereBetween("verified_at", ["2026-12-30 14:00:00", "2026-12-30 15:00:00"])), "all" => $by($q()), "ready_gb" => round($q()->where("status", "ready")->sum("byte_size") / 1e9, 2), "books" => DB::table("media_external_ids")->where("external_source_id", $g?->id)->count(), "left" => $left, "finished" => isset($g->sync_cursor["since"]) && ! isset($g->sync_cursor["resume"]), "db_mb" => round(DB::scalar("select pg_database_size(current_database())") / 1048576)]), PHP_EOL;')
  local problems="none"
  ((${#PROBLEMS[@]})) && problems=$(IFS='; '; echo "${PROBLEMS[*]}")
  php -r '
    [$_, $json, $books0, $ready0, $verified, $runs, $walk, $problems] = $argv;
    $d = json_decode($json, true) ?: [];
    $n = fn ($set, $k) => (int) ($d[$set][$k] ?? 0);
    $books = $d["books"] ?? "unknown";
    $line = fn (...$parts) => "- ".implode("", $parts)."\n";
    echo "### Bookflix hourly update ".gmdate("Y-m-d H:i")." UTC\n\n";
    echo $line("Batch of 1,987 verified on 30 Dec: ", $n("batch", "ready"), " downloaded, ", $n("batch", "pending"), " left, ", $n("batch", "failed"), " failed");
    echo $line("All book files: ", $n("all", "ready"), " readable, ", $n("all", "pending"), " waiting, ", $n("all", "failed"), " failed; bucket about ", $d["ready_gb"] ?? "unknown", " GB of 10 GB");
    echo $line("This run: ", $ready0 === "" ? "?" : $n("all", "ready") - (int) $ready0, " files downloaded, ", $verified, " new files verified");
    echo $line("Gutenberg catalogue: ", $books, " books (+", is_int($books) && $books0 !== "" ? $books - (int) $books0 : "?", " this run); about ", $d["left"] ?? "unknown", " left; walk ", ($d["finished"] ?? false) ? "finished" : $walk);
    echo $line("Catalogue runs this hour: ", $runs ?: "none");
    echo $line("Database: ", $d["db_mb"] ?? "unknown", " MB of 1 GB");
    echo $line("Problems: ", $problems);
  ' "$json" "${BOOKS0:-}" "${READY0:-}" "${VERIFIED:-0}" "${RUNS:-}" "$WALK_STATE" "$problems" | tee -a "$SUMMARY"
}

# 1. Settings: present or not, never their values.
missing=()
for name in DB_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_DEFAULT_REGION AWS_BUCKET AWS_ENDPOINT BOOKFLIX_READER_DISK; do
  [[ -n "${!name:-}" ]] || missing+=("$name")
done
if ((${#missing[@]})); then
  echo "Missing repository secrets: ${missing[*]}" | tee -a "$SUMMARY"
  exit 1
fi
[[ "$(php_out 'echo "OUT ", config("bookflix.reader.disk"), PHP_EOL;')" == "s3" ]] || { echo "The reader disk is not s3." | tee -a "$SUMMARY"; exit 1; }
[[ "$(php_out 'echo "OUT ", str_ends_with((string) DB::connection()->getConfig("host"), ".neon.tech") && DB::connection()->getDatabaseName() === "neondb" ? "yes" : "no", PHP_EOL;')" == "yes" ]] || { echo "The database is not Bookflix's Neon database." | tee -a "$SUMMARY"; exit 1; }

# 2. One run at a time across every runner and machine: a 70-minute lock in the database.
if [[ "$(php_out 'echo "OUT ", Cache::store("database")->lock("gutenberg-hourly", 4200)->get() ? "LOCKED" : "BUSY", PHP_EOL;')" != "LOCKED" ]]; then
  PROBLEMS+=("another run held the lock, so this one only reported")
  report
  exit 0
fi
LOCKED=1

BOOKS0=$(php_out '$g = App\Models\ExternalSource::where("key", "gutenberg")->first(); echo "OUT ", DB::table("media_external_ids")->where("external_source_id", $g->id)->count(), PHP_EOL;')
READY0=$(php_out 'echo "OUT ", App\Models\ContentSource::query()->where("status", "ready")->count(), PHP_EOL;')
VERIFIED=0
RUNS=""

# 3. The catalogue copy the walk's saved place belongs to (kept in the bucket), with its timestamps, so the walk resumes instead of starting over.
SIG=$(php_out '$s3 = Storage::disk("s3"); $local = Storage::disk("local"); $m = json_decode($s3->get("harvest-state/catalog-feeds/gutenberg/mtimes.json"), true); foreach (["pg_catalog.csv", "pg_catalog.csv.gz"] as $f) { $p = "catalog-feeds/gutenberg/$f"; $local->writeStream($p, $s3->readStream("harvest-state/$p")); touch($local->path($p), $m[$f]["mtime"]); } $c = "catalog-feeds/gutenberg/pg_catalog.csv"; echo "OUT ", substr(md5($local->size($c)."-".filemtime($local->path($c))), 0, 10) === $m["signature"] ? "match" : "mismatch", PHP_EOL;')
WALK=1
if [[ "$SIG" != "match" ]]; then
  WALK=0
  WALK_STATE="skipped"
  PROBLEMS+=("the restored catalogue copy did not match the saved place, so the walk was skipped")
fi

# 4. One worker for everything this run queues.
php artisan queue:work redis --queue=ingestion,default,downloads --timeout=300 --sleep=3 --quiet > worker.log 2>&1 &
WORKER_PID=$!

# 5a. Downloads first: the oldest verified files not downloaded yet. Whatever is still queued at the end stays "pending" and the next run queues it again.
php_out '$ids = App\Models\ContentSource::query()->where("status", "pending")->whereNotNull("verified_at")->orderBy("id")->limit('"$QUEUE_LIMIT"')->pluck("id"); foreach ($ids as $id) { App\Jobs\FetchContentFile::dispatch($id); } echo "OUT ", $ids->count(), PHP_EOL;' >/dev/null

# 5b. Then new files waiting for verification (verifying queues their download, so after 5a, never before), while the bucket stays under the cap.
read -r WAITING FITS < <(php_out '$b = App\Models\ContentSource::query()->where("status", "ready")->sum("byte_size"); $w = App\Models\ContentSource::query()->awaitingVerification()->count(); $p = App\Models\ContentSource::query()->where("status", "pending")->whereNotNull("verified_at")->count(); echo "OUT ", $w, " ", ($b + ($w + $p) * 640000) / 1e9 < '"$BUCKET_CAP_GB"' ? "yes" : "no", PHP_EOL;') || true
if [[ "${WAITING:-0}" -gt 0 && "$FITS" == "yes" ]]; then
  ADMIN=$(php_out 'echo "OUT ", App\Models\User::where("is_admin", true)->orderBy("id")->value("email"), PHP_EOL;')
  echo "::add-mask::$ADMIN"
  # The command prints the admin's address; the log is public, so its output goes nowhere.
  printf 'yes\n' | php artisan reader:clear-public-domain --admin-email="$ADMIN" > /dev/null 2>&1
  VERIFIED=$WAITING
elif [[ "${WAITING:-0}" -gt 0 ]]; then
  PROBLEMS+=("${WAITING} new files left unverified: the bucket would pass ${BUCKET_CAP_GB} GB")
fi

# 6. The catalogue walk, one run at a time, never starting a new one after WALK_MINUTES. A started run always finishes: one killed halfway stays "running".
while [[ "$WALK" == 1 && $(minutes) -lt $WALK_MINUTES ]]; do
  php artisan bookflix:sync gutenberg > /dev/null
  sleep 20
  while :; do
    STATE=$(php_out '$g = App\Models\ExternalSource::where("key", "gutenberg")->first(); $r = App\Models\IngestionRun::where("external_source_id", $g->id)->latest("id")->first(); $c = $r->counts ?? []; echo "OUT ", json_encode(["id" => $r->id, "status" => $r->status->value, "created" => $c["created"] ?? 0, "failed" => $c["failed"] ?? 0, "fetched" => $c["fetched"] ?? 0, "queued" => Queue::size("ingestion"), "enabled" => (bool) $g->enabled, "finished" => isset($g->sync_cursor["since"]) && ! isset($g->sync_cursor["resume"]), "db_mb" => round(DB::scalar("select pg_database_size(current_database())") / 1048576)]), PHP_EOL;')
    [[ "$STATE" == *'"status":"running"'* || "$STATE" != *'"queued":0'* ]] || break
    sleep 60
  done
  RUNS+="$(php -r '$s = json_decode($argv[1], true); echo "#{$s["id"]} {$s["status"]} (+{$s["created"]}, {$s["failed"]} failed) ";' "$STATE")"
  STOP=$(php -r '$s = json_decode($argv[1], true);
    if ($s["status"] === "failed") { echo "a catalogue run failed"; }
    elseif ($s["fetched"] > 0 && $s["failed"] / $s["fetched"] > 0.01) { echo "more than 1% of a run'"'"'s records failed"; }
    elseif ($s["db_mb"] >= 900) { echo "the database reached 900 MB"; }
    elseif (! $s["enabled"]) { echo "the Gutenberg source is disabled"; }
    elseif ($s["finished"]) { echo "FINISHED"; }' "$STATE")
  if [[ "$STOP" == "FINISHED" ]]; then WALK_STATE="finished"; break; fi
  if [[ -n "$STOP" ]]; then WALK_STATE="stopped: $STOP"; PROBLEMS+=("$STOP"); break; fi
done

# 7. Let downloads run until STOP_MINUTES, then stop the worker (SIGTERM lets its current job finish). The trap releases the lock.
while [[ $(minutes) -lt $STOP_MINUTES ]]; do sleep 30; done
kill -TERM "$WORKER_PID" && wait "$WORKER_PID" 2>/dev/null || true
WORKER_PID=""

report
# A stop condition fails the job, so GitHub emails the owner.
[[ "$WALK_STATE" != stopped:* ]]
