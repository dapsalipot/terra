<?php

namespace App\Livewire\Admin;

use App\Exceptions\CannotMoveException;
use App\Exceptions\InvalidTransitionException;
use App\Exceptions\TripFullException;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\FinanceReport;
use App\Services\ModerationService;
use App\Services\PlaceService;
use App\Services\ReservationService;
use App\Services\VisitReport;
use App\Support\PlaceNames;
use App\Support\Premium;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The moderator's desk.
 *
 * One component rather than a screen per list, because the platform is small and the things staff actually need —
 * take a trip out of discovery, suspend a host, hide a review — are buttons, not workflows. The admin layout's
 * sidebar and tab bar move between its sections as links, so every section and filter has an address of its own.
 */
class Dashboard extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $tab = 'overview';   // overview | finance | trips | hosts | bookings | reviews | places | premium

    /** One of FILTERS[$tab]: the lists are narrowed by status, as well as by what is typed in the search. */
    #[Url]
    public string $filter = 'all';

    /** Only this host's trips, when someone follows "N trips" from a host's row. A string only until tidy() has looked at it: an address can hold anything. */
    #[Url]
    public int|string|null $host = null;

    public const TABS = ['overview' => 'Overview', 'finance' => 'Finance', 'trips' => 'Trips', 'hosts' => 'Hosts', 'verify' => 'Verify', 'bookings' => 'Bookings', 'reviews' => 'Reviews', 'places' => 'Places', 'premium' => 'Premium'];

    /** The ratings staff look for first: this many stars or fewer. */
    private const LOW_RATING = 2;

    public const FILTERS = [
        'trips' => ['all' => 'All', 'live' => 'Live', 'down' => 'Taken down'],
        'hosts' => ['all' => 'All', 'active' => 'Active', 'suspended' => 'Suspended'],
        'bookings' => ['all' => 'All', 'live' => 'Live', 'owing' => 'Owing', 'ended' => 'Cancelled'],
        'reviews' => ['all' => 'All', 'visible' => 'Visible', 'hidden' => 'Hidden', 'low' => 'Low rated'],
        'places' => ['all' => 'All', 'review' => 'Needs review', 'unused' => 'Unused'],
        'premium' => ['all' => 'Asked or on', 'waiting' => 'Waiting', 'on' => 'On now', 'ended' => 'Ended'],
    ];

    /** @var array<int, string> user id => the end date typed for them, '' for none */
    public array $premiumUntil = [];

    /** The host-added place being edited in its row, and what is typed there. */
    public ?int $editingPlaceId = null;

    public string $placeName = '';

    /** Only picks which towns the next select lists: a place takes its province from its town. */
    public string $placeProvince = '';

    /** The picked city or municipality's id, as a select hands it over. */
    public string $placeMunicipalityId = '';

    public string $placeCategory = '';

    /** @var array<int, string> place id => the id picked for it to be merged into */
    public array $mergeInto = [];

    /** @var array<int, string> place id => what was typed to find the place it duplicates */
    public array $mergeSearch = [];

    /** The booking whose move dialog is open, the date picked in it (as a radio hands it over) and what the admin wrote for the joiner. */
    public ?int $movingId = null;

    public string $moveTo = '';

    public string $moveReason = '';

    public function mount(): void
    {
        $this->tidy();
    }

    /** Each section is its own list, so what was searched, filtered and paged in the last one stays behind. */
    public function updatedTab(): void
    {
        $this->reset('search', 'filter', 'host');
        $this->resetPage();
        $this->tidy();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function updatedHost(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** Back to the whole list: the empty state's way out of a search or a filter that matched nothing. */
    public function clear(): void
    {
        $this->reset('search', 'filter', 'host');
        $this->resetPage();
    }

    /** An address can say anything; only a section and one of its filters count. */
    private function tidy(): void
    {
        if (! isset(self::TABS[$this->tab])) {
            $this->tab = 'overview';
        }

        if (! isset(self::FILTERS[$this->tab][$this->filter])) {
            $this->filter = 'all';
        }

        $this->host = ctype_digit((string) $this->host) ? (int) $this->host : null;
    }

    /** Open the dialog for a booking that still holds seats; one that has ended has nowhere to go. */
    public function moveBooking(int $id): void
    {
        $booking = Reservation::find($id);

        if (! $booking?->isMovable()) {
            return;
        }

        $this->cancelMove();
        $this->movingId = $booking->id;
    }

    public function cancelMove(): void
    {
        $this->reset('movingId', 'moveTo', 'moveReason');
        $this->resetValidation();
    }

    public function confirmMove(ReservationService $service): void
    {
        $this->validate(
            ['moveTo' => ['required', 'integer'], 'moveReason' => ['nullable', 'string', 'max:200']],
            ['moveTo.required' => 'Pick a date.', 'moveTo.integer' => 'Pick a date.', 'moveReason.max' => 'Keep the note to 200 characters.'],
        );

        $booking = Reservation::find($this->movingId);
        $to = TripDeparture::find((int) $this->moveTo);

        if (! $booking || ! $to) {
            $this->addError('moveTo', 'That date is no longer there. Close this and try again.');

            return;
        }

        try {
            $moved = $service->moveToDeparture($booking, $to, $this->moveReason);
        } catch (TripFullException|CannotMoveException|InvalidTransitionException $e) {
            $this->addError('moveTo', $e instanceof InvalidTransitionException ? 'This booking can no longer be moved.' : $e->getMessage());

            return;
        }

        $this->cancelMove();
        $this->dispatch('notify', 'Booking moved to '.$moved->departure->starts_at->format('D, j M Y').'.');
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
        $this->placeMunicipalityId = (string) $place->municipality_id;
        $this->placeCategory = $place->category;
    }

    public function savePlace(PlaceService $places): void
    {
        $places->update(Place::findOrFail($this->editingPlaceId), $this->placeName, (int) $this->placeMunicipalityId, $this->placeCategory);

        $this->cancelPlaceEdit();
        $this->dispatch('notify', 'Place saved.');
    }

    /** A host-added place that is right as it stands: staff have looked at it. */
    public function confirmPlace(int $id, PlaceService $places): void
    {
        $places->confirm(Place::findOrFail($id));
        $this->dispatch('notify', 'Place confirmed.');
    }

    public function cancelPlaceEdit(): void
    {
        $this->reset('editingPlaceId', 'placeName', 'placeProvince', 'placeMunicipalityId', 'placeCategory');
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
        unset($this->mergeInto[$id], $this->mergeSearch[$id]);
        $this->dispatch('notify', Str::finish('Merged into '.$into->name, '.'));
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
        $this->dispatch('notify', Str::finish('Premium is on for '.$user->name, '.'));
    }

    public function premiumOff(int $userId): void
    {
        $user = User::findOrFail($userId);
        $user->turnPremiumOff();
        $this->dispatch('notify', Str::finish('Premium is off for '.$user->name, '.'));
    }

    public function render()
    {
        $term = trim($this->search);

        $data = match ($this->tab) {
            'finance' => $this->finance(),
            'trips' => $this->trips($term),
            'hosts' => $this->hosts($term),
            'bookings' => $this->bookings($term),
            'reviews' => $this->reviews($term),
            'places' => $this->places($term),
            'premium' => $this->premium($term),
            'verify' => [],
            default => $this->overview(),
        };

        return view('livewire.admin.dashboard', $data + $this->moveDialog())
            ->layout('components.layouts.admin', ['title' => 'joinr.ph · Admin', 'active' => $this->tab]);
    }

    /** @return array{moving: ?Reservation, movableDates: EloquentCollection} what the move dialog draws, empty while it is shut */
    private function moveDialog(): array
    {
        $moving = $this->movingId ? Reservation::with('departure.trip')->find($this->movingId) : null;

        return [
            'moving' => $moving,
            'movableDates' => $moving ? app(ReservationService::class)->movableDepartures($moving) : new EloquentCollection,
        ];
    }

    /** What the search box matches, with the wildcard characters of what was typed taken literally. */
    private function like(string $term): string
    {
        return '%'.str_replace('%', '\%', $term).'%';
    }

    private function trips(string $term): array
    {
        $ofHost = fn ($q) => $q->when($this->host, fn ($q, $host) => $q->where('host_id', $host));

        return [
            'rows' => Trip::query()
                ->tap($ofHost)
                ->when($this->filter === 'live', fn ($q) => $q->where('status', 'published'))
                ->when($this->filter === 'down', fn ($q) => $q->where('status', 'archived'))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('title', 'like', $this->like($term))
                    ->orWhereHas('host', fn ($host) => $host->where('name', 'like', $this->like($term)))
                    ->orWhereHas('place', fn ($place) => $place->where('name', 'like', $this->like($term)))
                    ->orWhereHas('destinations.place', fn ($place) => $place->where('name', 'like', $this->like($term)))))
                ->with(['host.hostProfile', 'place', 'departure'])
                ->latest()
                ->paginate(25),
            'filterCounts' => [
                'all' => Trip::query()->tap($ofHost)->count(),
                'live' => Trip::query()->tap($ofHost)->where('status', 'published')->count(),
                'down' => Trip::query()->tap($ofHost)->where('status', 'archived')->count(),
            ],
            'hostName' => $this->host ? User::whereKey($this->host)->value('name') : null,
        ];
    }

    private function hosts(string $term): array
    {
        return [
            'rows' => User::query()
                ->where('role', 'host')
                ->when($this->filter === 'active', fn ($q) => $q->whereNull('suspended_at'))
                ->when($this->filter === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', $this->like($term))
                    ->orWhere('email', 'like', $this->like($term))
                    ->orWhere('handle', 'like', $this->like(ltrim($term, '@')))))
                ->withCount(['trips', 'trips as live_trips_count' => fn ($q) => $q->where('status', 'published')])
                ->latest()
                ->paginate(25),
            'filterCounts' => [
                'all' => User::where('role', 'host')->count(),
                'active' => User::where('role', 'host')->whereNull('suspended_at')->count(),
                'suspended' => User::where('role', 'host')->whereNotNull('suspended_at')->count(),
            ],
        ];
    }

    /** Every booking, newest first. A term matches who it is for, its private link, the trip it is on or the host who runs it. */
    private function bookings(string $term): array
    {
        $live = fn ($q) => $q->whereIn('status', Reservation::HOLDING);

        return [
            'rows' => Reservation::query()
                ->when($this->filter === 'live', $live)
                ->when($this->filter === 'owing', fn ($q) => $q->tap($live)->whereNull('fully_paid_at'))
                ->when($this->filter === 'ended', fn ($q) => $q->where('status', 'cancelled'))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('public_token', ltrim($term))
                    ->orWhere('contact_first_name', 'like', $this->like($term))
                    ->orWhere('contact_last_name', 'like', $this->like($term))
                    ->orWhere('contact_email', 'like', $this->like($term))
                    ->orWhere('contact_phone', 'like', $this->like($term))
                    ->orWhere('guest_name', 'like', $this->like($term))
                    ->orWhere('guest_phone', 'like', $this->like($term))
                    ->orWhereHas('joiner', fn ($j) => $j->where('name', 'like', $this->like($term))->orWhere('email', 'like', $this->like($term)))
                    ->orWhereHas('departure.trip', fn ($t) => $t->where('title', 'like', $this->like($term))
                        ->orWhereHas('host', fn ($h) => $h->where('name', 'like', $this->like($term))))))
                ->with(['joiner', 'departure.trip.host.hostProfile'])
                ->latest('id')
                ->paginate(25),
            'filterCounts' => [
                'all' => Reservation::count(),
                'live' => Reservation::query()->tap($live)->count(),
                'owing' => Reservation::query()->tap($live)->whereNull('fully_paid_at')->count(),
                'ended' => Reservation::where('status', 'cancelled')->count(),
            ],
        ];
    }

    private function reviews(string $term): array
    {
        return [
            'rows' => Review::query()
                ->when($this->filter === 'visible', fn ($q) => $q->whereNull('hidden_at'))
                ->when($this->filter === 'hidden', fn ($q) => $q->whereNotNull('hidden_at'))
                ->when($this->filter === 'low', fn ($q) => $q->where('rating', '<=', self::LOW_RATING))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('body', 'like', $this->like($term))
                    ->orWhereHas('joiner', fn ($joiner) => $joiner->where('name', 'like', $this->like($term)))
                    ->orWhereHasMorph('reviewable', [Trip::class], fn ($trip) => $trip->where('title', 'like', $this->like($term)))
                    ->orWhereHasMorph('reviewable', [User::class, Place::class], fn ($named) => $named->where('name', 'like', $this->like($term)))))
                ->with(['joiner', 'reviewable'])
                ->latest()
                ->paginate(25),
            'filterCounts' => [
                'all' => Review::count(),
                'visible' => Review::whereNull('hidden_at')->count(),
                'hidden' => Review::whereNotNull('hidden_at')->count(),
                'low' => Review::where('rating', '<=', self::LOW_RATING)->count(),
            ],
        ];
    }

    private function places(string $term): array
    {
        $added = Place::whereNotNull('added_at');

        $rows = Place::query()
            ->whereNotNull('added_at')
            ->when($this->filter === 'unused', fn ($q) => $this->unused($q))
            ->when($this->filter === 'review', fn ($q) => $q->whereNull('checked_at'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $this->like($term))
                ->orWhereHas('municipality', fn ($town) => $town->where('name', 'like', $this->like($term)))
                ->orWhereIn('province', collect(Provinces::CATALOG)->filter(fn ($label) => PlaceNames::found($term, $label))->keys())))
            ->with(['addedBy', 'municipality'])
            ->latest('added_at')
            ->latest('id')
            ->paginate(25);

        return [
            'rows' => $rows,
            'filterCounts' => [
                'all' => (clone $added)->count(),
                'review' => (clone $added)->whereNull('checked_at')->count(),
                'unused' => $this->unused(clone $added)->count(),
            ],
            'placeTrips' => app(PlaceService::class)->tripCounts($rows->pluck('id')->all()),
            'mergeTargets' => $this->mergeTargets($rows->getCollection()),
        ];
    }

    /**
     * What each row's merge menu lists: the places of the row's own province that match what staff typed, once it is two
     * letters, eight at most, and the one already picked so a change of text does not empty the menu. A row with
     * neither asks for nothing, so a page of rows is not a page of searches. A row with no province yet is
     * filed under a town by Edit first.
     *
     * @param  EloquentCollection<int, Place>  $rows
     * @return array<int, EloquentCollection<int, Place>>
     */
    private function mergeTargets(EloquentCollection $rows): array
    {
        $picked = collect($this->mergeInto)->only($rows->modelKeys())->map(fn ($id) => (int) $id)->filter();
        $pickedPlaces = $picked->isEmpty() ? collect() : Place::with('municipality')->findMany($picked->unique()->all())->keyBy('id');

        return $rows->mapWithKeys(function (Place $row) use ($picked, $pickedPlaces) {
            $typed = (string) ($this->mergeSearch[$row->id] ?? '');
            $found = $row->province !== null && mb_strlen(PlaceNames::normalize($typed)) >= 2
                ? Place::with('municipality')->where('province', $row->province)->whereKeyNot($row->id)->matching($typed)->limit(8)->get()
                : new EloquentCollection;
            $target = $pickedPlaces->get($picked->get($row->id));

            return [$row->id => $target && ! $found->contains('id', $target->id) ? $found->push($target) : $found];
        })->all();
    }

    /** Places no trip uses, as its own or as a stop: the ones that can be deleted. */
    private function unused($places)
    {
        return $places
            ->whereNotExists(fn ($uses) => $uses->select(DB::raw(1))->from('trips')->whereColumn('trips.place_id', 'places.id'))
            ->whereNotExists(fn ($uses) => $uses->select(DB::raw(1))->from('trip_destinations')->whereColumn('trip_destinations.place_id', 'places.id'));
    }

    /** Accounts that asked for Premium or have it, newest request first; a search finds any account but staff's. */
    private function premium(string $term): array
    {
        $today = Premium::today();
        $ended = fn ($q) => $q->whereNotNull('premium_since')->whereNotNull('premium_until')->whereDate('premium_until', '<', $today);

        $rows = User::query()
            ->where('role', '!=', 'admin')
            ->when($this->filter === 'waiting', fn ($q) => $q->whereNotNull('premium_asked_at')->whereNull('premium_since'))
            ->when($this->filter === 'on', fn ($q) => $q->premiumNow())
            ->when($this->filter === 'ended', $ended)
            ->when($term !== '',
                fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like($term))->orWhere('email', 'like', $this->like($term))),
                fn ($q) => $this->filter === 'all'
                    ? $q->where(fn ($w) => $w->whereNotNull('premium_asked_at')->orWhereNotNull('premium_since'))
                    : $q)
            ->orderByRaw('premium_asked_at IS NULL')
            ->orderByDesc('premium_asked_at')
            ->orderBy('name')
            ->paginate(25);

        return [
            'rows' => $rows,
            'filterCounts' => [
                'all' => User::where('role', '!=', 'admin')->where(fn ($w) => $w->whereNotNull('premium_asked_at')->orWhereNotNull('premium_since'))->count(),
                'waiting' => User::whereNotNull('premium_asked_at')->whereNull('premium_since')->count(),
                'on' => User::premiumNow()->count(),
                'ended' => User::query()->tap($ended)->count(),
            ],
            'premiumTotals' => ['asked' => User::whereNotNull('premium_asked_at')->count(), 'on' => User::premiumNow()->count()],
        ];
    }

    /**
     * What hosts have booked and been paid, read off their bookings and the payments they recorded: the platform holds no money.
     *
     * One load of every money-moving booking feeds the totals, the host table and the overdue list, so the page is a fixed
     * handful of queries however many hosts there are. At many thousands of bookings this wants an aggregate in SQL instead.
     */
    private function finance(): array
    {
        $hosts = FinanceReport::hostsPricedIn();
        $reservations = FinanceReport::reservations($hosts);

        return [
            'money' => FinanceReport::totals($hosts, $reservations),
            'months' => FinanceReport::months(12, $hosts),
            'byHost' => FinanceReport::byHost($reservations),
            'overdue' => FinanceReport::overdue($reservations),
            'otherHosts' => FinanceReport::hostsInOtherCurrencies(),
            // Counts only: Premium is arranged by email, so no money for it passes through here.
            'premium' => [
                'on' => User::premiumNow()->count(),
                'waiting' => User::whereNotNull('premium_asked_at')->whereNull('premium_since')->count(),
            ],
        ];
    }

    private function overview(): array
    {
        $week = now()->subDays(7);

        return [
            'money' => FinanceReport::totals(FinanceReport::hostsPricedIn()),
            'counts' => [
                'trips' => Trip::where('status', 'published')->count(),
                'tripsNew' => Trip::where('status', 'published')->where('created_at', '>=', $week)->count(),
                'hosts' => User::where('role', 'host')->count(),
                'hostsNew' => User::where('role', 'host')->where('created_at', '>=', $week)->count(),
                'joiners' => User::where('role', 'joiner')->count(),
                'joinersNew' => User::where('role', 'joiner')->where('created_at', '>=', $week)->count(),
                'bookings' => Reservation::whereNot('status', 'cancelled')->count(),
                'bookingsNew' => Reservation::whereNot('status', 'cancelled')->where('created_at', '>=', $week)->count(),
            ],
            // What is waiting on staff, and what they have set aside: each is a link to the list it counts.
            'desk' => [
                'premium' => User::whereNotNull('premium_asked_at')->whereNull('premium_since')->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'down' => Trip::where('status', 'archived')->count(),
                'hidden' => Review::whereNotNull('hidden_at')->count(),
                'places' => Place::whereNotNull('added_at')->count(),
            ],
            'visits' => VisitReport::summary(),
            'latestTrips' => Trip::with('host')->latest()->limit(5)->get(),
            'latestHosts' => User::where('role', 'host')->latest()->limit(5)->get(),
            'latestReviews' => Review::with(['joiner', 'reviewable'])->latest()->limit(5)->get(),
        ];
    }
}
