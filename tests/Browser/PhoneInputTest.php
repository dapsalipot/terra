<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PhoneInputTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_the_mobile_box_prints_plus_63_and_keeps_ten_digits(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'place_id' => Place::factory()->create()->id, 'title' => 'Phone Trip', 'price' => 1500]);
        TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]);

        $this->browse(function (Browser $browser) use ($trip) {
            $box = "document.querySelector('[dusk=contact-phone]').value";

            // emptied the way a person does, with an input event (WebDriver's clear() sends none)
            $empty = "const e = document.querySelector('[dusk=contact-phone]'); e.value = ''; e.dispatchEvent(new Event('input', { bubbles: true }))";

            $browser->loginAs(User::factory()->create(['role' => 'joiner']))->resize(1280, 900)->visit('/t/'.$trip->slug.'/join')->waitFor('@contact-phone')
                // the prefix is printed beside the box, not typed
                ->assertSee('+63')
                // typed the old way, with the 0, it is the same ten digits
                ->type('@contact-phone', '0917 123 4567 99')
                ->assertScript($box, '9171234567')
                // pasted whole, with the country code and punctuation
                ->script($empty);
            $browser->script("const e = document.querySelector('[dusk=contact-phone]'); e.value = '+63 (917) 765-4321'; e.dispatchEvent(new Event('input', { bubbles: true }))");
            $browser->assertScript($box, '9177654321')
                // letters are ignored
                ->script($empty);
            $browser->type('@contact-phone', 'call 917')
                ->assertScript($box, '917')
                ->script($empty);
            // "+63" typed one key at a time is the country code, which is already printed beside the box
            $browser->type('@contact-phone', '+63 917 123 4567')
                ->assertScript($box, '9171234567');
        });
    }
}
