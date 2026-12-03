# Masterplan 2, Phase 1 ledger: Security [D]

Append-only. Branch `mp2-phase-1-security` from `main` 43ef54d. Plan: `docs/superpowers/plans/2026-11-26-bookflix-masterplan-2.md` Part D. Brief: `docs/superpowers/specs/2026-11-26-cleanup-brief.md` Part D.

Session: cloud container, PHP 8.4.28, PostgreSQL 17.12 + pgvector (`bookflix_test`), Node 22, Playwright 1.64.1 (Chromium headless shell 1248). Two subagents for the whole session (Part G step 7): one Sonnet implementer, one reviewer.

## Audit (2026-11-27, re-checked against `main` 43ef54d)

| Brief [D] item | What the code does now | Plan |
|---|---|---|
| Secrets in client code or the repo | `.env` gitignored; only `VITE_APP_NAME` carries `VITE_`; no secret scan, `composer audit` or `npm audit` in CI | 1.5: gitleaks over tree + history, audits, CI `security` job |
| Admin routes behind auth, verified, admin gate | All 13 `admin.*` routes in `routes/admin.php` share `auth, verified, can:access-admin`; every admin page calls `Gate::authorize('access-admin')` in `boot()` | 1.2: a test that enumerates every `admin.*` route, guest + reader per page |
| Livewire actions authorize on their own | Admin pages re-check the gate in `boot()` (runs on every update). Livewire re-runs only `auth` and `can:` on `/livewire/update`; `verified`, `reader`, `onboarded`, `password.confirm` are not persistent | 1.1: add the four to persistent middleware; 1.2: per-action tests for a demoted admin |
| IDs locked with `#[Locked]` | Unlocked: classifications `rowId`, `mediaId`; content `verifying`; duplicates `comparing`; staff-picks `storyIds` (staff-picks `editingId` is already locked) | 1.2: lock the five unless the browser writes them |
| Pest tests for admin routes and actions as guest and reader | Hand-listed datasets in `tests/Feature/Admin/AdminOnlyAccessTest.php`; no enumeration, no per-action tests for moderation, models, staff-picks | 1.2 |
| Least-privilege DB role, preview creds, no connection string on the client | No production deployment in the repo; dev uses local Postgres as `postgres` | Needs decision (D2-6), with a recommended role in the PR |
| Private buckets, short-lived signed URLs | Reader files and comic pages: signed 10 min, user-bound, throttled, `ContentAccessGate`; exports signed + owner check. `local` disk has `'serve' => true` with no caller found | 1.4: `serve` off; buckets Needs decision (no bucket yet) |
| Every form/upload/query param validated | Uploads check type from bytes, per-format caps, quota, hourly limit, server names; `ZipGuard` covers traversal, symlink, entry count, ratio, size. Livewire `preview_mimes` includes `svg` | 1.4: drop `svg`; 1.6: archive tests + validation inventory |
| No `{!! !!}` for user content | One: the server-made 2FA QR SVG (locked prop) | Already OK; re-confirm in 1.6 |
| `$fillable`, whitelisted sort/filter | No `$guarded = []`; library sort whitelisted; `KeywordLeg::similar()` interpolates only the class constants `TITLE` / `ALTERNATIVE_TITLES` (lines 35-36, 83-92) | 1.6: record OK after tracing |
| Open endpoints listed; user data needs auth | No `routes/api.php`. Public: landing, `/up`, passkey well-known, covers proxy, Fortify auth. `_boost/browser-logs` exists only with Boost in local. ML service needs a >= 32-char bearer token | Inventory in the PR body |
| Rate limits: login, registration, reset, search, Ask | OK: login, two-factor, passkeys, search, Ask, uploads, reports, reviews, verification resend, reader stream/progress. Missing: `register.store`, `password.email`, `password.update`, `password.confirm.store` | 1.3 |
| Headers | nosniff, Referrer-Policy, X-Frame-Options, Permissions-Policy, nonce CSP. No HSTS. No TrustProxies (no host) | 1.4: HSTS on secure requests; TrustProxies + secure cookie Needs decision |

## Conflict scan

| Pair | Shared file or interface | Resolution |
|---|---|---|
| 1.1 × 1.1 | `AppServiceProvider::boot()` only | none |
| 1.1 × 1.2 | Both exercise admin Livewire pages; 1.1 edits `AppServiceProvider`, 1.2 edits admin page files and tests | Run 1.1 first so 1.2's tests run with the new persistent middleware |
| 1.1 × 1.3 | 1.1 adds `RequirePassword` to persistent middleware; 1.3 throttles `password.confirm.store` | Different files; no ordering need |
| 1.2 × 1.2 | Four admin page files + `AdminAccessTest.php` | none |
| 1.3 × 1.3 | `FortifyServiceProvider`, `config/fortify.php` | none |
| 1.4 × 1.4 | `SetSecurityHeaders`, `config/filesystems.php`, `config/livewire.php`, `tests/Feature/Http/SecurityHeadersTest.php` (existing; extended, not duplicated) | none |
| 1.4 × 1.6 | Both touch upload surface (1.4 preview mimes; 1.6 archive tests) | Different files |
| 1.5 × 1.5 | `.github/workflows/tests.yml`, maybe `.gitleaks.toml` | none |
| 1.5 × others | None share files | none |
| 1.6 × 1.6 | `tests/Feature/Reader/ZipGuardTest.php` (exists), maybe `KeywordLeg.php` | none |

## Rulings

| # | Ruling | Cost if wrong |
|---|---|---|
| P1-R1 | The plan names `tests/Feature/Admin/AdminAccessTest.php` for the per-action dataset; it exists (alongside `AdminOnlyAccessTest.php`), so the dataset goes there. | None. |
| P1-R2 | Task 1.4's headers test extends the existing `tests/Feature/Http/SecurityHeadersTest.php` instead of creating `tests/Feature/Security/SecurityHeadersTest.php` (the plan says extend if one exists). | None. |
| P1-R3 | Composer could not download dist zips for public repos outside this session's GitHub scope (the egress proxy answers 403); dependencies were installed with `--prefer-source` and `phpstan/phpstan` from a `git archive` of the locked commit. Setup only; nothing in the repo changed. | None for the code; CI installs normally. |

## Deferred minors

(none yet)

## Needs decision

(filled in as tasks run)

## Task log

| Task | Status | Commits | Notes |
|---|---|---|---|
| 1.1 Livewire persistent middleware | pending | | |
| 1.2 Admin routes, actions, locked ids | pending | | |
| 1.3 Auth-form throttles | pending | | |
| 1.4 HSTS, private disk, SVG previews | pending | | |
| 1.5 Secret scan, CI security job | pending | | |
| 1.6 Input surface checks | pending | | |

## Task 1.5 findings (2026-11-27)

gitleaks v8.30.1, built with `go install github.com/zricethezav/gitleaks/v8@v8.30.1` (module checksum `h1:PmEvCfVI7ti9dV3s5aMZUY7sS2GxRvG3yzih7E+cS3w=`, verified by Go's checksum database). The release tarball could not be used: this session's egress proxy only serves GitHub repositories attached to the session, and attaching gitleaks was not allowed, so its `checksums.txt` could not be read to pin.

| Scan | Scope | Result |
|---|---|---|
| `gitleaks git --redact --log-opts=--all .` | Full history after `git fetch --unshallow` plus every remote branch (6) and every PR head (41): 616 commits | No leaks |
| `gitleaks dir --redact .` | Working tree, 1.08 GB including gitignored `vendor/` and `node_modules/` | 185 findings, all in gitignored third-party `vendor/` files (package test fixtures and docs). Tracked files: 0 |

No real secret, so no rotation item. No `.gitleaks.toml` needed (no false positive in tracked files or history).

Dependency audits (Step 3), not clean, so both stay out of the CI job (Needs decision; upgrading needs owner approval):

`composer audit --locked`: 27 advisories in 9 packages.
- laravel/framework 13.38.0 (low, CVE-2026-128083, Concurrency process output injection, fixed in 13.40.0).
- phpunit/phpunit (medium, CVE-2026-119193, shared temp dir, dev only).
- symfony/http-foundation (5), http-kernel (2), mailer (2), mime (1, medium), routing (3), serializer (5), yaml (1): fixed in Symfony 8.1.11/8.1.12.
- web-auth/webauthn-lib 5.3.9 (6 advisories, no CVE, fixed in 5.3.13; passkeys use it).

`npm audit --omit=dev --audit-level=high`: 7 (3 critical, 4 moderate), all through the build tool `vite-plus` (a direct dependency): tinypool (prototype pollution to RCE in worker options), oxfmt, vitest, @vitest/browser, @vitest/browser-preview, @vitest/mocker. The fix is a breaking `vite-plus` upgrade. Build-time tooling, not shipped to browsers.

## Rulings (continued, 2026-11-27)

| # | Ruling | Cost if wrong |
|---|---|---|
| P1-R4 | (1.1) `EnsureReaderAccount` answers 403 when the request carries `X-Livewire`. Livewire replays persistent middleware on a duplicate of the update request with the page's GET method, and turns a redirect into an aborted 302, so without this an admin's replayed reader snapshot got a redirect instead of the refusal the class docblock promises. The header is always present on `/livewire/update` (`RequireLivewireHeaders`); `wire:navigate` sends a different header. | Low: a replayed admin update on a reader route 403s instead of redirecting, which is the intent. |
| P1-R5 | (1.1) The admin-replay test also passes through the existing `guardReaderComponentsFromAdmins` hydrate hook; with the change the 403 comes earlier, from `EnsureReaderAccount` (snapshot-verified fires before hydrate). The unverified-reader replay is the test that fails without the persistent middleware. | None; two layers. |
| P1-R6 | (1.1 review, blocking) Livewire's `Utils::applyMiddleware` stops an update only when middleware throws or redirects. The framework `RequirePassword` returns a plain 423 JSON response to JSON clients, which Livewire discards, so a replayed security-page snapshot with `Accept: application/json` and a lapsed confirmation could still turn 2FA off. Fix: `App\Http\Middleware\RequirePassword` extends the framework class and aborts 423 for JSON clients; `password.confirm` is aliased to it and it is the class registered as persistent (the plan's interface named the framework class). | Low: Fortify's own JSON clients still get 423. |
| P1-R7 | (1.2) The demoted-admin rows seed real rows lazily, though `boot()` refuses before any lookup (the reviewer confirmed bogus ids also 403). `addStory`/`removeStory`/`moveStory` rely on the `boot()` gate, which runs on every update; no per-method gate added. | Low: a future refactor that drops `boot()`'s gate is caught by the dataset. |
| P1-R8 | (1.2) All five admin id properties are locked; nothing in the browser writes them (grep of views and `resources/js`, confirmed by review), and every action still re-finds its row. | None. |
| P1-R9 | (1.3) Each `auth-writes` limit has its own key prefix; GET/HEAD and every route with its own limiter get `Limit::none()` (Laravel's `ThrottleRequests` skips `Unlimited` entirely: no count, no headers). The reset broker's once-a-minute wait for existing accounts is a validation error, not a 429. | Low. |
| P1-R10 | (1.3, flagged by review) Sign-up is 5 posts per minute per IP and counts failed validations, so a school, office or carrier NAT could see a 429 on the sixth sign-up post in a minute from anyone behind it. The limit is the plan's; kept. | Medium for shared networks; easy to raise in one line. |

## Task 1.6 findings (2026-11-27)

**Raw SQL.** `KeywordLeg::similar()` is private with two callers (lines 35-36) passing the class constants `TITLE` and `ALTERNATIVE_TITLES`; the query is always a bound `?`. Every other raw fragment in `app/` is a constant or literal (Deduplicator `sprintf(self::NORMALIZE, ...)` over constant columns; Media `TRENDING_BLEND`; `Genre::TREE_IDS_SQL`; Series `window()` interpolates a subquery's own `toSql()` with bound values). No `orderBy($var)` with a variable column; the library sort is a whitelisted `match`. **OK.**

**Archives.** `ZipGuardTest` covers the guard itself; upload-level traversal was already tested. Added upload-level tests for too many entries, unpacking past `max_uncompressed_mb`, and a symlink entry: each is refused with "This file is not a safe archive". All passed at once: no ZipGuard bug.

**Found and fixed:** a list posted for a text field of a Fortify form (`email[]=x`) answered 500 from Fortify's own controllers (`Str::lower` on an array, `lowercase_usernames` on). `App\Http\Middleware\RejectNonStringAuthFields` (Fortify middleware, after `throttle:auth-writes`) turns any present non-string `name, email, password, password_confirmation, current_password, token, code, recovery_code` on a POST into the normal `validation.string` error. Passkey routes post `credential` and are untouched.

**`{!! !!}`**: still only the 2FA QR SVG (`R/pages/settings/⚡two-factor-setup-modal.blade.php:244`). **`$guarded`**: no model uses it.

**Validation inventory** (Step 4). No action lacked validation; every one validates, takes a typed id it re-checks, or only touches the caller's own data.

| Page or controller | Action | How it is validated |
|---|---|---|
| admin/classifications | accept, reject, remove, openChange, openAdd | typed ids, `findOrFail`, `Gate::authorize` |
| admin/classifications | change, add, save | `$code` looked up in `dewey_classes` (no match is a no-op); `$type` via `ClassificationType::tryFrom` or 422 |
| admin/content | save | `VerifyContentSource` runs `Validator::make`; `verifying` locked; row re-read from `listed()` |
| admin/content | edit, unverify | typed id + `listed()->findOrFail` |
| admin/duplicates | compare, dismiss | typed id, `pending()->findOrFail` |
| admin/duplicates | merge | winner id must be one of the pair, else 422 |
| admin/media/edit | save | `validate()` on title, description, age rating, status |
| admin/media/edit | unlock | `$field` only removes a key from `locked_fields` |
| admin/media/edit | regenerate/clear AI summary, remove | no input |
| admin/models | runNow | key must exist in `RunMlJob::PIPELINES` |
| admin/moderation | hide, dismiss, restore | typed id, `findOrFail`, Actions authorize |
| admin/providers | toggleEnabled, syncNow | `syncNow` key must be an enabled provider |
| admin/staff-picks | create, edit, toggle, delete | typed ids re-checked in a scoped query |
| admin/staff-picks | save | `SaveStaffPick` runs `Validator::make`; `storyIds` locked |
| admin/staff-picks | addStory / removeStory, moveStory | `findOrFail` through a visibility scope / typed ints on a locked list |
| assistant | send, ask / rename / addPdfText | `validate()` max length / `Validator::make` / name cleaned, text scrubbed and capped |
| assistant | archive, restore, delete | `ownChats()->findOrFail` |
| collections index, show | create, save | `validate()` |
| collections show | addItem, removeItem, reorder, delete | owner check + typed ids re-checked |
| library-controls | logProgress, saveRating, createCollection | `validate()` |
| library-controls | setStatus / toggleCollection | `ReadingStatus::tryFrom` or validation error / `$user->collections()->find` or 404 |
| library-listener | add | int or digit string, then a visibility-scoped find |
| story-reviews | save, sendReport | `validate()` (reason enum, details max); report target via `match` |
| library/upload | save / delete | `validate()` + `UploadContentSource` (type from bytes, caps, quota) / owner-checked action |
| onboarding | next, finish | `validate()` |
| search | dismissIntent, addIntentFilter, toggleGenre | must match offered chips or genres |
| library index | removeFilter | `match` over three keys |
| settings/profile, preferences, privacy, security | every save | `validate()` |
| settings/privacy | exportData | no input, cooldown limiter |
| settings/security | disable, deletePasskey | Fortify action / typed id owned by the user |
| settings/two-factor-setup | confirmTwoFactor | `#[Validate('required\|string\|size:6')]` |
| settings/deactivate | deactivateAccount | `validate()` current password |
| LibraryController | store | `$request->validate` |
| RecommendationFeedbackController | click, impressions / dismiss, undo | `$request->validate` / route-constrained id + `owned($user, id)` |
| ProgressController | `__invoke` | access gate, then `ProgressWriter` runs `Validator::make` |
| Fortify routes | all | `RejectNonStringAuthFields` + Fortify's own rules |

## Task log (updates)

| Task | Status | Commits | Notes |
|---|---|---|---|
| 1.1 | done, reviewed twice | e0fc43c, fix 189f2fb | Review found the JSON RequirePassword bypass (P1-R6) |
| 1.2 | done, reviewed | 13184dd, nits db69c85, test fix in dd73fcb | 1.2 left `AdminContentVerificationTest` red (forged locked id); fixed in dd73fcb. Lesson: run the full suite per task |
| 1.3 | done, reviewed | b2419b3, fixes db69c85 | Array-email 500 in both limiters fixed |
| 1.4 | done, reviewed | dd73fcb | No HSTS `preload` (owner's call) |
| 1.5 | done | 75d70d3 | Job not required; audits left out (Needs decision) |
| 1.6 | done | 0a24304 | Fortify array-field 500 fixed; inventory above |

**Correction (Task 1.6 review):** in the inventory, admin/classifications `change`/`add` with an unknown code is not a silent no-op: `classWithCode()` adds a `code` error ("Choose a class from the list."), nothing is written, and the dialog stays open. Also `admin/providers toggleEnabled` takes a typed id through `providers()->findOrFail`.

**Security review (Phase 1 exit), done inline by the coordinator** (the built-in `/security-review` was not used because it may start its own agents and this session is limited to two). Scope: the branch's code diff (15 files, 162 lines). No exploitable findings: limiter keys are prefixed and include the IP for email buckets, so nobody can lock someone else out of reset; reset tokens make email rotation pointless on `password.update`; the auth-field guard runs only on POST and only on Fortify routes; the `RequirePassword` subclass keeps browser behaviour; HSTS only on secure requests; the CI job has a read-only token, exposes no secrets to fork PRs, and pins the gitleaks module checksum.

## Whole-branch review (Phase 1 exit, origin/main...591a438)

No blocking findings. Checked: middleware order on Fortify routes (`web` → `throttle:auth-writes` → `RejectNonStringAuthFields` → route middleware; nothing counted twice); end-to-end password reset; passkey registration and login through the new stack; 2FA setup and challenge; verification; onboarding; deactivation; export; uploads; reader stream/progress; assistant. Reader-side Livewire writes sampled (collections, library-controls, story-reviews, assistant, upload delete, library-listener, reader page URLs): all scoped or authorized. CI `security` job: safe for fork PRs (`pull_request`, read-only token, no secrets, `--redact`); relies on the runner image's Go plus `GOTOOLCHAIN=auto` (not a required check).

Fix wave (one, per Part G): admin actions replayed over HTTP as a guest and as a reader (lock-in tests: Livewire's default persistent list already has `auth` and `can:`); PR report wording corrected (open-endpoint table: preview-file has no throttle, passkey login and static asset rows added; the demoted-admin bullet names the actions it covers).

Gate note: the first full run stalled because two `composer test` processes ended up on the same database (an earlier run survived a `pkill`); both were killed and the gate re-run in a separate worktree at 666473d. Not a code problem.

## Task 1.7: Worktrack security measures (added by the owner, 2026-11-27)

The owner asked to apply the security measures another session (Worktrack, a Supabase/Next.js app) listed, where they fit Bookflix (Laravel 13, Fortify, Postgres, Livewire). Audit first, against 9132e22:

| # | Measure | Bookflix today | Decision |
|---|---|---|---|
| 1 | Row-level security on user-owned tables | One app database role; every user-owned read and write is scoped in code (policies for Collection, ContentSource, Review; `ownChats()`, `$user->collections()`, `visibleTo()`), checked in the Phase 1 inventory | Not applicable as written (RLS needs a per-request Postgres role or session variable on every pooled connection). Needs decision if the owner wants database-level enforcement too |
| 2 | Server-side route guard that verifies the session | `auth` middleware checks the session against the server-side session store; `EnsureAccountIsActive` in the `web` group; signed-out users go to `login` | Already OK |
| 3 | One shared authenticate() on every API route, plus a source-reading test | No API routes (no `routes/api.php`); the ML service checks a bearer token | Mapped: a route-enumeration test that fails when any route outside an explicit public allow-list lacks `auth` (task 1.7a) |
| 4 | Open-redirect protection on `?next=` / return URLs | No request parameter feeds a redirect anywhere (grep); Laravel's intended URL is stored server-side in the session | Already OK |
| 5 | Credential rules in one module, enforced on the server | Fortify `lowercase_usernames` + the global `TrimStrings` middleware normalise email; `PasswordValidationRules` is the one module; production requires min 12, mixed case, letters, numbers, symbols and `uncompromised()`. No maximum: bcrypt (the default hasher, no `limit`) silently ignores everything past 72 bytes | Fix: a 72-byte maximum in the shared rules (task 1.7b). The composition rules already exceed the Worktrack list in production |
| 6 | Email confirmation on sign-up with a server-side resend limit | Fortify email verification; `verified` on reader routes; `verification.send` throttled 6/min | Already OK |
| 7 | Client-side login throttle (UX only) | Server-side `login` limiter (5/min per email + IP) with the "try again in N seconds" message | Not applied: the server limit already gives the message; a client-only layer adds JS and no protection |
| 8 | SECURITY DEFINER functions pinned and revoked | The only database function is `immutable_unaccent` (plain `language sql immutable`, not SECURITY DEFINER); account deactivation runs through an app action | Not applicable |
| 9 | No public buckets; signed URLs | Phase 1: reader files, comic pages and exports are signed and user-bound; the `local` disk is no longer served; avatars and covers are public by design | Already OK (buckets: Needs decision, Phase 1) |
| 10 | SSRF guard on user-supplied URLs | No user-supplied URL is ever fetched. The cover proxy and `FetchContentFile` only fetch `https` URLs on configured provider hosts, never follow redirects, and cap size and type; the AI and ML clients use URLs from config | Already OK (a host allow-list is stricter than IP filtering) |
| 11 | Per-user rate limits and size caps on external-fetch and AI routes | Ask: `ai-assistant` limiter; covers: `throttle:600,1` + `MAX_BYTES` + image check; outside-review refresh is debounced; Laravel's 429 carries `Retry-After` | Already OK |
| 12 | Upload size limits and magic-byte checks | Reader uploads: type from bytes, per-format caps, quota; avatars: `image` + `mimes` (content-sniffed) + `avatar_max_kb` | Already OK |
| 13 | Request-body cap (413) on JSON/text routes | `ValidatePostSize` (global) answers 413 past `post_max_size`; Livewire caps its payload at 1 MB, 50 calls, depth 10. The JSON beacon routes (reader progress, recommendation feedback) have no cap of their own | Fix: a small body cap on those routes (task 1.7c) |
| 14 | CSV formula-injection guard | No CSV export (the data export is JSON in a zip; the only CSV files are seed data read by the app) | Not applicable |
| 15 | Escape user text in generated formats | Blade escapes; reviews go through `Markdown::safe`; exports are JSON | Already OK |
| 16 | Security headers, with a test | nosniff, X-Frame-Options DENY, nonce CSP, Permissions-Policy (camera, microphone, geolocation), HSTS 1 year on https (Phase 1); `tests/Feature/Http/SecurityHeadersTest.php`. Referrer-Policy is `same-origin`, stricter than `strict-origin-when-cross-origin` and needed for hotlink-protected cover hosts | Fix: Permissions-Policy also denies `payment` and `usb`; HSTS `max-age` two years. Preload stays the owner's call (task 1.7d) |
| 17 | No raw HTML sinks with user content | `{!! !!}` only for the server-made 2FA QR SVG; the one `x-html` renders a server-escaped `<template>` (search filters) | Already OK |
| 18 | No secrets in client bundles; history scan | Phase 1 (gitleaks over 616 commits; only `VITE_APP_NAME`) | Already OK |
| 19 | A security log for auth rejections and throttling, never tokens or bodies | Nothing dedicated | Fix: a `security` log channel and `SecurityLog` helper, fed by failed sign-ins, lockouts, 429s and 403s (task 1.7e) |
| 20 | Auth-config push scripts refuse empty env vars | No such scripts in the repo | Not applicable |
| docs | `docs/SECURITY.md` | None | Fix: applied, not applicable and why, owner-side controls (task 1.7f) |

### Task 1.7 log

Commits 1e8c8c6 (route auth coverage), 771f3d8 (72-byte password max), 272ed19 (8 KB body cap on the JSON beacon routes), e684ba4 (Permissions-Policy payment/usb, HSTS 2 years), aa68e3e (security log), ee50d3b (docs/SECURITY.md). Gate at ee50d3b: 3415 tests passed.

Review: no blocking findings. Fix wave: the security log can never turn a response into a 500 (guarded write); wrong two-factor codes are logged (`failed_two_factor`); `Lockout` is never fired with Fortify's `login` limiter configured, so throttled sign-ins appear as `too_many_requests` on `login.store` (documented); SECURITY.md corrected (a failed leaked-password lookup lets sign-up and reset succeed without the check); the reader's progress sync drops a 413 instead of retrying; the route allow-list matches names against names and URIs against URIs.

Rulings: P1-R11 the security log stores a 12-hex unsalted SHA-256 prefix of the email (enough to group attempts; someone holding the log could confirm a guessed address). P1-R12 the body cap answers 404 before 413 for a missing route model (binding runs first), harmless.

Deferred to Phase 3 (privacy policy inventory): the security log keeps IP, user id and an email hash for 30 days (`LOG_SECURITY_DAYS`).

## Owner decisions on the Needs decision list (2026-11-28)

The owner answered the eight items from #42. Hosting target: **Vercel** (with Neon Postgres, per the brief).

| # | Item | Owner's answer | Action |
|---|---|---|---|
| 1 | Least-privilege Postgres role | Asked for the recommendation | Answered; no code until the owner says go. Note: row-level security (item 7) never applies to a superuser, and applies to a table's owner only with `FORCE ROW LEVEL SECURITY` |
| 2 | TrustProxies, secure session cookie | "Needed for Vercel" | Task 1.8 |
| 3 | Dependency upgrades, then audits in CI | Go | Task 1.9 |
| 4 | Private buckets, signed URLs | Asked for free, open-source options | Options given; waits on the owner's pick and on approval of `league/flysystem-aws-s3-v3` |
| 5 | HSTS `preload` | Do it | Task 1.8 |
| 6 | Sign-up limit 5/min per IP | "Agree, this is for rate limiting" | Kept as is. On Vercel the limit sees each visitor's own IP only once Task 1.8 trusts Vercel's proxy (without it every visitor shares Vercel's address) |
| 7 | Database-level row-level security | Go | Task 1.10: a design first (tables, policies, how the user id reaches Postgres through Neon's transaction-mode pooler, which paths bypass), reviewed before any code |
| 8 | Security log destination and retention | Asked for options | Options given. On Vercel only `/tmp` is writable and it does not survive the invocation, so the daily file cannot be the production destination |

### Rulings (owner decisions)

| # | Ruling | Cost if wrong |
|---|---|---|
| P1-R13 | (1.8) Trusted proxies come from `TRUSTED_PROXIES` (a comma list, or `*`); unset trusts none, which is today's behaviour. On Vercel it is `*`: a function is reachable only through Vercel's proxy, which overwrites `X-Forwarded-For` with the client's address. | On a host the app can be reached on directly, `*` would let a client fake its IP (rate limits, security log) and the https flag. |
| P1-R14 | (1.8) The session cookie is `Secure` by default when `APP_ENV=production`; `SESSION_SECURE_COOKIE` still overrides it. | A production site served over plain http would lose sessions; Vercel serves https only. |
| P1-R15 | (1.8) HSTS adds `preload` (owner, 2026-11-28). Submitting the domain at hstspreload.org stays the owner's step; it needs the apex and every subdomain on https. | Hard to undo: removal from browser lists takes months. |

### Task log (owner decisions)

| Task | Status | Commits | Notes |
|---|---|---|---|
| 1.8 Trusted proxies (Vercel), secure cookie by default, HSTS preload | pending | | |
| 1.9 Dependency upgrades; `composer audit` and `npm audit` in CI | pending | | |
| 1.10 Database row-level security | pending (design first) | | |

### Task 1.10 design audit (2026-11-28, read-only, at 3cde115)

The reviewer audited every per-user table and every path that reads across users. Findings that shape the design:
- **Tables RLS cannot scope:** `users`, `sessions`, `passkeys` and `password_reset_tokens` are read before anyone is signed in. `ratings` and published `reviews` (with their authors' `users`/`profiles` rows) are read across users on every story page. Here RLS could protect writes only.
- **Cross-user paths that need a role that bypasses RLS:**
  - admin pages (users, moderation, staff picks, duplicates merge);
  - the scheduler and commands (purge, outside reviews, LTR readiness);
  - jobs (`RecalculateMediaRating`, `SummarizeReviews`, `ExportLtrCandidates`, `Deduplicator::merge` across every user's rows);
  - the ML service, which reads interactions and recommendations and refreshes `media_popularity` concurrently;
  - the `media_popularity` refresh itself.
- **Neon's transaction pooler:** the user id can only be set inside a transaction. The choices are:
  - one transaction per request: it pins a pooled connection for the whole assistant or AI call (up to 20 s per LLM call), leaves streamed responses outside it, and keeps `LogProgress`'s row lock until the response ends;
  - re-applying `set_config(..., true)` on every transaction from a custom connection: about two extra round trips per statement outside a transaction.
- **Jobs that run `sync` inside a request** (likely on Vercel, which has no long-running worker) would run with the reader's context: aggregates see one user's rows, or writes fail.
- **Failure mode:** a missed context fails closed into silent empty results (Trending, averages, exports), not errors.
- **Tests:** the suite connects as a superuser, so RLS is invisible to it. Tests must run app queries as a restricted role.
- **Benefit:** defence in depth against a missing `where user_id` or SQL injection. The Phase 1 inventory found every per-user query already scoped in code.

Reviewer's recommendation: if done, do it only for the owner-only tables, with three roles (owner for migrations; app without BYPASSRLS; service with BYPASSRLS for admin, jobs, console and ML), the user id applied per transaction, and an isolation suite. Leave the auth tables, `ratings` reads and the catalog out, and say so in SECURITY.md.

Status: paused before any code. Scope and the roles (item 1) are back with the owner, because the audit changes the cost and benefit the owner approved against.

### Owner decisions, second round (2026-11-28)

- Item 1 (least-privilege role): **go**.
- Item 4 (private bucket): **add `league/flysystem-aws-s3-v3`** (owner-approved dependency). The provider is the recommended one, Supabase Storage (open source, free plan, S3 API).
- Item 8 (security log): **a centralized repository off the host**.
- Item 7 (row-level security): the owner has not picked between narrow RLS now and RLS later. It stays paused, read as "app login now, RLS later" until the owner says otherwise.

| # | Ruling | Cost if wrong |
|---|---|---|
| P1-R16 | (1.11) A committed SQL script creates the app role `bookflix_app` with plain SQL. Neon adds roles made in its Console or API to `neon_superuser`, so the Console is not used for this role. The role gets: `CONNECT`; `USAGE` on schema `public`; `SELECT, INSERT, UPDATE, DELETE` on every table; `USAGE, SELECT` on sequences; default privileges for tables the owner creates later; and `MAINTAIN` on `media_popularity`, so the refresh works without ownership (Postgres 17+). No DDL. The password is set by the owner in Neon's SQL editor and never written to the repo. Migrations run as the owner on Neon's direct (unpooled) host through a `pgsql_owner` connection: `php artisan migrate --database=pgsql_owner`. | A migration that needs a new right, e.g. an extension, fails loudly under the app role, not silently. |
| P1-R17 | (1.12) Supabase Storage through its S3 API (custom endpoint, path-style). Reader files, comic pages and exports live on a configurable disk: `local` by default, the private bucket in production. After the existing authorization check, the signed route redirects to a short-lived presigned URL when the disk can issue one. Vercel caps a function's non-streamed response at 4.5 MB, so large files cannot be passed through the app. The CSP allows the bucket's origin only when a bucket is configured. Uploads over 4.5 MB on Vercel need direct-to-bucket uploads; that is configured and documented, but it cannot be checked against a live Supabase project from here. | A presigned link works for its whole lifetime once issued: keep it short (5 minutes). |
| P1-R18 | (1.13) Security events go off the host to a Loki push endpoint: Grafana Cloud's free plan (Loki is open source; 50 GB/month, 14-day retention), or a self-hosted Loki later with the same settings. Delivery is batched per request, has a short timeout, and is never fatal. A copy goes to stderr, which shows in Vercel's runtime logs. The daily file stays for local development. Credentials live in env only. No new package: a small Monolog handler uses Laravel's HTTP client. | 14-day retention on the free plan; longer retention means a paid plan or a self-hosted Loki. |

Queue: 1.9 (running) → 1.11 database role → 1.12 private bucket → 1.13 off-host security log. Each gets a review, and the phase-exit gates run again before #42 is marked ready.

### Task log (owner decisions, 2026-11-28 to 2026-12-03)

| Task | Status | Commits | Notes |
|---|---|---|---|
| 1.8 Trusted proxies, secure cookie default, HSTS preload | done, reviewed | da5c3e7, 3b18881 (fix) | Review found reset-link host poisoning through a trusted `X-Forwarded-Host`; only For/Proto/Port are trusted now |
| 1.9 Dependency upgrades, audits in CI | done, reviewed | 38300cf, 7538c02 (fix) | composer and npm audits clean; review found a failing audit skipped the secret scan; the three checks are now independent |
| 1.11 Least-privilege app role | done | 7a029d0 | `ALTER ROLE ... NOSUPERUSER` removed before commit (Neon's owner is not a superuser); DB_OWNER_URL needed when DB_URL is used |
| 1.12 Private bucket (Supabase over S3) | done | 01b95ce | Presigned 5-minute links after every existing check; comic pages still streamed (an entry inside a zip); needs a live Supabase check: S3 writes with `ACL: private`, response-header overrides, CORS (expose `Content-Range`), direct uploads |
| 1.13 Security log to Loki | done | 314e849 | One push per request after the response; stderr copy; never fatal |
| 1.10 Row-level security | paused | — | Audit recorded above; waits on the owner's choice |

From 2026-12-03 the owner asked for no subagents: the coordinator implements and reviews directly. A CI test failure in 2dbde5a's parent (a zip built twice across a 2-second boundary) was fixed in 2dbde5a.

### Owner decisions, third round (2026-12-03)

- Item 7 (row-level security): **later**. Not built in this phase; the design audit above is the starting point when it is picked up (it also depends on where background jobs run on Vercel).
- The live checks (role script, bucket, log shipping): run against local stand-ins on the development server (owner request); results go here when done. HSTS preload submission needs a public domain and stays the owner's step.

### Live checks on the local server (2026-12-03, owner request)

Run against local stand-ins. The real services (Neon, Supabase, Grafana Cloud) were not reachable from the sandbox.
- **App role (Neon-like):**
  - Setup: a non-superuser owner (`LOGIN CREATEROLE CREATEDB`) owns a fresh database.
  - All migrations ran as it through `pgsql_owner`. Only `vector` needed a superuser locally: pgvector is not a trusted extension here, while Neon lets its owner create it.
  - `database/sql/app-role.sql` ran as that owner twice without error, and the owner could set `bookflix_app`'s password.
  - Running as `bookflix_app`: reader and admin pages answered 200 (home, discover, search, library, settings, history, admin dashboard, users, media, reports, models). A library add wrote a row and showed on the library page. `REFRESH MATERIALIZED VIEW CONCURRENTLY media_popularity` worked. `CREATE TABLE` and `DELETE FROM migrations` were refused.
- **Bucket (S3 API, local S3 server with CORS):**
  - Setup: a local S3 server (moto) with the documented CORS rules (the site's origin, `Range` allowed, `Content-Range` exposed).
  - EPUB: a 302 from `reader/stream/{id}` to a presigned bucket URL, then 200, and the book rendered.
  - PDF: the same 302, then a cross-origin range request answered 206 with a readable `Content-Range`, and the page rendered.
  - Comic: pages were served by the app from the archive in the bucket.
  - Policy and access: the reader page's `connect-src` included the bucket origin. A guest, unsigned or with a forged signature, got a redirect to sign-in and no bucket URL.
  - Not covered (cannot be checked locally): Supabase-specific behaviour, and direct-to-bucket Livewire uploads.
- **Security log (Loki):**
  - Setup: a local receiver standing in for Loki's push API.
  - A failed sign-in and a reader's 403 on `/admin` each arrived as one push: basic auth, labels `app/channel/env/event/level`, 19-digit timestamps, and lines carrying route, method, IP, user id and the email hash. No email, password or token was in any body. Each event also went to stderr.
  - With the receiver stopped, the same two requests behaved exactly as before (the sign-in error shown; 403), with one `ConnectionException` note in the error log and no token in the output.
- **HSTS preload:** needs a public domain; the submission stays the owner's step.
