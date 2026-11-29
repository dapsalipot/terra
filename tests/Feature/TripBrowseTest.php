<?php

use App\Livewire\Trips\Index;
use App\Models\Place;
use App\Models\Trip;
use Livewire\Livewire;

it('filters trips by search term', function () {
    Trip::factory()->published()->create(['title' => 'Mount Rinjani Traverse']);
    Trip::factory()->published()->create(['title' => 'Fuji Sunrise']);

    Livewire::test(Index::class)
        ->set('search', 'Rinjani')
        ->assertSee('Mount Rinjani Traverse')
        ->assertDontSee('Fuji Sunrise');
});

it('filters trips by country', function () {
    $jp = Place::factory()->create(['country' => 'Japan']);
    $id = Place::factory()->create(['country' => 'Indonesia']);
    Trip::factory()->published()->create(['place_id' => $jp->id, 'title' => 'Fuji Sunrise']);
    Trip::factory()->published()->create(['place_id' => $id->id, 'title' => 'Rinjani Traverse']);

    Livewire::test(Index::class)
        ->set('country', 'Japan')
        ->assertSee('Fuji Sunrise')
        ->assertDontSee('Rinjani Traverse');
});

// A list is not a filter value, however the address writes it: Livewire decodes the JSON forms into lists too.
it('ignores a list where a filter value belongs', function (string $filter, string $value) {
    Trip::factory()->published()->create(['title' => 'Fuji Sunrise']);
    Trip::factory()->published()->create(['title' => 'Rinjani Traverse']);

    $this->get('/trips?'.$filter.$value)
        ->assertOk()
        ->assertSee('Fuji Sunrise')
        ->assertSee('Rinjani Traverse');
})->with(['search', 'country', 'difficulty', 'category', 'province'])->with([
    'a list' => '[]=zzz',
    'a list with a named key' => '[a]=zzz',
    'a list of lists' => '[][]=zzz',
    'a list written as JSON' => '='.urlencode('["zzz"]'),
    'an object written as JSON' => '='.urlencode('{"a":"zzz"}'),
]);
