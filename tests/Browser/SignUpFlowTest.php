<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The sign-up form in a real browser. The password fields change type under the person's hands (the Show switch)
 * while Livewire holds their values, and choosing a side re-renders the form, which the component tests cannot see.
 */
class SignUpFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_host_picks_hosting_shows_the_password_and_lands_in_the_console(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1440, 900)
                ->visit('/register')
                ->waitForText('Create your joiner account')
                ->type('#password', 'password123')
                ->click('@show-password')
                ->assertAttribute('#password', 'type', 'text')
                // Choosing a side redraws the form. What was typed, and the switch, have to survive it.
                ->click('input[name=role][value=host]')
                ->waitForText('Create your host account')
                ->assertAttribute('#password', 'type', 'text')
                ->assertInputValue('#password', 'password123')
                // a host can continue with Google too
                ->assertVisible('@social-google')
                ->type('#name', 'Ridgeline Club')
                ->type('#email', 'ridge@example.com')
                ->type('#password_confirmation', 'password123')
                ->click('@register-submit')
                ->waitForLocation('/host');

            // The browser is shared with the tests that follow.
            $browser->logout();
        });

        $this->assertSame('host', User::where('email', 'ridge@example.com')->firstOrFail()->role);
    }
}
