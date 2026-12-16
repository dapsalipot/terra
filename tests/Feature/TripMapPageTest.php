<?php

use App\Models\User;
use App\Support\Handles;
use App\Support\Provinces;

it('shows the count, the lit province and its towns to a guest', function () {
    $one = tripMapTrip(tripMapTown('benguet', 'Atok'), ['title' => 'Atok sunrise']);
    tripMapTrip(tripMapTown('benguet', 'Kabayan'), ['title' => 'Pulag overnight']);

    $this->get('/map')->assertOk()
        ->assertSeeText('2 open trips on the map')
        ->assertSee('aria-label="Benguet, 2 open trips"', false)
        ->assertSeeText('Atok')->assertSeeText('Kabayan')
        ->assertSeeText('Atok sunrise')->assertSeeText('Pulag overnight')
        ->assertSee(route('trips.show', $one));
});

it('narrows everything to a category', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'), ['title' => 'Pulag overnight'], category: 'hike');
    tripMapTrip(tripMapTown('la-union', 'San Juan'), ['title' => 'Surf weekend'], category: 'beach');

    $this->get('/map?category=beach')->assertOk()
        ->assertSeeText('Surf weekend')->assertDontSeeText('Pulag overnight')
        ->assertSee('aria-label="Benguet, no open trips"', false);
});

it('says so when there is nothing to show', function (string $query, bool $seeded) {
    if ($seeded) {
        tripMapTrip(tripMapTown());
    }

    $this->get('/map'.$query)->assertOk()->assertSeeText('No open trips on the map yet')->assertSee(route('trips.index'));
})->with([['', false], ['?category=nothing', true]]);

it('ignores a list where a category should be', function () {
    $this->get('/map?category[]=x')->assertOk();
});

it('anchors a province on its largest island', function () {
    expect(Provinces::anchor('M0 0 2 0 2 2 0 2Z M10 10 30 10 30 30 10 30Z'))->toBe([20.0, 20.0]);
});

it('keeps map away from handles', function () {
    expect(Handles::RESERVED)->toContain('map');
});

it('is reached from Explore and from the Actions tray', function (?string $role) {
    if ($role) {
        $this->actingAs($role === 'host' ? User::factory()->host()->create() : User::factory()->create(['role' => $role]));
    }

    $this->get('/trips')->assertOk()->assertSee(route('trips.map'))->assertSee('dusk="explore-map"', false)->assertSeeText('Trip map');
})->with([null, 'joiner', 'host']);

it('keeps the badges of close provinces apart, the busiest one where it is', function () {
    $counts = ['benguet' => 10, 'la-union' => 1, 'metro-manila' => 1, 'rizal' => 2, 'cavite' => 1];
    $marks = Provinces::marks($counts);
    $anchor = fn (string $key) => Provinces::anchor(collect(Provinces::paths())->firstWhere('key', $key)['d']);

    expect($marks['benguet'])->toBe($anchor('benguet'));

    foreach ($marks as $a => [$x, $y]) {
        foreach (collect($marks)->except($a) as [$u, $v]) {
            expect(hypot($x - $u, $y - $v))->toBeGreaterThanOrEqual(29);
        }
    }
});
