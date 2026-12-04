# Masterplan 2, Phase 6 ledger: pages, SEO and trust

Plan: `mp2-phase-6-pages-seo.md`. Branch `mp2-phase-6-pages-seo`, stacked on Phase 5 (`mp2-phase-5-admin`, PR #47, at 302dbce). Append-only.

## Baseline re-check (2026-12-04, on 302dbce)

| Check | Result |
|---|---|
| Forms (`wire:submit`, `<form action>`) | Re-derived against Phases 4 and 5 (table below). Removed since the plan: `updatePassword` (Phase 4, P4-R20: no change-password section); the privacy forms `updatePrivacy`, `updateAi` and `updateMature` are now switches that save on change (`wire:model.live`, Phase 4). Added: `signOutOtherSessions` (Settings, Security) and `updateName` (admin settings, Phase 5). |
| Raw output | `{!!` appears twice in `resources/views` (the two-factor QR code and the assistant's rendered reply), both from before this phase. Phase 6 adds none: the breadcrumb JSON-LD uses `@json` with `JSON_HEX_*`. |
| Breadcrumb contracts | `ExploreTest` and `StoryPageTest` require the story's class as the `aria-current` crumb; kept (P6-R10). |
| Browser server in-process | Confirmed: `FormErrorsTest` makes Livewire actions throw through `Livewire\on('call')` registered in the test, and the browser's requests hit it (P6-R8). |
| `admin_navigation` | Phase 5's groups and tabs; `AdminTrail` reads the tabs' `route` and `active` keys. |

## Owner answers

- (2026-12-04, on PR #47) "After these changes, start and finish phase 6". The phase ran in one go after the four Phase 5 changes; no question was put to the owner, so the defaults below apply and the open items are listed as Needs decision.
- Story pages are public (D2-25, the plan's owner decision): P6-R5.

## Rulings

P6-R1 to P6-R13 are in the plan and hold as written. Added while building:

- **P6-R14 A guest sees reviews under a neutral name.** Every profile is private (P10-R3) and the story page is now public, so a guest sees "A Bookflix reader" with a plain icon and no headline; a signed-in reader still sees names. *Cost:* a guest cannot tell two reviewers apart; low.
- **P6-R15 The guest header.** On the public story page a guest gets the logo (to the landing page) and Sign in and Get started, with no reader navigation, search, account menu or bottom bar; those read the signed-in user. *Cost:* none.
- **P6-R16 Guest links into sign-in-only pages are allowed from story pages.** The story page keeps its links to the series, its shelf and searches, which stay behind sign-in; for a guest they lead to sign-in. Phase 2's link crawler allows such a bounce only when the link was found on a `/stories/` page, and a probe test proves the rule still catches a link that must never be shown. *Cost:* a guest who follows one meets sign-in; making series and shelves public is a separate owner decision.
- **P6-R17 Admin trails only under a tab.** A top-level admin page has no way back (Phase 5, A6), and the sidebar already says where it is; only a page under a tab (a record's edit page, a model comparison) gets a trail of the tab, then this page. It replaces those pages' back button. *Cost:* none.
- **P6-R18 The Livewire server-error browser test covers seven forms, not every L row.** The hook is global (P6-R7) and no form has code of its own for it, so `FormErrorsTest` drives one form from each area (Settings profile, reading profile and preferences; a new collection; a review on the story page; the admin name; media edit), plus 403, 429 and 419. *Cost:* a form that one day handled its own errors would not be caught here; low.
- **P6-R19 The no-JS Add to Library confirms with a toast, and the app layout repeats it without scripts.** It was silent: it answered with a `status` and a `media_id` error that no reader page showed. `LibraryController` now flashes `toast` (the key the layout already shows as a toast), and the app layout prints a toast or a form error in a `<noscript>` line at the top of the page. *Cost:* none.

## Notes from the analysis

- Plain-form tests read the error message from the stored session before following the redirect: `assertSessionHasErrors` starts the session and leaves the bag as an object, which the JSON session (`session.serialization = json`) then reads back empty on the next test request. A browser never sees this.
- The factory's two-factor secret is too short for a real code check, so the plain-form tests generate one at run time (no key is written down).
- A crafted non-boolean for a Settings switch cannot reach the database: the properties are typed `bool`, so text becomes true or false before any rule runs and an array is refused (`LivewireFormsTest`).
- A hotlinked cover keeps no `srcset` (P6-R6); only covers the proxy already stores get the 160, 320 and 480 WebP widths.

## Tasks

| Task | Commit | Status |
|---|---|---|
| 6.0 Public story pages | `127ce6e` | DONE: route outside the auth group with `reader` and `throttle:story-guest` (120 a minute per address for guests); guest header, CTA, gate and review names; nothing recorded or queued for a guest; every write action on the page checks its caller. `PublicStoryPageTest` (28 tests). |
| 6.1 Titles and descriptions | `f547d50` | DONE: "{Page} \| Bookflix", `MetaDescription`, `bookflix.seo` map, story, series, shelf and collection descriptions. |
| 6.2 Share card, manifest, robots | `a0f8852` | DONE: `og-image.png` (1200 by 630, from `resources/images/og-image.svg`), Twitter card, `site.webmanifest`, 192 and 512 icons, `robots.txt` rules. |
| 6.0 fix | `95f5994` | DONE: a guest on a mature story's gate is offered sign-in, not settings. |
| 6.3 Error pages | `e9c3a00` | DONE: 403, 404 (search and popular shelves), 419, 429 (Retry-After), 500, 503 on one guest-neutral layout. |
| 6.4 Breadcrumbs | `ff9a5c7` | DONE: `<x-breadcrumbs>` with BreadcrumbList JSON-LD on story, series, shelf and admin pages (P6-R10, P6-R17). |
| 6.5 Internal links | `8b7b8d6` | DONE: story and series pages link to their shelf; crawler allowance P6-R16. |
| 6.6 Cover alt, WebP, srcset | `bab9358` | DONE: `Media::coverAlt`, `coverSrcset`, `?w=` widths in `CoverController`, `srcset` and `sizes` on the cover tile. |
| 6.7 Livewire form errors | `b1444db` | DONE: `request-errors.js` (403, 429, network and server sentences; 419 left to Livewire), `FormErrorsTest` (10 cases). |
| 6.8 Form states | `4721019` | DONE: `PlainFormsTest`, `LivewireFormsTest`; the silent no-JS add fixed (P6-R19). |
| Exit: Phase 5's last owner changes | `ca11d32` | Merge of #47's `f058303` and `e521761` (P5-R40, P5-R41: larger figures, dropdowns on the toolbar's first row). Clean merge. |
| Exit: limiter paragraph | `f9fbc36` | `story-guest` gets its own comment paragraph in `AppServiceProvider`, apart from the reader limiters. |
| Exit: story tab test | `8ba14eb` | `StoryPageTest` named the Overview panel by its first heading, "Genres"; since 6.5 it opens on "Shelved In". Found by the browser run below. |

## Form table

S = plain POST, L = Livewire action. Each state names the test that proves it.

| # | Form | Invalid submission | Server error | Success |
|---|---|---|---|---|
| S1 | `login.store` | `PlainFormsTest` "sign in"; `AuthenticationTest` "users can not authenticate with invalid password" | `PlainFormsTest` | `AuthenticationTest` "users can authenticate using the login screen" |
| S2 | `register.store` | `PlainFormsTest` "register" | `PlainFormsTest` | `RegistrationTest` "new users can register" |
| S3 | `password.email` | `PlainFormsTest` "forgot password" | `PlainFormsTest` | `PlainFormsTest` "asking for a reset link shows that it was sent" |
| S4 | `password.update` | `PlainFormsTest` "reset password" (an expired link) | `PlainFormsTest` | `PlainFormsTest` "a new password lands on sign in with a line that says it worked"; `PasswordResetTest` |
| S5 | `password.confirm.store` | `PlainFormsTest` "confirm password" | `PlainFormsTest` | `PlainFormsTest` "confirming the password goes on to the page that asked for it" |
| S6 | `two-factor.login.store` | `PlainFormsTest` "two-factor code", "two-factor recovery code" | `PlainFormsTest` | `PlainFormsTest` "a recovery code finishes signing in" |
| S7 | `verification.send` | Not applicable (no field) | `PlainFormsTest` | `PlainFormsTest` "resending the verification email says a new link is on its way" |
| S8 | `library.store` (no-JS add) | `PlainFormsTest` "add to library"; `LibraryRouteTest` | `PlainFormsTest` | `PlainFormsTest` "adding a story without scripts comes back with a line that names it" (was silent, P6-R19) |
| L1 | review `save` | `LivewireFormsTest` "review"; `StoryReviewsTest` | `FormErrorsTest` "review" | `LivewireFormsTest` "Review posted." |
| L2 | `sendReport` | `LivewireFormsTest` "story report"; `StoryReviewsTest` | the global hook (P6-R18) | `LivewireFormsTest` "Thanks. A moderator will look at it." |
| L3 | `logProgress` | `LivewireFormsTest` "reading progress"; `ReadingProgressTest` | the global hook | `LivewireFormsTest` "Progress saved" |
| L4 | `createCollection` (story page) | `LivewireFormsTest`; `LibraryControlsTest` | the global hook | `LivewireFormsTest` "was added to" |
| L5 | assistant `send` | `LivewireFormsTest` "assistant message"; `AssistantPageTest` "a message over 2,000 characters is refused" | the global hook | `AssistantPageTest` "a first message creates the chat and sends the reader to its page" |
| L6 | `deactivateAccount` | `DeactivateAccountTest` "correct password is required to deactivate" | the global hook | `DeactivateAccountTest` "user can deactivate their account" (redirect `/`) |
| L7 | `signOutOtherSessions` | `ActiveSessionsTest` "a wrong password changes nothing and shows the error" | the global hook | `ActiveSessionsTest` "signing out other sessions keeps this one…" ("Signed out of 2 other sessions.") |
| L8 | `updateProfileInformation` | `LivewireFormsTest` "profile" | `FormErrorsTest` "profile information" | `LivewireFormsTest` "Profile updated." |
| L9 | `updateReadingProfile` | `LivewireFormsTest` "reading profile"; `ReadingProfileTest` | `FormErrorsTest` "reading profile" | `LivewireFormsTest` "Reading profile updated." |
| L10 | preferences `save` | `LivewireFormsTest` "reading preferences"; `PreferencesTest` | `FormErrorsTest` "reading preferences" | `LivewireFormsTest` "Preferences saved." |
| L11 | privacy switches (personalization, AI, mature) | `ToggleSavingTest` "turning mature titles on without the confirmation saves nothing and asks for it"; `LivewireFormsTest` "a switch holds only a boolean" | `ToggleSavingTest` "a failed … save puts the switch back" (three tests) | `ToggleSavingTest` "turning personalization off saves at once and says so" |
| L12 | collection `save` | `LivewireFormsTest` "collection edit"; `CollectionsTest` | the global hook | `LivewireFormsTest` "Collection saved." |
| L13 | collections `create` | `LivewireFormsTest`; `CollectionsTest` | `FormErrorsTest` "new collection" | `LivewireFormsTest` "a new collection opens its own page" |
| L14 | upload `save` | `LivewireFormsTest` "file upload"; `UploadPageTest` | the global hook | `UploadPageTest` ("Added. Open it from the story or from Your files.") |
| L15 | staff picks `save` | `LivewireFormsTest` "staff pick"; `StaffPicksTest` | the global hook | `LivewireFormsTest` ":name is saved." |
| L16 | classifications `save` | `LivewireFormsTest` "class change"; `ClassificationReviewTest` | the global hook | `LivewireFormsTest` (success toast) |
| L17 | media edit `save` | `LivewireFormsTest` "media edit"; `AdminMediaEditTest` | `FormErrorsTest` "media edit" | `LivewireFormsTest` "Saved. Edited fields are locked against sync." |
| L18 | content verify `save` | `LivewireFormsTest` "content verification"; `AdminContentVerificationTest` | the global hook | `LivewireFormsTest` "is verified." |
| L19 | admin `updateName` | `LivewireFormsTest` "admin name"; `AdminSettingsTest` | `FormErrorsTest` "admin name" | `LivewireFormsTest` "Name updated." |

The hook's own cases: `FormErrorsTest` "a refused action and a rate limit each say what happened" (403, 429) and "an expired page keeps Livewire's own prompt and adds no toast" (419). Not forms: the reader's page-jump input (`@submit.prevent`), the assistant history rename (Alpine), logout, and the 404's search (a GET).

## Conflict scan

- Tasks 6.1 and 6.2 both edit `partials/head.blade.php`; built in order, one head.
- Tasks 6.4 and 6.5 share both `⚡show` pages and `layouts/admin.blade.php` with Phase 5; the admin trail sits under Phase 5's tabs, and `admin-header` lost the back button Phase 5 had given media edit and model compare (P6-R17).
- Tasks 6.6 and 6.1 share the story `⚡show`; both changes are in.
- The Phase 2 crawler (`InternalLinksTest`) and the public story page: P6-R16.

## Deferred (Needs decision or not done)

- **Network failure is not browser-tested.** `request-errors.js` toasts "We could not reach Bookflix…" when a request never reaches the server; the Pest browser cannot cut the connection mid-test. The 403, 429, 419 and server-error paths are tested.
- **P6-R6 Proxy every cover: Needs decision.** Only covers the proxy already stores get WebP widths; routing hotlinked covers through our server costs bandwidth and storage. AVIF is not offered (GD support varies).
- **P6-R12 Analytics: Needs decision.** Nothing added. Vercel Web Analytics if the site is hosted there, else a cookie-free counter on the real host; either needs a consent line in the privacy notice (Phase 3).
- Author pages (open question 6) and making series and shelves public stay owner decisions (P6-R16).

## Screenshots

`docs/screenshots/mp2-phase-6/`: the 404, 429 and 500 pages at 375 by 667 and 1280 by 800, from the browser test database with factory data (one shelf, no account). Checked against `DESIGN.md`: one column, the heading at the page header's sizes, Go home as the primary button, no horizontal scroll. The 429 reads its wait from `Retry-After` ("about 42 seconds").

## Phase exit (2026-12-04)

- `composer test` (Pint, PHPStan level 7, Unit and Feature) on `8ba14eb`: passed, 4007 tests (15775 assertions) in 1052 s. The first attempt stalled in the recommendation tests: autovacuum had recorded `media_similarities` and `media_genres` as empty while a test still held them, so the planner chose nested loops over thousands of rows (a 2 s test took over 10 minutes). Nothing in the code had changed there. A `VACUUM` of the local test database put the page counts back to 0, and the rerun passed. Local only; CI starts from a fresh database.
- Browser: every file under `tests/Browser` (71), one at a time on `bookflix_test_browser`: 694 passed, 3 failed, all three local only:
  - `EpubReaderTest`, 2: timed out opening the book while the gate ran alongside; 13 of 13 pass when run alone.
  - `AssistantModesUploadsTest`, 1: the check that an answer's lines stay under 70 characters assumes 9.5px a character. This container renders the stack's fallback in Inter, whose `ch` is 10.1px, so `max-w-[70ch]` is 706px. The markup is unchanged since Phase 4 and CI passes the file (PR #47's browser job on `e521761`).
- Self-review: the 404, 429 and 500 pages at both sizes (above); `public/og-image.png` re-read, not blank and not clipped.
- Needs decision: P6-R6 (proxy every cover), P6-R12 (analytics), and public series, shelves and author pages (P6-R16, open question 6).

## Owner answers on PR #48 (2026-12-04)

The owner answered the three Needs decision items: "1. Yes, for performance optimization. 2. Vercel Analytics for SEO 3. No, books only."

- **P6-R20 Every cover is served by Bookflix (closes P6-R6).** A migration (`2026_12_04_120000_cache_every_provider_cover`) moves every `hotlink` source to `cache`, and the seeder's default is `cache`, so every cover gets the 160, 320 and 480 WebP widths and a `srcset`, and a reader's browser no longer contacts the catalog hosts. The policy stays per source: setting one row back to `hotlink` hotlinks that source again. *Cost:* the master plan's R1 and Q10 said to hotlink "until each provider's terms are reviewed"; that review is still the owner's before launch, and a provider whose terms forbid a copy goes back to `hotlink`. More bandwidth and disk at the origin, which the CDN cache below absorbs.
- **P6-R21 The proxy follows a cover's redirects, by hand.** Open Library answers every cover with two redirects (to archive.org, then an `iaNNNNNN.us.archive.org` host). `CoverController` now follows at most three, each one checked like the first URL (https, port 443, no user part) and allowed only to a provider's `allowed_hosts` or to a `cover_redirect_hosts` entry or its subdomain (`archive.org` for Open Library; `evilarchive.org` and `archive.org.evil.example.com` do not match). A redirect host is never fetched as a cover URL itself. *Cost:* none.
- **P6-R22 A public cover may be kept by a shared cache.** Its `Cache-Control` adds `s-maxage=86400`, so Vercel's CDN serves repeat requests without PHP; a mature or adult cover stays `private`. Vercel's CDN will not keep a response that sets a cookie, so `DropCookiesFromSharedCache`, first in the web group, removes the session and CSRF cookies from any response marked `public` with `s-maxage` (today only a public cover). *Cost:* a cover that turns mature can be served from the CDN for up to a day, as browsers already could from their own cache.
- **P6-R23 A disk that cannot be written still serves covers.** On Vercel only `/tmp` is writable. The proxy now works from the bytes in memory and keeps its copy only when the write succeeds (a failed write and a folder that cannot be made are both tested); otherwise it fetches again on the next miss, which the CDN makes rare. *Cost:* until storage points at a writable path, each CDN miss is an upstream fetch.
- **P6-R24 Vercel Web Analytics (closes P6-R12).** Added with Vercel's plain-HTML snippet, no package: on by itself when Vercel sets `VERCEL=1`, `VERCEL_ANALYTICS=false` turns it off, `VERCEL_ANALYTICS_SCRIPT` takes a project's own script path. The script loads from our own domain, so the CSP is unchanged; the inline queue carries the request's nonce. Before a view is sent the query string is dropped and the rest of a path under `/assistant/`, `/collections/`, `/email/verify/`, `/reset-password/` or `/exports/` becomes `[hidden]`. The script also sends `document.referrer`, which `beforeSend` cannot change, so a same-site referrer is reduced the same way first (a browser test proves a reset link's token and email never reach it). Admin pages never load it. The privacy page lists it (what it receives, no cookies, the one-day visitor code) and drops "Bookflix uses no analytics" while it is on. *Cost:* the project's Analytics tab must be enabled in Vercel's dashboard; that is the owner's step.
- **P6-R16 stands (books only).** Only story pages are public; series, shelves and author pages stay behind sign-in. Open question 6 is closed.
- Commit `b1ab735` (code and tests). Tests: `CoverProxyTest` 53 (redirect chain, nine refused redirects, the read-only disk two ways, cookies), `ThirdPartiesTest` (analytics on and off, cached cover hosts, the privacy sentence), `Seo/AnalyticsTest` 5, `Browser/AnalyticsTest` 2 (the masking, and the reset-link referrer). `OpenLibraryProviderTest` and `MatureGateTest` updated for the new default and header.
