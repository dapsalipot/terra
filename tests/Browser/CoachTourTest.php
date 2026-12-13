<?php

namespace Tests\Browser;

use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The site tour, as a new host or joiner meets it: started from the button on Help, a ring round each part of the navigation and a
 * card beside it that says what the part is for. Tried on a phone, where the tab bar is the navigation and the card docks at the top,
 * and on a desktop, where the parts are in a sidebar (the card goes beside one) or a bar along the top (the card goes under one).
 * Screen frames are slowed on the phone, as on a busy one, which is when a card placed or trapped a frame late would show.
 */
class CoachTourTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    private const HOST_PHONE = ['new-trip' => 'Post a trip', 'trips' => 'My trips', 'page' => 'Your page', 'more' => 'More'];

    private const HOST_DESKTOP = ['new-trip' => 'Post a trip', 'trips' => 'My trips', 'payments' => 'Payments', 'page' => 'Your page', 'help' => 'Help'];

    private const JOINER_PHONE = ['explore' => 'Explore', 'discover' => 'Discover', 'my-trips' => 'Your trips', 'account' => 'Account', 'actions' => 'Actions'];

    private const JOINER_DESKTOP = ['explore' => 'Explore', 'discover' => 'Discover', 'my-trips' => 'Your trips', 'help' => 'Help'];

    private function host(): User
    {
        return User::factory()->host()->create();
    }

    /** Opens Help signed in and starts the tour from its button. */
    private function begin(Browser $browser, User $user, int $width, int $height, bool $slow = false): void
    {
        $browser->loginAs($user)->resize($width, $height)->visit('/help')->waitFor('@help-tour');

        if ($slow) {
            $browser->script(self::SLOW_FRAMES);
        }

        $browser->click('@help-tour')->waitFor('@coach')->waitUntil("document.getAnimations().every((a) => a.playState !== 'running')");
    }

    /** What the screen shows of one stop: the part's box, the ring's, the card's, and whether the part is under the sheet that takes clicks. */
    private function look(Browser $browser, string $key): array
    {
        $script = <<<JS
        const part = [...document.querySelectorAll('[data-coach~="{$key}"]')].find((el) => el.getBoundingClientRect().width > 0);
        const box = (el) => { const r = el.getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom]; };
        const p = part.getBoundingClientRect();
        const covered = document.elementFromPoint(p.left + p.width / 2, p.top + p.height / 2);

        return JSON.stringify({
            part: box(part),
            ring: box(document.querySelector('[dusk="coach-ring"] .coach-ring')),
            card: box(document.querySelector('[dusk="coach"]')),
            width: window.innerWidth,
            height: window.innerHeight,
            covered: covered !== null && covered.closest('[dusk="coach-ring"]') !== null,
        });
        JS;

        return json_decode($browser->script($script)[0], true);
    }

    /** The ring is round the part, the card is whole on screen and clear of the ring, and the part cannot be clicked through the sheet. */
    private function assertStop(Browser $browser, string $key, string $title, string $count): void
    {
        $browser->waitForTextIn('@coach-count', $count)->waitForTextIn('@coach-title', $title)->pause(250);
        $seen = $this->look($browser, $key);

        foreach ([-6, -6, 6, 6] as $side => $margin) {
            $this->assertEqualsWithDelta($seen['part'][$side] + $margin, $seen['ring'][$side], 1.5, "the ring is 6px round {$key}, side {$side}");
        }

        [$left, $top, $right, $bottom] = $seen['card'];
        $this->assertTrue($left >= 0 && $top >= 0 && $right <= $seen['width'] && $bottom <= $seen['height'], "the card is whole on screen at {$key}: ".json_encode($seen['card']));

        [$ringLeft, $ringTop, $ringRight, $ringBottom] = $seen['ring'];
        $this->assertTrue($right <= $ringLeft || $left >= $ringRight || $bottom <= $ringTop || $top >= $ringBottom, "the card is clear of the ring at {$key}");
        $this->assertTrue($seen['covered'], "{$key} is under the sheet that takes the clicks, so it is looked at and not used");
    }

    /** Every stop in order, then Done. */
    private function walk(Browser $browser, array $stops): void
    {
        $count = count($stops);
        $at = 0;

        foreach ($stops as $key => $title) {
            $this->assertStop($browser, $key, $title, (++$at).' of '.$count);

            if ($at < $count) {
                $browser->assertVisible('@coach-skip')->click('@coach-next');
            }
        }

        // the last stop ends it: Done, and no Skip left to offer
        $browser->assertSeeIn('@coach-next', 'Done')->assertMissing('@coach-skip')->click('@coach-next')->waitUntilMissing('@coach');
    }

    private function assertTourIsOver(Browser $browser): void
    {
        $browser->waitUntilMissing('@coach')
            ->assertScript("! document.body.classList.contains('overflow-hidden')")
            ->waitUntil("document.activeElement === document.querySelector('[dusk=\"help-tour\"]')");
    }

    private function escape(Browser $browser): void
    {
        $browser->tap(fn (Browser $page) => $page->driver->getKeyboard()->pressKey(WebDriverKeys::ESCAPE)->releaseKey(WebDriverKeys::ESCAPE));
    }

    public function test_a_joiner_is_walked_round_the_phone_site(): void
    {
        $joiner = User::factory()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->begin($browser, $joiner, 390, 844, slow: true);

            // the focus is in the card, on Next, and the page behind does not scroll
            $browser->assertScript("document.activeElement === document.querySelector('[dusk=\"coach-next\"]')")
                ->assertScript("document.body.classList.contains('overflow-hidden')")
                ->assertMissing('@coach-back');

            $this->walk($browser, self::JOINER_PHONE);
            $this->assertTourIsOver($browser);
        });
    }

    public function test_back_goes_to_the_stop_before(): void
    {
        $joiner = User::factory()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->begin($browser, $joiner, 390, 844);

            $browser->waitForTextIn('@coach-title', 'Explore')->click('@coach-next')->waitForTextIn('@coach-title', 'Discover')
                ->assertVisible('@coach-back')->click('@coach-back')->waitForTextIn('@coach-title', 'Explore')
                ->assertSeeIn('@coach-count', '1 of 5')->assertMissing('@coach-back')
                // Back is gone at the first stop, and the keyboard is not left on it: it is on the way on
                ->assertScript("document.activeElement === document.querySelector('[dusk=\"coach-next\"]')");
        });
    }

    public function test_a_click_on_the_dimmed_page_leaves_the_keyboard_in_the_card(): void
    {
        $joiner = User::factory()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->begin($browser, $joiner, 1440, 900);

            // the sheet takes the click, and the card keeps the focus, so Escape still ends the tour
            $browser->click('@coach-ring')->pause(200)
                ->assertScript("document.querySelector('[dusk=\"coach\"]').contains(document.activeElement)");

            $this->escape($browser);
            $this->assertTourIsOver($browser);
        });
    }

    public function test_a_host_is_walked_round_the_desktop_console(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $this->begin($browser, $host, 1440, 900);

            $this->walk($browser, self::HOST_DESKTOP);
            $this->assertTourIsOver($browser);
        });
    }

    public function test_a_joiner_is_walked_along_the_desktop_bar(): void
    {
        $joiner = User::factory()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->begin($browser, $joiner, 1440, 900);

            $this->walk($browser, self::JOINER_DESKTOP);
            $this->assertTourIsOver($browser);
        });
    }

    public function test_a_host_on_a_phone_is_shown_only_what_is_on_the_screen(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            // Payments and Help are in the sidebar and in the More sheet, not on the tab bar: the tour has four stops here, not six
            $this->begin($browser, $host, 390, 844, slow: true);

            $this->walk($browser, self::HOST_PHONE);
            $this->assertTourIsOver($browser);
        });
    }

    public function test_escape_skip_and_a_new_shape_of_screen_each_end_the_tour(): void
    {
        $joiner = User::factory()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->begin($browser, $joiner, 390, 844);

            $this->escape($browser);
            $this->assertTourIsOver($browser);

            $browser->click('@help-tour')->waitFor('@coach')->click('@coach-skip');
            $this->assertTourIsOver($browser);

            // a phone turned on its side is a desktop's navigation: the parts being pointed at are gone, so the tour is
            $browser->click('@help-tour')->waitFor('@coach')->resize(1200, 800)->waitUntilMissing('@coach')
                ->assertScript("! document.body.classList.contains('overflow-hidden')");

            // and the other way: a desktop's parts are gone on a phone
            $browser->click('@help-tour')->waitFor('@coach')->resize(390, 844)->waitUntilMissing('@coach')
                ->assertScript("! document.body.classList.contains('overflow-hidden')");
        });
    }

    public function test_the_keyboard_stays_in_the_card(): void
    {
        $joiner = User::factory()->create();

        $this->browse(function (Browser $browser) use ($joiner) {
            $this->begin($browser, $joiner, 1440, 900);

            // more presses than the card has buttons, forwards and then back: the focus never leaves it
            foreach ([WebDriverKeys::TAB, WebDriverKeys::TAB, WebDriverKeys::TAB, WebDriverKeys::TAB, WebDriverKeys::TAB] as $key) {
                $browser->tap(fn (Browser $page) => $page->driver->getKeyboard()->pressKey($key)->releaseKey($key));
                $browser->assertScript("document.querySelector('[dusk=\"coach\"]').contains(document.activeElement)");
            }

            // Enter on Next is a way to walk it: the focus has stayed on that button from stop to stop
            $browser->script("document.querySelector('[dusk=\"coach-next\"]').focus()");
            $browser->tap(fn (Browser $page) => $page->driver->getKeyboard()->pressKey(WebDriverKeys::ENTER)->releaseKey(WebDriverKeys::ENTER));
            $browser->waitForTextIn('@coach-title', 'Discover')
                ->assertScript("document.activeElement === document.querySelector('[dusk=\"coach-next\"]')");
        });
    }
}
