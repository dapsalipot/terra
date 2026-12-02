<?php

use App\Livewire\Hosts\Show;
use App\Models\HostProfile;
use App\Models\Post;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function postBoxHost(string $handle = 'postbox'): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => $handle]);
    HostProfile::factory()->for($host)->create();

    return $host;
}

/** A published trip with one departure, open and in the future unless told otherwise. */
function postBoxTrip(User $host, bool $linkOnly = false, array $departure = [], array $trip = []): Trip
{
    $factory = Trip::factory()->published();
    $trip = $factory->when($linkOnly, fn ($f) => $f->linkOnly())->create(['host_id' => $host->id] + $trip);
    TripDeparture::factory()->create(['trip_id' => $trip->id] + $departure);

    return $trip;
}

/** Opens the host's wall, fills the post box and posts. `$set` overrides what goes in. */
function postBoxSubmit(User $host, ?Trip $trip, array $set = []): Testable
{
    return Livewire::actingAs($host)->test(Show::class, ['user' => $host])
        ->set('postBody', 'Sea of clouds')
        ->set('postImages', array_key_exists('postImages', $set) ? $set['postImages'] : [UploadedFile::fake()->image('a.jpg')])
        ->set('postTripId', array_key_exists('postTripId', $set) ? $set['postTripId'] : $trip?->id)
        ->set('postInDiscover', $set['postInDiscover'] ?? true)
        ->call('publishPost');
}

it('shows a tagged photo post in Discover when the switch is on', function () {
    Storage::fake('public');
    $host = postBoxHost();
    $trip = postBoxTrip($host);

    postBoxSubmit($host, $trip)->assertHasNoErrors();

    expect(Post::latest('id')->first())->trip_id->toBe($trip->id)->in_discover->toBeTrue();
});

it('keeps a post out of Discover', function (array $set, bool $tagged) {
    Storage::fake('public');
    $host = postBoxHost();
    $trip = postBoxTrip($host, linkOnly: $set['link'] ?? false);

    postBoxSubmit($host, $trip, $set)->assertHasNoErrors();

    $post = Post::latest('id')->first();
    expect($post->in_discover)->toBeFalse()
        ->and($post->trip_id !== null)->toBe($tagged);
})->with([
    'switch off' => [['postInDiscover' => false], true],
    'no photo' => [['postImages' => []], true],
    'no trip' => [['postTripId' => null], false],
    'link-only trip' => [['link' => true], true],
]);

it("rejects another host's trip, a draft and a trip with nothing open", function () {
    Storage::fake('public');
    $host = postBoxHost();
    $other = postBoxHost('other');

    $bad = [
        'another host' => postBoxTrip($other),
        'a draft' => postBoxTrip($host, trip: ['status' => 'draft']),
        'a full date' => postBoxTrip($host, departure: ['status' => 'full']),
        'a date that has passed' => postBoxTrip($host, departure: ['starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addDays(2)]),
    ];

    foreach ($bad as $why => $trip) {
        postBoxSubmit($host, $trip)->assertHasErrors('postTripId');
    }

    expect(Post::count())->toBe(0);
});

it("offers only this host's open trips, soonest first", function () {
    $host = postBoxHost();
    $later = postBoxTrip($host, departure: ['starts_at' => now()->addWeeks(6), 'ends_at' => now()->addWeeks(6)->addDays(2)]);
    $sooner = postBoxTrip($host, departure: ['starts_at' => now()->addWeeks(2), 'ends_at' => now()->addWeeks(2)->addDays(2)]);
    postBoxTrip($host, trip: ['status' => 'draft']);
    postBoxTrip(postBoxHost('other'));

    $offered = Livewire::actingAs($host)->test(Show::class, ['user' => $host])->instance()->taggableTrips;

    expect($offered->modelKeys())->toBe([$sooner->id, $later->id]);
});

it('leaves a plain post, and any post made before this, out of Discover', function () {
    Storage::fake('public');
    $host = postBoxHost();

    expect(Post::factory()->create()->fresh()->in_discover)->toBeFalse();

    postBoxSubmit($host, null, ['postImages' => []])->assertHasNoErrors();

    expect(Post::latest('id')->first())->trip_id->toBeNull()->in_discover->toBeFalse();
});

it('hides the switch without a photo, and says why for a link-only trip', function () {
    Storage::fake('public');
    $host = postBoxHost();
    $listed = postBoxTrip($host);
    $private = postBoxTrip($host, linkOnly: true);

    $box = Livewire::actingAs($host)->test(Show::class, ['user' => $host])->call('setTab', 'wall');

    $box->set('postTripId', $listed->id)->assertDontSee('Show in Discover')
        ->set('postImages', [UploadedFile::fake()->image('a.jpg')])->assertSee('Show in Discover');

    $box->set('postTripId', $private->id)->assertSee('Link-only trips stay out of Discover.')->assertDontSee('Show in Discover');
});

it('takes the "No trip" choice as no trip', function () {
    $host = postBoxHost();
    postBoxTrip($host);

    // the select sends an empty string for "No trip"
    Livewire::actingAs($host)->test(Show::class, ['user' => $host])
        ->set('postTripId', '')
        ->assertSet('postTripId', null)
        ->assertHasNoErrors();
});
