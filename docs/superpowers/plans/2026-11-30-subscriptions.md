# Free and Premium Plans Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Hosts can add places, and free hosts post to 3 at a time. A free joiner's map fills from their latest 3 trips, joiners can share story pictures of it, and anyone signed in can ask for Premium by email, which staff switch on.

**Architecture:** Each rule lives in one small class (`PlaceNames`, `HostPlaceLimit`, `VisitedProvinces::mapFor`, `SharePicture`, `Premium`), `PlaceService` writes places, and the existing Livewire screens call them. Premium is three columns on `users` that mass assignment cannot reach. Share pictures are drawn on a canvas in the browser, from the map already on the page.

**Tech Stack:** Laravel 12, Livewire 3.8 (Volt for the auth pages), Alpine, Tailwind 3.4.19, Pest 3, Dusk. MySQL for dev and Dusk, SQLite in memory for Pest.

**Spec:** `docs/superpowers/specs/2026-11-30-subscriptions-design.md` (approved 2026-11-30). Read it with this plan.

## Global Constraints

From the spec:

- Laravel 12, Livewire 3.8, Alpine and Tailwind 3.4. No new dependency; share pictures use the browser canvas.
- One trip has one departure. "Has not left" means `Trip::notDeparted()`.
- Host-added places must work wherever places work today: search, Explore's province filter, trip covers (by type) and the maps.
- joinr's receiving email address comes from configuration. No personal address is written into the code.
- While the project is in dev mode, run only the tests for what changes.
- The automatic contrast check skips text over pictures, so such text is measured by hand.
- The app shows no price.
- Anti-goals, each a failure even if it technically works:
  - A free host who cannot edit or run a trip they already posted, or a joiner who loses sight of a booking.
  - A free joiner who can still see the trips behind a striped province, through the map panel, the page source or a share picture.
  - A joiner's photo leaving their device.
  - A **Go Premium** button that leads nowhere.
  - A "free" claim anywhere on the site that is no longer true.
  - A host-added place with no province, which would never fill anyone's map.
  - A real destination such as Quezon City refused as too broad.

Project rules:

- The brand is written "joinr.ph". "Joiner" is used like "traveller" and is never explained.
- No branches, worktrees, merges or PRs. Commit at the end of each task with a Conventional Commits subject and no AI attribution or co-author line. Run `git push origin master` only after Task 9, so the limits never ship beside the old "free" wording.
- In `.env`, read only non-secret keys and never commit it. The user sets `JOINR_PREMIUM_EMAIL` there themselves.

## Running things

- PHP: `export PATH="/Users/danielsalipot/Library/Application Support/Herd/bin:$PATH"`. Tests: `php artisan test <files>`. Format before each commit: `vendor/bin/pint --dirty`.
- Assets: `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH"` (the Homebrew node is broken), then `npm run build`. Build before any Dusk run that follows a Blade, CSS or JS change.
- Dusk: `.superpowers/sdd/dusk.sh <out-file> --filter '<regex>'`, in the background. First check that `pgrep -fl "chromedriver|artisan serve|artisan dusk"` finds nothing and no `.env.backup` exists. It swaps `.env`, so https://terra.test errors during a run: tell the user before starting one.
- Test code below leaves out `<?php` and imports. `Create` is the trip wizard, `Dashboard` the admin screen and `Map` is `App\Livewire\Joiner\Map`. `newWizardHost()`, `wizardAtReview()` and `saveTripEdit()` are in `tests/Pest.php`. A helper declared in one test file does not exist when another file runs alone, so each new file declares its own.

## Review Focus

1. A place name with an apostrophe or quote ("Kapitan's Peak"): the destination search still finds it, and nothing a host types runs as code. Today the picker puts each name inside a script string. (Task 2)
2. A bright photo, such as a white sky, behind the over-a-photo stats: the text stays readable. (Task 8)
3. Premium on its end date: it stays on until midnight in the Philippines, though the app's clock is UTC. (Task 4)
4. A joiner whose newest trip was abroad, or who booked one trip twice: the free map still fills from three different Philippine trips. (Task 7)
5. A saved draft or an open wizard holding a place that staff merged or deleted: a merge moves the draft to the kept place, and a deleted place comes off with a message, never as a blank stop or a publish that fails without saying why. (Task 3)

---

### Task 1: Tell a real destination's name from a broad one

**Files:**
- Create: `app/Support/PlaceNames.php`
- Test: `tests/Feature/PlaceNamesTest.php`

**Interfaces:**
- Consumes: `Provinces::CATALOG` (key => name, 82 entries), `Place`.
- Produces, all static on `App\Support\PlaceNames`:
  - `normalize(string $name): string` — ASCII, lowercase, the word "mt" (dot or not) becomes "mount", every run of other characters becomes one space, trimmed.
  - `isTooBroad(string $name, string $category): bool`
  - `similar(string $name, int $limit = 5): Collection` of `Place`
  - `existing(string $name, string $province): ?Place` — a place in that province with the same normalized name.

- [ ] **Step 1: Write the failing tests**

```php
it('refuses names that only name an area', function (string $name, string $type) {
    expect(PlaceNames::isTooBroad($name, $type))->toBeTrue();
})->with([
    ['Luzon peaks', 'hike'], ['Benguet mountains', 'hike'], ['Cordillera trails', 'hike'], ['Palawan', 'island'],
    ['Mountain Province', 'hike'], ['All of Visayas and Mindanao', 'beach'], ['Siquijor Island', 'hike'],
    ['Dinagat Island', 'hike'], ['Bicol Beach Tour', 'beach'],
]);

it('accepts the name of one real place', function (string $name, string $type) {
    expect(PlaceNames::isTooBroad($name, $type))->toBeFalse();
})->with([
    ['Mt. Pulag', 'hike'], ['Mt. Pulag, Benguet', 'hike'], ['Mt. Ulap', 'hike'], ['Cebu City', 'city'],
    ['Davao City', 'city'], ['Quezon City', 'city'], ['Siquijor Island', 'island'], ['Camiguin', 'island'],
    ['Dinagat Island', 'island'],
]);

it('reads case, accents and Mt. against Mount as the same name', function () {
    expect(PlaceNames::normalize('  MT.   Ulap '))->toBe('mount ulap')
        ->and(PlaceNames::normalize('Peñablanca Caves'))->toBe('penablanca caves');
});

it('lists similar places as a name is typed', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Ulap']);

    foreach (['mt pulag', 'Pulag Mountain', 'Mt. Pulag via Akiki', 'pula'] as $typed) {
        expect(PlaceNames::similar($typed)->pluck('id')->all())->toBe([$pulag->id]);
    }
    expect(PlaceNames::similar('p'))->toBeEmpty();
});

it('finds the same name in the same province only', function () {
    $ulap = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Ulap']);

    expect(PlaceNames::existing('mt. ULAP', 'benguet')?->id)->toBe($ulap->id)
        ->and(PlaceNames::existing('Mt. Ulap', 'ifugao'))->toBeNull();
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/PlaceNamesTest.php`. Expected: FAIL, `PlaceNames` not found.

- [ ] **Step 3: Implement `PlaceNames`**

`isTooBroad` works on the normalized name, in this order:

1. Not broad if it is an area followed by "city".
2. Not broad if the type is `island` and the name, less a trailing "island" or "islands", is batanes, biliran, camiguin, catanduanes, dinagat, guimaras, marinduque or siquijor.
3. Remove every area as whole words, longest first. This comes before step 4 because "Mountain Province" and "Dinagat Islands" are areas.
4. Broad if no word is left that is not a general word.

- Areas: the 82 province names, plus Luzon, Visayas, Mindanao, Philippines, NCR, National Capital Region, Cordillera, Cordillera Administrative Region, CAR, Ilocos, Ilocos Region, Cagayan Valley, Central Luzon, Calabarzon, Mimaropa, Bicol, Bicolandia, Western Visayas, Central Visayas, Eastern Visayas, Negros, Negros Island Region, Mindoro, Zamboanga, Zamboanga Peninsula, Northern Mindanao, Davao, Davao Region, Soccsksargen, Caraga, Bangsamoro, BARMM, Lanao, Surigao, Agusan, Camarines, Misamis, Dinagat, Dinagat Island.
- General words, each with its plural where it has one: mountain, mount, peak, summit, hill, range, volcano, hike, hiking, trail, trek, trekking, camp, camping, island, isle, beach, sandbar, resort, surf, surfing, spot, city, lake, river, falls, waterfall, cave, tour, trip, adventure, destination, north, northern, south, southern, east, eastern, west, western, central, all, and, the, of, in, at, area, region, province.

`similar` returns nothing under 2 characters. A place matches when its normalized name contains the typed one, or the typed one contains it, or the typed name has at least one word that is not general and the place's name has every such word. Exact matches come first, then by name. It compares all places in PHP; mark it `// ponytail: fine for a few thousand places, store the normalized name if it grows`.

- [ ] **Step 4: Run the test again.** Expected: PASS.
- [ ] **Step 5: Commit** `feat: tell a real destination's name from a broad one`

---

### Task 2: Hosts add a missing place from the wizard

**Files:**
- Create: `database/migrations/2026_11_30_100000_let_hosts_add_places.php`, `app/Services/PlaceService.php`, `app/Livewire/Host/Trips/AddPlace.php`, `resources/views/livewire/host/trips/add-place.blade.php`
- Modify: `app/Models/Place.php`, `app/Livewire/Host/Trips/Create.php` (beside `addDestination`), `resources/views/livewire/host/trips/create.blade.php` (step 1, under the place picker), `resources/views/components/place-picker.blade.php`, `tests/Browser/ContrastAuditTest.php`
- Test: `tests/Feature/AddPlaceTest.php`, `tests/Browser/AddPlaceFlowTest.php`

**Interfaces:**
- Consumes: `PlaceNames` (Task 1), `PlaceCategories::CATALOG`, `Provinces::keys()` and `label()`.
- Produces:
  - `places.added_by` (nullable foreign key to `users`, null on delete) and `places.added_at` (nullable timestamp). `added_at` marks a host-added place, so one stays listed for staff after its host deletes their account.
  - `places.difficulty` becomes nullable with no default. Today it defaults to `challenging`, which would label every new beach.
  - `Place::addedBy(): BelongsTo`; `added_at` is cast to datetime.
  - `PlaceService::DAILY_CAP = 10`
  - `PlaceService::add(User $host, string $name, string $province, string $category): Place` — throws `ValidationException` keyed `name`, `province` or `category`.
  - Livewire `AddPlace`: `open(string $name = '')` (`#[On('open-add-place')]`), `save(PlaceService $places)`, `pick(int $placeId)`, `cancel()`. Saving or picking dispatches `place-added` with `placeId`, then closes.
  - `Create::onPlaceAdded(int $placeId): void` (`#[On('place-added')]`): `addDestination()`, then `saveDraft()`.

- [ ] **Step 1: Write the failing tests**

```php
it('saves a Philippine place and puts it on a trip', function () {
    $host = newWizardHost();
    $form = Livewire::actingAs($host)->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->assertSet('name', 'Mt. Ulap')
        ->set('province', 'benguet')->set('category', 'hike')
        ->call('save')->assertHasNoErrors();

    $place = Place::where('name', 'Mt. Ulap')->sole();
    $form->assertDispatched('place-added', placeId: $place->id);
    expect($place->only(['country', 'province', 'category', 'difficulty', 'added_by']))->toBe([
        'country' => 'Philippines', 'province' => 'benguet', 'category' => 'hike', 'difficulty' => null, 'added_by' => $host->id,
    ])->and($place->added_at)->not->toBeNull();

    // another host can use it at once
    Livewire::actingAs(newWizardHost())->test(Create::class)
        ->dispatch('place-added', placeId: $place->id)
        ->assertSet('destinations.0.place_id', $place->id)->assertSee('Mt. Ulap');
});

it('fills maps and the province filter, and gets a cover by type', function () {
    $place = app(PlaceService::class)->add(newWizardHost(), 'Mt. Ulap', 'benguet', 'hike');
    $trip = Trip::factory()->create(['place_id' => $place->id]);

    expect(VisitedProvinces::tripProvinces()->where('trip_id', $trip->id)->pluck('province')->all())->toBe(['benguet'])
        ->and($trip->cover_url)->toContain('images/stock/');
});

it('refuses what it cannot place', function (array $input, array $errors) {
    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', '');
    foreach ($input + ['category' => 'hike'] as $field => $value) {
        $form->set($field, $value);
    }

    $form->call('save')->assertHasErrors($errors);
    expect(Place::count())->toBe(0);
})->with([
    'no province' => [['name' => 'Mt. Ulap'], ['province' => 'required']],
    'unknown province' => [['name' => 'Mt. Ulap', 'province' => 'atlantis'], ['province' => 'in']],
    'one letter' => [['name' => 'A', 'province' => 'benguet'], ['name' => 'min']],
    '81 letters' => [['name' => str_repeat('a', 81), 'province' => 'benguet'], ['name' => 'max']],
    'unknown type' => [['name' => 'Mt. Ulap', 'province' => 'benguet', 'category' => 'volcano'], ['category' => 'in']],
]);

it('refuses a broad name and a repeat, and offers the place that is there', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)
        ->call('open', 'Benguet mountains')->set('province', 'benguet');

    $form->call('save')->assertSee('Name the exact spot, like Mt. Ulap.');
    $form->set('name', 'mt. PULAG')->call('save')
        ->assertSee('Mount Pulag is already in Benguet. Pick it instead.')->assertSee('Use Mount Pulag');
    $form->call('pick', $pulag->id)->assertDispatched('place-added', placeId: $pulag->id);

    expect(Place::count())->toBe(1);
});

it('lists similar places with their province while the name is typed', function () {
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);

    Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', '')
        ->set('name', 'mt pulag')->assertSee('Mount Pulag · Benguet');
});

it('lets a host add 10 places a day, by the Philippine day', function () {
    $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Asia/Manila')->utc());
    $host = newWizardHost();
    Place::factory()->count(10)->inProvince('benguet')->create(['added_by' => $host->id, 'added_at' => now()]);
    $add = fn () => Livewire::actingAs($host)->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->set('province', 'benguet')->call('save');

    $add()->assertSee('You can add up to 10 places a day. Try again tomorrow.');
    $this->travelTo(Carbon::parse('2026-12-02 00:01', 'Asia/Manila')->utc());
    $add()->assertHasNoErrors();
});

it('keeps a name with quotes out of the search script', function () {
    $place = Place::factory()->inProvince('benguet')->create(['name' => "Kapitan's \"Peak\" x'+alert(1)+'"]);
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.Livewire::actingAs(newWizardHost())->test(Create::class)->html());
    $button = (new DOMXPath($dom))->query("//button[@dusk='place-option-{$place->id}']")->item(0);

    // getAttribute() decodes entities, as the browser does before Alpine runs the expression.
    expect($button->getAttribute('x-show'))->not->toContain('alert')
        ->and($button->getAttribute('data-search'))->toContain("kapitan's");
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/AddPlaceTest.php`. Expected: FAIL, `AddPlace` not found.

- [ ] **Step 3: Implement**
  - Migration: add the two columns, and `enum('difficulty', ['easy', 'challenging', 'hard'])->nullable()->default(null)->change()`. `down()` sets null difficulties to `challenging` before restoring the old column.
  - `add()`: 403 unless the user is a host. Validate the squished name (`required|string|min:2|max:80`), the province (`required`, one of `Provinces::keys()`, "Pick the province it is in.") and the type (one of the catalog keys). Then, in this order and all keyed `name`: broad ("Name the exact spot, like Mt. Ulap."); existing ("{name} is already in {Province}. Pick it instead."); 10 or more places with this `added_by` since the start of today in `Asia/Manila` ("You can add up to 10 places a day. Try again tomorrow."). Create with `country` Philippines, `region` null, `difficulty` null, `added_by`, `added_at`.
  - `AddPlace` view, empty until open: name (`wire:model.live.debounce.300ms`, dusk `new-place-name`), province select starting "Pick a province" (`new-place-province`), type select (`new-place-type`), Save (`new-place-save`), Cancel. Under the name, `PlaceNames::similar()` results as buttons that `pick()` (`similar-place-{id}`), each one line reading `{name} · {province, else country}`. When name and province match an existing place, a "Use {name}" button picks it.
  - Wizard view: `<livewire:host.trips.add-place />` under the picker block.
  - Picker: replace `x-show="'…'.includes(q.toLowerCase())"` with `data-search="{{ Str::lower($place->name.' '.$place->country) }}" x-show="$el.dataset.search.includes(q.toLowerCase())"`. At the foot of the dropdown add a button "Add a new place" (dusk `add-place-open`) with `x-on:click="$dispatch('open-add-place', { name: q }); q = ''; open = false"`.

- [ ] **Step 4: Run** `php artisan test tests/Feature/AddPlaceTest.php tests/Feature/TripWizardTest.php tests/Feature/TripDraftTest.php`. Expected: PASS.

- [ ] **Step 5: Browser test.** `AddPlaceFlowTest::test_a_host_adds_a_missing_place_and_publishes_it`:
  1. Make a host and a place named `Kapitan's Peak` in Benguet. On `/host/trips/create`, type `kapitan` in `@destination-search` and see that place's `@place-option-{id}`.
  2. Replace the search with `Mt. Ulap`, click `@add-place-open`, `assertInputValue('@new-place-name', 'Mt. Ulap')`, choose `benguet` and `hike`, click `@new-place-save`, wait for "Mt. Ulap" on its stop card.
  3. Finish the wizard with the same steps as `TripWizardFlowTest::test_a_host_publishes_a_multi_destination_trip`. Assert the database has the place in `benguet` and a trip whose `place_id` is its id.

  In `ContrastAuditTest::test_a_hosts_pages_read_clearly`, also open the form on `/host/trips/create` and probe it at both widths.

  Build, then Dusk with `--filter 'AddPlaceFlowTest|TripWizardFlowTest|CoverUploadTest|ListingControlFlowTest|MobileNavTest|test_a_hosts_pages_read_clearly'` (the others all use the destination picker). Expected: PASS.

- [ ] **Step 6:** `php artisan migrate`, then commit `feat: let hosts add a missing place while posting a trip`

---

### Task 3: Staff fix, merge and delete host-added places

**Files:**
- Create: `resources/views/livewire/admin/partials/places-rows.blade.php`
- Modify: `app/Services/PlaceService.php`, `app/Services/ReviewService.php` (`recompute()` becomes public), `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/dashboard.blade.php`, `app/Livewire/Host/Trips/Create.php` (`restoreDraft`, `publish`), `tests/Browser/ContrastAuditTest.php`
- Test: `tests/Feature/AdminPlacesTest.php`

**Interfaces:**
- Consumes: Task 2's columns and `Place::addedBy()`; `PlaceNames::existing()`.
- Produces:
  - `PlaceService::update(Place $place, string $name, string $province, string $category): void` — the field rules of `add()`, with no broad-name rule and no cap. Another place with that name in that province is refused: "{name} is already in {Province}. Merge them instead."
  - `PlaceService::delete(Place $place): void` — only a host-added place that no trip uses; its reviews go with it. Otherwise `ValidationException`.
  - `PlaceService::merge(Place $from, Place $into): void` — `$from` is host-added; `$into` is another Philippine place with a province.
  - `PlaceService::tripCounts(array $placeIds): array` — place id => trips of any status using it as own place or stop, zeros included.
  - `Dashboard::TABS` gains `'places' => 'Places'`; properties `?int $editingPlaceId`, `string $placeName`, `$placeProvince`, `$placeCategory`, `array $mergeInto` (place id => target id); actions `editPlace(int $id)`, `savePlace(PlaceService)`, `cancelPlaceEdit()`, `deletePlace(int $id, PlaceService)`, `mergePlace(int $id, PlaceService)`.

A merge runs in one transaction:

1. On each trip with stops at both places, the earlier stop stays and moves to `$into`. Its days are the earlier stop's, then the later's. It keeps its own trail detail, or takes the later one's if it has none. The later stop is deleted.
2. Every other stop at `$from`, and every `trips.place_id` equal to it, moves to `$into`.
3. Reviews of `$from` move to `$into`; where one joiner reviewed both, the one with the later `updated_at` stays. `recompute($into)` then gives the combined rating and count.
4. In every `trip_drafts` payload, `destinations` get the same rewrite and day folding, and `hikes[from]` becomes `hikes[into]` unless that exists.
5. `$from` is deleted.

- [ ] **Step 1: Write the failing tests**

```php
/** A place a host added, in Benguet. */
function addedPlace(string $name): Place
{
    return Place::factory()->inProvince('benguet')->create(['name' => $name, 'added_by' => newWizardHost()->id, 'added_at' => now()]);
}

it('lists host-added places with who added them and the trips using them', function () {
    $ulap = addedPlace('Mt. Ulap');
    $builtIn = Place::factory()->inProvince('benguet')->create();
    Trip::factory()->create(['place_id' => $ulap->id]);

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->call('setTab', 'places')
        ->assertSeeHtml('dusk="admin-place-'.$ulap->id.'"')->assertDontSeeHtml('dusk="admin-place-'.$builtIn->id.'"')
        ->assertSee($ulap->addedBy->name)->assertSee('1 trip');
});

it('lets staff rename a place and move it, broad names included, then merge and delete', function () {
    [$ulap, $ugo, $spare] = [addedPlace('Mt. Ulap'), addedPlace('Mt. Ugo'), addedPlace('Mt. Kupapey')];

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->call('setTab', 'places')
        ->call('editPlace', $ulap->id)
        ->set('placeName', 'Benguet mountains')->set('placeProvince', 'ifugao')->set('placeCategory', 'city')
        ->call('savePlace')->assertHasNoErrors()
        ->set("mergeInto.{$ugo->id}", $ulap->id)->call('mergePlace', $ugo->id)
        ->call('deletePlace', $spare->id);

    expect($ulap->fresh()->only(['name', 'province', 'category']))
        ->toBe(['name' => 'Benguet mountains', 'province' => 'ifugao', 'category' => 'city'])
        ->and(Place::whereKey([$ugo->id, $spare->id])->count())->toBe(0);
});

it('refuses a rename onto a name already in that province', function () {
    addedPlace('Mt. Ulap');

    expect(fn () => app(PlaceService::class)->update(addedPlace('Mt. Ugo'), 'Mount Ulap', 'benguet', 'hike'))
        ->toThrow(ValidationException::class);
});

it('deletes only a host-added place no trip uses', function () {
    $stop = addedPlace('Mt. Ulap');
    $builtIn = Place::factory()->inProvince('benguet')->create();
    $trip = Trip::factory()->create();
    $trip->syncDestinations([['place_id' => $trip->place_id], ['place_id' => $stop->id]]);

    expect(fn () => app(PlaceService::class)->delete($stop))->toThrow(ValidationException::class)
        ->and(fn () => app(PlaceService::class)->delete($builtIn))->toThrow(ValidationException::class)
        ->and(Place::whereKey([$stop->id, $builtIn->id])->count())->toBe(2);
});

it('merges a place into another, folding two stops on one trip into one', function () {
    $keep = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $dupe = addedPlace('Pulag Summit');
    $both = Trip::factory()->create(['place_id' => $dupe->id]);
    $both->syncDestinations([['place_id' => $dupe->id, 'days' => ['Jump-off', 'Camp']], ['place_id' => $keep->id, 'days' => ['Summit']]]);
    $both->destinations()->where('place_id', $keep->id)->sole()->hikeDetail()->create(['masl' => 2922]);
    $own = Trip::factory()->create(['place_id' => $dupe->id]);

    app(PlaceService::class)->merge($dupe, $keep);

    $stop = $both->fresh()->destinations->sole();
    expect($stop->place_id)->toBe($keep->id)->and($stop->days)->toBe(['Jump-off', 'Camp', 'Summit'])
        ->and($stop->hikeDetail->masl)->toBe(2922)
        ->and($both->fresh()->place_id)->toBe($keep->id)->and($own->fresh()->place_id)->toBe($keep->id)
        ->and(Place::find($dupe->id))->toBeNull();
});

it('moves reviews on merge, keeping the newer where a joiner reviewed both', function () {
    $keep = Place::factory()->inProvince('benguet')->create();
    $dupe = addedPlace('Pulag Summit');
    [$ana, $ben] = User::factory()->count(2)->create(['role' => 'joiner']);
    $rate = fn (User $who, Place $place, int $stars) => Review::create([
        'joiner_id' => $who->id, 'reviewable_type' => Place::class, 'reviewable_id' => $place->id, 'rating' => $stars,
    ]);
    $rate($ana, $keep, 5);
    $this->travel(1)->minutes();
    $rate($ana, $dupe, 1);
    $rate($ben, $dupe, 3);

    app(PlaceService::class)->merge($dupe, $keep);

    expect(Review::where('reviewable_type', Place::class)->where('reviewable_id', $keep->id)->orderBy('rating')->pluck('rating')->all())->toBe([1, 3])
        ->and((float) $keep->fresh()->aggregate_rating)->toBe(2.0)
        ->and($keep->fresh()->reviews_count)->toBe(2);
});

it('moves a saved draft to the kept place on merge', function () {
    $keep = Place::factory()->inProvince('benguet')->create();
    $dupe = addedPlace('Pulag Summit');
    $host = newWizardHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 1, 'payload' => [
        'destinations' => [['place_id' => $dupe->id, 'days' => ['Climb']]],
        'hikes' => [$dupe->id => ['masl' => '2000']],
    ]]);

    app(PlaceService::class)->merge($dupe, $keep);

    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('destinations.0.place_id', $keep->id)->assertSet("hikes.{$keep->id}.masl", '2000');
});

it('takes a deleted place off a draft and off a form being published', function () {
    $stays = Place::factory()->create();
    $gone = addedPlace('Mt. Ugo');
    $host = newWizardHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 1, 'payload' => [
        'destinations' => [['place_id' => $gone->id, 'days' => ['']], ['place_id' => $stays->id, 'days' => ['']]],
    ]]);
    $open = wizardAtReview(newWizardHost())->set('destinations', [['place_id' => $gone->id, 'days' => ['']]]);

    app(PlaceService::class)->delete($gone);

    Livewire::actingAs($host)->test(Create::class)->assertCount('destinations', 1)->assertSet('destinations.0.place_id', $stays->id);
    $open->call('publish')->assertHasErrors('destinations')->assertSet('step', 1)
        ->assertSee('A stop on this trip was removed from joinr.ph. Check your stops, then publish again.');
    expect(Trip::count())->toBe(0);
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/AdminPlacesTest.php`. Expected: FAIL, no method `merge`.

- [ ] **Step 3: Implement**
  - Places tab: `Place::whereNotNull('added_at')`, searched by name, newest first, 25 a page. Each row (dusk `admin-place-{id}`) shows the name, province and type, "added by {host, or 'a deleted account'} · {j M Y}" and "{n} trip(s)", with Edit (an inline form in the row), Delete (only with 0 trips) and Merge: a select (`mergeInto.{id}`) of the other Philippine places that have a province, listed as name and province. Delete and Merge use `<x-confirm-action>`; the merge body reads "Every trip moves to the place you picked, and this one is removed. This cannot be undone."
  - The page's `$rows` for pagination covers the new tab. Its intro line becomes "Merging or deleting a place cannot be undone. Everything else here can."
  - `Create`: add a private `dropMissingPlaces(): bool` that removes stops, and their `hikes`, whose place no longer exists, and says whether it removed any. Call it at the end of `restoreDraft()` and at the top of `publish()`. In `publish()`, when it removed any: add the error above on `destinations`, set step 1, `saveDraft()`, return.
  - Add `/admin?tab=places`, with one host-added place, to `ContrastAuditTest::test_the_admin_console_reads_clearly`.

- [ ] **Step 4: Run** `php artisan test tests/Feature/AdminPlacesTest.php tests/Feature/AdminModerationTest.php tests/Feature/TripDraftTest.php`, then build and Dusk with `--filter 'AdminConsoleFlowTest|test_the_admin_console_reads_clearly'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: let staff fix, merge and remove places that hosts added`

---

### Task 4: Premium accounts, and Go Premium by email

**Files:**
- Create: `config/joinr.php`, `database/migrations/2026_11_30_110000_add_premium_to_users.php`, `app/Support/Premium.php`, `app/Livewire/Premium/GoButton.php`, `resources/views/livewire/premium/go-button.blade.php`
- Modify: `app/Models/User.php`, `.env.example` (add `JOINR_PREMIUM_EMAIL=` with a one-line comment), `resources/views/livewire/pages/auth/register.blade.php`
- Test: `tests/Feature/PremiumTest.php`

**Interfaces — Produces:**
- `config('joinr.premium_email')`, from `env('JOINR_PREMIUM_EMAIL')`; unset means Premium is not open.
- `users.premium_asked_at` and `users.premium_since` (nullable timestamps) and `users.premium_until` (nullable date), cast datetime, datetime and date. They are **not** in `$fillable`.
- `Premium::today(): string` — `now('Asia/Manila')->toDateString()`.
- `User::isPremium(): bool` — `premium_since` is set, and `premium_until` is null or not before `Premium::today()`.
- `User::turnPremiumOn(?string $until = null): void` (since = now, until = `$until`), `turnPremiumOff(): void` (both null) and `noteAskedForPremium(): void` (sets `premium_asked_at` only while null), all through `forceFill()->save()`.
- `User::premiumNow()` — a query scope for accounts that are Premium today.
- `Premium::mailto(User $user): ?string` — null with no address; otherwise `mailto:{address}?subject=…&body=…`, subject and body each `rawurlencode`d. Subject: `joinr.ph Premium (host|joiner)`. Body, joined with `\r\n`: `Hi joinr.ph, I'd like Premium.`, an empty line, `Name: {name}`, `Email: {email}`, `Account: {host|joiner}`.
- `<livewire:premium.go-button />` — `GoButton::mount(?string $returnTo = null)`, `tapped()`, `signUpFirst()`. `$returnTo` is `#[Locked]` and defaults to the URL of the page showing the button (never Livewire's update URL).

The button (dusk `go-premium`) in each case:

| Case | What shows |
|---|---|
| Premium account | nothing |
| No address set | a disabled button, "Premium is not open yet" |
| Guest | "Go Premium": stores `returnTo` as the session's `url.intended` and redirects to `register` |
| Free account | a "Go Premium" link to the mailto with `x-on:click="$wire.tapped()"` (not `wire:click`, so the mail app still opens), then "Premium is arranged by email. If no email app opens, write to {address}." |

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => config(['joinr.premium_email' => 'premium@example.test']));

it('puts the account in the email, whatever is in the name', function (string $role) {
    $url = Premium::mailto(User::factory()->create(['role' => $role, 'name' => 'Ana & Ben? #1', 'email' => 'ana@example.test']));

    expect($url)->toStartWith('mailto:premium@example.test?subject=');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    expect($query['subject'])->toBe("joinr.ph Premium ($role)")
        ->and($query['body'])->toContain('Name: Ana & Ben? #1', 'Email: ana@example.test', "Account: $role");
})->with(['host', 'joiner']);

it('says Premium is not open until the address is set', function () {
    config(['joinr.premium_email' => null]);
    $user = User::factory()->create(['role' => 'joiner']);

    expect(Premium::mailto($user))->toBeNull();
    Livewire::actingAs($user)->test(GoButton::class)->assertSee('Premium is not open yet')->assertDontSeeHtml('mailto:');
});

it('records the first tap only, and shows nothing to Premium', function () {
    $user = User::factory()->create(['role' => 'host']);
    Livewire::actingAs($user)->test(GoButton::class)->assertSee('Premium is arranged by email')->call('tapped');
    $first = $user->fresh()->premium_asked_at;
    $this->travel(2)->days();
    Livewire::actingAs($user)->test(GoButton::class)->call('tapped');
    expect($first)->not->toBeNull()->and($user->fresh()->premium_asked_at->equalTo($first))->toBeTrue();

    $user->turnPremiumOn();
    Livewire::actingAs($user->fresh())->test(GoButton::class)->assertDontSee('Go Premium');
});

it('sends a guest to sign up, then back', function () {
    Livewire::test(GoButton::class, ['returnTo' => url('/my-map')])->call('signUpFirst')->assertRedirect(route('register'));
    expect(session('url.intended'))->toBe(url('/my-map'));

    Volt::test('pages.auth.register')
        ->set('name', 'New Joiner')->set('email', 'new@example.test')
        ->set('password', 'password')->set('password_confirmation', 'password')
        ->call('register')->assertRedirect(url('/my-map'));
});

it('lasts through its end date in Philippine time', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    $user->turnPremiumOn('2026-12-31');

    $this->travelTo(Carbon::parse('2026-12-31 23:59', 'Asia/Manila')->utc());
    expect($user->fresh()->isPremium())->toBeTrue()->and(User::premiumNow()->count())->toBe(1);

    $this->travelTo(Carbon::parse('2027-01-01 00:00', 'Asia/Manila')->utc());
    expect($user->fresh()->isPremium())->toBeFalse()->and(User::premiumNow()->count())->toBe(0);
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/PremiumTest.php`. Expected: FAIL, `GoButton` not found.
- [ ] **Step 3: Implement** the interfaces above. In the register page, replace the final redirect with `$this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);`. Google sign-up and log-in already use the intended URL.
- [ ] **Step 4: Run** `php artisan test tests/Feature/PremiumTest.php tests/Feature/Auth`. Expected: PASS.
- [ ] **Step 5:** `php artisan migrate`, then commit `feat: add premium accounts, asked for by email`

---

### Task 5: Staff switch Premium on and off

**Files:**
- Create: `resources/views/livewire/admin/partials/premium-rows.blade.php`
- Modify: `app/Livewire/Admin/Dashboard.php`, `resources/views/livewire/admin/dashboard.blade.php`, `tests/Browser/ContrastAuditTest.php`
- Test: `tests/Feature/AdminPremiumTest.php`

**Interfaces:**
- Consumes: everything Task 4 adds to `User`, and `Premium::today()`.
- Produces: `Dashboard::TABS` gains `'premium' => 'Premium'`; `array $premiumUntil` (user id => `Y-m-d` or empty); `premiumOn(int $userId)`, `premiumOff(int $userId)`.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    $this->asked = User::factory()->create(['role' => 'joiner', 'name' => 'Asked Joiner']);
    $this->asked->noteAskedForPremium();
    $this->on = User::factory()->create(['role' => 'host', 'name' => 'Premium Host']);
    $this->on->turnPremiumOn();
    $this->other = User::factory()->create(['role' => 'joiner', 'name' => 'Other Person', 'email' => 'other@example.test']);
    $this->desk = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->call('setTab', 'premium');
});

it('lists who asked or has Premium, with totals', function () {
    $this->desk->assertSee('Asked Joiner')->assertSee('Premium Host')->assertDontSee('Other Person')
        ->assertSee('1 asked · 1 with Premium now');
});

it('finds any account and switches Premium on, with an optional end date', function () {
    $until = now('Asia/Manila')->addMonth()->toDateString();

    $this->desk->set('search', 'other@example.test')->assertSee('Other Person')
        ->set("premiumUntil.{$this->other->id}", $until)->call('premiumOn', $this->other->id)->assertHasNoErrors();

    expect($this->other->fresh()->isPremium())->toBeTrue()
        ->and($this->other->fresh()->premium_until->toDateString())->toBe($until);
});

it('refuses an end date in the past', function () {
    $this->desk->set("premiumUntil.{$this->asked->id}", now('Asia/Manila')->subDay()->toDateString())
        ->call('premiumOn', $this->asked->id)->assertHasErrors("premiumUntil.{$this->asked->id}");

    expect($this->asked->fresh()->isPremium())->toBeFalse();
});

it('switches Premium off', function () {
    $this->desk->call('premiumOff', $this->on->id);

    expect($this->on->fresh()->isPremium())->toBeFalse();
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/AdminPremiumTest.php`. Expected: FAIL, no tab content or method.
- [ ] **Step 3: Implement**
  - With no search: accounts with `premium_asked_at` or `premium_since`, newest request first, never asked last. With a search: any account that is not staff, by name or email. 25 a page, and the page's `$rows` covers the tab.
  - Above the table: "{asked} asked · {on} with Premium now".
  - Each row (dusk `admin-premium-{id}`): name, email, Host or Joiner, "Asked {j M Y}" or "Never asked"; a badge "On", "On until {j M Y}", "Ended {j M Y}" or "Off"; a date input labelled "Ends after (optional)"; "Turn on" (`premium-on-{id}`); and, while on, "Turn off" (`premium-off-{id}`).
  - `premiumOn()` returns 403 for a staff account, and validates the date as nullable, `date_format:Y-m-d` and not before `Premium::today()`: "Pick today or a later date."
  - Add `/admin?tab=premium`, with one account in each badge state, to the admin contrast test.
- [ ] **Step 4: Run** `php artisan test tests/Feature/AdminPremiumTest.php tests/Feature/AdminModerationTest.php`, then build and Dusk with `--filter 'AdminConsoleFlowTest|test_the_admin_console_reads_clearly'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: let staff switch premium on and off`

---

### Task 6: Free hosts post to 3 places at a time

**Files:**
- Create: `app/Support/HostPlaceLimit.php`
- Modify: `app/Livewire/Host/Trips/Create.php` (`publish`), `resources/views/livewire/host/trips/create.blade.php` (step 1 under the picker, step 5 above Publish), `app/Livewire/Host/Trips/Index.php`, `resources/views/livewire/host/trips/index.blade.php` (header), `tests/Browser/ContrastAuditTest.php`
- Test: `tests/Feature/HostPlaceLimitTest.php`, `tests/Browser/PremiumFlowTest.php`

**Interfaces:**
- Consumes: `isPremium()`, `turnPremiumOn()`, `<livewire:premium.go-button />`, `Trip::notDeparted()`. `ModerationService` (a staff restore) stays unchecked.
- Produces:
  - `HostPlaceLimit::FREE = 3`
  - `HostPlaceLimit::inUse(User $host, ?int $exceptTripId = null): array` — distinct place ids, stops and own place, of the host's trips with status `published` that pass `notDeparted()`.
  - `HostPlaceLimit::placesOf(Trip $trip): array` — its stops and own place.
  - `HostPlaceLimit::allows(User $host, array $placeIds, ?Trip $editing = null): bool` — the spec's rule. True for Premium. `others` is `inUse($host, $editing?->id)`; `before` is `placesOf($editing)`, but empty for a new trip and for a never-published `draft`, which publishing makes new. True when every id is in `others` or `before`; otherwise true only when `others` and the ids together are 3 or fewer.
  - `Create`: private `limitApplies(): bool` — false for Premium; when editing, whether the trip being edited passes `notDeparted()`; when new, whether any form date is blank or in the future.
  - `Create::getPlaceLimitProperty(): ?array` — null when it does not apply; else `used` (count of `inUse($host)`), `wouldBe` (count of `others` and the form's places together) and `over` (not `allows()`).

- [ ] **Step 1: Write the failing tests**

```php
/** The host's published trip to these places, a week out unless the date says otherwise. */
function limitTrip(User $host, array $places, array $date = [], array $trip = []): Trip
{
    $made = Trip::factory()->published()->create($trip + ['host_id' => $host->id, 'place_id' => $places[0]->id]);
    $made->syncDestinations(limitStops(...$places));
    TripDeparture::factory()->for($made)->create($date + ['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()]);

    return $made;
}

function limitStops(Place ...$places): array
{
    return array_map(fn (Place $p) => ['place_id' => $p->id, 'days' => ['']], $places);
}

function limitPublish(User $host, array $places, int $dates = 1): Testable
{
    return wizardAtReview($host, $dates)->set('destinations', limitStops(...$places))->call('publish');
}

beforeEach(function () {
    $this->host = newWizardHost();
    $this->p = Place::factory()->count(5)->create()->all();
});

it('lets the third place through and stops the fourth', function () {
    limitTrip($this->host, [$this->p[0]]);
    limitTrip($this->host, [$this->p[1]]);

    limitPublish($this->host, [$this->p[2]])->assertHasNoErrors();
    limitPublish($this->host, [$this->p[3]])->assertHasErrors('placeLimit')->assertSee('This would make 4.');

    expect(Trip::where('host_id', $this->host->id)->where('place_id', $this->p[3]->id)->exists())->toBeFalse();
});

it('takes any number of dates for places in use, and a blocked publish creates none', function () {
    limitTrip($this->host, [$this->p[0], $this->p[1], $this->p[2]]); // every stop counts

    limitPublish($this->host, [$this->p[0]], dates: 5)->assertHasNoErrors();
    limitPublish($this->host, [$this->p[3]], dates: 3)->assertHasErrors('placeLimit');

    expect(Trip::where('host_id', $this->host->id)->count())->toBe(6)
        ->and(TripDraft::where('host_id', $this->host->id)->exists())->toBeTrue();
});

it('counts only published trips still to come, link-only ones included', function () {
    limitTrip($this->host, [$this->p[0]], ['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()]);
    limitTrip($this->host, [$this->p[1]], ['status' => 'cancelled']);
    limitTrip($this->host, [$this->p[2]], trip: ['status' => 'draft']);
    limitTrip($this->host, [$this->p[3]], trip: ['status' => 'archived']);
    limitTrip($this->host, [$this->p[4]], trip: ['visibility' => 'link']);

    expect(HostPlaceLimit::inUse($this->host))->toBe([$this->p[4]->id]);
});

it('lets a host over the limit edit a trip, but not add a place', function () {
    $trips = collect(range(0, 3))->map(fn (int $i) => limitTrip($this->host, [$this->p[$i]]));

    saveTripEdit($trips[0], ['title' => 'Same places, new name']);
    Livewire::actingAs($this->host)->test(Create::class, ['trip' => $trips[0]->fresh()])
        ->set('destinations', limitStops($this->p[0], $this->p[4]))->call('publish')->assertHasErrors('placeLimit');
});

it('never checks an edit of a trip that has left, and checks a copy of it', function () {
    foreach ([0, 1, 2] as $i) {
        limitTrip($this->host, [$this->p[$i]]);
    }
    $past = limitTrip($this->host, [$this->p[3]], ['starts_at' => now()->subMonth(), 'ends_at' => now()->subMonth(), 'status' => 'completed']);

    Livewire::actingAs($this->host)->test(Create::class, ['trip' => $past->fresh()])
        ->set('destinations', limitStops($this->p[3], $this->p[4]))->call('publish')->assertHasNoErrors();
    Livewire::actingAs($this->host)->test(Create::class, ['from' => $past->fresh()])
        ->set('departures', [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 9]])
        ->call('publish')->assertHasErrors('placeLimit');
});

it('never checks Premium', function () {
    foreach ([0, 1, 2] as $i) {
        limitTrip($this->host, [$this->p[$i]]);
    }
    $this->host->turnPremiumOn();

    limitPublish($this->host, [$this->p[3], $this->p[4]])->assertHasNoErrors();
});

it('shows the count in the wizard and warns as soon as a place would go over', function () {
    limitTrip($this->host, [$this->p[0]]);
    limitTrip($this->host, [$this->p[1]]);

    Livewire::actingAs($this->host)->test(Create::class)->assertSee('2 of 3 places used')
        ->call('addDestination', $this->p[2]->id)->assertDontSee('This would take you')
        ->call('addDestination', $this->p[3]->id)->assertSee('This would take you to 4 places. Free includes 3.')
        ->assertSee('Premium lets you post trips to any number of places.');
});

it('shows free hosts their place count on My trips', function () {
    limitTrip($this->host, [$this->p[0], $this->p[1]]);

    $this->actingAs($this->host)->get(route('host.trips.index'))->assertSee('2 of 3 places in use');
    $this->host->turnPremiumOn();
    $this->actingAs($this->host->fresh())->get(route('host.trips.index'))->assertDontSee('places in use');
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/HostPlaceLimitTest.php`. Expected: FAIL, `HostPlaceLimit` not found.
- [ ] **Step 3: Implement**
  - `publish()`: after the validate calls and before the transaction, when `limitApplies()` and not `allows()`: add the error `placeLimit`, "Free includes trips to 3 places at a time. This would make {wouldBe}. Take a stop off, or go Premium.", call `saveDraft()` so the draft matches the form, and return.
  - Wizard notice (dusk `place-limit`), on step 1 under the picker and on step 5 above Publish, whenever the property is not null: "{used} of 3 places used", or over 3, "{used} places in use. Free includes 3." When `over`: "This would take you to {wouldBe} places. Free includes 3.", "Premium lets you post trips to any number of places." and `<livewire:premium.go-button :key="'go-premium-'.$step" />`. Show `@error('placeLimit')` above Publish.
  - My trips header (dusk `place-count`), free hosts only: "{n} of 3 places in use", or over 3, "{n} places in use. Free includes 3."; then "Premium lets you post trips to any number of places." and Go Premium.
- [ ] **Step 4: Run the limit tests, then every other wizard test:**
  `php artisan test tests/Feature/HostPlaceLimitTest.php`, then `php artisan test $(grep -rlE 'wizardAtReview|publishViaWizard|test\(Create::class' tests/Feature)`. A test that sends one host to more than 3 places and is not about the limit gives that host Premium first. Expected: PASS.
- [ ] **Step 5: Browser test.** `PremiumFlowTest::test_a_host_hits_the_limit_gets_premium_and_publishes`:
  1. A host with trips to 3 places a week out, and a fourth place. On `/host/trips/create`, add the fourth from `@destination-search`; wait for "This would take you to 4 places".
  2. Go through the steps as `TripWizardFlowTest` does; click `@wizard-publish`; wait for "This would make 4."
  3. Log in as an admin, open `/admin?tab=premium`, type the host's email into `@admin-search`, click `@premium-on-{id}`, wait for `@premium-off-{id}`.
  4. Log in as the host again, open `/host/trips/create` (the draft returns), click `@wizard-publish`, `waitUntilMissing('@wizard-publish')`; assert the trip to the fourth place exists.

  In the hosts' contrast test, add a pass with 3 places in use and a `TripDraft` holding a fourth, so the warning on `/host/trips/create` is read.

  Build, then Dusk with `--filter 'PremiumFlowTest|TripWizardFlowTest|TripDuplicateFlowTest|ListingControlFlowTest|AdminConsoleFlowTest|test_a_hosts_pages_read_clearly'`. Expected: PASS.
- [ ] **Step 6: Commit** `feat: limit free hosts to three places at a time`

---

### Task 7: A free map fills from the latest 3 trips

**Files:**
- Modify: `app/Support/VisitedProvinces.php`, `app/Livewire/Joiner/Map.php`, `app/Livewire/Joiner/MapCanvas.php`, `resources/views/livewire/joiner/map.blade.php`, `resources/views/livewire/joiner/map-canvas.blade.php`, `resources/views/components/province-map.blade.php`, `resources/css/app.css`, `app/Livewire/Home.php`, `resources/views/home/places-and-map.blade.php`, `tests/Browser/ContrastAuditTest.php`
- Test: `tests/Feature/FreeMapTest.php`, `tests/Browser/YourPhilippinesFlowTest.php`

**Interfaces:**
- Consumes: `isPremium()`, Go Premium.
- Produces on `VisitedProvinces` (`for()` is unchanged, still one query, and My trips keeps using it):
  - `FREE_TRIPS = 3`
  - `latestTripIds(User $user, int $limit = self::FREE_TRIPS): array` — counted trips, one each, by departure start, latest first; on a tie, the higher trip id first.
  - `mapFor(User $user): array{counts: array<string,int>, locked: list<string>, total: int, earlier: array<string,int>, only: ?list<int>}` — with Premium or at most 3 counted trips: `counts` = `for()`, `locked` and `earlier` empty, `only` null. Otherwise `counts` come from the latest 3; `locked` are provinces only older trips reached; `earlier[p]` counts older trips in a filled province, where above 0; `only` is the 3 ids. `total` is filled plus locked.
  - `trips(User $user, string $province, ?array $onlyTripIds = null): Collection` — limited to those trips when given.
- `<x-province-map>` gains a `locked` prop; `MapCanvas` gains `public array $locked = []`.

What the pages show:

- A locked path has classes `province is-locked`, the label "{Province}, locked, from an earlier trip" and no `is-visited`. When any is locked, the SVG holds `<pattern id="map-locked" patternUnits="userSpaceOnUse" width="9" height="9" patternTransform="rotate(45)">`: a `#E3DCCB` square and a `#6F6A5E` line 5 wide. CSS gives `.province-map .province.is-locked` that fill, and `.map-swatch.is-locked` a matching `repeating-linear-gradient`. In `map-canvas`, `ring()` fills a locked province's ring with the pattern.
- `/my-map`: the heading reads "**6** of 82 provinces, 3 locked" (nothing after "provinces" when none are); the legend adds "Locked"; the empty state depends on `total`; the list runs filled, locked, then the rest, and a locked row has the striped swatch and "Locked".
- Panel with nothing picked and something locked: "Striped provinces are from earlier trips. Premium shows them all." and Go Premium, above today's hint.
- Panel on a locked province: its name, "From an earlier trip.", "Premium shows every trip on your map." and Go Premium. No count, no titles, no Explore button.
- Panel on a filled province: its latest-3 trips only, then, when `earlier` has it, "{n} earlier trip(s) with Premium" and Go Premium.
- Home map for a joiner: the same fills (pattern id `home-map-locked`; the Pag-asa dot follows Palawan). The heading reads "{total} of 82 provinces filled." or, with locks, "{total} of 82 provinces, {n} locked."; the bar uses `total`; the SVG label is "Your map: {total} of 82 provinces filled" or "Your map: {total} of 82 provinces, {n} locked".

- [ ] **Step 1: Write the failing tests**

```php
/** A finished, confirmed booking: a new trip in the province (or at `$place`) that left `$daysAgo` days ago. */
function lockedMapTrip(User $traveler, string $province, string $title, int $daysAgo, ?Place $place = null): Reservation
{
    $trip = Trip::factory()->create(['title' => $title, 'place_id' => $place?->id ?? Place::factory()->inProvince($province)]);
    $departure = TripDeparture::factory()->for($trip)->create(['starts_at' => now()->subDays($daysAgo), 'ends_at' => now()->subDays($daysAgo)]);

    return Reservation::factory()->confirmed()->create(['trip_departure_id' => $departure->id, 'joiner_id' => $traveler->id]);
}

beforeEach(function () {
    config(['joinr.premium_email' => 'premium@example.test']);
    $this->joiner = User::factory()->create(['role' => 'joiner']);
    $this->latest = lockedMapTrip($this->joiner, 'surigao-del-norte', 'Cloud Nine Weekend', 2);
    foreach ([
        ['aklan', 'Boracay Break', 3], ['cebu', 'Moalboal Run', 4], ['benguet', 'Old Pulag Dawn', 20],
        ['aklan', 'Old Ariel Point', 25], ['palawan', 'Old Nido Hop', 40], ['albay', 'Old Mayon Walk', 50],
    ] as [$province, $title, $daysAgo]) {
        lockedMapTrip($this->joiner, $province, $title, $daysAgo);
    }
});

it('fills only the latest three trips and locks what only older trips reached', function () {
    $map = VisitedProvinces::mapFor($this->joiner);

    expect($map['counts'])->toEqual(['surigao-del-norte' => 1, 'aklan' => 1, 'cebu' => 1])
        ->and($map['locked'])->toEqualCanonicalizing(['benguet', 'palawan', 'albay'])
        ->and($map['earlier'])->toEqual(['aklan' => 1])
        ->and($map['total'])->toBe(6)
        ->and(VisitedProvinces::for($this->joiner))->toHaveCount(6); // My trips keeps the whole count
});

it('shows everything with Premium, or with three trips or fewer', function () {
    $this->joiner->turnPremiumOn();
    expect(VisitedProvinces::mapFor($this->joiner))->toMatchArray(['locked' => [], 'only' => null, 'total' => 6]);

    $new = User::factory()->create(['role' => 'joiner']);
    foreach (['benguet', 'palawan', 'albay'] as $i => $province) {
        lockedMapTrip($new, $province, "Trip $i", 30 + $i);
    }
    expect(VisitedProvinces::mapFor($new))->toMatchArray(['locked' => [], 'only' => null, 'total' => 3]);
});

it('spends the three on different Philippine trips', function () {
    lockedMapTrip($this->joiner, '', 'Kyoto Walk', 1, Place::factory()->create(['country' => 'Japan']));
    Reservation::factory()->confirmed()->create([ // the same trip, booked again
        'trip_departure_id' => $this->latest->trip_departure_id, 'joiner_id' => $this->joiner->id,
    ]);

    expect(array_keys(VisitedProvinces::mapFor($this->joiner)['counts']))
        ->toEqualCanonicalizing(['surigao-del-norte', 'aklan', 'cebu']);
});

it('never sends a free joiner the older trips', function () {
    foreach ([route('my.map'), route('home')] as $url) {
        $page = $this->actingAs($this->joiner)->get($url)->assertOk();
        foreach (['Old Pulag Dawn', 'Old Ariel Point', 'Old Nido Hop', 'Old Mayon Walk'] as $title) {
            $page->assertDontSee($title);
        }
    }

    Livewire::actingAs($this->joiner)->test(Map::class)
        ->call('select', 'benguet')->assertSee('From an earlier trip.')->assertDontSee('Old Pulag Dawn')
        ->call('select', 'aklan')->assertSee('Boracay Break')->assertSee('1 earlier trip with Premium')->assertDontSee('Old Ariel Point');
});

it('says what is locked on the map page and the home page', function () {
    $this->actingAs($this->joiner)->get(route('my.map'))
        ->assertSeeText('6 of 82 provinces, 3 locked')
        ->assertSee('aria-label="Benguet, locked, from an earlier trip"', false)
        ->assertSee('Striped provinces are from earlier trips. Premium shows them all.');

    $this->actingAs($this->joiner)->get(route('home'))
        ->assertSee('aria-label="Your map: 6 of 82 provinces, 3 locked"', false);
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/FreeMapTest.php`. Expected: FAIL, no method `mapFor`.
- [ ] **Step 3: Implement** the interfaces and page rules above. `Map::render()` takes everything from `mapFor()` and passes `only` to `trips()`.
- [ ] **Step 4: Run** `php artisan test tests/Feature/FreeMapTest.php tests/Feature/YourPhilippinesTest.php tests/Feature/VisitedProvincesTest.php tests/Feature/HomePageTest.php`. Expected: PASS.
- [ ] **Step 5: Browser test.** Add `YourPhilippinesFlowTest::test_older_provinces_are_locked_until_premium`: a joiner with 4 finished trips, the oldest in Benguet. On `/my-map` Benguet's list row says "Locked"; picking it shows "From an earlier trip." After `turnPremiumOn()` and a reload, picking it shows that trip's title and no row says "Locked". In `ContrastAuditTest::test_your_philippines_reads_clearly`, give the joiner enough trips to lock a province, and probe the page with that province picked too. Build, then Dusk with `--filter 'YourPhilippinesFlowTest|test_your_philippines_reads_clearly'`. Expected: PASS.
- [ ] **Step 6: Commit** `feat: fill a free map from the latest three trips`

---

### Task 8: Share your map

**Files:**
- Create: `app/Support/SharePicture.php`, `resources/js/share-map.js`, `resources/views/livewire/joiner/partials/share-map.blade.php`
- Modify: `app/Support/VisitedProvinces.php`, `app/Livewire/Joiner/Map.php`, `resources/views/livewire/joiner/map.blade.php`, `resources/js/app.js`, `tests/Browser/ContrastAuditTest.php`
- Test: `tests/Feature/SharePictureTest.php`, `tests/Browser/SharePictureFlowTest.php`

**Interfaces:**
- Consumes: `mapFor()`, `TrailStats::summarise()`, Go Premium, and the `.province-map [data-province]` paths already on the page.
- Produces:
  - `VisitedProvinces::allTrips(User $user): Collection` — one counted booking for each trip, with `departure.trip.hikeDetails`.
  - `SharePicture::data(User $user): array{premium: bool, heading: string, summary: string, filled: array<string,int>, locked: list<string>, stats: list<array{label: string, value: string}>}` — `heading` is "{first name}'s Philippines" (`first_name`, else the first word of `name`, else "My Philippines"); `summary` is "{total} of 82 provinces"; `filled` and `locked` come from `mapFor()`. Stats are Trips and Days over all counted trips. Premium adds Climbed ("3,940 m") and Highest ("2,926 m"), each only when `summarise()` has it.

- [ ] **Step 1: Write the failing tests**

```php
/** A finished one-day booking in the province, `$daysAgo` days ago, with this trail detail on its stop. */
function pictureBooking(User $joiner, string $province, int $daysAgo, array $trail = []): void
{
    $trip = Trip::factory()->create(['title' => "Secret $province", 'place_id' => Place::factory()->inProvince($province)]);
    $trip->syncDestinations([['place_id' => $trip->place_id, 'days' => ['']]]);
    if ($trail) {
        $trip->destinations()->sole()->hikeDetail()->create($trail);
    }
    $day = now()->subDays($daysAgo);

    Reservation::factory()->confirmed()->create([
        'trip_departure_id' => TripDeparture::factory()->for($trip)->create(['starts_at' => $day, 'ends_at' => $day])->id,
        'joiner_id' => $joiner->id,
    ]);
}

it('makes the free picture from the free map, with trips and days only', function () {
    $mika = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos', 'first_name' => null]);
    foreach (['cebu' => 2, 'aklan' => 3, 'surigao-del-norte' => 4, 'benguet' => 20] as $province => $daysAgo) {
        pictureBooking($mika, $province, $daysAgo, ['masl' => 2926, 'elevation_gain_m' => 985]);
    }

    $data = SharePicture::data($mika);

    expect($data['heading'])->toBe("Mika's Philippines")->and($data['summary'])->toBe('4 of 82 provinces')
        ->and($data['locked'])->toBe(['benguet'])
        ->and($data['stats'])->toBe([['label' => 'Trips', 'value' => '4'], ['label' => 'Days', 'value' => '4']])
        ->and(json_encode($data))->not->toContain('Secret');
});

it('adds climbed and highest for Premium, leaving out what no host filled in', function () {
    [$jun, $quiet] = User::factory()->count(2)->create(['role' => 'joiner']);
    $jun->turnPremiumOn();
    $quiet->turnPremiumOn();
    pictureBooking($jun, 'benguet', 2, ['masl' => 2926, 'elevation_gain_m' => 3940]);
    pictureBooking($jun, 'cebu', 3);
    pictureBooking($quiet, 'cebu', 3);

    expect(array_column(SharePicture::data($jun)['stats'], 'value', 'label'))
        ->toBe(['Trips' => '2', 'Days' => '2', 'Climbed' => '3,940 m', 'Highest' => '2,926 m'])
        ->and(array_column(SharePicture::data($quiet)['stats'], 'label'))->toBe(['Trips', 'Days']);
});

it('offers sharing once a trip counts, with a photo box that never uploads', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    Livewire::actingAs($joiner)->test(Map::class)->assertDontSee('Share your map');

    pictureBooking($joiner, 'cebu', 3);
    Livewire::actingAs($joiner)->test(Map::class)->assertSee('Share your map')->assertDontSeeHtml('type="file"');

    $joiner->turnPremiumOn();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.Livewire::actingAs($joiner->fresh())->test(Map::class)->html());
    $xpath = new DOMXPath($dom);
    $input = $xpath->query('//input[@type="file"]')->item(0);

    expect($input)->not->toBeNull()->and($xpath->query('//form//input[@type="file"]')->length)->toBe(0);
    foreach ($input->attributes as $attribute) {
        expect($attribute->name)->not->toStartWith('wire:');
    }
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/SharePictureTest.php`. Expected: FAIL, `SharePicture` not found.

- [ ] **Step 3: Implement the data and the panel**
  - `Map::render()` passes `SharePicture::data()` when `total` is at least 1. The panel is one `wire:ignore` block, so picking a province cannot wipe the picture: "Share your map" (dusk `share-open`) opens it, with style buttons `share-style-poster`, `share-style-photo` and `share-style-sticker`, a `<canvas dusk="share-canvas" width="1080" height="1920">` scaled down by CSS (it is the picture itself), and "Share picture". `data-share-ready="{style}"` is set once a style is drawn and its file is ready.
  - Premium also gets `<input type="file" accept="image/*" dusk="share-photo" x-on:change="pickPhoto($event)">`. Free joiners see the two other styles disabled and marked "Premium"; "Premium adds the over-a-photo and see-through sticker pictures, and your full map." and Go Premium sit outside the `wire:ignore` block.
  - `share-map.js` exports the Alpine component; `app.js` registers it in an `alpine:init` listener as `shareMap`. The partial passes data only as `x-data="shareMap(@js($share))"`; a name must never reach the expression another way.

- [ ] **Step 4: Implement the drawing, 1080 × 1920**
  - Load the fonts first with `document.fonts.load()`: Geist 400 and 700, and Fredoka 600.
  - The map is the page's province paths (`new Path2D(d)`), scaled from the 523 × 900 view box. Fills follow the map's steps (1 trip `#E49A7A`, 2 or 3 `#BC4B26`, 4 or more `#7E2D13`); locked is `#D9CDB4` stripes on `#56633f`; outlines `#2C3826`; text `#F7F4EC`.
  - The mark is the signpost from `components/wordmark.blade.php` (post in the text colour, board `#BC4B26`), then "joinr" in Fredoka 600 with ".ph" in `#BC4B26`.
  - Poster: pine `#2C3826` behind heading, summary, map (other provinces `#56633f`) and stats. Free ends in a cream `#F7F4EC` strip with the mark and "Find your next trip on joinr.ph". Premium has a small mark and no strip.
  - Over a photo: the photo fills the frame, cropped to fit. An ink `rgba(31,28,21,a)` shade has `a` of at least .70 from y = 1360 to the bottom and fades above. A small map sits top right (at most 560 tall, other provinces white at .22), the mark top left, and heading, summary and stats start at y = 1400 or lower, at least 60 in from each side. With no photo yet, ask for one.
  - Sticker: nothing behind it (transparent). A centred map (other provinces white at .18), summary, stats and mark, in white with a soft shadow.
  - Share: after drawing, make the PNG with `canvas.toBlob` and keep it as a `File`. The button calls `navigator.share({ files: [file] })` straight from the tap, with no `await` before it, when `navigator.canShare?.({ files: [file] })` is true; otherwise it downloads `joinr-philippines-{style}.png`. A cancelled share (`AbortError`) does nothing; any other failure downloads.
  - Photo: `URL.createObjectURL`, then `new Image()` and `decode()`. On failure show "That picture couldn't be opened. Try another one." and keep the last picture.

- [ ] **Step 5: Run** `php artisan test tests/Feature/SharePictureTest.php tests/Feature/YourPhilippinesTest.php`. Expected: PASS.

- [ ] **Step 6: Browser tests** in `SharePictureFlowTest`:
  - `test_a_free_joiner_gets_the_poster_only` (4 finished trips): on `/my-map` click `@share-open`; wait for `[data-share-ready="poster"]`; the canvas is 1080 × 1920; pixel (5, 5) is `44, 56, 38` and opaque; the photo and sticker buttons are disabled; there is no file input.
  - `test_premium_makes_all_three_and_the_photo_stays_on_the_device`: open the panel; for the sticker, pixel (5, 5) has alpha 0. Pick the photo style and attach a pure white 1200 × 1600 PNG made with GD; wait for `[data-share-ready="photo"]`; the lowest ratio from this script is at least 4.5:

```js
const c = document.querySelector('[dusk=share-canvas]').getContext('2d');
const lum = (d) => [0.2126, 0.7152, 0.0722].reduce((sum, weight, i) => {
    const v = d[i] / 255;
    return sum + weight * (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
}, 0);
return Math.min(...[1400, 1480, 1560, 1640, 1720, 1800, 1880].map(
    (y) => (lum([247, 244, 236]) + 0.05) / (lum(c.getImageData(20, y, 1, 1).data) + 0.05),
));
```

    Then no entry in `performance.getEntriesByType('resource')` has `upload-file` in its name. Last, attach a text file named `broken.jpg` and wait for "That picture couldn't be opened. Try another one."
  - In the Your Philippines contrast test, open the share panel and probe it.

  Build, then Dusk with `--filter 'SharePictureFlowTest|test_your_philippines_reads_clearly'`. Expected: PASS. Then look at all three pictures yourself in the browser at phone size and fix anything cut off or overlapping. The shade check above stands in for the by-hand contrast measure over the photo.

- [ ] **Step 7: Commit** `feat: share the map as a story picture`

---

### Task 9: Say what is free

**Files:**
- Modify: the views in the table
- Test: `tests/Feature/FreeWordingTest.php`

| View (under `resources/views/`) | Old | New |
|---|---|---|
| `home/hero.blade.php` | Free to sign up and to list your trips. | Free to sign up. List trips to 3 places free. |
| `livewire/home.blade.php` | List your trips for free, fill your seats, and get paid directly by your guests. joinr.ph takes no cut. | List trips to 3 places free, fill your seats, and get paid directly by your guests. joinr.ph takes no cut. |
| `livewire/home.blade.php` | Sign up with your name and email. No fee, no card. | Sign up with your name and email. Trips to 3 places are free, with no card. |
| `livewire/pages/auth/register.blade.php` | List your trips for free. joinr.ph takes no cut. | List trips to 3 places free. joinr.ph takes no cut. |
| `livewire/pages/auth/register.blade.php` | Post trips free, get paid directly | Post to 3 places free, get paid directly |
| `layouts/guest.blade.php` | Hosting is free, and joinr.ph takes no cut | List trips to 3 places free, and joinr.ph takes no cut |
| `livewire/trips/index.blade.php` | Listing is free. | Listing 3 places is free. |

Kept because they are still true: "Free to sign up. Keep every trip in one place." and "Create your free account".

- [ ] **Step 1: Write the failing tests**

```php
it('says what is free wherever it says free', function () {
    $this->get('/')->assertSee('Free to sign up. List trips to 3 places free.')->assertSee('Trips to 3 places are free, with no card.');
    $this->get('/register?role=host')->assertSee('List trips to 3 places free. joinr.ph takes no cut.')
        ->assertSee('Post to 3 places free, get paid directly');
    $this->get('/login')->assertSee('List trips to 3 places free, and joinr.ph takes no cut');
    $this->get('/trips')->assertSee('Listing 3 places is free.');
});

it('leaves none of the old claims in the views', function () {
    $old = ['to list your trips', 'List your trips for free', 'No fee, no card', 'Post trips free', 'Hosting is free', 'Listing is free'];

    foreach (File::allFiles(resource_path('views')) as $file) {
        foreach ($old as $claim) {
            expect(str_contains($file->getContents(), $claim))->toBeFalse("{$file->getRelativePathname()} still says \"{$claim}\"");
        }
    }
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/FreeWordingTest.php`. Expected: FAIL on the old lines.
- [ ] **Step 3: Change the lines** in the table.
- [ ] **Step 4: Run** `php artisan test tests/Feature/FreeWordingTest.php tests/Feature/HomePageTest.php`. Expected: PASS.
- [ ] **Step 5: Check the hero by hand.** Build, then view https://terra.test/ signed out at 390 × 844, 768 × 1024 and 1440 × 900. The caption under the buttons wraps cleanly, and its text still measures at least 4.5:1 against what is behind it.
- [ ] **Step 6: Run everything this plan touched.** Pest: every test file named in Tasks 1 to 9, `tests/Feature/Auth`, and the wizard files from Task 6 Step 4. Dusk: `--filter 'AddPlaceFlowTest|PremiumFlowTest|YourPhilippinesFlowTest|SharePictureFlowTest|TripWizardFlowTest|TripDuplicateFlowTest|ListingControlFlowTest|CoverUploadTest|MobileNavTest|SignUpFlowTest|AdminConsoleFlowTest|SystemAuditTest|ContrastAuditTest'`. Expected: all PASS.
- [ ] **Step 7: Commit** `feat: say what the free plan includes`, then `git push origin master`.
- [ ] **Step 8: Tell the user** to set `JOINR_PREMIUM_EMAIL` in `.env`. Until then, Go Premium says Premium is not open yet.
