# Trip passport: design

Status: waiting for the owner's approval. Date: 2026-12-18.

This is the first of five joiner features agreed on 2026-12-18, built one at a time in this order: passport and stamp card (this
document), wishlist alerts, year wrapped, crew album. Each gets its own design and its own approval.

## Intent

New joiners have little reason to make an account before their first trip, and little to show for it after. The passport gives
every finished trip a collectible, shareable result: a hand-inked stamp for the place, kept on one page, and drawn onto the story
picture a joiner already shares from their booking.

Success: a joiner who has been on a trip opens "Your passport", sees a stamp for each place they have been, and posts the trip's
story picture with the stamp on it. A visitor who sees that picture understands "this is something I get by joining a trip".

## What exists (found while reading the code)

- `VisitedProvinces` already decides which of a joiner's bookings count: their own, confirmed, on a departure that has started and
  was not cancelled, never a guest booking. The passport uses the same rule.
- A joiner's story picture already exists: `TripCard::data($trip, $viewer, 'joiner', $reservation)` feeds `share-trip.js`, shown on
  the booking page (`reservations/show.blade.php`). It has the place, province outline, date, host, who went and trail figures. So the
  "postcard" in the earlier sketch is not a new picture: the stamp is added to this one.
- Hosts scan joiners in at check-in; that sets `reservation_participants.checked_in_at`.
- Your Philippines (`/my-map`, route `my.map`) is the sibling page, and a free joiner's map shows only their latest three trips.

## Goals

- A passport page, `/my-passport` (route `my.passport`), with one stamp for each place the joiner has been.
- A stamp is for a place, not a trip. The place is the trip's own place (`trips.place_id`), not each of its stops. A later trip to the
  same place adds its date to the stamp; it does not make a second stamp.
- A stamp earned by a confirmed booking on a started, uncancelled departure, the same rule as the map.
- A stamp is inked in terracotta when the host scanned someone in on that booking, and in pine when they did not.
- The stamp is drawn onto the joiner's trip story picture.
- Works the day it ships for every joiner who already has past trips, with nothing to run: stamps are computed, like the map.

## Non-goals

- No badges, levels or "stamps to next badge". The earlier sketch had them; they need rules nobody has decided.
- No Premium limit. The map veils older trips on the free plan; a passport that did the same would punish the people it is meant
  to attract.
- No stamp for each stop of a multi-stop trip, and no stamp for places only seen on the map.
- No new share picture, no new share button, no changes to the map's picture.
- No public passport and no one else's passport visible.
- No new table, migration or scheduled job.

## Anti-goals

- A passport that looks like a game UI with progress bars, confetti or points. It stays quiet: muted, Geist, no serif, no emoji.
- Stamps that can be earned without a real booking, or that disappear when a host later takes a trip down. The booking happened.
- Words that explain what a "joiner" is.

## Constraints

- Laravel 12, Livewire 3.8, Tailwind 3.4, Pest. No new dependencies.
- Joiner pages are flat (`x-flat-section`), white page, brand colours ink, pine, moss, terracotta, off-white. AA contrast, 44px
  targets, phone first.
- The picture is drawn on the device (`share-trip.js`, `story-art.js`) and stays that way. The data that goes into the page holds
  the joiner's name, so it goes in with `@js` only.
- Hosts are redirected away from the page, as the map does. The page needs a signed-in user.
- A trip with no place, or a place with no name, gives no stamp.

## Approaches considered

1. **Compute stamps from bookings when the page opens (chosen).** One query, the map's rule, no table, no backfill. Every existing
   joiner has stamps at once. Cost: nothing extra can be kept on a stamp, such as a note or a chosen date, without a table later.
2. **A `stamps` table written at check-in or when a departure completes.** Allows per-stamp extras. Costs a migration, a backfill,
   and a job to keep it right when a booking is cancelled or refunded; and it would be a second source of truth beside the map.
3. **Compute now, add a table only when a stamp needs to hold something.** This is approach 1 with the door left open. It is the
   plan: nothing in approach 1 stops it.

Picked by the owner's approval of the rule on 2026-12-18; the approach itself is my call (outcomes were agreed, not the how).

## The decisions

**Stamp.** `App\Support\PassportStamps::for(User): Collection` returns one entry for each place, latest visit first:
`place_id`, `name`, `province` (label or null), `first` and `last` (dates, Manila), `trips` (count of distinct trips),
`inked` (bool), `bookings` (list of that place's booking tokens with trip title and date, latest first, for the panel).
`inked` is true when any participant of any counted booking at that place has `checked_in_at` set.
The counted-booking query is the one `VisitedProvinces::counted()` builds; the builder should lift that query to a shared place and
join `trips.place_id` onto it, not copy it.

**Look of a stamp.** A ring with the place name (at most two lines, shrunk to fit) and the month and year of the last visit
inside, slightly rotated. The rotation is a fixed number from the place id, between -8 and 8 degrees, so a stamp never moves
between visits to the page. Inked is terracotta on off-white, plain is pine. Both pass AA on the page and on the picture. One
function draws it for the page (SVG in Blade) and one for the picture (canvas); they must look alike.

**The page.**
- Title "Your passport" in the console-style header the joiner pages use, and one quiet line: "3 stamps" or "1 stamp".
- A grid of stamps, 2 across on a phone, 4 on desktop. Each is one 44px+ button that opens a panel for that place: the place,
  its province, the dates, and each booking with a link to its booking page, where the story picture is.
- Empty space is filled with dashed empty rings up to a full row of at least 6 slots in all, labelled "Your next place". They are
  not clickable and carry no data.
- With no stamps at all: an invitation in place of the grid, "Your first stamp comes after your first trip", with a link to
  Explore.
- Linked from where Your Philippines is linked now: the joiner's phone Actions tray (`site-tabbar.blade.php`), the dashboard link
  to the map (`joiner/dashboard.blade.php`), and a link on the map page and the passport page to each other. Hosts never see them.

**The picture.** `TripCard::data` gains `stamp` for a joiner card: place name, month and year, `inked`, or null when the booking
does not count yet. `share-trip.js` draws it in a corner of the picture that no text or face sits under, in every style the
picture has. The builder picks the corner by looking at the picture; the stamp must not lower any text's contrast.

**Copy.** Sentence case, no exclamation marks, no emoji, "stamp" and "passport" only. Panel button: "Open booking". Nothing says
what a joiner is.

## What is left to the builder

- Exact grid spacing, stamp size on each screen, and the panel's form (a dialog on desktop, a sheet on a phone, like the map's
  panel), following the map page's patterns.
- Where the stamp sits on each style of picture.
- The wording of any aria labels, in the same plain voice.

## Tests

- `PassportStamps`: counts a confirmed started booking; skips unconfirmed, cancelled departure, future departure, guest booking,
  someone else's booking; two trips to one place give one stamp with `trips` 2 and both dates; a trip taken down still stamps;
  `inked` only when a participant was scanned in; a place without a name gives none; latest visit first.
- Page (Livewire): a host is redirected; a guest is sent to sign in; stamps and the count show; the empty state shows with no
  stamps; the panel opens for a stamp and lists its bookings; the empty slots are not buttons.
- `TripCard::data`: `stamp` present for a counted booking, null for a host card and for a booking that does not count yet.
- Browser (Dusk), one test: the page shows a stamp for a seeded trip; and the booking page's picture canvas draws with the stamp
  without an error. Run only these, never the full suite.

## Open for the owner

Nothing blocks the plan. Calls I made that you can change: stamps for the trip's own place only (not each stop); any scanned
participant inks the stamp; no Premium limit; no badges in this version.
