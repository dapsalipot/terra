<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class MobileNavTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_host_can_reach_every_console_page_from_a_phone(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'name' => 'Trail Collective']);
        HostProfile::factory()->for($host)->create();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)
                ->resize(390, 844)
                ->visit('/host')
                ->waitForText('Host dashboard')
                // the tab bar carries the pages a host lives in; the rest sit behind More
                ->assertVisible('@tab-dashboard')
                ->assertVisible('@tab-new')
                ->assertDontSee('Pickup & drop-off')
                ->click('@tab-more')
                ->waitFor('@more-sheet')
                ->waitForText('Pickup & drop-off')
                ->assertSee('Settings')
                ->assertSee('Log out')
                ->keys('', '{escape}')
                ->waitUntilMissing('@more-sheet')
                ->assertDontSee('Pickup & drop-off')
                // and it actually navigates
                ->click('@tab-more')
                ->waitForText('Pickup & drop-off')
                ->clickLink('Pickup & drop-off')
                ->waitForText('No pickup points yet.');
        });
    }

    /** Slows every screen frame, as a busy or slow phone does. Alpine shows an element on a later frame. */
    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    public function test_the_more_menu_keeps_the_keyboard_inside_and_gives_it_back(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create();

        $this->browse(function (Browser $browser) use ($host) {
            $inMenu = "document.querySelector('[dusk=more-sheet]').contains(document.activeElement)";
            $onMore = "document.activeElement.getAttribute('dusk') === 'tab-more'";
            $press = fn (string $key) => $browser->driver->switchTo()->activeElement()->sendKeys($key);

            $browser->loginAs($host)->resize(390, 844)->visit('/host')->waitFor('@tab-more')->script(self::SLOW_FRAMES);
            $browser->click('@tab-more')->waitFor('@more-sheet')->waitUntil($inMenu, 3);

            // Tab goes round inside the menu, however often it is pressed
            foreach (range(1, 8) as $tab) {
                $press(WebDriverKeys::TAB);
                $browser->assertScript($inMenu, true);
            }

            // closing it, by Escape or by a tap outside, gives the focus back to More
            $press(WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@more-sheet')->waitUntil($onMore, 3)
                ->click('@tab-more')->waitFor('@more-sheet')->waitUntil($inMenu, 3)
                ->script('document.elementFromPoint(20, 20).click()');
            $browser->waitUntilMissing('@more-sheet')->waitUntil($onMore, 3);

            // The browser is shared with the tests that follow.
            $browser->logout()->resize(1920, 1080);
        });
    }

    public function test_the_more_menu_lets_go_when_the_window_grows_past_it(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)->resize(600, 844)->visit('/host')->waitFor('@tab-more')
                ->click('@tab-more')->waitFor('@more-sheet')
                ->waitUntil("document.querySelector('[dusk=more-sheet]').contains(document.activeElement)", 3)
                // a tablet turned sideways: the menu is hidden from here up, so it must not keep the keyboard
                ->resize(1440, 900)->waitUntilMissing('@more-sheet')->pause(300);

            foreach (range(1, 3) as $tab) {
                $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
            }

            $browser->assertScript("document.activeElement !== document.body && document.activeElement.getClientRects().length > 0 && ! document.querySelector('[dusk=more-sheet]').contains(document.activeElement)", true)
                ->assertScript("document.querySelector('[aria-hidden=true] main') === null", true)
                ->logout()->resize(1920, 1080);
        });
    }

    public function test_a_joiner_moves_between_tabs_and_logs_out_from_their_account(): void
    {
        $joiner = User::factory()->create(['role' => 'joiner']);

        $this->browse(function (Browser $browser) use ($joiner) {
            $browser->loginAs($joiner)
                ->resize(390, 844)
                ->visit('/')
                ->waitFor('@tab-explore')
                ->click('@tab-explore')
                ->waitForLocation('/trips')
                ->waitFor('@tab-explore')
                ->assertAttribute('@tab-explore', 'aria-current', 'page')
                // Home is where an account lands: their trips
                ->click('@tab-home')
                ->waitForLocation('/my-trips')
                ->waitFor('@tab-home')
                ->assertAttribute('@tab-home', 'aria-current', 'page')
                ->click('@tab-account')
                ->waitForLocation('/profile')
                // the top bar no longer carries Log out on a phone, so the account page has to
                ->waitFor('@account-logout')
                ->tap(fn (Browser $b) => $this->centre($b, 'account-logout'))
                ->click('@account-logout')
                ->waitForLocation('/')
                // the home page has no bottom bar: its top bar offers Sign up
                ->waitFor('@nav-discover')
                ->visit('/trips')
                ->waitFor('@tab-login');
        });
    }

    public function test_the_actions_tray_opens_from_the_middle_of_the_bar_keeps_the_keyboard_and_gives_it_back(): void
    {
        $joiner = User::factory()->create(['role' => 'joiner']);

        $this->browse(function (Browser $browser) use ($joiner) {
            $inTray = "document.querySelector('[dusk=actions-sheet]').contains(document.activeElement)";
            $onActions = "document.activeElement.getAttribute('dusk') === 'tab-actions'";
            $press = fn (string $key) => $browser->driver->switchTo()->activeElement()->sendKeys($key);

            $browser->loginAs($joiner)->resize(390, 844)->visit('/trips')->waitFor('@tab-actions')->script(self::SLOW_FRAMES);

            // Home, Explore, Discover and the account are on the bar, so the tray is what is left, and the way out
            $browser->assertMissing('@actions-sheet')
                ->click('@tab-actions')->waitFor('@actions-sheet')->waitUntil($inTray, 3)
                ->assertSeeIn('@actions-sheet', 'Your Philippines')
                ->assertSeeIn('@actions-sheet', 'Hosts')
                ->assertSeeIn('@actions-sheet', 'Log out');

            // Tab goes round inside the tray, however often it is pressed
            foreach (range(1, 8) as $tab) {
                $press(WebDriverKeys::TAB);
                $browser->assertScript($inTray, true);
            }

            // closing it, by Escape or by a tap outside, gives the focus back to Actions
            $press(WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@actions-sheet')->waitUntil($onActions, 3)
                ->click('@tab-actions')->waitFor('@actions-sheet')->waitUntil($inTray, 3)
                ->script('document.elementFromPoint(20, 20).click()');
            $browser->waitUntilMissing('@actions-sheet')->waitUntil($onActions, 3)
                // and a row in it really goes there
                ->click('@tab-actions')->waitFor('@actions-sheet')
                ->clickLink('Hosts', '[dusk=actions-sheet] a')->waitForLocation('/hosts')
                ->assertMissing('@actions-sheet');

            // The browser is shared with the tests that follow.
            $browser->logout()->resize(1920, 1080);
        });
    }

    public function test_a_guest_is_invited_to_host_and_lands_on_the_host_card(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(390, 844)
                ->visit('/trips')
                ->waitFor('@nav-host')
                ->click('@nav-host')
                ->waitForLocation('/register')
                ->waitFor('input[name=role][value=host]')
                ->assertScript("return document.querySelector('input[name=role][value=host]').checked", true);
        });
    }

    public function test_the_tab_bar_is_phone_only_and_steps_aside_on_the_booking_page(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create();
        $trip = Trip::factory()->published()->create(['host_id' => $host->id]);

        $this->browse(function (Browser $browser) use ($trip) {
            $browser->resize(1440, 900)
                ->visit('/')
                ->waitFor('@nav-host')
                ->assertMissing('@tab-home')
                ->resize(390, 844)
                ->visit('/trips')
                ->waitFor('@tab-home')
                ->assertVisible('@tab-home')
                // the trip page has its own reserve bar, and two bars at the bottom is one too many
                ->visit('/t/'.$trip->slug)
                ->pause(500)
                ->assertMissing('@tab-home');

            $browser->resize(1920, 1080);
        });
    }

    public function test_the_actions_tray_on_a_booking_jumps_to_each_section_and_focuses_it(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 2000]);
        $departure = TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek()]);
        TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Cubao terminal', 'time' => '22:00']);
        $joiner = User::factory()->create(['role' => 'joiner']);
        $booking = Reservation::factory()->for($departure, 'departure')->create([
            'joiner_id' => $joiner->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'party_size' => 1,
        ]);
        ReservationParticipant::factory()->for($booking)->create(['position' => 1, 'is_booker' => true, 'pass_code' => 'TRA-JUMPTEST0001']);

        $this->browse(function (Browser $browser) use ($joiner, $booking) {
            // the tray has finished sliding up once the focus is inside it; a row tapped before that is still moving
            $inTray = "document.querySelector('[dusk=actions-sheet]').contains(document.activeElement)";
            $onSection = fn (string $id) => "return document.activeElement.id === '{$id}'";
            // one expression, which waitUntil() turns into a return: the section's top edge sits just under the 68px top bar, in the upper half
            $inView = fn (string $id) => "(t => t >= 60 && t < window.innerHeight / 2)(document.getElementById('{$id}').getBoundingClientRect().top)";

            $browser->loginAs($joiner)->resize(390, 844)
                ->visit(route('reservations.show', ['token' => $booking->public_token], false))
                ->waitFor('@tab-actions')->script(self::SLOW_FRAMES);

            // The booking now carries the bar, and its tray leads with the booking's own sections.
            $browser->assertVisible('@tab-home')->assertMissing('@site-menu')
                ->click('@tab-actions')->waitFor('@actions-sheet')->waitFor('@jump-list')->waitUntil($inTray, 3)
                ->assertSeeIn('@jump-list', 'Check-in pass')
                ->assertSeeIn('@jump-list', 'Where to meet')
                ->assertSeeIn('@jump-list', "Who's going")
                ->assertSeeIn('@jump-list', 'Pay PHP');

            // A row closes the tray, scrolls its section into view under the top bar and puts the focus in it, not back on Actions.
            $browser->click('@jump-booking-meet')->waitUntilMissing('@actions-sheet')
                ->waitUntil($onSection('booking-meet'), 3)->waitUntil($inView('booking-meet'), 3);

            $browser->click('@tab-actions')->waitFor('@actions-sheet')->waitUntil($inTray, 3)
                ->click('@jump-booking-pass')->waitUntilMissing('@actions-sheet')
                ->waitUntil($onSection('booking-pass'), 3)->waitUntil($inView('booking-pass'), 3);

            // Pay is a sheet on a phone: its row opens it rather than scrolling.
            $browser->click('@tab-actions')->waitFor('@actions-sheet')->waitUntil($inTray, 3)
                ->click('@jump-open-pay')->waitUntilMissing('@actions-sheet')
                ->waitFor('@close-pay')->assertVisible('@pay-sheet');

            $browser->logout()->resize(1920, 1080);
        });
    }

    public function test_trail_controls_keep_44px_targets_on_a_phone(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        HostProfile::factory()->for($host)->create();
        $pulag = Place::factory()->create(['name' => 'Mount Pulag', 'category' => 'hike']);

        $this->browse(function (Browser $browser) use ($host, $pulag) {
            $browser->resize(375, 812)
                ->loginAs($host)
                ->visit('/host/trips/create')
                ->waitForText('Where are you going?')
                ->type('@destination-search', 'pulag')
                ->waitFor('@place-option-'.$pulag->id)
                ->click('@place-option-'.$pulag->id)
                ->waitForText('The trail')
                ->waitFor('@hike-difficulty-5-'.$pulag->id)
                ->pause(400);

            // every grade button must still be tappable at phone width
            $tooSmall = $browser->script(
                "return Array.from(document.querySelectorAll('[dusk^=hike-difficulty-]'))
                    .map(el => el.getBoundingClientRect())
                    .filter(r => r.width < 44 || r.height < 44).length;"
            )[0];

            $this->assertSame(0, $tooSmall, 'trail grade buttons fell below the 44px touch target');

            // and the page must not scroll sideways
            $offenders = $browser->script(
                "const w = document.documentElement.clientWidth;
                 // leaf-most nodes that are themselves too wide: the real cause, not their parents
                 return Array.from(document.querySelectorAll('*'))
                    .filter(el => el.getBoundingClientRect().width > w &&
                                  !Array.from(el.children).some(c => c.getBoundingClientRect().width > w))
                    .slice(0, 8)
                    .map(el => el.tagName + '.' + (el.className.baseVal ?? el.className ?? '').toString().slice(0, 80)
                               + ' w=' + Math.round(el.getBoundingClientRect().width));"
            )[0];
            $overflow = $browser->script(
                'return document.documentElement.scrollWidth - document.documentElement.clientWidth;'
            )[0];
            $this->assertLessThanOrEqual(1, $overflow,
                "wizard overflows horizontally by {$overflow}px on a phone: ".json_encode($offenders, JSON_PRETTY_PRINT));
        });
    }

    public function test_the_wizard_shows_progress_on_a_phone(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)
                ->resize(390, 844)
                ->visit('/host/trips/create')
                ->waitForText('Where are you going?')
                // the desktop rail is hidden here, so the compact stepper must carry it
                ->assertSee('Step 1 of 6')
                ->assertSee("Where you're going");
        });
    }

    public function test_a_joiner_can_open_the_menu_on_a_page_with_no_tab_bar_and_go_elsewhere(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create();
        $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek()]);
        $joiner = User::factory()->create(['role' => 'joiner']);

        $this->browse(function (Browser $browser) use ($joiner, $trip) {
            $inMenu = "document.querySelector('[dusk=menu-sheet]').contains(document.activeElement)";
            $onButton = "document.activeElement.getAttribute('dusk') === 'site-menu'";

            $browser->loginAs($joiner)->resize(390, 844)
                ->visit(route('trips.show', $trip, false))
                ->waitFor('@site-menu')->script(self::SLOW_FRAMES);

            // The trip page has a reserve bar of its own, so no tab bar: the menu is the way to the rest of the site.
            $browser->assertMissing('[data-tabbar]')
                ->click('@site-menu')->waitFor('@menu-sheet')->waitUntil($inMenu, 3)
                ->assertSeeIn('@menu-sheet', 'Your trips')
                ->assertSeeIn('@menu-sheet', 'Discover')
                ->assertSeeIn('@menu-sheet', 'Settings')
                ->assertSeeIn('@menu-sheet', 'Log out')
                ->assertDontSeeIn('@menu-sheet', 'View public site');

            // Escape closes it and gives the focus back to the button that opened it
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@menu-sheet')->waitUntil($onButton, 3)
                // and a link in it really goes there
                ->click('@site-menu')->waitFor('@menu-sheet')
                ->clickLink('Discover')->waitForLocation('/discover');

            $browser->logout()->resize(1920, 1080);
        });
    }

    public function test_the_footer_links_and_the_host_on_a_trip_card_and_a_trip_page_keep_44px_targets_on_a_phone(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'name' => 'Trail Collective']);
        HostProfile::factory()->for($host)->create();
        $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek(), 'capacity' => 10]);

        // every footer link, and the host's name on a trip card and on the trip's own page, that is shown and under 44px high
        $small = "return [...document.querySelectorAll('footer a, [dusk=host-link-{$host->id}]')]
            .map((a) => [a, a.getBoundingClientRect()])
            .filter(([, r]) => r.width > 0 && r.height < 44)
            .map(([a, r]) => a.textContent.trim().slice(0, 30) + ' ' + Math.round(r.height));";

        $this->browse(function (Browser $browser) use ($host, $trip, $small) {
            foreach (['/trips', route('trips.show', $trip, false)] as $path) {
                $browser->resize(390, 844)->visit($path)->waitFor('@host-link-'.$host->id);

                $this->assertSame([], $browser->script($small)[0], "links below the 44px touch target on {$path}");
            }
        });
    }

    public function test_the_back_links_keep_44px_targets_on_a_phone(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create();
        $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
        $departure = TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek(), 'capacity' => 10]);
        $joiner = User::factory()->create(['role' => 'joiner']);
        $booking = Reservation::factory()->for($departure, 'departure')->create([
            'joiner_id' => $joiner->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'party_size' => 1,
        ]);
        $stranger = User::factory()->create(['role' => 'joiner']);

        $big = "(() => { const r = document.querySelector('[dusk=back]').getBoundingClientRect(); return r.height >= 44 && r.width >= 44; })()";

        $this->browse(function (Browser $browser) use ($host, $joiner, $stranger, $trip, $departure, $booking, $big) {
            $browser->loginAs($joiner)->resize(390, 844);
            foreach ([
                route('reservations.show', ['token' => $booking->public_token], false),
                route('trips.show', $trip, false),
                route('chat.show', $departure, false),
            ] as $path) {
                $browser->visit($path)->waitFor('@back')->assertScript($big, true);
            }

            $browser->loginAs($stranger)->visit(route('trips.join', $trip, false))->waitFor('@back')->assertScript($big, true);
            $browser->loginAs($host)->visit(route('host.checkin', $departure, false))->waitFor('@back')->assertScript($big, true);

            $browser->logout()->resize(1920, 1080);
        });
    }
}
