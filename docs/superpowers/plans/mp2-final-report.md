# Masterplan 2: final report

This covers the whole cleanup brief (`docs/superpowers/specs/2026-11-26-cleanup-brief.md`), all ten phases, as of 2026-12-30. Phases 1 to 8 are on `main`. Phase 9 is PR #56 and Phase 10 is PR #57, a draft stacked on it; both are open and neither is merged.

| Phase | Pull requests | Ledger |
|---|---|---|
| 1 Security | #42 | `mp2-phase-1-ledger.md` |
| 2 Broken functionality and mobile | #43 | `mp2-phase-2-ledger.md` |
| 3 Legal and compliance | #44, #45 | `mp2-phase-3-ledger.md` |
| 4 Landing chrome and settings | #46, and #50 at the owner's request | `mp2-phase-4-ledger.md` |
| 5 Admin redesign | #47 | `mp2-phase-5-ledger.md` |
| 6 Pages, SEO and trust | #48 | `mp2-phase-6-ledger.md` |
| 7 Reader and your own files | #49 | `mp2-phase-7-ledger.md` |
| 8 Harvest system and sources | #52 | `mp2-phase-8-ledger.md` |
| 9 Official platforms and licensing | #56 (open) | `mp2-phase-9-ledger.md` |
| 10 Motion, design tells and this report | #57 (open, a draft stacked on #56) | `mp2-phase-10-ledger.md` |

"Fixed" means built and tested. "Needs decision" means the code stops at a safe default and the next step is the owner's. A part of an item that needs a decision has its own row, so nothing hides behind "Fixed".

## Every item of the brief

| Item | Status | What changed (files) | Notes |
|---|---|---|---|
| A1 Landing header leaves the page's end alone | Fixed | `resources/js/landing.js`, `resources/views/components/landing/header.blade.php`, `resources/views/welcome.blade.php` | First it left at the FAQ, as the brief says. The owner then asked for it to stay over the FAQ and leave at the closing section (#50). |
| A2 FAQ in two columns | Fixed | `resources/views/components/landing/faq.blade.php`, `resources/css/landing.css` | The first question is open; an open card spans both columns. Phase 10 made it fade instead of growing. |
| A3 One Settings page | Fixed | `resources/views/pages/settings`, `routes/settings.php`, `app/Livewire/SettingsSection.php`, `resources/js/settings.js` | Old addresses redirect. Owner decisions kept: no change-password section, white Save buttons, a bare Profile card, a password dialog before security actions. |
| A4 One standard for every admin table | Fixed | `resources/views/components/admin-table.blade.php`, `resources/views/components/admin-toolbar.blade.php`, `resources/views/components/confirm-dialog.blade.php`, all admin pages | Checked at 375, 768, 1024 and 1280. |
| A5 Overview dashboard | Fixed | `app/Admin/Metrics/OverviewMetrics.php`, `app/Admin/WorkQueue.php`, `resources/views/components/admin/chart-card.blade.php` | Stat cards, four charts and the work queue. |
| A5 Active readers on the Overview | Needs decision | None | Nothing records when a reader was last seen. Question 14. |
| A6 Admin sidebar and settings | Fixed | `resources/views/layouts/admin.blade.php`, `app/Http/Middleware/SendAdminsToAdminSettings.php`, `app/Models/User.php` | Five destinations with tabs; old addresses still work. An admin's email is read-only on the server too. |
| B Broken links | Fixed | `tests/Feature/Links/InternalLinksTest.php`, landing and moderation views | A crawl per kind of visitor. Two broken links were found and fixed. |
| B Buttons that do nothing | Already OK | None | Every button names a real action; the crawl and a sweep found none. |
| B Horizontal scroll and mobile overflow | Fixed | `tests/Browser/NoHorizontalScrollTest.php`, 17 views | Ten pages overflowed. Checked from 320 to 1440. |
| B Mobile menu | Fixed | `resources/views/components/landing/header.blade.php`, `resources/views/layouts/admin.blade.php` | A drawer with a focus trap, Escape, scroll lock and closing on navigation. |
| B Logo goes home | Already OK | `data-test="logo"` on every layout | Now tested for each kind of visitor. |
| B Phone and email links | Not applicable | None | The site showed no contact details in Phase 2. The address added in Phase 3 is a `mailto:` link. |
| B Real phone check | Fixed | `tests/Browser/PhoneFlowsTest.php` | Reader, search, library, forms and dialogs on a phone-sized screen. |
| B Placeholder text and dead nav | Already OK | None | None found in views or seeders. |
| C1 Error pages | Fixed | `resources/views/errors/404.blade.php`, `resources/views/errors/layout.blade.php` | 403, 404, 419, 429, 500 and 503. The 404 has search, a way home and popular shelves. |
| C1 Thank-you page | Fixed | `resources/views/publish/thanks.blade.php`, `app/Http/Controllers/PublishController.php` | The publishing form is the only form that ends a flow. It redirects after posting. |
| C1 Breadcrumbs and internal links | Fixed | `resources/views/components/breadcrumbs.blade.php`, `app/Admin/AdminTrail.php`, `tests/Feature/Links/InternalLinksTest.php` | With BreadcrumbList data. By the owner's choice only story pages are public. |
| C1 Privacy policy page | Fixed | `resources/views/legal/privacy.blade.php`, footer and sign-up form | See E. |
| C2 SEO basics | Fixed | `resources/views/partials/head.blade.php`, `public/robots.txt`, `public/site.webmanifest`, `public/og-image.png`, `app/Http/Controllers/CoverController.php` | Titles, descriptions, icons, share card, alt text, WebP covers in three widths. One share image for the site: cover licences are not verified (D2-11). AVIF is not offered. |
| C3 Copyright year | Already OK | `resources/views/components/landing/footer.blade.php` | From the server's date. |
| C4 Main and sticky call to action | Fixed | `resources/views/components/landing/sticky-cta.blade.php`, `resources/views/layouts/landing.blade.php` | "Get started" was already above the fold and is now tested. The sticky one leaves with the header. |
| C4 Messages on every form | Fixed | `resources/js/request-errors.js`, `tests/Feature/Forms`, `tests/Browser/FormErrorsTest.php` | Each form was forced through a validation error and a server error. |
| C4 Vercel Analytics | Fixed | `resources/views/partials/head.blade.php`, `config/bookflix.php` | On by itself when Vercel hosts the site; private parts of an address are removed first. The owner switches on the Analytics tab in Vercel. |
| D Secrets in client code or the repo | Already OK | `.github/workflows/tests.yml` | The whole history was scanned: nothing found. The scan now runs in CI. |
| D Admin routes and Livewire actions | Fixed | `app/Providers/AppServiceProvider.php`, `app/Http/Middleware/EnsureReaderAccount.php`, `tests/Feature/Security/AdminRouteGuardTest.php`, `tests/Feature/Security/LivewirePersistentMiddlewareTest.php` | An action replayed after losing the right to it is refused. |
| D Database access | Fixed | `database/sql/app-role.sql`, `config/database.php`, `docs/SECURITY.md` | The site connects as a role that cannot change the schema. |
| D Database row-level security | Needs decision | None | A design audit is in the Phase 1 ledger; no code. Question 13. |
| D Storage access | Fixed | `config/filesystems.php`, `app/Reader/PresignedRedirect.php` | A private bucket; files are reached through short-lived links after every check. |
| D Input and uploads | Fixed | `app/Http/Middleware/RejectNonStringAuthFields.php`, `config/livewire.php`, `tests/Feature/Reader/UploadContentSourceTest.php` | Most of it was in place. Fixed: lists sent as sign-in fields, and SVG previews. |
| D Open endpoints and rate limits | Fixed | `app/Providers/FortifyServiceProvider.php`, `tests/Feature/Security/RouteAuthCoverageTest.php` | Limits on sign-up, password reset and confirmation were missing. A new public route fails the tests until someone lists it. |
| D Package advisories | Needs decision | None | `main` was clean in Phase 1. Advisories for 20 Composer packages and two npm packages have been published since, one of them critical (Livewire). Pull request #58 fixes them; merging it is the owner's step. Question 1. |
| E Privacy policy and terms | Fixed | `resources/views/legal/privacy.blade.php`, `resources/views/legal/terms.blade.php`, `app/Legal/ThirdParties.php` | Written from an inventory of tables, logs and outside calls, under Philippine law by the owner's instruction, with no lawyer's review. |
| E Deactivation, retention and erasure | Fixed | `resources/views/legal/sections/deactivation.blade.php`, `config/bookflix.php` | An email on day 29, deletion after day 30; chats archived, then deleted; logs expire. Erasure on request is done by hand, by email. |
| E Subscriptions and renewals | Not applicable | None | Nothing is sold. |
| E Self-harm in Ask | Fixed | `app/Ai/Safety`, `config/bookflix.php` | Checked before the model is called. The owner reviews the helplines (TODO below). |
| E Self-harm typed into Search | Needs decision | None | The brief names only Ask. Question 12. |
| F1 In-app reader | Fixed | `resources/js/reader/epub.js`, `resources/js/reader/chrome.js`, `resources/js/reader/pages.js`, `app/Reader/NextChapter.php` | MOBI, AZW3 and FB2, a light theme, margins, comic zoom, webtoon strips, the next volume, where a book is public domain. Guests can read verified public-domain books. |
| F1 Zipped FB2 files | Needs decision | None | Refused today. Question 11. |
| F2 Reading-apps help page | Fixed | `resources/views/help/reading-apps.blade.php` | |
| F3 Book sources and vetting | Fixed | `app/Harvest/Adapters/GutenbergAdapter.php`, `app/Harvest/Adapters/StandardEbooksAdapter.php`, `docs/superpowers/plans/mp2-phase-8-vetting.md` | 28 sources have vetting notes, every one "pending owner approval". |
| F3 Approving each source | Needs decision | None | Nothing was fetched, so robots rules and terms are unread. Questions 4 and 5. |
| F4 Exclusion list | Fixed | `app/Harvest/ExcludedSources.php`, `config/bookflix.php` | Refused on every save, run, download and promotion. The owner confirms the domains (TODO below). |
| F5 Harvest database and workflow | Fixed | `app/Harvest/HarvestPipeline.php`, `app/Harvest/LicenseGate.php`, `routes/internal.php`, `database/migrations/harvest` | Its own connection, disk and queue. Anything unclear about rights waits for a person and is never downloaded. |
| F5 Separate project, scanner, price, own service | Needs decision | None | Questions 6 to 8. |
| F5 Rollout | Needs decision | `docs/superpowers/plans/mp2-phase-8-pilot-runbook.md` | The pilot is written down and has not been run. |
| F6 Your own files | Fixed | `app/Reader/Uploads`, `resources/js/upload.js`, `resources/views/components/upload-quota-meter.blade.php` | Protected books refused, titles read from the file, several files at once, a quota, private always. |
| F6 Resumable uploads | Needs decision | None | Needs a package or a design of its own. Question 11. |
| F7 Official platforms | Fixed | `app/Platforms/PlatformRegistry.php`, `app/Platforms/FollowProgress.php`, `app/Platforms/NewEpisodes.php`, `app/Library/ReadingPlace.php` | Follow a series, one tap to the next episode, notices, one library. Every platform is hidden until confirmed. |
| F7 Confirming the 13 platforms | Needs decision | None | Questions 2 and 3. |
| F8 Creator and publisher licensing | Fixed | `app/Licensing/LicenseGate.php`, `app/Models/ContentLicense.php`, `app/Http/Controllers/PublishController.php` | Checked on every request; a licence's end closes the file. No contract, revenue or legal wording was written. |
| F8 Keeping applications and agreements | Needs decision | None | Questions 9 and 10. |
| F9 Ratings from other sites | Fixed | `tests/Feature/Social/StoryReviewsTest.php`, story reviews | It says "4.1 on Open Library (2,345 ratings)" with a link. Off, by the owner's rule. |
| F10 Reference collection | Fixed | `docs/design-references/README.md` | 18 notes. The screenshots stay out of the public repository. |
| G Hover, focus and press | Fixed | `resources/css/app.css`, `resources/views/components/cover-tile.blade.php`, `resources/views/components/cta.blade.php` | A cover grows to 1.04 with a border step, a button presses to 0.98, and the keyboard and touch get the same. |
| G Micro-interactions | Fixed | `resources/views/components/settings/toggle-status.blade.php`, `resources/views/components/field-check.blade.php`, `resources/views/flux/switch.blade.php` | A check that pops when something is saved, fields that check themselves, a heart that pops. |
| G Loading and skeletons | Fixed | `resources/views/components/refreshing.blade.php`, `resources/js/busy.js`, `config/livewire.php`, `tests/Feature/Components/WireLoadingCoverageTest.php` | Every action shows it is busy and takes no second click. Skeletons wait 300ms and move nothing. |
| G Reveals and parallax | Fixed | `resources/js/motion.js`, `resources/views/components/landing/hero.blade.php` | Two reveals, once, by 8px (there were six). The landing's hero drifts 24px. |
| G Dialogs, drawers and page changes | Fixed | `resources/css/app.css`, `resources/views/components/command-palette.blade.php`, `resources/views/layouts/app.blade.php` | Focus goes in and comes back; the page scrolls again. Pages cross-fade under a still header. |
| G Tokens and reduced motion | Fixed | `resources/css/app.css`, `resources/js/motion.js`, `tests/Unit/MotionTokensTest.php` | No duration outside the tokens and no animated layout; a test reads every file for both. |
| H Design-tells audit | Fixed | `docs/superpowers/plans/mp2-design-tells-report.md` | A report only, as the brief asks. |
| H Fonts, hero words, Top 10, a demo | Needs decision | None | Questions 15 to 18. |
| I Tests, report and definition of done | Fixed | `docs/superpowers/plans/mp2-final-report.md`, `tests` | Every test the brief lists exists. Browser checks run in Pest's own browser plugin, not Laravel Dusk (D2-5). The last gate's results are in the Phase 10 ledger. |

## Open questions for the owner

Each has a default that holds until it is answered, and a recommendation.

**Soon**

1. **When does the security update, pull request #58, go out?** The owner said yes to updating the packages, and #58 does it: 20 Composer packages with advisories (Laravel, Livewire, Fortify, Guzzle and Symfony among them) and npm's `es-toolkit` and `vite-plus`. *Default:* it stays unmerged, and what is deployed keeps a critical Livewire hole. *Recommended:* merge and deploy it first, then merge `main` into Phases 9 and 10. Turning on Dependabot for Composer and npm would keep advisories from piling up again (masterplan question 4).
2. **Which official platforms are confirmed?** All 13 are built and hidden. *Default:* readers see none. *Recommended:* check Webtoon, Tapas and Manga Plus first, one commit each.
3. **Are episode counts from MangaUpdates and AniList good enough?** They count releases anywhere, so a notice can come before the official platform has the episode. *Default:* they are used. *Recommended:* keep them, and add an official feed when a platform documents one.
4. **Which source goes first in the harvest pilot, and may it run?** *Default:* nothing runs. *Recommended:* Project Gutenberg. The owner reads its robots rules and terms, then follows the runbook.
5. **Who may approve a source, and which come after the pilot?** *Default:* any active admin can, and no other source is approved. *Recommended:* keep it while the owner is the only admin; then approve sources one at a time.

**Before the harvester or licensed files run in production**

6. **A separate Neon project and private bucket for the harvester, and its storage price?** *Default:* the same server, on its own database and disk, and no price in the report. *Recommended:* create both before the pilot runs anywhere but a local machine, then set the price from the bucket.
7. **A malware scanner?** *Default:* files are marked "Not scanned" and never publish themselves. *Recommended:* ClamAV as a service, spoken to over its socket, which needs no package.
8. **Should the harvester be a service of its own?** *Default:* it runs inside the app. *Recommended:* keep that until it is deployed apart, then try the runbook's last section on staging.
9. **Where do signed agreements live, and must files be verified again when a licence is extended?** *Default:* the server's own disk, and yes. *Recommended:* set `BOOKFLIX_LICENSE_DISK=s3`, since Vercel does not keep files on the server's disk; keep the second check.
10. **How long are publishing applications kept?** *Default:* until someone deletes them, and the policy says so. *Recommended:* 12 months for declined ones, and a delete button for admins.

**When there is time**

11. **Resumable uploads, and zipped FB2 files?** *Default:* neither. *Recommended:* leave both until a reader asks. Resuming needs a package or a design of its own.
12. **Should Search show the helplines when someone types a crisis phrase?** *Default:* only Ask does. *Recommended:* yes; the check and the list exist already.
13. **Row-level security in the database?** *Default:* the app scopes every read and write in code, and tests hold it to that. *Recommended:* leave it, or start with the few tables no admin or job reads across.
14. **Track active readers?** *Default:* no. *Recommended:* only if a decision depends on it, since it means one more thing recorded about each reader.
15. **Which font?** *Default:* each visitor's own system font, while Instrument Sans is fetched and not used. *Recommended:* Instrument Sans for text now, and Newsreader for headings.
16. **New words for the landing's hero?** *Default:* as they are. *Recommended:* say what a reader does here, not only what it holds.
17. **"Top 10 on Bookflix today"?** *Default:* as it is. *Recommended:* drop "today", say it is updated every hour, and link each poster to its story.
18. **Show guests the free reading?** *Default:* the landing does not mention it. *Recommended:* link one public-domain book from the hero, once one is live.
19. **Should a guest see a story's "Where to read" links?** *Default:* no, only the file they may open. *Recommended:* yes for official platforms, once some are confirmed.

Already answered: the 30-day deletion stays, with an email on day 29; the site is on Vercel, with trusted proxies, HSTS and secure cookies set for it; the contact address is set; S3 storage was approved; Save buttons are white; story pages are public and other shelves are not; every cover is served by Bookflix.

## TODO(owner) left in code

There are 14 in the code. Two more lines quote one: a note in `docs/LOCAL-SESSION.md` about the same backfill as the admin page below, and a test that checks the upload page's comment.

- `app/Harvest/Adapters/DigitalComicMuseumAdapter.php:24`: the shape of its feed is assumed. Delete the adapter if there is no official feed.
- `config/bookflix.php:105`: the 13 platforms' host lists are unverified.
- `config/bookflix.php:519`: review the crisis helplines and their date before launch.
- `config/bookflix.php:1105`: the storage price per GB a month.
- `config/bookflix.php:1134`: confirm the excluded sites' current domains.
- `config/bookflix.php:1151`: name the magazine PDF sites the brief means.
- `resources/views/legal/sections/collected.blade.php:57`: how long the hosting provider keeps server logs.
- `resources/views/legal/sections/deactivation.blade.php:4`: confirm that reactivation by email within the 30 days is how it works.
- `resources/views/legal/sections/followed-series.blade.php:3`: legal review of the section, and of "Publishing applications" in the list of collected data.
- `resources/views/legal/sections/third-parties.blade.php:37`: name the hosting and database provider (`BOOKFLIX_LEGAL_HOSTING`).
- `resources/views/pages/admin/content/⚡index.blade.php:483`: fill in the jurisdiction on the older Standard Ebooks and Gutenberg files.
- `resources/views/pages/library/⚡upload.blade.php:585`: the takedown address. It is set (the contact address), so this comment can go.
- `resources/views/publish/show.blade.php:13`: the response time, what happens next, and the licence terms.
- `resources/views/publish/thanks.blade.php:7`: the response time and what happens next.

Not marked in the code: the operator's name (`BOOKFLIX_LEGAL_OPERATOR`), and a data protection officer, whom the Data Privacy Act asks the operator to name.

## Out of scope worth knowing

- **The failing sync** in the brief's screenshots now has a place: the Overview's work queue shows an error when a provider's last run failed, with a link to the Sync page. Whether a provider answers on production is still something to look at there.
- **The unavailable ML service** shows only on the Models page, as an amber "ML service: unavailable". The work queue does not mention it. A row there would be a small, useful change.
- **Production steps in the owner's hands.** `docs/SECURITY.md` lists them: the `bookflix_app` role in Neon, submitting the domain for HSTS preload, and the environment settings on Vercel. The Analytics tab in Vercel needs switching on.
- **Two tests can fail by chance.** `AdminUsersTest` (a random email that contains "ada") and `ShelfBuilderTest` (ids compared as text). Both came before this work and pass when run again.
- **Pull requests outside the masterplan** were open while this was written and were left alone: #3, #26, #53, #54 and #55. #53 and #54 change some of the same files as Phases 9 and 10 (`config/bookflix.php`, and for #54 also `resources/css/app.css`, the data export and the legal pages), so whichever lands second may need a merge.
