<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Every pop-up takes the keyboard with it: into the pop-up when it opens, round inside it under Tab, and, once Escape
 * closes it, back to what opened it. Screen frames are slowed throughout, as on a busy phone.
 */
class PopupKeyboardTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    /** With a pop-up just opened. $dialog is a JavaScript expression for it; $opener a selector for what opened it. */
    private function assertKeyboardFollows(Browser $browser, string $dialog, string $opener, string $what): void
    {
        $shown = "(() => { const pop = {$dialog}; return !! pop && pop.getClientRects().length > 0 })()";
        $inside = "(() => { const pop = {$dialog}; return !! pop && pop.contains(document.activeElement) })()";
        $browser->waitUntil($shown)->pause(700);

        $seen = ['moved in' => $browser->script("return {$inside}")[0], 'stayed in' => true];

        foreach (range(1, 20) as $tab) {
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);

            if (! $browser->script("return {$inside}")[0]) {
                $seen['stayed in'] = false;
                break;
            }
        }

        $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
        $seen['Escape closes'] = $this->settles($browser, "! {$shown}");
        $seen['came back'] = $this->settles($browser, "document.activeElement === document.querySelector('{$opener}')");
        $seen['page readable again'] = $this->settles($browser, "! document.querySelector('{$opener}').closest('[aria-hidden=true]')");

        $this->assertSame(['moved in' => true, 'stayed in' => true, 'Escape closes' => true, 'came back' => true, 'page readable again' => true], $seen, $what);
    }

    private function settles(Browser $browser, string $condition): bool
    {
        try {
            $browser->waitUntil($condition, 3);

            return true;
        } catch (TimeoutException) {
            return false;
        }
    }

    private function host(): User
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        return $host;
    }

    private function departure(User $host): TripDeparture
    {
        $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Mount Pulag Traverse', 'price' => 2000]);

        return TripDeparture::factory()->for($trip)->create(['capacity' => 20, 'starts_at' => now()->addWeek()]);
    }

    /** A guest's booking of two seats, so that either traveller can be edited or removed. */
    private function booking(TripDeparture $departure, string $status): Reservation
    {
        $booking = Reservation::factory()->for($departure, 'departure')->create([
            'joiner_id' => null, 'status' => $status, 'party_size' => 2,
            'contact_first_name' => 'Ada', 'contact_last_name' => 'Reyes', 'contact_email' => 'ada@example.com',
        ]);

        foreach ([['Ada', 'Reyes'], ['Tala', 'Cruz']] as $position => [$first, $last]) {
            ReservationParticipant::factory()->for($booking)->create([
                'position' => $position, 'first_name' => $first, 'last_name' => $last, 'birthday' => '1995-03-12',
            ]);
        }

        return $booking;
    }

    /** Scrolls an element to the middle of the screen, clear of anything pinned at the top or bottom, then clicks it. */
    private function clickInView(Browser $browser, string $dusk): Browser
    {
        $browser->script("document.querySelector('[dusk={$dusk}]').scrollIntoView({ block: 'center' })");

        return $browser->pause(300)->click("@{$dusk}");
    }

    /** The dialog around an element, by that element's dusk hook. */
    private function around(string $dusk): string
    {
        return "document.querySelector('[dusk={$dusk}]')?.closest('[role=dialog]')";
    }

    public function test_the_confirm_box(): void
    {
        $host = $this->host();
        $booking = $this->booking($departure = $this->departure($host), 'pending');

        $this->browse(function (Browser $browser) use ($host, $departure, $booking) {
            $browser->loginAs($host)->visit('/host/departures/'.$departure->id.'/roster')
                ->click('@open-'.$booking->id)->waitFor('@confirm-'.$booking->id)->script(self::SLOW_FRAMES);
            $browser->click('@confirm-'.$booking->id)->waitFor('@confirm-'.$booking->id.'-yes')->pause(700);

            // it never starts on the button that does the thing: one more Enter must not do it
            $browser->assertScript("document.activeElement.getAttribute('dusk') !== 'confirm-{$booking->id}-yes'", true);
            $this->assertKeyboardFollows($browser, $this->around('confirm-'.$booking->id.'-yes'), '[dusk=confirm-'.$booking->id.']', 'confirm box');
            $browser->logout();
        });

        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_the_payment_proof_viewer(): void
    {
        $host = $this->host();
        $booking = $this->booking($departure = $this->departure($host), 'payment_submitted');
        PaymentSubmission::factory()->for($booking)->create(['reference_no' => 'GC-88213', 'method' => 'GCash', 'submitted_at' => now()]);

        $this->browse(function (Browser $browser) use ($host, $departure, $booking) {
            $browser->loginAs($host)->visit('/host/departures/'.$departure->id.'/roster')
                ->click('@open-'.$booking->id)->waitFor('@modal-proof-'.$booking->id)->script(self::SLOW_FRAMES);
            $browser->click('@modal-proof-'.$booking->id);
            $this->assertKeyboardFollows($browser, "document.querySelector('[dusk=proof-modal]')", '[dusk=modal-proof-'.$booking->id.']', 'payment proofs');
            $browser->logout();
        });
    }

    public function test_the_spot_picker(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)->visit('/host/trips/create')->waitFor('@wizard-next');
            // the pickup points are on the wizard's last step
            $browser->script('window.Livewire.all()[0].$wire.set("step", 4)');
            $browser->waitFor('@card-pickup-points')->click('@card-pickup-points')->waitFor('@add-pickup')->pause(500)->script(self::SLOW_FRAMES);
            $this->clickInView($browser, 'add-pickup');
            $this->assertKeyboardFollows($browser, $this->around('pickup-blank'), '[dusk=add-pickup]', 'spot picker');
            $browser->logout();
        });
    }

    /** A signed-in joiner fills in the booking form, as far as the button that opens the check. */
    private function bookingForm(Browser $browser, TripDeparture $departure, User $joiner): Browser
    {
        $browser->loginAs($joiner)->visit('/t/'.$departure->trip->slug)->press('Join this trip')
            ->waitForText('Your details')
            ->type('@contact-phone', '09171234567')
            ->keys('@seat-0-birthday', '05', '14', '1996')
            ->type('@seat-0-ec-name', 'Rosa Reyes')
            ->type('@seat-0-ec-phone', '09171112222');

        return $browser;
    }

    public function test_the_check_before_booking_sheet(): void
    {
        $departure = $this->departure($this->host());
        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);

        $this->browse(function (Browser $browser) use ($departure, $joiner) {
            $this->bookingForm($browser, $departure, $joiner)->script(self::SLOW_FRAMES);
            $browser->click('@submit-registration');
            $this->assertKeyboardFollows($browser, "document.querySelector('[dusk=review-sheet]')", '[dusk=submit-registration]', 'check before booking');
            $browser->logout();
        });
    }

    public function test_closing_the_check_before_booking_sheet_lets_the_page_scroll_again(): void
    {
        $departure = $this->departure($this->host());
        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);

        $this->browse(function (Browser $browser) use ($departure, $joiner) {
            $this->bookingForm($browser, $departure, $joiner)->click('@submit-registration')->waitFor('@review-sheet')
                ->assertScript('getComputedStyle(document.body).overflow', 'hidden')
                ->press('Back')->waitUntilMissing('@review-sheet')->pause(500)
                ->assertScript("getComputedStyle(document.body).overflow !== 'hidden'", true)
                ->logout();
        });
    }

    public function test_the_calendar_day_panel(): void
    {
        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);
        $day = now()->addDay()->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($joiner, $day) {
            $browser->loginAs($joiner)->visit('/my-trips')->waitFor('@cal-free-'.$day)->script(self::SLOW_FRAMES);
            $this->clickInView($browser, 'cal-free-'.$day);
            $this->assertKeyboardFollows($browser, "document.querySelector('[dusk=cal-free-panel]')", '[dusk=cal-free-'.$day.']', 'calendar day panel');
            $browser->logout();
        });
    }

    public function test_the_edit_traveller_form(): void
    {
        $booking = $this->booking($this->departure($this->host()), 'pending');
        $second = $booking->participants()->where('position', 1)->firstOrFail();

        $this->browse(function (Browser $browser) use ($booking, $second) {
            $browser->visit('/r/'.$booking->public_token)->waitFor('@edit-participant-'.$second->id)->script(self::SLOW_FRAMES);
            $this->clickInView($browser, 'edit-participant-'.$second->id);
            $this->assertKeyboardFollows($browser, "document.querySelector('[dusk=edit-modal]')", '[dusk=edit-participant-'.$second->id.']', 'edit traveller');
        });
    }

    public function test_escape_still_closes_after_a_click_on_a_pop_up_s_text(): void
    {
        $host = $this->host();
        $booking = $this->booking($departure = $this->departure($host), 'payment_submitted');
        PaymentSubmission::factory()->for($booking)->create(['reference_no' => 'GC-88213', 'method' => 'GCash', 'submitted_at' => now()]);

        $this->browse(function (Browser $browser) use ($host, $departure, $booking) {
            $closed = fn (string $dialog) => "(() => { const pop = {$dialog}; return ! pop || pop.getClientRects().length === 0 })()";

            // the payment proofs: a click on the heading, as when reaching for the reference number, then Escape
            $browser->loginAs($host)->visit('/host/departures/'.$departure->id.'/roster')
                ->click('@open-'.$booking->id)->waitFor('@modal-proof-'.$booking->id)->click('@modal-proof-'.$booking->id)
                ->waitFor('@proof-modal')->pause(500)->click('[dusk=proof-modal] .sticky p');
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
            $this->assertTrue($this->settles($browser, $closed("document.querySelector('[dusk=proof-modal]')")), 'payment proofs');
            // and the booking panel underneath stays open
            $browser->assertVisible('@roster-drawer')->logout();
        });

        $pending = $this->booking($this->departure($host), 'pending');

        $this->browse(function (Browser $browser) use ($host, $pending) {
            $dialog = $this->around('confirm-'.$pending->id.'-yes');
            $browser->loginAs($host)->visit('/host/departures/'.$pending->trip_departure_id.'/roster')
                ->click('@open-'.$pending->id)->waitFor('@confirm-'.$pending->id)->click('@confirm-'.$pending->id)
                ->waitFor('@confirm-'.$pending->id.'-yes')->pause(500);
            $title = $browser->script("return {$dialog}.querySelector('h3').id")[0];
            $browser->click('#'.$title);
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
            $this->assertTrue($this->settles($browser, "(() => { const pop = {$dialog}; return pop.getClientRects().length === 0 })()"), 'confirm box');
            $browser->assertVisible('@roster-drawer')->logout();
        });
    }

    public function test_a_rejected_edit_keeps_the_keyboard_in_the_form(): void
    {
        $booking = $this->booking($this->departure($this->host()), 'pending');
        $second = $booking->participants()->where('position', 1)->firstOrFail();

        $this->browse(function (Browser $browser) use ($booking, $second) {
            $browser->visit('/r/'.$booking->public_token)->waitFor('@edit-participant-'.$second->id);
            $this->clickInView($browser, 'edit-participant-'.$second->id)->waitFor('@edit-modal')->pause(500);
            // an empty first name is refused, which redraws the form while it holds the keyboard
            $browser->script("const first = document.querySelector('[dusk=edit-first-name]'); first.value = ''; first.dispatchEvent(new Event('input', { bubbles: true }))");
            $browser->click('@update-participant')->waitForTextIn('@edit-modal', 'required')->pause(500);

            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
            $browser->assertScript("document.querySelector('[dusk=edit-modal]').contains(document.activeElement)", true);
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
            $this->assertTrue($this->settles($browser, "! document.querySelector('[dusk=edit-modal]')"), 'Escape closes');
            $this->assertTrue($this->settles($browser, "! document.querySelector('[dusk=edit-participant-{$second->id}]').closest('[aria-hidden=true]')"), 'page readable again');
        });
    }

    public function test_the_remove_traveller_box(): void
    {
        $booking = $this->booking($this->departure($this->host()), 'pending');
        $second = $booking->participants()->where('position', 1)->firstOrFail();

        $this->browse(function (Browser $browser) use ($booking, $second) {
            $browser->visit('/r/'.$booking->public_token)->waitFor('@remove-participant-'.$second->id)->script(self::SLOW_FRAMES);
            $this->clickInView($browser, 'remove-participant-'.$second->id);
            $this->assertKeyboardFollows($browser, "document.querySelector('[dusk=remove-confirm-modal]')", '[dusk=remove-participant-'.$second->id.']', 'remove traveller');
        });

        $this->assertSame(2, $booking->participants()->count());
    }
}
