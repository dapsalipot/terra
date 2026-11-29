<?php

namespace App\Livewire\Trips;

use App\Models\Place;
use App\Models\Trip;
use App\Support\Provinces;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $country = '';

    #[Url]
    public string $difficulty = '';

    #[Url]
    public string $category = '';

    /** A key from Provinces. The Your Philippines map links here with one. */
    #[Url]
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
            ->with(['place', 'host.hostProfile', 'inclusionItems'])
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$this->search}%")
                ->orWhereHas('place', fn ($p) => $p->where('name', 'like', "%{$this->search}%"))))
            ->when($this->country, fn ($q) => $q->whereHas('place', fn ($p) => $p->where('country', $this->country)))
            ->when($provinceName, fn ($q) => $q->whereHas('place', fn ($p) => $p->where('province', $this->province)))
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
        $categories = Place::query()->distinct()->orderBy('category')->pluck('category');

        // The provinces with a trip this viewer can find, in the catalogue's order. The picked one stays even
        // with none: the map links to provinces like that, and the select still has to say which one it is.
        $listed = Place::query()
            ->whereNotNull('province')
            ->whereHas('trips', fn ($t) => $t->listedFor(Auth::user()))
            ->distinct()
            ->pluck('province');
        $provinces = array_intersect_key(Provinces::CATALOG, array_flip([...$listed, $this->province]));

        return view('livewire.trips.index', compact('trips', 'countries', 'categories', 'provinces', 'provinceName'))
            ->layout('components.layouts.site');
    }
}
