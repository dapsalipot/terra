# Trip Story Cards Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A picture of one trip, made in the browser to post on a story, in three looks: a free poster, a free over-a-photo look, and a Premium compact see-through stats sticker; for a trip's host and for joiners after the trip has run.

**Architecture:** The map picture's drawing code (`resources/js/share-map.js`) moves its shared helpers into `story-art.js`. `App\Support\TripCard` hands a page the card's data (figures, wording, province outline) and says who may have one. An Alpine component `shareTrip` draws the three looks on a canvas, and an anonymous Blade component `trip-card-panel` is the button and the panel, placed on the host's trip page and on a joiner's booking page.

**Tech Stack:** Laravel 12, Livewire 3.8 + Alpine, Tailwind 3.4, Vite, Pest 3, Dusk (MySQL `terra_dusk`). Canvas 2D. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-02-trip-cards-design.md` (approved). Mock-ups of the looks: `.superpowers/sdd/2026-12-02-trip-cards/mock.js` and `mock-sticker.js` (git-ignored; made-up numbers).

## Global Constraints

- Drawn in the browser, in the way `share-map.js` does it. No new dependency and no new route, table or job.
- Sizes: poster and over-a-photo 1080 × 1920; sticker 760 × 600 with no background. File names `joinr-{trip-slug}-{poster|photo|sticker}.png`.
- The card's data goes into the page with `@js` and no other way (it holds a first name). The panel is `wire:ignore`, as the map's is.
- Poster and over-a-photo are free; the sticker is Premium (`User::isPremium()`). A free poster ends in the joinr.ph strip, a Premium poster in the logo alone.
- Figures are the trip's own, in the order Summit, Distance, Climbed, Time, Difficulty; a missing or zero figure is left out. No link and no QR code on any card.
- The over-a-photo look's photo is one the viewer picks on their device (never uploaded) or the trip's uploaded cover; never the stock picture (`Trip::cover_url` falls back to stock: use `cover_photo`).
- Brand type is loaded before drawing. Letter-spacing only where `ctx.letterSpacing` exists.
- Share through `navigator.share({ files })` where `canShare` allows it, else save the file.
- Dev mode: run only the Pest files and Dusk tests a step names. No full suite. Dusk swaps `.env` while it runs, so do not look at terra.test then.
- Tooling: `export PATH="/Users/danielsalipot/Library/Application Support/Herd/bin:$PATH"` for PHP; `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH"` before `npm run build`; Dusk through `.superpowers/sdd/dusk.sh <out-file> --filter '<regex>'` (a local helper that starts its own server on :8030 and writes the result, ending in `exit N`, to the file; `docs/DUSK.md` has the manual way). Do not run Pint on `routes/web.php`.
- Commits: Conventional Commit prefix, lowercase subject, no AI attribution line, on `master`, no branches or worktrees. Push after the last task.

## Review Focus

1. A trip with only some trail figures, or a figure of 0, never shows a blank or a zero. (Task 2)
2. A joiner cannot get a card before the trip has run, from a booking that is not confirmed, or on someone else's booking; a taken-down or draft trip gives its host none. (Tasks 2, 3, 5)
3. A very long trip name or place stays inside the poster's margins. (Task 3)
4. A place outside the Philippines, or with no province, draws a card with no outline and no error. (Tasks 2, 3)
5. A photo that cannot be opened leaves the panel working, and a chosen photo makes no request to the server. (Task 3)

---

### Task 1: Move the shared drawing helpers into `story-art.js`

**Files:**
- Create: `resources/js/story-art.js`
- Modify: `resources/js/share-map.js`
- Test: `tests/Browser/SharePictureFlowTest.php` (exists; it guards this move, no new test)

**Interfaces:**
- Produces, as named exports of `resources/js/story-art.js`: `WIDTH = 1080`, `HEIGHT = 1920`, `PINE`, `CREAM`, `INK`, `TERRA`; `type(size, weight = 400, family = 'Geist')`; `loadType(): Promise<void>`; `write(ctx, text, x, y, { size, weight, color, align, max, spacing })` (text shrunk until it fits `max`, default `WIDTH - 160`; `spacing` in px applied only when `'letterSpacing' in ctx`); `drawSign(ctx, x, y, size, post)`; `writeWord(ctx, x, y, size, color, baseline)`; `writeMark(ctx, x, y, size, color, centred)`; `shadow(ctx)`; `fileFrom(canvas, name): Promise<File|null>` (PNG); `send(file, fallback)` (the share sheet, calling `fallback` unless the user aborted); `download(file)`. Apart from `write`'s new `spacing` and these last three, they are the map picture's own, moved as they are; `fileFrom` is `draw()`'s `toBlob` step, and `send`/`download` are the component's methods, which close over `file` today, made free functions.

- [ ] **Step 1: Baseline.** Build, then run the map picture's browser test. `npm run build`, then `.superpowers/sdd/dusk.sh <out> --filter SharePictureFlowTest`. Expected: PASS, `exit 0`.
- [ ] **Step 2: Move.** Cut the constants and helpers named above (with `POST` and `BOARD`, which `drawSign` needs) out of `share-map.js` into `story-art.js` and import them there. `share-map.js` keeps what only the map uses (`VIEW`, `LAND`, `writeSummary`, `writeStats`, `stripes`, `mapWidth`, `shades`, `drawMap`, `drawShadowedMap`, the three painters and its Alpine component), and its `send()`/`download()` methods call the shared functions. No behaviour changes.
- [ ] **Step 3: Verify.** `npm run build`, then the same Dusk filter. Expected: PASS, `exit 0`, the same tests as in step 1.
- [ ] **Step 4: Commit.** `git add -- resources/js/story-art.js resources/js/share-map.js && git commit -m "build: share the story picture's drawing helpers"`.

---

### Task 2: The card's data, and who may have one

**Files:**
- Create: `app/Support/TripCard.php`
- Modify: `app/Support/TrailStats.php`
- Test: `tests/Feature/TripCardTest.php`; existing `tests/Feature/JoinerDashboardTest.php` and the share picture's Pest tests must still pass

**Interfaces:**
- Produces: `TrailStats::forTrip(Trip $trip): array{ascent: ?int, distance: ?float, hours: ?float, peak: ?int, difficulty: ?int}`: ascent, distance and hours summed over `hikeDetails`; peak (`masl`) and difficulty (the 1–9 `TripHikeDetail.difficulty`, not `Trip::effective_difficulty`, which is a label) the highest; each null when no stop filled it, by `summarise()`'s own rule (`filled()`). `TrailStats::summarise()` takes each trip's figures from it, and its result does not change.
- Produces: `TripCard::data(Trip $trip, ?User $viewer, string $as, ?Reservation $booking = null): array`, `$as` being `'host'` or `'joiner'`:

```php
['as' => 'joiner', 'premium' => false, 'slug' => 'pulag-sunrise-climb',
 'title' => 'Pulag Sunrise Climb', 'place' => 'Mount Pulag', 'name' => 'Daniel',   // a joiner's first name; null on a host's card
 'where' => 'Benguet, Philippines',  // the province's label, then the place's country, as in the approved mock-up; a place with no province shows its country alone
 'date' => '14 DEC 2026',                   // '14–16 DEC 2026' over days of one month, '30 DEC – 2 JAN 2027' across months
 'top' => 'DANIEL · 14 DEC 2026',           // a host's: 'HOSTED BY RIDGELINE CLUB · 14 DEC 2026'
 'line' => 'Daniel, with Ridgeline Club and 11 other joiners',  // a host's: 'Hosted by Ridgeline Club, 12 joiners'
 'host' => 'Ridgeline Club', 'joiners' => 12,
 'trail' => true,                           // any trail figure exists; false sets the place name larger on the poster
 'figures' => [['label' => 'Summit', 'value' => '2,922 m'], …],   // the main row, at most 3
 'more' => [['label' => 'Time', 'value' => '9 h'], …],            // the poster's second row, at most 3
 'outline' => 'M210.2 …',                    // Provinces::paths() entry for the place's province, else null
 'cover' => '/storage/…']                    // the host's uploaded cover (cover_photo), else null
```

  Values: `2,922 m`, `14.2 km` (one decimal, `.0` dropped), `1,100 m`, `9 h` (`9.5 h`), `4 / 9`. A figure that is null or 0 is left out. `more` takes the remaining trail figures, then `Days` (value `3`: the departure's `spanDays()`, only when `isMultiDay()`) then `With` (`12 joiners`, when any), up to 3; a trip with no trail figure has those two in `figures` instead, and an empty `more`. `name` for a joiner: the booking's `contact_first_name`, else the viewer's `first_name`, else the first word of their `name`. `joiners` is the sum of `party_size` of confirmed reservations on the trip's one departure (`$trip->departure`).
- Produces: `TripCard::hostMay(?User $viewer, Trip $trip): bool` (the trip's host and `$trip->status === 'published'`) and `TripCard::joinerMay(?Reservation $booking): bool` (`$booking->status === 'confirmed'` and its departure's `status === 'completed'`).

- [ ] **Step 1: Write the failing tests** (`TripCardTest`, using `discoverTrip()` from `tests/Pest.php`; trail figures through `$trip->destinations()->sole()->hikeDetail()->create([...])` as `tests/Feature/SharePictureTest.php` does, a second stop as `tests/Feature/JoinerDashboardTest.php` does near line 1116; `TripDeparture::factory()->completed()` and `Reservation::factory()->confirmed()` for the booking cases):

```php
it('lists the figures in order, three in the main row and the rest in the second', function () {
    // masl 2922, distance 14.2, ascent 1100, hours 9, difficulty 4, a one-day trip with 12 confirmed seats
    // figures: Summit 2,922 m · Distance 14.2 km · Climbed 1,100 m; more: Time 9 h · Difficulty 4 / 9 · With 12 joiners
});
it('leaves a missing figure, and a figure of 0, out', function () { /* masl 2922 and hours 9 only, ascent 0: Summit, Time; no Climbed */ });
it("sums a traverse's stops and takes its highest summit and hardest stop", function () { /* two stops */ });
it('shows Days and joiners where a trip has no trail figures', function () { /* 3 days, 12 seats: figures Days 3 · With 12 joiners; more [] */ });
it('forms the date', function () { /* '14 DEC 2026', '14–16 DEC 2026', '30 DEC – 2 JAN 2027' */ });
it('counts confirmed seats only', function () { /* pending and cancelled bookings add nothing */ });
it('words a joiner\'s card and a host\'s', function () { /* name, top, line for both; one joiner: no "and … other" */ });
it('draws the province outline, or none outside the Philippines', function () { /* inProvince('benguet') → Provinces::paths() 'd'; a place with no province → null; where = country */ });
it('offers the cover only when the host uploaded one', function () { /* cover_photo set → its URL; null → null, never the stock picture */ });
it('flags a Premium viewer, and not a guest or a free viewer', function () { /* premium true only when the viewer isPremium() */ });
it('says who may have a card', function () {
    // hostMay: the host of a published trip yes; another host, a joiner, a guest, a draft or taken-down trip no
    // joinerMay: confirmed + completed yes; pending, cancelled, confirmed on an open departure, null no
});
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/TripCardTest.php`. Expected: FAIL (`TripCard` not found).
- [ ] **Step 3: Implement `TrailStats::forTrip()`, move `summarise()`'s per-trip loop onto it, and write `app/Support/TripCard.php`** with the signatures above. A figure counts only when it is greater than 0.
- [ ] **Step 4: Run the file plus `tests/Feature/JoinerDashboardTest.php` and the share picture's Pest tests** (`grep -l SharePicture tests/Feature`). Expected: all pass.
- [ ] **Step 5: Commit.** `git commit -m "feat: gather a trip's card data and say who may have one"`.

---

### Task 3: The poster and the over-a-photo look, on a host's trip page

**Files:**
- Create: `resources/js/share-trip.js`, `resources/views/components/trip-card-panel.blade.php`
- Modify: `resources/js/app.js` (register `shareTrip`), `resources/views/livewire/trips/show.blade.php` (the host's share bar, about line 38)
- Test: `tests/Feature/TripCardPanelTest.php`, `tests/Browser/TripCardFlowTest.php`

**Interfaces:**
- Consumes: Task 1's `story-art.js` exports; Task 2's `TripCard::data()` and `hostMay()`.
- Produces: Alpine component `shareTrip(card)` (`style`, `tone`, `ready`, `error`; `start()`, `choose(style)`, `chooseTone(tone)`, `draw()`, `send()`, `download()`, `pickPhoto(event)`, `useCover()`), registered in `app.js`. The panel `<x-trip-card-panel :card="$card" />` renders a button (label "Share a picture" for a host, "Share this trip" for a joiner), a preview `<canvas>`, the style buttons, the photo controls, the Share button and the free viewer's Premium note with `<livewire:premium.go-button>`, in the structure of `resources/views/livewire/joiner/partials/share-map.blade.php`: an outer `x-data="{ sharing: false }"`, the drawing inside `wire:ignore`, and for a free viewer the Premium note with `<livewire:premium.go-button key="go-premium-card" />` as a sibling outside `wire:ignore`. Unlike the map's, the photo look is free here, so its photo controls show for everyone. In this task the sticker chip is always the locked one (disabled, "· Premium"); Task 4 makes it live for Premium viewers. Hooks: `card-open`, `card-canvas`, `card-style-poster`, `card-style-photo`, `card-style-sticker`, `card-tone-light`, `card-tone-dark`, `card-photo` (the file input), `card-cover` (shown only when `card.cover`), `card-send`, and on the wrapper `data-card-ready` (the look drawn, or null) and `data-card-file` (the file name).
- The poster follows the mock-up: the `top` line, the province outline in terracotta with a cream edge (omitted without `card.outline`; the trip title is then set larger), `place` large (larger still when `trail` is false), `where`, the trip title, the host, the `figures` row, the `more` row, then the joinr.ph strip (free) or the logo (Premium). The photo look: the photo (their pick, or the cover) cropped to fill, a shade at least 70% ink from y = 1360, logo top left, the outline small at the top right (omitted without one), and on the foot the trip title with `date`, `place`, `where`, the `figures` row and `line`. Before a photo is chosen it asks for one, as the map's does. The sticker is Task 4.

- [ ] **Step 1: Write the failing tests.** Pest (`TripCardPanelTest`): the host of a published trip sees `dusk="card-open"` and "Share a picture" on `trips.show`; a joiner, a guest, another host, and the host of a draft or archived trip do not; the page's HTML holds the card's data only through the `@js` call (`assertSee` the trip title inside `shareTrip(`). Dusk (`TripCardFlowTest`, a free host, a trip with figures; `onScreen` from `DuskTestCase`; model the pixel reads on `SharePictureFlowTest`):

```php
public function test_a_free_host_gets_the_poster_and_the_photo_look(): void { /* 390x844: open; canvas 1080x1920; (5,5) is '44,56,38,255'; the poster's strip: (20,1800) is cream '247,244,236,255';
   style-photo and style-poster enabled, style-sticker disabled; card-send enabled; data-card-file 'joinr-{slug}-poster.png' */ }
public function test_a_premium_poster_ends_in_the_logo_alone(): void { /* turnPremiumOn(): (20,1800) is pine '44,56,38,255' */ }
public function test_the_photo_look_reads_over_a_white_photo_and_the_photo_stays_on_the_device(): void {
    /* choose the photo look, attach a white JPEG made with GD: ready 'photo'; the lowest contrast of the foot's words >= 4.5 (the map test's LOWEST_CONTRAST approach);
       no performance entry for the upload; a broken file shows the error and leaves data-card-ready 'photo' */ }
public function test_the_trips_own_photo_is_offered_only_when_the_host_uploaded_one(): void { /* with a cover: card-cover present, click, ready 'photo'; without: absent */ }
public function test_a_very_long_title_stays_inside_the_margins(): void { /* a 120-character title: for y in 0..1690, columns 0..39 and 1040..1079 hold only pine */ }
public function test_a_place_with_no_province_draws_without_an_outline(): void { /* a place with province null: ready 'poster', then ready 'photo' after a photo, no console error */ }
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/TripCardPanelTest.php`, then `.superpowers/sdd/dusk.sh <out> --filter TripCardFlowTest`. Expected: FAIL (no panel).
- [ ] **Step 3: Implement `share-trip.js` (poster, photo and the shared send/download), the panel component, the `app.js` registration, and the host's button in the share bar** (`@if(\App\Support\TripCard::hostMay(auth()->user(), $trip))`, the card from `TripCard::data($trip, auth()->user(), 'host')`, inside the bar beside `<x-share-panel>`). `npm run build`.
- [ ] **Step 4: Run both test sets again, then the map picture's `SharePictureFlowTest`.** Expected: PASS, `exit 0`.
- [ ] **Step 5: Look at the host's trip page at 390 and 1280 wide** (screenshots from the plain URL with local data; each look drawn once). Fix anything cut off.
- [ ] **Step 6: Commit.** `git commit -m "feat: let a host share a trip as a poster or over a photo"`.

---

### Task 4: The Premium stats sticker

**Files:**
- Modify: `resources/js/share-trip.js`, `resources/views/components/trip-card-panel.blade.php`
- Test: `tests/Browser/TripCardFlowTest.php`

**Interfaces:**
- Consumes: Task 3's `shareTrip` and panel; `card.premium`.
- Produces: the sticker look (`style === 'sticker'`): a 760 × 600 canvas with nothing behind it: trip title in small capitals, the place large, `where`, a short rule, the `figures` row, `date · N joiners`, the logo, all centred, as in `.superpowers/sdd/2026-12-02-trip-cards/mock-sticker.js`. Light tone: white text with a soft shadow; dark tone: ink text with a white glow. Light/dark buttons show only while the sticker is chosen. The preview box is wider while the sticker is chosen (the map's `max-w-[270px]` suits a story-shaped picture, not 760 × 600). For a free viewer the sticker button is disabled with "· Premium" and the panel shows "Premium adds the stats sticker." with the Go Premium button, as the map's does.

- [ ] **Step 1: Write the failing tests** (Dusk):

```php
public function test_premium_gets_a_small_see_through_sticker(): void {
    /* turnPremiumOn(); choose the sticker: canvas 760x600; alpha 0 at (5,5), (755,5), (5,595), (755,595); more than 5000 pixels with alpha > 200;
       data-card-file 'joinr-{slug}-sticker.png' */ }
public function test_the_dark_tone_draws_dark_text(): void { /* the mean red of pixels with alpha > 200 is above 200 in light and below 100 in dark */ }
public function test_a_free_viewer_sees_the_sticker_locked_with_the_premium_note(): void { /* disabled, its text holds 'Premium', 'Premium adds the stats sticker.' is shown, the tone buttons are not */ }
```

- [ ] **Step 2: Run to confirm failure.** `.superpowers/sdd/dusk.sh <out> --filter TripCardFlowTest`. Expected: the three new tests FAIL.
- [ ] **Step 3: Implement the sticker painter and the tone switch** (resize the canvas to 760 × 600 for it and back to 1080 × 1920 for the others, before drawing), and the locked state and note in the panel. `npm run build`.
- [ ] **Step 4: Run `TripCardFlowTest` and `SharePictureFlowTest`.** Expected: PASS, `exit 0`.
- [ ] **Step 5: Look at the sticker on a bright and a dark photo** (a screenshot of the panel and of the file over each) and fix the shadow strength if the words fade.
- [ ] **Step 6: Commit.** `git commit -m "feat: add the premium stats sticker to trip cards"`.

---

### Task 5: A joiner's card, on their booking page

**Files:**
- Modify: `resources/views/livewire/reservations/show.blade.php` (in the header, under the status line, about line 78)
- Test: `tests/Feature/TripCardPanelTest.php`, `tests/Browser/TripCardFlowTest.php`

**Interfaces:**
- Consumes: Task 2's `TripCard::joinerMay()` and `data(…, 'joiner', $reservation)`; Task 3's panel.

- [ ] **Step 1: Write the failing tests.** Pest: on a booking's page (`reservations.show`, by its token) `dusk="card-open"` and "Share this trip" show for a confirmed booking on a completed departure, as a guest by the link and as the signed-in joiner; they do not for a pending, a cancelled or a confirmed booking on a departure that is still open; the card's `name` is the booking's contact first name. Dusk: a guest opens their completed booking, opens the panel, and the poster is drawn (1080 × 1920, `(5,5)` pine).
- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/TripCardPanelTest.php`, then Dusk `--filter TripCardFlowTest`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement.** In the header, `@if(\App\Support\TripCard::joinerMay($reservation))` the panel with `TripCard::data($trip, auth()->user(), 'joiner', $reservation)`.
- [ ] **Step 4: Run the Pest file, `tests/Feature/TripCardTest.php`, and `TripCardFlowTest`, then the booking page's own tests** (`grep -l "reservations.show" tests/Feature`). Expected: all pass. `npm run build` first.
- [ ] **Step 5: Commit and push.** `git commit -m "feat: let a joiner share a finished trip from their booking"`, then `git push origin master`. In the final message list every file run and say nothing else was.
