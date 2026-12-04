# Masterplan 2, Phase 7 ledger: reader and your own files

Plan: `mp2-phase-7-reader-uploads.md`. Branch `mp2-phase-7-reader-uploads`, stacked on Phase 6 (`mp2-phase-6-pages-seo`, PR #48, at a5c8f5b) until #48 merges. Append-only. Built without subagents (owner rule), so the plan's subagent instructions do not apply.

## Baseline re-check (2026-12-04, on a5c8f5b, Phase 6)

| Step | Found |
|---|---|
| 1 foliate (D2-17) | `foliate-js` 1.0.1, MIT, `johnfactotum/foliate-js`; `package-lock.json` pins 1.0.1 with its integrity hash. `view.js` has `isFB2` (line 16) and imports `isMOBI` from `mobi.js` (line 100). `vite.config.js` rewrites foliate's `allow-scripts` sandbox (P9-R16 comment). |
| 2 Books | `chrome.js` `DEFAULTS.epub` holds `fontSize`, `lineHeight`, `typeface`, `layout`, `theme` (dark); `onKey` exists (line 409). Reduced motion: only `pages.js` reads it; foliate's `animated` is never set. Missing: a light theme and margins. |
| 3 Comics | Touch taps through `reader:tap` and `onPointerUp` in `chrome.js`; no zoom, swipe or dblclick in `pages.js`; `MangaReaderTest` covers ArrowLeft. Manhwa, manhua and webcomic map to `ReadingMode::VerticalScroll` in `MediaTypeSeeder`. |
| 4 Next prompt | `next()` is an inline computed on the reader page (line 192, `Series::window`); `next-episode` is the strip's only next control (line 328); `x-reader.finished` renders for `epub` and `pdf` only (line 367). A paged comic has no end prompt. |
| 5 Upload | The DRM check is the attestation checkbox only ("This is my own copy, and it has no DRM."); no `ComicInfo` anywhere in `app`; `league/flysystem-aws-s3-v3` is not installed; `reader.upload.quota_mb` 2048, `per_hour` 10. |
| 6 Format column | `content_sources_format_check`: `epub`, `pdf`, `cbz`, `cbr`, `images`, `url`. |
| 7 Earlier phases | `legal/sections/uploads.blade.php` exists; `x-settings.summary-card` takes `title` only; `pages/settings/⚡index.blade.php` exists; `tests/Browser/NoHorizontalScrollTest.php` exists. |
| 8 Story page | No download area on the story page or in `where-to-read` (P7-R10 holds). |

## Tasks

| Task | Commit | Result |
|---|---|---|
| 7.1 MOBI/AZW3 and FB2 | `8eed27a` | DONE: `ContentFormat::Mobi` ("MOBI / AZW3") and `Fb2`, `MobiInspector` (BOOKMOBI at byte 60, the first record's PalmDOC header inside the file; encryption 1 or 2 refused with the copy-protection message), FictionBook detection in the first 1024 bytes, caps `mobi_mb` 100 and `fb2_mb` 50, the reader opens both through foliate. Browser: FB2 and MOBI open from generated files (the MOBI test is not skipped). |

### Task notes

- **7.1** The migration is `2026_12_04_130000_add_mobi_and_fb2_to_content_sources_format.php`, not the plan's `2026_11_27_100000` name: a November date would sort before migrations already run, so it is dated after Phase 6's last one. `down()` throws while any `mobi` or `fb2` row exists. FB2 detection also requires the file to start (after a BOM and whitespace) with `<?xml`, `<!--` or `<FictionBook`, so an HTML page that merely mentions `<FictionBook` later is refused (tested). `MobiInspector` reads PalmDB numbers with a small big-endian helper rather than `unpack()`, whose `false` return PHPStan rejects. The privacy policy's uploads section now names the MOBI and FB2 caps, and `bookflix.legal.updated_at` moves to 2026-12-04; that date also covers Phase 6's Vercel Web Analytics entry in the third-party list, which changed the policy without moving it.
