<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ReserveFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function publishedDeparture(): TripDeparture
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline']);
        HostProfile::factory()->for($host)->create([
            'currency' => 'PHP',
            'payment_methods' => [['label' => 'Bank transfer', 'name' => 'Ridgeline Trails', 'detail' => '•••• 4821']],
        ]);
        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id, 'title' => 'Mount Rinjani Traverse', 'price' => 180,
        ]);

        return TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]);
    }

    public function test_the_home_page_opens_on_a_search_and_the_trips_row(): void
    {
        $this->publishedDeparture();

        $this->browse(function (Browser $browser) {
            $browser->visit('/')
                ->waitForText('Find your next group trip')
                ->assertPresent('@home-search')
                ->scrollIntoView('@departing-soon')
                ->waitForText('Departing soon');
        });
    }

    public function test_a_guest_clicking_join_is_asked_to_sign_up_and_comes_back_to_register(): void
    {
        $departure = $this->publishedDeparture();
        $join = '/t/'.$departure->trip->slug.'/join';

        $this->browse(function (Browser $browser) use ($departure, $join) {
            $browser->visit('/t/'.$departure->trip->slug)
                ->assertSee('Mount Rinjani Traverse')
                ->press('Join this trip')
                ->waitFor('@account-wall')
                ->assertPathIs($join)
                // nothing to book with until there is an account
                ->assertMissing('@submit-registration')
                ->assertMissing('@contact-first')
                ->click('@join-signup')
                ->waitForLocation('/register')
                ->assertSee('Create an account or log in to finish registering for Mount Rinjani Traverse')
                ->type('#name', 'Ada Reyes')
                ->type('#email', 'ada@example.com')
                ->type('#password', 'password123')
                ->type('#password_confirmation', 'password123')
                ->click('@register-submit')
                // straight back to the form, as themselves
                ->waitForLocation($join)
                ->waitFor('@submit-registration')
                ->assertMissing('@account-wall')
                ->assertInputValue('@contact-email', 'ada@example.com');

            $browser->logout();
        });

        $this->assertNotNull(User::where('email', 'ada@example.com')->first());
    }

    public function test_a_guest_with_an_account_logs_in_from_the_wall_and_comes_back_to_register(): void
    {
        $departure = $this->publishedDeparture();
        $join = '/t/'.$departure->trip->slug.'/join';
        User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos', 'email' => 'mika@example.com']);

        $this->browse(function (Browser $browser) use ($join) {
            $browser->visit($join)
                ->waitFor('@account-wall')
                ->click('@join-login')
                ->waitForLocation('/login')
                ->type('#email', 'mika@example.com')
                ->type('#password', 'password')
                ->press('Log in')
                ->waitForLocation($join)
                ->waitFor('@submit-registration')
                ->assertMissing('@account-wall');

            $browser->logout();
        });
    }

    public function test_a_joiner_reserves_pays_and_host_confirms(): void
    {
        $departure = $this->publishedDeparture();
        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);

        $this->browse(function (Browser $browser) use ($departure, $joiner) {
            // The joiner asks for a seat. Under the new order that is all this step does —
            // there is nothing to pay yet, because there may not be a seat yet.
            $browser->loginAs($joiner)
                ->visit('/t/'.$departure->trip->slug)
                ->press('Join this trip')
                // Pre-fill splits the legacy `name`, but a mobile number and a birthday are
                // still required — the account has neither.
                ->waitForText('Your details')
                ->type('@contact-phone', '09171234567')
                ->keys('@seat-0-birthday', '05', '14', '1996')
                ->type('@seat-0-ec-name', 'Rosa Reyes')
                ->type('@seat-0-ec-phone', '09171112222')
                ->click('@submit-registration')
                // the primary button opens the review sheet; the request is sent inside it
                ->waitFor('@confirm-booking')
                ->click('@confirm-booking')
                ->waitForText('is reviewing your request')
                // No checkout on an ungranted seat. This is the guarantee the reorder buys.
                ->assertMissing('@submit-proof');
        });

        $reservation = $departure->reservations()->firstOrFail();

        // The host grants the seat.
        $this->browse(function (Browser $browser) use ($departure, $reservation) {
            $browser->loginAs($departure->trip->host)
                ->visit('/host/departures/'.$departure->id.'/roster')
                ->assertSee('Mika Ramos')
                ->click('@open-'.$reservation->id)
                ->waitFor('@confirm-'.$reservation->id)
                ->click('@confirm-'.$reservation->id)
                ->waitFor('@confirm-'.$reservation->id.'-yes')
                ->click('@confirm-'.$reservation->id.'-yes')
                ->waitForText('Confirmed');
        });

        $this->assertSame('confirmed', $reservation->fresh()->status);

        // Now, and only now, the joiner can pay.
        $this->browse(function (Browser $browser) use ($joiner, $reservation) {
            $browser->loginAs($joiner)
                ->visit('/r/'.$reservation->public_token)
                ->waitForText("You're confirmed")
                ->assertSee('•••• 4821')                       // host payment method shows
                ->type('reference_no', '9021 5567 3382');
            $this->attachProof($browser)->click('@submit-proof')
                // The status stays `confirmed` — sending money does not un-accept the seat — so
                // the receipt bar, not the heading, is what says the proof landed.
                ->waitFor('@proof-sent')
                ->assertSeeIn('@proof-sent', 'waiting on Ridgeline');
        });

        // And the host accepts the money as a separate decision from the seat.
        $this->browse(function (Browser $browser) use ($departure, $reservation) {
            $browser->loginAs($departure->trip->host)
                ->visit('/host/departures/'.$departure->id.'/roster')
                ->click('@open-'.$reservation->id)
                ->waitFor('@verify-'.$reservation->id)
                ->click('@verify-'.$reservation->id)
                ->waitFor('@pay-form')
                ->click('@pay-confirm')
                ->waitForText('Paid in full');
        });

        $this->assertSame('confirmed', $reservation->fresh()->status);
    }
}
