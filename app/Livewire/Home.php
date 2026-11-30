<?php

namespace App\Livewire;

use App\Livewire\Attributes\TextUrl;
use App\Livewire\Concerns\FollowsHosts;
use App\Models\Trip;
use App\Models\User;
use App\Support\HostCards;
use App\Support\VisitedProvinces;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Home extends Component
{
    use FollowsHosts;

    // Local only: ?preview=launch shows the page as a brand-new site would, whatever the local data holds.
    #[TextUrl]
    public string $preview = '';

    public function render()
    {
        $viewer = Auth::user();

        // One tile per offering, not one per date, soonest first. The cap keeps the page's own query bounded as
        // the catalogue grows; the rows below show a handful each, and "show all" is the way to the rest.
        $all = Trip::collapseSchedules(
            Trip::listedFor($viewer)->notDeparted()->with(['place', 'host.hostProfile', 'departures'])->latest()->limit(120)->get()
        );

        $previewing = app()->isLocal() && $this->preview === 'launch';
        if ($previewing) {
            $all = $all->take(0);
        }

        $soon = $all->take(8);

        // A row per kind of trip, but only for kinds with enough trips to fill one: a row of two reads as empty.
        $rows = $all
            ->groupBy(fn ($trip) => $trip->place?->category)
            ->filter(fn ($group, $category) => $category && $group->count() >= 4)
            ->map->take(10)
            ->take(2);

        // The same ordering as the hosts directory's "featured" sort, limited to hosts who have something to join.
        $listed = fn ($q) => $q->listedFor($viewer);
        $hosts = User::query()
            ->select('users.*')
            ->leftJoin('host_profiles', 'host_profiles.user_id', '=', 'users.id')
            ->where('users.role', 'host')
            ->whereNotNull('users.handle')
            ->whereHas('trips', fn ($q) => $q->listedFor($viewer)->notDeparted())
            ->with('hostProfile')
            ->withCount(['trips as published_trips' => $listed])
            ->orderByRaw('host_profiles.rating IS NULL, host_profiles.rating DESC')
            ->orderByDesc('host_profiles.followers_count')
            ->orderBy('users.name')
            ->limit($previewing ? 0 : 8)
            ->get();

        $stats = [
            'hosts' => User::where('role', 'host')->count(),
            // Listed to everyone, not to this viewer: the headline reads the same whoever is looking.
            'trips' => Trip::listed()->notDeparted()->count(),
        ];

        // Trip types that actually have trips this viewer can find, with counts, for the type strip.
        $tripTypes = Trip::listedFor($viewer)
            ->notDeparted()
            ->join('places', 'places.id', '=', 'trips.place_id')
            ->selectRaw('places.category, count(*) as total')
            ->groupBy('places.category')
            ->orderByDesc('total')
            ->pluck('total', 'places.category')
            ->when($previewing, fn ($c) => $c->take(0));

        // With too few trips to count, the hosting section stops counting. Four is the bar a category row has to clear.
        $sparse = $all->count() < 4;
        // A joiner's own provinces, for the map on the page, on the same free rule as Your Philippines.
        $map = $viewer?->role === 'joiner' ? VisitedProvinces::mapFor($viewer) : null;
        $visited = $map['counts'] ?? [];
        $lockedProvinces = $map['locked'] ?? [];

        $hostExtras = HostCards::extras($hosts->pluck('id'), $viewer);

        return view('livewire.home', compact('soon', 'rows', 'hosts', 'hostExtras', 'stats', 'tripTypes', 'sparse', 'visited', 'lockedProvinces'))
            // The full-screen photo runs up under the top bar.
            ->layout('components.layouts.site', ['overlayNav' => true]);
    }
}
