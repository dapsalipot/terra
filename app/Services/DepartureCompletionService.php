<?php

namespace App\Services;

use App\Models\Post;
use App\Models\TripDeparture;
use App\Support\Visibility;

class DepartureCompletionService
{
    /** Mark a departure completed and, for a trip that is public by now, auto-publish a recap to the host wall. */
    public function complete(TripDeparture $departure): void
    {
        if ($departure->status === 'completed') {
            return;
        }

        $departure->update(['status' => 'completed']);

        $trip = $departure->trip;

        // The recap names the trip on the host's public wall, so a trip only some people can find stays off it: a link-only
        // trip is for its own group, and a followers-first one is announced once its window has passed.
        if ($trip->effectiveVisibility() !== Visibility::PUBLIC) {
            return;
        }

        $guests = (int) $departure->reservations()->where('status', 'confirmed')->sum('party_size');

        Post::create([
            'host_id' => $trip->host_id,
            'trip_id' => $trip->id,
            'type' => 'recap',
            'body' => "Just wrapped {$trip->title} — {$guests} ".str('joiner')->plural($guests).' on the trail. Until the next one!',
        ]);
    }

    /**
     * Complete every departure whose last day is over (scheduled daily).
     *
     * The last day is the end date, or the start date for a trip with no end date, and it is over once it is a later day
     * in Manila. The job runs at 08:00 there, so a trip that ends today is completed tomorrow morning: completing it opens
     * the review box and posts "Just wrapped", which must not happen while the group is still on the trail. The dates are
     * calendar days that are stored as midnight, so they are compared as days, not as moments.
     */
    public function completePastDepartures(): int
    {
        $today = now(TripReminderService::TIMEZONE)->toDateString();

        $due = TripDeparture::whereIn('status', ['open', 'full'])
            ->whereRaw('date(coalesce(ends_at, starts_at)) < ?', [$today])
            ->get();

        $due->each(fn (TripDeparture $d) => $this->complete($d));

        return $due->count();
    }
}
