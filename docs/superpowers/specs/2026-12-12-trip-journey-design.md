# Trip journey map: design

Follows `2026-12-12-joiner-maps-design.md`. Owner picked "Free route map" on 2026-12-12.

## Intent

A joiner (and anyone deciding to join) should see the whole trip as one journey on one map: the pickup spots the host chose, then the mountain (the destination), then the drop-off spots, in that order, as a real road route. Shown where a single-pin map shows today, and in the booking flow.

## Goals

- One embedded route map, pickups in order, the destination place, drop-offs in order, with a one-line caption in the host's own words ("Victory Liner Cubao → Mount Pulag → Baguio terminal").
- Free: the Maps Embed API directions mode has no usage limit and no new Google service. Needs the existing `GOOGLE_MAPS_KEY`.
- Anywhere it cannot be drawn, today's behaviour stays: no key, fewer than two placeable stops, or more than 10 stops.

## Non-goals

Custom numbered pins and our own route line (needs the billed Maps JavaScript API). A host-pinned jump-off for the mountain (later, if Google's lookup by name lands wrong). Distance and time in our own copy (Google's panel shows them). Ferries and flights: the route is driving.

## Constraints

- The mountain has no coordinates in the app (`places` holds only a name and country), so Google finds it by `"{name}, {country}"`. That can land on the nearest town rather than the jump-off. Accepted for now.
- A stop with neither a pin nor an address cannot be placed and is left off the route; it still appears in the pickup and drop-off lists.
- The Embed API's waypoint limit is not documented; the journey is capped at 10 stops in total (so at most 8 waypoints).
- Embed pages use the one public key; no new key, no billing.

## Approaches

1. **Chosen: Google's embedded route (`embed/v1/directions`).** Free, unlimited, same iframe pattern as today. Stop names in Google's own panel come from its address data, not the host's labels, so a caption carries the host's words. 
2. Our own Maps JavaScript map with numbered pins and a drawn line. Full control; every page view is a billed map load, and the mountain still needs coordinates. Declined by the owner for now.

## Design

- `GoogleMaps::journeyUrl(array $stops): ?string`: `$stops` are place strings ("lat,lng" or an address) in order. Null without a key or with fewer than 2 or more than 10 stops. Otherwise the embed directions URL: first stop = origin, last = destination, the rest = waypoints (pipe-separated), `mode=driving`, everything URL-encoded; a `|` inside a stop is stripped so it cannot split a waypoint.
- `TripJourney::for(Trip $trip): ?array{url: string, labels: list<string>}`: pickups (pin, else address), then the destination place (`"{name}, {country}"`), then drop-offs; stops that cannot be placed are skipped. Does nothing, and queries nothing, when there is no key.
- `x-trip-journey` (prop `journey`, the array above or null): an iframe titled "Map of the journey" plus the caption; prints nothing for null.
- Where it appears: the dashboard's next-trip card and the booking-flow summary (replacing the single-pin map from `x-meet-spots :map`, which stays as the fallback); a "The journey" card on the trip page above the pickup and drop-off cards; the booking page's "Where to meet" section above its spot cards. The trip page's and booking page's per-spot maps stay as they are.
- Not on the check-in pass or the calendar invite (offline and static).

## Left to the builder

Exact classes and spacing, matching the existing cards. Wording of the card subtitle.
