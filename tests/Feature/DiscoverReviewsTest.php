<?php

use App\Models\HostProfile;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Support\DiscoverReviews;
use App\Support\HostCards;
use App\Support\Visibility;
use Illuminate\Support\Facades\DB;

function reviewsHost(array $profile = [], ?string $handle = 'reviewed'): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => $handle]);
    HostProfile::factory()->for($host)->create($profile);

    return $host;
}

function tripReview(Trip $trip, array $attributes = []): Review
{
    return Review::factory()->create($attributes + ['reviewable_type' => Trip::class, 'reviewable_id' => $trip->id]);
}

it('lists the same written reviews as the host page, newest first', function () {
    $host = reviewsHost();
    $trip = discoverTrip([], $host);
    $other = discoverTrip();

    $oldest = tripReview($trip, ['body' => 'Oldest', 'created_at' => now()->subDays(3)]);
    $direct = Review::factory()->create(['reviewable_type' => User::class, 'reviewable_id' => $host->id, 'body' => 'About the host', 'created_at' => now()->subDays(2)]);
    $newest = tripReview($trip, ['body' => 'Newest', 'created_at' => now()->subDay()]);
    tripReview($trip, ['body' => 'Hidden', 'hidden_at' => now()]);
    tripReview($trip, ['body' => null]);
    tripReview($other, ['body' => "Someone else's host"]);
    Review::factory()->create(['reviewable_type' => User::class, 'reviewable_id' => $other->host_id, 'body' => "Someone else's page"]);

    $result = DiscoverReviews::for($host, null);

    expect(array_column($result['shown'], 'body'))->toBe(['Newest', 'About the host', 'Oldest'])
        ->and($result['count'])->toBe(3)
        ->and($result['shown'][0])->toMatchArray([
            'name' => $newest->joiner->name,
            'initials' => $newest->joiner->initials,
            'stars' => $newest->rating,
            'trip' => $trip->title,
            'reply' => null,
            'replied_on' => null,
        ]);
});

it('shows the latest 20 and counts them all', function () {
    $host = reviewsHost();
    $trip = discoverTrip([], $host);
    foreach (range(1, 25) as $n) {
        tripReview($trip, ['body' => "Review {$n}", 'created_at' => now()->subMinutes($n)]);
    }

    $result = DiscoverReviews::for($host, null);

    expect($result['shown'])->toHaveCount(20)
        ->and($result['count'])->toBe(25)
        ->and($result['shown'][0]['body'])->toBe('Review 1');
});

it('withholds the name of a trip the viewer could not find, and keeps the review', function () {
    $host = reviewsHost();
    $listed = discoverTrip(['title' => 'Listed Trip'], $host);
    $private = discoverTrip(['title' => 'Private Group Trip', 'visibility' => Visibility::LINK], $host);
    tripReview($listed, ['body' => 'About the listed one', 'created_at' => now()->subDay()]);
    tripReview($private, ['body' => 'About the private one']);

    $asGuest = collect(DiscoverReviews::for($host, null)['shown'])->keyBy('body');
    $asHost = collect(DiscoverReviews::for($host, $host)['shown'])->keyBy('body');

    expect($asGuest)->toHaveCount(2)
        ->and($asGuest['About the listed one']['trip'])->toBe('Listed Trip')
        ->and($asGuest['About the private one']['trip'])->toBeNull()
        ->and($asHost['About the private one']['trip'])->toBe('Private Group Trip');
});

it('carries a host reply', function () {
    $host = reviewsHost();
    $trip = discoverTrip([], $host);
    tripReview($trip, ['body' => 'Answered', 'reply_body' => 'Thank you, see you again.', 'replied_at' => now()->setDate(2026, 11, 5)]);

    expect(DiscoverReviews::for($host, null)['shown'][0])->toMatchArray(['reply' => 'Thank you, see you again.', 'replied_on' => '5 Nov 2026']);
});

it('has no rating or link when there is none, and gives them when there are', function () {
    $quiet = reviewsHost(['rating' => null], handle: null);
    $liked = reviewsHost(['rating' => 4.7], handle: 'liked');

    expect(DiscoverReviews::for($quiet, null))->toMatchArray(['rating' => null, 'count' => 0, 'host_url' => null, 'shown' => []])
        ->and(DiscoverReviews::for($liked, null))->toMatchArray(['rating' => '4.7', 'host_url' => route('hosts.show', $liked)]);
});

it('counts written reviews per host with no more than two queries', function () {
    $a = discoverTrip();
    $b = discoverTrip();
    $quiet = reviewsHost([], handle: 'quiet-host');
    Review::factory()->create(['reviewable_type' => User::class, 'reviewable_id' => $a->host_id, 'body' => 'About the host']);
    tripReview($a, ['body' => 'About the trip']);
    tripReview($a, ['body' => 'Hidden', 'hidden_at' => now()]);
    tripReview($a, ['body' => null]);
    tripReview($b, ['body' => 'Another host']);

    DB::enableQueryLog();
    $counts = HostCards::reviewCounts([$a->host_id, $b->host_id, $quiet->id]);
    $queries = count(DB::getQueryLog());

    expect($counts)->toBe([$a->host_id => 2, $b->host_id => 1, $quiet->id => 0])
        ->and($queries)->toBe(2);
});
