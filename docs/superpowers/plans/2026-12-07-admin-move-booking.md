# Admin: Move a Booking to Another Date Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans (the user chose inline execution). Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An admin finds a booking in a new Bookings tab and moves the whole booking to another date of the same trip; the joiner and the host are emailed.

**Architecture:** The rules and the transaction live in `ReservationService::moveToDeparture`. Two mail kinds (`BookingMail` `moved` for the joiner, `HostRequestMail` `moved` for the host) say it. `Admin\Dashboard` gets a `bookings` tab (query, filters, rows partial) and a move dialog (`x-form-dialog`) driven by Livewire state.

**Tech Stack:** Laravel 12, Livewire 3.8, Blade, Tailwind 3.4, Pest 3, Dusk. Build with Herd node 22.18.0 (`export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH"`).

**Spec:** `docs/superpowers/specs/2026-12-07-admin-move-booking-design.md`

## Global Constraints

- Whole booking only: no splitting a person off, no moving between trips, no capacity override, no history table.
- Movable statuses are `Reservation::HOLDING` (`pending`, `awaiting_payment`, `payment_submitted`, `confirmed`).
- Target: another `TripDeparture` of the same trip, not `cancelled`, not `completed`, `starts_at` in the future, `spotsLeft() >= party_size`.
- Payments, passes, participants, payment due dates and `public_token` are untouched.
- A send failure never undoes a move (`BookingNotifier` already swallows and reports).
- Copy: sentence case, plain verbs, "date" not "departure" in anything a person reads. No AI attribution in commits; conventional prefixes only; commit on master, push after each task.
- Targeted tests only (never a full sweep). One Dusk run at a time: `zsh .superpowers/sdd/2026-12-02-trip-cards/tcheck.sh <label> '<regex>'`.
- Console look: white page, off-white `x-card`, `con-btn`, `x-admin.row`, `x-filter-chips`, `x-search-field`; 44px targets; AA contrast.

## Review Focus

1. A date that fills up between opening the dialog and confirming: the capacity is re-checked under the lock and nothing is changed (Task 2).
2. A booking that is `cancelled` or refunded cannot be moved (Task 2).
3. A target on another trip, the same date, a past, cancelled or completed date is refused with a plain message (Task 2).
4. The joiner already holds a live booking on the target date (Task 2).
5. A guest or walk-in booking with no email: the move works and sends nothing to them, and the host is still told (Task 1, 2).
6. Both dates' open/full status is right after the move, and the old date's waitlist is told (Task 2).
7. A search containing `%` finds nothing odd, and an address cannot set a filter the tab does not have (Task 3).

## File Structure

- Create `app/Exceptions/CannotMoveException.php`: a refusal whose message a person can read.
- Modify `app/Services/ReservationService.php`: `moveToDeparture`, `movableDepartures`.
- Modify `app/Models/Reservation.php`: `isMovable()`.
- Modify `app/Mail/BookingMail.php`, `app/Mail/HostRequestMail.php`, `app/Services/BookingNotifier.php`; create `resources/views/emails/booking-moved.blade.php`, `resources/views/emails/host-booking-moved.blade.php`.
- Modify `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/dashboard.blade.php`, `resources/views/components/layouts/admin.blade.php`; create `resources/views/livewire/admin/partials/bookings-rows.blade.php`.
- Tests: create `tests/Feature/MoveBookingTest.php`, `tests/Feature/AdminBookingsTest.php`, `tests/Browser/AdminMoveBookingFlowTest.php`.

---

### Task 1: The two emails

**Files:**
- Modify: `app/Mail/BookingMail.php`, `app/Mail/HostRequestMail.php`, `app/Services/BookingNotifier.php`
- Create: `resources/views/emails/booking-moved.blade.php`, `resources/views/emails/host-booking-moved.blade.php`
- Test: `tests/Feature/MoveBookingTest.php`

**Interfaces:**
- Produces: `BookingMail` kind `moved`, subject `Your booking on %2$s moved to a new date`; constructor gains a trailing `public ?string $was = null` (the old date as text, "Sat, 3 Jan 2027"). `HostRequestMail` kind `moved`, subject `%1$s moved to a new date on %2$s`; constructor becomes `(Reservation $reservation, string $kind = 'new_request', public ?string $was = null, public ?string $reason = null)`.
- Produces: `BookingNotifier::send(Reservation, string $kind, ?string $reason = null, int $passes = 0, ?string $was = null)`; `BookingNotifier::notifyHostOfMove(Reservation $reservation, ?string $was, ?string $reason): void`.
- Both emails render with `was` and `reason` null (the dev mail preview does that).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/MoveBookingTest.php` (new file, Pest). Use `Mail::fake()`. Build a confirmed booking with the project's existing helpers (see `journeyBooking` in `tests/Feature/DevMailPreviewTest.php` and `newWizardHost()`; copy the fixture shape, do not invent a new one). Tests:
  - `it renders the moved email with the old date, the new date and the reason`: `new BookingMail($booking, 'moved', 'Host asked', 0, 'Sat, 3 Jan 2027')` renders containing `Sat, 3 Jan 2027`, the booking's current date (`$booking->departure->starts_at->format('D, j M Y')`), and `Host asked`.
  - `it renders the moved email without a reason or an old date` (both null) and does not contain the string `TRA-`.
  - `it writes the host the same news`: `new HostRequestMail($booking, 'moved', 'Sat, 3 Jan 2027', 'Host asked')` renders containing the joiner's display name and the roster url `route('host.roster', $booking->departure)`.
  - `it sends the joiner mail only where there is an address`: with `Mail::fake()`, `(new BookingNotifier)->send($guestBookingWithNoEmail, 'moved')` sends nothing; `notifyHostOfMove` for the same booking sends one mail to the host.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/MoveBookingTest.php`. Expected: FAIL (kind and method missing).
- [ ] **Step 3: Implement** the kinds, constructor args and the two views (`booking-moved`: "Your booking on {trip} moved to {when}.", a quoted reason block in the style of `booking-cancelled`, "Was {was}." only when filled, a button to `$url`; `host-booking-moved`: same news for the host with a button to `$url`, footer in the style of `host-new-request`). `BookingMail` passes `was` into the view data. No calendar invite for `moved` (`inviteMethod` unchanged). `BookingNotifier::notifyHostOfMove` goes through `toHost`.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/MoveBookingTest.php tests/Feature/DevMailPreviewTest.php`. Expected: PASS (the preview test counts kinds, so it takes the new ones on its own).
- [ ] **Step 5: Commit** `feat: add the emails that tell a joiner and a host a booking moved` and push.

---

### Task 2: The move

**Files:**
- Create: `app/Exceptions/CannotMoveException.php`
- Modify: `app/Services/ReservationService.php`, `app/Models/Reservation.php`
- Test: `tests/Feature/MoveBookingTest.php`

**Interfaces:**
- Consumes: Task 1 `BookingNotifier::send(..., ?string $was)` and `notifyHostOfMove`.
- Produces: `Reservation::isMovable(): bool` (status in `HOLDING`).
- Produces: `ReservationService::movableDepartures(Reservation $reservation): Collection` of `TripDeparture`, same trip, not the booking's own date, status not `cancelled`/`completed`, `starts_at` in the future, ordered by `starts_at`; each carries its own `spotsLeft()` for the dialog to show.
- Produces: `ReservationService::moveToDeparture(Reservation $reservation, TripDeparture $to, ?string $reason = null): Reservation`. Throws `InvalidTransitionException::from($status, 'move')` when not movable; `CannotMoveException` (message a person can read) for another trip, the same date, a cancelled/completed/past date; `TripFullException` when the party does not fit; `CannotMoveException` ("That joiner already has a booking on that date.") when the joiner already holds a live booking there (the existing `AlreadyBookedException` speaks to the joiner, not to an admin).
- Produces: `CannotMoveException extends RuntimeException` with a public constructor taking the message.

- [ ] **Step 1: Write the failing tests** (append to `tests/Feature/MoveBookingTest.php`), one per line of Review Focus 1 to 6 plus the happy path:
  - moves the booking: `trip_departure_id` is the target, `public_token`, status, `party_size`, participants and payment submissions unchanged; `Mail::assertSent(BookingMail::class)` kind `moved` and `HostRequestMail` kind `moved`.
  - the old date reads `open` again after it was `full`, and the target reads `full` when the party takes its last seats.
  - target full for the party: `TripFullException`, booking still on the old date, no mail.
  - target of another trip, the same date, a `cancelled` date, a `completed` date, a past date: each `CannotMoveException`, nothing changed.
  - a `cancelled` booking: `InvalidTransitionException`.
  - the joiner holds a live booking on the target: `AlreadyBookedException`.
  - a guest booking with no email moves, the host is still mailed, no joiner mail.
  - `movableDepartures` lists only the trip's other upcoming open dates, soonest first.
  - the old date's waitlist is told: spy `WaitlistService::notifyAvailable` via the container (see how `tests/Feature` for the waitlist fakes it) and assert it ran for the old departure.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/MoveBookingTest.php`. Expected: FAIL (methods missing).
- [ ] **Step 3: Implement.** In one `DB::transaction`: lock both departure rows `lockForUpdate` in ascending id order; re-read the booking; run the checks in this order (movable, same trip, not the same date, target status and future, joiner clash, capacity from the locked row's held count as `reserve()` does); update `trip_departure_id`; `syncDepartureFullness` on both. After the transaction: `waitlist->notifyAvailable` for the old date, then `notifier->send($reservation, 'moved', $reason, 0, $was)` and `notifier->notifyHostOfMove(...)`, with `$was` the old date formatted `D, j M Y`. Return the fresh booking.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/MoveBookingTest.php tests/Feature/ReserveFlowTest.php tests/Feature/PaymentGateTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: move a booking to another date of its trip in the reservation service` and push.

---

### Task 3: The Bookings tab

**Files:**
- Modify: `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/dashboard.blade.php`, `resources/views/components/layouts/admin.blade.php`
- Create: `resources/views/livewire/admin/partials/bookings-rows.blade.php`
- Test: `tests/Feature/AdminBookingsTest.php`

**Interfaces:**
- Consumes: `Reservation::isMovable()`.
- Produces: `Dashboard::TABS['bookings'] = 'Bookings'` (after Hosts); `Dashboard::FILTERS['bookings'] = ['all' => 'All', 'live' => 'Live', 'owing' => 'Owing', 'ended' => 'Cancelled']`, where `live` is `Reservation::HOLDING`, `owing` is live and not fully paid, `ended` is `cancelled`. The search matches joiner name or email, `guest_name`, `guest_phone`, `contact_*` names, `public_token`, trip title, host name; wildcard characters in the term are literal (`like()`). Rows are `Reservation` with `departure.trip.host.hostProfile` and `joiner` loaded, newest first, paginated 25. `filterCounts` has the four keys. The tab also gets a dusk hook per row `admin-booking-{id}` and per action `move-booking-{id}`.
- The nav entry `['bookings', 'Bookings', <calendar-check icon path>, null]` after `hosts`, and `'bookings'` in the phone More list and its `active` set.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/AdminBookingsTest.php`, Livewire tests against `Dashboard` as in `AdminSearchTest`): the tab lists a booking with the joiner's name, trip title and date; search by joiner email, by `public_token`, by trip title and by host name each find it; a term of `%` finds nothing rather than everything; each filter keeps only its bookings and the chip counts match; `?tab=bookings&filter=nonsense` falls back to `all`; a cancelled booking shows no move action and a live one does (`assertSeeHtml('dusk="move-booking-ID"')`); a non-admin cannot reach the tab (route is behind `admin` middleware: assert via `get('/admin?tab=bookings')` as a host gives 403/redirect as the other tabs do).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/AdminBookingsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the tab, filters, query (`bookings(string $term): array` beside `trips()`), the title/about/hint/empty entries and the quiet-empty entries in the dashboard view, the rows partial (`x-admin.row`: lead is the trip cover; body is joiner name with status `x-badge`, then `Trip title · D j M Y · N seats`, then what is paid of what; actions: `Move to another date` as a `con-btn` with `wire:click="moveBooking({id})"` only when `isMovable()`; no other action), and the nav entries. Overview, Finance and the other tabs are not touched.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/AdminBookingsTest.php tests/Feature/AdminConsoleTest.php tests/Feature/AdminSearchTest.php`. Fix any assertion in `AdminConsoleTest` that counts tabs or lists the nav, by updating it to include Bookings. Expected: PASS.
- [ ] **Step 5: Commit** `feat: add a bookings tab to the admin console` and push.

---

### Task 4: The move dialog

**Files:**
- Modify: `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/dashboard.blade.php`
- Test: `tests/Feature/AdminBookingsTest.php`

**Interfaces:**
- Consumes: Task 2 `movableDepartures`, `moveToDeparture` and the exceptions; Task 3 hooks.
- Produces: public properties `?int $movingId = null`, `string $moveTo = ''` (the picked departure id as a select hands it over), `string $moveReason = ''`; methods `moveBooking(int $id)`, `confirmMove(ReservationService $service)`, `cancelMove()`. The dialog (`x-form-dialog`, `close="cancelMove"`) has dusk hooks `move-dialog`, `move-date-{id}` (a radio per date), `move-reason`, `confirm-move`. A full date is disabled and says "Full". On success: close, `dispatch('notify', 'Booking moved to <date>.')`. A refusal (`CannotMoveException`, `TripFullException`, `AlreadyBookedException`, `InvalidTransitionException`) is shown as an error under the dates and the dialog stays open. A trip with no other date says so and has no confirm button. `moveReason` max 200 characters.

- [ ] **Step 1: Write the failing tests** (Livewire, append to `AdminBookingsTest.php`): `moveBooking` opens with the trip's other dates and none of another trip's; a full date is listed as full and picking it is refused; confirming moves the booking, closes, and the row shows the new date; the reason reaches the joiner mail (`Mail::fake`); a date that fills after the dialog opened is refused with a message and the booking stays; confirming with nothing picked says "Pick a date."; a trip with a single date shows the "no other date" line; `cancelMove` closes and resets; a non-admin component call is refused (the component is already admin-only, assert via the route test of Task 3, no new test needed here).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/AdminBookingsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the state, the three methods, and the dialog markup in `dashboard.blade.php` rendered only while `$movingId` is set (so `x-form-dialog` is not teleported, as `meetup-presets.blade.php` does it). Dates as a radio list of cards (day, `spotsLeft` text), not a select; sub text "Everything stays as it is: seats, payments and passes. The joiner and the host are emailed."; footer Cancel and "Move booking" (`con-btn con-btn-primary`, disabled while loading).
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/AdminBookingsTest.php tests/Feature/MoveBookingTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: let an admin move a booking to another date from a dialog` and push.

---

### Task 5: Browser check, look, and notes

**Files:**
- Create: `tests/Browser/AdminMoveBookingFlowTest.php`
- Modify (only if the audit finds something): the views from Tasks 3 and 4

- [ ] **Step 1: Write the Dusk test**: an admin opens `/admin?tab=bookings`, finds a booking by searching the joiner's name, opens the dialog (`@move-booking-ID`), picks a date, confirms, sees the toast text, and the row shows the new date; the database has the new `trip_departure_id`. Follow the dialog traps in memory (`dusk-dialog-entrance-and-escape`: wait for the dialog's animations before reading it, close with Escape via keyboard actions). A phone-size pass (390x844) opens the dialog and finds `@confirm-move` visible and 44px high.
- [ ] **Step 2: Run** `zsh .superpowers/sdd/2026-12-02-trip-cards/tcheck.sh move 'AdminMoveBookingFlowTest|test_audit_admin|test_an_admins_pages_read_clearly'`. Expected: exit 0. The admin contrast and size audits read the new tab and the dialog; fix what they flag.
- [ ] **Step 3: Look at it**: add temporary data on the local DB (a second date on the test host's trip and a booking), sign in with a minted link, screenshot the Bookings tab and the open dialog on desktop and a phone, fix what looks wrong, then remove the temporary rows.
- [ ] **Step 4: Run** the earlier files once more: `vendor/bin/pest tests/Feature/MoveBookingTest.php tests/Feature/AdminBookingsTest.php tests/Feature/AdminConsoleTest.php tests/Feature/DevMailPreviewTest.php`. Expected: PASS. Run `vendor/bin/pint` on the files this plan changed only.
- [ ] **Step 5: Write the memory note** `project-admin-move-booking.md` and its `MEMORY.md` pointer, then **commit** `feat: cover the admin booking move in the browser` and push.
