<?php

namespace App\Support;

use App\Models\Review;
use App\Models\Trip;
use App\Models\User;

/**
 * A host's written reviews, for the panel that slides up over Discover.
 *
 * A trip that can still be booked has not run yet, so it has no reviews of its own; what a joiner can weigh is the host's
 * record. This is the set the host's page lists: visible reviews with text, of the host or of any of their trips.
 */
class DiscoverReviews
{
    /**
     * @return array{rating: ?string, count: int, host_url: ?string, shown: list<array{name: string, initials: string, stars: int, body: string, trip: ?string, reply: ?string, replied_on: ?string}>}
     */
    public static function for(User $host, ?User $viewer, int $limit = 20): array
    {
        $host->loadMissing('hostProfile');

        $reviews = Review::visible()
            ->with(['joiner', 'reviewable'])
            ->whereNotNull('body')
            ->where(fn ($q) => $q
                ->where(fn ($h) => $h->where('reviewable_type', User::class)->where('reviewable_id', $host->id))
                ->orWhere(fn ($t) => $t->where('reviewable_type', Trip::class)
                    ->whereIn('reviewable_id', $host->trips()->select('id'))))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)
            ->get();

        // A review names its trip only if this viewer could find that trip, as on the host's page. The review stays
        // either way, so a private group trip's name does not leak through what was said about it.
        $visible = $viewer?->id === $host->id ? Trip::published() : Trip::listedFor($viewer);
        $findable = $visible->whereIn('trips.id', $reviews->where('reviewable_type', Trip::class)->pluck('reviewable_id'))
            ->pluck('trips.id')->all();

        $rating = $host->hostProfile?->rating;

        return [
            'rating' => $rating !== null ? number_format((float) $rating, 1) : null,
            'count' => (int) (HostCards::extras([$host->id], $viewer)['reviews'][$host->id] ?? 0),
            'host_url' => filled($host->handle) ? route('hosts.show', $host) : null,
            'shown' => $reviews->map(fn (Review $review) => [
                'name' => $review->joiner->name,
                'initials' => $review->joiner->initials,
                'stars' => (int) $review->rating,
                'body' => $review->body,
                'trip' => $review->reviewable_type === Trip::class && in_array($review->reviewable_id, $findable)
                    ? $review->reviewable?->title
                    : null,
                'reply' => $review->hasReply() ? $review->reply_body : null,
                'replied_on' => $review->hasReply() ? $review->replied_at->format('j M Y') : null,
            ])->all(),
        ];
    }
}
