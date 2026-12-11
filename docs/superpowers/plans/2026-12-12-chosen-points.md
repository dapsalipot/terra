# One pickup, one drop-off per booking: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A joiner chooses one pickup and one drop-off when booking; every joiner page then shows those two, and the journey map runs between them and the destination.

**Architecture:** `reservations.pickup_id/dropoff_id` point at `trip_meetups` rows, which must keep their ids across host saves. `Reservation::pickupPoints()/dropoffPoints()` hold the fallback rule; pages and `TripJourney::for` read them.

**Tech Stack:** Laravel 12, Livewire 3, Blade, Pest.

**Spec:** `docs/superpowers/specs/2026-12-12-chosen-points-design.md`

## Global Constraints

- No chosen point (old booking, or the point was deleted): every page shows all points of that kind exactly as today.
- A trip with no points of a kind: no choice asked for that kind.
- Livewire props for the choice are scalar (`pickupId`, `dropoffId`), never an array, to stay clear of the whole-array merge trap.
- Tests never contact Google (`config(['services.google.maps_key' => 'test-key'])`; `phpunit.xml` keeps it blank by default).
- Commit messages: Conventional Commits, lowercase subject, no AI attribution. Targeted tests only.

## Review Focus

- Host edits that keep, reorder, change, add and remove points: a kept point keeps its id, so a booking's choice survives; a removed one nulls the booking's choice (falls back to all); a duplicated trip never updates the original's rows.
- A tampered `pickupId` (another trip's point, or a drop-off id in the pickup field) is refused.
- A trip with exactly one point of a kind records it with no question; two or more require a choice, with a plain error.
- Two bookings on one trip with different choices see only their own; the host's own pages and the roster are untouched.
- The draft restored after a refresh keeps the choice; a choice whose point was since removed is dropped silently.

---

### Task 1: Keep point identity across host saves

**Files:**
- Modify: `app/Livewire/Host/Trips/Create.php` (`BLANK_SPOT`, `$fromSpot` at ~1539, `applyTo` at ~1086 and ~1178-1210)
- Test: `tests/Feature/TripPointIdentityTest.php`

**Interfaces:**
- Produces: spot rows in the form carry `'id'` (the `trip_meetups.id`, or null for a new row). `applyTo` updates rows whose id belongs to this trip, creates the rest, and deletes this trip's points (either kind) that are not in the form.

- [ ] **Step 1: Write failing tests**: (a) a trip with one pickup and one drop-off, edited through `Create::class, ['trip' => $trip]` with a changed label and saved, keeps both rows' ids and has exactly one of each kind; (b) removing the drop-off in the form deletes it; adding a pickup creates one and leaves the first's id; (c) a duplicate (`['from' => $trip]`) saved as a new trip creates new rows with new ids and leaves the original's rows unchanged. Reuse the setup and publish call style in `tests/Feature/TripLocationLockTest.php` (~lines 89, 150, 312-319) and `TripWizardTest.php:401`.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/TripPointIdentityTest.php`; expect failures.
- [ ] **Step 3: Implement**: add `'id' => null` to `BLANK_SPOT`; copy `$m->id` in `$fromSpot`, and clear ids when the form was opened as a duplicate; in `applyTo`, replace `$trip->meetups()->delete()` with deleting `TripMeetup::where('trip_id', $trip->id)` rows whose id is not among the form's ids that belong to this trip; update-or-create each row by `id` constrained to `trip_id`.
- [ ] **Step 4: Run** the new file plus `TripWizardTest.php TripPointPickerTest.php TripLocationLockTest.php MeetupPresetTest.php SavedPointsTest.php`; expect pass.
- [ ] **Step 5: Commit** `fix: keep each pickup and drop-off point when the host saves the trip`.

### Task 2: The booking remembers one pickup and one drop-off, and the form asks

**Files:**
- Create: migration `database/migrations/2026_12_12_100000_add_chosen_points_to_reservations.php`
- Modify: `app/Models/Reservation.php`, `app/Services/RegistrationService.php` (~line 61, the `update` of contact), `app/Livewire/Reservations/Register.php` (props, `rules`, `messages`, `validationAttributes`, `submit`, `saveDraft`/`restoreDraft`), `resources/views/livewire/reservations/register.blade.php` (a new card after "How many seats?", and the confirm sheet)
- Test: `tests/Feature/ChosenPointsTest.php`

**Interfaces:**
- Produces: `reservations.pickup_id` and `dropoff_id` (nullable foreign ids to `trip_meetups`, `nullOnDelete`); `Reservation::pickup()`, `dropoff()` (belongs-to `TripMeetup`); `Reservation::pickupPoints(): Collection` and `dropoffPoints(): Collection` (the chosen one as a one-item collection if set and still on the trip, else every point of that kind in order); `Register::$pickupId`, `$dropoffId` (untyped, cast on use); `RegistrationService::register` accepts `pickup_id` and `dropoff_id` in `$data`.
- Consumes: Task 1 (stable point ids).

- [ ] **Step 1: Write failing tests**: with two pickups and two drop-offs, submitting without a choice errors on `pickupId` and `dropoffId` with plain messages; choosing one of each stores both on the reservation; a pickup id from another trip, and a drop-off id in `pickupId`, are refused; with exactly one pickup and none else, no question is asked and the booking records that pickup; with no points, nothing is asked and the booking has nulls; deleting a chosen point sets the booking's field to null and `pickupPoints()` falls back to every pickup; the choice survives the draft (set, reload, still set).
- [ ] **Step 2: Run** the file; expect failures.
- [ ] **Step 3: Implement** the migration, relations, `pickupPoints/dropoffPoints`, the service write, the Register props/rules (`required` only when two or more points of that kind; `exists` constrained to this trip and kind), the card (radio list per kind with time, name, address; dusk `choose-points`, `pickup-{id}`, `dropoff-{id}`), draft save/restore (drop an id no longer on the trip), and the choice lines in the confirm sheet.
- [ ] **Step 4: Run** `ChosenPointsTest.php RegisterComponentTest.php RegisterRequiresAccountTest.php ReserveFlowTest.php ReservationShowPageTest.php`; expect pass.
- [ ] **Step 5: Commit** `feat: let a joiner choose one pickup and one drop-off when booking`.

### Task 3: The journey runs between the joiner's own two points

**Files:**
- Modify: `app/Support/TripJourney.php`, `resources/views/livewire/trips/show.blade.php` (remove the "The journey" card), `resources/views/livewire/reservations/partials/where-to-meet.blade.php`, `resources/views/components/meet-spots.blade.php`, `resources/views/livewire/joiner/dashboard.blade.php`, `resources/views/livewire/reservations/register.blade.php` (summary)
- Test: `tests/Feature/TripJourneyTest.php` (update and add)

**Interfaces:**
- Consumes: Task 2's `pickupPoints()`, `dropoffPoints()`.
- Produces: `TripJourney::for(Trip $trip, ?Collection $pickups = null, ?Collection $dropoffs = null): ?array` (defaults to all points of the trip); `x-meet-spots` takes `pickups` and `journeyDropoffs` props (collections) used for the list and the map; the booking page, dashboard and booking summary pass the booking's (or the form's current) points.

- [ ] **Step 1: Write failing tests**: `TripJourney::for` with one chosen pickup and one chosen drop-off has exactly three labels in order; the booking page and dashboard show the journey of that booking's own two points and not the other pickup's name in the caption; the booking summary's journey follows the current selection (set `pickupId`, see it in the map URL); an old booking (no choice) still shows every point as today; the trip page no longer has "The journey" (its per-point maps remain). Update the existing trip-page journey test accordingly.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/TripJourneyTest.php`; expect failures.
- [ ] **Step 3: Implement** the signature change and the five view edits.
- [ ] **Step 4: Run** `TripJourneyTest.php MeetSpotsTest.php WhereToMeetTest.php GoogleMapsTest.php JoinerDashboardTest.php DashboardQueryBudgetTest.php RegisterComponentTest.php`; expect pass.
- [ ] **Step 5: Commit** `feat: draw the journey between the joiner's own pickup and drop-off`.

### Task 4: The pass, emails and invite use the joiner's points

**Files:**
- Modify: `resources/views/components/check-in-pass.blade.php`, `resources/views/components/meet-spots.blade.php` (if needed), `app/Mail/BookingMail.php` (the `meetups` variable for `booked`, `confirmed`, and the pre-trip details), `app/Support/Ics.php` (`$pickups`), `resources/views/livewire/reservations/partials/where-to-meet.blade.php`
- Test: `tests/Feature/ChosenPointsTest.php` (add), `SpotEmailsTest.php`, `CalendarInviteTest.php`

**Interfaces:**
- Consumes: Task 2's `pickupPoints()`, `dropoffPoints()`.
- Produces: no new interfaces; each consumer reads `$reservation->pickupPoints()` (and `dropoffPoints()` where drop-offs are shown) instead of the trip's whole lists.

- [ ] **Step 1: Write failing tests**: with two pickups and a booking that chose the second, the pass, the confirmed email, the pre-trip email and the invite (LOCATION, GEO, description line) name only the second; the booking page's "Where to meet" lists only the chosen pickup and drop-off; a booking with no choice still lists all, as today.
- [ ] **Step 2: Run** the new tests; expect failures.
- [ ] **Step 3: Implement** the swaps.
- [ ] **Step 4: Run** `ChosenPointsTest.php SpotEmailsTest.php CalendarInviteTest.php CalendarFeedTest.php WhereToMeetTest.php CheckInPassTest.php MeetSpotsTest.php JourneyEmailsTest.php`; expect pass. Pint on changed PHP.
- [ ] **Step 5: Commit** `feat: show only the joiner's own pickup and drop-off on the pass, emails and invite`, then push.
