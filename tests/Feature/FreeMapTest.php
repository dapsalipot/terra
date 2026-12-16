<?php

use App\Livewire\Joiner\Map;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\VisitedProvinces;
use Livewire\Livewire;

/** A finished, confirmed booking: a new trip in the province (or at `$place`) that left `$daysAgo` days ago. */
function freeMapTrip(User $traveler, string $province, string $title, int $daysAgo, ?Place $place = null): Reservation
{
    $trip = Trip::factory()->create(['title' => $title, 'place_id' => $place?->id ?? Place::factory()->inProvince($province)]);
    $departure = TripDeparture::factory()->for($trip)->create(['starts_at' => now()->subDays($daysAgo), 'ends_at' => now()->subDays($daysAgo)]);

    return Reservation::factory()->confirmed()->create(['trip_departure_id' => $departure->id, 'joiner_id' => $traveler->id]);
}

beforeEach(function () {
    config(['joinr.premium_email' => 'premium@example.test']);
    $this->joiner = User::factory()->create(['role' => 'joiner']);
    $this->latest = freeMapTrip($this->joiner, 'surigao-del-norte', 'Cloud Nine Weekend', 2);
    foreach ([
        ['aklan', 'Boracay Break', 3], ['cebu', 'Moalboal Run', 4], ['benguet', 'Old Pulag Dawn', 20],
        ['aklan', 'Old Ariel Point', 25], ['palawan', 'Old Nido Hop', 40], ['albay', 'Old Mayon Walk', 50],
    ] as [$province, $title, $daysAgo]) {
        freeMapTrip($this->joiner, $province, $title, $daysAgo);
    }
});

it('fills only the latest three trips and veils what only older trips reached', function () {
    $map = VisitedProvinces::mapFor($this->joiner);

    expect($map['counts'])->toEqual(['surigao-del-norte' => 1, 'aklan' => 1, 'cebu' => 1])
        ->and($map['veiled'])->toEqualCanonicalizing(['benguet', 'palawan', 'albay'])
        ->and($map['earlier'])->toEqual(['aklan' => 1])
        ->and($map['total'])->toBe(6)
        ->and(VisitedProvinces::for($this->joiner))->toHaveCount(6); // My trips keeps the whole count
});

it('shows everything with Premium, or with three trips or fewer', function () {
    $this->joiner->turnPremiumOn();
    expect(VisitedProvinces::mapFor($this->joiner))->toMatchArray(['veiled' => [], 'only' => null, 'total' => 6]);

    $new = User::factory()->create(['role' => 'joiner']);
    foreach (['benguet', 'palawan', 'albay'] as $i => $province) {
        freeMapTrip($new, $province, "Trip $i", 30 + $i);
    }
    expect(VisitedProvinces::mapFor($new))->toMatchArray(['veiled' => [], 'only' => null, 'total' => 3]);
});

it('spends the three on different Philippine trips', function () {
    freeMapTrip($this->joiner, '', 'Kyoto Walk', 1, Place::factory()->create(['country' => 'Japan']));
    Reservation::factory()->confirmed()->create([ // the same trip, booked again
        'trip_departure_id' => $this->latest->trip_departure_id, 'joiner_id' => $this->joiner->id,
    ]);

    expect(array_keys(VisitedProvinces::mapFor($this->joiner)['counts']))
        ->toEqualCanonicalizing(['surigao-del-norte', 'aklan', 'cebu']);
});

it('never sends a free joiner the older trips', function () {
    $page = $this->actingAs($this->joiner)->get(route('my.map'))->assertOk();
    foreach (['Old Pulag Dawn', 'Old Ariel Point', 'Old Nido Hop', 'Old Mayon Walk'] as $title) {
        $page->assertDontSee($title);
    }

    Livewire::actingAs($this->joiner)->test(Map::class)
        ->call('select', 'benguet')->assertSee('From an earlier trip.')->assertDontSee('Old Pulag Dawn')
        ->call('select', 'aklan')->assertSee('Boracay Break')->assertSee('1 earlier trip with Premium')->assertDontSee('Old Ariel Point');
});

it('says what is veiled on the map page', function () {
    $page = $this->actingAs($this->joiner)->get(route('my.map'))
        ->assertSeeText('6 of 82 provinces unlocked, 3 from earlier trips')
        ->assertSee('aria-label="Benguet, from an earlier trip"', false)
        ->assertSee('Striped provinces are from earlier trips. Premium shows them all.');

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.$page->getContent());
    $row = (new DOMXPath($dom))->query("//li[@data-list-province='benguet']")->item(0);
    expect(preg_replace('/\s+/', ' ', trim($row->textContent)))->toBe('Benguet Earlier trip');
});
