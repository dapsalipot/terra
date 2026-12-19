<?php

use App\Livewire\Host\Trips\Create;
use App\Models\HostProfile;
use App\Models\HostVerification;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Post;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\DuskTestCase;
use Tests\TestCase;

/*
 * Imports stay above every statement in this file, and Pint must not be allowed to reorder them
 * below one. `::class` is resolved against the import table as the file is parsed top to bottom,
 * so a `use Tests\DuskTestCase` sitting underneath this call leaves the name resolving to a
 * global `\DuskTestCase` that does not exist — and the whole suite refuses to boot.
 */
pest()->extend(DuskTestCase::class)
//  ->use(Illuminate\Foundation\Testing\DatabaseMigrations::class)
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        /*
         * No feature test may reach the network.
         *
         * The holiday lookup is the only outbound call in the app, and CACHE_STORE=array means it
         * would otherwise re-fetch on every single test — turning the suite slow, flaky and
         * dependent on a third party being up. Tests that care about holidays override this fake
         * with their own.
         */
        Http::preventStrayRequests();
        Http::fake([
            'date.nager.at/*' => Http::response([], 200),
        ]);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Places
|--------------------------------------------------------------------------
*/

/** A city or municipality of that province, called `$name` when given. */
function townIn(string $province = 'benguet', ?string $name = null): Municipality
{
    return Municipality::factory()->inProvince($province)->create($name === null ? [] : ['name' => $name]);
}

/*
|--------------------------------------------------------------------------
| The trip wizard
|--------------------------------------------------------------------------
|
| For any test that needs a trip made the way a host makes one, or the review step to poke at.
*/

/** A host with a profile, which is all the wizard asks of one. */
function newWizardHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'host'.Str::random(8)]);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    return $host;
}

/** The wizard on its review step with a valid form: one stop, a title, a price and `$dates` departures a week apart. */
function wizardAtReview(User $host, int $dates = 1): Testable
{
    $departures = collect(range(1, $dates))
        ->map(fn ($week) => ['starts_at' => now()->addWeeks($week)->toDateString(), 'ends_at' => '', 'capacity' => 9])
        ->all();

    return Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', Place::factory()->create()->id)
        ->call('next')
        ->set('title', 'Review Step Trip')
        ->set('price', '600')
        ->call('next')
        ->call('next')
        ->set('departures', $departures)
        ->call('next')
        ->call('next')
        ->assertSet('step', Create::LAST_STEP);
}

/** The wizard on its logistics step with one valid departure and one stop inside `$town`: a trip held to the town lock. */
function philippineWizard(Municipality $town): Testable
{
    return Livewire::actingAs(newWizardHost())->test(Create::class)
        ->call('addDestination', Place::factory()->inMunicipality($town)->create()->id)
        ->set('departures', [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 9]])
        ->call('goToStep', 4)
        ->assertSet('step', 4);
}

/** The wizard on step 1 with these stops, a title, a price and one valid departure: `next` and `publish` both run as they stand. */
function trailWizard(Place ...$stops): Testable
{
    $wizard = Livewire::actingAs(newWizardHost())->test(Create::class);

    foreach ($stops as $stop) {
        $wizard->call('addDestination', $stop->id);
    }

    return $wizard->set('title', 'Trail Trip')->set('price', '500')
        ->set('departures', [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 9]]);
}

/** Publish through the wizard as a new host, with `$set` applied on the review step. The trips it made, oldest first. */
function publishViaWizard(array $set = [], int $dates = 1): Collection
{
    $host = newWizardHost();
    $wizard = wizardAtReview($host, $dates);

    foreach ($set as $property => $value) {
        $wizard->set($property, $value);
    }

    $wizard->call('publish');

    return Trip::where('host_id', $host->id)->orderBy('id')->get();
}

/** Open a schedule's edit form as its host, apply `$set` and save. */
function saveTripEdit(Trip $trip, array $set = []): Testable
{
    $form = Livewire::actingAs($trip->host)->test(Create::class, ['trip' => $trip->fresh()]);

    foreach ($set as $property => $value) {
        $form->set($property, $value);
    }

    return $form->call('publish')->assertHasNoErrors();
}

/** A published trip with one open future date and an uploaded cover: what Discover can show. */
function discoverTrip(array $attributes = [], ?User $host = null): Trip
{
    $host ??= User::factory()->create(['role' => 'host', 'handle' => 'h'.Str::lower(Str::random(8))]);
    $host->hostProfile ?? HostProfile::factory()->for($host)->create();

    $trip = Trip::factory()->published()->create($attributes + ['host_id' => $host->id, 'cover_photo' => 'trips/'.Str::random(8).'.jpg']);
    TripDeparture::factory()->create(['trip_id' => $trip->id]);

    return $trip;
}

/** A wall post with one photo, about `$trip`, switched on for Discover. */
function discoverPost(Trip $trip, array $attributes = []): Post
{
    $post = Post::factory()->create($attributes + ['host_id' => $trip->host_id, 'trip_id' => $trip->id, 'in_discover' => true]);
    $post->images()->create(['path' => 'posts/'.Str::random(8).'.jpg', 'position' => 0]);

    return $post;
}

/*
|--------------------------------------------------------------------------
| The journey emails
|--------------------------------------------------------------------------
|
| A host, a trip and a booking with names and figures a test can read back out of an email.
*/

/** One open departure a week out of "Pulag Sunrise Trek", 1,500 a seat, by the host "Ridgeline Treks" (the same host on every call). */
function journeyDeparture(array $departure = [], array $trip = []): TripDeparture
{
    $host = User::firstWhere('email', 'ridgeline@example.com')
        ?? User::factory()->create(['role' => 'host', 'name' => 'Ridgeline Treks', 'email' => 'ridgeline@example.com']);
    $host->hostProfile ?? HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    $published = Trip::factory()->published()->create($trip + ['host_id' => $host->id, 'title' => 'Pulag Sunrise Trek', 'price' => 1500]);

    return TripDeparture::factory()->for($published)->create($departure + ['capacity' => 10, 'starts_at' => now()->addWeek()]);
}

/** A request from a guest, Maria Santos, for one seat that the host has not answered. */
function journeyBooking(array $booking = [], ?TripDeparture $departure = null): Reservation
{
    return Reservation::factory()->for($departure ?? journeyDeparture(), 'departure')->create($booking + [
        'joiner_id' => null, 'status' => 'pending', 'party_size' => 1,
        'contact_first_name' => 'Maria', 'contact_last_name' => 'Santos', 'contact_email' => 'maria@example.com',
    ]);
}

/** What RegistrationService::register() takes: Maria Santos, one seat, travelling herself, no account. */
function journeyRegistration(array $overrides = []): array
{
    return $overrides + [
        'party_size' => 1,
        'contact' => ['first_name' => 'Maria', 'middle_name' => null, 'last_name' => 'Santos', 'email' => 'maria@example.com', 'phone' => '09171234567'],
        'booker_is_traveling' => true,
        'participants' => [['first_name' => 'Maria', 'last_name' => 'Santos', 'birthday' => '1998-04-02', 'gender' => 'female']],
        'create_account' => false,
        'actor' => null,
    ];
}

/** A waiting check for a fresh host, with its two photos on the private disk. */
function waitingCheck(array $attrs = []): HostVerification
{
    $check = HostVerification::factory()->create($attrs);
    Storage::disk('local')->put($check->id_path, 'id');
    Storage::disk('local')->put($check->selfie_path, 'selfie');

    return $check;
}

function tripMapTown(string $province = 'benguet', string $name = 'Kabayan'): Municipality
{
    return Municipality::factory()->create(['province' => $province, 'name' => $name]);
}

/** A published, payable trip a week out, at a place in the town given (or at the place given). */
function tripMapTrip(Municipality|Place $at, array $trip = [], array $departure = [], string $category = 'hike'): Trip
{
    $place = $at instanceof Place ? $at : Place::factory()->inMunicipality($at)->create(['category' => $category]);

    $made = Trip::factory()->published()->create($trip + [
        'host_id' => User::factory()->host()->create()->id,
        'place_id' => $place->id,
    ]);

    TripDeparture::factory()->create($departure + ['trip_id' => $made->id, 'starts_at' => now()->addWeek(), 'status' => 'open']);

    return $made;
}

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
