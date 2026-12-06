<?php

namespace App\Support;

use App\Models\Post;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * What the Discover page shows, and in what order.
 *
 * Two kinds of screen. A post screen is a host's wall post with photos, tagged to a trip they chose to share. A trip
 * screen is a trip's own uploaded photos, which fill in after the posts so the feed is never empty. Both need a trip
 * that is listed to the viewer with a date still open; dates published together count as one trip.
 *
 * The list is built on each visit from what exists, so a sell-out, a suspension or a followers-first window that ends
 * needs no syncing. Callers pass the keys they have been handed, and nothing repeats.
 */
class DiscoverFeed
{
    public const BATCH = 8;

    /** How many of the newest posts, and of the newest trips, are considered. */
    private const CAP = 200;

    /**
     * The next `$size` screens, none of whose keys is in `$seen`.
     *
     * @param  list<string>  $seen  `post-12` and `trip-34` keys already handed out
     * @return list<array<string, mixed>>
     */
    public static function next(?User $viewer, array $seen = [], int $size = self::BATCH): array
    {
        $follows = $viewer ? $viewer->following()->pluck('users.id')->all() : [];
        $booked = self::bookedTrips($viewer);
        $bookedGroups = $booked->map(fn (Trip $trip) => self::groupOf($trip))->unique()->all();
        $bookedPlaces = $booked->flatMap(fn (Trip $trip) => HostPlaceLimit::placesOf($trip))->unique()->all();

        $posts = self::posts($viewer, $bookedGroups);
        $trips = self::trips($viewer, $bookedGroups, [
            ...$posts->map(fn (Post $post) => self::groupOf($post->trip))->unique()->all(),
            ...self::seenGroups($seen),
        ]);

        $entries = array_merge(
            self::ordered($posts->map(fn (Post $post) => self::entry('post-'.$post->id, 'post', $post->trip, $post))->all(), $viewer, $follows, $bookedPlaces),
            self::ordered($trips->map(fn (Trip $trip) => self::entry('trip-'.$trip->id, 'trip', $trip, null))->all(), $viewer, $follows, $bookedPlaces),
        );

        $batch = array_slice(array_values(array_filter($entries, fn (array $entry) => ! in_array($entry['key'], $seen, true))), 0, $size);
        $reviews = HostCards::reviewCounts(array_column($batch, 'host_id'));

        return array_map(fn (array $entry) => self::screen($entry, $reviews), $batch);
    }

    /**
     * The groups of dates the keys already handed out showed. A trip's screen is keyed by the date it showed, and that can
     * change while the visitor scrolls (the date fills, or leaves), so the group is what says it has been shown.
     *
     * @param  list<string>  $seen
     * @return list<string>
     */
    private static function seenGroups(array $seen): array
    {
        $ids = fn (string $kind) => collect($seen)->filter(fn (string $key) => str_starts_with($key, $kind.'-'))
            ->map(fn (string $key) => (int) substr($key, strlen($kind) + 1))->all();

        $tripIds = [...$ids('trip'), ...($ids('post') ? Post::whereIn('id', $ids('post'))->pluck('trip_id')->filter()->all() : [])];

        return $tripIds === [] ? [] : Trip::whereIn('id', $tripIds)->get(['id', 'trip_group_id'])
            ->map(fn (Trip $trip) => self::groupOf($trip))->unique()->values()->all();
    }

    /** The trips the viewer holds a booking on, past ones included. */
    private static function bookedTrips(?User $viewer): Collection
    {
        if (! $viewer) {
            return collect();
        }

        return Reservation::where('joiner_id', $viewer->id)
            ->whereIn('status', Reservation::HOLDING)
            ->with('departure.trip.destinations')
            ->get()
            ->map(fn (Reservation $reservation) => $reservation->departure?->trip)
            ->filter()
            ->values();
    }

    /** Posts that qualify, newest first. */
    private static function posts(?User $viewer, array $bookedGroups): Collection
    {
        return Post::query()
            ->where('type', 'update')
            ->where('in_discover', true)
            ->whereHas('images')
            ->whereHas('trip', fn ($trip) => $trip->listedFor($viewer)->whereHas('openDepartures')->whereColumn('trips.host_id', 'posts.host_id'))
            ->with(['images', 'trip.host.hostProfile', 'trip.place.municipality', 'trip.destinations', 'trip.openDepartures'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::CAP)
            ->get()
            ->reject(fn (Post $post) => in_array(self::groupOf($post->trip), $bookedGroups, true));
    }

    /** One trip per group of dates, showing the soonest open date, unless a post or a booking already covers the group. */
    private static function trips(?User $viewer, array $bookedGroups, array $postGroups): Collection
    {
        return Trip::query()
            ->listedFor($viewer)
            ->whereHas('openDepartures')
            ->where(fn ($trip) => $trip->whereNotNull('cover_photo')->orWhereHas('photos'))
            ->with(['photos', 'host.hostProfile', 'place.municipality', 'destinations', 'openDepartures'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::CAP)
            ->get()
            ->groupBy(fn (Trip $trip) => self::groupOf($trip))
            ->reject(fn ($dates, $group) => in_array($group, $bookedGroups, true) || in_array($group, $postGroups, true))
            ->map(fn (Collection $dates) => $dates->sortBy(fn (Trip $trip) => $trip->openDepartures->first()->starts_at)->first())
            ->values();
    }

    /** Dates published together share a group; a trip on its own is a group of one. */
    private static function groupOf(Trip $trip): string
    {
        return (string) ($trip->trip_group_id ?: 'solo-'.$trip->id);
    }

    private static function entry(string $key, string $kind, Trip $trip, ?Post $post): array
    {
        $source = $post ?? $trip;

        return ['key' => $key, 'kind' => $kind, 'trip' => $trip, 'post' => $post, 'host_id' => $trip->host_id,
            'at' => $source->created_at->getTimestamp(), 'id' => $source->id];
    }

    /**
     * Followed hosts first, then trips with a place the viewer has not booked, then the rest. Newest first inside a
     * group, and a host does not follow themselves while the group has a screen from someone else.
     */
    private static function ordered(array $entries, ?User $viewer, array $follows, array $bookedPlaces): array
    {
        $entries = array_map(function (array $entry) use ($viewer, $follows, $bookedPlaces) {
            $entry['group'] = match (true) {
                in_array($entry['host_id'], $follows) => 0,
                $viewer !== null && array_diff(HostPlaceLimit::placesOf($entry['trip']), $bookedPlaces) !== [] => 1,
                default => 2,
            };

            return $entry;
        }, $entries);

        return collect($entries)
            ->groupBy('group')
            ->sortKeys()
            ->flatMap(fn (Collection $group) => self::mixed($group->sortBy([['at', 'desc'], ['id', 'desc']])->values()->all()))
            ->values()
            ->all();
    }

    /** The next screen comes from a different host than the last when there is one; otherwise the next in line. */
    private static function mixed(array $entries): array
    {
        $out = [];
        $last = null;

        while ($entries) {
            $pick = array_key_first($entries);

            foreach ($entries as $index => $entry) {
                if ($entry['host_id'] !== $last) {
                    $pick = $index;
                    break;
                }
            }

            $last = $entries[$pick]['host_id'];
            $out[] = $entries[$pick];
            unset($entries[$pick]);
        }

        return $out;
    }

    /** @param  array<int, int>  $reviews  written reviews per host id */
    private static function screen(array $entry, array $reviews): array
    {
        /** @var Trip $trip */
        $trip = $entry['trip'];
        /** @var ?Post $post */
        $post = $entry['post'];
        $host = $trip->host;
        $profile = $host->hostProfile;
        $place = $trip->place;
        $where = $place?->locationLabel();
        $cover = $trip->cover_photo ? [Storage::disk('public')->url($trip->cover_photo)] : [];

        return [
            'key' => $entry['key'],
            'kind' => $entry['kind'],
            'photos' => $post ? $post->images->map->url->all() : [...$cover, ...$trip->photos->map->url->all()],
            'words' => $post ? $post->body : $trip->title,
            'host' => [
                'id' => $host->id,
                'name' => $host->name,
                'initials' => $host->initials,
                'avatar' => $host->avatar_url,
                'url' => filled($host->handle) ? route('hosts.show', $host) : null,
            ],
            'trip' => [
                'title' => $trip->title,
                'place' => $place ? trim($place->name.($where ? ', '.$where : '')) : null,
                'date' => $trip->openDepartures->first()->starts_at->format('M j'),
                'price' => ($profile?->currency ?? 'PHP').' '.number_format($trip->current_price),
                'show' => route('trips.show', $trip),
                'join' => route('trips.join', $trip),
            ],
            'rating' => $profile?->rating !== null ? number_format((float) $profile->rating, 1) : null,
            'reviews' => (int) ($reviews[$host->id] ?? 0),
        ];
    }
}
