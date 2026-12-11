# Google Maps for pickup and drop-off points: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Hosts set a pin by searching or tapping a Google map, and joiners get the pickup map and Directions on their booking page and in their emails.

**Architecture:** One browser key (`GOOGLE_MAPS_KEY`) read through a small `App\Support\GoogleMaps` helper. Display maps use Google's Embed API, the picker uses the Maps JavaScript API plus Places Autocomplete, loaded lazily in the host dialog only. With no key every feature falls back to today's behaviour.

**Tech Stack:** Laravel 12, Livewire 3, Alpine, Pest. No new packages, no schema change.

**Spec:** `docs/superpowers/specs/2026-12-11-google-maps-design.md`

## Global Constraints

- Env var `GOOGLE_MAPS_KEY`, read as `config('services.google.maps_key')`. Blank or whitespace means "no key".
- No migration: pins stay in the existing `lat` and `lng` columns.
- Tests never contact Google. With no key set, markup and URLs are exactly what they are today.
- Embed URL with a key: `https://www.google.com/maps/embed/v1/place?key={key}&q={lat},{lng}&zoom=15`. Without: the current `https://maps.google.com/maps?q={lat},{lng}&z=15&output=embed`.
- Directions URL: `https://www.google.com/maps/dir/?api=1&destination={lat},{lng}` for a pin, else `...&destination={urlencoded address}`, else none.
- Emails get links only, never map images and never the key.
- Places search is Places API (New), `PlaceAutocompleteElement`, restricted to Philippines (`includedRegionCodes: ['ph']`).
- The picker sets the pin only: it does not fill the address, province or town. The map opens on the saved pin, else on the whole Philippines.
- Commit messages: Conventional Commits prefix, lowercase subject, no AI attribution. Tests are targeted: run only the test files named in a task, never the whole suite.

## Review Focus

- Key blank, whitespace or missing: no Google script in the dialog, keyless embed on pages (Task 1, Task 4 tests).
- A spot with an address but no pin gets Directions by address and no embed; a spot with neither gets no button and no empty block (Task 1, Task 2 tests).
- A cancelled booking shows no "Where to meet" card (Task 2 test).
- Labels or addresses with `&`, `#`, quotes or non-ASCII stay correct in URLs and in email HTML (Task 1 and Task 3 tests).
- The key appears in page HTML only, never in an email (Task 3 test).

---

### Task 1: Key, helper and trip-page links

**Files:**
- Create: `app/Support/GoogleMaps.php`
- Modify: `config/services.php` (add `maps_key` to the `google` array), `app/Models/TripMeetup.php`, `resources/views/livewire/trips/show.blade.php:359-367`, `.env.example`, `docs/DEPLOY.md`
- Test: `tests/Feature/GoogleMapsTest.php`

**Interfaces:**
- Produces:
  - `GoogleMaps::key(): ?string` (trimmed; null when blank)
  - `GoogleMaps::embedUrl(float $lat, float $lng): string`
  - `GoogleMaps::directionsUrl(?float $lat, ?float $lng, ?string $address): ?string`
  - `TripMeetup::$directions_link` accessor (`getDirectionsLinkAttribute(): ?string`), and `map_embed_url` now delegating to `embedUrl`. `map_link` stays exactly as it is.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/GoogleMapsTest.php`:
  - `it('treats a blank key as no key')`: `config(['services.google.maps_key' => '  '])` then `GoogleMaps::key()` is null; with `'KEY1'` it is `'KEY1'`.
  - `it('embeds with the Embed API when a key is set and keyless otherwise')`: both strings from Global Constraints, for `14.622, 121.053`.
  - `it('links directions to the pin, else the address, else nothing')`: pin wins over address; address `'Cubao & Aurora #1'` is `urlencode`d; `null`/`''` address with no pin gives null.
  - `it('gives a spot its directions link')`: create a published `Trip` (factory `->published()`), three `TripMeetup::create(['trip_id'=>..., 'kind'=>'pickup', 'position'=>N, 'label'=>...])`: one with `lat`/`lng`, one with only `address`, one bare. Assert `directions_link` is the pin URL, the address URL and null; `map_embed_url` is null for the last two.
  - `it('shows Directions on the trip page only where there is somewhere to go')`: GET `route('trips.show', $trip)` for the same trip; `assertSeeHtml('destination=14.622,121.053')`, and `substr_count($html, 'Directions')` equals 2.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/GoogleMapsTest.php` and see it fail (class missing).
- [ ] **Step 3: Implement** `GoogleMaps` with the three static methods above (use `rawurlencode` on the key in the embed URL). In `TripMeetup`, `getMapEmbedUrlAttribute` returns `GoogleMaps::embedUrl($this->lat, $this->lng)` when `hasPin()`; add `getDirectionsLinkAttribute` calling `directionsUrl($this->lat, $this->lng, $this->fullAddress())`. In `trips/show.blade.php` the Directions anchor tests and uses `$spot->directions_link` instead of `$spot->map_link`. Add `'maps_key' => env('GOOGLE_MAPS_KEY')` to `services.google`; add `GOOGLE_MAPS_KEY=` to `.env.example` with a one-line comment; add a `docs/DEPLOY.md` bullet saying what the key is, the three APIs to enable (Maps JavaScript, Places API (New), Maps Embed), restricting it to `joinr.ph/*` and `terra.test/*`, and setting a budget alert.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/GoogleMapsTest.php tests/Feature/TripDetailContentTest.php tests/Feature/TripLocationLockTest.php tests/Feature/TripWizardTest.php`. Expected: all pass (those three assert `map_embed_url` and `map_link`, which keep their keyless values).
- [ ] **Step 5: Commit** `feat: add the Google Maps key and a directions link for pickup and drop-off points`.

### Task 2: "Where to meet" on the booking page

**Files:**
- Create: `resources/views/livewire/reservations/partials/where-to-meet.blade.php`
- Modify: `resources/views/livewire/reservations/show.blade.php` (rail line at about 150; new section before the `<div class="grid sm:grid-cols-2 gap-4">` at about 805)
- Test: `tests/Feature/WhereToMeetTest.php`

**Interfaces:**
- Consumes: `TripMeetup::$directions_link`, `$map_embed_url`, `time_label`, `label`, `fullAddress()`, `note`; `Trip::meetups`, `Trip::dropoffs`; `Reservation::HOLDING`.
- Produces: a section with `dusk="where-to-meet"`, headed "Where to meet".

- [ ] **Step 1: Write the failing tests** using the global `journeyBooking(['status' => 'confirmed', 'confirmed_at' => now()])` helper and `$booking->departure->trip`:
  - `it('lists the pickup and drop-off points with directions on a live booking')`: one pickup (`time` `'22:00'`, label `Cubao terminal`, pin) and one drop-off (address only). GET `route('reservations.show', $booking->public_token)`; `assertSee('Where to meet')->assertSee('Cubao terminal')->assertSee('22:00')` (the trip page's `time_label` format); `assertSeeHtml('destination=14.622,121.053')`; the address-only drop-off shows Directions but no `<iframe`.
  - `it('shows no card on a cancelled booking')`: status `cancelled`, `assertDontSee('Where to meet')`.
  - `it('keeps the one-line meeting point when a trip has no points')`: a trip with `meetup_point` text and no `TripMeetup` rows shows that text and no "Where to meet".
  - `it('shows a label with an ampersand intact')`: label `Cubao & Aurora`, `assertSee('Cubao &amp; Aurora', false)`.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/WhereToMeetTest.php`; expect failures.
- [ ] **Step 3: Implement** the partial: for each of pickups then drop-offs (headed "Pickup" / "Drop-off"), render a card per spot with time pill, label, address, note, a Directions link (`target="_blank" rel="noopener noreferrer"`) when `directions_link`, and the `map_embed_url` iframe (same attributes as the trip page's, `h-56`) when set. Include it in `show.blade.php` only when `in_array($reservation->status, \App\Models\Reservation::HOLDING, true)` and either list is non-empty. Change the rail's `@if($trip->meetup_point)` to also require `$trip->meetups->isEmpty()`.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/WhereToMeetTest.php tests/Feature/ReservationShowPageTest.php tests/Feature/GuestBookingAccessTest.php`. Expected: pass.
- [ ] **Step 5: Commit** `feat: show where to meet, with a map and directions, on the booking page`.

### Task 3: Pickup points and Directions in the emails

**Files:**
- Create: `resources/views/components/mail/spots.blade.php` (props: `spots`)
- Modify: `app/Mail/BookingMail.php` (add `meetups` for kinds `booked` and `confirmed`), `resources/views/emails/booking-booked.blade.php`, `booking-confirmed.blade.php`, `pre-trip.blade.php` (replace its `@foreach($meetups ...)` block with the component)
- Test: `tests/Feature/SpotEmailsTest.php`

**Interfaces:**
- Consumes: `TripMeetup::$directions_link`, `time_label`, `label`, `fullAddress()`, `note`.
- Produces: `<x-mail.spots :spots="$meetups" />` rendering, per spot: "Meet at {time}" when set, name and address, note, and a "Directions" link when `directions_link` is set. Renders nothing for an empty collection.

- [ ] **Step 1: Write the failing tests** rendering `(new BookingMail($booking, $kind))->render()` for `journeyBooking([...])` with a pinned pickup `Cubao & Aurora` and `config(['services.google.maps_key' => 'SECRETKEY'])`:
  - kinds `booked`, `confirmed` and `pre_trip` each contain `Cubao &amp; Aurora`, `destination=14.622,121.053` and `Directions`.
  - none of the three contains `SECRETKEY`.
  - a trip with no points renders each kind without the word `Directions`.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/SpotEmailsTest.php`; expect failures.
- [ ] **Step 3: Implement** the component with inline styles matching `pre-trip.blade.php`'s current block (links in `#2C3826`), and in `BookingMail::build()` add `...(in_array($this->kind, ['booked', 'confirmed'], true) ? ['meetups' => $trip->loadMissing('meetups.municipality')->meetups] : [])`. Put the component under the date line in the two confirmation emails, guarded by `@isset($meetups)`. Leave the existing `· meeting at {{ $meetup }}` text as it is.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/SpotEmailsTest.php tests/Feature/JourneyEmailsTest.php tests/Feature/JourneyReminderJobsTest.php tests/Feature/DevMailPreviewTest.php tests/Feature/BookingNotificationsTest.php`. Expected: pass.
- [ ] **Step 5: Commit** `feat: list pickup points with a directions link in the booking and pre-trip emails`.

### Task 4: Host pin picker

**Files:**
- Create: `resources/js/pin-picker.js`
- Modify: `resources/js/app.js` (register `Alpine.data('pinPicker', pinPicker)` next to `spotPin`), `resources/views/components/point-dialog.blade.php` (the "Map pin" fieldset)
- Test: `tests/Feature/PinPickerTest.php`

**Interfaces:**
- Consumes: `GoogleMaps::key()`; the dialog's `lat` and `lng` Livewire properties (strings) and `spotPin`'s `splitPin()`.
- Produces: `pinPicker(key: string)`, an Alpine component with `start()`, using `$refs.search` (autocomplete mount point) and `$refs.map`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PinPickerTest.php`, opening the dialog as `MeetupPresetTest` does (`Livewire::actingAs(presetHost())->test(MeetupPresets::class)->call('create')`; copy the `presetHost()` helper or inline it):
  - With `config(['services.google.maps_key' => 'KEY1'])`: `assertSeeHtml('pinPicker')`, `assertSee('Enter coordinates yourself')`, and the `dusk="spot-lat"` and `dusk="spot-lng"` boxes are still in the HTML.
  - With no key: `assertDontSee('Enter coordinates yourself')`, `assertDontSeeHtml('pinPicker')`, and the existing "Open Google Maps" button still shows.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/PinPickerTest.php`; expect the first test to fail.
- [ ] **Step 3: Implement the markup.** When `\App\Support\GoogleMaps::key()` is set, the fieldset renders a labelled search mount (`x-ref="search"`), a map box (`x-ref="map"`, about `h-60 rounded-xl`) inside an element with `x-data="pinPicker(@js($key))" x-init="start()"`, and puts the Open Google Maps link and the lat/lng boxes inside a closed `<details>` titled "Enter coordinates yourself" (open it when `$errors->has('lat') || $errors->has('lng')`). With no key the fieldset is the current markup, unchanged.
- [ ] **Step 4: Implement `pin-picker.js`.** `start()` loads Google's script once (a module-level promise, so two dialogs never add it twice): `https://maps.googleapis.com/maps/api/js?key={key}&loading=async&v=weekly&region=PH`, then `importLibrary('maps')`, `('marker')` and `('places')`. It builds the map on the pin in `this.$wire.lat/lng` if both are numbers (zoom 16), else centred on 12.8797, 121.774 at zoom 5; a draggable marker (`AdvancedMarkerElement` with `mapId: 'DEMO_MAP_ID'`, which needs no Cloud console setup); a `PlaceAutocompleteElement` with `includedRegionCodes: ['ph']` appended into `$refs.search`. On a place chosen (`gmp-select`; check Google's current docs for the event name), tap on the map, or marker drag end, call `place(lat, lng)`, which moves the marker, pans the map and sets `this.$wire.lat` and `this.$wire.lng` to `toFixed(6)` strings. If the script fails to load, remove the map box and open the details so the boxes are usable. Do not touch `address`, `province` or `municipality_id`.
- [ ] **Step 5: Run** `./vendor/bin/pest tests/Feature/PinPickerTest.php tests/Feature/MeetupPresetTest.php tests/Feature/SavedPointsTest.php` (use whichever of the saved-points test files exist: `ls tests/Feature | grep -i point`). Expected: pass. Run `npm run build` with Herd's node (`PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.14.0/bin:$PATH"`) and confirm it builds.
- [ ] **Step 6: Manual check with a real key** (the JS cannot be automated; skip and say so if the owner has not supplied a key yet). With `GOOGLE_MAPS_KEY` in `.env`: open `/host/meetup-points`, Add a pickup point; search "Victory Liner Cubao", pick a result; tap another spot; drag the marker; open "Enter coordinates yourself" and paste `14.6220, 121.0530` (it must still split); save, reopen and check the map opens on the saved pin; open the trip page and booking page and confirm the embedded map loads. Fix anything that fails before committing.
- [ ] **Step 7: Commit** `feat: let a host set a pickup pin by searching or tapping a Google map`.

### Task 5: Privacy page and wrap-up

**Files:**
- Modify: `resources/views/legal/privacy.blade.php`, `tests/Feature/LegalPagesTest.php`

- [ ] **Step 1: Write the failing test** in `LegalPagesTest.php`: `it('says that maps come from Google')`: the Privacy page contains `maps are shown by Google` and `Google, which shows the maps`.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/LegalPagesTest.php`; expect the new test to fail.
- [ ] **Step 3: Implement.** In the Cookies section add: "Pages that show a map (a trip's pickup points, your booking, and the pin search hosts use) load it from Google. These maps are shown by Google, which sees your address and may set its own cookies." and change "There are no advertising or tracking cookies." to "We add no advertising or tracking cookies of our own." In "Who sees it", extend the companies bullet with "Google, which shows the maps,". Bump the "Last updated" date to the day this is done.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/LegalPagesTest.php tests/Feature/GoogleMapsTest.php tests/Feature/WhereToMeetTest.php tests/Feature/SpotEmailsTest.php tests/Feature/PinPickerTest.php`. Expected: all pass. Run `./vendor/bin/pint` on the changed PHP files.
- [ ] **Step 5: Commit** `docs: say on the Privacy page that maps come from Google`, then push (`git push`; if GitHub answers with a server error, wait and retry once).
