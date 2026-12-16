<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Database\Seeders\FakeDataSeeder;
use Database\Seeders\PlaceSeeder;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Your Philippines in a real browser. Pest covers the count and the markup. This covers what only a browser can say:
 * picks by tap and by key, where the focus goes, that the drawing survives a pick, the way to a booking and back, and
 * the way to Explore filtered by province.
 */
class YourPhilippinesFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const PROVINCE_FILTER = 'select[aria-label="Filter by province"]';

    private const NEXT_PALAWAN = 'Next Palawan Hop';

    private const NEXT_BENGUET = 'Next Benguet Climb';

    public function test_a_traveler_fills_in_and_explores_the_map(): void
    {
        // The dev site's demo traveler, made by the seeder's own method: finished trips in Palawan and Benguet.
        (new PlaceSeeder)->run();
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline']);
        HostProfile::factory()->for($host)->create();
        $traveler = (new FakeDataSeeder)->demoTraveler();

        // Explore offers only trips that can still be joined, so each visited province also gets one that has not left.
        foreach (['palawan' => self::NEXT_PALAWAN, 'benguet' => self::NEXT_BENGUET] as $province => $title) {
            $trip = Trip::factory()->published()->create([
                'host_id' => $host->id, 'title' => $title,
                'place_id' => Place::where('province', $province)->orderBy('id')->value('id'),
            ]);
            TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()]);
        }

        $bookings = Reservation::where('joiner_id', $traveler->id)->with('departure.trip.place')->get()
            ->keyBy('departure.trip.place.province');
        $palawan = $bookings['palawan'];
        $palawanTrip = $palawan->departure->trip->title;
        $benguetTrip = $bookings['benguet']->departure->trip->title;

        $this->browse(function (Browser $browser) use ($traveler, $palawan, $palawanTrip, $benguetTrip) {
            $browser->loginAs($traveler)->resize(1440, 900);

            $this->opensTheMapAndPicksPalawan($browser, $palawanTrip);
            $browser->script('window.firstMap = document.querySelector(".province-map")');

            // Escape closes the panel and gives the focus back to the province that opened it.
            $this->press($browser, WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@map-close');
            $this->assertFocusReturnsTo($browser, 'path[data-province="palawan"]');

            // Enter and Space pick the province in hand, and Space does not scroll the page. From the top, where the
            // panel is in view already, so nothing else moves the page either.
            $browser->script('window.scrollTo(0, 0); document.querySelector(\'[data-province="benguet"]\').focus()');

            foreach ([WebDriverKeys::ENTER, WebDriverKeys::SPACE] as $key) {
                $this->press($browser, $key);
                $this->assertPanelHasFocus($browser, 'Benguet');
                $browser->assertSeeIn('@map-panel', $benguetTrip)->assertScript('window.scrollY', 0);

                $this->press($browser, WebDriverKeys::ESCAPE);
                $browser->waitUntilMissing('@map-close');
                $this->assertFocusReturnsTo($browser, 'path[data-province="benguet"]');
            }

            // The drawing is the one first sent, still whole, and it marks only the province picked now.
            // Centred first: a browser clicks the middle of what shows, which for slanted Palawan can be open sea.
            $browser->script('document.querySelector(\'[data-province="palawan"]\').scrollIntoView({ block: "center" })');
            $browser->click('@province-palawan');
            $this->assertPanelHasFocus($browser, 'Palawan');
            $this->assertMapIsDrawn($browser);
            $browser->assertScript('document.querySelector(".province-map") === window.firstMap')
                ->assertScript('[...document.querySelectorAll(".province-map [aria-current]")].map((p) => p.dataset.province).join()', 'palawan');

            // The panel's link leads to the booking, and the booking page's own "Back" returns to the map as it was left.
            // The booking is reached by wire:navigate here, and Back used to end on the trip page: it stepped back through
            // the history and followed its own link too. The map can show for a moment before a followed link replaces
            // it, so this also asks wire:navigate whether it followed any link after the press.
            $browser->click('@map-panel a')
                ->waitForLocation('/r/'.$palawan->public_token)
                ->waitForText("You're all set");
            $browser->script('window.followed = []; document.addEventListener("alpine:navigate", (e) => e.detail.history || window.followed.push(e.detail.url.pathname))');
            $browser->click('@back')
                ->waitForLocation('/my-map')
                ->waitFor('@map-close')
                ->assertSeeIn('@map-panel', $palawanTrip)
                ->assertScript('window.followed.join()', '')
                ->assertPathIs('/my-map');
            $this->assertMapIsDrawn($browser);

            // The page was drawn again, so nothing remembers what opened the panel: its province takes the focus.
            $browser->click('@map-close')->waitUntilMissing('@map-close');
            $this->assertFocusReturnsTo($browser, 'path[data-province="palawan"]');

            // A province not visited yet leads to Explore filtered to it, without a page load. (Abra and not Batanes:
            // a click lands in the middle of the province's box, which for Batanes is sea.)
            $browser->click('@province-abra');
            $this->assertPanelHasFocus($browser, 'Abra');
            $browser->assertSeeIn('@map-panel', 'Join a trip here to unlock it.');
            $browser->script('window.sameDocument = true');
            $browser->clickLink('See trips in Abra')
                ->waitForLocation('/trips')
                ->waitForText('Be the first to host in Abra')
                ->assertQueryStringHas('province', 'abra')
                ->assertSelected(self::PROVINCE_FILTER, 'abra')
                ->assertDontSee($palawanTrip)
                ->assertDontSee($benguetTrip)
                ->assertScript('window.sameDocument === true');

            // From an empty province to another, the select shows the one chosen. Abra then leaves the options, and
            // without their keys the browser showed the province after the choice (here Palawan).
            $browser->select(self::PROVINCE_FILTER, 'benguet')
                ->waitForText(self::NEXT_BENGUET)
                // The trip the traveler has been on has left, so it is not offered again.
                ->assertDontSee($benguetTrip)
                ->assertDontSee(self::NEXT_PALAWAN)
                ->assertSelected(self::PROVINCE_FILTER, 'benguet')
                ->assertScript('document.querySelector(\''.self::PROVINCE_FILTER.'\').selectedOptions[0].textContent.trim()', 'Benguet');

            // By its list row, for a province that cannot be tapped. Escape goes back to the row.
            $browser->visit('/my-map')->waitFor('@province-palawan')->click('[data-list-province="batanes"] button');
            $this->assertPanelHasFocus($browser, 'Batanes');
            $this->press($browser, WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@map-close');
            $this->assertFocusReturnsTo($browser, '[data-list-province="batanes"] button');

            // "See all trips" clears the filter, also without a page load.
            $browser->click('[data-list-province="batanes"] button');
            $this->assertPanelHasFocus($browser, 'Batanes');
            $browser->click('@map-see-trips')
                ->waitForText('Be the first to host in Batanes')
                ->assertSelected(self::PROVINCE_FILTER, 'batanes');
            $browser->script('window.sameDocument = true');
            $browser->clickLink('See all trips')
                ->waitUntil('location.search === ""')
                ->waitForText(self::NEXT_PALAWAN)
                ->assertSee(self::NEXT_BENGUET)
                ->assertPathIs('/trips')
                ->assertSelected(self::PROVINCE_FILTER, '')
                ->assertScript('window.sameDocument === true');

            // And all of the first part again on a 320px-wide phone, with no sideways scroll. The phone is emulated:
            // headless Chrome will not make a window narrower than 500px.
            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setDeviceMetricsOverride', ['width' => 320, 'height' => 640, 'deviceScaleFactor' => 1, 'mobile' => true]);
            $this->opensTheMapAndPicksPalawan($browser, $palawanTrip);
            $browser->assertScript('window.innerWidth', 320)
                ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);

            $devTools->execute('Emulation.clearDeviceMetricsOverride');
            $browser->resize(1920, 1080);
        });
    }

    /** The count, then a visited province: its trip is in the panel, and the panel's title has the focus. */
    private function opensTheMapAndPicksPalawan(Browser $browser, string $trip): void
    {
        $browser->visit('/my-map')
            ->waitFor('@province-palawan')
            ->assertSee('2 of 82 provinces');
        // As a thumb would: on a phone the tab bar covers the bottom of the screen until the map is scrolled up.
        $browser->script('document.querySelector(\'[data-province="palawan"]\').scrollIntoView({ block: "center" })');
        $browser->click('@province-palawan')
            ->waitForTextIn('@map-panel', $trip)
            ->assertSeeIn('@map-panel', '1 trip')
            ->assertAttribute('@province-palawan', 'aria-current', 'true');
        $this->assertPanelHasFocus($browser, 'Palawan');
    }

    /** A free map fills from the latest 3 trips and veils the rest, in stripes, until Premium shows them all. */
    public function test_older_provinces_are_veiled_until_premium(): void
    {
        $traveler = User::factory()->create(['role' => 'joiner']);
        foreach (['palawan' => 3, 'cebu' => 4, 'aklan' => 5, 'benguet' => 30] as $province => $daysAgo) {
            $trip = Trip::factory()->published()->create([
                'title' => ucfirst($province).' Weekend', 'place_id' => Place::factory()->inProvince($province),
            ]);
            $day = now()->subDays($daysAgo);
            Reservation::factory()->confirmed()->create([
                'trip_departure_id' => TripDeparture::factory()->for($trip)->create(['starts_at' => $day, 'ends_at' => $day])->id,
                'joiner_id' => $traveler->id,
            ]);
        }

        $this->browse(function (Browser $browser) use ($traveler) {
            $row = '[data-list-province=benguet]';
            $toRow = "document.querySelector('{$row}').scrollIntoView({ block: 'center' })";

            $browser->loginAs($traveler)->resize(1440, 900)->visit('/my-map')->waitFor('@province-benguet')
                ->assertSeeIn($row, 'Earlier trip')
                // the stripes are a pattern in this page, so the fill has to point here and not into the stylesheet
                ->assertScript("getComputedStyle(document.querySelector('[data-province=benguet]')).fill", 'url("#map-veiled")');
            $browser->script($toRow);
            $browser->click($row.' button')->waitForTextIn('@map-panel', 'From an earlier trip.')
                ->assertDontSeeIn('@map-panel', 'Benguet Weekend');

            $traveler->turnPremiumOn();
            $browser->refresh()->waitFor('@province-benguet')->assertDontSeeIn('#province-list', 'Earlier trip');
            $browser->script($toRow);
            $browser->click($row.' button')->waitForTextIn('@map-panel', 'Benguet Weekend');
        });
    }

    /** A key for whatever has the focus. Dusk's keys() would first give the focus to the element it types into. */
    private function press(Browser $browser, string $key): void
    {
        $browser->driver->getKeyboard()->pressKey($key)->releaseKey($key);
    }

    private function assertPanelHasFocus(Browser $browser, string $province): void
    {
        $browser->waitUntil('document.activeElement.matches("[data-panel-title]") && document.activeElement.textContent.trim() === "'.$province.'"',
            message: "The focus did not move to the {$province} panel's title.");
    }

    private function assertFocusReturnsTo(Browser $browser, string $selector): void
    {
        try {
            $browser->waitUntil("document.activeElement.matches('{$selector}')");
        } catch (TimeoutException) {
            $this->fail("The focus did not return to {$selector}. It is on: ".$browser->script(
                'return document.activeElement.outerHTML.slice(0, 120)'
            )[0]);
        }
    }

    /** All 82 provinces drawn, the two visited ones filled in. */
    private function assertMapIsDrawn(Browser $browser): void
    {
        $browser->assertScript('[...document.querySelectorAll(".province-map path[data-province]")].filter((p) => p.getBBox().height > 0).length', 82)
            ->assertScript('[...document.querySelectorAll(".province-map .is-visited")].map((p) => p.dataset.province).sort().join()', 'benguet,palawan');
    }
}
