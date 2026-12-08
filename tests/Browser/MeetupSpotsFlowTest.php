<?php

namespace Tests\Browser;

use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The Meetup points page: spots are cards, and adding, changing and deleting one each happen in a dialog over the page. The
 * dialog's Google Maps button and its pasted pin are what a host uses to fill the two coordinate boxes.
 *
 * The dialog rises in from opacity 0, and WebDriver reads an element at opacity 0 as not displayed, so its text is waited
 * for rather than read the moment the dialog is in the page.
 */
class MeetupSpotsFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function host(): User
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        return $host;
    }

    public function test_a_host_adds_a_spot_in_a_dialog_and_gets_a_card(): void
    {
        $host = $this->host();
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);

        $this->browse(function (Browser $browser) use ($host, $kabayan) {
            $browser->loginAs($host)
                ->visit('/host/meetup-points')
                ->waitFor('@add-spot')
                ->assertMissing('@spot-dialog')
                ->click('@add-spot')
                ->waitFor('@spot-dialog')
                ->waitForTextIn('@spot-dialog', 'Add a pickup point')
                ->waitForTextIn('@open-maps', 'Open Google Maps')
                // the dialog opens on its first field
                ->waitUntil("document.activeElement && document.activeElement.id === 'spot-label'")
                ->type('@spot-label', 'Cubao terminal')
                ->select('@preset-province', 'benguet')
                // the province's towns arrive from the server once it is picked
                ->waitFor('@preset-municipality option[value="'.$kabayan->id.'"]')
                ->select('@preset-municipality', (string) $kabayan->id);

            // Google Maps copies both numbers together: pasting them into either box fills both, and the button then
            // opens that pin, not a search.
            $browser->type('@spot-lat', '14.6220, 121.0530')
                ->waitUntil("document.querySelector('[dusk=spot-lng]').value === '121.0530'")
                ->assertInputValue('@spot-lat', '14.6220')
                ->waitForTextIn('@open-maps', 'Check the pin on Google Maps');

            $this->assertSame(
                'https://www.google.com/maps/search/?api=1&query=14.6220%2C121.0530',
                $browser->script("return Alpine.\$data(document.querySelector('#spot-form')).mapsUrl()")[0],
            );

            $browser->click('@save-spot')
                ->waitUntilMissing('@spot-dialog')
                ->waitForText('Pickup point saved.')
                ->within('@preset-list', fn (Browser $list) => $list
                    ->assertSee('Cubao terminal')
                    ->assertSee('Kabayan, Benguet')
                    ->assertSee('Pinned'));
        });

        $this->assertSame(1, $host->meetupPresets()->where('label', 'Cubao terminal')->count());
    }

    public function test_without_a_pin_the_maps_button_searches_for_the_name_and_town(): void
    {
        $host = $this->host();
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);

        $this->browse(function (Browser $browser) use ($host, $kabayan) {
            $browser->loginAs($host)
                ->visit('/host/meetup-points')
                ->waitFor('@add-spot')
                ->click('@add-spot')
                ->waitFor('@spot-dialog')
                ->type('@spot-label', 'Cubao terminal · 10:00 PM')
                ->select('@preset-province', 'benguet')
                ->waitFor('@preset-municipality option[value="'.$kabayan->id.'"]')
                ->select('@preset-municipality', (string) $kabayan->id);

            // what is after the dot is the hour, not part of the place
            $url = $browser->script("return Alpine.\$data(document.querySelector('#spot-form')).mapsUrl()")[0];

            $this->assertStringStartsWith('https://www.google.com/maps/search/?api=1&query=', $url);
            $this->assertStringContainsString('Cubao%20terminal', $url);
            $this->assertStringContainsString('Kabayan', $url);
            $this->assertStringContainsString('Benguet', $url);
            $this->assertStringNotContainsString('10%3A00', $url);
            $browser->waitForTextIn('@open-maps', 'Open Google Maps');
        });
    }

    public function test_a_host_changes_a_spot_in_a_dialog_and_escape_puts_it_away(): void
    {
        $host = $this->host();
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        $spot = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Baguio terminal', 'municipality_id' => $kabayan->id]);

        $this->browse(function (Browser $browser) use ($host, $spot) {
            $browser->loginAs($host)
                ->visit('/host/meetup-points')
                ->waitFor('@edit-preset-'.$spot->id)
                ->click('@edit-preset-'.$spot->id)
                ->waitFor('@spot-dialog')
                ->waitForTextIn('@spot-dialog', 'Edit pickup point')
                ->assertInputValue('@spot-label', 'Baguio terminal')
                // Escape shuts it with nothing changed. It goes to the page, not to the box: the dialog is gone the moment the
                // key is down, and a key sent to an element is checked against that element again after it.
                ->tap(fn (Browser $page) => $page->driver->getKeyboard()->pressKey(WebDriverKeys::ESCAPE)->releaseKey(WebDriverKeys::ESCAPE))
                ->waitUntilMissing('@spot-dialog')
                ->assertSee('Baguio terminal')
                // and opening it again shows the spot, not what was half typed
                ->click('@edit-preset-'.$spot->id)
                ->waitFor('@spot-dialog')
                ->type('@spot-label', 'Baguio Victory Liner')
                ->click('@save-spot')
                ->waitUntilMissing('@spot-dialog')
                ->waitForText('Pickup point saved.')
                ->assertSee('Baguio Victory Liner');
        });

        $this->assertSame('Baguio Victory Liner', $spot->fresh()->label);
    }

    public function test_drop_off_points_have_their_own_page_and_the_always_switch_sticks(): void
    {
        $host = $this->host();
        $pickup = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Cubao terminal']);
        $drop = HostMeetupPreset::create(['host_id' => $host->id, 'kind' => 'dropoff', 'label' => 'Session Road']);

        $this->browse(function (Browser $browser) use ($host, $drop) {
            $browser->loginAs($host)
                ->visit('/host/meetup-points')
                ->waitFor('@points-tab-dropoff')
                // each page lists only its own kind
                ->assertSee('Cubao terminal')->assertDontSee('Session Road')
                ->click('@points-tab-dropoff')
                ->waitForText('Session Road')->assertDontSee('Cubao terminal')
                ->assertPathIs('/host/dropoff-points')
                // the switch on the card flips the point on and says so
                ->assertAttribute('@always-'.$drop->id, 'aria-checked', 'false')
                ->click('@always-'.$drop->id)
                ->waitUntil("document.querySelector('[dusk=always-".$drop->id."]').getAttribute('aria-checked') === 'true'")
                ->waitForText('Already chosen when you start a trip.')
                // and a new point can be saved with it on from the dialog
                ->click('@add-spot')
                ->waitFor('@spot-dialog')
                ->waitForTextIn('@spot-dialog', 'Add a drop-off point')
                ->type('@spot-label', 'Burnham Park gate')
                ->click('@spot-always')
                ->waitUntil("document.querySelector('[dusk=spot-always]').getAttribute('aria-checked') === 'true'");
        });

        $this->assertTrue($drop->fresh()->always_include);
        $this->assertFalse($pickup->fresh()->always_include);
    }

    public function test_deleting_a_spot_asks_first_and_names_the_spot(): void
    {
        $host = $this->host();
        $spot = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Gone soon']);

        $this->browse(function (Browser $browser) use ($host, $spot) {
            $browser->loginAs($host)
                ->visit('/host/meetup-points')
                ->waitFor('@delete-preset-'.$spot->id)
                ->click('@delete-preset-'.$spot->id)
                ->waitFor('@delete-preset-'.$spot->id.'-yes')
                ->assertSee('Delete this pickup point?')
                ->click('@delete-preset-'.$spot->id.'-yes')
                ->waitForText('Pickup point deleted.')
                ->waitForText('No pickup points yet.');
        });

        $this->assertSame(0, HostMeetupPreset::count());
    }

    public function test_the_spot_dialog_fits_a_phone_and_its_buttons_stay_in_reach(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $this->onScreen($browser, 375, 667, true, function () use ($browser, $host) {
                $browser->loginAs($host)
                    ->visit('/host/meetup-points')
                    ->waitFor('@add-spot')
                    ->click('@add-spot')
                    ->waitFor('@spot-dialog')
                    ->waitFor('@save-spot')
                    // measured once it has finished rising in: mid-way it is a little smaller and lower
                    ->waitUntil("document.getAnimations().every(a => a.playState !== 'running')");

                // The sheet sits inside the screen and Save is on it, not under the keyboard or the tab bar: the form
                // scrolls between the title and the buttons.
                $box = $browser->script("const r = document.querySelector('[dusk=save-spot]').getBoundingClientRect();
                    return { bottom: r.bottom, height: r.height, left: r.left, right: r.right, inside: innerHeight, wide: innerWidth };")[0];

                $this->assertLessThanOrEqual($box['inside'], $box['bottom'], 'Save is below the bottom of the screen');
                $this->assertGreaterThanOrEqual(44, $box['height'], 'Save is under 44px tall');
                $this->assertGreaterThanOrEqual(0, $box['left']);
                $this->assertLessThanOrEqual($box['wide'], $box['right']);

                $browser->click('@cancel-spot')->waitUntilMissing('@spot-dialog');
            });
        });
    }
}
