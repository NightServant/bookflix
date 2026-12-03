# Masterplan 2, Phase 4 ledger: design references, landing and settings

Plan: `mp2-phase-4-landing-settings.md`. Branch `mp2-phase-4-landing-settings` from `main` at 9a63652. Append-only.

## Baseline re-check (2026-12-03)

| Check | Result |
|---|---|
| Landing anchors | `#top-10`, `#together`, `#faq` carry `scroll-mt-16`; the closing section has no id. As expected. |
| Phase 2 drawer | `landingMenu` in `landing.js` and `landing/header.blade.php`: present. |
| Phase 3 policy links in Settings | `⚡privacy` (Personalization card, export card) and `⚡deactivate-account-modal` (`#deactivation`): kept. |
| Routes | `settings` (redirect), `settings/{profile,preferences,privacy,security}`, `passkey.*`, `password.confirm`, `password.confirm.store`, `password.confirmation`: present. |
| `x-settings-card` callers | the four settings pages, `deactivate-account-form`, `admin/media/⚡edit`, `collections/⚡show`: the component stays. |
| Fortify `confirmPassword` | `true` for two-factor and passkeys. |
| `docs/design-references/` | did not exist; `.gitignore` had no line for it. |

## Owner answers

- D2-18 (password confirm dialog) and the P4-R3 save-button colour: not asked; the owner asked for the phase to be started and finished in one run (2026-12-03). Defaults applied (P4-R9; P4-R3 already decided in D2-26). Listed as Needs decision in the PR.

## Rulings

- **P4-R11 Crunchyroll stands in by Tubi and Tapas.** Its home page answered the screenshot with a Cloudflare bot check, so it is not a usable public reference; Tubi (named shelf rows on a dark canvas) and Tapas (comic tiles) cover the same pattern. *Cost:* none.

## Task log

| Task | Commits | Notes |
|---|---|---|
