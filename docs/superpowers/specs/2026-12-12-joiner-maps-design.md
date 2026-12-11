# Pickup points on the joiner side: design

Follows `2026-12-11-google-maps-design.md` (the pin picker, the booking page's "Where to meet", the emails). Approved by the owner on 2026-12-12 as "fix the four".

## Intent

A joiner needs to know where and when to meet, and how to get there, on the day. Four places still say only "Meet at {name}", where the name is the first pickup's label (`trips.meetup_point`): no time, no address, no Directions. Make them read the real pickup points.

## Goals

- The joiner dashboard's next-trip card, the check-in pass, the booking flow's summary and the calendar invite each show the trip's real pickup points.
- Links only (`App\Support\GoogleMaps::directionsUrl`): no new Google service, no key, no billing.
- A trip with no pickup points looks exactly as it does today (the `meetup_point` line).

## Non-goals

Destination map, Explore map, place coordinates, travel time from the joiner's position (all need place coordinates or a billed API; separate project). No live map on the pass: it is screenshotted and often read offline.

## Approaches

1. **Chosen:** one small shared component, `x-meet-spots`, used by the dashboard, pass and booking-flow summary; the calendar invite builds the same facts as text. Reuses `TripMeetup` accessors from the Maps work.
2. Each view loops over `$trip->meetups` itself. Three copies of the same fallback and markup; rejected.

## Design

- `x-meet-spots` takes the trip. Per pickup (by `position`): time, label, address, note is left out (too long for a card), and a "Directions" link when `directions_link` exists. With no pickups it prints `meetup_point` as before, or nothing. Props: `directions` (default true), so the booking-flow summary, where the person has not booked yet, shows time and name only. It inherits text colour from its caller, so it sits on white, on the pass's dark green and in the print view alike; Directions links carry `print:hidden`.
- Dashboard next-trip card: "Meet at" row uses the component (`meetups.municipality` loaded for that one trip).
- Check-in pass: the "Meet at" cell uses the component and spans the full width; no truncation.
- Booking flow summary (`reservations/register`): time and name per pickup, no Directions.
- Calendar invite (`Ics::event`): `LOCATION` is the first pickup's "label, address" (else the old `meetup_point, place, country`); `GEO:lat;lng` when that pickup is pinned; `DESCRIPTION` gains one line per pickup: "Meet at 22:00, Cubao terminal, EDSA. Directions: {url}". Feed and download controllers load `departure.trip.meetups.municipality` so a feed of many bookings does not query per booking.

## Testing

Feature tests per place: pickups with time, address and Directions render; no pickups falls back to `meetup_point`; the join-flow summary has no Directions; the pass hides Directions in print; the invite has LOCATION, GEO and the Directions line, and an unpinned or absent pickup leaves the old LOCATION and no GEO. Existing `CalendarFeedTest`, `CalendarInviteTest`, `SignupTourTest` (the sample pass still says "Meet at") must keep passing.
