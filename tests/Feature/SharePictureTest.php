<?php

use App\Livewire\Joiner\Map;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\SharePicture;
use Livewire\Livewire;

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

it('heads the picture with their first name', function (?string $first, string $name, string $heading) {
    $joiner = User::factory()->create(['role' => 'joiner', 'first_name' => $first, 'name' => $name]);
    pictureBooking($joiner, 'cebu', 3);

    expect(SharePicture::data($joiner)['heading'])->toBe($heading);
})->with([
    'a first name' => ['Maria Clara', 'Clara Santos', "Maria Clara's Philippines"],
    'the first word of the name' => [null, '  Jose   Rizal ', "Jose's Philippines"],
    'no name at all' => [null, '', 'My Philippines'],
]);

it('offers sharing once a trip counts, with a photo box that never uploads', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    Livewire::actingAs($joiner)->test(Map::class)->assertDontSee('Share your map');

    pictureBooking($joiner, 'cebu', 3);
    Livewire::actingAs($joiner)->test(Map::class)->assertSee('Share your map')->assertDontSeeHtml('type="file"')
        ->assertSee('Premium adds the over-a-photo and see-through sticker pictures, and your full map.');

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
