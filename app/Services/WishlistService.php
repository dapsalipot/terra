<?php

namespace App\Services;

use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Models\WishlistPlace;
use App\Support\Provinces;
use App\Support\VisitedProvinces;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * The wishlist's rules: what a joiner wants to hear about, which dates that turns up, and what they have been told.
 *
 * A target is a saved place, a saved province or a followed host. A trip runs on one date, so a
 * trip here is one date.
 */
class WishlistService
{
    /** Where a guest's save waits, in their session, until they sign in. */
    private const PENDING = 'wishlist.pending';

    /** Saving is a joiner's: a host or staff account has no wishlist. */
    public static function isFor(?User $user): bool
    {
        return $user?->role === 'joiner';
    }

    /** @return array{places: list<int>, provinces: list<string>, hosts: list<int>} */
    public function targets(User $user): array
    {
        $saves = WishlistPlace::where('user_id', $user->id)->get(['place_id', 'province']);

        return [
            'places' => $saves->pluck('place_id')->filter()->values()->all(),
            'provinces' => $saves->pluck('province')->filter()->values()->all(),
            'hosts' => $user->following()->pluck('users.id')->all(),
        ];
    }

    /**
     * The dates `$user` can book now that answer `$targets`, or their own saves and follows when none are given.
     * "Can book" is what a listing shows them, not left or called off, with a seat, and none already theirs.
     *
     * @param  ?array{places?: list<int>, provinces?: list<string>, hosts?: list<int>}  $targets
     * @return Collection<int, Trip>
     */
    public function matches(User $user, ?array $targets = null): Collection
    {
        ['places' => $places, 'provinces' => $provinces, 'hosts' => $hosts] = ($targets ?? $this->targets($user))
            + ['places' => [], 'provinces' => [], 'hosts' => []];

        if (! $places && ! $provinces && ! $hosts) {
            return new Collection;
        }

        $held = fn ($reservations) => $reservations->whereIn('status', Reservation::HOLDING);

        return Trip::listedFor($user)
            ->notDeparted()
            ->where(fn ($q) => $q
                ->whereIn('trips.place_id', $places)
                ->orWhereIn('trips.id', DB::table('trip_destinations')->select('trip_id')->whereIn('place_id', $places))
                ->orWhereIn('trips.id', VisitedProvinces::tripProvinces()->whereIn('province', $provinces)->select('trip_id'))
                ->orWhereIn('trips.host_id', $hosts))
            ->whereDoesntHave('departures.reservations', fn ($r) => $held($r->where('joiner_id', $user->id)))
            ->with(['place', 'host', 'destinations', 'departures' => fn ($d) => $d->withSum(['reservations as seats_held' => $held], 'party_size')])
            ->get()
            ->filter(fn (Trip $trip) => $trip->departures->contains(fn ($date) => $date->capacity > (int) $date->seats_held))
            ->values();
    }

    /**
     * Matching dates as the list and the email show them: those published together as one, the soonest first.
     *
     * @param  Collection<int, Trip>  $trips  as matches() returns them
     * @return SupportCollection<int, array{trip: Trip, ids: list<int>, dates: int}>
     */
    public function offerings(Collection $trips): SupportCollection
    {
        $leaves = fn (Trip $trip) => $trip->departures->min('starts_at')->timestamp;

        return $trips->toBase()
            ->sortBy($leaves)
            // The grouping Trip::collapseSchedules() uses, keeping every date's id: each is told on its own.
            ->groupBy(fn (Trip $trip) => $trip->trip_group_id ?: 'solo-'.$trip->id)
            ->map(fn (SupportCollection $dates) => ['trip' => $dates->first(), 'ids' => $dates->pluck('id')->all(), 'dates' => $dates->count()])
            ->values();
    }

    /** How many offerings hold a date `$user` has not seen. */
    public function newCount(User $user): int
    {
        $offerings = $this->offerings($this->matches($user));
        $unseen = $this->unseen($user, $offerings->flatMap(fn (array $offering) => $offering['ids'])->all());

        return $offerings->filter(fn (array $offering) => array_intersect($offering['ids'], $unseen))->count();
    }

    /** Save a place or a province, one of the two. What is already listed for it is not news, so it is recorded as told. */
    public function save(User $user, ?int $placeId = null, ?string $province = null): void
    {
        if (! self::isFor($user) || ($placeId === null) === ($province === null)
            || ($province !== null && Provinces::label($province) === null)
            // Staff can merge or delete a place while a guest's save waits, or while a page showing it is open.
            || ($placeId !== null && ! Place::whereKey($placeId)->exists())) {
            return;
        }

        $wish = WishlistPlace::firstOrCreate(['user_id' => $user->id, 'place_id' => $placeId, 'province' => $province]);

        if ($wish->wasRecentlyCreated) {
            // Only what was just saved: a date still waiting to be emailed from another save must not be swallowed.
            $this->baseline($user, $placeId !== null ? ['places' => [$placeId]] : ['provinces' => [$province]]);
        }
    }

    public function hold(?int $placeId, ?string $province): void
    {
        session()->put(self::PENDING, ['place_id' => $placeId, 'province' => $province]);
    }

    /** Make the save a guest left, now that they are signed in. It is dropped for an account that has no wishlist. */
    public function claimPending(User $user): void
    {
        if ($wish = session()->pull(self::PENDING)) {
            $this->save($user, $wish['place_id'], $wish['province']);
        }
    }

    public function remove(User $user, ?int $placeId = null, ?string $province = null): void
    {
        $this->wish($user, $placeId, $province)->delete();
    }

    public function saved(User $user, ?int $placeId = null, ?string $province = null): bool
    {
        return $this->wish($user, $placeId, $province)->exists();
    }

    /**
     * Record that `$user` has been told about these dates, and with `$mark` how: `emailed_at` or `seen_at`.
     *
     * @param  list<int>  $tripIds
     */
    public function tell(User $user, array $tripIds, ?string $mark = null): void
    {
        if (! $tripIds) {
            return;
        }

        DB::table('wishlist_alerts')->insertOrIgnore(array_map(
            fn (int $tripId) => ['user_id' => $user->id, 'trip_id' => $tripId, 'created_at' => now()],
            array_values($tripIds),
        ));

        if ($mark !== null) {
            $this->alerts($user, $tripIds)->whereNull($mark)->update([$mark => now()]);
        }
    }

    /**
     * @param  Collection<int, Trip>  $trips
     * @return Collection<int, Trip> those `$user` has not been told about
     */
    public function untold(User $user, Collection $trips): Collection
    {
        $told = $this->alerts($user, $trips->modelKeys())->pluck('trip_id')->flip();

        return $trips->reject(fn (Trip $trip) => $told->has($trip->id))->values();
    }

    /**
     * @param  list<int>  $tripIds
     * @return list<int> those `$user` has not seen in the list
     */
    public function unseen(User $user, array $tripIds): array
    {
        if (! $tripIds) {
            return [];
        }

        return array_values(array_diff($tripIds, $this->alerts($user, $tripIds)->whereNotNull('seen_at')->pluck('trip_id')->all()));
    }

    /** Record what matches now as told: it was already listed, so it is never emailed. */
    public function baseline(User $user, ?array $targets = null): void
    {
        $this->tell($user, $this->matches($user, $targets)->modelKeys());
    }

    /** The same for every follow that already exists, run once by the migration that brings the wishlist in. */
    public function baselineFollows(): void
    {
        User::where('role', 'joiner')->whereHas('following')
            ->chunkById(100, fn ($joiners) => $joiners->each(fn (User $joiner) => $this->baseline($joiner)));
    }

    /** Staff merged one place into another: its saves go with it. Where a joiner had both, the save of the one kept stays. */
    public function movePlace(int $from, int $into): void
    {
        $both = WishlistPlace::where('place_id', $into)->pluck('user_id');
        WishlistPlace::where('place_id', $from)->whereIn('user_id', $both)->delete();
        WishlistPlace::where('place_id', $from)->update(['place_id' => $into]);
    }

    /** This one save. A null column is matched as null, so a place's save and a province's never meet. */
    private function wish(User $user, ?int $placeId, ?string $province)
    {
        return WishlistPlace::where(['user_id' => $user->id, 'place_id' => $placeId, 'province' => $province]);
    }

    /** @param  list<int>  $tripIds */
    private function alerts(User $user, array $tripIds)
    {
        return DB::table('wishlist_alerts')->where('user_id', $user->id)->whereIn('trip_id', $tripIds);
    }
}
