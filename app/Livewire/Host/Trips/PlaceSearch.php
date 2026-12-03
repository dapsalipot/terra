<?php

namespace App\Livewire\Host\Trips;

use App\Models\Place;
use App\Support\PlaceNames;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * "Add a destination" in the trip wizard: a box that asks the server for places as it is typed, so the page never
 * carries the whole list. A pick goes to the wizard as `place-added`, the same event a place a host just added sends.
 */
class PlaceSearch extends Component
{
    /** How many places one search shows. */
    private const SHOWN = 8;

    public string $q = '';

    /** @var array<int, int> the places already on the trip, which are not offered again */
    #[Reactive]
    public array $chosen = [];

    public function pick(int $placeId): void
    {
        $this->dispatch('place-added', placeId: Place::findOrFail($placeId)->id);
        $this->q = '';
    }

    public function render()
    {
        // One letter would list half the places.
        $searching = strlen(PlaceNames::normalize($this->q)) >= 2;

        return view('livewire.host.trips.place-search', [
            'searching' => $searching,
            'shown' => self::SHOWN,
            'results' => $searching
                ? Place::matching($this->q)->whereNotIn('id', $this->chosen)->with('municipality')->limit(self::SHOWN)->get()
                : collect(),
        ]);
    }
}
