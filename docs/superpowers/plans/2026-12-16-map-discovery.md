# Map Discovery Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A public page at `/map` where joiners see which provinces have open trips, how many, and open the trips of a province or town.

**Architecture:** `App\Support\TripMap` gathers open trips into provinces and towns. A full-page Livewire component holds only the category filter; every popout is rendered with the page and Alpine shows the picked one, so a tap makes no request. The drawing is the existing `x-province-map`, given count badges and a pin placed at a point computed from each outline.

**Tech Stack:** Laravel 12, Livewire 3.8 (bundled Alpine, `x-trap`), Tailwind 3.4, Pest 3, Dusk. No new dependencies.

**Spec:** `docs/superpowers/specs/2026-12-16-map-discovery-design.md`

## Global Constraints

- Route `/map`, name `trips.map`, page title and nav label `Trip map`. `/discover` stays as it is.
- "Open trip" is what `/trips` lists: `Trip::listedFor(Auth::user())->notDeparted()`, then `Trip::collapseSchedules()`.
- A trip is in a town and province when any of its places is (its own or a stop's). It counts once per province and once per town. Places with no `municipality_id`, or outside the Philippines, are left off.
- Category is the trip's own place category, as on `/trips`.
- Master only. Conventional commits, no AI attribution. Run only the tests named here. Build with Herd node 22.18.0.
- One Dusk run at a time; follow the repo's Dusk server recipe (database `terra_dusk`, port 8030), then check `.env` still says `APP_URL=https://terra.test`.

## Review Focus

- A province made of many islands (Palawan, Romblon, Dinagat): the count badge and pin sit on its largest island, not in the sea. (Task 2)
- A trip with stops in two towns of one province: province count 1, each town 1, listed under both. (Task 1)
- `?category=` with a value no open trip has, or a list (`?category[]=x`): empty state or ignored, never a 500. (Task 2)
- A followers-first, unpublished, suspended-host or unpayable trip: not counted for a guest. (Task 1)
- Changing category while a popout is open: the popout closes instead of showing another filter's trips. (Task 3)

## Calls made here (not in the spec)

- The heading counts the trips that are on the map, so it matches the badges. It reads `12 open trips on the map`.
- The popout opens centred on wide screens and as a bottom sheet on phones.

---

### Task 1: The data

**Files:**
- Create: `app/Support/TripMap.php`
- Modify: `app/Support/VisitedProvinces.php` (`tripProvinces()`)
- Test: `tests/Feature/TripMapDataTest.php`

**Interfaces:**
- Consumes: `Trip::listedFor(?User)`, `->notDeparted()`, `Trip::collapseSchedules()`, `Provinces::CATALOG`, factories `PlaceFactory::inMunicipality(Municipality)`, `TripFactory::published()`, `UserFactory::host()`.
- Produces:
  - `VisitedProvinces::tripPlaces(): Illuminate\Database\Query\Builder` (`trip_id`, `place_id`; the union now inside `tripProvinces()`, which calls it).
  - `TripMap::for(?User $viewer, string $category = ''): array` returning
    `['total' => int, 'categories' => list<string>, 'trips' => Collection<int, Trip> keyed by id, 'provinces' => [key => ['name' => string, 'count' => int, 'towns' => [townId => ['name' => string, 'count' => int, 'trips' => list<int>]]]]]`.
  - Provinces in `Provinces::CATALOG` order, towns by name, trips soonest first. `categories` ignores the filter and is sorted. Trips are loaded with `place`, `host.hostProfile`, `departures`, `priceTiers`.

- [ ] **Step 1: Write the failing tests.** A local helper makes a published trip by a `host()` user at a place in a given `Municipality`, with one departure next week.
  - `counts a trip once per province and once per town, stops included`: one trip, own place in town A, stops in town A and town B (same province). `total` 1, province `count` 1, both towns `count` 1 and hold the trip id.
  - `leaves out what /trips does not list`: a draft, a past departure, a cancelled departure, a suspended host, a host with no payment methods, a followers-only trip. `total` 0 and `provinces` `[]` for a guest.
  - `leaves out places with no town or outside the Philippines`: `total` 0.
  - `counts two dates of one offering once`: two trips sharing a `trip_group_id`. Province `count` 1.
  - `filters by category but still lists every category`: a hike and a beach trip, `for(null, 'beach')` has `total` 1 and `categories` `['beach', 'hike']`.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/TripMapDataTest.php`. Expected: FAIL, `TripMap` not found.
- [ ] **Step 3: Implement.** Join `tripPlaces()` to `places` and `municipalities` for the collapsed trip ids in one query; group in PHP.
- [ ] **Step 4: Run** the same file plus `tests/Feature/YourPhilippinesTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: gather open trips by province and town`.

### Task 2: The page

**Files:**
- Create: `app/Livewire/Trips/Map.php`, `resources/views/livewire/trips/map.blade.php`
- Modify: `app/Support/Provinces.php`, `resources/views/components/province-map.blade.php`, `resources/css/app.css` (the "Your Philippines" block), `routes/web.php` (after `trips.index`), `app/Support/Handles.php` (`RESERVED` gets `map`)
- Test: `tests/Feature/TripMapPageTest.php`

**Interfaces:**
- Consumes: `TripMap::for()` (Task 1); `<x-filter-chips :options :current>` (it writes to a property named `filter`).
- Produces:
  - `Provinces::anchor(string $d): array{float, float}`: centre of the bounding box of the largest subpath, by box area. Outlines use only absolute `M` and `Z`.
  - `x-province-map` new props, all optional so Your Philippines is unchanged: `noun` (default `'trip'`), `none` (default `'not visited'`), `badges` (bool, default false: each province with a count draws `<g class="map-badge" aria-hidden="true">` with the number at its anchor, and its path carries `data-x`, `data-y`).
  - `App\Livewire\Trips\Map` with `#[TextUrl(as: 'category')] public string $filter = 'all'`.
  - Popout hooks: `dusk="map-popout"`, one block per province `data-popout="{key}"`, one section per town `data-town="{id}"`; list buttons `dusk="list-{province}"` and `dusk="town-{id}"`.

- [ ] **Step 1: Write the failing tests.**
  - `shows the count, the lit province and its towns to a guest`: `/map` is 200, sees `2 open trips on the map`, `aria-label="Benguet, 2 open trips"`, the town names, each trip title and a link to `trips.show`.
  - `narrows everything to a category`: `/map?category=beach` sees the beach title, not the hike title, and the hike's province reads `no open trips`.
  - `says so when there is nothing to show`: no trips gives `No open trips on the map yet`; `/map?category=nothing` gives the same; `/map?category[]=x` is 200. All three link to `trips.index`.
  - `anchors a province on its largest island`: `Provinces::anchor('M0 0 2 0 2 2 0 2Z M10 10 30 10 30 30 10 30Z')` is `[20.0, 20.0]`.
  - `keeps map away from handles`: `map` is in `Handles::RESERVED`.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/TripMapPageTest.php`. Expected: FAIL, 404.
- [ ] **Step 3: Implement.** Layout `components.layouts.site`, top to bottom:
  - Heading `Trip map` with `{n} open trips on the map`.
  - Chips: `all => 'All'`, then `PlaceCategories::label()` per category; hidden when there are none.
  - The map on the `map-sea` panel as on Your Philippines, with `noun="open trip"`, `none="no open trips"`, `badges`, and `:counts` from the data. A visually quiet line above it names the hovered or focused province from its `aria-label`.
  - The boundaries credit line copied from `livewire/joiner/map.blade.php`.
  - The list: each province with its count as a button, its towns with counts indented below; every row at least 44px tall.
  - The popout: `role="dialog" aria-modal="true"`, heading is the province or town name, a close button, then town sections. A row is the cover photo (`loading="lazy"`), title, `M j` of the next departure, `{currency} {number_format(current_price)} / person`, the whole row a link to the trip.
  - Alpine `x-data="{ open: null, town: null, hint: '' }"`: `pick(province, town = null)` does nothing for a province with no popout block. Map clicks, Enter and Space call it from the path's `data-province` (and `data-inset-of` for Palawan's inset). Escape, the close button and the scrim set `open = null`.
  - Focus: `x-trap.inert.noscroll`, started on `$nextTick` after the dialog shows, as `x-more-sheet` does, so focus returns to what opened it.
  - Pin: one `<g class="map-pin">` in the SVG (badges mode only), moved to the picked path's `data-x`/`data-y`, hidden when `open` is null.
  - Chip taps also set `open = null`.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/TripMapPageTest.php tests/Feature/YourPhilippinesTest.php tests/Feature/HostLinkComponentTest.php`. Expected: PASS.
- [ ] **Step 5: Build assets and commit** `feat: add the trip map page`.

### Task 3: Ways in, and the browser check

**Files:**
- Modify: `resources/views/livewire/trips/index.blade.php` (header), `resources/views/components/site-tabbar.blade.php` (`$links`, all four branches)
- Test: `tests/Feature/TripMapPageTest.php`, `tests/Browser/TripMapTest.php`

**Interfaces:**
- Consumes: route `trips.map`, the popout hooks (Task 2).

- [ ] **Step 1: Write the failing feature test** `is reached from Explore and from the Actions tray`: `/trips` sees `route('trips.map')` and `dusk="explore-map"`; as guest, joiner and host, `/trips` sees `Trip map`.
- [ ] **Step 2: Run it.** Expected: FAIL.
- [ ] **Step 3: Implement.** A `Map` button (`dusk="explore-map"`, at least 44px, beside the heading). In the tray, `Trip map` goes first for every branch, with a folded-map icon added to `$ico`.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/TripMapPageTest.php tests/Feature/TabBarCoverageTest.php`. Expected: PASS.
- [ ] **Step 5: Write `tests/Browser/TripMapTest.php`** at 390×844:
  - `a tap opens the province and Escape closes it`: click `[dusk=province-benguet]`, popout shows both towns' trips; Escape; focus is back on the province.
  - `a town shows only its own trips`: click `[dusk=town-{id}]`, the other town's title is not visible.
  - `the keyboard opens it too`: focus the province, press Enter.
  - `changing the category closes the popout`.
  - No horizontal overflow on the page.
- [ ] **Step 6: Run** `php artisan dusk tests/Browser/TripMapTest.php`. Expected: PASS.
- [ ] **Step 7: Screenshot** the page and the open popout at 390px and 1280px from a scratch copy of the dev database; check badge legibility over small provinces and text contrast on the sea panel; fix what fails.
- [ ] **Step 8: Commit** `feat: link the trip map from explore and the actions tray`.
