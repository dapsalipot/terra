<?php

namespace App\Livewire\Trips;

use App\Livewire\Attributes\TextUrl;
use App\Models\Place;
use App\Models\Trip;
use App\Support\Provinces;
use App\Support\VisitedProvinces;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[TextUrl]
    public string $search = '';

    #[TextUrl]
    public string $country = '';

    #[TextUrl]
    public string $difficulty = '';

    #[TextUrl]
    public string $category = '';

    /** A key from Provinces. The Your Philippines map links here with one. */
    #[TextUrl]
    public string $province = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCountry(): void
    {
        $this->resetPage();
    }

    public function updatedDifficulty(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function updatedProvince(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        // Null when none is picked, and for a key that is not on the map: neither filters anything.
        $provinceName = Provinces::label($this->province);

        $trips = Trip::listedFor(Auth::user())
            ->notDeparted()
            ->with(['place', 'host.hostProfile', 'inclusionItems'])
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$this->search}%")
                ->orWhereHas('place', fn ($p) => $p->where('name', 'like', "%{$this->search}%"))))
            ->when($this->country, fn ($q) => $q->whereHas('place', fn ($p) => $p->where('country', $this->country)))
            // A trip is in a province when any of its places is, its own or a stop's, as on the map.
            ->when($provinceName, fn ($q) => $q->whereIn('trips.id',
                VisitedProvinces::tripProvinces()->where('province', $this->province)->select('trip_id')))
            ->when($this->difficulty, fn ($q) => $q->whereHas('place', fn ($p) => $p->where('difficulty', $this->difficulty)))
            ->when($this->category, fn ($q) => $q->whereHas('place', fn ($p) => $p->where('category', $this->category)))
            ->with('departures')
            ->latest()
            ->get();

        /*
         * Collapse first, then page.
         *
         * A search for "pulag" should return the trip once whatever its date count, and that
         * grouping happens in PHP — so paginating the query would hand out pages of wildly
         * different card counts as each one collapsed by a different amount.
         *
         * The honest limit: this still reads every matching trip before slicing, so it bounds
         * what the browser renders rather than what the database returns. Right for a catalogue
         * of this size; the fix when it stops being right is to collapse in SQL and page on the
         * offering rather than the schedule.
         */
        $collapsed = Trip::collapseSchedules($trips);

        $perPage = 24;
        $page = Paginator::resolveCurrentPage();

        $trips = new LengthAwarePaginator(
            $collapsed->forPage($page, $perPage)->values(),
            $collapsed->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );

        $countries = Place::query()->distinct()->orderBy('country')->pluck('country');
        // Only the kinds a trip goes to, and the picked one: there are waterfalls and caves on the list that no one has
        // posted a trip for yet, but a link to one of them still has to say which kind it is.
        $categories = Place::query()
            ->where(fn ($q) => $q->whereHas('trips')->orWhere('category', $this->category))
            ->distinct()->orderBy('category')->pluck('category');

        // The provinces with a trip this viewer can find, in the catalogue's order. The picked one stays even
        // with none: the map links to provinces like that, and the select still has to say which one it is.
        $listed = VisitedProvinces::tripProvinces()
            ->whereIn('trip_id', Trip::listedFor(Auth::user())->notDeparted()->select('trips.id'))
            ->distinct()
            ->pluck('province');
        $provinces = array_intersect_key(Provinces::CATALOG, array_flip([...$listed, $this->province]));

        // Invite people in, rather than report an empty list, when there is nothing to find to begin with: a site with
        // no trips at all, or a province picked on its own (from the map or a destination card) with none yet.
        $nothingListed = $trips->isEmpty() && ! Trip::listedFor(Auth::user())->notDeparted()->exists();
        $invite = $nothingListed || ($trips->isEmpty() && $provinceName
            && $this->search === '' && $this->category === '' && $this->country === '' && $this->difficulty === '');

        // "Be the first" only where no trip was ever listed: past ones are left off above, but they did happen.
        $hostedBefore = $invite && Trip::listedFor(Auth::user())
            ->when($provinceName, fn ($q) => $q->whereIn('trips.id',
                VisitedProvinces::tripProvinces()->where('province', $this->province)->select('trip_id')))
            ->exists();

        // Nothing to show for a search: offer to say when there is, for the place the words mean. A picked province speaks for itself.
        $wishPlace = $trips->isEmpty() && ! $provinceName && $this->search !== '' ? Place::matching($this->search)->first() : null;

        return view('livewire.trips.index', compact('trips', 'countries', 'categories', 'provinces', 'provinceName', 'nothingListed', 'invite', 'hostedBefore', 'wishPlace'))
            ->layout('components.layouts.site');
    }
}
