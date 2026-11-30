<?php

namespace App\Livewire\Admin;

use App\Models\Place;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Services\ModerationService;
use App\Services\PlaceService;
use App\Support\Premium;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The moderator's desk.
 *
 * One page rather than a section, because the platform is small and the three things staff
 * actually need — take a trip out of discovery, suspend a host, hide a review — are three
 * buttons, not three screens.
 */
class Dashboard extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $tab = 'trips';   // trips | hosts | reviews | places | premium

    public const TABS = ['trips' => 'Trips', 'hosts' => 'Hosts', 'reviews' => 'Reviews', 'places' => 'Places', 'premium' => 'Premium'];

    /** @var array<int, string> user id => the end date typed for them, '' for none */
    public array $premiumUntil = [];

    /** The host-added place being edited in its row, and what is typed there. */
    public ?int $editingPlaceId = null;

    public string $placeName = '';

    public string $placeProvince = '';

    public string $placeCategory = '';

    /** @var array<int, string> place id => the id picked for it to be merged into */
    public array $mergeInto = [];

    public function setTab(string $tab): void
    {
        // Each tab is its own list; carrying page 3 across from another one lands on nothing.
        $this->resetPage();

        $this->tab = isset(self::TABS[$tab]) ? $tab : 'trips';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function unpublish(int $tripId, ModerationService $moderation): void
    {
        $moderation->unpublish(Trip::findOrFail($tripId));
        $this->dispatch('notify', 'Trip taken out of discovery.');
    }

    public function republish(int $tripId, ModerationService $moderation): void
    {
        $moderation->republish(Trip::findOrFail($tripId));
        $this->dispatch('notify', 'Trip is public again.');
    }

    public function suspend(int $userId, ModerationService $moderation): void
    {
        $user = User::findOrFail($userId);

        // Staff cannot suspend staff from here; that is an account decision, not moderation.
        abort_if($user->isAdmin(), 403);

        $moderation->suspend($user, null, Auth::user());
        $this->dispatch('notify', $user->name.' suspended.');
    }

    public function unsuspend(int $userId, ModerationService $moderation): void
    {
        $moderation->restore(User::findOrFail($userId));
        $this->dispatch('notify', 'Suspension lifted.');
    }

    public function hideReview(int $reviewId, ModerationService $moderation): void
    {
        $moderation->hideReview(Review::findOrFail($reviewId), null, Auth::user());
        $this->dispatch('notify', 'Review hidden.');
    }

    public function unhideReview(int $reviewId, ModerationService $moderation): void
    {
        $moderation->unhideReview(Review::findOrFail($reviewId));
        $this->dispatch('notify', 'Review restored.');
    }

    public function editPlace(int $id): void
    {
        $place = Place::whereNotNull('added_at')->findOrFail($id);

        $this->resetValidation();
        $this->editingPlaceId = $place->id;
        $this->placeName = $place->name;
        $this->placeProvince = (string) $place->province;
        $this->placeCategory = $place->category;
    }

    public function savePlace(PlaceService $places): void
    {
        $places->update(Place::findOrFail($this->editingPlaceId), $this->placeName, $this->placeProvince, $this->placeCategory);

        $this->cancelPlaceEdit();
        $this->dispatch('notify', 'Place saved.');
    }

    public function cancelPlaceEdit(): void
    {
        $this->reset('editingPlaceId', 'placeName', 'placeProvince', 'placeCategory');
        $this->resetValidation();
    }

    public function deletePlace(int $id, PlaceService $places): void
    {
        $place = Place::findOrFail($id);
        $places->delete($place);
        $this->dispatch('notify', $place->name.' deleted.');
    }

    public function mergePlace(int $id, PlaceService $places): void
    {
        $into = Place::find((int) ($this->mergeInto[$id] ?? 0));

        if (! $into) {
            $this->addError('mergeInto', 'Pick the place to merge it into.');

            return;
        }

        $places->merge(Place::findOrFail($id), $into);
        unset($this->mergeInto[$id]);
        $this->dispatch('notify', 'Merged into '.$into->name.'.');
    }

    /** Premium is arranged by email, so staff switch it on here once it is agreed. */
    public function premiumOn(int $userId): void
    {
        $user = User::findOrFail($userId);
        abort_if($user->isAdmin(), 403);

        $this->validate(
            ["premiumUntil.$userId" => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Premium::today()]],
            ['after_or_equal' => 'Pick today or a later date.', 'date_format' => 'Pick today or a later date.'],
        );

        $user->turnPremiumOn(($this->premiumUntil[$userId] ?? '') ?: null);
        unset($this->premiumUntil[$userId]);
        $this->dispatch('notify', 'Premium is on for '.$user->name.'.');
    }

    public function premiumOff(int $userId): void
    {
        $user = User::findOrFail($userId);
        $user->turnPremiumOff();
        $this->dispatch('notify', 'Premium is off for '.$user->name.'.');
    }

    public function render()
    {
        $term = trim($this->search);
        $like = '%'.str_replace('%', '\%', $term).'%';

        $places = $this->tab !== 'places' ? new LengthAwarePaginator([], 0, 25) : Place::query()
            ->whereNotNull('added_at')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', $like))
            ->with('addedBy')
            ->latest('added_at')
            ->latest('id')
            ->paginate(25);

        // Accounts that asked for Premium or have it, newest request first; a search finds any account but staff's.
        $premiumAccounts = $this->tab !== 'premium' ? new LengthAwarePaginator([], 0, 25) : User::query()
            ->where('role', '!=', 'admin')
            ->when($term !== '',
                fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)),
                fn ($q) => $q->where(fn ($w) => $w->whereNotNull('premium_asked_at')->orWhereNotNull('premium_since')))
            ->orderByRaw('premium_asked_at IS NULL')
            ->orderByDesc('premium_asked_at')
            ->orderBy('name')
            ->paginate(25);

        return view('livewire.admin.dashboard', [
            'counts' => [
                'trips' => Trip::where('status', 'published')->count(),
                'hosts' => User::where('role', 'host')->count(),
                'joiners' => User::where('role', 'joiner')->count(),
                'bookings' => Reservation::whereNot('status', 'cancelled')->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'hidden' => Review::whereNotNull('hidden_at')->count(),
            ],
            'trips' => $this->tab !== 'trips' ? new LengthAwarePaginator([], 0, 25) : Trip::query()
                ->when($term !== '', fn ($q) => $q->where('title', 'like', $like))
                ->with('host')
                ->latest()
                ->paginate(25),
            'hosts' => $this->tab !== 'hosts' ? new LengthAwarePaginator([], 0, 25) : User::query()
                ->where('role', 'host')
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)))
                ->withCount('trips')
                ->latest()
                ->paginate(25),
            'reviews' => $this->tab !== 'reviews' ? new LengthAwarePaginator([], 0, 25) : Review::query()
                ->when($term !== '', fn ($q) => $q->where('body', 'like', $like))
                ->with('joiner')
                ->latest()
                ->paginate(25),
            'premiumAccounts' => $premiumAccounts,
            'premiumTotals' => $this->tab === 'premium'
                ? ['asked' => User::whereNotNull('premium_asked_at')->count(), 'on' => User::premiumNow()->count()]
                : null,
            'places' => $places,
            'placeTrips' => $this->tab === 'places' ? app(PlaceService::class)->tripCounts($places->pluck('id')->all()) : [],
            // Where a duplicate can go: any other Philippine place with a province.
            'mergeTargets' => $this->tab === 'places'
                ? Place::where('country', 'Philippines')->whereNotNull('province')->orderBy('name')->get(['id', 'name', 'province'])
                : collect(),
        ])->layout('components.layouts.site', ['title' => 'joinr.ph · Admin', 'tabbar' => false]);
    }
}
