# Design-tells report

Masterplan 2, Task 10.8 (Part H of the brief). It lists the signs that make a site look machine-made, says whether Bookflix has them, and proposes one fix each. Nothing here was changed for this report: Part H reports, and only what Part G already asked for was built (Tasks 10.1 to 10.7). Every fix below waits for the owner.

Checked on 2026-12-30, on the branch of Phase 10. Screenshots come from Playwright with made-up stories and coloured covers, and sit in `docs/design-references/screenshots/`, which git ignores; they are named here by file name only.

| Tell | Verdict | Fix waits for |
|---|---|---|
| Glassmorphism, pills, cards, icons, hover | Mostly clear; one hover leads nowhere | Owner |
| Fonts | **Real finding.** The site shows whatever font the visitor's computer has | Owner |
| Hero copy | Says what it holds, not what you do there | Owner (copy) |
| Live demo gap | A guest can read a book since Phase 7, and the landing never says so | Owner |
| Logo and structure | Clear | Nobody |
| Numbers | Real, but two sentences overstate them | Owner (copy) |
| Em-dashes and script fonts | Clear | Nobody |

## Glassmorphism, pills, cards and hover

File: `resources/views/components/landing/header.blade.php:21`, `resources/views/components/landing/sticky-cta.blade.php:12`, `resources/views/layouts/app/header.blade.php:21`, `resources/views/pages/settings/⚡index.blade.php:97`

- **Blur.** Four bars blur what is under them. Three stick to an edge while text scrolls below, and the app's header does it only where a page's coloured band runs beneath it. That is there to keep words legible, not to decorate. Two of the bars are already 90% black (the sticky button and the Settings links), so their blur hardly shows and costs a little on a slow phone. The covers behind the Home hero (`resources/views/components/hero.blade.php:72`) are blurred pictures, not glass.
- **Pill badges above headlines.** None. The two small lines above headlines (`resources/views/components/landing/hero.blade.php:29` and `resources/views/components/landing/together.blade.php:22`) are plain spaced capitals with no pill around them. `rounded-full` appears 47 times in 20 views, for chips, avatars, dots and the reader's page counter. Low.
- **Generic rounded cards and bento grids.** None on the landing: it argues with one long statement, a pile of covers and a walk through four real previews. The admin uses plain cards, as an admin should.
- **Default icons.** 353 uses of 76 icons, almost all Heroicons from Flux, plus six Lucide files in `resources/views/flux/icon/`. The three most seen are the cross (37), the check (27) and the plus (24), all on buttons that do what they show. The landing has no row of icons beside features. Low.
- **Fade-up on everything.** This was true: six groups rose as they scrolled in. Task 10.6 (`a69b316`) left two, a shelf (`resources/views/components/shelf.blade.php:81`) and the landing's list of places (`resources/views/components/landing/scattered.blade.php:37`), once each and by 8px.
- **Hover with nothing behind it.** One case. A Top 10 poster grows and shows its title on hover (`resources/css/landing.css:202`), but it is not a link, so the page invites a click it cannot answer.

Fix: link each Top 10 poster to its public story page where it has one, and drop the growth where it has not; take the blur off the two bars that are already 90% opaque.

## Fonts

File: `resources/css/app.css:14`, `vite.config.js:87`, `resources/views/partials/head.blade.php:41`, `DESIGN.md:29`

- **What is named.** `--font-sans` starts with Netflix Sans, then Helvetica Neue, Segoe UI, Roboto and Ubuntu. Netflix Sans belongs to Netflix, is not licensed for other products and is not shipped here, which is right. The name does nothing except on a computer that happens to have it.
- **What a visitor sees.** Their own system font: Helvetica Neue on a Mac, Segoe UI on Windows, Roboto on Android. The same page looks like three different products, and none of them was chosen.
- **What is loaded.** Instrument Sans, in 400, 500 and 600. The build takes it from Bunny Fonts and the site serves it itself, so no visitor's address goes to a font company. But it is not in the font stack, so every visitor fetches about 50 KB that never draws a letter.
- **Space Grotesk.** The brief asks about it. It is used nowhere.
- **DESIGN.md** still names Netflix Sans in its type tokens (lines 29 to 57) and in its Typography section, while its own rules forbid Netflix assets.

Three pairings, all under the SIL Open Font License (OFL) and all on Bunny Fonts, where I checked that each family answers:

| Headings | Body | What it would feel like |
|---|---|---|
| Newsreader 600 | Instrument Sans 400, 500 | A library: a serif made for reading, over the font already loaded. **Recommended.** |
| Fraunces 600 | Inter 400, 500 | Warmer and more playful, closer to a bookshop |
| Instrument Sans 600 | Instrument Sans 400, 500 | One family, closest to today's look, no new download |

Fix: put Instrument Sans first in `--font-sans` now, since it is already paid for, and choose a heading font from the table; then change DESIGN.md and the build in the same commit. The largest headings are set at weight 900 today. Fraunces has that weight, Newsreader stops at 800 and Instrument Sans at 700, so the display sizes need a look when the font changes.

## Hero

File: `resources/views/components/landing/hero.blade.php:29`
Screenshot: `tells-landing-desktop.png`, `tells-landing-phone.png`

The three strings are:

> Comics · Manga · Novels · Webcomics
>
> Your Library. Every Story.
>
> Bookflix keeps every comic, manga, novel and webcomic you own, read and love on one calm shelf, filed the way a library would.

A visitor learns what it holds and that it is a shelf. They do not learn what they can do: track a series, find the next one, read a book in the browser. "Keeps every comic you own" also sounds like a file store, and most of what a reader adds is a title they follow, not a file. The headline is short and does its job.

Fix: keep the headline and let the line under it name the verbs, for example "Track what you read, find what comes next, and open the books that are free to share, all on one shelf filed the way a library would." The words are the owner's to choose.

## Live demo gap

File: `resources/views/components/landing/top-ten.blade.php:7`, `tests/Browser/GuestReaderTest.php:49`

The plan expected no demo at all. That has changed: since Phase 6 a guest can open a book's public story page, and since Phase 7 they can read a verified public-domain book in the browser without an account. Their place is kept in that browser.

The gap is that the landing says none of this. Its posters are not links, its previews are pictures, and both of its buttons ask for an account. Someone would have to arrive on a story page from a search engine to find out that reading works.

What it takes to close the gap:

1. A verified public-domain book with its file, on production. Choosing it belongs with the pilot source of Phase 8.
2. A second way in on the landing, such as "Read a free book now", opening that book. No cookie or account question is left open: the guest reader already keeps its place in the browser only.
3. The guest reader's limit (120 requests a minute per address) is enough for one book.

Fix: once one public-domain title is live, link it from the hero as a white button. Red stays with "Get started".

## Logo and structure

File: `resources/views/components/app-logo-icon.blade.php:1`, `resources/views/components/app-logo.blade.php:3`, `resources/views/components/landing/footer.blade.php:63`

The logo is a mark of its own (a white B built from book spines on a red tile) beside the name, not text alone. The large outlined name in the footer is a second, decorative use. There is no Vercel or Lovable badge: the only mention of Vercel is the owner's analytics setting and the privacy pages that explain it.

The landing is one page with three anchors (Top 10, Why Bookflix, FAQ), and around it stand the privacy policy, the terms, a help page on reading apps, the publishing pages and the public story pages. It reads as a deliberate single page.

Fix: none needed.

## Numbers

File: `resources/views/components/landing/top-ten.blade.php:19`, `resources/views/components/landing/faq.blade.php:17`, `app/Discovery/LandingShowcase.php:23`

There is no invented figure: no visitor count, no customer count, no star rating. Every number that claims something comes from a query, listed in the next section. Two sentences claim more than the query knows:

- "Top 10 on Bookflix today", and under it "The stories readers are reaching for right now". The order comes mostly from what outside catalogs say about a story; what Bookflix's own readers do adds at most 0.05 to a score between 0 and 1 (`app/Models/Media.php:101`). The list is refreshed every hour, not daily.
- The FAQ says "The Top 10 is simply the highest scores". That is true of the outside score and leaves out Bookflix's own small part. For the same reason a bar in the "Trending now" preview can be longer than the bar above it: the bars show the outside score and the order shows both.

Fix: call it "Top 10 on Bookflix", say "The most popular stories in the catalog, updated every hour", and add "plus a little for what readers here have opened lately" to the FAQ.

## Landing numbers

| Number | Where | Source |
|---|---|---|
| Ranks 1 to 10 | Top 10 band | `LandingShowcase::topTen()`: the first ten of the pool below |
| "Top 10" | Band title, header, footer | `LandingShowcase::TOP` (10); the band and its links are left out when the list is empty |
| The pool of 40 | Never shown | `LandingShowcase::pool()`: `Media::query()->trending(POOL)->visibleTo(null)`, with a cover, `limit(POOL)`, kept 60 minutes |
| "Popular right now", three titles | Caption under the hero | Three of the hero's books, a random pick from the same pool |
| Ranks 1 to 5 and their bars | Preview 3 | The first five of `topTen()`; a bar is `popularity_score`, stretched between the lowest and the highest shown |
| 700, 740, 741.5, 741.52, 800, 890, 895.6 | Preview 2, FAQ | Dewey-inspired class codes as they are seeded; not a query, and not a claim about size |
| 1 / 4 to 4 / 4, 01 to 04 | Previews and steps | The step's own number, written in the view |
| 01, 02, 03 | List of places | The position in the list |
| The year | Footer | Today's date |

## Em-dashes and script fonts

File: `resources/views/pages/admin/media/⚡index.blade.php:148`

- An em-dash appears in five views, all in the admin, and always alone in a table cell to mean "no value". No sentence on the site uses one, and none is in the language files.
- No cursive, script or handwriting font is named anywhere in the styles or the views.
- The copy leans on short pairs ("Your Library. Every Story.") and on lists of three. That is a voice rather than a tell, but a second pair in the same place would tip it over.

Fix: none needed.
