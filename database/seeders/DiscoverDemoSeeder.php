<?php

namespace Database\Seeders;

use App\Models\Post;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripPhoto;
use App\Services\ReviewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Something for Discover to show on a local site: photos on some open trips, a few tagged photo posts, and written reviews
 * (with a host reply or two) from people who went. The pictures are the site's stock ones, copied to the public disk as a
 * host's uploads would be. Run after FakeDataSeeder; each part is skipped once it has been done.
 */
class DiscoverDemoSeeder extends Seeder
{
    private const PICTURES = ['pulag-summit', 'pulag-clouds', 'pulag-hills', 'pulag-range', 'hike-1', 'hike-2', 'island-1', 'beach-1', 'surf-1', 'city-1'];

    private const CAPTIONS = [
        'Sea of clouds from the summit on our last climb. Come and see it on the next one.',
        'Golden hour on the ridge. The next group walks it soon.',
        'Calm water and an early start. Island hopping, the way it should be.',
        'The first coffee at camp tastes better than any other.',
        'Our guides know every turn of this trail, so you only have to enjoy it.',
        'A long morning, a longer view, and nobody in a hurry.',
    ];

    private const REVIEWS = [
        'Well paced, and the guides waited for everyone. The sunrise was worth the early start.',
        'Clear meet-up details and we left on time. I would join this host again.',
        'My first group trip. Everyone was friendly and I felt safe the whole way.',
        'Great views and good company. The trail was harder than I expected, so train a little first.',
        'Organised from the first message to the last. Nothing was left to chance.',
        'The group was small enough that the host knew everyone by name.',
    ];

    private const REPLIES = [
        'Thank you! See you on the next one.',
        'Glad you enjoyed it, and thanks for the kind words.',
    ];

    public function run(): void
    {
        foreach (self::PICTURES as $name) {
            Storage::disk('public')->put("demo/{$name}.jpg", file_get_contents(public_path("images/stock/{$name}.jpg")));
        }

        $trips = Trip::published()->whereHas('openDepartures')->orderBy('id')->get();

        // a cover for each of the first trips, and a gallery of two for every other one
        foreach ($trips->take(14) as $i => $trip) {
            $trip->update(['cover_photo' => 'demo/'.self::PICTURES[$i % count(self::PICTURES)].'.jpg']);

            if ($i % 2 === 0 && $trip->photos()->doesntExist()) {
                foreach ([1, 2] as $n) {
                    TripPhoto::create(['trip_id' => $trip->id, 'path' => 'demo/'.self::PICTURES[($i + $n) % count(self::PICTURES)].'.jpg', 'position' => $n - 1]);
                }
            }
        }

        // tagged photo posts from different hosts, one of them with two photos
        $have = Post::where('in_discover', true)->count();
        $postTrips = $trips->unique('host_id')->values()->slice($have, max(0, count(self::CAPTIONS) - $have));

        foreach ($postTrips as $i => $trip) {
            $post = Post::create([
                'host_id' => $trip->host_id, 'trip_id' => $trip->id, 'type' => 'update', 'in_discover' => true,
                'body' => self::CAPTIONS[$i], 'created_at' => now()->subHours($i * 7 + 1),
            ]);
            $post->images()->create(['path' => 'demo/'.self::PICTURES[($i + 3) % count(self::PICTURES)].'.jpg', 'position' => 0]);

            if ($i === 1) {
                $post->images()->create(['path' => 'demo/'.self::PICTURES[($i + 5) % count(self::PICTURES)].'.jpg', 'position' => 1]);
            }
        }

        // written reviews, only from joiners with a confirmed booking on a trip that has run, as the app requires
        $reviews = app(ReviewService::class);
        $written = 0;
        $already = Review::whereNotNull('body')->exists();

        Reservation::where('status', 'confirmed')->whereNotNull('joiner_id')->when($already, fn ($q) => $q->whereRaw('1 = 0'))
            ->whereHas('departure', fn ($d) => $d->where('status', 'completed'))
            ->with('departure.trip.host', 'joiner')->get()
            ->each(function (Reservation $booking) use ($reviews, &$written) {
                if ($written >= 12) {
                    return;
                }

                $trip = $booking->departure->trip;
                $reviews->record($booking->joiner, $trip, ['trip' => 4 + $written % 2, 'host' => 4 + $written % 2, 'place' => 5], self::REVIEWS[$written % count(self::REVIEWS)]);

                if ($written % 5 === 0) {
                    $reviews->reply(Review::where('joiner_id', $booking->joiner_id)->where('reviewable_type', Trip::class)->where('reviewable_id', $trip->id)->first(), $trip->host, self::REPLIES[$written % count(self::REPLIES)]);
                }

                $written++;
            });

        $this->command?->info(sprintf('Discover demo: %d posts, %d reviews.', Post::where('in_discover', true)->count(), $written));
    }
}
