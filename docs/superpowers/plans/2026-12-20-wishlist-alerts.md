# Wishlist Alerts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A joiner saves a place or province, and hears in the app and by email when a date they can book turns up there, or from a host they follow.

**Architecture:** One `WishlistService` holds every rule (what matches, what has been told). The list on Your trips works it out when it loads; a daily command emails what is not yet told and records it. Saves live in `wishlist_places`, told-once records in `wishlist_alerts`.

**Tech Stack:** Laravel 12, Livewire 3.8 (bundled Alpine), Tailwind 3.4, Pest 3, Dusk, PHP 8.2. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-19-wishlist-alerts-design.md`

## Global Constraints

- Never show or mention a date the joiner cannot see or book. Matching always goes through `Trip::listedFor($user)` and `notDeparted()`, with a seat left and no booking of their own on it.
- Never tell about the same date twice. A row in `wishlist_alerts` means "told". A full date that has no row and gets a seat is new.
- At most one email a day. Nothing already matching when a joiner saves, follows, or when this ships is emailed.
- Saving is for `role === 'joiner'`. Hosts and admins see no save buttons. No limit on saves. Free.
- Emails are on by default. The daily email goes at 09:00 `Asia/Manila`. A date is recorded as told only after its email was sent.
- One migration. No new packages.
- Phone first, 44px targets, rows rather than pill chips, sentence case. No emoji.
- Work on `master`. No branches or worktrees. Conventional commits, lowercase subject, no AI or co-author lines.
- Targeted tests only, never the whole suite. `export PATH="$HOME/Library/Application Support/Herd/bin:$PATH"` before `php`.
- Build with Herd node: `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH"; npm run build`.
- One Dusk run at a time, on port 8030: check it is free; start `DB_DATABASE=terra_dusk APP_URL=http://127.0.0.1:8030 PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port=8030 --no-reload &`; run `php artisan dusk <file>`; stop that server by its own process id; `grep ^APP_URL .env` must read `https://terra.test`.
- Never run a migration or write data against the dev database `terra`.

## Review Focus

1. A saved place with no province and no trips (abroad, or unmatched): the list names it without an error. (Task 4)
2. The mail server fails for one joiner: the others still get theirs, and that one is retried the next day. (Task 5)
3. An offering with one full date and one open date: only the date with a seat is counted or shown. (Task 4)
4. A guest taps save, then signs up as a host: the save is dropped, not made. (Task 3)
5. Save tapped twice, or saved in two tabs: one row, no error. (Task 2)

---

## File Structure

| File | Responsibility |
|---|---|
| `database/migrations/2026_12_20_090000_create_wishlist_tables.php` | the two tables, the email switch, the ship-time record |
| `app/Models/WishlistPlace.php` | one saved place or province |
| `app/Services/WishlistService.php` | every rule: matching, saving, told-once, offerings, sending |
| `app/Livewire/SaveWish.php` + view | the one save button, used in four places |
| `app/Listeners/SavePendingWish.php` | makes a guest's held save at sign-in |
| `app/Livewire/Joiner/Wishlist.php` + view | the section on Your trips |
| `app/Mail/WishlistMail.php`, `resources/views/emails/wishlist.blade.php` | the daily email |
| `app/Console/Commands/SendWishlistAlerts.php` | `wishlist:alerts` |
| `app/Http/Controllers/WishlistEmailController.php` + view | turn emails off without signing in |

---

### Task 1: Tables and the matching rule

**Files:**
- Create: the migration, `app/Models/WishlistPlace.php`, `app/Services/WishlistService.php`
- Modify: `app/Models/User.php` (cast `wishlist_emails` boolean; `wantsWishlistEmails()`), `tests/Pest.php`
- Test: `tests/Feature/WishlistMatchTest.php`

**Interfaces:**
- Consumes: `Trip::listedFor(?User)`, `Trip::scopeNotDeparted`, `VisitedProvinces::tripProvinces()`, `Reservation::HOLDING`.
- Produces:
  - `WishlistService::isFor(?User $user): bool` (static)
  - `targets(User $user): array` → `['places' => int[], 'provinces' => string[], 'hosts' => int[]]`
  - `matches(User $user, ?array $targets = null): Illuminate\Database\Eloquent\Collection` of `Trip`, with `place`, `host`, `destinations` and `departures` (each with `seats_held`) loaded. `null` means the user's own targets; a partial array fills the other keys with `[]`.
  - `User::wantsWishlistEmails(): bool` → `$this->wishlist_emails ?? true`
  - `WishlistPlace`: fillable `user_id`, `place_id`, `province`; `place()` belongsTo
  - test helpers `wishTrip(string $province = 'benguet', array $trip = [], array $departure = []): Trip` and `wishJoiner(): User`

Schema:
- `wishlist_places`: id; `user_id` cascade; `place_id` nullable, cascade; `province` string(40) nullable; timestamps; unique `(user_id, place_id)` and `(user_id, province)`.
- `wishlist_alerts`: id; `user_id` cascade; `trip_id` cascade; `emailed_at`, `seen_at` nullable timestamps; `created_at` default now; unique `(user_id, trip_id)`.
- `users.wishlist_emails` boolean, default true. Not added to `$fillable`, and no `$attributes` default.

- [ ] **Step 1: Add the helpers to `tests/Pest.php`**

```php
/** A trip anyone can book: published, its host able to be paid, at a place in `$province`, leaving next month with seats. */
function wishTrip(string $province = 'benguet', array $trip = [], array $departure = []): Trip
{
    $trip = Trip::factory()->published()->create($trip + ['place_id' => Place::factory()->inProvince($province)]);
    TripDeparture::factory()->create($departure + ['trip_id' => $trip->id, 'starts_at' => now()->addMonth(), 'capacity' => 10]);

    return $trip;
}

function wishJoiner(): User
{
    return User::factory()->create(['role' => 'joiner']);
}
```

- [ ] **Step 2: Write the failing tests**

```php
beforeEach(fn () => $this->joiner = wishJoiner());

function wishIds(User $user, ?array $targets = null): array
{
    return app(WishlistService::class)->matches($user, $targets)->pluck('id')->sort()->values()->all();
}

it('matches a saved place as the main place or a stop', function () {
    $main = wishTrip();
    $stop = wishTrip('bukidnon');
    $stop->syncDestinations([['place_id' => $stop->place_id], ['place_id' => $main->place_id]]);
    wishTrip('cebu');

    expect(wishIds($this->joiner, ['places' => [$main->place_id]]))->toBe([$main->id, $stop->id]);
});

it('matches any trip with a place in a saved province', function () {
    $pulag = wishTrip('benguet');
    wishTrip('cebu');

    expect(wishIds($this->joiner, ['provinces' => ['benguet']]))->toBe([$pulag->id]);
});

it('matches a followed host, followers-first dates included, and shows them to no one else', function () {
    $early = wishTrip(trip: ['visibility' => Visibility::FOLLOWERS, 'public_at' => now()->addDays(3)]);
    $this->joiner->following()->attach($early->host_id);

    expect(wishIds($this->joiner))->toBe([$early->id])
        ->and(wishIds(wishJoiner(), ['places' => [$early->place_id]]))->toBe([]);
});

it('leaves out a date that cannot be booked', function (Closure $spoil) {
    $trip = wishTrip(departure: ['capacity' => 2]);
    $spoil($trip, $this->joiner);

    expect(wishIds($this->joiner, ['places' => [$trip->place_id]]))->toBe([]);
})->with([
    'full' => [fn (Trip $t) => journeyBooking(['party_size' => 2, 'status' => 'confirmed'], $t->departure)],
    'already booked by them' => [fn (Trip $t, User $me) => journeyBooking(['joiner_id' => $me->id], $t->departure)],
    'departed' => [fn (Trip $t) => $t->departure->update(['starts_at' => now()->subDay()])],
    'called off' => [fn (Trip $t) => $t->departure->update(['status' => 'cancelled'])],
    'not published' => [fn (Trip $t) => $t->update(['status' => 'draft'])],
    'host suspended' => [fn (Trip $t) => $t->host->update(['suspended_at' => now()])],
]);

it('lists a trip once however many ways it matches', function () {
    $trip = wishTrip();

    expect(wishIds($this->joiner, ['places' => [$trip->place_id], 'provinces' => ['benguet'], 'hosts' => [$trip->host_id]]))->toBe([$trip->id]);
});

it('matches nothing with nothing saved and no one followed', function () {
    wishTrip();

    expect(wishIds($this->joiner))->toBe([]);
});
```

- [ ] **Step 3: Run and watch them fail** — `php artisan test tests/Feature/WishlistMatchTest.php`. Expected: FAIL, `Class "App\Services\WishlistService" not found`.
- [ ] **Step 4: Write the migration, model, user additions and the three service methods.** One query: the four ways as `orWhereIn` inside one `where`; return early (empty Eloquent collection) when all targets are empty; drop trips with no departure where `capacity - seats_held > 0` in PHP (`withSum` on `reservations` limited to `Reservation::HOLDING`, column `party_size`, alias `seats_held`).
- [ ] **Step 5: Run again.** Expected: PASS.
- [ ] **Step 6: Commit** — `feat: match saved places and followed hosts to bookable dates`

---

### Task 2: Saving, and telling once

**Files:**
- Modify: `app/Services/WishlistService.php`, the migration, `app/Models/User.php:270` (`follow()`), `app/Services/PlaceService.php:155` (`merge()`)
- Test: `tests/Feature/WishlistToldTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces, all on `WishlistService`:
  - `save(User $user, ?int $placeId = null, ?string $province = null): void` — does nothing for a non-joiner or a key `Provinces::label()` does not know; `firstOrCreate`; records current matches **of that one target** only when the row is new
  - `remove(User $user, ?int $placeId = null, ?string $province = null): void`
  - `saved(User $user, ?int $placeId = null, ?string $province = null): bool`
  - `tell(User $user, array $tripIds, ?string $mark = null): void` — `insertOrIgnore` a row per id; with `$mark` (`'emailed_at'` or `'seen_at'`) also set that column where it is null
  - `untold(User $user, Collection $trips): Collection` — the trips with no row
  - `unseen(User $user, array $tripIds): array` — the ids with no `seen_at`
  - `baseline(User $user, ?array $targets = null): void` — `tell()` the matches
  - `baselineFollows(): void` — `baseline()` every joiner who follows someone, in chunks
  - `movePlace(int $from, int $into): void` — moves saves; where a user already has `$into`, drops the old one

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    $this->joiner = wishJoiner();
    $this->wishlist = app(WishlistService::class);
});

function untoldIds(User $user): array
{
    $wishlist = app(WishlistService::class);

    return $wishlist->untold($user, $wishlist->matches($user))->pluck('id')->sort()->values()->all();
}

it('records what is already listed as told when saving, and only that', function () {
    $listed = wishTrip();
    $this->wishlist->save($this->joiner, $listed->place_id);
    $later = wishTrip(trip: ['place_id' => $listed->place_id]);

    expect(untoldIds($this->joiner))->toBe([$later->id]);
});

it('does not swallow a waiting date when the joiner then follows someone', function () {
    $listed = wishTrip();
    $this->wishlist->save($this->joiner, $listed->place_id);
    $waiting = wishTrip(trip: ['place_id' => $listed->place_id]);
    $theirs = wishTrip('cebu');

    $this->joiner->follow($theirs->host);

    expect(untoldIds($this->joiner))->toBe([$waiting->id]);
});

it('records existing follows when this ships', function () {
    $listed = wishTrip();
    $this->joiner->following()->attach($listed->host_id);

    $this->wishlist->baselineFollows();
    $later = wishTrip(trip: ['host_id' => $listed->host_id]);

    expect(untoldIds($this->joiner))->toBe([$later->id]);
});

it('counts a full date that gets a seat as new', function () {
    $trip = wishTrip(departure: ['capacity' => 1]);
    $booking = journeyBooking(['status' => 'confirmed'], $trip->departure);
    $this->wishlist->save($this->joiner, $trip->place_id);
    $booking->update(['status' => 'cancelled']);

    expect(untoldIds($this->joiner))->toBe([$trip->id]);
});

it('keeps one save however often it is tapped', function () {
    $this->wishlist->save($this->joiner, province: 'benguet');
    $this->wishlist->save($this->joiner, province: 'benguet');

    expect(WishlistPlace::count())->toBe(1)
        ->and($this->wishlist->saved($this->joiner, province: 'benguet'))->toBeTrue();

    $this->wishlist->remove($this->joiner, province: 'benguet');
    expect(WishlistPlace::count())->toBe(0);
});

it('saves nothing for a host, or for a province that is not one', function () {
    $this->wishlist->save(User::factory()->host()->create(), province: 'benguet');
    $this->wishlist->save($this->joiner, province: 'narnia');

    expect(WishlistPlace::count())->toBe(0);
});

it('moves a save when staff merge its place into another', function () {
    $from = Place::factory()->inProvince('benguet')->create(['added_at' => now()]);
    $into = Place::factory()->inProvince('benguet')->create();
    $this->wishlist->save($this->joiner, $from->id);
    $this->wishlist->save($this->joiner, $into->id);

    app(PlaceService::class)->merge($from, $into);

    expect(WishlistPlace::pluck('place_id')->all())->toBe([$into->id]);
});
```

- [ ] **Step 2: Run and watch them fail** — `php artisan test tests/Feature/WishlistToldTest.php`. Expected: FAIL, undefined method `save`.
- [ ] **Step 3: Implement the methods.** In `User::follow()`, call `baseline($this, ['hosts' => [$host->id]])` only when `syncWithoutDetaching` reports an attach and `isFor($this)`. In `merge()`, call `movePlace()` before `$from->delete()`. At the end of the migration's `up()`, call `app(WishlistService::class)->baselineFollows()`.
- [ ] **Step 4: Run** `php artisan test tests/Feature/WishlistToldTest.php tests/Feature/WishlistMatchTest.php tests/Feature/FollowTest.php tests/Feature/AdminPlacesTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat: save places and tell about each date once`

---

### Task 3: The save button, in its four places

**Files:**
- Create: `app/Livewire/SaveWish.php`, `resources/views/livewire/save-wish.blade.php`, `app/Listeners/SavePendingWish.php`
- Modify: `app/Services/WishlistService.php`, `resources/views/livewire/trips/show.blade.php` (below the hero, beside the host's own bar), `resources/views/livewire/joiner/map.blade.php` (end of the `panel-{{ $selected }}` block), `app/Livewire/Trips/Index.php` and `resources/views/livewire/trips/index.blade.php` (empty state)
- Test: `tests/Feature/WishlistButtonTest.php`

**Interfaces:**
- Consumes: `save`, `remove`, `saved`, `isFor`.
- Produces:
  - `hold(?int $placeId, ?string $province): void` — session key `wishlist.pending`
  - `claimPending(User $user): void` — pulls the key always; saves only for a joiner
  - `<livewire:save-wish :place-id="…" :province="…" label="…" :key="…" />`; all of `placeId`, `province`, `label`, `returnTo` are `#[Locked]`; default label `Tell me about new dates`; `returnTo` defaults to `Livewire::originalUrl()` as in `Premium\GoButton`; button has `dusk="save-wish"` and `aria-pressed`; saved text `On your wishlist`; renders an empty `div` for a host or admin
  - `SavePendingWish::handle(Illuminate\Auth\Events\Login $event): void` (found by event discovery; do not also register it)

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => $this->joiner = wishJoiner());

it('saves and removes with one tap', function () {
    $trip = wishTrip();

    Livewire::actingAs($this->joiner)->test(SaveWish::class, ['placeId' => $trip->place_id])
        ->assertSee('Tell me about new dates')
        ->call('toggle')->assertSee('On your wishlist')
        ->call('toggle')->assertSee('Tell me about new dates');

    expect(WishlistPlace::count())->toBe(0);
});

it('sends a guest to sign up and makes the save when they sign in', function () {
    $trip = wishTrip();

    Livewire::test(SaveWish::class, ['placeId' => $trip->place_id, 'returnTo' => route('trips.show', $trip)])
        ->call('toggle')->assertRedirect(route('register'));
    expect(session('url.intended'))->toBe(route('trips.show', $trip));

    Auth::login($this->joiner);

    expect(WishlistPlace::where('user_id', $this->joiner->id)->value('place_id'))->toBe($trip->place_id)
        ->and(session()->has('wishlist.pending'))->toBeFalse();
});

it('drops a held save when the guest turns out to be a host', function () {
    session()->put('wishlist.pending', ['place_id' => wishTrip()->place_id, 'province' => null]);

    Auth::login(User::factory()->host()->create());

    expect(WishlistPlace::count())->toBe(0)->and(session()->has('wishlist.pending'))->toBeFalse();
});

it('offers the button on the trip page to a guest or joiner, not to the host', function () {
    $trip = wishTrip();

    $this->get(route('trips.show', $trip))->assertSeeLivewire(SaveWish::class);
    $this->actingAs($this->joiner)->get(route('trips.show', $trip))->assertSeeLivewire(SaveWish::class);
    $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertDontSeeLivewire(SaveWish::class);
});

it('offers it in every province panel', function () {
    Livewire::actingAs($this->joiner)->test(App\Livewire\Joiner\Map::class)->call('select', 'benguet')
        ->assertSeeHtml('dusk="save-wish"')->assertSee('Tell me about trips here');
});

it('offers the province, or the first place the words match, when Explore finds nothing', function () {
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);

    Livewire::test(Index::class, ['province' => 'benguet'])->assertSee('Tell me about trips here');
    Livewire::test(Index::class)->set('search', 'pulag')->assertSee('Tell me about Mount Pulag');
    Livewire::test(Index::class)->set('search', 'zzzz')->assertDontSee('Tell me about');
});
```

- [ ] **Step 2: Run and watch them fail** — `php artisan test tests/Feature/WishlistButtonTest.php`. Expected: FAIL, `SaveWish` not found.
- [ ] **Step 3: Implement.** Placements:
  - Trip page: a bar under the hero, same classes as the host's bar, when the viewer is a guest or `isFor`. Line `Want other dates at {place name}?`, button for `$trip->place_id`.
  - Map panel: `:province="$selected"`, label `Tell me about trips here`, `:key="'wish-'.$selected"`.
  - Explore empty state, in both the invite branch and the "No trips match" branch: with a picked province, the province button (label `Tell me about trips here`, key by province). Otherwise, with a search, `Place::matching($this->search)->first()` passed to the view as `$wishPlace`, label `Tell me about {name}`, key by place id. Query it only when there are no trips.
- [ ] **Step 4: Run** `php artisan test tests/Feature/WishlistButtonTest.php tests/Feature/ExploreProvinceFilterTest.php tests/Feature/Auth`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat: add save buttons for places and provinces`

---

### Task 4: The list on Your trips

**Files:**
- Create: `app/Livewire/Joiner/Wishlist.php`, `resources/views/livewire/joiner/wishlist.blade.php`
- Modify: `app/Services/WishlistService.php`, `app/Livewire/Joiner/Dashboard.php` (`mount()`), `resources/views/livewire/joiner/dashboard.blade.php` (header link; section at the end of the left column), `tests/Feature/DashboardQueryBudgetTest.php`
- Test: `tests/Feature/WishlistListTest.php`

**Interfaces:**
- Consumes: `matches`, `targets`, `unseen`, `tell`, `wantsWishlistEmails`.
- Produces:
  - `offerings(Collection $trips): Illuminate\Support\Collection` — one per `trip_group_id` (or lone trip), soonest first: `['trip' => Trip (soonest), 'ids' => int[], 'dates' => int]`. Build on the grouping `Trip::collapseSchedules` uses.
  - `newCount(User $user): int` — offerings with any unseen id
  - `Dashboard::$wishNew` (`#[Locked] int`)

Behaviour:
- `<livewire:joiner.wishlist lazy />` inside `<div id="wishlist" class="scroll-mt-24">`, joiners only. Lazy so that it loads, and marks dates seen, only when scrolled into view. `placeholder()` returns a `div` with `min-h-[6rem]`.
- Header link `Your wishlist` (`dusk="my-wishlist"`, `href="#wishlist"`), styled like the passport link, with a `{n} new` badge when `wishNew > 0`.
- `mount()` keeps `#[Locked] public array $new` (the unseen ids), then `tell(..., 'seen_at')`.
- Root `dusk="wish-list"`. Heading `New for you`, one row per offering: title linking to the trip, then `place · date · host`, or `place · {n} dates · host`; date as `D j M Y`. A row in `$new` carries `New` with `dusk="wish-new"`.
- Heading `Your wishlist`: place name or province label, each with `Remove` (`remove(int $id)`, own rows only).
- Switch `Email me new dates` (`role="switch"`, `dusk="wish-emails"`, `toggleEmails()`, `forceFill`), shown when anything is saved or followed.
- Nothing saved and no one followed: `Save a place and we will tell you when there are dates you can book.` with links `Explore trips` and `Your Philippines`.
- Saved or followed, no match: `Nothing yet. We will tell you.`

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => $this->joiner = wishJoiner());

/** A save made before the trip was listed, so nothing is recorded as told. */
function wished(User $user, int $placeId): WishlistPlace
{
    return WishlistPlace::create(['user_id' => $user->id, 'place_id' => $placeId]);
}

it('lists soonest first, one row for dates published together', function () {
    $group = (string) Str::uuid();
    $later = wishTrip(trip: ['title' => 'Later Climb'], departure: ['starts_at' => now()->addMonths(3)]);
    foreach ([1, 2] as $weeks) {
        wishTrip(trip: ['title' => 'Soon Climb', 'trip_group_id' => $group, 'place_id' => $later->place_id], departure: ['starts_at' => now()->addWeeks($weeks)]);
    }
    wished($this->joiner, $later->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertSeeInOrder(['Soon Climb', '2 dates', 'Later Climb']);
});

it('counts only the dates that have a seat', function () {
    $group = (string) Str::uuid();
    $open = wishTrip(trip: ['trip_group_id' => $group]);
    $full = wishTrip(trip: ['trip_group_id' => $group, 'place_id' => $open->place_id], departure: ['capacity' => 1]);
    journeyBooking(['status' => 'confirmed'], $full->departure);
    wished($this->joiner, $open->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertDontSee('2 dates')->assertSee($open->title);
});

it('marks a date New for the whole visit and not on the next, and it is never emailed', function () {
    $trip = wishTrip();
    wished($this->joiner, $trip->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)
        ->assertSeeHtml('dusk="wish-new"')->call('$refresh')->assertSeeHtml('dusk="wish-new"');
    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertDontSeeHtml('dusk="wish-new"');

    $wishlist = app(WishlistService::class);
    expect($wishlist->untold($this->joiner, $wishlist->matches($this->joiner)))->toBeEmpty();
});

it('says what to do with nothing saved, and names a place that has no dates', function () {
    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertSee('Save a place and we will tell you when there are dates you can book.');

    wished($this->joiner, Place::factory()->create(['name' => 'Mount Fuji', 'country' => 'Japan'])->id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertSee('Mount Fuji')->assertSee('Nothing yet. We will tell you.');
});

it('removes only a save of their own', function () {
    $mine = wished($this->joiner, wishTrip()->place_id);
    $theirs = wished(wishJoiner(), wishTrip()->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->call('remove', $theirs->id)->call('remove', $mine->id);

    expect(WishlistPlace::pluck('id')->all())->toBe([$theirs->id]);
});

it('turns the alert emails off and on', function () {
    wished($this->joiner, wishTrip()->place_id);
    $page = Livewire::actingAs($this->joiner)->test(Wishlist::class)->call('toggleEmails');
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeFalse();

    $page->call('toggleEmails');
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeTrue();
});

it('counts what is new on Your trips', function () {
    wished($this->joiner, wishTrip()->place_id);

    Livewire::actingAs($this->joiner)->test(Dashboard::class)->assertSet('wishNew', 1)->assertSee('1 new');
});
```

- [ ] **Step 2: Run and watch them fail** — `php artisan test tests/Feature/WishlistListTest.php`. Expected: FAIL, `App\Livewire\Joiner\Wishlist` not found.
- [ ] **Step 3: Implement** the two service methods, the component, its view, the dashboard link and section.
- [ ] **Step 4: Run** `php artisan test tests/Feature/WishlistListTest.php tests/Feature/DashboardQueryBudgetTest.php tests/Feature/JoinerDashboardTest.php`. The budget test is expected to fail by the two queries `targets()` costs a joiner with nothing saved. Raise its ceiling from 17 to 19 with one comment line saying so; if it is over by more than two, find the cause instead.
- [ ] **Step 5: Run the same three again.** Expected: PASS.
- [ ] **Step 6: Commit** — `feat: list new dates for the wishlist on your trips`

---

### Task 5: The daily email, and turning it off

**Files:**
- Create: `app/Mail/WishlistMail.php`, `resources/views/emails/wishlist.blade.php`, `app/Console/Commands/SendWishlistAlerts.php`, `app/Http/Controllers/WishlistEmailController.php`, `resources/views/wishlist/emails.blade.php`
- Modify: `app/Services/WishlistService.php`, `routes/web.php` (above the root-level handle route), `routes/console.php`
- Test: `tests/Feature/WishlistEmailTest.php`

**Interfaces:**
- Consumes: `matches`, `untold`, `tell`, `offerings`.
- Produces:
  - `why(User $user, Trip $trip): string` — first that holds: `You saved {that place's name}` (main place or stop); `{Province label} is on your wishlist`; `You follow {host name}`
  - `offUrl(User $user): string` — `url(URL::signedRoute('wishlist.emails', ['user' => $user->id], absolute: false))`
  - `sendAlerts(): int` — emails sent
  - `WishlistMail(User $user, Collection $offerings)`, subject `New trip dates for you`
  - command `wishlist:alerts`, scheduled `->dailyAt('09:00')->timezone('Asia/Manila')`
  - `GET` and `POST /wishlist/emails/{user}`, both `signed:relative`, named `wishlist.emails` and `wishlist.emails.off`

`sendAlerts()` rules:
- Recipients: joiners, not suspended, with `wishlist_emails` true, who have a save or a follow.
- Skip anyone with an `emailed_at` since the start of today in Manila.
- Offerings are built from the untold matches only.
- `try` the send; on `Throwable`, `report()` it and go on without recording. Record with `tell(..., 'emailed_at')` after.

The email: `x-mail.layout`; for each offering the title linked to the trip page, then `place · date · host` as in Task 4, then `why()`; a `See your wishlist` button to `route('my.trips').'#wishlist'`; then `Turn off these emails` linking `offUrl()`.

The page (in `components.layouts.site`): heading `Stop wishlist emails`, one `POST` form (`@csrf`, action `request()->getRequestUri()`) with the button `Turn off these emails`. After the `POST`: `Emails are off. Your wishlist is still on Your trips.` `GET` changes nothing.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    Carbon::setTestNow('2026-12-20 01:00:00');
    Mail::fake();
    $this->joiner = wishJoiner();
});

afterEach(fn () => Carbon::setTestNow());

function savedFor(User $user, Trip $trip): void
{
    WishlistPlace::create(['user_id' => $user->id, 'place_id' => $trip->place_id]);
}

it('emails what is new once, with why and a link', function () {
    savedFor($this->joiner, $trip = wishTrip(trip: ['title' => 'Pulag Sunrise']));

    $this->artisan('wishlist:alerts')->assertSuccessful();
    Mail::assertSent(WishlistMail::class, function (WishlistMail $mail) use ($trip) {
        $html = $mail->render();

        return $mail->hasTo($this->joiner->email) && str_contains($html, 'Pulag Sunrise')
            && str_contains($html, 'You saved '.e($trip->place->name)) && str_contains($html, route('trips.show', $trip));
    });

    Carbon::setTestNow('2026-12-21 01:00:00');
    $this->artisan('wishlist:alerts');
    Mail::assertSentCount(1);
});

it('sends at most one email a day', function () {
    savedFor($this->joiner, $first = wishTrip());
    $this->artisan('wishlist:alerts');
    wishTrip(trip: ['place_id' => $first->place_id]);

    $this->artisan('wishlist:alerts');
    Mail::assertSentCount(1);

    Carbon::setTestNow('2026-12-21 01:00:00');
    $this->artisan('wishlist:alerts');
    Mail::assertSentCount(2);
});

it('writes to no one with emails off, nothing new, or the date already seen', function () {
    $trip = wishTrip();
    $off = wishJoiner();
    $off->forceFill(['wishlist_emails' => false])->save();
    savedFor($off, $trip);
    savedFor($this->joiner, $trip);
    app(WishlistService::class)->tell($this->joiner, [$trip->id], 'seen_at');
    wishJoiner();

    $this->artisan('wishlist:alerts');

    Mail::assertNothingSent();
});

it('records nothing for a failed send and still writes to the others', function () {
    $trip = wishTrip();
    $other = wishJoiner();
    savedFor($this->joiner, $trip);
    savedFor($other, $trip);
    $sent = Mockery::mock();
    $sent->shouldReceive('send')->once();
    Mail::shouldReceive('to')->twice()->andReturnUsing(fn (string $to) => $to === $this->joiner->email
        ? throw new RuntimeException('mail is down')
        : $sent);

    $this->artisan('wishlist:alerts')->assertSuccessful();

    expect(DB::table('wishlist_alerts')->pluck('user_id')->all())->toBe([$other->id]);
});

it('turns emails off from the link, without signing in and only with the button', function () {
    $url = app(WishlistService::class)->offUrl($this->joiner);

    $this->get($url)->assertOk()->assertSee('Turn off these emails');
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeTrue();

    $this->post($url)->assertOk()->assertSee('Emails are off.');
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeFalse();

    $this->get(parse_url($url, PHP_URL_PATH))->assertForbidden();
});

it('runs at 09:00 Manila', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'wishlist:alerts'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 9 * * *')
        ->and($event->timezone)->toBe('Asia/Manila');
});
```

- [ ] **Step 2: Run and watch them fail** — `php artisan test tests/Feature/WishlistEmailTest.php`. Expected: FAIL, command `wishlist:alerts` does not exist.
- [ ] **Step 3: Implement** the three service methods, mailable, command, controller, views, routes and schedule.
- [ ] **Step 4: Run** `php artisan test tests/Feature/WishlistEmailTest.php tests/Feature/HandleAndSlugTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat: email new wishlist dates once a day`

---

### Task 6: Privacy page and the phone flow

**Files:**
- Modify: `resources/views/legal/privacy.blade.php`
- Test: `tests/Browser/WishlistFlowTest.php`

- [ ] **Step 1: Add the two privacy lines** and set `updated="20 December 2026"`.
  - Under "What we keep": `<li><strong>Your wishlist.</strong> The places and provinces you save, which new trip dates we have told you about, and whether you want the alert emails.</li>`
  - Under "Why we use it": `<li>To tell you when there are new dates for somewhere you saved or from a host you follow, on the site and by email. Every alert email has a link to turn them off.</li>`
- [ ] **Step 2: Write the browser test** (`uses(DatabaseTruncation::class)`, as `PassportFlowTest`)

```php
it('saves a place from a trip page and finds it on Your trips, on a phone', function () {
    $joiner = wishJoiner();
    $trip = wishTrip(trip: ['title' => 'Pulag Sunrise']);

    $this->browse(function (Browser $browser) use ($joiner, $trip) {
        $browser->loginAs($joiner)->resize(375, 812)->visit('/t/'.$trip->slug)
            ->waitFor('@save-wish')->click('@save-wish')->waitForText('On your wishlist');
        expect($browser->script("return document.querySelector('[dusk=save-wish]').getBoundingClientRect().height")[0])->toBeGreaterThanOrEqual(44);
        $browser->screenshot('wishlist-trip');

        $browser->visit('/my-trips')->click('@my-wishlist')->waitFor('@wish-list')
            ->assertSeeIn('@wish-list', 'Pulag Sunrise')->assertPresent('@wish-new')
            ->screenshot('wishlist-list')
            ->click('@wish-emails')->waitFor("[dusk=wish-emails][aria-checked='false']");
        expect($browser->script('return document.documentElement.scrollWidth <= window.innerWidth')[0])->toBeTrue()
            ->and($joiner->fresh()->wantsWishlistEmails())->toBeFalse();
    });
});
```

- [ ] **Step 3: Build and run** `npm run build`, then `php artisan dusk tests/Browser/WishlistFlowTest.php tests/Browser/JoinerDashboardFlowTest.php` (server as in Global Constraints). Expected: PASS. Look at both screenshots.
- [ ] **Step 4: Run** `php artisan test tests/Feature/Wishlist*Test.php` and `vendor/bin/pint --dirty`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat: note the wishlist on the privacy page`

---

After the final review and its fixes: `git push origin master`. Tell the owner to run `php artisan migrate` locally and on the server, and that email needs the mail provider and the scheduler cron there.
