# Design references

Public pages whose patterns inform Bookflix screens (brief F10). Each note gives the URL, the date it was read, the pattern borrowed and the Bookflix screen it serves.

**Rules.** Patterns, never assets: no logos, icons, illustrations, fonts or copy are taken. Public pages only, opened signed out. Screenshots are taken with Playwright (`npx playwright screenshot --viewport-size=1440,900 <url> docs/design-references/screenshots/<note>.png`) and stay local: `screenshots/` is gitignored. Everything is drawn in Bookflix tokens (DESIGN.md).

## Settings

A3 one /settings page: sections, instant toggles, dialogs.

- [`settings-primer-toggle-switch.md`](settings-primer-toggle-switch.md): Settings › Privacy toggles (A3): Personalization, AI explanations and mature titles save on change, show "Saved." inline and roll back on failure.
- [`settings-primer-dialog.md`](settings-primer-dialog.md): The password-confirm dialog and the change-password dialog in Settings › Security (A3, D2-18).
- [`settings-geist-switch.md`](settings-geist-switch.md): The size and states of the settings switches (24 × 40 inside a 44px row) on the dark Bookflix surfaces.
- [`settings-geist-modal.md`](settings-geist-modal.md): The deactivate dialog and the security dialogs in the Account and Security sections (A3).
- [`settings-polaris-settings-template.md`](settings-polaris-settings-template.md): The five sections of the one /settings page (A3): each section has a title and a one-line description above its controls.
- [`settings-material-switch.md`](settings-material-switch.md): The rule that splits Settings into instant toggles (privacy switches) and explicit Save forms (profile, reading) (A3).
- [`settings-material-dialogs.md`](settings-material-dialogs.md): The wording of the deactivate and password-confirm dialogs (A3).

## Admin tables and dashboards

A4 and A5: admin tables, the dashboard and the work queue.

- [`admin-polaris-table.md`](admin-polaris-table.md): The admin list pages (A4): media, users and moderation tables with status badges and bulk actions.
- [`admin-primer-data-table.md`](admin-primer-data-table.md): Admin tables (A4): sortable headers, aligned figures and an in-table empty state.
- [`admin-plausible-live-demo.md`](admin-plausible-live-demo.md): The admin dashboard (A5): stat cards beside a Chart.js chart, and ranked lists with in-row bars.
- [`admin-github-status.md`](admin-github-status.md): The admin work queue and source health view (A5): one headline state and a row per source or job.

## Reader controls

F1: the reader chrome and its settings panel.

- [`reader-readest.md`](reader-readest.md): Reader controls (F1): tap-to-show chrome and one typography panel.
- [`reader-thorium.md`](reader-thorium.md): Reader controls (F1): keyboard-reachable settings and per-book position.
- [`reader-koodo.md`](reader-koodo.md): Reader controls (F1): side panel settings and a slim progress indicator.

## Streaming shelves

Home, Discover and landing shelves and the hero.

- [`shelves-webtoon.md`](shelves-webtoon.md): Home and Discover shelves: ranked tiles and sideways-scrolling rows on phones.
- [`shelves-tapas.md`](shelves-tapas.md): Home shelves for comics and manga: tall tiles with title and creator below.
- [`shelves-tubi.md`](shelves-tubi.md): Home shelves: named rows with a "see all" link, on a dark canvas.
- [`shelves-apple-tv.md`](shelves-apple-tv.md): The Home hero and the landing hero (one headline, one action).

Crunchyroll (planned under Streaming shelves) answered with a bot check, so Tubi and Tapas stand in for it.
