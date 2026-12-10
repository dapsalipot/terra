<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The "?" beside a word: a tap opens its line where it stands, and a second tap, Escape or a tap anywhere else closes it, with the
 * keyboard left on the "?". Screen frames are slowed, as on a busy phone. It is tried on the booking page's sentence that asks for
 * proof of payment, which is also the one place a "?" has to sit inside a paragraph.
 */
class HintFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    /** A seat confirmed on the spot, with two days to send proof: the state in which the booking page asks for it. */
    private function awaitingProof(): Reservation
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline']);
        HostProfile::factory()->for($host)->create([
            'currency' => 'PHP',
            'payment_methods' => [['label' => 'GCash', 'detail' => '0917 000 1111', 'name' => 'Juan Cruz']],
        ]);
        $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 2000, 'auto_confirm' => true]);
        $departure = TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]);

        return Reservation::factory()->for($departure, 'departure')->create([
            'joiner_id' => null, 'status' => 'confirmed', 'confirmed_at' => now(), 'proof_due_at' => now()->addDays(2), 'party_size' => 1,
            'contact_first_name' => 'Ada', 'contact_last_name' => 'Reyes',
            'contact_email' => 'ada@example.com', 'contact_phone' => '09171234567',
        ]);
    }

    public function test_the_question_mark_opens_and_closes_every_way(): void
    {
        $reservation = $this->awaitingProof();

        $this->browse(function (Browser $browser) use ($reservation) {
            $mark = '[dusk="hint-proof-of-payment"]';

            $browser->resize(390, 844)->visit('/r/'.$reservation->public_token)->waitFor('@hint-proof-of-payment');
            $browser->script(self::SLOW_FRAMES);

            // closed to begin with, and 44 by 44 to hit although the mark itself is 20
            $browser->assertMissing('@hint-proof-of-payment-text')
                ->assertAttribute('@hint-proof-of-payment', 'aria-expanded', 'false')
                ->assertAttribute('@hint-proof-of-payment', 'aria-label', 'About Proof of payment')
                ->assertScript("(() => { const box = document.querySelector('{$mark}').getBoundingClientRect(); return box.width >= 44 && box.height >= 44 })()")
                ->assertScript("document.querySelector('{$mark}').firstElementChild.getBoundingClientRect().width === 20");

            // a tap opens it, and it says what the Glossary says
            $browser->click('@hint-proof-of-payment')->waitFor('@hint-proof-of-payment-text')
                ->assertSeeIn('@hint-proof-of-payment-text', 'Proof of payment')
                ->assertSeeIn('@hint-proof-of-payment-text', 'reference number')
                ->assertAttribute('@hint-proof-of-payment', 'aria-expanded', 'true');

            // it is a line of the page, not a layer over it: nothing sideways, and it stays inside the screen
            $browser->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
                ->assertScript("document.querySelector('[dusk=\"hint-proof-of-payment-text\"]').getBoundingClientRect().right <= window.innerWidth");

            // a second tap closes it
            $browser->click('@hint-proof-of-payment')->waitUntilMissing('@hint-proof-of-payment-text')
                ->assertAttribute('@hint-proof-of-payment', 'aria-expanded', 'false');

            // the keyboard: Enter opens it, Escape closes it and leaves the keyboard on the "?"
            $browser->script("document.querySelector('{$mark}').focus()");
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ENTER);
            $browser->waitFor('@hint-proof-of-payment-text');
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@hint-proof-of-payment-text')
                ->waitUntil("document.activeElement === document.querySelector('{$mark}')");

            // a tap anywhere else closes it, and a tap inside its own words does not
            $browser->click('@hint-proof-of-payment')->waitFor('@hint-proof-of-payment-text')
                ->click('@hint-proof-of-payment-text')->pause(400)->assertVisible('@hint-proof-of-payment-text')
                ->click('h1')->waitUntilMissing('@hint-proof-of-payment-text');
        });
    }
}
