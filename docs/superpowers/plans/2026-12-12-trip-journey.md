# Trip journey map Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One embedded route map of pickups, the destination, then drop-offs, on the dashboard card, the booking-flow summary, the trip page and the booking page.

**Architecture:** `GoogleMaps::journeyUrl` builds the Maps Embed directions URL; `TripJourney::for` collects a trip's stops; `x-trip-journey` draws the map and a caption; four views use it.

**Tech Stack:** Laravel 12, Livewire 3, Blade, Pest.

**Spec:** `docs/superpowers/specs/2026-12-12-trip-journey-design.md`

## Global Constraints

- Maps Embed API only (`https://www.google.com/maps/embed/v1/directions`), the existing `GOOGLE_MAPS_KEY` via `GoogleMaps::key()`. No JavaScript Maps API, no new key.
- Without a key, fewer than 2 placeable stops, or more than 10 stops: no journey; every page looks and queries as it does today.
- Tests never contact Google; set the key with `config(['services.google.maps_key' => 'test-key'])`.
- Commit messages: Conventional Commits, lowercase subject, no AI attribution. Targeted tests only.

## Review Focus

- Place names and addresses with `&`, `#`, `,`, `|`, quotes and non-ASCII are encoded; a `|` cannot split a waypoint.
- A stop with no pin and no address is skipped, not sent as an empty string; the caption lists only stops that are on the route.
- A trip with no place, with only one placeable stop, or with more than 10, shows nothing new.
- No key: `TripJourney::for` returns null without running any query (the dashboard query budget test has no key).
- The dashboard and join summary fall back to the single-pin map when there is no journey.

---

### Task 1: `GoogleMaps::journeyUrl`, `TripJourney::for` and `x-trip-journey`

**Files:**
- Modify: `app/Support/GoogleMaps.php`
- Create: `app/Support/TripJourney.php`, `resources/views/components/trip-journey.blade.php`
- Test: `tests/Feature/TripJourneyTest.php`

**Interfaces:**
- Produces: `GoogleMaps::journeyUrl(array $stops): ?string`; `TripJourney::for(Trip $trip): ?array` shaped `['url' => string, 'labels' => list<string>]`; `<x-trip-journey :journey="$journey" />` (journey null prints nothing; otherwise an iframe titled "Map of the journey" and a caption of the labels joined with " → ").
- Consumes: `Trip::meetups`, `Trip::dropoffs`, `Trip::place`, `TripMeetup::hasPin()`, `lat`, `lng`, `fullAddress()`, `label`.

- [ ] **Step 1: Write failing tests** in `TripJourneyTest.php`:
  - `journeyUrl(['14.622,121.053','Mount Pulag, Philippines','Baguio City, Philippines'])` with a key contains `embed/v1/directions`, `key=test-key`, `origin=14.622%2C121.053`, `waypoints=Mount%20Pulag%2C%20Philippines`, `destination=Baguio%20City%2C%20Philippines`, `mode=driving`; with two stops there is no `waypoints=`; with several waypoints they are joined by `%7C`; a `|` and `&` inside a stop appear encoded and the URL has exactly one `destination=`.
  - `journeyUrl` is null with no key, with one stop, and with eleven stops.
  - `TripJourney::for`: a trip with two pickups (the first pinned, the second address only) and one drop-off with a pin, place "Mount Pulag"/"Philippines": labels are `[first pickup label, second pickup label, 'Mount Pulag', drop-off label]` in that order; a pickup with neither pin nor address is left out of both url and labels; a trip with no pickups and no drop-offs (place only) is null (one stop); null with no key, and `DB::getQueryLog()` is empty for that call.
  - `x-trip-journey` renders `<iframe`, `title="Map of the journey"` and `Victory Liner Cubao → Mount Pulag`; with `null` it renders nothing; the caption is escaped (`Cubao &amp; Aurora`).
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/TripJourneyTest.php`; expect failures (methods and component missing).
- [ ] **Step 3: Implement** the three. `journeyUrl` builds the query with `http_build_query(..., '', '&', PHP_QUERY_RFC3986)`, stripping `|` from each stop first. `TripJourney::for` returns null at once without a key, then `loadMissing('meetups.municipality', 'dropoffs.municipality', 'place')`; a stop's place string is `"{lat},{lng}"` when pinned, else `fullAddress()`; the destination's is `"{name}, {country}"`, its label the place name.
- [ ] **Step 4: Run** the same file; expect pass. Pint on changed PHP files.
- [ ] **Step 5: Commit** `feat: build a road route through the pickups, the destination and the drop-offs`.

### Task 2: Show the journey on the four pages

**Files:**
- Modify: `resources/views/components/meet-spots.blade.php`, `resources/views/livewire/trips/show.blade.php` (before the pickup/drop-off cards, ~line 339), `resources/views/livewire/reservations/partials/where-to-meet.blade.php` (after the heading)
- Test: `tests/Feature/TripJourneyTest.php` (add)

**Interfaces:**
- Consumes: Task 1's `TripJourney::for`, `<x-trip-journey :journey>`.
- Produces: `x-meet-spots :map="true"` draws the journey when there is one, else the first pinned pickup's map as today; the trip page has a "The journey" `x-card` and the booking page's "Where to meet" section starts with the journey, each only when a journey exists.

- [ ] **Step 1: Write failing tests** (key set, a trip with a pinned pickup, a place and a pinned drop-off): the trip page shows `The journey` and `embed/v1/directions` (its per-spot `embed/v1/place` maps remain); the booking page (a confirmed booking) shows the journey above its spot cards; the dashboard card and the join summary show `embed/v1/directions` and not `embed/v1/place`; with the key unset all four show no `directions` embed and the dashboard and join summary still show the single-pin map; a trip with a place but no pickups shows no journey anywhere.
- [ ] **Step 2: Run** the file; expect the new tests fail.
- [ ] **Step 3: Implement** the four edits. In `meet-spots`, compute the journey once when `$map` is true and use `<x-trip-journey>` in place of the iframe when it is non-null.
- [ ] **Step 4: Run** `./vendor/bin/pest tests/Feature/TripJourneyTest.php tests/Feature/MeetSpotsTest.php tests/Feature/GoogleMapsTest.php tests/Feature/WhereToMeetTest.php tests/Feature/TripDetailContentTest.php tests/Feature/JoinerDashboardTest.php tests/Feature/DashboardQueryBudgetTest.php tests/Feature/RegisterComponentTest.php`; expect pass.
- [ ] **Step 5: Commit** `feat: show the journey map on the trip page, booking page, dashboard card and booking summary`, then push.
