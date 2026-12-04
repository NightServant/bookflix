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
- Settings layout on desktop (2026-12-04, before the PR): "Input fields will look too big in desktop screens. Adhere to the standard UI/UX layout. If the input field size decreases, card width should decrease. Card width decrease, try using a two to three column layout." Applied as P4-R17.
- Then (2026-12-04): "Some of the setting sections must retain the one column layout." Applied as P4-R18.
- Then (2026-12-04, after PR #46 opened): "I want profile and security section to have one card only. Save buttons should stay white. Remove the change password section in settings. We will use it WITH auth logic flow." And: "Do not merge profile and security. I want both profile and security to have one card." P4-R3 is confirmed (white Save buttons); P4-R19 and P4-R20 apply the rest. D2-18 (the password dialog flow) is still unanswered.
- Then (2026-12-04): "Password dialog flow is confirmed." D2-18 is answered: the default flow (P4-R9) stays as built. Nothing in Phase 4 waits on the owner now.
- Then (2026-12-04): "Remove the background color and border for the profile card." Applied as P4-R21 to the Profile section's card on the settings page; the summary's "Your account" card keeps its surface.

## Rulings

- **P4-R11 Crunchyroll stands in by Tubi and Tapas.** Its home page answered the screenshot with a Cloudflare bot check, so it is not a usable public reference; Tubi (named shelf rows on a dark canvas) and Tapas (comic tiles) cover the same pattern. *Cost:* none.
- **P4-R12 The settings components extend `App\Livewire\SettingsSection`.** PHPStan reads `app/` only, so a trait used only from the single-file components under `resources/views` is reported as unused and never analysed (`trait.unused`), which would fail `composer test`. The abstract base class uses `SavesToggles` and `RequiresRecentPassword`, so both are analysed; the traits keep the names Phase 7 and 9 expect. *Cost:* none.
- **P4-R13 The D2-18 storyboard shows the real dialog, not a throwaway static page.** The phase was built in one run with no owner answer pending (P4-R9), so the four frames were taken from the implemented flow at 1280 and 375 (`mp2-phase-4-flow/`). *Cost:* none; if the owner wants another flow, only the prompt moves.
- **P4-R14 The "Saved." line is keyed per save.** `<x-settings.toggle-status>` keeps one `role=status` live region and draws the line inside it with `wire:key` set to a save counter, so each save is announced again and `settingToggle` starts a fresh 3 s timer (an Alpine component on the wrapper would keep its old state through a morph). *Cost:* none.
- **P4-R15 Signing out other sessions also replaces the remember-me token.** There is no `AuthenticateSession` middleware, so deleting the other session rows alone would let a device with a remember-me cookie sign itself back in. The action replaces the token, then `logoutOtherDevices` re-issues this device's cookie with it, then the other rows are deleted. The password is asked in the action's own dialog after the gate (the gate first, so the password field cannot be used to guess passwords without a recent confirmation). *Cost:* a second password prompt when the confirmation has run out.
- **P4-R16 Plain-language security labels.** "Enable 2FA" and "Disable 2FA" read "Turn on two-factor" and "Turn off two-factor", as in the storyboard; turning it off now says "Two-factor sign-in is off." *Cost:* none.
- **P4-R17 Each settings group is its own card, two to a row where there is room.** Fields were 700px wide at 1280 and 1440 (one 760px card per section). Now a section is its heading and description over `<x-settings.cards>`, a grid of `<x-settings.group>` cards with the Profile page's surface: one column on a phone, two from 768px, one from 1024px (the summary column takes the side), two from 1280px, so the page reads as two or three columns. Cards are about 340 to 500px wide and fields at most 448px (`max-w-md` on the Profile forms). A last card left alone in its row takes the whole row. The dialogs sit after the grid, since a Flux modal's `<ui-modal>` wrapper would take a cell. The Reading form's Save sits under its four cards; the language list is two columns. This changes the plan's "cards" constraint from one card per section to one per group; the 75rem width, the 360px summary and the section ids are unchanged. *Cost:* the cards in a row share the taller one's height.
- **P4-R18 Reading, Privacy and Account keep one column; Profile and Security are two to a row.** The owner named no section, so the split follows what each holds. Profile and Security are short cards of fields and buttons, where two to a row keeps fields a standard width. Reading is one form with one Save over long lists (languages, genre families that open into subgenres, theme chips), Privacy is switches with their descriptions, and Account is one danger card: they read top to bottom, so their cards stack at every width, as before P4-R17, and the language list is one column again. `<x-settings.cards :columns="1">` sets it, so moving a section is one attribute. *Cost:* none.
- **P4-R19 Profile and Security are one card each; every section is one column.** Profile and Security stay separate sections, each a single card (`<x-settings.card>`) with its groups (`<x-settings.group plain>`) set off by hairlines; Reading, Privacy and Account keep a card per group (`<x-settings.cards>`, now always one column). The two-column grid of P4-R17 is gone; Profile's fields stay at most 448px (`max-w-md`). *Cost:* none.
- **P4-R20 Settings has no change-password section.** The owner moved changing the password to the sign-in pages' reset flow ("Forgot your password?", which is for signed-out visitors). The Password group, its dialog, `updatePassword`, `resetPasswordForm` and their fields and tests are removed; `PasswordValidationRules` stays for the sessions sign-out. Security now holds two-factor, passkeys and sessions, so the page shows it only when one of those is there (otherwise it was an empty card). *Cost:* a signed-in reader who wants a new password signs out and uses the reset email.
- **P4-R21 The Profile section's card is bare.** `<x-settings.card bare>` drops the background, the border and the side padding, so Name and Email and Reading Profile sit on the page under the Profile heading, aligned with it and still split by a hairline; the first and last group lose their outer padding. Security's card and the other cards keep the Profile page's surface, and the browser test says which card is bare. *Cost:* none.

## Task log

| Task | Commits | Notes |
|---|---|---|
| 4.1 Design references | 33143f8 | 18 notes in four groups (settings, admin, reader, shelves) and the README; screenshots stay local (`.gitignore`). P4-R11. |
| 4.2 Header leaves at the FAQ | f8d138e | `landingChrome.pastFaq` from one observer on a tall invisible region below the sentinel (a 1px target was missed on long jumps); header inert and hidden past the FAQ. |
| 4.3 Two-column FAQ | 82a2743 | First question open; one card open across both columns; new `LandingFaqTest`. |
| 4.4 Sticky CTA | 3a8f7f9 | Guests on phones; hidden with the header; `viewport-fit=cover` on the landing layout only (P4-R10); scroll padding so it never covers a focused control. |
| 4.5 One settings page | 29b1eff | Five sections, old URLs redirect with their guards (P4-R8); each section refuses in `boot()`; security actions need a recent confirmation server-side; recovery codes load only on request. |
| 4.6 Toggles save at once | 35e9b95 | `SavesToggles`, roll back on failure, white Save buttons (P4-R3), 44px switch rows. P4-R12, P4-R14. |
| 4.7 Password dialog | d94543f | `$store.passwordGate`, `<x-settings.password-dialog>`, change password in its own dialog; storyboard in `mp2-phase-4-flow/`. P4-R13, P4-R16. |
| 4.8 Summary column | b096345 | "Your account" and "Your choices", following `setting-saved`; page-level browser checks. |
| 4.9 Active sessions | cea119c | `DeviceLabel`, the Sessions group, "Sign out other sessions". P4-R15. |
| Review fix | 9e0fa45 | "Add passkey" and "Register passkey" were still red; a test now reads every button on the settings page. |
| Desktop layout (owner) | a46a3bd | P4-R17: one card per group in a two-column grid, fields at most 448px; before and after in `docs/screenshots/mp2-phase-4/settings-layout/`. |
| One column for some sections (owner) | c046a5d | P4-R18: Reading, Privacy and Account stack in one column; screenshots updated. |
| One card for Profile and Security; no change password (owner) | 7491159 | P4-R19, P4-R20; screenshots updated. |
| Bare Profile card (owner) | 437ed5a | P4-R21; screenshots updated. |
