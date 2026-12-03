<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** A destination the list lacks: the host adds it from the wizard's search and publishes a trip to it. */
class AddPlaceFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_host_adds_a_missing_place_and_publishes_it(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        // An apostrophe used to break the script the search ran for each place.
        $kapitan = Place::factory()->inProvince('benguet')->create(['name' => "Kapitan's Peak"]);
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);

        $this->browse(function (Browser $browser) use ($host, $kapitan, $kabayan) {
            $browser->loginAs($host)
                ->visit('/host/trips/create')
                ->waitFor('@destination-search')
                ->type('@destination-search', 'kapitan')
                ->waitFor('@place-option-'.$kapitan->id)
                ->assertVisible('@place-option-'.$kapitan->id)
                ->type('@destination-search', 'Mt. Ulap')
                ->waitFor('@add-place-open')
                ->click('@add-place-open')
                ->waitFor('@new-place-name')
                ->assertInputValue('@new-place-name', 'Mt. Ulap')
                ->select('@new-place-province', 'benguet')
                // the province's towns arrive from the server once it is picked
                ->waitFor('@new-place-municipality option[value="'.$kabayan->id.'"]')
                ->select('@new-place-municipality', (string) $kabayan->id)
                ->select('@new-place-type', 'hike')
                ->click('@new-place-save')
                ->waitUntilMissing('@add-place-form')
                ->waitForText('Mt. Ulap')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('The trip')
                ->waitFor('@trip-title')
                ->type('@trip-title', 'Ulap Day Hike')
                ->type('@trip-price', '1500')
                ->click('@wizard-next')
                ->waitForText('Everything a joiner gets for the price.')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('Logistics')
                ->waitFor('@dep-0-start');

            $this->fillDate($browser, 'dep-0-start', now()->addWeek()->format('Y-m-d'));

            $browser->click('@wizard-next')
                ->waitForText('Review')
                ->waitFor('@wizard-publish')
                ->click('@wizard-publish')
                // The publish button only goes once the trip page replaces the wizard.
                ->waitUntilMissing('@wizard-publish')
                ->waitForText('Ulap Day Hike');
        });

        $place = Place::where('name', 'Mt. Ulap')->sole();
        $this->assertSame('benguet', $place->province);
        $this->assertSame($kabayan->id, $place->municipality_id);
        $this->assertNull($place->checked_at);
        $this->assertDatabaseHas('trips', ['title' => 'Ulap Day Hike', 'place_id' => $place->id]);
    }
}
