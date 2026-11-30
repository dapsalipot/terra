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

/** A free host's limit in a real browser: stopped at a fourth place, switched to Premium by staff, then published. */
class PremiumFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_host_hits_the_limit_gets_premium_and_publishes(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'email' => 'trailco@example.test']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        foreach (['Mount Apo', 'Mount Ulap', 'Mount Ugo'] as $name) {
            $place = Place::factory()->inProvince('benguet')->create(['name' => $name]);
            $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'place_id' => $place->id]);
            $trip->syncDestinations([['place_id' => $place->id, 'days' => ['']]]);
            TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()]);
        }

        $fourth = Place::factory()->inProvince('ifugao')->create(['name' => 'Mount Amuyao']);
        $admin = User::factory()->create(['role' => 'admin']);
        $day = now()->addWeek()->toDateString();

        $this->browse(function (Browser $browser) use ($host, $fourth, $admin, $day) {
            $browser->loginAs($host)
                ->visit('/host/trips/create')
                ->waitFor('@destination-search')
                ->type('@destination-search', 'amuyao')
                ->waitFor('@place-option-'.$fourth->id)
                ->click('@place-option-'.$fourth->id)
                ->waitForText('This would take you to 4 places')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('The trip')
                ->waitFor('@trip-title')
                ->type('@trip-title', 'Amuyao Traverse')
                ->type('@trip-price', '1500')
                ->click('@wizard-next')
                ->waitForText('Everything a joiner gets for the price.')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('Logistics')
                ->waitFor('@dep-0-start');

            // The limit only checks a trip still to come, so the date has to be right. Chrome's date box takes keys as
            // month, day, year: typing 2026-12-07 into it gives a day in 2007.
            $browser->script("const date = document.querySelector('[dusk=dep-0-start]'); date.value = '{$day}';
                date.dispatchEvent(new Event('input', { bubbles: true })); date.dispatchEvent(new Event('change', { bubbles: true }));");

            $browser->assertInputValue('@dep-0-start', $day)
                ->click('@wizard-next')
                ->waitForText('Review')
                ->waitFor('@wizard-publish')
                ->click('@wizard-publish')
                ->waitForText('This would make 4.');

            $browser->loginAs($admin)
                ->visit('/admin?tab=premium')
                ->waitFor('@admin-search')
                ->type('@admin-search', $host->email)
                ->waitFor('@premium-on-'.$host->id)
                ->click('@premium-on-'.$host->id)
                ->waitFor('@premium-off-'.$host->id);

            // The draft comes back where the host left it, and the same publish now works.
            $browser->loginAs($host)
                ->visit('/host/trips/create')
                ->waitFor('@wizard-publish')
                ->assertMissing('@place-limit')
                ->click('@wizard-publish')
                ->waitUntilMissing('@wizard-publish')
                ->waitForText('Amuyao Traverse');
        });

        $published = Trip::where('host_id', $host->id)->where('place_id', $fourth->id)->where('status', 'published')->sole();
        $this->assertSame($day, $published->departure->starts_at->toDateString());
    }
}
