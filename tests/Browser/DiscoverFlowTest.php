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

    public function test_the_photo_dots_stay_put_while_swiping(): void
    {
        [$joiner, , $posts] = $this->feedFor(1);
        $posts[0]->images()->create(['path' => 'posts/dusk-demo.jpg', 'position' => 1]);

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $joiner) {
                $browser->loginAs($joiner)->visit('/discover')->waitFor('@discover');

                $dots = "document.querySelector('[data-discover] section[dusk^=\"screen-\"] i').parentElement";
                $left = fn () => round($browser->script("return {$dots}.getBoundingClientRect().left")[0]);
                $before = $left();

                $browser->script("const strip = document.querySelector('[data-discover] section[dusk^=\"screen-\"] img').parentElement; strip.scrollLeft = strip.clientWidth;");
                // the second dot becomes the long one, and the row stays where it was
                $browser->waitUntil("{$dots}.children[1].getBoundingClientRect().width > 12");

                $this->assertEqualsWithDelta($before, $left(), 1, 'the dots moved with the photos');
            });
        });
    }

    public function test_a_mouse_can_step_through_the_photos_on_a_wide_screen_and_a_phone_swipes(): void
    {
        [$joiner, , $posts] = $this->feedFor(1);
        $posts[0]->images()->create(['path' => 'posts/dusk-demo.jpg', 'position' => 1]);
        $strip = "document.querySelector('[data-discover] section[dusk^=\"screen-\"] img').parentElement";

        $this->browse(function (Browser $browser) use ($joiner, $strip) {
            $this->onScreen($browser, 1280, 800, false, function () use ($browser, $joiner, $strip) {
                $browser->loginAs($joiner)->visit('/discover')->waitFor('@discover')
                    ->assertVisible('@photo-next')->assertMissing('@photo-prev')
                    ->click('@photo-next')
                    ->waitUntil("{$strip}.scrollLeft >= {$strip}.clientWidth - 2")
                    ->assertVisible('@photo-prev')->assertMissing('@photo-next')
                    ->click('@photo-prev')
                    ->waitUntil("{$strip}.scrollLeft < 2");
            });

            // a phone has its thumb, so no buttons
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/discover')->waitFor('@discover')->assertMissing('@photo-next')->assertMissing('@photo-prev');
            });
        });
    }

    public function test_a_long_trip_title_is_held_to_two_lines(): void
    {
        Storage::disk('public')->put('posts/dusk-demo.jpg', file_get_contents(public_path('images/stock/pulag-summit.jpg')));
        $host = User::factory()->create(['role' => 'host', 'handle' => 'long-title-host']);
        HostProfile::factory()->for($host)->create();
        $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => str_repeat('Long ', 24), 'cover_photo' => 'posts/dusk-demo.jpg']);
        TripDeparture::factory()->create(['trip_id' => $trip->id]);

        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 568, true, function () use ($browser) {
                $browser->visit('/discover')->waitFor('@discover')->waitUntil('document.fonts.status === "loaded"');

                $title = $browser->script("return document.querySelector('[data-discover] section[dusk^=\"screen-trip-\"] p.text-xl').getBoundingClientRect().height")[0];

                $this->assertLessThanOrEqual(52, $title, 'the title runs past two lines');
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
