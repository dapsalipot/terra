# Philippine places: a locked list of provinces, cities, mountains and beaches

**Date:** 2026-12-03
**Status:** Approved 2026-12-03.

## Why

Hosts type where things are. A destination can be added by hand, a meetup point is a name and a free-text address, a trail's jump-off is a line of text, and "where you are based" is a box that takes anything. The same mountain ends up spelled three ways, an address can name the wrong town, and the province map, the Explore filter and "new to you" in Discover can only count what has a province. The list of places itself has a dozen rows, so most destinations are whatever the first host typed.

The user's words, 3 December: "we need a database of all mountains, beaches, city, and provinces in the philippines so that instead of open text. we will lock in there answers based on our database so that every location is accounted for and no stray data. then if needed exact address then lets just add an open field for the remaining address of the location".

## What the user decided

- 3 December: the list is a database of Philippine provinces, cities, mountains and beaches, and answers are picked from it. Where an exact address is needed, one open field holds the rest of the address.
- 3 December: "we dont block it for now when the mountain or beach or 'destination' is not on our database". A spot that is not on the list never stops a host.
- 3 December: approach 1 below ("1 looks good").

## Goals

1. Every Philippine location a host gives is picked from our own list: province, then city or municipality, then the spot (a mountain, a beach, or a city or town).
2. The list starts full: the 82 provinces the site already has, all 1,634 cities and municipalities, about 2,400 named peaks and about 650 named beaches.
3. Where an exact address is needed, one open line, "the rest of the address", sits under the locked part.
4. A spot that is missing is saved anyway, under a real city or municipality, marked unchecked, and goes to staff to confirm, fix or merge.
5. Nothing that exists today changes for a joiner: trips, bookings, reviews, the map and Explore keep working on the same province keys.

## Non-goals

- Barangays as a list. The open line holds the barangay.
- Islands, surf breaks, waterfalls, caves and lakes in the first import. They stay places that hosts and staff add, now under a city or municipality.
- New places outside the Philippines. The eight foreign places already in the list stay as they are.
- Staff editing of the imported rows. Only places hosts added can be edited, merged or deleted, as now.
- Storing coordinates, pins or distances for places. Coordinates are used once, at build time, to find the municipality.
- Any call to OpenStreetMap, the PSA or a boundary service while the site runs.
- A joiner-side form. No joiner field asks for a location today.

## It fails if

- A host with a real trip cannot publish because a spot is missing from the list.
- A page ships the whole list: the trip form, the admin merge menu and the duplicate check all read the full places table today and would carry thousands of rows.
- The picker fills with junk: unnamed or one-word peaks ("Hill", "Peak"), names that are really areas, or one mountain listed several times.
- An imported mountain is filed under the wrong province, because the province map and Explore would then show it in the wrong place.
- A place's province and its city or municipality disagree.
- Any existing trip, booking, review or map fill changes.
- A host who is typing meetup details loses them when the province changes (see the Livewire constraint below).
- The pickers fail on a phone or by keyboard.

## Constraints

- Laravel 12, Livewire 3.8 and Alpine. No new dependency, so no map or GIS package.
- The province key (`App\Support\Provinces::CATALOG`, 82 keys, Metro Manila counted as one) stays the one province name that places, the map and Explore share. `places.province` stays and is filled from the municipality.
- The database stays tolerant: every new column is nullable, so old rows, foreign places and half-written drafts load. The lock is enforced when a host saves, in the forms and in `PlaceService`.
- The Livewire whole-root merge trap (see memory) applies to the meetup rows, which live in the `meetups` array. When the province changes, the server must not rewrite a sibling field of the same array; the municipality is checked against the province when the trip is saved, or the browser clears it in the same update.
- Text AA contrast, 44px touch targets, keyboard use of the pickers, no horizontal scroll at 320px.
- Targeted tests only, no full sweep.
- OpenStreetMap data is under the ODbL: the site needs a credit line, and the list is not offered as a download. The GitHub repository is public, so the committed data file is itself a published database: it carries the ODbL notice and credit in a README beside it. The rest of the code is not affected.

## How it works

### The list

A `municipalities` table holds the 1,634 cities and municipalities of the Philippine Standard Geographic Code: the code, the name, whether it is a city, and its province key. Metro Manila's 17 are filed under the `metro-manila` key. Two independent cities with no province in the code are filed where the map already puts them: City of Isabela under Basilan, Cotabato City under Maguindanao.

`places` gains a link to its municipality, where it came from (seed, OpenStreetMap, code list, host) with the source's own id so an import can run twice without duplicates, a normalised name for searching and the duplicate check, and a "checked" stamp. A place counts as checked when it came from the import or staff confirmed it, and as unchecked when a host typed it and no one has reviewed it yet. A foreign place has no municipality.

Provinces stay in code (`Provinces::CATALOG`), not in a table: the map, Explore and the places already read that key, and the list of provinces hardly ever changes. The municipalities and the places are in the database. A city or town is a place of the existing `city` type and is filed under its own municipality, so a host who picks "Sagada" gets a place whose city or municipality is Sagada.

The four Philippine places already in the list (Mount Pulag, El Nido, Siargao, Coron) keep their rows, their trips and their reviews and gain a municipality; Siargao goes under General Luna, where surfers go. Any other existing row that cannot be matched stays as it is, unchecked, and shows up for staff.

### Picking a destination

One search box, as the trip form has now, but the server answers it: from two letters, up to eight matches, each showing the name, the type, and "City or town, Province". A mountain that stretches over several towns is found by its name, not by guessing the town. Places already on the trip are left out. The trip form no longer loads every place; it loads the ones on the trip.

### A spot that is not on the list

At the foot of the results, "Not on the list? Add it" opens today's add form with one more step: province, then city or municipality, then the name and the type. It saves a place under that municipality, with the province taken from it, marked unchecked, and adds it as a stop at once. The existing rules stay: the name must be one spot, not an area, and ten new places a host a day. The same-name check gets softer, because "never blocks a host" has to hold and two real spots can share a name ("White Beach" is on the list many times). The same name in the same city or municipality is refused and the existing place is offered. The same name elsewhere in the province is shown as "Already on joinr.ph in Puerto Galera. Is it this one?" with a button to use it, and the host can go on if it is not.

An unchecked place is usable by every host straight away and looks the same to joiners, as a host-added place does today.

A single setting, `JOINR_ALLOW_UNLISTED_PLACES` (default on), turns this into a block: the add form is hidden, `PlaceService::add` refuses, and the box says to email the spot's name and town. There is no staff "add a place" form behind it yet, so the setting is a lever for later, not a finished mode.

### Where else the lock applies

| Where | Today | After |
|---|---|---|
| Pickup and drop-off points (trip and saved presets) | name, free-text address, optional pin | province, city or municipality (both required), the name as now, and the address field becomes "rest of the address" |
| Trail jump-off | one line of text | city or municipality (starts as the mountain's own), and the line becomes the barangay or trailhead |
| Host base ("where you are based") | text up to 80 characters | province and city or municipality; no open line |
| Trip destinations | picked from the list, or added by hand | picked from the list, or added under a municipality |

The maps link on a meetup searches the address together with the municipality and province. Wherever a province is shown beside a place today, the municipality comes before it ("Kabayan, Benguet").

The lock needs a Philippine city or municipality to pick, so it applies only to a trip with at least one Philippine stop. A trip whose every stop is one of the foreign places already in the list (Mount Fuji, Rinjani) keeps open pickup, drop-off and jump-off lines as today. Host base is optional, as it is now, so a host based abroad leaves it empty.

Old meetups, jump-offs and host bases keep the text they have. They display as before, and the form asks for the city or municipality the next time the host saves. Nothing is guessed from old text.

The meetup's own name ("Cubao terminal") stays an open line. A terminal, a mall or a gas station is not something the list can hold; what the list fixes is the town and province it is in.

### Staff review

The admin Places tab gets a "Needs review" filter for unchecked places. For each row staff can confirm it (stamp it checked), edit it (the form now has the city or municipality too), merge it into an existing place, or delete it if no trip uses it. The merge menu stops listing every Philippine place; it offers the places of that province, searchable.

### Building the data

A script in `scripts/`, like `build-province-map.php`, reads downloaded files and writes the two data files the importer reads. The downloads are not committed; the output is, with a short README that names the sources, dates and licences. The script works without the network at run time: it reads the saved downloads.

- Municipalities: the PSGC list (1,634 rows).
- Peaks and beaches: OpenStreetMap, named `natural=peak` and `natural=beach` in the Philippines (2,474 and 668 in the check). A peak's elevation fills `elevation_m` when it is a whole number a Philippine mountain could have, which also pre-fills the host's height field.
- Each point's municipality: geoBoundaries ADM3 shapes (2020, CC BY 3.0 IGO), matched to the PSGC list by name and province, the province itself coming from the ADM2 shapes the province map was built from. The cities are the PSGC rows themselves.

The check run on 3 December: 1,623 of the 1,647 shapes match exactly one municipality by name and province without help. The 24 left are Manila's districts (all one city, "City of Manila") and a few renamed towns, so a small hand table finishes it. Twelve municipalities on the list are newer than the 2020 shapes and have none; a place inside one is filed under the town it was split from. 2,463 of 2,474 peaks fall inside a shape. Beaches sit on the shore, which the simplified shapes cut, so only 396 of 668 fall inside; 261 more are within 3 km of one. A point outside every shape is given the nearest shape within 3 km; the 11 beaches and 4 peaks beyond that, offshore or outside the country, are left out unless placed by hand.

Rules for what comes in: a name is needed; a name that is only a general word or an area is skipped (the existing `PlaceNames::isTooBroad` decides); the same normalised name in one municipality becomes one place; a name that exists in the province already, such as the seeded Mount Pulag, joins the existing row instead of making a second. A place's slug stays unique, using the municipality when two spots share a name ("White Beach" is on the list many times).

### Credits

A line in the site footer: place data from OpenStreetMap contributors (ODbL), the Philippine Statistics Authority and geoBoundaries (CC BY 3.0 IGO), with a link to the sources.

## Approaches

| Choice | Options | Picked and why |
|---|---|---|
| Where the list lives | **1.** Grow today's `places` and add a `municipalities` table. **2.** A new gazetteer that replaces `places`. **3.** Only bulk-load `places` and leave meetups and host base as text. | **1.** Trips, stops, reviews, the map, Discover and the three-place limit already run on `places`, so they keep working. 2 rewrites all of that for the same result for a joiner. 3 leaves most of the stray text. |
| Not-listed spots | Block until staff add it; or save it under a locked city or municipality and review later. | Save and review. Decided by the user. |
| Peak and beach source | OpenStreetMap; Wikidata (CC0). | OpenStreetMap: 2,474 named peaks and 668 beaches, with coordinates, against 1,907 mountains and 211 beaches in Wikidata, only 113 with a height. Costs a credit line and ODbL care. |
| Which towns are destinations | The 146 cities only; every city and municipality. | Every one. Many of the places people book (Sagada, El Nido, Banaue, Coron) are municipalities, not cities, and leaving them out would send most hosts to "not on the list". |
| Where provinces live | A `provinces` table; the existing catalog in code. | The catalog. The map, Explore and every place read its key today, and it changes about once a decade. |
| Finding the municipality | Ask a geocoder per point; use boundary shapes offline. | Shapes offline: no rate limits, no runtime dependency, and the same answer each run. |

## Testing

- The importer: a second run adds nothing; a seeded place keeps its id and trips and gains a municipality; junk, broad and repeated names are skipped; every place's province equals its municipality's.
- The data: the municipality count, every province key valid, every place's municipality exists.
- Search: two letters, at most eight results, places on the trip left out, one query, never the whole table.
- Adding a spot: needs a province and a municipality that belongs to it; saves unchecked and usable; the daily cap and the broad-name rule still hold; the same name in the same city or municipality is refused with the existing place offered, and the same name elsewhere in the province asks and lets the host go on; the setting off refuses it.
- Meetups, jump-offs and host base: a city or municipality is required and must belong to the province; old rows without one still display and still load in the form; a trip with only foreign stops saves with open lines.
- Staff: the Needs review filter, confirm, edit with a municipality, merge, delete.
- One browser flow on a phone: find a mountain by name, add a missing one under a town, publish. One slow-connection check that changing the province while typing in a meetup row loses nothing (the model is `JoinerRegistrationTest::SLOW_CONNECTION`).
- Contrast of the new pickers by the audit; photos are not involved.

## Calls made here, to check

1. **Every city and municipality is a destination**, not only the 146 cities.
2. **Unchecked places are live at once** and look like any other to joiners.
3. **Meetups, drop-offs and jump-offs require a city or municipality**; old ones keep their text until edited.
4. **Host base is province and city or municipality only**, no open line.
5. **The meetup's name stays open text.**
6. **Islands, surf breaks, waterfalls, caves and lakes are not imported.**
7. **Metro Manila is one province**, as on the map.
8. **The blocking setting exists, with no staff add form behind it.**
9. **Places in the twelve towns newer than the 2020 shapes are filed under the town they were split from.**
10. **The same-name check blocks only inside one city or municipality**; elsewhere in the province it asks and lets the host go on.
11. **A trip with no Philippine stop keeps open address lines**, because there is no Philippine town to pick.
12. **The committed data file carries the ODbL notice**, because the repository is public.

## Left to the builder

The exact columns and names, the order and size of the search results, the combobox markup and copy, how a town's display name is written ("City of Baguio" or "Baguio City"), which language the build script is in, how the importer is run on a server (a command run once after `migrate`, written into `docs/DEPLOY.md`), the hand table for the 24 unmatched shapes, the Manila districts, the footer wording, the demo data and seeders, and the factories. The old free-text `places.region` stays in the table, unused.

## Honest limits

OpenStreetMap is volunteer data. Some peaks will have odd spellings or heights, some towns have no listed mountain, and a spot on a municipal border can land in the next town. The boundary shapes are from 2020, and a city or municipality created after the list was saved is missing until the data build is run again. Staff cannot yet fix an imported row from the admin; a bad one is fixed by running the import again with a correction, or in the database. The names are as OpenStreetMap writes them, in English or Filipino. When the blocking setting is turned on, hosts email a missing spot and staff add it by hand.
