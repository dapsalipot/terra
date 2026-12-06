<?php

namespace App\Livewire\Host\Trips;

use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\Trip;
use App\Services\FinanceReport;
use App\Support\HostPlaceLimit;
use App\Support\PaymentDetails;
use App\Support\PlaceNames;
use App\Support\Provinces;
use App\Support\Visibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url]
    public string $filter = 'upcoming';

    /** What is typed to find a trip: part of its title, the place it goes to, a stop on the way or their province. */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * The trip a host has just published, so the top of the list can say so and hand out its link. Read once, from the flash
     * the publish left, and kept as a property because a flash lives for one request and the list answers many.
     */
    #[Locked]
    public ?int $justPublished = null;

    /**
     * The offering open on the right, by the key the page groups by. Empty is the first one on the tab.
     *
     * It is in the address, and every choice is its own history entry, so a phone (where the list and the open trip are two screens)
     * goes back to the list with its back button, and a link or a reload lands on the same trip.
     */
    #[Url(as: 'trip', except: '', history: true)]
    public string $open = '';

    public function mount(): void
    {
        $this->justPublished = session('just_published');
    }

    /** Back to every trip on the tab: the way out of a search that matched nothing. */
    public function clearSearch(): void
    {
        $this->reset('search');
    }

    /** What a screen reader hears after a change, since the chips update and the menu resets without a word. Empty until there is one. */
    public string $announcement = '';

    /**
     * Who can find every schedule of one offering, chosen from the menu in its header and sent by its Apply button.
     *
     * `$group` is the key the page already groups by (a trip group, or `solo-{id}` for a trip with no group) and
     * `$choice` is `public`, `link`, or `followers:` plus a key of Visibility::WINDOWS. The trips are looked up
     * among the signed-in host's own, so another host's key matches nothing, and a choice the menu does not
     * offer changes nothing. One UPDATE writes one opening date, so the schedules cannot disagree on it.
     * Only a change that happened is announced, and the announcement counts every schedule still up, whatever tab is
     * showing. A taken-down one is written with the rest, so it would come back listed like its offering, but nobody can
     * see it, so it is not counted. With none still up there is no menu, and a call from an older page changes nothing.
     */
    public function setVisibility(string $group, string $choice): void
    {
        [$visibility, $window] = array_pad(explode(':', $choice, 2), 2, null);

        $offered = match ($visibility) {
            Visibility::PUBLIC, Visibility::LINK => $window === null,
            Visibility::FOLLOWERS => array_key_exists((string) $window, Visibility::WINDOWS),
            default => false,
        };

        if (! $offered) {
            return;
        }

        $trips = Trip::where('host_id', Auth::id())
            ->when(
                str_starts_with($group, 'solo-'),
                fn ($q) => $q->whereKey((int) substr($group, 5)),
                fn ($q) => $q->where('trip_group_id', $group),
            )
            ->get(['id', 'title', 'status']);

        $up = $trips->reject->isTakenDown();

        if ($up->isEmpty()) {
            return;
        }

        $listing = [
            'visibility' => $visibility,
            'public_at' => $visibility === Visibility::FOLLOWERS ? Visibility::opensAt($window) : null,
        ];

        Trip::whereKey($trips->modelKeys())->update($listing);

        // An unsaved copy that carries the new listing, so the chip's own wording says what was heard, as the row will show it.
        $trip = $up->first()->forceFill($listing);
        $now = Visibility::chip($trip) ?? Visibility::CATALOG[Visibility::PUBLIC];
        $this->announcement = 'Who can see '.self::reach($trip->title, $up->count()).": {$now}.";
    }

    /**
     * What a choice made on an offering's control reaches, in the control's own words.
     *
     * Every schedule of the offering still up, which is more than the tab in view may show: the Past tab lists the dates
     * that have run, and setVisibility() writes the dates still to come along with them.
     */
    private static function reach(string $title, int $schedules): string
    {
        return $schedules === 1 ? "this schedule of {$title}" : "all {$schedules} schedules of {$title}";
    }

    /**
     * How an offering is listed, read off every schedule of it that is still up: the same words the host sees beside a trip, the
     * kind they stand for, and which choice (if any) is already the current one.
     *
     * The menu writes to every schedule, so this reads every one, the dates the tab hides included. Schedules that are listed
     * differently (a host can edit one on its own) read as mixed, and each of those is flagged on its own row. Null when none is
     * up: nobody can see a taken-down trip, so there is nothing to say and nothing to change.
     *
     * @param  Collection<int, Trip>  $dates
     * @return array{label: string, kind: string, mixed: bool, current: string}|null
     */
    private static function listing(Collection $dates): ?array
    {
        $up = $dates->reject->isTakenDown();

        if ($up->isEmpty()) {
            return null;
        }

        $labels = $up->map(fn (Trip $t) => Visibility::chip($t) ?? Visibility::CATALOG[Visibility::PUBLIC])->unique();
        $mixed = $labels->count() > 1;
        $kind = $mixed ? 'mixed' : $up->first()->effectiveVisibility();

        return [
            'label' => $mixed ? 'Differs by schedule' : $labels->first(),
            'kind' => $kind,
            // A followers-first window is not stored, only the date it ends, so none of the three windows is "the current one".
            'current' => in_array($kind, [Visibility::PUBLIC, Visibility::LINK], true) ? $kind : '',
            'mixed' => $mixed,
        ];
    }

    /** Whether the words typed are on the trip: its title, the place it goes to, every stop and the province of each. */
    private function isFound(Trip $trip, string $term): bool
    {
        $places = $trip->destinations->pluck('place')->push($trip->place)->filter();

        return PlaceNames::found($term, $trip->title, ...$places->flatMap(fn ($place) => [$place->name, Provinces::label((string) $place->province)])->all());
    }

    public function render()
    {
        $all = Trip::where('host_id', Auth::id())
            /*
             * Seats held, summed in SQL on the eager load.
             *
             * One extra query for the whole page rather than heldCount() per row, which is what
             * calling it in the loop would have cost. The row shows it because the space beside
             * the date was empty and "how full is this date" is the first thing a host looks for.
             */
            ->with([
                'departure' => fn ($q) => $q->withSum(
                    ['reservations as seats_held' => fn ($r) => $r->whereIn('status', Reservation::HOLDING)],
                    'party_size',
                ),
                'place',
                'destinations.place',
            ])
            ->withCount('reviews')
            ->get()
            ->sortBy(fn ($t) => $t->departure?->starts_at ?? $t->created_at);

        $term = trim($this->search);

        $trips = $all
            ->when($term !== '', fn ($c) => $c->filter(fn ($t) => $this->isFound($t, $term)))
            ->when($this->filter === 'upcoming', fn ($c) => $c->filter(fn ($t) => $t->departure?->starts_at?->isFuture()))
            ->when($this->filter === 'past', fn ($c) => $c->filter(fn ($t) => $t->departure?->starts_at?->isPast()));

        $groupKey = fn ($t) => $t->trip_group_id ?: 'solo-'.$t->id;
        $groups = $trips->groupBy($groupKey);
        $everySchedule = $all->groupBy($groupKey);
        $up = $all->reject->isTakenDown()->countBy($groupKey);

        // What each date has brought in, and how many proofs of payment wait on it, in two queries for the whole page.
        $departureIds = $trips->map(fn ($t) => $t->departure?->id)->filter()->values();
        $standing = $departureIds->isEmpty() ? collect() : Reservation::query()
            ->whereIn('trip_departure_id', $departureIds)->where('status', 'confirmed')
            ->with(['departure.trip.priceTiers', 'departure.trip.host', 'paymentSubmissions', 'latestPayment'])
            ->get()->groupBy('trip_departure_id')->map(fn ($bookings) => FinanceReport::standing($bookings));
        $toReview = $departureIds->isEmpty() ? collect() : PaymentSubmission::pending()
            ->whereHas('reservation', fn ($r) => $r->whereIn('trip_departure_id', $departureIds))
            ->with('reservation:id,trip_departure_id')->get()->countBy(fn ($p) => $p->reservation->trip_departure_id);

        $missingPayment = PaymentDetails::missing(Auth::user()->hostProfile?->payment_methods);

        // Only while it can be opened: a held trip has no public page worth sending anyone to, and the hold notice says so. Nor
        // has one that was taken down since, and its link is not handed out again on a page they open a second time.
        $publishedTrip = $this->justPublished && $missingPayment === []
            ? $all->first(fn ($t) => $t->id == $this->justPublished && ! $t->isTakenDown())
            : null;

        // A key that is not on this tab (another filter, a search, a stale link) opens the first trip instead of nothing.
        $chosen = $this->open !== '' && $groups->has($this->open);

        return view('livewire.host.trips.index', [
            'current' => $chosen ? $this->open : $groups->keys()->first(),
            // A phone shows the list, or the open trip once one is chosen. From lg both show.
            'chosen' => $chosen,
            // A host without usable payment details has none of their trips shown to anyone (Trip::scopePayable).
            'onHold' => $missingPayment !== [],
            'missingPayment' => $missingPayment,
            'publishedTrip' => $publishedTrip,
            'publishedCount' => $all->where('status', 'published')->count(),
            // A free host's places in use against the limit; null with Premium, which has none.
            'placesInUse' => Auth::user()->isPremium() ? null : count(HostPlaceLimit::inUse(Auth::user())),
            // Trips published together are one offering with several schedules, so they
            // group under a single heading rather than repeating identically down the page.
            'groups' => $groups,
            'listing' => $groups->map(fn ($group, $key) => self::listing($everySchedule[$key])),
            'standing' => $standing,
            'toReview' => $toReview,
            'currency' => Auth::user()->hostProfile?->currency ?? 'PHP',
            // What each offering's menu and Apply button say they reach: all of its schedules still up, counted before
            // the tab hid any, because setVisibility() reaches them all. The header's own count stays the tab's.
            // Null where none is up, and that offering draws no menu.
            'reach' => $groups->map(fn ($group, $key) => $up->has($key) ? self::reach($group->first()->title, $up[$key]) : null),
            'counts' => [
                'upcoming' => Trip::where('host_id', Auth::id())->whereHas('departures', fn ($q) => $q->where('starts_at', '>', now()))->count(),
                'past' => Trip::where('host_id', Auth::id())->whereHas('departures', fn ($q) => $q->where('starts_at', '<=', now()))->count(),
                'all' => Trip::where('host_id', Auth::id())->count(),
            ],
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · My trips']);
    }
}
