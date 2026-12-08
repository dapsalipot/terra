<?php

namespace Tests\Browser;

use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Pickup and drop-off points on a trip are chosen from the host's saved ones with a search box, or added to that list from a dialog
 * without leaving the trip. A point marked "always" is already chosen when a new trip starts.
 */
class PointPickerFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** Every animation frame comes 60ms late, as on a busy phone. x-trap starts on a timer, so a pop-up must not depend on a quick frame. */
    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    private User $host;

    private Municipality $kabayan;

    private Place $pulag;

    private function world(): void
    {
        $this->host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($this->host)->create(['currency' => 'PHP']);
        $this->kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        $this->pulag = Place::factory()->inMunicipality($this->kabayan)->create(['name' => 'Mount Pulag']);
    }

    private function point(string $kind, string $label, array $extra = []): HostMeetupPreset
    {
        return HostMeetupPreset::create(['host_id' => $this->host->id, 'kind' => $kind, 'label' => $label, 'municipality_id' => $this->kabayan->id, ...$extra]);
    }

    /** A new trip to a Philippine mountain, on the step with the pickup and drop-off cards. */
    private function logistics(Browser $browser): Browser
    {
        $browser->loginAs($this->host)->visit('/host/trips/create')->waitFor('@wizard-next');
        $browser->script('const wire = window.Livewire.all()[0].$wire; wire.addDestination('.$this->pulag->id.'); wire.set("step", 4)');

        return $browser->waitFor('@card-pickup-points')->pause(300);
    }

    /** Opens a card that is closed because nothing is chosen in it yet, and scrolls its search into the middle of the screen. */
    private function open(Browser $browser, string $card, string $search): void
    {
        if (! $browser->script("return document.querySelector('[dusk={$search}]').getClientRects().length > 0")[0]) {
            $browser->click("@card-{$card}")->waitFor("@{$search}");
        }

        $browser->script("document.querySelector('[dusk={$search}]').scrollIntoView({ block: 'center' })");
        $browser->pause(400);
    }

    private function press(Browser $browser, string ...$keys): void
    {
        foreach ($keys as $key) {
            // to the page, not to the focused element: a file input in the dialog reads keys sent to it as a path
            $browser->driver->getKeyboard()->pressKey($key)->releaseKey($key);
            $browser->pause(250);
        }
    }

    public function test_a_new_trip_starts_with_the_always_points_and_a_host_can_take_one_off(): void
    {
        $this->world();
        $this->point('pickup', 'Cubao terminal', ['always_include' => true, 'address' => 'EDSA']);
        $this->point('pickup', 'Baguio terminal');
        $this->point('dropoff', 'Victory Liner', ['always_include' => true]);

        $this->browse(function (Browser $browser) {
            $this->logistics($browser)
                // both cards are open on what is already chosen, and nothing else is
                ->waitFor('@meetup-0')->assertSeeIn('@meetup-0', 'Cubao terminal')->assertSeeIn('@meetup-0', 'EDSA, Kabayan, Benguet')
                ->assertSeeIn('@drop-0', 'Victory Liner')
                ->assertMissing('@meetup-1');

            // it can come off this trip, and is offered again from the search
            $browser->click('@meetup-0-remove')->waitUntilMissing('@meetup-0')
                ->click('@pickup-search')->waitFor('@pickup-new');
            $browser->assertVisible('@pickup-point-'.HostMeetupPreset::where('label', 'Cubao terminal')->value('id'));

            // and the saved point is still in the list, marked as it was
            $this->assertTrue(HostMeetupPreset::where('label', 'Cubao terminal')->value('always_include'));
            $browser->logout();
        });
    }

    public function test_the_search_narrows_the_saved_points_and_the_keyboard_chooses_one(): void
    {
        $this->world();
        $baguio = $this->point('pickup', 'Baguio terminal', ['address' => 'Gate 3']);
        $this->point('pickup', 'Cubao terminal');

        $this->browse(function (Browser $browser) use ($baguio) {
            $this->logistics($browser);
            $this->open($browser, 'pickup-points', 'pickup-search');
            $browser->assertAttribute('@pickup-search', 'role', 'combobox')->assertAttribute('@pickup-search', 'aria-expanded', 'false');

            // focus opens the list: both points and the way to add another
            $this->open($browser, 'pickup-points', 'pickup-search');
            $browser->click('@pickup-search')->waitFor('@pickup-new')
                ->assertAttribute('@pickup-search', 'aria-expanded', 'true')
                ->assertVisible('@pickup-point-'.$baguio->id);

            // typing narrows it to what matches, by name or address, and highlights the first
            $browser->type('@pickup-search', 'gate')->pause(300)
                ->assertVisible('@pickup-point-'.$baguio->id)->assertDontSee('Cubao terminal')
                ->assertAttribute('@pickup-search', 'aria-activedescendant', 'pickup-option-'.$baguio->id);

            // Enter chooses it: the row appears, the box empties, the list closes, and the focus stays where it was
            $this->press($browser, WebDriverKeys::ENTER);
            $browser->waitFor('@meetup-0')->assertSeeIn('@meetup-0', 'Baguio terminal')
                ->assertInputValue('@pickup-search', '')->assertAttribute('@pickup-search', 'aria-expanded', 'false')
                ->assertScript('document.activeElement.getAttribute("dusk")', 'pickup-search')
                ->assertMissing('@pickup-point-'.$baguio->id);

            // what is chosen is not offered again, and Escape puts the list away without leaving the box
            $this->press($browser, WebDriverKeys::ARROW_DOWN);
            $browser->assertAttribute('@pickup-search', 'aria-expanded', 'true')->assertDontSee('Baguio terminal Gate 3');
            $this->press($browser, WebDriverKeys::ESCAPE);
            $browser->assertAttribute('@pickup-search', 'aria-expanded', 'false')->assertScript('document.activeElement.getAttribute("dusk")', 'pickup-search');

            // the time belongs to this trip, not to the saved point
            $browser->type('@meetup-0-time', '0530AM')->pause(200)->assertInputValue('@meetup-0-time', '05:30');
            $browser->logout();
        });
    }

    public function test_a_new_point_is_made_in_a_dialog_saved_to_the_list_and_chosen(): void
    {
        $this->world();

        $this->browse(function (Browser $browser) {
            $this->logistics($browser);

            // with nothing saved the list is only the way to add, and Enter takes the typed words to the form
            $this->open($browser, 'drop-off-points', 'dropoff-search');
            $browser->click('@dropoff-search')->type('@dropoff-search', 'Burnham Park gate')->pause(300);
            $this->press($browser, WebDriverKeys::ENTER);
            $browser->waitFor('@spot-dialog')->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")->pause(300)
                ->waitForTextIn('@spot-dialog', 'Add a drop-off point')
                ->assertInputValue('@spot-label', 'Burnham Park gate');
            // the words came from the search, so the next key adds to them: the caret is at the end, nothing is selected
            $this->assertSame([17, 17], $browser->script('const box = document.getElementById("spot-label"); return [box.selectionStart, box.selectionEnd]')[0]);

            // the town is asked for, as on the points page
            $browser->click('@save-spot')->waitForTextIn('@spot-dialog', 'Pick the province');
            $browser->select('@preset-province', 'benguet')
                ->waitFor('@preset-municipality option[value="'.$this->kabayan->id.'"]', 15)
                ->select('@preset-municipality', (string) $this->kabayan->id)
                ->type('#spot-address', 'Session Road')
                ->click('@save-spot')->waitUntilMissing('@spot-dialog')
                ->waitFor('@drop-0')->assertSeeIn('@drop-0', 'Burnham Park gate')->assertSeeIn('@drop-0', 'Session Road, Kabayan, Benguet');

            $this->assertSame(['dropoff', 'Burnham Park gate', $this->kabayan->id],
                HostMeetupPreset::get()->map(fn ($p) => [$p->kind, $p->label, $p->municipality_id])->first());
            $this->assertSame(1, HostMeetupPreset::count());
            $browser->logout();
        });
    }

    public function test_the_add_dialog_keeps_the_keyboard_inside_and_hands_it_back(): void
    {
        $this->world();

        $this->browse(function (Browser $browser) {
            $this->logistics($browser);
            $this->open($browser, 'pickup-points', 'pickup-search');
            $browser->script(self::SLOW_FRAMES);
            $browser->click('@pickup-search')->waitFor('@pickup-new')->click('@pickup-new')->waitFor('@spot-dialog');

            $inside = "document.querySelector('[dusk=spot-dialog]').contains(document.activeElement)";
            $browser->waitUntil($inside)->pause(500);

            $stayed = true;
            foreach (range(1, 18) as $tab) {
                $this->press($browser, WebDriverKeys::TAB);
                $stayed = $stayed && $browser->script("return {$inside}")[0];
            }
            $this->assertTrue($stayed, 'Tab left the dialog');

            $this->press($browser, WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('@spot-dialog')->pause(500)
                ->assertScript('document.activeElement.getAttribute("dusk")', 'pickup-search');
            $browser->logout();
        });
    }

    public function test_the_rows_and_the_options_are_easy_to_hit_on_a_phone(): void
    {
        $this->world();
        $this->point('pickup', 'Cubao terminal', ['always_include' => true]);
        $other = $this->point('pickup', 'Baguio terminal');

        $this->browse(function (Browser $browser) use ($other) {
            $browser->resize(390, 844);
            $this->logistics($browser);
            $this->open($browser, 'pickup-points', 'pickup-search');
            $browser->click('@pickup-search')->waitFor('@pickup-point-'.$other->id)->pause(300);

            $size = $browser->script(<<<'JS'
                const box = (dusk) => document.querySelector(`[dusk="${dusk}"]`).getBoundingClientRect();
                return {
                    remove: [box('meetup-0-remove').width, box('meetup-0-remove').height],
                    time: box('meetup-0-time').height,
                    search: box('pickup-search').height,
                    option: box('pickup-new').height,
                    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                };
            JS)[0];

            $this->assertGreaterThanOrEqual(44, $size['remove'][0]);
            $this->assertGreaterThanOrEqual(44, $size['remove'][1]);
            $this->assertGreaterThanOrEqual(44, $size['time']);
            $this->assertGreaterThanOrEqual(44, $size['search']);
            $this->assertGreaterThanOrEqual(44, $size['option']);
            $this->assertSame(0, (int) $size['overflow'], 'the page scrolls sideways');
            $browser->logout()->resize(1920, 1080);
        });
    }

    /**
     * Choosing a point makes the server change the pickup list, and Livewire swaps a list it changes whole. A time typed before the
     * click goes with it; the boxes wait while the answer is on its way, so none is typed into a list about to be swapped.
     */
    public function test_a_time_typed_before_the_next_point_is_chosen_is_kept_and_the_boxes_wait_meanwhile(): void
    {
        $this->world();
        $this->point('pickup', 'Cubao terminal', ['always_include' => true]);
        $baguio = $this->point('pickup', 'Baguio terminal');

        $this->browse(function (Browser $browser) use ($baguio) {
            $this->logistics($browser);
            $this->open($browser, 'pickup-points', 'pickup-search');
            $browser->type('@meetup-0-time', '0530AM')->click('@pickup-search')->waitFor('@pickup-point-'.$baguio->id);
            $browser->script('const send = window.fetch.bind(window); window.fetch = (...args) => String(args[0]?.url ?? args[0]).includes("/livewire/update") ? new Promise((resolve) => setTimeout(resolve, 1500)).then(() => send(...args)) : send(...args);');

            $browser->click('@pickup-point-'.$baguio->id)->pause(300)
                // the answer is a second away: the box waits
                ->assertAttribute('@meetup-0-time', 'disabled', 'true')
                ->waitFor('@meetup-1', 15)->pause(500)
                ->assertAttributeMissing('@meetup-0-time', 'disabled')
                ->assertInputValue('@meetup-0-time', '05:30');
            $this->assertSame('05:30', $browser->script('return window.Livewire.all()[0].$wire.$get("meetups.0.time")')[0]);
            $browser->logout();
        });
    }
}
