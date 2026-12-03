# Philippine Places Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every Philippine location a host gives is picked from a locked list (82 provinces, 1,634 cities and municipalities, about 2,400 peaks, about 650 beaches) with one open "rest of the address" line, and a spot missing from the list is saved unchecked for staff instead of stopping the host.

**Architecture:** Grow today's `places` table (a municipality link, where the row came from, a normalised name key, a checked stamp) and add a `municipalities` table; provinces stay in `Provinces::CATALOG`. A build script turns saved downloads into two committed JSON files, an idempotent importer loads them, and every form picks province, then city or municipality, through one shared `<x-location-picker>`. The destination search moves from the browser to the server.

**Tech Stack:** Laravel 12, Livewire 3.8 (+ Volt), Alpine, Tailwind 3.4, Pest 3, Dusk, PHP 8.2. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-03-philippine-places-design.md` (approved, commit 05a3203). Read it with this plan; where the two differ, the spec wins.

## Global Constraints

Copied from the spec's Constraints and non-goals:

- Laravel 12, Livewire 3.8 and Alpine. No new dependency, so no map or GIS package.
- The province key (`App\Support\Provinces::CATALOG`, 82 keys, Metro Manila counted as one) stays the one province name that places, the map and Explore share. `places.province` stays and is filled from the municipality.
- The database stays tolerant: every new column is nullable, so old rows, foreign places and half-written drafts load. The lock is enforced when a host saves, in the forms and in `PlaceService`.
- The Livewire whole-root merge trap applies to the meetup rows, which live in the `meetups` array. When the province changes, the server must not rewrite a sibling field of the same array; the municipality is checked against the province when the trip is saved, or the browser clears it in the same update.
- Text AA contrast, 44px touch targets, keyboard use of the pickers, no horizontal scroll at 320px.
- Targeted tests only, no full sweep.
- OpenStreetMap data is under the ODbL: the site needs a credit line, and the list is not offered as a download. The GitHub repository is public, so the committed data file carries the ODbL notice and credit in a README beside it.
- Any call to OpenStreetMap, the PSA or a boundary service while the site runs is out. The build script reads saved downloads.
- Barangays are not a list, islands, surf breaks, waterfalls, caves and lakes are not imported, no new places outside the Philippines, no coordinates stored on places.

The user's standing rules, which override the skill defaults:

- Work on `master`. No worktrees, no new branches, no merges, no PRs.
- After each task: stage, commit and push to `origin master`. Conventional Commit prefix (`feat:`, `fix:`, `chore:`, `docs:`, `build:`), lowercase imperative subject. **No Claude or AI signature, attribution or `Co-Authored-By` line.** Never force-push, amend or rebase.
- Dusk swaps `.env` while it runs: never run Pest, tinker or the dev site during a Dusk run, and one Dusk run at a time. Run it with `zsh .superpowers/sdd/2026-12-02-trip-cards/tcheck.sh <label> "<filter regex>"`; it builds first, and its last line reads `dusk <filter>: Tests: N passed (...), exit 0`.
- Build assets with Herd's node: `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH"`.
- Before each commit run `vendor/bin/pint --dirty --test` and fix findings in your own lines. `routes/web.php` and `tests/Feature/TripScheduleTest.php` already fail Pint at HEAD: leave them.
- Do not call the importer or the build script from `DatabaseSeeder`: `DemoSeederTest` runs the whole seeder.

## Review Focus

The inputs the spec implies and that are most likely to bite, with the task whose tests pin each:

1. **A host with a real trip is never stopped.** A spot missing from the list (Task 4, Task 9 phone flow); a trip whose stops are all abroad keeps open lines (Task 6); an old pickup, jump-off or host base without a town still loads, shows and saves (Tasks 6, 7, 8).
2. **No page ships the whole list.** The trip form loads only its stops and the search returns at most eight (Task 5); the duplicate check is bounded (Task 4); the admin merge menu offers at most eight places of one province, after two letters (Task 9).
3. **Typing in a pickup row while the province changes loses nothing** on a slow connection (Task 6 Dusk).
4. **The same name in two towns is neither blocked nor merged** ("White Beach"); the same name in one town is (Tasks 3, 4).
5. **An odd name typed in the search** (an apostrophe, `%`, `_`, "ñ", "Mt.") finds the right place and breaks nothing (Task 5).

## File structure

| Area | Files |
|---|---|
| Schema, models | three migrations, `Municipality`, `Concerns/LocatedInMunicipality`, changes to `Place`, `TripMeetup`, `HostMeetupPreset`, `TripHikeDetail`, `HostProfile`, both factories, `PlaceSeeder` |
| Data | `scripts/build-place-data.php`, `scripts/place-data.overpass`, `resources/data/places/{municipalities.json,places.json,README.md}` |
| Import | `app/Services/PlaceImporter.php`, `app/Console/Commands/ImportPlaces.php`, `docs/DEPLOY.md` |
| Rules | `PlaceService`, `PlaceNames`, `config/joinr.php`, `.env.example` |
| Pickers | `components/location-picker.blade.php`, `Livewire/Host/Trips/PlaceSearch` (+ view), `AddPlace` (+ view); `components/place-picker.blade.php` goes |
| Forms | `Create` (+ view), `MeetupPresets` (+ view), `Profile` (+ view) |
| Display | trip page, pre-trip email, host card, host page, `TripCard`, `DiscoverFeed`, site footer |
| Staff | `Admin\Dashboard`, `admin/partials/places-rows.blade.php` |

---

### Task 1: Schema, models and factories

**Files:**
- Create: `database/migrations/2026_12_04_100000_create_municipalities_table.php`, `database/migrations/2026_12_04_100100_link_places_to_municipalities.php`, `database/migrations/2026_12_04_100200_add_municipality_to_spots_and_profiles.php`
- Create: `app/Models/Municipality.php`, `app/Models/Concerns/LocatedInMunicipality.php`, `database/factories/MunicipalityFactory.php`
- Modify: `app/Models/Place.php`, `app/Models/TripMeetup.php`, `app/Models/HostMeetupPreset.php`, `app/Models/TripHikeDetail.php`, `app/Models/HostProfile.php`, `database/factories/PlaceFactory.php`, `database/seeders/PlaceSeeder.php`, `tests/Pest.php`
- Test: `tests/Feature/PlaceMunicipalityTest.php`

**Interfaces:**
- Produces `App\Models\Municipality` (no timestamps, `$guarded = []`; columns `psgc_code` string(10) unique, `name`, `province` indexed `Provinces` key, `is_city` bool): `scopeInProvince($query, string $key)`, `label(): string` ("Kabayan, Benguet"), `provinceLabel(): string`, `static townsOf(string $province): Collection` (`id`, `name`, ordered by name; empty for `''`).
- Produces on `Place`: columns `municipality_id` (nullable FK, `nullOnDelete`, after `province`), `name_key` string(100) nullable indexed, `source` string(12) nullable (`seed|osm|psgc|host`), `source_ref` string(40) nullable unique, `checked_at` nullable (cast datetime); `municipality()`, `isChecked(): bool`, `locationLabel(): ?string`, `scopeMatching($query, string $typed)`; `name_key` is `PlaceNames::normalize($name)`, set on every save.
- Produces trait `LocatedInMunicipality` (used by `TripMeetup` and `HostMeetupPreset`): `municipality()`, `fullAddress(): ?string` (`address`, municipality name, province label, joined by `", "`, blanks dropped, null when all blank).
- Produces nullable `municipality_id` FKs (`nullOnDelete`) on `trip_meetups`, `host_meetup_presets`, `trip_hike_details`, `host_profiles`, and `municipality()` on `TripHikeDetail` and `HostProfile`.
- Produces `MunicipalityFactory::inProvince(string $key)`, `PlaceFactory::inMunicipality(Municipality $town)` (country Philippines, province and `municipality_id` from the town), and the Pest helper `townIn(string $province = 'benguet', ?string $name = null): Municipality`.
- `PlaceFactory`'s default `country` becomes a fixed foreign list (`fake()->randomElement(['Japan', 'Indonesia', 'Malaysia', 'Thailand', 'Vietnam'])`): `fake()->country()` can return "Philippines" and would switch the new lock on in unrelated tests.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PlaceMunicipalityTest.php`

```php
it('files a place under its town and builds its search key', function () {
    $town = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
    $place = Place::factory()->inMunicipality($town)->create(['name' => 'Mt. Pulag']);

    expect($place->name_key)->toBe('mount pulag')
        ->and($place->municipality->is($town))->toBeTrue()
        ->and($place->province)->toBe('benguet')
        ->and($place->isChecked())->toBeFalse();
});

it('labels a place by its town, then its province', function () {
    $town = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);

    expect(Place::factory()->inMunicipality($town)->create(['name' => 'Mt. Pulag'])->locationLabel())->toBe('Kabayan, Benguet')
        // a town named for itself does not say its name twice
        ->and(Place::factory()->inMunicipality($town)->create(['name' => 'Kabayan'])->locationLabel())->toBe('Benguet')
        ->and(Place::factory()->inProvince('palawan')->create()->locationLabel())->toBe('Palawan')
        ->and(Place::factory()->create(['country' => 'Japan', 'province' => null])->locationLabel())->toBeNull();
});

it('matches the start of any word, exact name first', function () {
    foreach (['Mount Pulag', 'Pulag Ridge', 'Mount Ulap', 'Spulag Peak', 'Pulag'] as $name) {
        Place::factory()->create(['name' => $name]);
    }

    expect(Place::matching('pulag')->pluck('name')->all())->toBe(['Pulag', 'Pulag Ridge', 'Mount Pulag']);
});

it('keeps two places of one name apart by their towns', function () {
    $coron = Municipality::factory()->inProvince('palawan')->create(['name' => 'Coron']);
    $busuanga = Municipality::factory()->inProvince('palawan')->create(['name' => 'Busuanga']);
    $first = Place::factory()->inMunicipality($coron)->create(['name' => 'White Beach']);
    $second = Place::factory()->inMunicipality($busuanga)->create(['name' => 'White Beach']);

    expect($second->slug)->not->toBe($first->slug)->and($second->slug)->toContain('busuanga');
});
```

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/PlaceMunicipalityTest.php`
Expected: FAIL, `Class "App\Models\Municipality" not found`.

- [ ] **Step 3: Implement**
  - Migrations as the Interfaces block lists. In `link_places_to_municipalities`, after adding the columns backfill every existing row in the same migration: `name_key` from `PlaceNames::normalize($name)` (written with `DB::table`, no model events), `source` = `host` where `added_at` is set and `seed` otherwise, `checked_at` = now for the `seed` rows only.
  - `Place::booted()` sets `name_key` on `saving`. `getSlugOptions()` takes a callable source that returns `"{name} {municipality name}"` when another place with the same name already exists and this one has a municipality, else `name` (Spatie still suffixes any remaining clash).
  - `scopeMatching`: `$key = PlaceNames::normalize($typed)`; keep rows whose `name_key` starts with `$key` or holds `' '.$key` at a word start; order by exact `name_key = key`, then starts-with, then name.
  - `PlaceSeeder`: add `'source' => 'seed', 'checked_at' => now()` to the `firstOrCreate` attributes.
  - `townIn()` in `tests/Pest.php` creates a municipality in the province, named when a name is given.

- [ ] **Step 4: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/PlaceMunicipalityTest.php tests/Feature/PlaceTest.php tests/Feature/PlaceProvinceTest.php`
Expected: PASS, no failures.

- [ ] **Step 5: Apply to the local database and check the backfill**

Run: `php artisan migrate && php artisan tinker --execute='echo App\Models\Place::whereNull("name_key")->count();'`
Expected: migrations run, output `0`.

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --test
git add database/migrations database/factories database/seeders app/Models tests/Pest.php tests/Feature/PlaceMunicipalityTest.php
git commit -m "feat: add municipalities and link places to them"
git push origin master
```

---

### Task 2: Build the place data

**Files:**
- Create: `scripts/build-place-data.php`, `scripts/place-data.overpass`
- Create: `resources/data/places/municipalities.json`, `resources/data/places/places.json`, `resources/data/places/README.md`
- Test: `tests/Feature/PlaceDataTest.php`

**Interfaces:**
- Consumes `PlaceNames::isTooBroad`, `PlaceNames::normalize`, `Provinces::CATALOG` (the script requires `vendor/autoload.php`).
- Produces `municipalities.json`: a list sorted by `code` of `{"code": "141101000", "name": "Bangued", "city": false, "province": "abra"}` (`province` is a catalog key; `name` is the display name, see below).
- Produces `places.json`: a list of `{"ref": "osm:node/123", "name": "Mount Ulap", "category": "hike|beach", "municipality": "<code>", "elevation_m": 1846|null}`. Peaks are `hike`, beaches `beach`.
- Display names: PSGC `City of X` is written `X City`; every other name is kept (`Science City of Muñoz`, `Island Garden City of Samal`).

The algorithm, from the 3 Dec feasibility check (1,623 of 1,647 shapes matched on their own, 2,463 of 2,474 peaks inside a shape):

1. **Province key of a PSGC row:** its `provinceCode` looked up in `provinces.json`, lower-cased with spaces turned to hyphens; any name holding "Maguindanao" is `maguindanao`; a row with no `provinceCode` and region `130000000` is `metro-manila`; `City of Isabela` is `basilan`; `City of Cotabato` is `maguindanao`. Stop with the offending name when a key is not in `Provinces::CATALOG`.
2. **Shape to municipality:** the ADM3 shape's name and the PSGC name are both normalised (lower-case, drop parentheses, drop "city of", "municipality of" and the word "city", `sta.`/`sto.` to `santa`/`santo`, `ñ` to `n`, non-alphanumerics to a space). One PSGC row with that name matches. Several: the shape's representative point (centroid if inside it, else its first vertex) is looked up in the ADM2 shapes, the ADM2 name is turned into a province key the way `scripts/build-province-map.php` does (its `RENAMED` table), and the row in that province wins. Whatever is left goes through a hand table `SHAPE_TO_CODE` in the script; a shape inside the ADM2 shape `NCR, City of Manila, First District` with no match is Manila's.
3. **Point to municipality:** a point inside a shape (bounding box first, then ray casting, holes respected) takes that shape's municipality; otherwise the nearest shape edge within 3 km; otherwise the point is dropped and printed.
4. **Which points come in:** a name is required, at most 80 characters, and `PlaceNames::isTooBroad($name, $category)` is false; `elevation_m` is the `ele` tag when it is a number from 1 to 3,000, rounded; the same normalised name in one municipality is one place, and the entry with an elevation wins.

- [ ] **Step 1: Download the sources** into a new empty git-ignored folder (downloads are untrusted data: only the script reads them, as JSON, and the script is kept elsewhere)

Write the query to `scripts/place-data.overpass`:

```
[out:json][timeout:240];
area(id:3600443174)->.ph;
(
  node["natural"="peak"]["name"](area.ph);
  node["natural"="beach"]["name"](area.ph);
  way["natural"="beach"]["name"](area.ph);
  relation["natural"="beach"]["name"](area.ph);
);
out center tags;
```

```bash
D=.superpowers/sdd/2026-12-03-philippine-places/downloads && mkdir -p $D
curl -fsSL https://psgc.gitlab.io/api/cities-municipalities.json -o $D/psgc-cities-municipalities.json
curl -fsSL https://psgc.gitlab.io/api/provinces.json -o $D/psgc-provinces.json
for L in 3 2; do
  curl -fsSL https://www.geoboundaries.org/api/current/gbOpen/PHL/ADM$L/ -o $D/adm$L-meta.json
  curl -fsSL "$(php -r 'echo json_decode(file_get_contents($argv[1]))->simplifiedGeometryGeoJSON;' $D/adm$L-meta.json)" -o $D/adm$L-simplified.geojson
done
curl -fsS --data-urlencode 'data@scripts/place-data.overpass' https://overpass-api.de/api/interpreter -o $D/osm-peaks-beaches.json
```

Expected: five data files, each valid JSON. Overpass sometimes answers `502`/`504` or an HTML page when busy (it did once on 3 Dec): wait a minute and repeat. Check with `php -r 'json_decode(file_get_contents($argv[1]), flags: JSON_THROW_ON_ERROR); echo "ok\n";' $D/osm-peaks-beaches.json` → `ok`. Note the download date and the ADM3 `boundaryID` from `adm3-meta.json` for the README.

- [ ] **Step 2: Write the failing data test** `tests/Feature/PlaceDataTest.php` (no database; it reads `resource_path('data/places')`)

```php
it('holds every city and municipality once, each in a real province', function () {
    $rows = json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true);

    expect($rows)->toHaveCount(1634)
        ->and(array_unique(array_column($rows, 'code')))->toHaveCount(1634)
        ->and(array_diff(array_unique(array_column($rows, 'province')), Provinces::keys()))->toBe([])
        ->and(collect($rows)->filter(fn ($r) => $r['city'])->count())->toBe(146);
});

it('files the cities the map files elsewhere where the map does', function () {
    $by = collect(json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true))->keyBy('name');

    expect($by['Isabela City']['province'])->toBe('basilan')
        ->and($by['Cotabato City']['province'])->toBe('maguindanao')
        ->and($by['Manila City']['province'])->toBe('metro-manila')
        ->and($by['Quezon City']['province'])->toBe('metro-manila');
});

it('holds named peaks and beaches, once per town, each in a known town', function () {
    $codes = array_column(json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true), 'code');
    $places = collect(json_decode(file_get_contents(resource_path('data/places/places.json')), true));

    expect($places->where('category', 'hike')->count())->toBeGreaterThanOrEqual(2000)
        ->and($places->where('category', 'beach')->count())->toBeGreaterThanOrEqual(500)
        ->and($places->pluck('ref')->unique())->toHaveCount($places->count())
        ->and($places->pluck('municipality')->unique()->diff($codes)->all())->toBe([])
        ->and($places->groupBy(fn ($p) => $p['municipality'].'|'.PlaceNames::normalize($p['name']))->filter(fn ($g) => $g->count() > 1)->count())->toBe(0)
        ->and($places->filter(fn ($p) => PlaceNames::isTooBroad($p['name'], $p['category']) || mb_strlen($p['name']) > 80)->count())->toBe(0)
        ->and($places->filter(fn ($p) => $p['elevation_m'] !== null && ($p['elevation_m'] < 1 || $p['elevation_m'] > 3000))->count())->toBe(0);
});

it('carries the licence notice beside the data', function () {
    $readme = file_get_contents(resource_path('data/places/README.md'));

    expect($readme)->toContain('ODbL')->toContain('OpenStreetMap contributors')->toContain('CC BY 3.0 IGO');
});
```

- [ ] **Step 3: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/PlaceDataTest.php`
Expected: FAIL, `file_get_contents(.../municipalities.json): Failed to open stream`.

- [ ] **Step 4: Implement `scripts/build-place-data.php`.** Usage, in its header comment like `build-province-map.php`: `php -d memory_limit=1G scripts/build-place-data.php <psgc-cities-municipalities.json> <psgc-provinces.json> <adm3-simplified.geojson> <adm2-simplified.geojson> <osm.json> resources/data/places`. It writes the two JSON files (pretty-printed with `JSON_UNESCAPED_UNICODE`, stable order) and prints: `municipalities: N`, `shapes matched: N of M`, each unmatched shape with its candidate rows, `peaks kept: N`, `beaches kept: N`, `dropped (beyond 3 km): N`, `skipped (broad or unnamed): N`. It exits 1 on an unknown province key or a bad input. Port the algorithm above; the numbers in the spec are what a correct port prints.

- [ ] **Step 5: Run it and finish the hand table**

Run (with `D` set as in Step 1): `php -d memory_limit=1G scripts/build-place-data.php $D/psgc-cities-municipalities.json $D/psgc-provinces.json $D/adm3-simplified.geojson $D/adm2-simplified.geojson $D/osm-peaks-beaches.json resources/data/places`
Expected: `municipalities: 1634`, `shapes matched` at least 1,623 of 1,647 on the first run, the unmatched shapes listed. Add each to `SHAPE_TO_CODE` by judgment (Manila's districts to Manila City's code; a renamed town to its current row) and re-run until the unmatched list holds only shapes with no municipality today, each commented in the script. `peaks kept` about 2,300 or more, `beaches kept` about 600 or more.

- [ ] **Step 6: Write `resources/data/places/README.md`.** It names: what the two files are and which script writes them; each source with its URL, download date and licence (PSGC list from the Philippine Statistics Authority; geoBoundaries gbOpen PHL ADM3 and ADM2, 2020, CC BY 3.0 IGO, with the ADM3 `boundaryID`; OpenStreetMap through Overpass with `scripts/place-data.overpass`, **© OpenStreetMap contributors, made available under the Open Database License (ODbL) 1.0**); the sentence that `places.json` is a database derived from OpenStreetMap and is offered under the ODbL, while the rest of the repository is not covered by it; which fields were taken (name, elevation, the town the point falls in); the rebuild commands from Steps 1 and 5; and the limits (volunteer data, 2020 boundaries, points beyond 3 km left out).

- [ ] **Step 7: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/PlaceDataTest.php`
Expected: PASS, 4 tests.

- [ ] **Step 8: Commit**

```bash
vendor/bin/pint --dirty --test
git add scripts/build-place-data.php scripts/place-data.overpass resources/data/places tests/Feature/PlaceDataTest.php
git commit -m "feat: build the philippine place data"
git push origin master
```

---

### Task 3: The importer

**Files:**
- Create: `app/Services/PlaceImporter.php`, `app/Console/Commands/ImportPlaces.php`
- Create: `tests/Fixtures/places/municipalities.json`, `tests/Fixtures/places/places.json`
- Modify: `docs/DEPLOY.md`
- Test: `tests/Feature/PlaceImporterTest.php`

**Interfaces:**
- Consumes Task 1 (`Municipality`, `Place` columns) and Task 2 (the two JSON formats).
- Produces `PlaceImporter::run(?string $dir = null): array{municipalities:int, created:int, adopted:int, folded:int, skipped:int}`; `$dir` defaults to `resource_path('data/places')`.
- Produces the command `places:import {--path=}`, which prints one line per figure.
- Rules: municipalities are upserted by `psgc_code` (`code` becomes `psgc_code`, `city` becomes `is_city`). Every municipality is also a place of category `city` named for it (`source` `psgc`, `source_ref` `psgc:<code>`), created first so a beach named like its town folds into it. A data row is found by `source_ref`; a row from the import (`source` `osm` or `psgc`) is brought up to date with the file (name, category, municipality, province, elevation), which is how a correction is applied. Otherwise it **adopts** an existing place with no `source_ref` in the same province with the same `name_key`: that row keeps its id, trips, reviews, `source`, `added_by` and `added_at`, and gains `source_ref`, `municipality_id`, `province`, an elevation if it had none, and `checked_at` if it had none. Otherwise a row with the same `name_key` already in that municipality takes it in (folded). Otherwise it is created (`source` `osm`, `checked_at` now). A `PlaceNames::isTooBroad` name, or one under 2 or over 80 characters, from the OSM rows is skipped. A hand table `ADOPT` (`['siargao' => ['General Luna', 'surigao-del-norte']]`) files a seeded place that no data row matches by name under a town. A place's `province` is always its municipality's.

- [ ] **Step 1: Write the fixtures.** `municipalities.json`: Kabayan and Itogon (benguet), Coron and Busuanga (palawan), General Luna (surigao-del-norte), Puerto Galera (oriental-mindoro), each with its own 9-digit code. `places.json`: Mount Pulag in Kabayan (2922, hike); Mt. Ulap twice in Itogon (two refs, one with an elevation); "Hill" and "Benguet mountains" in Itogon; a 90-character name in Itogon; White Beach in Coron, in Busuanga and in Puerto Galera; a beach named "Kabayan" in Kabayan.

- [ ] **Step 2: Write the failing tests** in `tests/Feature/PlaceImporterTest.php`; each test imports `base_path('tests/Fixtures/places')`

```php
it('files every municipality, its own town place, and the points inside it', function () {
    $stats = app(PlaceImporter::class)->run(base_path('tests/Fixtures/places'));

    expect($stats)->toBe(['municipalities' => 6, 'created' => 11, 'adopted' => 0, 'folded' => 2, 'skipped' => 3])
        ->and(Place::where('name', 'White Beach')->count())->toBe(3)         // one per town, never merged
        ->and(Place::where('name', 'Mt. Ulap')->sole()->elevation_m)->not->toBeNull()
        ->and(Place::whereIn('name', ['Hill', 'Benguet mountains'])->count())->toBe(0);
});

it('adds nothing on a second run', function () {
    app(PlaceImporter::class)->run($dir = base_path('tests/Fixtures/places'));
    $count = Place::count();

    expect(app(PlaceImporter::class)->run($dir)['created'])->toBe(0)->and(Place::count())->toBe($count);
});

it('keeps a seeded place, its trips and its id, and files it under a town', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag', 'source' => 'seed', 'elevation_m' => 2926]);
    $trip = Trip::factory()->create(['place_id' => $pulag->id]);
    $siargao = Place::factory()->inProvince('surigao-del-norte')->create(['name' => 'Siargao', 'category' => 'surf']);
    $coron = Place::factory()->inProvince('palawan')->create(['name' => 'Coron', 'category' => 'beach']);

    app(PlaceImporter::class)->run(base_path('tests/Fixtures/places'));

    expect(Place::where('name', 'Mount Pulag')->sole()->id)->toBe($pulag->id)
        ->and($pulag->fresh()->municipality->name)->toBe('Kabayan')
        ->and($pulag->fresh()->elevation_m)->toBe(2926)
        ->and($trip->fresh()->place_id)->toBe($pulag->id)
        ->and($siargao->fresh()->municipality->name)->toBe('General Luna')
        // a seeded place that is also a town joins the town's row and keeps its own type
        ->and(Place::where('name', 'Coron')->sole()->only(['id', 'category']))->toBe(['id' => $coron->id, 'category' => 'beach']);
});

it('lets a host-typed twin join the official row, and leaves an unmatched one unchecked', function () {
    $twin = Place::factory()->inProvince('benguet')->create(['name' => 'Mt. Ulap', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host']);
    $stray = Place::factory()->inProvince('benguet')->create(['name' => 'Hidden Falls', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host']);

    app(PlaceImporter::class)->run(base_path('tests/Fixtures/places'));

    expect(Place::where('name', 'Mt. Ulap')->count())->toBe(1)
        ->and($twin->fresh()->municipality->name)->toBe('Itogon')->and($twin->fresh()->isChecked())->toBeTrue()
        ->and($stray->fresh()->municipality_id)->toBeNull()->and($stray->fresh()->isChecked())->toBeFalse();
});

it('gives every place the province of its municipality', function () {
    app(PlaceImporter::class)->run(base_path('tests/Fixtures/places'));

    expect(Place::with('municipality')->whereNotNull('municipality_id')->get()->every(fn ($p) => $p->province === $p->municipality->province))->toBeTrue();
});
```

- [ ] **Step 3: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/PlaceImporterTest.php`
Expected: FAIL, `Class "App\Services\PlaceImporter" not found`.

- [ ] **Step 4: Implement `PlaceImporter` and `ImportPlaces`** to the rules above. One transaction; municipalities upserted in chunks of 500; read both JSON files once.

- [ ] **Step 5: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/PlaceImporterTest.php tests/Feature/PlaceDataTest.php`
Expected: PASS, 9 tests.

- [ ] **Step 6: Document the step.** In `docs/DEPLOY.md`, under the production checklist after `php artisan migrate --force`, add `php artisan places:import` with a sentence: run once after the migration that adds municipalities and again after any rebuild of `resources/data/places`; it is safe to repeat; it is deliberately not part of `db:seed`.

- [ ] **Step 7: Import into the local database and check**

Run: `php artisan places:import && php artisan places:import && php artisan tinker --execute='echo App\Models\Place::count()." ".App\Models\Municipality::count()." ".App\Models\Place::whereNotNull("municipality_id")->whereRaw("province != (select province from municipalities where municipalities.id = places.municipality_id)")->count()." ".App\Models\Place::where("name","Mount Pulag")->count();'`
Expected: the first run prints `created` in the thousands, the second prints `created: 0`; the tinker line is about `4700 1634 0 1`.

- [ ] **Step 8: Commit**

```bash
vendor/bin/pint --dirty --test
git add app/Services/PlaceImporter.php app/Console/Commands/ImportPlaces.php tests/Fixtures tests/Feature/PlaceImporterTest.php docs/DEPLOY.md
git commit -m "feat: import places from the data files"
git push origin master
```

---

### Task 4: Add an unlisted place under a town

**Files:**
- Create: `resources/views/components/location-picker.blade.php`
- Modify: `app/Services/PlaceService.php`, `app/Support/PlaceNames.php`, `app/Livewire/Host/Trips/AddPlace.php`, `resources/views/livewire/host/trips/add-place.blade.php`, `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/partials/places-rows.blade.php`, `config/joinr.php`, `.env.example`
- Test: `tests/Feature/AddPlaceTest.php`, `tests/Feature/PlaceNamesTest.php`, `tests/Feature/AdminPlacesTest.php` (every caller of `PlaceService::add`/`update`, found by running `HostPlaceLimitTest`, `PlaceTest`, `PlaceProvinceTest`, `VisitedProvincesTest` too)

**Interfaces:**
- Consumes `Municipality`, `Place` (Task 1).
- Produces `PlaceService::add(User $host, string $name, int $municipalityId, string $category): Place` (province taken from the municipality; saved with `source` `host`, `checked_at` null, `country` Philippines), `update(Place $place, string $name, int $municipalityId, string $category): void` (staff; also stamps `checked_at`, see the calls at the end), `confirm(Place $place): void` (host-added only; stamps `checked_at`). Errors are keyed `name`, `municipality_id`, `category`.
- Produces `PlaceNames::existing(string $name, int $municipalityId, ?int $exceptId = null): ?Place` (same normalised name in that town), `PlaceNames::elsewhere(string $name, string $province, int $municipalityId): ?Place` (same name in another town of the province), and a bounded `PlaceNames::similar($name, $limit = 5)`: SQL narrows to rows whose `name_key` holds the typed text or any non-general typed word (at most 200), then the existing PHP test ranks them.
- Produces `config('joinr.allow_unlisted_places')` from `JOINR_ALLOW_UNLISTED_PLACES` (default true). While false, `add()` throws a `name` error: "New places are closed for now. Email {`config('mail.from.address')`} the spot's name and town and we will add it."
- Produces `<x-location-picker province-path municipality-path :province :municipality :towns dusk>`: two labelled `.field` selects in a `grid sm:grid-cols-2` (province from `Provinces::CATALOG`, then "City or municipality" from `:towns`, disabled while no province). The province select is `wire:model.live` and, on `change`, sets the municipality to empty **in the browser** by direct assignment (`$wire.<path> = ''`, the way `resources/js/join-form.js` mirrors server rules; numeric path segments become brackets, `meetups.0.municipality_id` is `$wire.meetups[0].municipality_id`), so a server answer never rewrites a sibling key. The municipality select is `wire:model`. Dusk hooks `<dusk>-province` and `<dusk>-municipality`; each select shows its own `@error`.
- `AddPlace` keeps `adding`, `name`, `category`, gets `province` and `municipality_id` (strings, `''` default), keeps the events `open-add-place` (in) and `place-added` (out), and keeps the hooks `add-place-form`, `new-place-name`, `use-existing-place`, `similar-place-{id}`, `new-place-type`, `new-place-save`. The picker's hooks are `new-place-province` and `new-place-municipality` (dusk prefix `new-place`). Order in the form: province, city or municipality, name, type. The look-alike buttons show `locationLabel() ?? country`, and the "is it this one?" line for a same-named place in another town of the province is `dusk="use-elsewhere-place"`.

- [ ] **Step 1: Write the failing tests.** Replace province-based calls in the three files with municipality ones and add:

```php
it('adds a place under a town, unchecked and usable at once', function () {
    $town = townIn('benguet', 'Kabayan');
    $host = newWizardHost();

    $place = app(PlaceService::class)->add($host, 'Mt. Ulap', $town->id, 'hike');

    expect($place->only(['country', 'province', 'municipality_id', 'category', 'source', 'added_by']))->toBe([
        'country' => 'Philippines', 'province' => 'benguet', 'municipality_id' => $town->id, 'category' => 'hike', 'source' => 'host', 'added_by' => $host->id,
    ])->and($place->checked_at)->toBeNull()->and($place->added_at)->not->toBeNull();
});

it('refuses the same name in the same town but not elsewhere in the province', function () {
    [$coron, $busuanga] = [townIn('palawan', 'Coron'), townIn('palawan', 'Busuanga')];
    $host = newWizardHost();
    app(PlaceService::class)->add($host, 'White Beach', $coron->id, 'beach');

    expect(fn () => app(PlaceService::class)->add($host, 'white beach', $coron->id, 'beach'))
        ->toThrow(ValidationException::class, 'is already in Coron, Palawan');
    expect(app(PlaceService::class)->add($host, 'White Beach', $busuanga->id, 'beach')->municipality_id)->toBe($busuanga->id);
});

it('asks "is it this one?" for the same name in another town, and still saves', function () {
    [$coron, $busuanga] = [townIn('palawan', 'Coron'), townIn('palawan', 'Busuanga')];
    $existing = Place::factory()->inMunicipality($coron)->create(['name' => 'White Beach']);

    Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', 'White Beach')
        ->set('province', 'palawan')->set('municipality_id', (string) $busuanga->id)->set('category', 'beach')
        ->assertSee('Is it this one?')->assertSeeHtml('dusk="use-elsewhere-place"')
        ->call('save')->assertHasNoErrors()->assertDispatched('place-added');
});

it('refuses a missing town and keeps the broad-name rule and the daily cap', function () { /* municipality_id '' => error 'Pick the city or municipality it is in.'; 'Benguet mountains' => 'Name the exact spot, like Mt. Ulap.'; the 11th add in a day => 'You can add up to 10 places a day.' */ });

it('refuses every new place while unlisted places are off', function () {
    config(['joinr.allow_unlisted_places' => false]);

    expect(fn () => app(PlaceService::class)->add(newWizardHost(), 'Mt. Ulap', townIn()->id, 'hike'))
        ->toThrow(ValidationException::class, 'Email');
});

it('keeps the duplicate check to a handful of rows however long the list is', function () {
    Place::factory()->count(300)->sequence(fn ($s) => ['name' => 'Mount Test '.$s->index])->create();
    DB::enableQueryLog();

    expect(PlaceNames::similar('mount test 7'))->toHaveCount(5);
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "places"'))->count())->toBe(1);
});
```

`PlaceNamesTest` also gets `existing` by municipality (a same-named place in another town is not found) and `elsewhere`. `AdminPlacesTest`: edit through `placeMunicipalityId` saves the municipality and its province and stamps `checked_at`; a clashing name in the same town says "Merge them instead."

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/AddPlaceTest.php tests/Feature/PlaceNamesTest.php tests/Feature/AdminPlacesTest.php`
Expected: FAIL, `Too many arguments`/`TypeError` on `PlaceService::add` (string given for int).

- [ ] **Step 3: Implement** the Interfaces above. `PlaceService::fields()` validates `name` (required, 2 to 80, squished), `municipality_id` (required, integer, exists in `municipalities`, message "Pick the city or municipality it is in.") and `category`. In `Admin\Dashboard` the edit state is `placeProvince` and `placeMunicipalityId` (loaded from the place's municipality in `editPlace`, passed to `update`), rendered with `<x-location-picker>` in `places-rows.blade.php` (`dusk` prefix `place`); the form's error loop gains `municipality_id`. `Municipality::townsOf()` feeds each picker's `:towns`. Add `JOINR_ALLOW_UNLISTED_PLACES=true` under the premium email line of `.env.example`.

- [ ] **Step 4: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/AddPlaceTest.php tests/Feature/PlaceNamesTest.php tests/Feature/AdminPlacesTest.php tests/Feature/HostPlaceLimitTest.php tests/Feature/PlaceTest.php tests/Feature/PlaceProvinceTest.php tests/Feature/VisitedProvincesTest.php`
Expected: PASS, no failures.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --test
git add app resources config .env.example tests
git commit -m "feat: add unlisted places under a locked municipality"
git push origin master
```

---

### Task 5: Server-side destination search

**Files:**
- Create: `app/Livewire/Host/Trips/PlaceSearch.php`, `resources/views/livewire/host/trips/place-search.blade.php`
- Modify: `app/Livewire/Host/Trips/Create.php` (`render()` only), `resources/views/livewire/host/trips/create.blade.php` (the `<x-place-picker>` line)
- Delete: `resources/views/components/place-picker.blade.php`
- Test: `tests/Feature/PlaceSearchTest.php`; update `tests/Browser/AddPlaceFlowTest.php` and `tests/Browser/TripWizardFlowTest.php` (results now arrive after a request, so `waitFor('@place-option-<id>')` before clicking) and any Feature test that reads the old picker's markup (`grep -rn "place-picker\|data-search" tests`)

**Interfaces:**
- Consumes `Place::matching` (Task 1), `config('joinr.allow_unlisted_places')` (Task 4).
- Produces `<livewire:host.trips.place-search :chosen="[...]" key="place-search" />`: `public string $q` (`wire:model.live.debounce.250ms`), `#[Reactive] public array $chosen` (place ids on the trip). Results show only when `PlaceNames::normalize($q)` is at least 2 characters: `Place::matching($q)->whereNotIn('id', $chosen)->with('municipality')->limit(8)->get()`. Each result is a 44px button `wire:click="pick({{ id }})"`, `dusk="place-option-{id}"`, showing the name, the type (`PlaceCategories::label`) and `locationLabel() ?? country`. `pick(int $id)` dispatches `place-added` (placeId) and clears `q`. The foot button "Not on the list? Add it", `dusk="add-place-open"`, dispatches `open-add-place` with the typed name; while unlisted places are off it is replaced by "Not on the list? Email {mail.from.address} the spot's name and town." A visually hidden `aria-live="polite"` line says how many places were found; Escape clears the box. The input keeps `dusk="destination-search"`.
- `Create::render()` passes `'places' => Place::with('municipality')->whereIn('id', <ids of the stops>)->get()` (same key, so the view's `$places->firstWhere('id', …)` is unchanged) and nothing else from `places`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PlaceSearchTest.php`

```php
it('finds places from two letters, at most eight, exact name first', function () {
    Place::factory()->count(12)->sequence(fn ($s) => ['name' => 'Mount Test '.$s->index])->create();
    $pulag = Place::factory()->create(['name' => 'Pulag']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'p')->assertDontSee('Pulag')
        ->set('q', 'pu')->assertSee('Pulag')
        ->set('q', 'mount test')->assertViewHas('results', fn ($r) => $r->count() === 8);
});

it('leaves out the places already on the trip', function () {
    $ulap = Place::factory()->create(['name' => 'Mt. Ulap']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => [$ulap->id]])->set('q', 'ulap')->assertDontSee('Mt. Ulap');
});

it('asks the database once, and loads no town per row', function () {
    Place::factory()->count(30)->create();
    $search = Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []]);
    DB::enableQueryLog();
    $search->set('q', 'mount');

    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "places"'))->count())->toBe(1);
});

it('reads an apostrophe, a percent sign and an underscore as text', function () {
    $kapitan = Place::factory()->create(['name' => "Kapitan's Peak"]);
    Place::factory()->count(3)->create();

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', "kapitan's")->assertSee("Kapitan's Peak")
        ->set('q', '%_')->assertViewHas('results', fn ($r) => $r->isEmpty())
        ->set('q', 'Peñablanca')->assertHasNoErrors();
});

it('hands a pick to the form, and offers the add form or an email', function () {
    $place = Place::factory()->create(['name' => 'Mt. Ulap']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])->set('q', 'ulap')
        ->assertSeeHtml('dusk="add-place-open"')->call('pick', $place->id)->assertDispatched('place-added', placeId: $place->id);

    config(['joinr.allow_unlisted_places' => false]);
    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])->set('q', 'ulap')
        ->assertDontSeeHtml('dusk="add-place-open"')->assertSee('Email');
});

it('loads only the places on the trip into the wizard', function () {
    Place::factory()->count(30)->create();
    $stop = Place::factory()->create();

    Livewire::actingAs(newWizardHost())->test(Create::class)->call('addDestination', $stop->id)
        ->assertViewHas('places', fn ($places) => $places->pluck('id')->all() === [$stop->id]);
});
```

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/PlaceSearchTest.php`
Expected: FAIL, `Unable to find component: [App\Livewire\Host\Trips\PlaceSearch]`.

- [ ] **Step 3: Implement** the component, its view (a `<ul>` of result buttons, no Alpine state, `wire:key` per row), the `Create` render change and the view swap; delete `place-picker.blade.php`. The page-wide `@php` at the top of `create.blade.php` keeps working because `$places` still holds the stops.

- [ ] **Step 4: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/PlaceSearchTest.php tests/Feature/AddPlaceTest.php tests/Feature/TripWizardTest.php tests/Feature/TripDestinationTest.php tests/Feature/TripDraftTest.php`
Expected: PASS, no failures.

- [ ] **Step 5: Run the browser flows that use the search**

Run: `zsh .superpowers/sdd/2026-12-02-trip-cards/tcheck.sh search "AddPlaceFlowTest|TripWizardFlowTest"`
Expected: last line `dusk AddPlaceFlowTest|TripWizardFlowTest: Tests: N passed (...), exit 0`. (`AddPlaceFlowTest` now selects a province and a town in the add form: use `new-place-province`, wait for `new-place-municipality`, select the town.)

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --test
git add app resources tests
git commit -m "feat: search places on the server"
git push origin master
```

---

### Task 6: Pickup, drop-off and saved points take a town

**Files:**
- Modify: `app/Livewire/Host/Trips/Create.php`, `resources/views/livewire/host/trips/create.blade.php`, `app/Livewire/Host/MeetupPresets.php`, `resources/views/livewire/host/meetup-presets.blade.php`, `app/Models/TripMeetup.php`, `resources/views/livewire/trips/show.blade.php` (the pickup address line and the maps link), `resources/views/emails/pre-trip.blade.php`, `tests/Pest.php`
- Create: `tests/Feature/TripLocationLockTest.php`, `tests/Browser/MeetupLockFlowTest.php`
- Test: also `tests/Feature/MeetupPresetTest.php`, `TripWizardTest.php`, `TripDraftTest.php`, `TripDetailContentTest.php`, `TripScheduleTest.php`, `tests/Browser/TripDuplicateFlowTest.php` (update each that publishes a Philippine trip with a labelled pickup so the row has a town)

**Interfaces:**
- Consumes `<x-location-picker>`, `Municipality::townsOf`, the trait (Tasks 1, 4).
- Produces `Create::BLANK_SPOT` with `'province' => ''` and `'municipality_id' => ''` added (`province` is UI only and is never written to the database). Row rules (only when the private `hasPhilippineStop(): bool` is true: one `Place::whereIn(<stop ids>)->where('country', 'Philippines')->exists()`): `{meetups|dropoffs}.*.province` `required_with:{rows}.*.label`, in `Provinces::keys()`; `{rows}.*.municipality_id` `required_with:{rows}.*.label` and a closure that the town is in the row's own province. A row with no name is dropped on publish as today, so an untouched blank row asks for nothing.
- `Create::render()` also passes `'philippine' => $places->contains('country', 'Philippines')` and `'towns'` = the municipalities of every province used by a row, one query, grouped by province. When `$philippine`, each pickup and drop-off row shows `<x-location-picker province-path="meetups.{i}.province" municipality-path="meetups.{i}.municipality_id" dusk="meetup-{i}">` (`drop-{i}` for drop-offs) between "Where" and the address, and the address field's label is "Rest of the address" with the placeholder "Street, barangay, landmark"; otherwise the form is as today. Add dusk hooks `meetup-{i}-label` and `meetup-{i}-address` (and `drop-{i}-address`).
- Produces: `applyTo` writes `municipality_id` (int or null) on every `TripMeetup` and every `HostMeetupPreset` it creates; `applyPresetTo` and `copyFrom` carry `province` (from the town) and `municipality_id` (strings, like `lat`/`lng`); old drafts and old trips without them load blank. `copyFrom` loads `meetups.municipality` and `dropoffs.municipality`.
- Produces `TripMeetup::fullAddress()` use: the trip page's address line, the pre-trip email and the review step show the town and province after the address; `getMapLinkAttribute()` searches `fullAddress()` when there is no pin. `MeetupPresets` gets `province` and `municipality_id` with the same rules (required, town in province), saves `municipality_id`, loads it in `edit()`, resets both in `cancel()`; the presets list shows `fullAddress()`.
- Produces test helper `philippineWizard(Municipality $town): Testable` in `tests/Pest.php`: the wizard with one stop in that town, a valid departure and `step` 4.
- Eager loads: wherever the trip page, `TripReminderService`/`SendPreTripEmails` or the review step read `meetups`, add `.municipality` (find them with `grep -rn "meetups" app`); fix any query-budget test by eager loading, never by raising a budget.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/TripLocationLockTest.php`

```php
it('asks for a province and a town on a named pickup and drop-off of a trip with a Philippine stop', function () {
    $wizard = philippineWizard(townIn('benguet', 'Kabayan'))
        ->set('meetups.0.label', 'Cubao terminal')->set('dropoffs.0.label', 'Cubao terminal')->call('next');

    $wizard->assertHasErrors(['meetups.0.province' => 'required_with', 'meetups.0.municipality_id' => 'required_with',
        'dropoffs.0.province' => 'required_with', 'dropoffs.0.municipality_id' => 'required_with']);
});

it('refuses a town outside the chosen province, and asks nothing of a blank row', function () {
    $itogon = townIn('benguet', 'Itogon');
    $wizard = philippineWizard(townIn('benguet', 'Kabayan'))
        ->set('meetups.0.label', 'Baguio terminal')->set('meetups.0.province', 'palawan')->set('meetups.0.municipality_id', (string) $itogon->id)->call('next');

    $wizard->assertHasErrors(['meetups.0.municipality_id'])->assertHasNoErrors(['dropoffs.0.province']);
});

it('saves the town on the pickup, the drop-off and a saved preset, and the address stays the rest of the line', function () {
    $quezon = townIn('metro-manila', 'Quezon City');
    $wizard = philippineWizard($quezon)->set('title', 'Lock Trip')->set('price', '500')
        ->set('meetups.0', ['label' => 'Cubao terminal', 'address' => 'EDSA cor. Aurora Blvd', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id, 'save_to_library' => true] + Create::BLANK_SPOT)
        ->set('dropoffs.0', ['label' => 'Cubao terminal', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id] + Create::BLANK_SPOT)
        ->call('publish')->assertHasNoErrors();

    $pickup = TripMeetup::where('kind', 'pickup')->sole();
    expect($pickup->municipality_id)->toBe($quezon->id)
        ->and($pickup->fullAddress())->toBe('EDSA cor. Aurora Blvd, Quezon City, Metro Manila')
        ->and($pickup->map_link)->toContain(urlencode('EDSA cor. Aurora Blvd, Quezon City, Metro Manila'))
        ->and(HostMeetupPreset::sole()->municipality_id)->toBe($quezon->id)
        ->and(TripMeetup::where('kind', 'dropoff')->sole()->municipality_id)->toBe($quezon->id);
});

it('leaves open lines on a trip whose stops are all abroad', function () {
    $trips = publishViaWizard(['meetups.0.label' => 'Narita arrivals', 'meetups.0.address' => 'Terminal 2']);   // factory place: abroad

    expect($trips)->toHaveCount(1)->and(TripMeetup::sole()->municipality_id)->toBeNull();
});

it('loads and shows an old pickup without a town, and asks for one when the host saves it again', function () {
    $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->inMunicipality(townIn())->create()->id]);
    $old = TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'label' => 'Cubao', 'address' => 'EDSA, Quezon City', 'position' => 0]);

    expect($old->fullAddress())->toBe('EDSA, Quezon City');
    Livewire::actingAs($trip->host)->test(Create::class, ['trip' => $trip])->assertSet('meetups.0.municipality_id', '')->call('publish')
        ->assertHasErrors(['meetups.0.municipality_id']);
});

it('copies the town from a saved point and from a copied trip, and loads a draft written before it existed', function () { /* applyPreset sets province + municipality_id; copyFrom carries both; a TripDraft payload whose meetups lack both keys restores with '' */ });
```

`MeetupPresetTest` gets: required province and town, a town outside the province refused, the town saved and loaded by `edit()`, an old preset without one still listed with its address.

In `tests/Browser/MeetupLockFlowTest.php`, copy `JoinerRegistrationTest::SLOW_CONNECTION` and add:

```php
public function test_changing_the_province_while_typing_a_pickup_loses_nothing(): void
{
    // a host whose saved draft (`TripDraft::create(['host_id' => $host->id, 'step' => 4, 'payload' => [...]])`, payload
    // holding `destinations` with one Benguet stop, `title`, `price` and one valid `departures` row) opens on the logistics step
    $this->browse(function (Browser $browser) {
        $browser->loginAs($host)->visit('/host/trips/create')->waitFor('@wizard-next')->script(self::SLOW_CONNECTION);
        // open the pickup card, then:
        $browser->select('@meetup-0-province', 'benguet')
            ->type('@meetup-0-label', 'Baguio terminal')->type('@meetup-0-address', 'Gate 3')   // typed while the province update is a second away
            ->waitFor('@meetup-0-municipality option[value="'.$kabayan->id.'"]', 15)
            ->select('@meetup-0-municipality', (string) $kabayan->id)->pause(2500);

        $browser->assertInputValue('@meetup-0-label', 'Baguio terminal')->assertInputValue('@meetup-0-address', 'Gate 3')
            ->assertSelected('@meetup-0-province', 'benguet')->assertSelected('@meetup-0-municipality', (string) $kabayan->id);
    });
}
```

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/TripLocationLockTest.php`
Expected: FAIL, `Call to undefined function philippineWizard()`.

- [ ] **Step 3: Implement** the Interfaces. The province select must never be paired with a server hook that edits `municipality_id` (no `updated…` hook may write into `meetups` or `dropoffs`); the lock rules and the town-in-province closure are the only server check, run on `next`/`publish`. Add the `required_with` messages to `messages()` ("Pick the province." and "Pick the city or municipality.") and the attribute names `city or municipality`.

- [ ] **Step 4: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/TripLocationLockTest.php tests/Feature/MeetupPresetTest.php tests/Feature/TripWizardTest.php tests/Feature/TripDraftTest.php tests/Feature/TripDetailContentTest.php tests/Feature/TripScheduleTest.php`
Expected: PASS, no failures. Fix tests of Philippine trips with a labelled pickup by giving the row a town, not by loosening the rule.

- [ ] **Step 5: Run the browser flows**

Run: `zsh .superpowers/sdd/2026-12-02-trip-cards/tcheck.sh lock "MeetupLockFlowTest|TripDuplicateFlowTest"`
Expected: last line `dusk MeetupLockFlowTest|TripDuplicateFlowTest: Tests: N passed (...), exit 0`. To prove the slow-connection test bites, temporarily add a server hook that clears `meetups.*.municipality_id` when a province changes, watch the test fail, then remove it.

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --test
git add app resources tests
git commit -m "feat: lock pickup and drop-off points to a town"
git push origin master
```

---

### Task 7: Trail jump-off takes a town

**Files:**
- Modify: `app/Livewire/Host/Trips/Create.php`, `resources/views/livewire/host/trips/create.blade.php` (the "Jump-off point" field), `app/Models/TripHikeDetail.php`, `app/Services/PlaceService.php` (`isBlankTrail`), `resources/views/livewire/trips/show.blade.php` (the jump-off line)
- Test: `tests/Feature/TripLocationLockTest.php` (add), `tests/Feature/TripHikeDetailTest.php`

**Interfaces:**
- Consumes `philippineWizard`, `hasPhilippineStop()`, `towns` (Task 6); extend the `towns` query in `render()` to the provinces of the hike cards as well.
- Produces `Create::BLANK_HIKE` with `'province' => ''`, `'municipality_id' => ''`. `prefillFromPlace` sets both from the stop's own town (`$place->province`, `$place->municipality_id`) when the card has none. `validateWhere` adds `hikes.*.province` (in keys), `hikes.*.municipality_id` (town in the card's province; `required_with:hikes.*.jump_off` only when `hasPhilippineStop()`).
- The jump-off field becomes `<x-location-picker province-path="hikes.{id}.province" municipality-path="hikes.{id}.municipality_id" dusk="hike-{id}">` plus the existing `jump_off` input relabelled "Barangay or trailhead".
- `applyTo` strips `province` before `hikeDetail()->create`, writes `municipality_id` as int or null, and does not count `province` or `municipality_id` as content when deciding whether a card has any. `trailFilledCount()` and `PlaceService::isBlankTrail()` ignore both for the same reason (otherwise the default town would mark every trail card as started and make "Trail detail" in `readiness()` pass).
- Produces `TripHikeDetail::jumpOffLabel(): ?string` (`jump_off` and the town's `label()` joined by `", "`, blanks dropped); `copyFrom` loads `destinations.hikeDetail.municipality` and carries both fields; the trip page shows `jumpOffLabel()` and loads `destinations.hikeDetail.municipality`.

- [ ] **Step 1: Write the failing tests** (add to `TripLocationLockTest.php`; the last two to `TripHikeDetailTest.php`)

```php
it('starts the jump-off at the mountain\'s own town', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mt. Pulag']);

    Livewire::actingAs(newWizardHost())->test(Create::class)->call('addDestination', $pulag->id)
        ->assertSet("hikes.{$pulag->id}.province", 'benguet')->assertSet("hikes.{$pulag->id}.municipality_id", $kabayan->id);
});

it('wants a town for a typed jump-off line and keeps it inside the province', function () { /* jump_off typed + municipality '' => error hikes.N.municipality_id; a Palawan town on a Benguet card => error */ });

it('writes no trail detail for a card that only holds the default town', function () { /* publish a Philippine hike trip with the default town and nothing else: TripHikeDetail::count() === 0, and Create::readiness() still lists 'Trail detail' as not done */ });

it('shows the jump-off town on the trip page', function () { /* jump_off 'Brgy. Ambangeg' + town Bokod => page text 'Brgy. Ambangeg, Bokod, Benguet'; an old detail row with only the line still shows it alone and loads into the form with a blank town */ });

it('counts a trail card holding only the default town as blank when two stops merge', function () { /* PlaceService::settle keeps the other place's card */ });
```

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/TripLocationLockTest.php tests/Feature/TripHikeDetailTest.php`
Expected: FAIL on the new tests (`hikes.N.province` not set).

- [ ] **Step 3: Implement** the Interfaces.

- [ ] **Step 4: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/TripLocationLockTest.php tests/Feature/TripHikeDetailTest.php tests/Feature/TripWizardTest.php tests/Feature/TripDraftTest.php tests/Feature/PlaceTest.php`
Expected: PASS, no failures.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --test
git add app resources tests
git commit -m "feat: file the trail jump-off under a town"
git push origin master
```

---

### Task 8: Host base is a province and a town

**Files:**
- Modify: `app/Livewire/Host/Profile.php`, `resources/views/livewire/host/profile.blade.php`, `app/Models/HostProfile.php`, `app/Support/HostCompleteness.php`, `resources/views/components/host-card.blade.php`, `resources/views/livewire/hosts/show.blade.php` (two places), `resources/views/livewire/trips/show.blade.php` (the host line)
- Test: `tests/Feature/HostProfilePageTest.php`, `tests/Feature/HostProfileTest.php`, `tests/Feature/HostsDirectoryTest.php`

**Interfaces:**
- Consumes `<x-location-picker>`, `Municipality::townsOf` (Task 4), the `host_profiles.municipality_id` column (Task 1).
- Produces `HostProfile::baseLabel(): ?string`: the town's `label()` when set, otherwise the old `location` text, otherwise null. Every place that printed `$p->location` prints `baseLabel()` and loads `hostProfile.municipality` where it queries profiles (host directory, host page, trip page).
- `Profile` gets `province` and `municipality_id`; `mount()` loads them (province from the town); `location` stays a read-only holder of the old text and is no longer an input. `save()` stores `municipality_id` (null when empty) and sets `location` to null once a town is chosen, keeping the old text otherwise. Optional, as today. "Based in" in the form is the picker; while only old text exists the form shows it as "Currently: Baguio, Philippines. Pick your city or municipality to replace it." `previewHost()` sets the preview profile's town; `HostCompleteness` counts `baseLabel()` as filled for both the saved and the mid-edit facts.

- [ ] **Step 1: Write the failing tests** (in `HostProfilePageTest.php`; the old `->set('location', ...)` tests become picker tests)

```php
it('saves the base town and drops the old text', function () {
    $host = profileHost(['location' => 'Baguio']);
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(Profile::class)->assertSee('Currently: Baguio')
        ->set('province', 'benguet')->set('municipality_id', (string) $kabayan->id)->call('save')->assertHasNoErrors();

    expect($host->hostProfile->fresh()->municipality_id)->toBe($kabayan->id)
        ->and($host->hostProfile->fresh()->location)->toBeNull()
        ->and($host->hostProfile->fresh()->baseLabel())->toBe('Kabayan, Benguet');
});

it('keeps the old text until a town is picked, and takes no base at all', function () { /* save with nothing chosen leaves location 'Baguio'; a host with neither saves fine (a host based abroad) */ });

it('refuses a town outside the chosen province', function () { /* province palawan + a Benguet town => error on municipality_id */ });

it('shows town and province on the card, the host page and the trip page, and counts it as filled', function () { /* host-card, hosts.show, trips.show and HostCompleteness::for($host)['done'] contains 'location' */ });
```

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/HostProfilePageTest.php`
Expected: FAIL, property `province` not found on the component.

- [ ] **Step 3: Implement** the Interfaces.

- [ ] **Step 4: Run to verify pass**

Run: `vendor/bin/pest tests/Feature/HostProfilePageTest.php tests/Feature/HostProfileTest.php tests/Feature/HostsDirectoryTest.php tests/Feature/HostIdentityTest.php tests/Feature/ProfileTest.php`
Expected: PASS, no failures.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --test
git add app resources tests
git commit -m "feat: pick the host base from the list"
git push origin master
```

---

### Task 9: Staff review, labels, credits and the final browser run

**Files:**
- Modify: `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/partials/places-rows.blade.php`, `resources/views/livewire/admin/dashboard.blade.php` (the two places lines of copy), `app/Support/TripCard.php`, `app/Support/DiscoverFeed.php`, `resources/views/components/layouts/site.blade.php`, `tests/Browser/AddPlaceFlowTest.php`, `tests/Browser/ContrastAuditTest.php`
- Create: `tests/Feature/PlaceCreditTest.php`
- Test: `tests/Feature/AdminPlacesTest.php`, `TripCardTest.php`, `DiscoverFeedTest.php`, `DiscoverPageTest.php`, `YourPhilippinesTest.php`, `TripBrowseTest.php`, `DashboardQueryBudgetTest.php`

**Interfaces:**
- Consumes `PlaceService::confirm`, `update`, `merge` (Task 4), `locationLabel()` (Task 1), `<x-location-picker>`.
- Produces `Dashboard::FILTERS['places']` = `all`, `unused`, `review` ("Needs review": host-added with `checked_at` null), the matching count in `filterCounts`, `confirmPlace(int $id, PlaceService $places)` (notify "Place confirmed."), and a "Confirm" button on unchecked rows (`dusk="confirm-place-{id}"`). A row's badge says "Unchecked" until confirmed, and its subtitle shows `locationLabel()` where it showed the province.
- Merge menu: `public array $mergeSearch` (place id => typed text); the row's `merge-into-{id}` select lists up to 8 places of the same province (`Place::where('province', …)->whereKeyNot($id)->matching($typed)`) once two letters are typed, plus the currently picked target; nothing else. `places()` returns `'mergeTargets'` as a map of place id to that list (queries only for rows with text typed or a target picked) instead of every Philippine place. The service rule for `merge` is unchanged.
- `TripCard::data` calls `$trip->loadMissing('place.municipality')` and builds `where` from `$place?->locationLabel()` then country; `DiscoverFeed` eager loads `place.municipality` where it eager loads `place` and shows `locationLabel()` where it showed `provinceLabel()`.
- The footer carries one line: "Place data from OpenStreetMap contributors (ODbL), the Philippine Statistics Authority and geoBoundaries (CC BY 3.0 IGO)", each name a 44px link (`https://www.openstreetmap.org/copyright`, `https://psa.gov.ph/classification/psgc`, `https://www.geoboundaries.org`), muted at AA contrast.

- [ ] **Step 1: Write the failing tests**

```php
it('lists unchecked host-added places under Needs review and confirms one', function () {
    $mine = Place::factory()->inMunicipality(townIn())->create(['name' => 'Mt. Ulap', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host']);
    $done = Place::factory()->inMunicipality(townIn())->create(['name' => 'Mt. Done', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host', 'checked_at' => now()]);

    Livewire::actingAs(adminUser())->test(Dashboard::class)->set('tab', 'places')->set('filter', 'review')
        ->assertSee('Mt. Ulap')->assertDontSee('Mt. Done')->call('confirmPlace', $mine->id)->assertDontSee('Mt. Ulap');

    expect($mine->fresh()->isChecked())->toBeTrue();
});

it('offers the merge menu only places of the same province, after two letters, eight at most', function () {
    $town = townIn('benguet');
    $dup = Place::factory()->inMunicipality($town)->create(['name' => 'Mt. Ulap', 'added_by' => User::factory(), 'added_at' => now()]);
    Place::factory()->count(12)->sequence(fn ($s) => ['name' => 'Ulap Ridge '.$s->index])->inMunicipality($town)->create();
    $elsewhere = Place::factory()->inProvince('palawan')->create(['name' => 'Ulap Beach']);

    Livewire::actingAs(adminUser())->test(Dashboard::class)->set('tab', 'places')
        ->assertDontSee('Ulap Ridge 3')->set("mergeSearch.{$dup->id}", 'u')->assertDontSee('Ulap Ridge 3')
        ->set("mergeSearch.{$dup->id}", 'ulap')->assertViewHas('mergeTargets', fn ($t) => $t[$dup->id]->count() === 8 && ! $t[$dup->id]->contains($elsewhere));
});

it('shows a card the town before the province', function () { /* TripCard 'where' = 'Kabayan, Benguet, Philippines'; DiscoverFeed screen likewise */ });

it('credits the sources in the footer of every page', function () {
    $this->get('/trips')->assertSee('OpenStreetMap contributors')->assertSee('geoBoundaries');
});
```

(`adminUser()` is whatever the existing `AdminPlacesTest` uses to sign in staff; reuse it.)

- [ ] **Step 2: Run to verify failure**

Run: `vendor/bin/pest tests/Feature/AdminPlacesTest.php tests/Feature/PlaceCreditTest.php`
Expected: FAIL, `Method confirmPlace does not exist` and no footer text.

- [ ] **Step 3: Implement** the Interfaces; update the two lines of Places-tab copy so they say hosts' places wait for a look ("Needs review") and keep the empty state for that filter honest ("Nothing is waiting for a look.").

- [ ] **Step 4: Run to verify pass, then the pages that read the label**

Run: `vendor/bin/pest tests/Feature/AdminPlacesTest.php tests/Feature/AdminConsoleTest.php tests/Feature/PlaceCreditTest.php tests/Feature/TripCardTest.php tests/Feature/DiscoverFeedTest.php tests/Feature/DiscoverPageTest.php tests/Feature/YourPhilippinesTest.php tests/Feature/TripBrowseTest.php tests/Feature/DashboardQueryBudgetTest.php tests/Feature/ExploreProvinceFilterTest.php`
Expected: PASS. A query-budget or "N queries" failure is fixed by eager loading `place.municipality`, never by raising a budget.

- [ ] **Step 5: Extend the phone flow** in `tests/Browser/AddPlaceFlowTest.php`: at `resize(500, 900)` (the narrowest headless Chrome draws), the host finds a seeded mountain by typing part of its name and clicking `@place-option-<id>` (waiting for it), then types a name the list lacks, clicks `@add-place-open`, picks `@new-place-province`, waits for `@new-place-municipality`, picks the town, types the name, saves, and publishes a two-stop trip; assert the new place is saved under that town with `checked_at` null and the trip is published.

- [ ] **Step 6: Point the contrast audit at the pickers.** Where `ContrastAuditTest` builds its wizard walk, give the stop a municipality and the pickup a name so the logistics step draws the province and town selects, and open the add-a-place form once so its selects are measured too.

- [ ] **Step 7: Run the browser flows in one pass** (one Dusk run at a time; nothing else touches the database meanwhile)

Run: `zsh .superpowers/sdd/2026-12-02-trip-cards/tcheck.sh final "AddPlaceFlowTest|MeetupLockFlowTest|TripWizardFlowTest|TripDuplicateFlowTest|PremiumFlowTest|ListingControlFlowTest|MobileNavTest|CoverUploadTest|ContrastAuditTest|SystemAuditTest|AdminConsoleFlowTest"`
Expected: last line `dusk …: Tests: N passed (...), exit 0`. A contrast or touch-target finding on a new picker is fixed in the markup, not ignored.

- [ ] **Step 8: Commit**

```bash
vendor/bin/pint --dirty --test
git add app resources tests
git commit -m "feat: staff review of unchecked places and place data credits"
git push origin master
```

---

## Calls made while planning

For the user to check; each is cheap to change:

1. Data files live in `resources/data/places/`, beside `ph-provinces.json`, not in `database/`.
2. The build script is PHP, like `build-province-map.php`; the Overpass query is committed as `scripts/place-data.overpass`.
3. A town's display name is `City of X` written `X City` (so "Baguio City"); every other PSGC name is kept.
4. The importer **adopts** a same-name place in the same province, including one a host typed, and stamps it checked; it never creates a second row beside it.
5. Staff saving an edit also stamps the place checked (they have looked at it); Confirm is for a row that is already right.
6. The jump-off town is required only when a jump-off line is typed; it starts as the mountain's own town.
7. The saved-points page always asks for a town, even for a point abroad; a preset saved from a trip with no Philippine stop keeps none.
8. `PlaceService::merge` keeps its rules; only the admin menu is limited to the row's province.
9. When unlisted places are switched off, the email address in the text is `config('mail.from.address')`.
10. `PlaceFactory`'s default country is always a foreign one, so unrelated tests never meet the new lock by chance.
