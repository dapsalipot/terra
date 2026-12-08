<?php

namespace Tests\Browser;

use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\TripDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** A chosen pickup's or a trail's province and town, picked while the host keeps typing on a slow connection. */
class MeetupLockFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** Holds every Livewire update for a second before it leaves, as a slow connection would. */
    private const SLOW_CONNECTION = <<<'JS'
    const send = window.fetch.bind(window);
    window.fetch = (...args) => String(args[0]?.url ?? args[0]).includes('/livewire/update')
        ? new Promise((resolve) => setTimeout(resolve, 1000)).then(() => send(...args))
        : send(...args);
    JS;

    /** A trip to a Philippine mountain parked on its logistics step, with a saved pickup that was saved before towns were asked for. */
    private function parkedTripWithOldPickup(User $host, Place $pulag): HostMeetupPreset
    {
        TripDraft::create(['host_id' => $host->id, 'step' => 4, 'payload' => [
            'destinations' => [['place_id' => $pulag->id, 'days' => ['']]],
            'title' => 'Pulag Sunrise',
            'price' => '1500',
            'departures' => [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 12]],
        ]]);

        return HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Baguio terminal', 'address' => 'Gate 3']);
    }

    /** Opens the pickup card and chooses the old saved point from the search. */
    private function chooseOldPickup(Browser $browser, HostMeetupPreset $point): void
    {
        $browser->waitFor('@card-pickup-points')->click('@card-pickup-points')->waitFor('@pickup-search')
            ->click('@pickup-search')->waitFor('@pickup-point-'.$point->id)->click('@pickup-point-'.$point->id)
            ->waitFor('@meetup-0-province');
    }

    /**
     * A saved point with no town asks for it on the trip. The time is typed while the province's answer is a second away, and the
     * towns in it are a second further: a server that touched the row on the way would take the time back.
     */
    public function test_changing_the_province_while_typing_the_time_loses_nothing(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Pulag']);
        $point = $this->parkedTripWithOldPickup($host, $pulag);

        $this->browse(function (Browser $browser) use ($host, $kabayan, $point) {
            $browser->loginAs($host)->visit('/host/trips/create');
            $this->chooseOldPickup($browser, $point);
            $browser->script(self::SLOW_CONNECTION);

            $browser->select('@meetup-0-province', 'benguet')
                ->type('@meetup-0-time', '0530AM')
                ->waitFor('@meetup-0-municipality option[value="'.$kabayan->id.'"]', 15)
                ->select('@meetup-0-municipality', (string) $kabayan->id)
                ->pause(2500);

            $browser->assertInputValue('@meetup-0-time', '05:30')
                ->assertSelected('@meetup-0-province', 'benguet')
                ->assertSelected('@meetup-0-municipality', (string) $kabayan->id);

            // and the server has all three: the review step reads them back as the joiner will (the draft's price lets pricing pass)
            $browser->click('@wizard-next')->waitFor('@trip-price')
                ->click('@wizard-next')->waitForText('Gate 3, Kabayan, Benguet', 15)->assertSee('05:30');
        });
    }

    /**
     * The harder case: the host changes their mind about the province after the town was picked. The town goes in the browser,
     * not in an updated hook that would change a key of the list and make Livewire swap the whole list, so the time typed while the
     * answer is on its way is still there when it lands.
     */
    public function test_changing_the_province_after_a_town_was_picked_keeps_what_is_typed_meanwhile(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        $elNido = Municipality::factory()->inProvince('palawan')->create(['name' => 'El Nido']);
        $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Pulag']);
        $point = $this->parkedTripWithOldPickup($host, $pulag);

        $this->browse(function (Browser $browser) use ($host, $kabayan, $elNido, $point) {
            $browser->loginAs($host)->visit('/host/trips/create');
            $this->chooseOldPickup($browser, $point);
            $browser->script(self::SLOW_CONNECTION);

            // a town the browser holds; the row is still asking for it, as nothing has gone to the server yet
            $browser->select('@meetup-0-province', 'benguet')
                ->waitFor('@meetup-0-municipality option[value="'.$kabayan->id.'"]', 15)
                ->select('@meetup-0-municipality', (string) $kabayan->id)
                ->pause(1500);

            // then the host changes their mind about the province, and types the time while that is on its way
            $browser->select('@meetup-0-province', 'palawan')
                ->type('@meetup-0-time', '0615AM')
                ->waitFor('@meetup-0-municipality option[value="'.$elNido->id.'"]', 15)
                ->pause(1500);

            $browser->assertInputValue('@meetup-0-time', '06:15')
                ->assertSelected('@meetup-0-province', 'palawan')
                // Benguet's town is not left standing in a Palawan row
                ->assertSelected('@meetup-0-municipality', '');

            $browser->select('@meetup-0-municipality', (string) $elNido->id)
                ->click('@wizard-next')->waitFor('@trip-price')
                ->click('@wizard-next')->waitForText('Gate 3, El Nido, Palawan', 15)->assertSee('06:15');
        });
    }

    /**
     * The same on a trail card: the jump-off's town is cleared in the browser when its province changes, so what the
     * host types into the card while the answer is on its way (the line, the height) is still there when it lands.
     */
    public function test_changing_the_jump_off_province_while_typing_the_trail_loses_nothing(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        $elNido = Municipality::factory()->inProvince('palawan')->create(['name' => 'El Nido']);
        $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Pulag', 'elevation_m' => null]);

        // what adding the mountain leaves behind: a trail card that starts at the mountain's own town
        TripDraft::create(['host_id' => $host->id, 'step' => 1, 'payload' => [
            'destinations' => [['place_id' => $pulag->id, 'days' => ['']]],
            'hikes' => [$pulag->id => ['province' => 'benguet', 'municipality_id' => (string) $kabayan->id]],
        ]]);

        $this->browse(function (Browser $browser) use ($host, $elNido, $pulag) {
            $browser->loginAs($host)->visit('/host/trips/create')
                ->waitFor("@hike-{$pulag->id}-province")
                ->assertSelected("@hike-{$pulag->id}-province", 'benguet')
                ->script(self::SLOW_CONNECTION);

            // the province's answer is a second away; the line and the height are typed while it is
            $browser->select("@hike-{$pulag->id}-province", 'palawan')
                ->type("@hike-jump-off-{$pulag->id}", 'Brgy. Ambangeg')
                ->type("@hike-masl-{$pulag->id}", '2922')
                ->waitFor("@hike-{$pulag->id}-municipality option[value=\"{$elNido->id}\"]", 15)
                ->script('document.activeElement.blur()');
            $browser->pause(2500);

            $browser->assertInputValue("@hike-jump-off-{$pulag->id}", 'Brgy. Ambangeg')
                ->assertInputValue("@hike-masl-{$pulag->id}", '2922')
                ->assertSelected("@hike-{$pulag->id}-province", 'palawan')
                // Benguet's town is not left standing on a Palawan trail
                ->assertSelected("@hike-{$pulag->id}-municipality", '');

            // and the server has it all: the draft saved with the next change holds the lot
            $browser->select("@hike-{$pulag->id}-municipality", (string) $elNido->id)
                ->click('@wizard-next')->waitForText('The name, the story and the photos.', 15);
            $card = TripDraft::where('host_id', $host->id)->sole()->payload['hikes'][$pulag->id];

            $this->assertSame(['Brgy. Ambangeg', '2922', 'palawan', (string) $elNido->id],
                [$card['jump_off'], $card['masl'], $card['province'], (string) $card['municipality_id']]);
        });
    }
}
