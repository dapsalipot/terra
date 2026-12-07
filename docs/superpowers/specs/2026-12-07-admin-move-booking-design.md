# Admin: move a booking to another date of its trip

Short design, 2026-12-07. Approach A picked by the user ("A"); "whole booking only, start simple" decided earlier.

## Intent

An admin can take a booking that sits on one date (`TripDeparture`) of a trip and move it to another date of the same trip, without cancelling and re-booking. There is no booking screen in the admin console today, so the admin also needs a place to find a booking.

## Goals

- Find a booking by joiner name, email, phone or booking token, or by trip title, in a new **Bookings** tab of `Admin\Dashboard` (same tab, filter chips, search field and row pattern as Trips and Hosts).
- A row shows joiner, trip, date, seats (`seatsLabel()`), status and what is owed or paid. A live booking has a **Move to another date** action.
- The action opens a dialog (`x-form-dialog`) listing the trip's other dates: the day, spots left, and a date that cannot take the whole party shown as full and not pickable. An optional short reason. A confirm button.
- The whole booking moves: all its seats and participants.
- Payments, passes, participants, payment due dates and the booking token stay as they are.
- The joiner and the host are each emailed.

## Non-goals

- Splitting one person off a group booking.
- Moving between trips.
- Overriding capacity.
- A history table or audit log (the emails carry the record).
- Moving a booking for a host, from the host console.

## Rules (my calls, the user has seen them)

- Movable: `pending`, `awaiting_payment`, `payment_submitted`, `confirmed` (`Reservation::HOLDING`). Cancelled and refunded are not.
- Target: another departure of the same trip, not cancelled, not completed, not in the past, with `spotsLeft() >= party_size`.
- One transaction: lock both departure rows in id order, re-check capacity under the lock, set `trip_departure_id`, `syncDepartureFullness` on both.
- The old date's seats are released: call `WaitlistService::notifyAvailable` on it after the move.
- A joiner who already holds a live booking on the target date (`liveBookingFor`) blocks the move with a plain message.
- A saved payment deadline is left alone even if the new date is earlier.
- Failures (full, wrong state, wrong trip) raise the existing exceptions (`TripFullException`, `InvalidTransitionException`) and the dialog shows them as a message.

## Approaches

- **A. Bookings tab on the admin dashboard.** Chosen: consistent with the console, and gives the admin a way to find a booking at all.
- B. Inside the Trips tab (trip, then date, then bookings): no new tab, but you must already know the trip and date.
- C. A button on the booking's `/r/{token}` page for admins: smallest build, nobody can find it.

## Parts

- `ReservationService::moveToDeparture(Reservation, TripDeparture $to, ?string $reason = null): Reservation`. Business rules and transaction live here.
- `BookingMail` gets a `moved` kind (joiner email: old date, new date, reason, link to the booking page). A host mail for the same event uses the existing host-mail pattern in `BookingNotifier` (`notifyHostOfMove`).
- `Admin\Dashboard`: `bookings` tab, `FILTERS['bookings']` (all, live, needs money, moved is not tracked), search, `moveBooking($id)` / `confirmMove()` / `cancelMove()` and the dialog state.
- `livewire/admin/partials/bookings-rows.blade.php`, the dialog markup, and the Bookings entry in the admin tabs (desktop sidebar and phone More sheet).
- Tests: service (moves, full target, wrong trip, cancelled booking, both departures' fullness, waitlist notified, mail sent), Livewire admin tab (search, dialog, move), Dusk for the dialog.

## Left to the builder

Filter chip set for the Bookings tab, exact wording, row layout, the host email copy.
