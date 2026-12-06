<?php

namespace Tests\Browser;

use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The lists a host or moderator works from narrow as they type: the box on My trips and Meetup points, the pin chips on
 * Meetup points and the low-rated chip on the admin reviews. Each waits for the list to change, because the server
 * answers a moment after the typing stops.
 */
class ListSearchFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function host(): User
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        return $host;
    }

    private function trip(User $host, string $title, string $place): Trip
    {
        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id, 'title' => $title, 'place_id' => Place::factory()->create(['name' => $place]),
        ]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek()]);

        return $trip;
    }

    public function test_my_trips_narrows_as_a_host_types_and_comes_back_when_it_is_cleared(): void
    {
        $host = $this->host();
        $pulag = $this->trip($host, 'Dawn climb', 'Mount Pulag');
        $surf = $this->trip($host, 'Surf week', 'Cloud Nine');

        $this->browse(function (Browser $browser) use ($host, $pulag, $surf) {
            $browser->loginAs($host)
                ->visit('/host/trips')
                ->waitFor('@search')
                // every trip is in the list down the side, however many dates the open one has
                ->assertVisible('@open-solo-'.$pulag->id)->assertVisible('@open-solo-'.$surf->id)
                // the place a trip goes to is searched, not only its title
                ->type('@search', 'mt pulag')
                ->waitUntilMissing('@open-solo-'.$surf->id)
                ->assertVisible('@open-solo-'.$pulag->id)
                // a word nothing has says so, and the button puts the list back
                ->clear('@search')->type('@search', 'zzz')
                ->waitFor('@no-match')
                ->assertSee('No trip matches')
                ->click('@clear-search')
                ->waitFor('@open-solo-'.$surf->id)
                ->assertVisible('@open-solo-'.$pulag->id)
                ->assertInputValue('@search', '');
        });
    }

    public function test_meetup_points_narrows_by_what_is_typed_and_by_the_pin_chips(): void
    {
        $host = $this->host();
        $pinned = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Cubao terminal', 'lat' => 14.622, 'lng' => 121.053]);
        $bare = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Baguio Victory Liner', 'note' => 'By the ticket booth']);

        $this->browse(function (Browser $browser) use ($host, $pinned, $bare) {
            $browser->loginAs($host)
                ->visit('/host/meetup-points')
                ->waitFor('@search')
                ->assertVisible('@edit-preset-'.$pinned->id)->assertVisible('@edit-preset-'.$bare->id)
                ->type('@search', 'ticket booth')
                ->waitUntilMissing('@edit-preset-'.$pinned->id)
                ->assertVisible('@edit-preset-'.$bare->id)
                // erased by key: clear() fires no input event, so the page would never hear it
                ->keys('@search', ...array_fill(0, strlen('ticket booth'), '{backspace}'))
                ->waitFor('@edit-preset-'.$pinned->id)
                // the chips say how many are in each, and picking one narrows the list
                ->assertSeeIn('@filter-pinned', '1')
                ->click('@filter-pinned')
                ->waitUntilMissing('@edit-preset-'.$bare->id)
                ->assertVisible('@edit-preset-'.$pinned->id)
                ->assertAttribute('@filter-pinned', 'aria-pressed', 'true')
                ->click('@filter-unpinned')
                ->waitUntilMissing('@edit-preset-'.$pinned->id)
                ->assertVisible('@edit-preset-'.$bare->id);
        });
    }

    public function test_the_admin_reviews_narrow_to_the_low_rated_ones_and_to_a_joiner_by_name(): void
    {
        $host = $this->host();
        $ana = User::factory()->create(['role' => 'joiner', 'name' => 'Ana Dela Cruz']);
        $ben = User::factory()->create(['role' => 'joiner', 'name' => 'Ben Santos']);
        $low = Review::create(['reviewable_type' => User::class, 'reviewable_id' => $host->id, 'joiner_id' => $ana->id, 'rating' => 1, 'body' => 'Late and rude']);
        $high = Review::create(['reviewable_type' => User::class, 'reviewable_id' => $host->id, 'joiner_id' => $ben->id, 'rating' => 5, 'body' => 'Lovely']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->browse(function (Browser $browser) use ($admin, $low, $high) {
            $browser->loginAs($admin)
                ->visit('/admin?tab=reviews')
                ->waitFor('@admin-review-'.$low->id)
                ->assertVisible('@admin-review-'.$high->id)
                ->click('@filter-low')
                ->waitUntilMissing('@admin-review-'.$high->id)
                ->assertVisible('@admin-review-'.$low->id)
                ->click('@filter-all')
                ->waitFor('@admin-review-'.$high->id)
                // the joiner who wrote it, not only the words
                ->type('@admin-search', 'ben santos')
                ->waitUntilMissing('@admin-review-'.$low->id)
                ->assertVisible('@admin-review-'.$high->id);
        });
    }
}
