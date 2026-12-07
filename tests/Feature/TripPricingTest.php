<?php

use App\Livewire\Host\Trips\Create;
use App\Livewire\Trips\Show;
use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripDraft;
use App\Models\TripPriceTier;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

function pricingHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'host'.Str::random(8)]);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    return $host;
}

/** Publish one schedule with the given price settings. The trip runs three months from now. */
function publishPriced(User $host, Place $place, array $set, string $title = 'Priced Trip'): Trip
{
    $test = Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->call('next')
        ->set('title', $title);

    foreach ($set as $key => $value) {
        $test->set($key, $value);
    }

    $test->call('next')->call('next')
        ->set('departures', [['starts_at' => now()->addMonths(3)->toDateString(), 'ends_at' => '', 'capacity' => 10]])
        ->call('next')
        ->call('publish');

    return Trip::where('title', $title)->sole();
}

/** How many days before the trip publishPriced makes a date falls, as the form's price windows hold it. */
function daysToTrip(Carbon $date): string
{
    return (string) (int) round($date->copy()->startOfDay()->diffInDays(now()->addMonths(3)->startOfDay()));
}

it('charges the window that covers today', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [
            ['label' => 'Early bird', 'amount' => '2000', 'from_days' => '', 'until_days' => daysToTrip(now()->addWeek())],
            ['label' => 'Regular', 'amount' => '2500', 'from_days' => '', 'until_days' => ''],
        ],
    ]);

    expect($trip->priceTiers)->toHaveCount(2)
        ->and($trip->currentTier()->label)->toBe('Early bird')
        ->and($trip->current_price)->toBe(2000.0)
        ->and($trip->nextTier()->label)->toBe('Regular');
});

it('moves to the next window on its own once the early rate expires', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [
            ['label' => 'Early bird', 'amount' => '2000', 'from_days' => '', 'until_days' => daysToTrip(now()->addWeek())],
            ['label' => 'Regular', 'amount' => '2500', 'from_days' => '', 'until_days' => ''],
        ],
    ]);

    expect($trip->current_price)->toBe(2000.0);

    // nobody edits anything — the calendar does the work
    $this->travel(2)->weeks();

    expect($trip->fresh()->current_price)->toBe(2500.0)
        ->and($trip->fresh()->currentTier()->label)->toBe('Regular');
});

it('falls back to the flat price when no window covers today', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [
            ['label' => 'Flash sale', 'amount' => '1500',
                'from_days' => daysToTrip(now()->addMonth()), 'until_days' => daysToTrip(now()->addMonth()->addDays(3))],
        ],
    ]);

    expect($trip->currentTier())->toBeNull()
        ->and($trip->current_price)->toBe(2500.0);
});

it('has no tiers at all when the host does not add any', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, ['price' => '2500']);

    expect($trip->priceTiers)->toBeEmpty()
        ->and($trip->current_price)->toBe(2500.0)
        ->and($trip->takesDeposit())->toBeFalse()
        ->and($trip->payable_now)->toBe(2500.0);
});

it('takes a down payment and leaves the balance owing', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, ['price' => '2500', 'deposit' => '500']);

    expect((float) $trip->deposit_amount)->toBe(500.0)
        ->and($trip->takesDeposit())->toBeTrue()
        ->and($trip->payable_now)->toBe(500.0)
        ->and($trip->current_price - $trip->payable_now)->toBe(2000.0);
});

it('refuses a down payment larger than the price', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->set('title', 'Too Much')
        ->call('goToStep', 5)
        ->set('price', '2000')
        ->set('deposit', '3000')
        ->call('next')
        ->assertHasErrors(['deposit'])
        ->assertSet('step', 5);
});

it('refuses a window that ends before it starts', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->set('title', 'Backwards')
        ->call('goToStep', 5)
        ->set('price', '2000')
        ->set('priceTiers', [[
            'label' => 'Nonsense', 'amount' => '1000',
            // counted back from the trip: it starts 10 days out and cannot end 20 days out
            'from_days' => '10',
            'until_days' => '20',
        ]])
        ->call('next')
        ->assertHasErrors(['priceTiers.0.until_days'])
        ->assertSet('step', 5);
});

it('wants whole days, not more than a year, for a window', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $wizard = Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->set('title', 'Odd Days')
        ->call('goToStep', 5)
        ->set('price', '2000');

    foreach (['from_days' => ['soon', '-1', '366', '2.5'], 'until_days' => ['soon', '-1', '366', '2.5']] as $field => $bad) {
        foreach ($bad as $value) {
            $wizard->set('priceTiers', [['label' => 'Early bird', 'amount' => '1500', 'from_days' => '', 'until_days' => '', $field => $value]])
                ->call('next')
                ->assertHasErrors(["priceTiers.0.{$field}"]);
        }
    }
});

it('gives each schedule its own windows and deposit', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    // two dates published together
    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->call('next')
        ->set('title', 'Two Dates')
        ->set('price', '2500')
        ->set('deposit', '500')
        ->set('priceTiers', [['label' => 'Early bird', 'amount' => '2000', 'from_days' => '', 'until_days' => '10']])
        ->call('next')->call('next')
        ->set('departures', [
            ['starts_at' => now()->addMonth()->toDateString(), 'ends_at' => '', 'capacity' => 10],
            ['starts_at' => now()->addMonths(6)->toDateString(), 'ends_at' => '', 'capacity' => 10],
        ])
        ->call('next')
        ->call('publish');

    $trips = Trip::where('title', 'Two Dates')->orderBy('id')->get();

    // both start identical, but the rows are separate so one can be changed alone
    expect($trips)->toHaveCount(2)
        ->and($trips[0]->current_price)->toBe(2000.0)
        ->and($trips[1]->current_price)->toBe(2000.0)
        ->and($trips[0]->priceTiers->pluck('id')->intersect($trips[1]->priceTiers->pluck('id')))->toBeEmpty()
        // "10 days before" is counted from each trip's own day: the same count, not the same date
        ->and($trips[0]->priceTiers->first()->ends_at->toDateString())->toBe(now()->addMonth()->subDays(10)->toDateString())
        ->and($trips[1]->priceTiers->first()->ends_at->toDateString())->toBe(now()->addMonths(6)->subDays(10)->toDateString());

    // drop the far date's early-bird rate; the near one keeps its own
    Livewire::actingAs($host)->test(Create::class, ['trip' => $trips[1]])
        ->call('next')
        ->set('priceTiers', [])
        ->set('deposit', '')
        ->call('next')->call('next')->call('next')
        ->call('publish');

    expect($trips[1]->fresh()->priceTiers)->toBeEmpty()
        ->and($trips[1]->fresh()->current_price)->toBe(2500.0)
        ->and($trips[1]->fresh()->takesDeposit())->toBeFalse()
        ->and($trips[0]->fresh()->current_price)->toBe(2000.0)
        ->and($trips[0]->fresh()->takesDeposit())->toBeTrue();
});

it('shows the live rate and what is owed on the trip page', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'deposit' => '500',
        'priceTiers' => [
            ['label' => 'Early bird', 'amount' => '2000', 'from_days' => '', 'until_days' => daysToTrip(now()->addWeek())],
            ['label' => 'Regular', 'amount' => '2500', 'from_days' => '', 'until_days' => ''],
        ],
    ]);

    Livewire::test(Show::class, ['trip' => $trip])
        ->assertSee('2,000')                    // the live rate, not the flat price
        ->assertSee('Early bird')
        ->assertSee('then PHP 2,500')           // and what it becomes
        ->assertSee('to reserve, rest on the day');
});

it('lets a window that names no start pick up the day after the one before it ended', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [
            ['label' => 'Early bird', 'amount' => '2000', 'from_days' => '', 'until_days' => '30'],
            ['label' => 'Regular', 'amount' => '2500', 'from_days' => '', 'until_days' => '7'],
            ['label' => 'Last minute', 'amount' => '2800', 'from_days' => '', 'until_days' => ''],
        ],
    ]);
    $day = $trip->departure->starts_at;
    [$early, $regular, $last] = $trip->priceTiers->all();

    expect($early->starts_at)->toBeNull()
        ->and($early->ends_at->toDateString())->toBe($day->copy()->subDays(30)->toDateString())
        ->and($regular->starts_at->toDateString())->toBe($day->copy()->subDays(29)->toDateString())
        ->and($regular->ends_at->toDateString())->toBe($day->copy()->subDays(7)->toDateString())
        ->and($last->starts_at->toDateString())->toBe($day->copy()->subDays(6)->toDateString())
        ->and($last->ends_at)->toBeNull();
});

it('leaves a window open at the start rather than invent one that would end before it begins', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [
            ['label' => 'Early bird', 'amount' => '2000', 'from_days' => '', 'until_days' => '21'],
            // ends 30 days out, after the one before it ended at 21: the day after 21 days out is already past its end
            ['label' => 'Odd', 'amount' => '2100', 'from_days' => '', 'until_days' => '30'],
        ],
    ]);

    expect($trip->priceTiers->last()->starts_at)->toBeNull();
});

it('keeps a start the host wrote down', function () {
    $host = pricingHost();
    $place = Place::factory()->create();

    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [
            ['label' => 'Early bird', 'amount' => '2000', 'from_days' => '90', 'until_days' => '30'],
            ['label' => 'Regular', 'amount' => '2500', 'from_days' => '14', 'until_days' => ''],
        ],
    ]);
    $day = $trip->departure->starts_at;

    expect($trip->priceTiers[0]->starts_at->toDateString())->toBe($day->copy()->subDays(90)->toDateString())
        ->and($trip->priceTiers[1]->starts_at->toDateString())->toBe($day->copy()->subDays(14)->toDateString());
});

it('opens a trip with its windows counted back from its own day', function () {
    $host = pricingHost();
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 2500]);
    $departure = TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addDays(100)->startOfDay(), 'capacity' => 10]);
    TripPriceTier::create(['trip_id' => $trip->id, 'label' => 'Early bird', 'amount' => 2000, 'starts_at' => $departure->starts_at->copy()->subDays(90), 'ends_at' => $departure->starts_at->copy()->subDays(40), 'position' => 0]);
    TripPriceTier::create(['trip_id' => $trip->id, 'label' => 'Regular', 'amount' => 2500, 'starts_at' => null, 'ends_at' => null, 'position' => 1]);

    // however they were saved, a window reads back as the count a host would have typed
    Livewire::actingAs($host)->test(Create::class, ['trip' => $trip])
        ->assertSet('priceTiers.0.from_days', '90')
        ->assertSet('priceTiers.0.until_days', '40')
        ->assertSet('priceTiers.1.from_days', '')
        ->assertSet('priceTiers.1.until_days', '');

    Livewire::actingAs($host)->test(Create::class, ['from' => $trip])
        ->assertSet('priceTiers.0.until_days', '40');
});

it('saves a trip as it was opened, windows included', function () {
    $host = pricingHost();
    $place = Place::factory()->create();
    $trip = publishPriced($host, $place, [
        'price' => '2500',
        'priceTiers' => [['label' => 'Early bird', 'amount' => '2000', 'from_days' => '90', 'until_days' => '40']],
    ]);
    $before = $trip->priceTiers->first();

    Livewire::actingAs($host)->test(Create::class, ['trip' => $trip])
        ->call('next')->call('next')->call('next')->call('next')
        ->call('publish');

    $after = $trip->fresh()->priceTiers->first();

    expect($after->starts_at->toDateString())->toBe($before->starts_at->toDateString())
        ->and($after->ends_at->toDateString())->toBe($before->ends_at->toDateString());
});

it('reads the windows of a draft from when they were typed as dates', function () {
    $host = pricingHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 2, 'payload' => [
        'title' => 'Old draft', 'price' => '2500',
        'departures' => [['starts_at' => now()->addDays(60)->toDateString(), 'ends_at' => '', 'capacity' => 10]],
        'priceTiers' => [['label' => 'Early bird', 'amount' => '2000', 'starts_at' => '', 'ends_at' => now()->addDays(20)->toDateString()]],
    ]]);

    // counted back from the first date the draft has: 60 days out, and the window ended 20 days out
    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('priceTiers.0.from_days', '')
        ->assertSet('priceTiers.0.until_days', '40');

    TripDraft::where('host_id', $host->id)->update(['payload' => [
        'title' => 'Old draft', 'price' => '2500',
        'priceTiers' => [['label' => 'Early bird', 'amount' => '2000', 'starts_at' => '', 'ends_at' => now()->addDays(20)->toDateString()]],
    ]]);

    // no date yet, nothing to count from: the window stays open and the host sets it
    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('priceTiers.0.until_days', '');
});
