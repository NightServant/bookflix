# Masterplan 2, Phase 3 ledger: Legal and compliance

Append-only. Plan: `mp2-phase-3-legal.md`. Branch `mp2-phase-3-legal` from `main` at `84d960a` (Phases 1 and 2 merged).

## Baseline re-check (2026-12-03)

| Check | Result |
|---|---|
| `main` tip | `84d960a` (the plan was written at `08bf8ec`; Phases 1 and 2 landed since). |
| `route:list --path=terms` | empty. `--path=privacy` shows only `settings/privacy` (`privacy.edit`); no `/privacy`. |
| `deactivated_retention_days` | `config/bookflix.php:216`, `PurgeDeactivatedAccounts:24`, deactivate modal and form only. |
| Schedule (`routes/console.php`) | purge daily, prune-covers weekly, prune-exports daily, prune-uploads hourly, `model:prune` daily. As planned. |
| Footer and register | no Privacy or Terms link; `app/Ai/Safety` and `resources/views/legal` absent. |
| `AssistantRunner::answer()` | starts with the empty-message check, then `withinLimit`, length, `ProhibitedContent`. As planned. |
| CSP fonts | `font-src 'self' data:` locked in `tests/Feature/CspTest.php` (P3-R1 holds). |
| `SearchLogger` | `user_id` is nulled when Personalization is off; the row is still written (P3-R11 holds). |
| New since the plan | Phase 1 added a security log shipped to Loki (`logging.channels.security.url`) and an optional S3-compatible bucket (`s3` disk). Both are third parties when configured: ruling P3-R12. |

## Owner answers

| Question | Answer |
|---|---|
| Q1 deactivation purge (keep the 30-day hard delete, or keep deactivated accounts?) | Not asked: the owner asked for Phase 3 to be started and finished in one run (2026-12-03). Default applied: **no change**, the 30-day purge stays. Listed as Needs decision in the report. |
| Q3 operator name, contact and takedown address, hosting provider, jurisdiction | Not asked, same reason. Default: **`TODO(owner)`**. The values are env settings (`BOOKFLIX_LEGAL_OPERATOR`, `BOOKFLIX_LEGAL_CONTACT_EMAIL`, `BOOKFLIX_LEGAL_HOSTING`), so an answer needs no code change; jurisdiction stays a `TODO(owner)` comment in the terms. |

## Data inventory (from the code, 2026-12-03)

### 1. Personal data tables

Every table with a foreign key to `users` (queried from `information_schema` on `bookflix_test`), plus `users`, `sessions`, `password_reset_tokens`.

| Table | Columns of note | On purge |
|---|---|---|
| `users` | name, email, password hash, two-factor secret and recovery codes, `is_admin`, `deactivated_at` | deleted |
| `password_reset_tokens` | email, hashed token | expires (60 min); not tied by key |
| `sessions` | `user_id`, IP address, user agent, payload | `SESSION_LIFETIME` 120 min; deleted at deactivation |
| `passkeys` | public key, name | cascade |
| `profiles` | avatar path, bio, headline, languages, reading length, Personalization and AI flags, `show_mature`, `adult_confirmed_at`, `onboarded_at` | cascade |
| `user_preferences` | genre and theme likes | cascade |
| `user_library`, `collections` (+ `collection_items` via collections), `ratings` | shelves, lists, scores | cascade |
| `reading_progress`, `reading_history` | position, sessions with seconds and percent | cascade |
| `user_interactions` | views, opens, saves (written only with Personalization on) | cascade |
| `recommendations` (+ `recommendation_events` via recommendations), `ltr_candidates`, `ltr_scores` | suggestions and their training rows | cascade; `model:prune` after `bookflix.recommendations.retention_days` (90) |
| `reviews`, `reports` (`reporter_id`) | review text, report reason | cascade |
| `assistant_conversations` (+ `assistant_messages`) | chat title, message text, mode, attachment file names (not contents) | cascade |
| `content_sources` (`owner_user_id`) | the reader's uploaded books | the purge deletes each upload and its file first |
| `search_queries` | query text, normalized text, filters, keyed session hash | kept, `user_id` set null; `user_id` already null when Personalization is off |
| `ai_usage` | feature, model, token counts (no text) | kept, `user_id` set null |
| Admin-only links: `content_sources.verified_by`, `duplicate_candidates.resolved_by`, `external_reviews.hidden_by`, `media_dewey_classes.reviewed_by`, `reports.handled_by` | which admin account did a catalog or moderation action | set null |

### 2. Files

| Where | What | Kept |
|---|---|---|
| `bookflix.avatar_disk` (default `public`) | avatar image; readable by anyone with the URL | until replaced or purged |
| `bookflix.reader.disk` (private) | uploaded books; reached through signed links (10 min) or presigned bucket links (`storage.link_minutes`, 5 min) | until deleted or purged |
| `bookflix.exports.disk` (private) | export zip; link valid `link_hours` (24) | `retention_days` (7) |
| Livewire temporary uploads | Ask attachments and uploads in flight | pruned after 1 hour; only file names saved |
| `covers/` cache | provider cover images | not personal |

### 3. Logs, caches, cookies, device storage

- `storage/logs/laravel.log` (`LOG_STACK=single`, `LOG_LEVEL=debug`): exceptions can contain an email address.
- Security log (Phase 1): sign-in failures, lockouts, admin actions, with IP; local `security.log` for `LOG_SECURITY_DAYS` (30), or stderr plus Loki in production.
- `bookflix.ai.log_payloads` (false): when on, prompts are written to the log.
- Rate-limiter keys in the cache (IP, email, user id), short-lived.
- Cookies: `laravel_session`, `XSRF-TOKEN`, `remember_web_*` (only with Remember me).
- `localStorage`: `flux.appearance` (theme), `bookflix.reader.settings` and `bookflix.reader.comic.*` (reader settings, comic direction per story).

### 4. Retention jobs (`routes/console.php`)

`bookflix:purge-deactivated-accounts` daily (`deactivated_retention_days`, 30), `bookflix:prune-exports` daily (7 days), `bookflix:prune-uploads` hourly (temporary files, 1 hour), `bookflix:prune-covers` weekly, `model:prune` daily (recommendations, 90 days). **No job** for `search_queries`, `ai_usage`, `user_interactions`, `reading_history` (P3-R11).

### 5. Third parties

| Party | When | Hosts from | Data |
|---|---|---|---|
| AI service | `bookflix.ai.enabled` and configured | host of `bookflix.ai.base_url` | `bookflix.legal.ai_sends`; never name or email |
| Mail | `mail.default` not `log` or `array` | `mail.mailers.smtp.host`, else mailer name | email address and the mail (verify, reset, export ready) |
| Object storage | a private disk (reader, exports, avatar) has driver `s3` | that disk's `endpoint` | uploaded books, exports, avatars |
| Security log service (P3-R12) | security channel driver `custom` with `url` set | host of `logging.channels.security.url` | security events with IP and account id |
| ML service | always listed (self-hosted) | host of `services.ml.url` | reads the same database; search words for embeddings |
| Catalog sources | providers with a class | `bookflix.providers.*.allowed_hosts` | none from readers (server jobs) |
| Cover images | providers with a class | same hosts | the reader's browser loads covers from them (IP, user agent) unless served by Bookflix |
| Fonts | none | self-hosted at build (P3-R1) | none |
| Analytics, error tracking, CDN | none in the repo | none | none |
| Hosting and database | `BOOKFLIX_LEGAL_HOSTING` | `TODO(owner)` | everything above |

## Rulings

P3-R1 to P3-R11 as in the plan. Added:

- **P3-R12 The security log service is a third party.** Phase 1 ships security events (with IP) to Loki when `LOG_SECURITY_LOKI_URL` is set. `ThirdParties::all()` lists it by that host, only while the channel driver is `custom` and the URL is set. *Cost if wrong:* low; leaving it out would be an undisclosed processor.
- **P3-R13 Admin action links are their own inventory group.** Four catalog tables and `reports.handled_by` point at the acting admin account; the guard test needs them listed, and the policy says only admins have them. *Cost:* low.
- **P3-R14 Owner questions not asked; defaults applied** (see Owner answers). *Cost:* none in code; the answers go into env values.
- **P3-R15 Translation of config text.** Config strings are English source text, translated in the views with `__()` (config is cached and cannot call the translator). *Cost:* low.

## Conflict scan

| Pair | Shared file or interface | Resolution |
|---|---|---|
| 3.1 and 3.3 | `bookflix.legal.collected` | 3.3 only reads it. |
| 3.2 and 3.3 | `ThirdParties::all()`, `ai-what-we-send` partial | 3.3 renders both; no copy of the list in the page. |
| 3.2 and 3.4 | Settings privacy page | 3.2 replaces the list (lines 192-200), 3.4 adds links in the heading and export card. Different lines. |
| 3.3 and 3.5 | `legal/sections/deactivation.blade.php` | 3.3 creates a stub with the anchor, 3.5 fills it. |
| 3.3 and 3.7 | `legal/sections/ai.blade.php` | 3.7 adds one sentence. |
| 3.6 and 3.7 | `SafetyCheck` | 3.7 consumes it unchanged. |
| 3.7 alone | `AssistantRunner` constructor | fourth argument autowired; existing tests construct it through the container. |

## Task log

| Task | Commits | Notes |
|---|---|---|
