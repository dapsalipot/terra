<?php

use App\Models\Post;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\DepartureCompletionService;

it('auto-publishes a recap post when a departure completes', function () {
    $host = User::factory()->create(['role' => 'host']);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Mount Rinjani Traverse']);
    $departure = TripDeparture::factory()->for($trip)->create(['status' => 'open']);
    Reservation::factory()->confirmed()->create(['trip_departure_id' => $departure->id, 'party_size' => 3]);

    app(DepartureCompletionService::class)->complete($departure);

    $post = Post::where('host_id', $host->id)->first();
    expect($departure->fresh()->status)->toBe('completed')
        ->and($post)->not->toBeNull()
        ->and($post->type)->toBe('recap')
        ->and($post->body)->toContain('Mount Rinjani Traverse')
        ->and($post->body)->toContain('3 joiners');
});

it('the departures:complete command finishes past trips', function () {
    $trip = Trip::factory()->published()->create();
    TripDeparture::factory()->for($trip)->create(['status' => 'open', 'ends_at' => now()->subDay()]);
    TripDeparture::factory()->for($trip)->create(['status' => 'open', 'ends_at' => now()->addWeek()]);

    $this->artisan('departures:complete')->expectsOutputToContain('Completed 1 departure(s).');

    expect(Post::where('type', 'recap')->count())->toBe(1);
});

/*
 * A trip's last day is the end date, or the start date for a trip with no end date, and it is over once it is a later day in
 * Manila. The job runs at 00:00 UTC, which is 08:00 there, so a trip that ends today is completed tomorrow morning: completing
 * it opens the review box and posts "Just wrapped" while the group is still on the trail.
 */
it('does not complete a trip on its last day, only the morning after', function () {
    $this->travelTo('2026-12-21 00:00:05');   // 08:00 on the 21st in Manila: the last day of a trip that began the 19th
    $departure = TripDeparture::factory()->for(Trip::factory()->published()->create())
        ->create(['status' => 'open', 'starts_at' => '2026-12-19', 'ends_at' => '2026-12-21']);

    $this->artisan('departures:complete')->expectsOutputToContain('Completed 0 departure(s).');

    expect($departure->fresh()->status)->toBe('open')
        ->and(Post::where('type', 'recap')->count())->toBe(0);

    $this->travelTo('2026-12-22 00:00:05');   // the morning after

    $this->artisan('departures:complete')->expectsOutputToContain('Completed 1 departure(s).');

    expect($departure->fresh()->status)->toBe('completed');
});

it('completes a day trip the morning after, even when the job runs in the first second of the day', function () {
    $this->travelTo('2026-12-21 00:00:00');
    $departure = TripDeparture::factory()->for(Trip::factory()->published()->create())
        ->create(['status' => 'open', 'starts_at' => '2026-12-20', 'ends_at' => null]);

    $this->artisan('departures:complete')->expectsOutputToContain('Completed 1 departure(s).');

    expect($departure->fresh()->status)->toBe('completed');
});

it('counts the last day in Manila, not in UTC', function () {
    $this->travelTo('2026-12-20 18:00:00');   // 02:00 on the 21st in Manila, still the 20th in UTC
    $over = TripDeparture::factory()->for(Trip::factory()->published()->create())
        ->create(['status' => 'open', 'starts_at' => '2026-12-20', 'ends_at' => null]);
    $running = TripDeparture::factory()->for(Trip::factory()->published()->create())
        ->create(['status' => 'open', 'starts_at' => '2026-12-20', 'ends_at' => '2026-12-21']);

    $this->artisan('departures:complete')->expectsOutputToContain('Completed 1 departure(s).');

    expect($over->fresh()->status)->toBe('completed')
        ->and($running->fresh()->status)->toBe('open');
});

// A recap names the trip on the host's public wall, so only a trip that is public by now gets one.
it('publishes the recap only for a trip that is public by now', function (Closure $listing, int $recaps) {
    $host = User::factory()->create(['role' => 'host']);
    $trip = $listing(Trip::factory()->published())->create(['host_id' => $host->id]);
    $departure = TripDeparture::factory()->for($trip)->create(['status' => 'open']);

    app(DepartureCompletionService::class)->complete($departure);

    // The departure completes either way: reviews and chat wait on it.
    expect($departure->fresh()->status)->toBe('completed')
        ->and(Post::where('host_id', $host->id)->where('type', 'recap')->count())->toBe($recaps);
})->with([
    'public' => [fn ($trip) => $trip, 1],
    'link only' => [fn ($trip) => $trip->linkOnly(), 0],
    'followers first, window still open' => [fn ($trip) => $trip->followersFirst(), 0],
    'followers first, window passed' => [fn ($trip) => $trip->followersFirst(now()->subDay()), 1],
]);

it('words the recap of a public trip as it always has', function () {
    $host = User::factory()->create(['role' => 'host']);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Mount Rinjani Traverse']);
    $departure = TripDeparture::factory()->for($trip)->create(['status' => 'open']);
    Reservation::factory()->confirmed()->create(['trip_departure_id' => $departure->id, 'party_size' => 3]);

    app(DepartureCompletionService::class)->complete($departure);

    expect(Post::where('host_id', $host->id)->sole())
        ->type->toBe('recap')
        ->trip_id->toBe($trip->id)
        ->body->toBe('Just wrapped Mount Rinjani Traverse — 3 joiners on the trail. Until the next one!');
});
