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
- **P3-R16 A crisis message skips the hourly limit and is always saved.** The check runs before `withinLimit`, so it neither counts nor is refused; the exchange is saved even past the limit or the length cap (an over-long message is saved cut to 2,000 characters), so the reader can find the helplines again. *Cost if wrong:* a reader could write past the limit by repeating crisis phrases into their own chat; each row is bounded by the length cap and the Livewire request limits. Accepted.
- **P3-R17 The page lets a crisis message past its length check, and does not name the chat after it** (revises P3-R7). `send()` asks `SafetyCheck` before its `max:2000` validation, and a chat started by a crisis message is titled "New chat", so the words do not show in History on a shared screen. *Cost:* low.
- **P3-R18 The export wording matches the export job.** The plan's "puts everything Bookflix holds about you" was not true: `ExportUserData` writes 12 files (no sessions, passkeys, recommendations or AI counts). The policy and the Settings card now list exactly what it writes, and `LegalPagesTest` fails when the job's file list changes. *Cost:* low.
- **P3-R19 The deactivate dialog fits a phone (pre-existing bug, found in the before screenshots).** Its two buttons could not wrap, so the dialog was 391px wide on a 375px screen. The row now wraps; `tests/Browser/LegalPagesTest.php` checks 320 and 375 (proved failing before the fix). *Cost:* none.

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

## Crisis resources (Task 3.7)

Each entry was read from the service's own page on 2026-12-03, with `curl` (the text extracted from the HTML), never from memory. `crisis_resources_reviewed_at` is `2026-12-03`.

| Region | Service | Contact as published | Page read |
|---|---|---|---|
| US | 988 Suicide & Crisis Lifeline | Call or text 988 ("Call Text Chat"; title "the national mental health hotline: 988") | https://988lifeline.org/ |
| CA | 9-8-8: Suicide Crisis Helpline | "Call or Text 9-8-8" | https://988.ca/ |
| GB | Samaritans | "call us any time, from any phone for FREE. Call 116 123" | https://www.samaritans.org/how-we-can-help/contact-samaritan/ |
| IE | Samaritans | same page: `samaritans.org/ireland/how-we-can-help/contact-samaritan/` redirects to it; Samaritans Ireland is a registered charity named on it | same |
| AU | Lifeline Australia | "Call us 13 11 14", "Text us 0477 13 11 14" | https://www.lifeline.org.au/ |
| NZ | 1737 | "Call or text 1737 for brief emotional support" | https://1737.org.nz/ |
| default | Find A Helpline (a public service by ThroughLine; "verified helplines in 175+ countries") | Find a helpline in your country | https://findahelpline.com/ (IASP's crisis centres page, https://www.iasp.info/crisis-centres-helplines/, points to it) |

Regions left out: every other region falls back to `default`. None was tried and failed; the list is the plan's starting set. `TODO(owner)`: review the list and the date before launch.

## Deferred and Needs decision

- **Q1 purge** and **Q3 operator, contact, hosting, jurisdiction**: defaults applied (Owner answers).
- **Erasure on request (GDPR, CCPA):** not built. Deactivation plus the 30-day purge deletes the account, but `search_queries` and `ai_usage` rows stay without the account link, and there is no way to erase on request before the window ends. Needs the owner's go-ahead.
- **Retention for `search_queries`, `ai_usage`, `user_interactions`, `reading_history`:** no job (P3-R11). The policy says so.
- **Server log retention:** the policy describes the error and security logs without a period; how long the host keeps them is `TODO(owner)`.
- **Search box and self-harm:** only Ask is assessed (the plan's scope). A crisis phrase typed into Search goes to the search parser, and to the AI query parser when AI is on. Needs decision: show the same helplines on the search page.
- **Acceptance wording on sign-up** (P3-R9), **counsel review of the terms**, **reactivation by email** (P3-R10): `TODO(owner)`.
- **Followed series (Phase 9) and the help page link (Phase 7):** markers left in `legal/sections/uploads.blade.php`.

## TODO(owner) left in the code

| Where | What |
|---|---|
| `legal/sections/third-parties.blade.php` | hosting and database provider (`BOOKFLIX_LEGAL_HOSTING`) |
| `legal/sections/uploads.blade.php`, `terms.blade.php` (copyright) | takedown contact address (`BOOKFLIX_LEGAL_CONTACT_EMAIL`) |
| `legal/sections/contact.blade.php`, `terms.blade.php` (contact) | operator name and contact address |
| `terms.blade.php` | governing law and jurisdiction; counsel review of warranty and liability wording |
| `legal/sections/rights.blade.php` | how erasure requests are handled |
| `legal/sections/deactivation.blade.php` | confirm reactivation by email within the window |
| `legal/sections/collected.blade.php` | how long the host keeps server logs |
| `pages/auth/register.blade.php` | acceptance wording, if counsel wants one |
| `config/bookflix.php` (`crisis_resources`) | review the list and the date before launch |

## Task log

| Task | Commits | Notes |
|---|---|---|
| 3.1 Inventory, legal config, guard | `c887867` | 12 inventory groups; admin action links are their own group (P3-R13). |
| 3.2 Third parties, What we send | `d1199b5` | `ThirdParties::all()` adds the security log service (P3-R12) and failover mailers; Settings renders the shared partial. |
| 3.3 Privacy and terms pages | `ed57fcc` | `x-legal.page` and `x-legal.section` components; retention figures read from config. |
| 3.4 Links | `e4661f6` | Footer Legal column, register line (no "you agree"), Settings Privacy (Personalization card and export card, not the heading: its description is a plain string), FAQ privacy answer. Export wording corrected (P3-R18). |
| 3.5 Deactivation | `d23713a` | Section filled from the purge; dialog link; dialog overflow fix (P3-R19). |
| 3.6 SafetyCheck | `b7b2fca` | 9 first-person patterns; 17 crisis and 18 non-crisis dataset rows. |
| 3.7 Crisis reply | `76db612` | Runs first in `answer()`; saved as `mode = 'safety'`, links in the page, no Search nudge, chat titled "New chat" (P3-R16, P3-R17). |

## Phase exit

- `composer test` on `bookflix_test_main`: Pint and PHPStan clean; 3,596 passed, 3 failed, all in `RouteAuthCoverageTest` (the Phase 1 guard: `/privacy` and `/terms` are public and were not on its list). Listed with their reasons; the file passes (4).
- Browser: `LandingTest` 46, `PrivacyPageTest` 5, `AssistantTest` 10, `LegalPagesTest` 4, `NoHorizontalScrollTest` rows for `/privacy` and `/terms` 2: all pass.
- Self-review: the crisis check is the first branch of `AssistantRunner::answer()` and the only other caller is the page's length gate (`grep -rn "assess(" app resources/views`); the reply's links are built from escaped text and match `https://` only; no real name, email or phone number in the diff besides the crisis services' published contacts.

## Follow-up: Philippine law and the contact address (2026-12-03, after #44 merged)

Owner, 2026-12-03: "Apply Philippine Laws, I do not have time to consult a lawyer. bookflixadmin@gmail.com is the contact email." Branch `mp2-phase-3-ph-law` from `main`.

- **P3-R20 The contact address is the default in config.** `bookflix.legal.contact_email` falls back to `bookflixadmin@gmail.com` when `BOOKFLIX_LEGAL_CONTACT_EMAIL` is unset or empty, so every deployment shows it without a host setting; the env value still overrides it. Operator name and hosting provider stay unset (not given). *Cost:* the Phase 3 test that the contact defaults to null now expects this address.
- **P3-R21 Philippine law, no counsel review (owner's call).** The terms are governed by the laws of the Republic of the Philippines, disputes go to the proper courts of the Philippines (no city named: none was given), and the liability limit excludes fraud, bad faith and gross negligence (Civil Code: fraud and gross negligence cannot be waived). Copyright cites the Intellectual Property Code (RA 8293). The policy follows the Data Privacy Act of 2012 (RA 10173): the section 12 reasons for using data (new `basis` section), no sensitive personal information asked for (section 13), data handled abroad stays Bookflix's responsibility (section 21), the rights of sections 16 to 18 each with how to use them in Bookflix, heirs and assigns (section 17), a complaint to the National Privacy Commission after writing to Bookflix first, and breach notice to readers and the Commission within 72 hours (NPC Circular 16-03), in a new `security` section that states only what the code does. The "counsel review" `TODO(owner)` comments are removed. *Cost:* the pages are not checked by a lawyer; the report says so once.
- **P3-R22 Age: 18, or a parent's or guardian's permission.** The age of majority in the Philippines is 18, and Settings already asks a reader to confirm 18 or older before mature titles show, so the terms and the policy say the same; no age gate is added to sign-up. *Cost:* none in code.
- **P3-R23 Sign-up says "By creating an account, you agree to the Terms of Use".** Replaces P3-R9's link-only line. The Privacy Policy is linked as information only, so no privacy consent is bundled with signing up (consent under the Data Privacy Act must be specific to its purpose); `LegalLinksTest` checks that no "consent" or "agree to the Privacy Policy" wording appears.

`TODO(owner)` after this follow-up: resolved are the contact and takedown address, governing law and jurisdiction, counsel review, erasure handling (by email, by hand, stated in the policy) and acceptance wording. Still open: operator name (`BOOKFLIX_LEGAL_OPERATOR`), hosting provider (`BOOKFLIX_LEGAL_HOSTING`), server log retention, reactivation by email, and the crisis list review. Not in the code but required by the Data Privacy Act: the operator names a data protection officer (the contact address stands in until then), and registers with the NPC only if Bookflix reaches the Commission's thresholds (NPC Circular 2022-04).

### Data rules (owner, 2026-12-03: "apply appropriate proper data rules. Notice for permanently deleting the account at the 29th day and chat history can be erased for cleaning old data (Archive first, the delete later.)")

- **P3-R24 Day-29 notice, and the purge waits for it.** `bookflix:send-deletion-notices` (daily) emails each account deactivated at least `deactivated_retention_days - deletion_notice_days` (30 - 1) days ago that has had no notice since it was deactivated (`users.deletion_notice_sent_at`, new column; a notice older than `deactivated_at` belongs to an earlier deactivation and does not count). The email (`AccountDeletionNotice`) gives the deactivation date, the deletion date, what goes, and how to keep the account (write to the contact address, P3-R10). The purge now deletes an account only once its notice for this deactivation is at least 12 hours old (`SendDeletionNotices::NOTICE_HOURS`), so no account is deleted without the email, and a failed email (reported, not marked sent) holds the purge until a later run sends it. Accounts deactivated before this ships get their notice on the first run and are deleted a day later. *Cost:* the purge tests set `deletion_notice_sent_at` (9 call sites); deletion can run up to a day after day 30.
- **P3-R25 Ask chats: archive first, delete later.** `bookflix:prune-chats` (daily) archives a chat not touched for `chat_archive_days` (90; `updated_at`, which a message, rename or restore moves), and deletes a chat archived more than `chat_delete_days` (30) ago, whether the reader or the rule archived it, with its messages (foreign key cascade). Restoring clears `archived_at` and moves `updated_at`, so the chat starts over. The Archived list says so, with both numbers. *Cost:* a chat a reader archived to keep is deleted 30 days later; the list tells them.
- **P3-R26 The logs that only aged now have an end.** `model:prune` (daily, already scheduled) deletes `search_queries` after `search_days` (90; only the export reads them), `ai_usage` after `ai_usage_days` (90; the daily cap reads only today), and `user_interactions` after `interaction_days` (365; recommendations and popularity learn from the last year, the ranker's labels read 90 days). `reading_progress` and `reading_history` stay with the account: they are the reader's own history, shown to them. Supersedes P3-R11's "no job". *Cost:* popularity and the item-cf/ALS training see one year of activity instead of all of it.

The policy (What Bookflix keeps, Deactivating your account, Your rights) and the deactivate dialog read the same config values. Still open: server log retention (host), and the 12 inventory groups' `tables` guard is unchanged (no new table).
