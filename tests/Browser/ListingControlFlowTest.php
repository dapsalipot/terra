<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\Visibility;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ListingControlFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** A host with one published, public trip running in three weeks. @return array{User, Trip} */
    private function offering(): array
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'name' => 'Trail Collective']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id,
            'title' => 'Sagada Echo Valley Hike',
            'place_id' => Place::factory()->create(['name' => 'Sagada', 'country' => 'Philippines'])->id,
        ]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeeks(3)]);

        return [$host, $trip];
    }

    public function test_a_host_can_take_an_offering_off_the_listings(): void
    {
        [$host, $trip] = $this->offering();
        $state = '@visibility-state-solo-'.$trip->id;
        $choices = '@visibility-solo-'.$trip->id;
        $apply = '@visibility-apply-solo-'.$trip->id;
        $radio = 'listing-solo-'.$trip->id;

        $this->browse(function (Browser $browser) use ($host, $trip, $state, $choices, $apply, $radio) {
            $browser->loginAs($host)
                // listed to everyone to begin with, which is what gives its absence below any meaning
                ->visit('/trips')
                ->assertSee($trip->title)
                ->visit('/host/trips')
                ->waitFor($state)
                // The button says how the trip is listed now, before anything is opened
                ->assertSeeIn($state, 'Everyone')
                ->assertAttribute($state, 'aria-expanded', 'false')
                ->click($state)
                ->waitFor($choices)
                ->assertAttribute($state, 'aria-expanded', 'true')
                // The choices say what they reach: all of an offering's schedules, and this one has the one
                ->assertAttribute($choices, 'aria-label', 'Who can see it, for this schedule of Sagada Echo Valley Hike')
                ->assertAttribute($apply, 'aria-label', 'Apply to this schedule of Sagada Echo Valley Hike')
                // Nothing to apply until something is picked, and picking is not applying: an arrow key on a radio
                // group changes the pick the same way, and it must not touch the listing.
                ->assertDisabled($apply)
                ->radio($radio, 'link')
                ->assertEnabled($apply)
                ->pause(600)
                ->assertSeeIn($state, 'Everyone')
                ->click($apply)
                // "Link only" is also one of the choices' own labels, so waiting for those words in the page proves nothing:
                // the button is drawn from the saved trip, so it only says it once the change has landed
                ->waitForTextIn($state, 'Link only')
                // the panel has closed with nothing left to apply, and the focus is on the button, because the
                // button that was just pressed has switched itself off
                ->assertMissing($apply)
                ->assertFocused($state);

            // said aloud as well: the region is visually hidden, so read its text rather than look for it
            $spoken = $browser->script('return document.querySelector(\'[dusk="visibility-status"]\').textContent')[0];
            $this->assertSame('Who can see this schedule of Sagada Echo Valley Hike: Link only.', trim($spoken));

            $browser->logout()
                ->visit('/trips')
                ->assertDontSee($trip->title)
                // off the listings is not off the internet: the link still opens it
                ->visit('/t/'.$trip->slug)
                ->assertSee($trip->title);
        });
    }

    /** Escape closes the choices without changing anything, and hands the focus back to the button that opened them. */
    public function test_escape_closes_the_choices_and_changes_nothing(): void
    {
        [$host, $trip] = $this->offering();
        $state = '@visibility-state-solo-'.$trip->id;
        $apply = '@visibility-apply-solo-'.$trip->id;

        $this->browse(function (Browser $browser) use ($host, $trip, $state, $apply) {
            $browser->loginAs($host)
                ->visit('/host/trips')
                ->waitFor($state)
                ->click($state)
                ->waitFor($apply)
                ->radio('listing-solo-'.$trip->id, 'link');

            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);

            $browser->waitUntilMissing($apply)
                ->assertFocused($state)
                ->assertSeeIn($state, 'Everyone');

            $this->assertSame('public', $trip->fresh()->visibility);
        });
    }

    /**
     * A trip nobody can find is a trip that is only ever sent, so the page a host lands on after publishing one
     * has to be ready to send it: the share panel is already open, holding that trip's own address.
     */
    public function test_publishing_a_link_only_trip_opens_the_share_panel(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $pulag = Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines']);

        $this->browse(function (Browser $browser) use ($host, $pulag) {
            $browser->loginAs($host)
                ->visit('/host/trips/create')
                ->waitForText('New trip')
                ->waitFor('@destination-search')
                ->type('@destination-search', 'pulag')
                ->waitFor('@place-option-'.$pulag->id)
                ->click('@place-option-'.$pulag->id)
                ->waitForText('Mount Pulag')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('The trip')
                ->waitFor('@trip-title')
                ->type('@trip-title', 'Link Only Traverse')
                ->click('@wizard-next')
                ->waitForText('Everything a joiner gets')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('Logistics')
                ->waitFor('@dep-0-dates');

            $this->pickDates($browser, 'dep-0-dates', now()->addWeek()->format('Y-m-d'));

            $browser->click('@wizard-next')
                ->waitFor('@trip-price')
                ->type('@trip-price', '1500')
                ->click('@wizard-next')
                ->waitForText('Review & publish')
                ->waitFor('@visibility-link')
                ->click('@visibility-link')
                // The pick is a Livewire round trip, and the publish button is switched off for as long as one is out
                // (clicking it then does nothing). The chosen option's card gets its ring only once the answer is back.
                ->waitFor('label.ring-moss [dusk="visibility-link"]')
                ->click('@wizard-publish')
                // The publish button only goes when the trips list replaces the wizard, so that is what this waits for.
                ->waitUntilMissing('@wizard-publish')
                ->waitFor('@share-url')
                ->assertVisible('@share-url')
                ->assertAttribute('@share-toggle', 'aria-expanded', 'true');

            // and it is that trip's address in the field, not just any
            $trip = Trip::where('title', 'Link Only Traverse')->sole();
            $this->assertSame(Visibility::LINK, $trip->visibility);
            $this->assertStringEndsWith('/t/'.$trip->slug, $browser->value('@share-url'));
        });
    }

    /**
     * The choices open under a button that fills a phone's width, so they have to fit inside the screen at the narrowest
     * phones, every row of them a 44px target, and Apply has to stay one.
     */
    public function test_the_choices_fit_a_small_phone(): void
    {
        [$host, $trip] = $this->offering();
        $state = '@visibility-state-solo-'.$trip->id;
        $apply = '@visibility-apply-solo-'.$trip->id;

        $this->browse(function (Browser $browser) use ($host, $trip, $state, $apply) {
            $browser->loginAs($host)
                ->resize(390, 844)
                ->visit('/host/trips')
                // a phone is shown the list of trips first, and the trip once it is tapped
                ->waitFor('@open-solo-'.$trip->id)
                ->assertMissing($state)
                ->click('@open-solo-'.$trip->id)
                ->waitFor($state)
                // WebDriver would scroll the button to the bottom edge, which on a phone is under the tab bar
                ->tap(fn (Browser $b) => $this->centre($b, 'visibility-state-solo-'.$trip->id))
                ->click($state)
                ->waitFor($apply);

            $this->assertLessThan(640, $browser->script('return innerWidth')[0], 'The phone layout (below sm) is what this measures.');

            foreach ([320, 360, 375] as $width) {
                // Narrow the console's own column to what a phone of this width leaves it, so the test does not
                // depend on how narrow the browser window will go.
                $browser->script("document.getElementById('host-main').style.cssText = 'width: {$width}px; max-width: {$width}px'");
                [$left, $right, $applyHeight, $shortest] = $this->measured($browser, $trip->id);

                $this->assertGreaterThanOrEqual(0, $left, "At {$width}px the choices run off the left of the screen.");
                $this->assertLessThanOrEqual($width, $right, "At {$width}px the choices run off the right of the column.");
                $this->assertGreaterThanOrEqual(44, $applyHeight, "At {$width}px Apply should still be a 44px target.");
                $this->assertGreaterThanOrEqual(44, $shortest, "At {$width}px every choice should be a 44px target.");
            }

            $browser->resize(1920, 1080);
        });
    }

    /** Where the choices sit and how tall their targets are, in px: [left, right, Apply height, the shortest choice]. */
    private function measured(Browser $browser, int $tripId): array
    {
        return $browser->script(<<<JS
            const panel = document.getElementById('listing-solo-{$tripId}').getBoundingClientRect();
            const apply = document.querySelector('[dusk="visibility-apply-solo-{$tripId}"]').getBoundingClientRect();
            const heights = [...document.querySelectorAll('#listing-solo-{$tripId} label')].map(l => l.getBoundingClientRect().height);

            return [panel.left, panel.right, apply.height, Math.min(...heights)];
            JS)[0];
    }
}
