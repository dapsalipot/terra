<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Post;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Discover in a real browser: scrolling that loads more, the reviews panel over the feed, booking, and a very small phone.
 * (Dusk classes do not see the Pest helpers, so the data is built here.)
 */
class DiscoverFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const SCREENS = 'document.querySelectorAll(\'[data-discover] section[dusk^="screen-"]\')';

    private const FEED = "document.querySelector('[x-ref=feed]')";

    /**
     * A joiner who follows a host, and that host's tagged photo posts, newest first.
     *
     * @return array{0: User, 1: User, 2: list<Post>}
     */
    private function feedFor(int $posts, string $caption = 'Climb'): array
    {
        Storage::disk('public')->put('posts/dusk-demo.jpg', file_get_contents(public_path('images/stock/pulag-summit.jpg')));

        $host = User::factory()->create(['role' => 'host', 'handle' => 'dusk-host', 'name' => 'Dusk Hosts']);
        HostProfile::factory()->for($host)->create(['rating' => 4.7]);
        $joiner = User::factory()->create(['role' => 'joiner']);
        $joiner->follow($host);

        $made = [];
        foreach (range(1, $posts) as $n) {
            $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
            TripDeparture::factory()->create(['trip_id' => $trip->id]);
            $post = Post::factory()->create([
                'host_id' => $host->id, 'trip_id' => $trip->id, 'in_discover' => true,
                'body' => $posts > 1 ? "{$caption} {$n}" : $caption, 'created_at' => now()->subMinutes($n),
            ]);
            $post->images()->create(['path' => 'posts/dusk-demo.jpg', 'position' => 0]);
            $made[] = $post;
        }

        return [$joiner, $host, $made];
    }

    public function test_scrolling_loads_more_screens(): void
    {
        [$joiner] = $this->feedFor(10);

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $joiner) {
                $browser->loginAs($joiner)->visit('/discover')->waitFor('@discover')
                    ->waitUntil(self::SCREENS.'.length === 8');

                // the third screen from the end comes into view, so the next batch is asked for
                $browser->script(self::FEED.'.scrollTop = '.self::FEED.'.clientHeight * 5');
                $browser->waitUntil(self::SCREENS.'.length === 10');

                $browser->script(self::FEED.'.scrollTop = '.self::FEED.'.scrollHeight');
                $browser->waitFor('@discover-end');
            });
        });
    }

    public function test_opening_and_closing_reviews_keeps_the_place_and_the_focus(): void
    {
        [$joiner, , $posts] = $this->feedFor(4);
        Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $posts[1]->trip_id, 'body' => 'Lovely climb']);
        $screen = "[dusk=\"screen-post-{$posts[1]->id}\"]";

        $this->browse(function (Browser $browser) use ($joiner, $screen) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $joiner, $screen) {
                $browser->loginAs($joiner)->visit('/discover')->waitFor('@discover');
                $browser->script(self::FEED.'.scrollTop = '.self::FEED.'.clientHeight');
                $browser->pause(700);

                $top = fn () => round($browser->script("return document.querySelector('{$screen}').getBoundingClientRect().top")[0]);
                $before = $top();

                $browser->click("{$screen} [dusk=screen-stars]")
                    ->waitFor('@reviews-panel')
                    ->waitForText('Lovely climb')
                    ->waitUntil('!!document.activeElement.closest(\'[dusk="reviews-panel"]\')');

                $browser->keys('', '{escape}')
                    ->waitUntilMissing('@reviews-panel')
                    ->waitUntil("document.activeElement === document.querySelector('{$screen} [dusk=screen-stars]')");

                $this->assertEqualsWithDelta($before, $top(), 2, 'the feed moved while the reviews were open');
            });
        });
    }

    public function test_book_reaches_the_join_page(): void
    {
        [$joiner, , $posts] = $this->feedFor(2);
        $trip = $posts[0]->trip;

        $this->browse(function (Browser $browser) use ($joiner, $posts, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $joiner, $posts, $trip) {
                $browser->loginAs($joiner)->visit('/discover')->waitFor('@discover')
                    ->click("[dusk=\"screen-post-{$posts[0]->id}\"] [dusk=screen-book]")
                    ->waitForLocation("/t/{$trip->slug}/join");
            });
        });
    }

    public function test_a_320px_phone_fits_a_screen(): void
    {
        [$joiner] = $this->feedFor(1, str_repeat('A very long caption about a climb. ', 60));

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->onScreen($browser, 320, 568, true, function () use ($browser, $joiner) {
                $browser->loginAs($joiner)->visit('/discover')->waitFor('@discover')->waitUntil('document.fonts.status === "loaded"');

                $fit = $browser->script(<<<'JS'
                    const bar = document.querySelector('[data-tabbar]').getBoundingClientRect().top;
                    const screen = document.querySelector('[data-discover] section[dusk^="screen-"]');
                    return {
                        sideways: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                        parts: ['screen-host', 'screen-trip', 'screen-book', 'screen-stars'].map((hook) => {
                            const box = screen.querySelector(`[dusk=${hook}]`).getBoundingClientRect();
                            return { hook, inside: box.left >= 0 && box.right <= innerWidth && box.bottom <= bar + 0.5, tall: box.height >= 44 };
                        }),
                    };
                JS)[0];

                $this->assertSame(0, $fit['sideways']);

                foreach ($fit['parts'] as $part) {
                    $this->assertTrue($part['inside'] && $part['tall'], json_encode($part));
                }
            });
        });
    }
}
