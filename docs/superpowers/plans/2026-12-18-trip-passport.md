# Trip passport Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A joiner gets a passport page with one stamp for each place they have been, and the same stamp drawn on the story picture of each trip.

**Architecture:** Stamps are computed from bookings when the page opens, by the same rule as the Your Philippines map (no table, no migration). A new `PassportStamps` support class returns them; a Livewire page and a Blade stamp component show them; `TripCard::data` hands the booking's stamp to `share-trip.js`, which draws it on all three picture styles.

**Tech Stack:** Laravel 12, Livewire 3.8 (Alpine bundled), Tailwind 3.4, Vite, Pest 3, Dusk. No new dependencies.

**Spec:** `docs/superpowers/specs/2026-12-18-trip-passport-design.md`

## Global Constraints

- Master only, no branches or worktrees. Commit after each task: Conventional Commits prefix (`feat:`), short imperative lowercase subject, **no AI or co-author line**. Push after Task 4.
- Targeted tests only; never the full suite. Build assets with Herd node: `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$HOME/Library/Application Support/Herd/bin:$PATH"` then `npm run build`.
- One Dusk run at a time (it swaps `.env`): run it with `zsh /private/tmp/claude-501/s/605020999265/scratchpad/dusk.sh <args>` if that script still exists, otherwise start `DB_DATABASE=terra_dusk APP_URL=http://127.0.0.1:8030 PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port=8030 --no-reload &` yourself, and stop only that process afterwards. Afterwards `grep ^APP_URL .env` must read `https://terra.test`.
- Never write to the dev database `terra`. Feature tests use the test database as the rest of the suite does.
- Look: Geist, no serif, no emoji, sentence case, white page, flat joiner section (`x-flat-section`), brand colours `ink`, `pine`, `moss`, `terra`, `cream`. AA contrast for every word, 44px minimum targets, phone first.
- Dates on stamps are in `Asia/Manila` (the app's own timezone is UTC).
- A stamp on the picture is an opaque disc, so its contrast never depends on what is behind it: inked = `#BC4B26` disc with cream (`#F7F4EC`) ring and words; plain = cream disc with pine (`#2C3826`) ring and words.
- The picture data holds the viewer's name: it goes into the page with `@js` only (already so).

## Review Focus

Each line has its test in the task named after it.

1. A booking on a trip whose place has no name gives no stamp and no error. (Task 1)
2. A departure at 17:00 UTC on 30 Nov is 1 Dec in Manila: the stamp says DEC, not NOV. (Task 1)
3. A guest booking (no `joiner_id`) never makes a stamp, for anyone, including the person holding its booking link. (Tasks 1 and 4)
4. A place id the joiner has no stamp for, sent to `select`, leaves the panel closed. (Task 2)
5. A stamp's tilt is the same on every visit. (Task 1)

---

### Task 1: The stamps

**Files:**
- Modify: `app/Support/VisitedProvinces.php` (lift the booking rule out of `counted()`)
- Create: `app/Support/PassportStamps.php`
- Test: `tests/Feature/PassportStampsTest.php`

**Interfaces:**
- Produces on `VisitedProvinces`: `public static function bookings(User $user): Builder`. Reservations joined to `trip_departures`, with the rule only: own (`joiner_id` = the user, never null), `status` confirmed, `starts_at` before now, departure not cancelled. `counted()` becomes `bookings()` plus the province join; its behaviour and `VisitedProvincesTest` do not change.
- Produces on `PassportStamps` (all static):
  - `for(User $user): Collection` of arrays, latest visit first, one for each `trips.place_id`: `place_id: int`, `name: string`, `province: ?string` (label), `first: CarbonImmutable`, `last: CarbonImmutable` (Manila, of the departures' `starts_at`), `when: string` (the last visit as `DEC 2026`, upper case), `trips: int` (distinct trips), `inked: bool` (any participant of any counted booking there has `checked_in_at`), `tilt: int` (`place_id % 17 - 8`), `bookings: list<array{token: string, title: string, date: string}>` (`public_token`, trip title, `j M Y` in Manila; latest first).
  - `forBooking(Reservation $booking): ?array{name: string, when: string, inked: bool}`: that one booking's stamp, null when it is a guest booking, not confirmed, not started, on a cancelled departure, or its place has no name. `when` is its own departure's month and year; `inked` is whether a participant of this booking was scanned.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PassportStampsTest.php`. Use its own helper `stampBooking(User $user, array $place = [], array $departure = [], array $booking = []): Reservation` (a trip on `Place::factory()->inProvince('benguet')->create($place)`, a departure with `starts_at` 7 days ago, a confirmed `Reservation` with `joiner_id` the user; later arrays override). Tests, each name starting `it('`:
  - counts a confirmed started booking: one stamp, `name` is the place name, `trips` 1, `province` is `Benguet`.
  - skips each of: `status` pending, departure `status` cancelled, `starts_at` tomorrow, someone else's booking, a guest booking (`joiner_id` null).
  - two trips to one place give one stamp with `trips` 2, `first` the earlier date, `last` the later, `bookings` of length 2 latest first.
  - two places give two stamps, the later visit first.
  - a trip taken down (`status` draft) still stamps.
  - `inked` is false with no check-in and true after `ReservationParticipant::factory()->create(['reservation_id' => $r->id, 'checked_in_at' => now()])`.
  - a place named `''` gives no stamp and no exception (Review Focus 1).
  - a departure at `2026-11-30 17:00:00` UTC gives `when` `DEC 2026` (Review Focus 2); call `Carbon::setTestNow('2026-12-20')` first so that date is in the past, and reset it after.
  - `tilt` for place id 1 is -7, and is the same on two calls (Review Focus 5).
  - `forBooking` returns `['name' => …, 'when' => …, 'inked' => false]` for a counted booking, and null for a guest booking, a pending one, and a future one (Review Focus 3).

- [ ] **Step 2: Run to verify it fails**

Run: `vendor/bin/pest tests/Feature/PassportStampsTest.php`
Expected: FAIL, `Class "App\Support\PassportStamps" not found`.

- [ ] **Step 3: Implement** `VisitedProvinces::bookings()` (move the `where` lines and the `trip_departures` join out of `counted()`, which calls it), then `PassportStamps` with the two methods above. Join `trips` and `places` onto `bookings()`, eager-load `departure.trip` and `participants`, group in PHP by place. No new query helper elsewhere.

- [ ] **Step 4: Run to verify it passes, and that the map's rule is unchanged**

Run: `vendor/bin/pest tests/Feature/PassportStampsTest.php tests/Feature/VisitedProvincesTest.php`
Expected: all pass.

- [ ] **Step 5: Commit**

```bash
git add app/Support/VisitedProvinces.php app/Support/PassportStamps.php tests/Feature/PassportStampsTest.php
git commit -m "feat: work out a joiner's passport stamps from their bookings"
```

---

### Task 2: The passport page

**Files:**
- Create: `app/Livewire/Joiner/Passport.php`, `resources/views/livewire/joiner/passport.blade.php`, `resources/views/components/passport-stamp.blade.php`
- Modify: `routes/web.php` (beside `my.map`)
- Test: `tests/Feature/PassportPageTest.php`, `tests/Browser/PassportFlowTest.php`

**Interfaces:**
- Consumes: `PassportStamps::for(User): Collection` (Task 1).
- Produces: route `GET /my-passport` named `my.passport`, `auth` middleware; `App\Livewire\Joiner\Passport` with `#[Locked] public ?int $selected = null` and `public function select(?int $placeId): void`, which sets it only when the signed-in user has a stamp for that place id, else leaves it null; a host is redirected to `host.dashboard` in `mount()`, as `Joiner\Map` does. Blade component `<x-passport-stamp :name :when :inked :tilt />` for a stamp and `<x-passport-stamp empty />` for a dashed empty ring, both SVG, `viewBox` square, width from the parent.
- Page contract (the test and Dusk rely on these `dusk` hooks): `passport-count` (the "3 stamps" line), `passport-stamp-{placeId}` (a `<button>` per stamp, `wire:click="select({id})"`), `passport-empty` (the no-stamps invitation, with link `passport-explore` to `route('trips.index')`), `passport-panel` (open panel: place, province, the dates, and an "Open booking" link to `route('reservations.show', $token)` for each booking), `passport-close`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PassportPageTest.php` (Livewire, `Livewire::actingAs($joiner)->test(Passport::class)`; reuse nothing from other test files: make bookings with `Reservation::factory()->confirmed()` as in Task 1's helper):
  - a guest `get(route('my.passport'))` redirects to login; a host `get` redirects to `route('host.dashboard')`.
  - with two stamps: sees both place names and `2 stamps`; with one: `1 stamp`.
  - with none: sees `Your first stamp comes after your first trip`, the `passport-explore` link, and no `passport-stamp-` button.
  - `select($placeId)` of the joiner's own stamp opens the panel: sees the trip title, the date, and the link to `route('reservations.show', $booking->public_token)`.
  - `select(999999)` and `select` of another joiner's place leave `selected` null and show no panel (Review Focus 4).
  - the dashed empty rings are not buttons: the page has exactly one `button` with `passport-stamp-` for each stamp (count the matches).
  - the inked stamp renders `text-terra` and the plain one `text-pine` (assert on the rendered HTML of each).
  
  Dusk, `tests/Browser/PassportFlowTest.php` (`DatabaseTruncation`, as `TripMapTest`): sign in a seeded joiner with one past booking at "Mount Pulag"; visit `/my-passport`; see `passport-stamp-{id}`; click it; see `passport-panel` containing the trip title; press Escape (via keyboard actions, not `sendKeys` to a field) and see the panel gone after two animation frames (wait with `waitUntilMissing`). At a 375px-wide window the stamp button is at least 44px tall.

- [ ] **Step 2: Run to verify it fails**

Run: `vendor/bin/pest tests/Feature/PassportPageTest.php`
Expected: FAIL, route `my.passport` not defined.

- [ ] **Step 3: Implement** the component, route, view and stamp component. The view follows `livewire/joiner/map.blade.php`: `mx-auto w-full max-w-6xl px-5 py-8 sm:px-8`, a header with `Your passport` and the count line, the grid (`grid-cols-2 sm:grid-cols-3 lg:grid-cols-4`), empty rings up to a full row and at least 6 slots, labelled "Your next place" for screen readers only (`aria-hidden` on the ring itself). The panel is below the grid on a phone and beside it from `lg`, as the map's panel is; Escape and `passport-close` clear `selected`, and focus goes to the panel title when it opens and back to the stamp that opened it when it closes. The stamp SVG: a ring with an inner ring, the name at most two lines shrunk to fit inside, `when` below it, rotated by `tilt` degrees; `text-terra` when inked, `text-pine` when not; the full place name in the button's `aria-label` with "inked" or not left out (the colour is not information a screen reader needs).

- [ ] **Step 4: Run to verify it passes**

Run: `vendor/bin/pest tests/Feature/PassportPageTest.php` then the Dusk test alone.
Expected: all pass; `grep ^APP_URL .env` is `https://terra.test`.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Joiner/Passport.php resources/views/livewire/joiner/passport.blade.php resources/views/components/passport-stamp.blade.php routes/web.php tests/Feature/PassportPageTest.php tests/Browser/PassportFlowTest.php
git commit -m "feat: add a passport page with a stamp for each place a joiner has been"
```

---

### Task 3: Ways in

**Files:**
- Modify: `resources/views/components/site-tabbar.blade.php`, `resources/views/livewire/joiner/dashboard.blade.php` (the Your Philippines link, around line 56), `resources/views/livewire/joiner/map.blade.php` (header), `resources/views/livewire/joiner/passport.blade.php` (header)
- Test: `tests/Feature/PassportPageTest.php` (add)

**Interfaces:**
- Consumes: route `my.passport` and `PassportStamps::for` (Tasks 1 and 2).
- Produces: nothing a later task uses.

- [ ] **Step 1: Write the failing tests** (append to `PassportPageTest.php`):
  - a joiner `get(route('my.trips'))` sees a link to `route('my.passport')` with text `Your passport`, and the dashboard link's `dusk="my-passport"` carries the stamp count.
  - a joiner `get(route('my.map'))` sees a link to `route('my.passport')`; `get(route('my.passport'))` sees a link to `route('my.map')`.
  - the phone Actions tray lists `Your passport` for a joiner and does not for a host or a guest (`get(route('trips.index'))` as each).
  - on `my.passport` the phone bar's Home tab is lit like on `my.map` (`routeIs` list includes `my.passport`).

- [ ] **Step 2: Run to verify it fails**

Run: `vendor/bin/pest tests/Feature/PassportPageTest.php`
Expected: the four new tests fail.

- [ ] **Step 3: Implement.** Tray: add `$go('Your passport', route('my.passport'), $ico['passport'])` after Your Philippines in the joiner's list; add an `'passport'` entry to the `$ico` array (a plain outline stamp or booklet in the same 24-unit stroke style as the others), and `'my.passport'` to the `$mine` `routeIs`. Dashboard: a second pill like the Your Philippines one, with the count badge. Map and passport headers: one quiet text link to each other (min 44px target).

- [ ] **Step 4: Run to verify it passes**

Run: `vendor/bin/pest tests/Feature/PassportPageTest.php tests/Feature/SiteTabbarTest.php` (skip the second file if it does not exist; run any existing test whose name mentions the tabbar or `my.map` links).
Expected: pass.

- [ ] **Step 5: Commit**

```bash
git add resources/views tests/Feature/PassportPageTest.php
git commit -m "feat: link the passport from the dashboard, the map and the phone actions"
```

---

### Task 4: The stamp on the trip picture

**Files:**
- Modify: `app/Support/TripCard.php`, `resources/js/share-trip.js`
- Test: `tests/Feature/TripCardTest.php` (add), `tests/Browser/TripCardFlowTest.php` (add)

**Interfaces:**
- Consumes: `PassportStamps::forBooking(Reservation): ?array{name, when, inked}` (Task 1).
- Produces: `TripCard::data` returns a `stamp` key: `['name' => string, 'when' => string, 'inked' => bool]` for a joiner card whose booking counts, else `null` (always `null` for a host card). `share-trip.js` draws it in `paintPoster`, `paintPhoto` and `paintSticker`.

- [ ] **Step 1: Write the failing tests.** `TripCardTest.php` (uses its `cardTrip` and `cardSeats`): a joiner card for a confirmed booking with `joiner_id` set, on a departure in the past, has `stamp` with the place name `Mount Pulag`, `when` like `DEC 2026` and `inked` false; with a scanned participant `inked` is true; a host card has `stamp` null; a guest booking (`joiner_id` null) viewed by anyone has `stamp` null (Review Focus 3). Dusk in `TripCardFlowTest.php`: add constants for the stamp's centre `[x, y]` and radius for each style, which you decide in Step 3 and then copy here; for a joiner card on an inked booking the pixel just inside the disc's left edge, away from its words, reads `188,75,38,255` in the poster style; for a plain one it reads `247,244,236,255`; the existing test that no pixel in the side margins is anything but pine still passes (the stamp stays inside x 40 to 1040), and the existing foot-contrast test still passes.

- [ ] **Step 2: Run to verify it fails**

Run: `vendor/bin/pest tests/Feature/TripCardTest.php`
Expected: the new tests fail, `stamp` key missing.

- [ ] **Step 3: Implement.** In `TripCard::data` add `'stamp' => $as === 'joiner' && $booking ? PassportStamps::forBooking($booking) : null`. In `share-trip.js` add `drawStamp(ctx, stamp, { x, y, radius })` as an opaque disc by the colour rule in the Global Constraints, an inner ring, the place name (at most two lines, shrunk to fit) and `when`, rotated about -6 degrees; call it from each paint function when `card.stamp` is set. Pick each style's corner by looking at the rendered picture so that no word or figure sits under the disc and nothing leaves x 40 to 1040: the poster's top right over the province is the first thing to try, the photo style's top right under the province outline's corner or beside the logo, the sticker's bottom right by the logo. Record each centre and radius as constants in the Dusk test.

- [ ] **Step 4: Build and run**

Run: `npm run build` (Herd node), `vendor/bin/pest tests/Feature/TripCardTest.php tests/Feature/TripCardPanelTest.php`, then the Dusk `TripCardFlowTest` alone.
Expected: all pass. Open a joiner card in the three styles in a browser once and look: the stamp is legible and covers nothing.

- [ ] **Step 5: Commit and push**

```bash
git add app/Support/TripCard.php resources/js/share-trip.js tests/Feature/TripCardTest.php tests/Browser/TripCardFlowTest.php
git commit -m "feat: stamp the joiner's trip picture with the place's passport stamp"
git push origin master
```

Then add a memory note `project-trip-passport.md` (what was built, the rule, the traps found) and its line in `MEMORY.md`.
