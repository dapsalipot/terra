<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The card that offers a new account the tour. It is only an offer: "Take the 1-minute tour" starts the tour and puts the card away,
 * "Skip" only puts the card away, and neither takes the page anywhere. Either way the account is marked, so the card does not come back,
 * and the keyboard is left on the card's own box, not on a button that is no longer there. Screen frames are slowed on the phone.
 */
class WelcomeFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    private const ON_BOX = "document.activeElement === document.querySelector('[dusk=\"welcome-root\"]')";

    public function test_taking_the_tour_walks_it_and_hands_the_keyboard_back(): void
    {
        $joiner = User::factory()->newAccount()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $browser->loginAs($joiner)->resize(390, 844)->visit('/my-trips')->waitFor('@welcome');
            $browser->script(self::SLOW_FRAMES);

            // each answer is a 44px button, on a phone as anywhere
            $browser->assertScript("[...document.querySelectorAll('[dusk=\"welcome-tour\"], [dusk=\"welcome-skip\"]')].every((b) => b.getBoundingClientRect().height >= 44)");

            $browser->click('@welcome-tour')->waitUntilMissing('@welcome')->waitFor('@coach')
                ->waitForTextIn('@coach-count', '1 of 5')->assertPathIs('/my-trips');

            // the card is answered at once, and stays answered
            $this->assertNotNull($joiner->fresh()->welcomed_at);

            // the tour has the keyboard, and gives it back to the box the card was in, which is where it was when the tour started
            $browser->waitUntil("document.querySelector('[dusk=\"coach\"]').contains(document.activeElement)");

            foreach (['2 of 5', '3 of 5', '4 of 5', '5 of 5'] as $count) {
                $browser->click('@coach-next')->waitForTextIn('@coach-count', $count);
            }

            $browser->click('@coach-next')->waitUntilMissing('@coach')->waitUntil(self::ON_BOX)
                ->assertScript("! document.body.classList.contains('overflow-hidden')");

            // not offered again
            $browser->visit('/my-trips')->pause(800)->assertMissing('@welcome');
        });
    }

    public function test_skipping_only_puts_the_card_away(): void
    {
        $host = User::factory()->newAccount()->host()->create();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)->resize(1440, 900)->visit('/host')->waitFor('@welcome')
                ->click('@welcome-skip')->waitUntilMissing('@welcome')->waitUntil(self::ON_BOX);

            $browser->pause(500)->assertMissing('@coach')->assertPathIs('/host');
            $this->assertNotNull($host->fresh()->welcomed_at);

            $browser->visit('/host')->pause(800)->assertMissing('@welcome');
        });
    }

    public function test_a_card_left_alone_is_there_next_time(): void
    {
        $joiner = User::factory()->newAccount()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $browser->loginAs($joiner)->resize(1440, 900)->visit('/my-trips')->waitFor('@welcome')
                ->visit('/help')->visit('/my-trips')->waitFor('@welcome');

            $this->assertNull($joiner->fresh()->welcomed_at);
        });
    }
}
