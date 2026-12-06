<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\User;
use App\Support\Accents;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Your page is five parts down the left with one open on the right. The top of the page is a copy of it that is edited where it is
 * drawn: tap the tagline and its field opens under it. Save is only there while something has changed, and what is typed in one part
 * waits, unsaved, while another is open. Below a laptop's width the parts and the open part are two screens.
 */
class YourPageFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function host(): User
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'name' => 'Trail Collective', 'avatar' => null]);
        HostProfile::factory()->for($host)->create([
            'currency' => 'PHP', 'tagline' => null, 'bio' => null, 'location' => null, 'municipality_id' => null,
            'vibes' => [], 'highlights' => [], 'links' => [], 'accent' => 'moss',
        ]);

        return $host;
    }

    public function test_a_host_changes_the_top_of_the_page_where_it_is_drawn_and_keeps_it_across_parts_until_saved(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)
                ->resize(1440, 900)
                ->visit('/host/profile')
                ->waitFor('@top-live')
                // nothing to save, and the tagline's field is shut until it is asked for
                ->assertMissing('@save-bar')
                ->assertMissing('@tagline')
                ->assertSeeIn('@live-tagline', 'Add a one-line promise')
                ->click('@live-tagline')
                ->waitFor('@tagline')
                ->type('@tagline', 'Sunrise treks')
                // the copy of the page says it as it is typed, and Save appears
                ->waitForTextIn('@live-tagline', 'Sunrise treks')
                ->waitFor('@save-bar')
                // a colour is one tap, and the copy takes it. The bar rides the bottom of the screen, so the swatch is centred
                // rather than left where WebDriver would click it, under the bar.
                ->tap(fn (Browser $b) => $this->centre($b, 'accent-terra'))
                ->click('@accent-terra')
                ->waitUntil("document.querySelector('[dusk=\"top-live\"]').getAttribute('style').includes('".Accents::hex('terra')."')")
                // another part opens, and what was changed is still waiting
                ->click('@part-about')
                ->waitFor('@bio')
                ->assertMissing('@top-live')
                ->assertVisible('@save-bar')
                ->click('@part-top')
                ->waitFor('@top-live')
                ->assertSeeIn('@live-tagline', 'Sunrise treks')
                ->click('@save-profile')
                ->waitUntilMissing('@save-bar')
                ->waitForText('Profile saved.');

            $profile = $host->hostProfile->fresh();
            $this->assertSame('Sunrise treks', $profile->tagline);
            $this->assertSame('terra', $profile->accent);

            $browser->resize(1920, 1080);
        });
    }

    public function test_a_host_picks_a_town_by_typing_a_few_letters_of_it(): void
    {
        $host = $this->host();
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        Municipality::factory()->inProvince('pangasinan')->create(['name' => 'Dagupan']);

        $this->browse(function (Browser $browser) use ($host, $kabayan) {
            $browser->loginAs($host)
                ->resize(1440, 900)
                ->visit('/host/profile')
                ->waitFor('@live-base')
                ->assertSeeIn('@live-base', 'Add where you are based')
                ->click('@live-base')
                // with no town yet the search is already open, and there is nothing to pick from until something is typed
                ->waitFor('@base-search')
                ->assertMissing('@base-pick-'.$kabayan->id)
                ->type('@base-search', 'kab')
                ->waitFor('@base-pick-'.$kabayan->id)
                ->assertSee('Benguet')
                ->click('@base-pick-'.$kabayan->id)
                ->waitForTextIn('@live-base', 'Kabayan, Benguet')
                ->waitFor('@save-bar')
                ->click('@save-profile')
                ->waitUntilMissing('@save-bar');

            $this->assertSame($kabayan->id, $host->hostProfile->fresh()->municipality_id);

            $browser->resize(1920, 1080);
        });
    }

    public function test_a_host_writes_a_reason_to_join_and_takes_it_off_again(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->loginAs($host)
                ->resize(1440, 900)
                ->visit('/host/profile?part=why')
                ->waitFor('@why-write')
                ->assertMissing('@why-lines')
                ->click('@why-write')
                ->waitFor('@why-own')
                ->type('@why-own', 'Hot coffee at the summit');

            // Enter adds the line, as the Add button does
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ENTER);

            $browser->waitFor('@why-lines')
                ->assertSeeIn('@why-lines', 'Hot coffee at the summit')
                ->waitFor('@save-bar')
                ->click('@why-remove-0')
                ->waitUntilMissing('@why-lines')
                // put back as it was saved, so there is nothing left to save
                ->waitUntilMissing('@save-bar');

            $browser->resize(1920, 1080);
        });
    }

    public function test_a_phone_goes_from_the_list_of_parts_to_one_and_the_button_goes_back(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host) {
                $browser->loginAs($host)
                    ->visit('/host')
                    ->visit('/host/profile')
                    // the list is the first screen, and no part is open yet
                    ->waitFor('@part-about')
                    ->assertVisible('@part-top')
                    ->assertMissing('@top-live')
                    ->assertMissing('@all-parts')
                    ->click('@part-about')
                    ->waitFor('@bio')
                    ->assertMissing('@part-top')
                    ->waitUntil("document.activeElement.id === 'offering-title-about'")
                    // the button is the way back, and the focus lands on the part it came from
                    ->click('@all-parts')
                    ->waitFor('@part-about')
                    ->assertMissing('@bio')
                    ->waitUntil("document.activeElement.id === 'rail-about'")
                    // it stepped back rather than added the list on top of the part, so Back leaves the page
                    ->back()
                    ->waitUntil("location.pathname === '/host'");
            });
        });
    }
}
