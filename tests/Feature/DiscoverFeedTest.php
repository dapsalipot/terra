<?php

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDestination;
use App\Models\TripPhoto;
use App\Models\User;
use App\Support\DiscoverFeed;
use App\Support\Visibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @return list<string> */
function discoverKeys(array $screens): array
{
    return array_column($screens, 'key');
}

function discoverJoiner(): User
{
    return User::factory()->create(['role' => 'joiner']);
}

/** Books `$trip`'s one departure for `$joiner`. */
function discoverBook(User $joiner, Trip $trip, string $status = 'confirmed'): Reservation
{
    return Reservation::factory()->create([
        'trip_departure_id' => $trip->departures()->first()->id,
        'joiner_id' => $joiner->id,
        'status' => $status,
    ]);
}

it('keeps a post out unless it qualifies', function (Closure $spoil) {
    $trip = discoverTrip();
    $post = discoverPost($trip);
    expect(discoverKeys(DiscoverFeed::next(null)))->toContain('post-'.$post->id);

    $spoil($trip, $post);

    expect(discoverKeys(DiscoverFeed::next(null)))->not->toContain('post-'.$post->id);
})->with([
    'no photo' => [fn ($trip, $post) => $post->images()->delete()],
    'switch off' => [fn ($trip, $post) => $post->update(['in_discover' => false])],
    'no tag' => [fn ($trip, $post) => $post->update(['trip_id' => null])],
    'recap post' => [fn ($trip, $post) => $post->update(['type' => 'recap'])],
    'link-only trip' => [fn ($trip) => $trip->update(['visibility' => Visibility::LINK])],
    'followers-first window still open' => [fn ($trip) => $trip->update(['visibility' => Visibility::FOLLOWERS, 'public_at' => now()->addDay()])],
    'sold out' => [fn ($trip) => $trip->departures()->update(['status' => 'full'])],
    'already left' => [fn ($trip) => $trip->departures()->update(['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addDays(2)])],
    'draft trip' => [fn ($trip) => $trip->update(['status' => 'draft'])],
    'taken down trip' => [fn ($trip) => $trip->update(['status' => 'archived'])],
    'suspended host' => [fn ($trip) => $trip->host->update(['suspended_at' => now()])],
]);

it('keeps a trip photo screen out unless it qualifies', function (Closure $spoil) {
    $trip = discoverTrip();
    expect(discoverKeys(DiscoverFeed::next(null)))->toContain('trip-'.$trip->id);

    $spoil($trip);

    expect(discoverKeys(DiscoverFeed::next(null)))->not->toContain('trip-'.$trip->id);
})->with([
    'no uploaded photo, so only a stock one' => [fn ($trip) => $trip->update(['cover_photo' => null])],
    'link-only trip' => [fn ($trip) => $trip->update(['visibility' => Visibility::LINK])],
    'followers-first window still open' => [fn ($trip) => $trip->update(['visibility' => Visibility::FOLLOWERS, 'public_at' => now()->addDay()])],
    'sold out' => [fn ($trip) => $trip->departures()->update(['status' => 'full'])],
    'already left' => [fn ($trip) => $trip->departures()->update(['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addDays(2)])],
    'draft trip' => [fn ($trip) => $trip->update(['status' => 'draft'])],
    'taken down trip' => [fn ($trip) => $trip->update(['status' => 'archived'])],
    'suspended host' => [fn ($trip) => $trip->host->update(['suspended_at' => now()])],
]);

it('shows a followers-first trip to a follower, and to anyone once its window passes', function () {
    $trip = discoverTrip(['visibility' => Visibility::FOLLOWERS, 'public_at' => now()->addDay()]);
    $post = discoverPost($trip);
    $follower = discoverJoiner();
    $follower->follow($trip->host);
    $stranger = discoverJoiner();

    expect(discoverKeys(DiscoverFeed::next($follower)))->toBe(['post-'.$post->id])
        ->and(discoverKeys(DiscoverFeed::next($stranger)))->toBe([])
        ->and(discoverKeys(DiscoverFeed::next(null)))->toBe([]);

    $trip->update(['public_at' => now()->subMinute()]);

    expect(discoverKeys(DiscoverFeed::next(null)))->toBe(['post-'.$post->id]);
});

it('takes a trip with only gallery photos, cover first and gallery in order', function () {
    $coverless = discoverTrip(['cover_photo' => null]);
    TripPhoto::create(['trip_id' => $coverless->id, 'path' => 'trips/b.jpg', 'position' => 1]);
    TripPhoto::create(['trip_id' => $coverless->id, 'path' => 'trips/a.jpg', 'position' => 0]);
    $covered = discoverTrip(['cover_photo' => 'trips/cover.jpg']);
    TripPhoto::create(['trip_id' => $covered->id, 'path' => 'trips/g.jpg', 'position' => 0]);

    $screens = collect(DiscoverFeed::next(null))->keyBy('key');

    expect($screens['trip-'.$coverless->id]['photos'])->toBe([Storage::disk('public')->url('trips/a.jpg'), Storage::disk('public')->url('trips/b.jpg')])
        ->and($screens['trip-'.$covered->id]['photos'])->toBe([Storage::disk('public')->url('trips/cover.jpg'), Storage::disk('public')->url('trips/g.jpg')]);
});

it('puts posts before trip screens, and inside each, followed hosts, then new places, then the rest', function () {
    $joiner = discoverJoiner();
    $seenPlace = Place::factory()->create();
    discoverBook($joiner, discoverTrip(['place_id' => $seenPlace->id]));

    $followed = User::factory()->create(['role' => 'host', 'handle' => 'followed']);
    $joiner->follow($followed);

    $newPost = discoverPost(discoverTrip(), ['created_at' => now()->subDays(3)]);
    $restPost = discoverPost(discoverTrip(['place_id' => $seenPlace->id]), ['created_at' => now()->subDay()]);
    $followedPost = discoverPost(discoverTrip([], $followed), ['created_at' => now()->subDays(5)]);
    $newTrip = discoverTrip(['created_at' => now()->subDays(3)]);
    $restTrip = discoverTrip(['place_id' => $seenPlace->id, 'created_at' => now()->subDay()]);
    $followedTrip = discoverTrip(['created_at' => now()->subDays(5)], $followed);

    expect(discoverKeys(DiscoverFeed::next($joiner)))->toBe([
        'post-'.$followedPost->id, 'post-'.$newPost->id, 'post-'.$restPost->id,
        'trip-'.$followedTrip->id, 'trip-'.$newTrip->id, 'trip-'.$restTrip->id,
    ]);
});

it('judges new by place, not by province', function () {
    $joiner = discoverJoiner();
    [$a, $b] = [Place::factory()->inProvince('benguet')->create(), Place::factory()->inProvince('benguet')->create()];
    discoverBook($joiner, discoverTrip(['place_id' => $a->id]));

    $onlyA = discoverTrip(['place_id' => $a->id, 'created_at' => now()->subDays(3)]);
    $aThenB = discoverTrip(['place_id' => $a->id, 'created_at' => now()->subDays(2)]);
    TripDestination::create(['trip_id' => $aThenB->id, 'place_id' => $b->id, 'position' => 1]);
    $onlyB = discoverTrip(['place_id' => $b->id, 'created_at' => now()->subDay()]);

    expect(discoverKeys(DiscoverFeed::next($joiner)))->toBe(['trip-'.$onlyB->id, 'trip-'.$aThenB->id, 'trip-'.$onlyA->id]);
});

it('orders each group newest first and does not repeat a host while another has a screen', function () {
    $joiner = discoverJoiner();
    [$one, $two] = [User::factory()->create(['role' => 'host', 'handle' => 'one']), User::factory()->create(['role' => 'host', 'handle' => 'two'])];
    $joiner->follow($one);
    $joiner->follow($two);

    $a1 = discoverPost(discoverTrip([], $one), ['created_at' => now()->subDays(1)]);
    $a2 = discoverPost(discoverTrip([], $one), ['created_at' => now()->subDays(2)]);
    $a3 = discoverPost(discoverTrip([], $one), ['created_at' => now()->subDays(3)]);
    $b1 = discoverPost(discoverTrip([], $two), ['created_at' => now()->subDays(9)]);

    expect(discoverKeys(DiscoverFeed::next($joiner)))->toBe(['post-'.$a1->id, 'post-'.$b1->id, 'post-'.$a2->id, 'post-'.$a3->id]);
});

it('gives a guest posts, then trips, newest first, with hosts mixed', function () {
    [$hostA, $hostB, $hostC] = User::factory()->count(3)->create(['role' => 'host']);
    $p1 = discoverPost(discoverTrip([], $hostA), ['created_at' => now()->subDays(1)]);
    $p2 = discoverPost(discoverTrip([], $hostA), ['created_at' => now()->subDays(2)]);
    $p3 = discoverPost(discoverTrip([], $hostB), ['created_at' => now()->subDays(8)]);
    $t1 = discoverTrip(['created_at' => now()->subDays(1)], $hostC);
    $t2 = discoverTrip(['created_at' => now()->subDays(2)], $hostC);

    expect(discoverKeys(DiscoverFeed::next(null)))->toBe([
        'post-'.$p1->id, 'post-'.$p3->id, 'post-'.$p2->id, 'trip-'.$t1->id, 'trip-'.$t2->id,
    ]);
});

it('leaves out trips the viewer holds a booking on, in any of its dates', function () {
    $joiner = discoverJoiner();
    $group = (string) Str::uuid();
    $host = User::factory()->create(['role' => 'host', 'handle' => 'grouphost']);

    $booked = discoverTrip();
    $bookedPost = discoverPost($booked);
    $cancelled = discoverTrip();
    $dateOne = discoverTrip(['trip_group_id' => $group], $host);
    $dateTwo = discoverTrip(['trip_group_id' => $group], $host);
    $other = discoverTrip();

    discoverBook($joiner, $booked, 'pending');
    discoverBook($joiner, $cancelled, 'cancelled');
    discoverBook($joiner, $dateOne, 'confirmed');

    $keys = discoverKeys(DiscoverFeed::next($joiner));

    expect($keys)->not->toContain('post-'.$bookedPost->id)
        ->not->toContain('trip-'.$booked->id)
        ->not->toContain('trip-'.$dateOne->id)
        ->not->toContain('trip-'.$dateTwo->id)
        ->toContain('trip-'.$cancelled->id)
        ->toContain('trip-'.$other->id);
});

it('shows one screen for dates published together, with the soonest open date', function () {
    $group = (string) Str::uuid();
    $host = User::factory()->create(['role' => 'host', 'handle' => 'twodates']);
    $later = discoverTrip(['trip_group_id' => $group, 'cover_photo' => 'trips/later.jpg'], $host);
    $sooner = discoverTrip(['trip_group_id' => $group, 'cover_photo' => 'trips/sooner.jpg'], $host);
    $later->departures()->update(['starts_at' => now()->addWeeks(6), 'ends_at' => now()->addWeeks(6)->addDays(2)]);
    $sooner->departures()->update(['starts_at' => now()->addWeeks(2), 'ends_at' => now()->addWeeks(2)->addDays(2)]);

    $screens = DiscoverFeed::next(null);

    expect(discoverKeys($screens))->toBe(['trip-'.$sooner->id])
        ->and($screens[0]['photos'])->toBe([Storage::disk('public')->url('trips/sooner.jpg')])
        ->and($screens[0]['trip']['date'])->toBe(now()->addWeeks(2)->format('M j'));
});

it('drops a trip screen when a post already shows that trip or one of its dates', function () {
    $group = (string) Str::uuid();
    $host = User::factory()->create(['role' => 'host', 'handle' => 'postedhost']);
    $dateOne = discoverTrip(['trip_group_id' => $group], $host);
    $dateTwo = discoverTrip(['trip_group_id' => $group], $host);
    $post = discoverPost($dateTwo);

    expect(discoverKeys(DiscoverFeed::next(null)))->toBe(['post-'.$post->id]);
});

it('drops a post whose tagged date is full or past, and lets a sibling date appear as a photo screen', function () {
    $group = (string) Str::uuid();
    $host = User::factory()->create(['role' => 'host', 'handle' => 'siblinghost']);
    $tagged = discoverTrip(['trip_group_id' => $group], $host);
    $sibling = discoverTrip(['trip_group_id' => $group], $host);
    $post = discoverPost($tagged);

    $tagged->departures()->update(['status' => 'full']);

    expect(discoverKeys(DiscoverFeed::next(null)))->toBe(['trip-'.$sibling->id]);
});

it('does not show a trip a second time in a visit when its soonest date changes', function () {
    $group = (string) Str::uuid();
    $host = User::factory()->create(['role' => 'host', 'handle' => 'moving']);
    $sooner = discoverTrip(['trip_group_id' => $group], $host);
    $later = discoverTrip(['trip_group_id' => $group], $host);
    $sooner->departures()->update(['starts_at' => now()->addWeeks(2), 'ends_at' => now()->addWeeks(2)->addDays(2)]);
    $later->departures()->update(['starts_at' => now()->addWeeks(6), 'ends_at' => now()->addWeeks(6)->addDays(2)]);

    $first = DiscoverFeed::next(null, [], 1);
    expect(discoverKeys($first))->toBe(['trip-'.$sooner->id]);

    // the date that was shown fills during the visit, so the other date is now the soonest
    $sooner->departures()->update(['status' => 'full']);

    expect(DiscoverFeed::next(null, discoverKeys($first)))->toBe([]);
});

it('does not show a trip as a photo screen after a post about it was shown', function () {
    $group = (string) Str::uuid();
    $host = User::factory()->create(['role' => 'host', 'handle' => 'postedfirst']);
    $tagged = discoverTrip(['trip_group_id' => $group], $host);
    discoverTrip(['trip_group_id' => $group], $host);
    $post = discoverPost($tagged);

    $first = DiscoverFeed::next(null);
    expect(discoverKeys($first))->toBe(['post-'.$post->id]);

    // the post's date fills, so the post drops out and the other date would qualify as a photo screen
    $tagged->departures()->update(['status' => 'full']);

    expect(DiscoverFeed::next(null, discoverKeys($first)))->toBe([]);
});

it('leaves out a post whose host does not own the trip it is tagged to', function () {
    $trip = discoverTrip();
    $stranger = User::factory()->create(['role' => 'host', 'handle' => 'stranger']);
    $post = discoverPost($trip, ['host_id' => $stranger->id]);

    expect(discoverKeys(DiscoverFeed::next(null)))->not->toContain('post-'.$post->id);
});

it('treats every booking that holds a seat as a booking', function (string $status) {
    $joiner = discoverJoiner();
    $trip = discoverTrip();
    expect(discoverKeys(DiscoverFeed::next($joiner)))->toContain('trip-'.$trip->id);

    discoverBook($joiner, $trip, $status);

    expect(discoverKeys(DiscoverFeed::next($joiner)))->not->toContain('trip-'.$trip->id);
})->with(['pending', 'awaiting_payment', 'payment_submitted', 'confirmed']);

it('hands out batches with no repeats and ends cleanly', function () {
    $joiner = discoverJoiner();
    $posts = collect(range(1, 5))->map(fn ($n) => discoverPost(discoverTrip(), ['created_at' => now()->subDays($n)]));

    $first = DiscoverFeed::next($joiner, [], 2);
    $second = DiscoverFeed::next($joiner, discoverKeys($first), 2);
    $seen = [...discoverKeys($first), ...discoverKeys($second)];
    $third = DiscoverFeed::next($joiner, $seen, 2);

    expect($first)->toHaveCount(2)->and($second)->toHaveCount(2)->and($third)->toHaveCount(1)
        ->and(array_unique([...$seen, ...discoverKeys($third)]))->toHaveCount(5)
        ->and(DiscoverFeed::next($joiner, [...$seen, ...discoverKeys($third)], 2))->toBe([]);
});

it('shapes a post screen and a trip screen', function () {
    $host = User::factory()->create(['role' => 'host', 'handle' => 'shapehost', 'name' => 'Shape Host']);
    HostProfile::factory()->for($host)->create(['rating' => 4.7, 'currency' => 'PHP']);
    $place = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $trip = discoverTrip(['place_id' => $place->id, 'title' => 'Pulag Sunrise Climb', 'price' => 2500], $host);
    $trip->departures()->update(['starts_at' => now()->addWeeks(3), 'ends_at' => now()->addWeeks(3)->addDays(2)]);
    $post = discoverPost($trip, ['body' => 'Sea of clouds']);
    $plainHost = User::factory()->create(['role' => 'host', 'handle' => null]);
    HostProfile::factory()->for($plainHost)->create(['rating' => null]);
    $other = discoverTrip(['title' => 'Plain Trip'], $plainHost);

    Review::factory()->create(['reviewable_type' => User::class, 'reviewable_id' => $host->id, 'body' => 'Great host']);
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $trip->id, 'body' => 'Great trip']);
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $trip->id, 'body' => null]);

    $screens = collect(DiscoverFeed::next(null))->keyBy('key');
    $shown = $screens['post-'.$post->id];
    $plain = $screens['trip-'.$other->id];

    expect($shown)->toMatchArray([
        'kind' => 'post',
        'words' => 'Sea of clouds',
        'photos' => [Storage::disk('public')->url($post->images->first()->path)],
        'rating' => '4.7',
        'reviews' => 2,
    ])
        ->and($shown['host'])->toBe(['id' => $host->id, 'name' => 'Shape Host', 'initials' => $host->initials, 'avatar' => null, 'url' => route('hosts.show', $host)])
        ->and($shown['trip'])->toBe([
            'title' => 'Pulag Sunrise Climb', 'place' => 'Mount Pulag, '.$place->provinceLabel(), 'date' => now()->addWeeks(3)->format('M j'),
            'price' => 'PHP 2,500', 'show' => route('trips.show', $trip), 'join' => route('trips.join', $trip),
        ]);

    expect($plain)->toMatchArray(['kind' => 'trip', 'words' => 'Plain Trip', 'rating' => null, 'reviews' => 0])
        ->and($plain['host']['url'])->toBeNull();
});

it('says where a screen is by its town before its province, reading the towns of a batch once', function () {
    $trips = collect(['Mt. Ulap' => 'Itogon', 'Mt. Ugo' => 'Kabayan', 'Mt. Pulag' => 'Bokod'])->map(
        fn ($town, $name) => discoverTrip(['place_id' => Place::factory()->inMunicipality(townIn('benguet', $town))->create(['name' => $name])->id]),
    )->values();

    DB::enableQueryLog();
    $screens = collect(DiscoverFeed::next(null))->keyBy('key');

    expect($screens['trip-'.$trips[0]->id]['trip']['place'])->toBe('Mt. Ulap, Itogon, Benguet')
        ->and($screens['trip-'.$trips[1]->id]['trip']['place'])->toBe('Mt. Ugo, Kabayan, Benguet')
        ->and($screens['trip-'.$trips[2]->id]['trip']['place'])->toBe('Mt. Pulag, Bokod, Benguet')
        ->and(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "municipalities"'))->count())->toBe(1);
});

it('says where a post screen is by its town too', function () {
    $trip = discoverTrip(['place_id' => Place::factory()->inMunicipality(townIn('benguet', 'Kabayan'))->create(['name' => 'Mt. Ugo'])->id]);
    $post = discoverPost($trip);

    expect(collect(DiscoverFeed::next(null))->keyBy('key')['post-'.$post->id]['trip']['place'])->toBe('Mt. Ugo, Kabayan, Benguet');
});
