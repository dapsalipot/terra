# One pickup, one drop-off per booking: design

Follows `2026-12-12-trip-journey-design.md`. Owner said on 2026-12-12: "the user should only select one pickup and one drop-off point". The journey was built from every point the host listed; it should be the joiner's own two.

## Intent

When someone books, they choose where they will join the trip (one of the host's pickup points) and where they will get off (one of the host's drop-off points). From then on every joiner-side page shows their own journey: their pickup, the mountain, their drop-off.

## Goals

- The booking form asks for one pickup and one drop-off, chosen from the host's list. The booking remembers both.
- The booking page, dashboard card, check-in pass, booking emails and calendar invite show the joiner's own pickup and drop-off, and the journey map runs between those two and the destination.
- The booking form's summary shows the journey for whatever the joiner has picked so far, updating as they choose.
- Old bookings (no choice recorded) and trips whose host listed no points look and behave as they do today.

## Non-goals

Changing the choice after booking (the host and joiner sort it in chat for now). Showing the host which joiner chose which point on the roster, or headcount per point (a natural next step). A choice per traveller: it is per booking. A capacity per point.

## Constraints and calls

- A joiner must choose when the host listed two or more points of that kind. With exactly one, it is recorded automatically and the form does not ask. With none, nothing is asked.
- The booking stores the point by id (`reservations.pickup_id`, `dropoff_id`, nullable, set null if the point is deleted, in which case the booking falls back to showing every point).
- **The host's trip form deletes and re-creates every pickup row on each save**, so ids change and a joiner's choice would be wiped by any host edit (even a typo fix). The form must keep each row's identity: rows carry their id, saving updates in place, creates new rows and deletes only removed ones. This also stops drop-off rows from piling up, since today only pickups are deleted before the re-insert (`$trip->meetups()` is the pickup relation). A form row whose id belongs to another trip (a duplicated trip) is treated as new, never updated.
- The trip page's "The journey" card goes: nobody has chosen yet there. Its per-point cards and maps stay.
- Free: still the Embed directions map, no new Google service.

## Approaches

1. **Chosen: store the choice by id and keep point identity across host edits.** Correct when the host later edits a point's time or address: the joiner sees the new details.
2. Copy the chosen point's text onto the booking. No identity change in the host form, but the copy goes stale the moment the host fixes a time or moves a pin. Declined.
3. Store the chosen point's position in the list. Breaks when the host reorders or removes a point. Declined.

## Design

- `Reservation::pickup()` / `dropoff()` belongs-to `TripMeetup`; `Reservation::pickupPoints()` and `dropoffPoints()` return the chosen one as a one-item collection, else every point of that kind (the fallback rule, in one place).
- `TripJourney::for(Trip $trip, ?Collection $pickups = null, ?Collection $dropoffs = null)`: same as today but over the given points (default: all).
- Booking form: a card "Where will you join, and get off?" after "How many seats?", with a radio list for each kind that has two or more points (time, name, address); draft-saved; shown in the confirm sheet; validation messages in plain words.
- Joiner pages read `$reservation->pickupPoints()` / `dropoffPoints()` instead of the trip's whole lists: booking page "Where to meet", dashboard next-trip card, check-in pass, the three booking emails and the invite.

## Left to the builder

Exact card layout and wording matching the form's other cards; the confirm sheet's layout.
