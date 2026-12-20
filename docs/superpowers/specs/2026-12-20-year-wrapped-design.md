# Year wrapped: design

Status: waiting for the owner's approval. Date: 2026-12-20.

Third of the five joiner features agreed on 2026-12-18 (passport and wishlist alerts are done, crew album comes after).

## Intent

A joiner's 2026 on joinr.ph as a few story cards, made to be posted, so that friends who see one want an account.

Success: a joiner who went on at least one trip in 2026 opens "Your 2026", swipes through the cards and posts one. It has to be
live before 31 December 2026, while people are posting year recaps. Most joiners will have one or two trips, so every card must
read well with one.

## What exists (found while reading the code)

- `VisitedProvinces::bookings($user)` says which bookings count: the joiner's own, confirmed, on a departure that has started and
  was not cancelled. The map and the passport both use it.
- `TrailStats::summarise()` adds up days, climb, distance and highest summit, and leaves out any figure no host filled in.
- `PassportStamps` makes the stamps; `drawStamp` in `share-trip.js` draws one on a picture.
- `story-art.js` holds the 1080 x 1920 canvas, colours, type, logo and the share sheet.
- Your trips already loads every past booking with its trip and trail detail.

## Goals

- A page, `/my-wrapped` (route `my.wrapped`), showing up to four cards that swipe sideways. Every card is a picture drawn on the
  device, with its own Share and Save. What is shown is exactly what is posted.
- Works on the day it ships, computed from bookings, with no migration.

## Non-goals

- No email or push announcement. The server's mail and scheduler are not set up yet.
- No public page or link, no one else's wrapped, no wrapped for hosts.
- No photos, video, music or animation.
- No names of other travellers, only how many.
- No Premium limit.

## Anti-goals

- A card that brags about nothing: "0 m", "0 people", or an empty stamp page.
- Figures the joiner can spot as wrong, such as the same friend counted once per trip.

## The cards

In this order. A card with nothing to say is left out; the counter counts only the cards shown.

1. **Stamps.** "Your 2026", the year's passport stamps (nine at most, then "+N more"), "N trips" and "M stamps". Always shown; a trip
   whose place has no name adds to the trips and earns no stamp.
2. **Trail.** "Your highest point": the summit in metres and the name of the stop it belongs to (on a multi-stop trip that may not be the trip's own place), then distance on foot and metres climbed, each only if
   known. With no summit, the distance is the big figure, then the climb. Left out when no host filled in any of the three.
3. **Crew.** "You shared the trail with N people", then "Led by" the host, or two names, or two names "and N more". Left out when
   there is nobody but the joiner.
4. **Summary.** "{First name}'s 2026": trips, days, provinces, highest point and people, each line only if it has a figure. It ends
   with the joinr.ph mark and "Find your next trip on joinr.ph". Always shown.

Singular and plural are right for one ("1 trip", "1 day", "1 person").

## The rules

- **Which bookings:** `VisitedProvinces::bookings`, kept to departures whose start date falls in the year by the Philippine
  calendar.
- **A trip:** each departure the joiner went on counts once, however many bookings they hold on it. The same hike in March and in
  November is two trips. (The map counts that as one; a year recap should not.)
- **Days, climb, distance, summit:** `TrailStats`, over those departures.
- **Provinces:** distinct Philippine provinces of those trips' places (`VisitedProvinces::tripProvinces`).
- **People:** travellers on confirmed bookings of those departures, without the joiner's own booker row. The same first name,
  last name and birthday on two trips is one person. A row with no name yet counts by itself.
- **Hosts:** the hosts of those trips, the one travelled with most first.
- **When it is open:** 1 December to 31 January, Philippine time, showing the year that December belongs to. It opens again next
  December with no work.
- **Who:** a signed-in joiner. A host is sent to their console, as on the passport. A guest is asked to sign in. Outside the window
  the page sends them to their passport. With no trip that year it says so and links to Explore.
- **Free for everyone,** including climbed and highest summit. The map's share picture keeps those two for Premium; wrapped does
  not, because its job is to bring in new joiners.

## Getting there

- A banner on Your trips ("Your 2026 is ready") while the window is open and the joiner has a trip that year. It uses the bookings
  the page already loads, so no new query.
- A link on the passport page under the same condition.

## How it is built

- One PHP class in `app/Support` turns a user and a year into the list of cards: each card's words and figures, and a plain
  sentence of its text for screen readers. All counting happens there, so tests check it without reading pixels.
- A new `resources/js/share-wrapped.js` draws each card with what `story-art.js` already has. `drawStamp` moves to `story-art.js`
  so both pictures share it.
- The page passes the cards to the script with `@js` only, since they hold the joiner's name.
- Each picture's file is made as soon as it is drawn, so Share answers the tap.

## Approaches considered

1. **Every card a picture drawn on the device (chosen).** One drawing serves the screen and the post. Cost: layout in canvas code.
2. **Cards as page sections, only the summary a picture.** Easier to style and read aloud, but only one thing to post and two
   looks to keep matching.
3. **One year poster on the passport.** Smallest, and not a wrapped.

On timing, the owner chose this year, small, over December 2027 (fuller history) and an all-year "your year so far".

## Constraints

- Laravel 12, Livewire 3.8, Tailwind 3.4, Pest. No new dependencies.
- Flat joiner page, Geist, no serif, no emoji, brand colours. AA contrast on the cards and page, 44px targets, phone first.
- Long names (place, host, joiner) shrink to fit and never leave the card.
- Deploying it needs `npm run build` on the server. It has no migration of its own; the wishlist one still has to run there.

## Testing

- Pest: which bookings count (year edges by Philippine date, cancelled, pending, someone else's, a friend added to a booking),
  trips and people counted once, each card's left-out case, the open window, who may see the page.
- Dusk: the page draws each card and offers it to share.
- By eye: screenshots of the four cards with one trip, many trips and very long names.

## Left to the builder

Card layouts within the sketch agreed on 2026-12-20, the swipe control and counter, the banner's look, and class and method names.
