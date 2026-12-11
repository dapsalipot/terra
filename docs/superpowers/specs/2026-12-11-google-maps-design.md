# Google Maps for pickup and drop-off points

Status: draft for approval, 2026-12-11. Size: a small project, two phases, no schema change.

## Why

Pickup and drop-off points already use Google Maps, but the cheapest way: a keyless embed and a "Directions" link on the trip page, and a host sets a pin by opening google.com/maps, copying a coordinate pair and pasting it into two boxes. That is the clunkiest step in the host form, and a joiner has to go back to the trip page on the day to find where to meet. The owner has agreed to a Google Cloud billing account, so a real key is available.

Goals:
- A host finds a spot by typing its name or tapping a map, with no copy and paste.
- A joiner sees where to meet, and gets directions, on their booking page and in their confirmation and pre-trip emails.

## Non-goals (anti-goals)

- No coordinates for destinations (`places`), no map of a trip's destinations, no Explore map. That is a later project: it needs coordinates stored for thousands of imported places.
- No live JavaScript maps on public pages. Each load would be billed, and cost would follow traffic. Public pages keep the Embed API.
- No Static Maps images in emails (billed per image). Emails get a Directions link.
- Do not make the site depend on Google: with no key set, the host dialog and trip page behave exactly as they do today, and tests and local development never contact Google.

## Approaches considered

- **A. Google for the interactive picker; Embed API for display (chosen).** Maps JavaScript API and Places Autocomplete (Places API (New); the legacy widget is closed to new projects) only in the host pin dialog, used rarely. Display maps use the Maps Embed API with the same key. As far as we know the Embed API has no usage charge; the picker is the only billed use, and it is low volume.
- **B. Live JS maps everywhere.** Nicest to look at, but every public page view is billed.
- **C. Only the picker, leave display alone.** Smallest, but the trip page keeps its plain keyless embed.

## Design

### Setup (one key)

- `GOOGLE_MAPS_KEY` in `.env`, read as `config('services.google.maps_key')`, listed in `.env.example` and `docs/DEPLOY.md`.
- One browser key. The owner restricts it in Google Cloud to the referrers `joinr.ph/*` and `terra.test/*`, and to the Maps JavaScript, Places and Maps Embed APIs, and sets a monthly budget alert. The key is visible in page source by design; the restrictions are what protect it.
- Empty key means every feature below falls back to today's behaviour.

### Phase 1: host pin picker

Pins are set in one place: the shared `x-point-dialog` (used by the points pages and by the trip form's "add a point"; the trip wizard only picks saved points). Pins stay in the existing `lat` and `lng` columns on `host_meetup_presets` and `trip_meetups`.

- With a key, the dialog's "Map pin" section shows a search box (Places Autocomplete, Philippines only) and a map (about 240px high). Choosing a result, tapping the map or dragging the marker writes `lat` and `lng`. The two boxes stay in the dialog, tucked under "Enter coordinates yourself", and keep working, including the paste-a-pair splitting in `spot-pin.js`.
- The map opens on the saved pin, otherwise on the whole Philippines; the search box does the narrowing. (Opening on the picked town would need the Geocoding API, a fourth billed API, so it is left out.)
- The Google script loads lazily, only when the dialog opens and a key exists.
- Choosing a search result sets the pin only. It does not fill the address or the province and town selects: Google's formatted address repeats the town and province, which the point already stores separately.
- A map inside a dialog renders blank if built while hidden, so it is built when the dialog is shown.

### Phase 2: joiners get the map where they need it

- `TripMeetup::map_embed_url` uses the Embed API (`maps/embed/v1/place`) when a key is set, and the current keyless URL otherwise. This also upgrades the trip page.
- The Directions button goes straight to turn-by-turn (`maps/dir/?api=1&destination=`) from the joiner's own location, for a pinned spot, and to a search by address for an unpinned one.
- The booking page (`Reservations\Show`) replaces its one-line meeting point with a "Where to meet" card: each pickup (and drop-off) with time, name, address, note, an embedded map when pinned, and a Directions button.
- The booking-confirmed email and the pre-trip email list each pickup with time, name, address and a Directions link. The pre-trip email already lists the spots and gains the link.

### Privacy

The Privacy page says no tracking tools from other companies and only the cookies the site needs. A Google map or the picker means Google sees the visitor's address and may set its own cookies on those pages. That was already true of the keyless embed. The page is updated to say it.

## Testing

- Feature tests: the dialog shows the picker only when a key is set and shows today's boxes otherwise; embed URL and directions link for pinned, unpinned and no-key cases; the booking page card; the two emails.
- Nothing in tests contacts Google.
- The picker itself needs a real key and a browser, so it is checked by hand after the owner creates the key.

## Left to the builder

- Exact markup and styling, and the Alpine component's structure.
- Whether the booking page also shows drop-offs in the same card (assumed yes).
- Wording of the email blocks.
