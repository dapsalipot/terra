# joinr.ph Rename Plan

**Goal:** the product is renamed from Tarana to **joinr.ph** everywhere people can see it. The user asked: "replace the brand name to joinr.ph".

## How to write the name
Always `joinr.ph`, all lowercase, wherever "Tarana" appeared as the product's name: page titles (`joinr.ph · Hosts`), headings, copy, buttons, emails and subjects, flash messages, admin screens, calendar and share text, `og:site_name`, the check-in pass label, the takedown notice ("Taken down by joinr.ph.").

## Logo
- Keep the summit-sign mark and the Fredoka word. The word is "joinr" in the current text colour followed immediately (no space) by ".ph" in the brand terracotta `text-terra` (#BC4B26) on both light and pine backgrounds (the user's choice, 2026-11-30). Terracotta on pine is about 2.4:1; WCAG 1.4.3 exempts logotypes, so the contrast audit exempts only the wordmark's own text. Screen readers and copy-paste must get "joinr.ph".
- The email header shows the same two-colour word with inline styles.
- The default share image `public/images/og-card.png` (1200x630) carries the word: redraw it to match its current design with the new two-colour word.
- The favicon, app icon and email icon have no text: leave them.

## Words
- Footer story replaces the "Tara na" origin line with: "In the Philippines, a joiner is someone who joins a group trip. joinr.ph is where joiners find their next one."
- The login panel headline "Tara na." becomes "Sama ka?".

## Names in files and data
- Download names start with `joinr-` instead of `tarana-` (pass images, trip and host QR images, calendar files).
- Calendar `PRODID` becomes `-//joinr.ph//Trips//EN`; the organiser fallback name becomes `joinr.ph`.
- The tab bar's browser storage key becomes `joinr.tab.*`.
- Reserved handles: add `joinr` and `joinrph`; keep `tarana` and `terra` reserved.
- `APP_NAME=joinr.ph` in `.env.example`, and in the local `.env` and `.env.dusk.local` (change that one line only; never print other values).
- The fake-data seeder's admin is named "joinr.ph Admin". Existing database rows are not rewritten.
- Docs people use (`docs/DEPLOY.md`, `docs/DUSK.md`, a README if it names the product) say joinr.ph; example production addresses become `https://joinr.ph`. Historical specs and plans under `docs/` are left as they are.

## Keep unchanged
The folder `~/Herd/terra`, the `terra.test` dev domain, the `terra` and `terra_dusk` databases, the `terra` colour token and every `terra` CSS class, the calendar UID suffix `@terra` (changing it would duplicate events in people's calendars), `@terra.test` seed email addresses, and migration files that have already run.

## Guard
A test fails if the old name comes back: no file under `app/`, `resources/`, `routes/`, `config/` or `database/seeders/` contains "tarana" or "Tara na" in any case, except the reserved-handle list; and the home page, Explore, Hosts, the login page, a trip page, a host page, the sign-in email and a calendar file render no "Tarana".

## Checks
- Update every test that expects the old name; do not weaken assertions.
- Pest: every test file that changed or that mentioned the old name.
- `npm run build`, then one Dusk run: `BrandTest|ContrastAuditTest|MobileNavTest|ReserveFlowTest|YourPhilippinesFlowTest`.
- Look at the home page and the login page on terra.test after the Dusk run, at desktop and phone width.
- Commits use `feat:`, `chore:`, `docs:` or `fix:` with no AI attribution. No push until the map and this rename have had their final review.
