# Pickup points on the joiner side: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The dashboard's next-trip card, the check-in pass, the booking-flow summary and the calendar invite show the trip's real pickup points, with Directions where it helps.

**Architecture:** One Blade component `x-meet-spots` (time, label, address, Directions link, with the old `meetup_point` line as fallback) used by three views; `Ics::event` builds the same facts as text plus `GEO`. Links only, reusing `TripMeetup::directions_link` from the Maps work.

**Tech Stack:** Laravel 12, Livewire 3, Blade, Pest.

**Spec:** `docs/superpowers/specs/2026-12-12-joiner-maps-design.md`

## Global Constraints

- Links only: no embeds, no API calls, no key use. Tests never contact Google.
- No pickup points on the trip: output is exactly today's (`meetup_point` line, old `LOCATION`, no `GEO`).
- The pass's "Meet at" term text stays (`SignupTourTest` asserts it).
- Commit messages: Conventional Commits, lowercase subject, no AI attribution. Targeted tests only.

## Review Focus

- Labels and addresses with `&`, `<`, quotes and non-ASCII stay escaped in HTML and in the invite (`Ics::escape`, commas and semicolons).
- Many bookings in one calendar feed: no query per booking for pickups (feed test counts queries or uses `Model::preventLazyLoading` equivalent).
- A pickup with no time, no address, or no pin renders cleanly (no empty parentheses, no dead Directions link).

---

### Task 1: `x-meet-spots`, the dashboard card and the booking-flow summary

**Files:**
- Create: `resources/views/components/meet-spots.blade.php` (props: `trip`, `directions` default true)
- Modify: `resources/views/livewire/joiner/dashboard.blade.php:709-713`, `resources/views/livewire/reservations/register.blade.php:253-258`
- Test: `tests/Feature/MeetSpotsTest.php`

**Interfaces:**
- Consumes: `Trip::meetups` (pickups ordered by position), `TripMeetup::$time_label`, `label`, `fullAddress()`, `$directions_link`, `Trip::$meetup_point`.
- Produces: `<x-meet-spots :trip="$trip" :directions="bool" />`; renders a `<ul>` (dusk `meet-spots`) of pickups, each with time, label, address, and a "Directions" link (`target="_blank" rel="noopener noreferrer"`, `print:hidden`) when `directions` and `directions_link`; with no pickups renders `meetup_point` as text if set, else nothing. Inherits text colour; calls `$trip->loadMissing('meetups.municipality')`.

- [ ] **Step 1: Write the failing tests** in `MeetSpotsTest.php` using `$this->blade(...)` for the component (a trip from `Trip::factory()->published()->create(['meetup_point' => 'Cubao terminal'])` with `TripMeetup::create` rows) and the joiner dashboard (`actingAs` a joiner with a confirmed upcoming booking via `journeyBooking([...'joiner_id' => $joiner->id])`, `Livewire::test(\App\Livewire\Joiner\Dashboard::class)` or GET `route('joiner.dashboard')`; check the route name with `php artisan route:list --name=joiner`):
  - `it('lists each pickup with time, address and a Directions link')`: pinned pickup `Cubao & Aurora`, 22:00, address `EDSA`; assert `Cubao &amp; Aurora`, `22:00`, `EDSA`, `destination=14.622,121.053`, `Directions`.
  - `it('leaves the Directions link out when asked')`: `:directions="false"` still shows label and time, no `Directions`.
  - `it('says nothing for a pickup with no pin and no address beyond its name')`: no `Directions`, no `()` or empty address line.
  - `it('falls back to the one-line meeting point when a trip has no pickups')`.
  - `it('shows the pickups on the joiner dashboard next-trip card')` and `it('shows time and name, no Directions, in the booking flow summary')` (register page: `route('reservations.register', ...)`; copy how `tests/Feature` opens it, e.g. grep `reservations.register`).
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/MeetSpotsTest.php`; expect failures (component missing).
- [ ] **Step 3: Implement** the component, then replace the dashboard's `@if($nextTrip->meetup_point)` paragraph with a "Meet at" row that wraps `<x-meet-spots :trip="$nextTrip" />`, and the register summary's `@if($trip->meetup_point)` `<dd>` with `<x-meet-spots :trip="$trip" :directions="false" />`, keeping each row's icon and its spacing; show the row only when the component would print something (`$trip->meetups->isNotEmpty() || $trip->meetup_point` after `loadMissing`).
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/MeetSpotsTest.php` plus the existing dashboard and registration feature tests (`ls tests/Feature | grep -i "dashboard\|register"`); expect pass.
- [ ] **Step 5: Commit** `feat: show each pickup with its time and a directions link on the dashboard and booking summary`.

### Task 2: The check-in pass

**Files:**
- Modify: `resources/views/components/check-in-pass.blade.php:41-53`
- Test: `tests/Feature/MeetSpotsTest.php` (add), `tests/Feature/SignupTourTest.php` must still pass

**Interfaces:**
- Consumes: `<x-meet-spots :trip :directions>` from Task 1.

- [ ] **Step 1: Write the failing test** `it('shows the pickups on the check-in pass')`: a confirmed booking whose trip has a pinned pickup `Cubao terminal` at 22:00; GET `route('reservations.pass', ['token' => $booking->public_token])` (check the participant has a `pass_code`, see how `ReservationShowPageTest` creates passes); assert `Meet at`, `Cubao terminal`, `22:00`, `destination=14.622,121.053`, and that the Directions link has `print:hidden`.
- [ ] **Step 2: Run** it; expect failure.
- [ ] **Step 3: Implement.** Remove `['Meet at', ...]` from the 2-column list; after the `</dl>` add a full-width block with the same `dt` styling ("Meet at") holding `<x-meet-spots :trip="$trip" class="..." />` in the pass's cream text, links underlined. Keep the "Meet at" text.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/MeetSpotsTest.php tests/Feature/SignupTourTest.php tests/Feature/ReservationShowPageTest.php`; expect pass.
- [ ] **Step 5: Commit** `feat: list the pickup points with times on the check-in pass`.

### Task 3: The calendar invite

**Files:**
- Modify: `app/Support/Ics.php` (`event`, lines ~95-121), `app/Http/Controllers/CalendarFeedController.php` (both `with(...)` lists: add `departure.trip.meetups.municipality`), `app/Mail/BookingMail.php` if it loads the reservation for the invite (check `loadMissing`)
- Test: `tests/Feature/CalendarInviteTest.php` (add), `tests/Feature/CalendarFeedTest.php` (add)

**Interfaces:**
- Consumes: `Trip::meetups`, `TripMeetup::$time_label`, `$directions_link`, `hasPin()`, `lat`, `lng`.
- Produces: in `Ics::event`: `LOCATION:` first pickup's `label, fullAddress` (else the existing `meetup_point, place, country`), `GEO:{lat};{lng}` only when the first pickup is pinned, and one `DESCRIPTION` line per pickup: `Meet at {time}, {label}, {address}. Directions: {directions_link}` (time and address omitted when absent; Directions omitted when no link).

- [ ] **Step 1: Write the failing tests:** invite for a booking whose trip has two pickups (the first pinned, labelled `Cubao, Aurora; EDSA` to exercise escaping) asserts `LOCATION:Cubao\, Aurora\; EDSA`, `GEO:14.622;121.053`, a description line containing `Directions: https://www.google.com/maps/dir/?api=1&destination=14.622,121.053` (note the description is escaped by `Ics::escape` and folded, so assert on unfolded text: unfold lines first by removing `\r\n ` pairs); a trip with only `meetup_point` keeps the old LOCATION and has no `GEO`; a feed of three bookings issues the same number of queries as one (use `DB::enableQueryLog`/`getQueryLog` counting `trip_meetups` selects: exactly 1).
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/CalendarInviteTest.php tests/Feature/CalendarFeedTest.php`; expect failures.
- [ ] **Step 3: Implement** in `Ics::event` (use `$trip->loadMissing('meetups.municipality')` as a safety net) and add the eager loads to both controller queries.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/CalendarInviteTest.php tests/Feature/CalendarFeedTest.php tests/Feature/ProductNameTest.php tests/Feature/BookingNotificationsTest.php`; expect pass. Then `./vendor/bin/pint` on changed PHP files.
- [ ] **Step 5: Commit** `feat: put the pickup address, a map pin and directions in the calendar invite`, then push.
