# Masterplan 2, Phase 8: harvest source vetting notes

One section per source the brief names in F3 (approved sources, the fmhy.net/reading candidates and the metadata-only sources), plus Pepper&Carrot from the F5 rollout. These notes are the brief's F3 "vetting notes": they say what the brief and this repository already establish, and leave the rest to the owner.

**Nothing was fetched to write them.** No website, robots file, terms page, API document or feed was opened, and fmhy.net/reading was not re-read. A field nobody could know from the brief or the code says `unknown, owner to check`. Every source below is **pending owner approval**: none is enabled, and only `php artisan harvest:approve {key} --admin-email=<owner address>` (run by the owner) approves one. The F4 exclusion list is enforced in code (`bookflix.harvest.excluded_hosts` and `excluded_names`), so no excluded site appears here as a candidate.

The F3 checklist each source has to pass before approval:

1. It's the official site of the publisher, library or project, not a mirror or re-upload of someone else's catalogue.
2. Each item carries a machine-readable licence or public-domain statement, or the whole collection has one clear licence.
3. Its terms or robots policy allow automated access, or it offers an API, OPDS feed or bulk download meant for that.
4. It's known which jurisdictions the public-domain claim covers.
5. The owner has approved it in writing (a note in the sources table is enough). Until then `enabled` stays false.

**Role** says what the source is in this phase: `adapter` (code exists to harvest it once approved), `metadata only` (details, never files) or `vetting note only` (no code yet; an adapter is written only after the owner approves the source).

## Project Gutenberg

- **Official site:** https://www.gutenberg.org (named in the brief). The app's Gutenberg provider already reads the project's official catalogue file, `https://www.gutenberg.org/cache/epub/feeds/pg_catalog.csv.gz`.
- **Machine-readable licence:** each book's RDF record carries `dcterms:rights` (for example "Public domain in the USA."). The adapter reads it per book (`GutenbergRights`), and the licence gate allows only the `us_public_domain` wording; anything else goes to review or is blocked.
- **Automation allowed:** unknown, owner to check. The brief allows the official catalogue files and mirrors under the project's robot policy; that policy and the mirror terms were not read. The adapter fetches only the catalogue file, each book's RDF record and its EPUB file, at 10 requests a minute.
- **Jurisdictions:** US (the brief: public domain in the US).
- **Conditions from the brief:** public domain in the US; use their official catalogue files and mirrors and follow their robot policy; never crawl the site. Whether downloads should come from a mirror rather than www.gutenberg.org is for the owner.
- **Role:** adapter (`gutenberg`, seeded switched off and unapproved). The F5 pilot falls back to it if neither comics source allows automated access.
- **Owner approval:** pending owner approval

## Standard Ebooks

- **Official site:** https://standardebooks.org (named in the brief). The app's Standard Ebooks provider already reads its public new-releases feed.
- **Machine-readable licence:** the rights element of each feed entry, stored with each record and checked by the licence gate (`us_public_domain`).
- **Automation allowed:** unknown, owner to check. The brief says to check the current terms for their feeds before automating anything; the terms were not read.
- **Jurisdictions:** US (their rights text is about the United States; the policy allows US only).
- **Conditions from the brief:** check the current terms for their feeds before automating anything; keep the attribution and rights text with each file.
- **Role:** adapter (`standardebooks`, seeded switched off and unapproved).
- **Owner approval:** pending owner approval

## Wikisource

- **Official site:** wikisource.org (named in the brief); which language editions to use is unknown, owner to check.
- **Machine-readable licence:** per work (the brief: licensing is per work); where the MediaWiki API exposes it is unknown, owner to check.
- **Automation allowed:** unknown, owner to check. The brief points to the MediaWiki API; its terms and rate limits were not read.
- **Jurisdictions:** unknown, owner to check (per work).
- **Conditions from the brief:** use the MediaWiki API; licensing is per work.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Internet Archive

- **Official site:** archive.org, the texts collection at archive.org/details/texts (named in the brief).
- **Machine-readable licence:** unknown, owner to check. The brief speaks of public-domain and Creative Commons markers on items; which metadata field carries them was not checked.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check (per item).
- **Conditions from the brief:** public domain or openly licensed items only, never controlled lending (the "Borrow" books). F5 also names its public-domain comics collections as a comics source to add after the pilot.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Faded Page

- **Official site:** fadedpage.com (named in the brief).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** Canada. The brief: many titles are still under copyright in the US and elsewhere.
- **Conditions from the brief:** public domain in Canada, so gate by jurisdiction or skip. Both licence policies in `config/bookflix.php` allow US jurisdiction only, so a Faded Page record would go to review today; an adapter needs a Canadian policy and the owner's decision on where such files may be offered.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Unglue.it

- **Official site:** unglue.it (named in the brief).
- **Machine-readable licence:** Creative Commons per book (the brief); where it is machine-readable is unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check (a Creative Commons licence is not tied to one country, but each licence version should be read).
- **Conditions from the brief:** keep the licence and attribution with the file. A non-commercial (NC) licence works only if Bookflix stays non-commercial; the licence gate sends NC and no-derivatives licences to review (P8-R13).
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## OAPEN

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check (open-access licences, per book).
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** open-access academic content; keep licence and attribution; suits the non-fiction shelves.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## OpenStax

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check (open textbook licences, per book).
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** open textbook content; keep licence and attribution; suits the non-fiction shelves.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## LibreTexts

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check (open licences, per text).
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** open textbook content; keep licence and attribution; suits the non-fiction shelves.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Open Textbook Library

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check (open licences, per book).
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** open textbook content; keep licence and attribution; suits the non-fiction shelves.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Wikibooks

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** open textbook content; keep licence and attribution; suits the non-fiction shelves.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Comic Book Plus

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check. F5 makes this the deciding question for the pilot.
- **Jurisdictions:** unknown, owner to check. The brief calls these Golden Age public-domain comics but does not say which country's public domain.
- **Conditions from the brief:** confirm public-domain status title by title before verifying a file; pilot candidate; if neither allows automated access, the pilot is Gutenberg and comics become admin-run manual imports (F5).
- **Role:** vetting note only. If the owner finds an official machine-readable feed, the `digitalcomicmuseum` adapter skeleton is the pattern to copy.
- **Owner approval:** pending owner approval

## Digital Comic Museum

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** unknown, owner to check. The adapter skeleton expects a JSON feed with a rights statement per title; whether one exists is not known.
- **Automation allowed:** unknown, owner to check. F5 makes this the deciding question for the pilot.
- **Jurisdictions:** unknown, owner to check. The brief calls these Golden Age public-domain comics but does not say which country's public domain.
- **Conditions from the brief:** confirm public-domain status title by title before verifying a file; pilot candidate; if neither allows automated access, the pilot is Gutenberg and comics become admin-run manual imports (F5).
- **Role:** adapter, as a skeleton only (`digitalcomicmuseum`, P8-R9, `TODO(owner)`): it reads one JSON feed at the source's `base_url` plus `vetting.feed_path` and offers files only on the source's own host and `vetting.file_hosts`. No feed address is configured, no source row is seeded, and it has no catalogue provider, so nothing from it can be promoted yet.
- **Owner approval:** pending owner approval

## LibriVox

- **Official site:** librivox.org (named in the brief).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** public-domain audiobooks for future audiobook support; collect metadata only for now, no files.
- **Role:** metadata only (no provider yet).
- **Owner approval:** pending owner approval

## DPLA

- **Official site:** dp.la (named in the brief).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** US libraries' records (the brief); the rights of each linked item are unknown, owner to check.
- **Conditions from the brief:** aggregated metadata from US libraries; metadata and links only, no files.
- **Role:** metadata only (no provider yet).
- **Owner approval:** pending owner approval

## Open Library

- **Official site:** openlibrary.org (the app's existing provider, with an official API, as the master spec has it).
- **Machine-readable licence:** not needed: no files are taken.
- **Automation allowed:** through its official API, which the catalogue provider already uses; its terms were not re-read for these notes.
- **Jurisdictions:** not applicable (metadata only).
- **Conditions from the brief:** metadata only, no files. Providers already in the master spec stay as they are; the harvester's enrichment reads only what the catalogue already holds.
- **Role:** metadata only (existing provider).
- **Owner approval:** pending owner approval

## BookBrainz

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** not needed: no files are taken.
- **Automation allowed:** unknown, owner to check (the brief says it has an API).
- **Jurisdictions:** not applicable (metadata only).
- **Conditions from the brief:** open book metadata with an API; metadata only, no files.
- **Role:** metadata only (no provider yet).
- **Owner approval:** pending owner approval

## ISFDB

- **Official site:** unknown, owner to check (the brief names no address).
- **Machine-readable licence:** not needed: no files are taken.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** not applicable (metadata only).
- **Conditions from the brief:** science fiction, fantasy and horror bibliography; metadata only, no files.
- **Role:** metadata only (no provider yet).
- **Owner approval:** pending owner approval

## MangaUpdates

- **Official site:** www.mangaupdates.com and api.mangaupdates.com (the app's existing provider).
- **Machine-readable licence:** not needed: no files are taken.
- **Automation allowed:** unknown, owner to check: the brief asks for its API terms to be checked.
- **Jurisdictions:** not applicable (metadata only).
- **Conditions from the brief:** manga metadata and release tracking; metadata only, no files; check its API terms. (MangaDex is metadata only too: never fetch or display its chapter images, which are scanlations.)
- **Role:** metadata only (existing provider).
- **Owner approval:** pending owner approval

## Baen Free Library

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## ManyBooks

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Loyal Books

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## FreeBannedBooks

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## By the Fireplace

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## DigiLibraries

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## ExClassics

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check.
- **Conditions from the brief:** the site may mix free and paid or licensed titles, so vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Free-Programming-Books

- **Official site:** unknown, owner to check (an fmhy.net/reading candidate; the brief names no address).
- **Machine-readable licence:** none of its own: the index only links out, so each linked book has its own licence, unknown, owner to check.
- **Automation allowed:** unknown, owner to check, for each site a book links to.
- **Jurisdictions:** unknown, owner to check, per book.
- **Conditions from the brief:** the index only links out, so each linked book needs its own check: vet per title, not per site.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval

## Pepper&Carrot

- **Official site:** unknown, owner to check (named in F5's rollout as an example; the brief names no address).
- **Machine-readable licence:** CC BY according to the brief; where the site states it per episode is unknown, owner to check.
- **Automation allowed:** unknown, owner to check.
- **Jurisdictions:** unknown, owner to check (a Creative Commons licence is not tied to one country, but the licence version should be read).
- **Conditions from the brief:** a Creative Commons webcomic to add after the pilot, through the F3 checklist. Record the licence and check it before publishing: a non-commercial (NC) licence works only if Bookflix stays non-commercial. CC BY needs attribution kept with the file.
- **Role:** vetting note only.
- **Owner approval:** pending owner approval
