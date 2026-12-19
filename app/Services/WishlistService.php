<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Models\WishlistPlace;
use App\Support\VisitedProvinces;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The wishlist's rules: what a joiner wants to hear about and which dates that turns up.
 *
 * A target is a saved place, a saved province or a followed host. A trip runs on one date, so a
 * trip here is one date.
 */
class WishlistService
{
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
}
