<?php

namespace App\Livewire\Trips;

use App\Livewire\Attributes\TextUrl;
use App\Support\PlaceCategories;
use App\Support\TripMap;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The Trip map: where the open trips are. Only the category is the server's; which popout is open is the browser's. */
class Map extends Component
{
    /** Set on the landing page: a section a screen tall in a page that scrolls, not the whole of a phone's screen. */
    public bool $embedded = false;

    /** A place category, or `all`. Named for x-filter-chips, which writes to `filter`. */
    #[TextUrl(as: 'category')]
    public string $filter = 'all';

    public function render()
    {
        $map = TripMap::for(Auth::user(), $this->filter === 'all' ? '' : $this->filter);

        return view('livewire.trips.map', $map + [
            'chips' => ['all' => 'All'] + collect($map['categories'])
                ->mapWithKeys(fn (string $key) => [$key => PlaceCategories::label($key) ?? ucfirst($key)])
                ->all(),
        ])->layout('components.layouts.site', ['title' => 'Trip map · joinr.ph']);
    }
}
