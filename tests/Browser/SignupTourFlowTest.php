<?php

namespace Tests\Browser;

use App\Models\User;
use App\Support\SignupTour;
use Closure;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The tour on the sign-up page, in a real browser: its tabs, its layout and its movement, which the component tests
 * cannot see. The photo column's text is checked here too, because the contrast audit skips words over a picture.
 */
class SignupTourFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_the_tabs_answer_to_clicks_and_arrow_keys(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1440, 900)->visit('/register')->waitFor('@tour-tab-find')
                ->click('@tour-tab-day')
                ->assertAttribute('@tour-tab-day', 'aria-selected', 'true')->assertAttribute('@tour-tab-find', 'aria-selected', 'false')
                ->waitFor('@tour-panel-day')->waitUntilMissing('@tour-panel-find')
                ->keys('@tour-tab-day', '{arrow_right}')->assertFocused('@tour-tab-map')->waitFor('@tour-panel-map')
                // round from either end
                ->keys('@tour-tab-map', '{arrow_right}')->assertFocused('@tour-tab-find')
                ->keys('@tour-tab-find', '{arrow_left}')->assertFocused('@tour-tab-map')
                ->keys('@tour-tab-map', '{home}')->assertFocused('@tour-tab-find')
                ->keys('@tour-tab-find', '{end}')->assertFocused('@tour-tab-map')
                // one stop for the Tab key: only the shown step's tab
                ->assertAttribute('@tour-tab-map', 'tabindex', '0')->assertAttribute('@tour-tab-find', 'tabindex', '-1')
                ->resize(1920, 1080);
        });
    }

    public function test_the_side_panel_reads_clearly_whatever_the_photo_behind_it(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1440, 900);

            foreach (['joiner', 'host'] as $role) {
                $browser->visit("/register?role={$role}")->waitFor('[data-tour=panel]');

                foreach (SignupTour::STEPS[$role] as $step) {
                    $seen = $this->pickStep($browser, $step['key'])->script(self::WORST_CASE)[0];
                    // the canary: it read at least the four tabs, "Join ka na", the title and every feature
                    $this->assertGreaterThanOrEqual(count($step['features']) + 6, $seen['checked']);
                    $this->assertSame([], $seen['failures'], "{$role} {$step['key']}");
                }
            }

            $browser->resize(1920, 1080);
        });
    }

    /** Every line in the photo column, against the lightest the photo could be behind its veil. */
    private const WORST_CASE = <<<'JS'
    const rgba = (c) => { const p = c.match(/[\d.]+/g).map(Number); return { r: p[0], g: p[1], b: p[2], a: p[3] ?? 1 }; };
    const over = (top, under) => ({ r: top.r * top.a + under.r * (1 - top.a), g: top.g * top.a + under.g * (1 - top.a), b: top.b * top.a + under.b * (1 - top.a), a: 1 });
    const lum = ({ r, g, b }) => [r, g, b].map((v) => v / 255).map((v) => (v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);

    // Colours at rest: a tab read part-way through its 150ms fade is neither of its two states.
    document.head.insertAdjacentHTML('beforeend', '<style>* { transition: none !important; }</style>');

    const panel = document.querySelector('[data-photo-panel]');
    const worst = over(rgba(getComputedStyle(panel.querySelector('[data-photo-veil]')).backgroundColor), { r: 255, g: 255, b: 255 });
    let checked = 0;
    const failures = [];

    for (const el of panel.querySelectorAll('*')) {
        if (![...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) continue;
        if (el.closest('[aria-hidden=true], .wordmark') || !el.getClientRects().length) continue;

        const layers = [];
        for (let n = el; n !== panel; n = n.parentElement) layers.unshift(rgba(getComputedStyle(n).backgroundColor));
        const behind = layers.reduce((under, layer) => over(layer, under), worst);
        const style = getComputedStyle(el);
        const [light, dark] = [lum(over(rgba(style.color), behind)), lum(behind)].sort((a, b) => b - a);
        const ratio = (light + .05) / (dark + .05);
        const size = parseFloat(style.fontSize);

        checked++;
        if (ratio < (size >= 24 || (size >= 18.66 && parseInt(style.fontWeight) >= 700) ? 3 : 4.5)) failures.push(`${el.textContent.trim().slice(0, 40)} ${ratio.toFixed(2)}:1`);
    }

    return { checked, failures };
    JS;

    /** Picks a step by its tab. Alpine swaps the panels on the next frame, so this waits until only that one shows. */
    private function pickStep(Browser $browser, string $key): Browser
    {
        return $browser->click("@tour-tab-{$key}")
            ->waitUntil("[...document.querySelectorAll('[role=tabpanel]')].filter((panel) => panel.offsetParent).map((panel) => panel.id).join() === 'tour-step-{$key}'");
    }

    /** An exact screen size: headless Chrome will not make a window narrower than 500px. */
    private function onScreen(Browser $browser, int $width, int $height, bool $phone, Closure $check): void
    {
        $devTools = new ChromeDevToolsDriver($browser->driver);
        $devTools->execute('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => $phone]);

        try {
            $check();
        } finally {
            $devTools->execute('Emulation.clearDeviceMetricsOverride');
        }
    }

    public function test_every_step_fits_a_short_laptop(): void
    {
        $this->browse(function (Browser $browser) {
            // width, height, may the step area scroll
            foreach ([[1366, 650, false], [1024, 650, true]] as [$width, $height, $mayScroll]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width, $mayScroll) {
                    foreach (['joiner', 'host'] as $role) {
                        $browser->visit("/register?role={$role}")->waitFor('[data-tour=panel]')->waitUntil('document.fonts.status === "loaded"');

                        foreach (SignupTour::STEPS[$role] as $step) {
                            $fit = $this->pickStep($browser, $step['key'])->script(<<<'JS'
                                const area = document.querySelector('[data-tour-steps]');
                                return {
                                    tabs: [...document.querySelectorAll('[role=tab]')].every((t) => t.getBoundingClientRect().right <= innerWidth && t.getBoundingClientRect().bottom <= innerHeight),
                                    below: area.getBoundingClientRect().bottom - innerHeight,
                                    hidden: area.scrollHeight - area.clientHeight,
                                    wide: area.scrollWidth - area.clientWidth,
                                    scrolls: ['auto', 'scroll'].includes(getComputedStyle(area).overflowY),
                                };
                            JS)[0];
                            $where = "{$role} {$step['key']} at {$width}px";

                            $this->assertTrue($fit['tabs'], "{$where}: a tab is off the screen");
                            $this->assertLessThanOrEqual(1, $fit['below'], "{$where}: the steps run off the screen");
                            $this->assertLessThanOrEqual(1, $fit['wide'], "{$where}: too wide");
                            $this->assertTrue($fit['hidden'] <= 1 || ($mayScroll && $fit['scrolls']), "{$where}: {$fit['hidden']}px cut off");
                        }
                    }
                });
            }
        });
    }

    /** The wide layout, with the pointer parked on the form so that it is not holding the tour still. */
    private function wide(Browser $browser, string $url = '/register'): Browser
    {
        return $browser->resize(1440, 900)->visit($url)->waitFor('[data-tour=panel]')->mouseover('h1');
    }

    public function test_it_moves_every_six_seconds_until_someone_picks_a_step(): void
    {
        $this->browse(function (Browser $browser) {
            $this->wide($browser)
                ->pause(4000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
                ->waitFor('[dusk=tour-tab-book][aria-selected=true]', 4)
                ->waitFor('@tour-panel-book')->waitUntilMissing('@tour-panel-find')
                ->click('@tour-tab-day')->mouseover('h1');
            // a click leaves the focus on the tab, which holds it too: let go, so only the pick is stopping it
            $browser->script('document.activeElement.blur()');
            $browser->pause(7000)->assertAttribute('@tour-tab-day', 'aria-selected', 'true')->resize(1920, 1080);
        });
    }

    public function test_it_waits_while_the_pointer_or_the_keyboard_is_on_it(): void
    {
        $this->browse(function (Browser $browser) {
            $this->wide($browser)
                ->mouseover('[data-tour=panel]')->pause(7000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
                // in and out a few times: leaving starts one fresh six seconds, never a second timer
                ->mouseover('h1')->mouseover('[data-tour=panel]')->mouseover('h1')->mouseover('[data-tour=panel]')->mouseover('h1')
                ->pause(4000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
                ->waitFor('[dusk=tour-tab-book][aria-selected=true]', 4)
                ->pause(1000)->assertAttribute('@tour-tab-book', 'aria-selected', 'true');

            $browser->script("document.getElementById('tour-tab-book').focus()");
            // This once failed in a full run: the tour moved on. If it does again, this says whether the tour heard the focus.
            $browser->assertScript("window.Alpine.\$data(document.querySelector('[data-tour=panel]')).focused", true);
            $browser->pause(7000)->assertAttribute('@tour-tab-book', 'aria-selected', 'true');
            $browser->script('document.activeElement.blur()');
            $browser->waitFor('[dusk=tour-tab-day][aria-selected=true]', 8)->resize(1920, 1080);
        });
    }

    public function test_a_pause_button_stops_the_tour_and_play_starts_it_again(): void
    {
        $this->browse(function (Browser $browser) {
            $this->wide($browser)
                ->assertAttribute('@tour-pause', 'aria-label', 'Pause the tour')
                ->click('@tour-pause')->mouseover('h1')
                ->assertAttribute('@tour-pause', 'aria-label', 'Play the tour');
            // let go of the focus too, so that only the pause is holding it
            $browser->script('document.activeElement.blur()');
            $browser->pause(7000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
                // Play starts it again, with the pointer and the focus still on the button
                ->click('@tour-pause')->assertAttribute('@tour-pause', 'aria-label', 'Pause the tour')
                ->waitFor('[dusk=tour-tab-book][aria-selected=true]', 8)
                // picking a step stops it too, and the button says so
                ->click('@tour-tab-day')->assertAttribute('@tour-pause', 'aria-label', 'Play the tour')
                ->resize(1920, 1080);
        });
    }

    public function test_it_never_moves_for_someone_who_asks_for_less_motion(): void
    {
        $this->browse(function (Browser $browser) {
            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-reduced-motion', 'value' => 'reduce']]]);

            try {
                $this->wide($browser)
                    ->assertScript("matchMedia('(prefers-reduced-motion: reduce)').matches", true)
                    // nothing moves, so there is nothing to pause
                    ->assertMissing('@tour-pause')
                    ->pause(7000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true');
                $this->pickStep($browser, 'book');
            } finally {
                $devTools->execute('Emulation.setEmulatedMedia', ['features' => []]);
                $browser->resize(1920, 1080);
            }
        });
    }

    public function test_switching_sides_starts_again_at_the_first_step(): void
    {
        $this->browse(function (Browser $browser) {
            $this->wide($browser)->waitFor('[dusk=tour-tab-book][aria-selected=true]', 8);
            $browser->script('window.sameDocument = true');
            $browser->click('input[name=role][value=host]')->waitFor('@tour-tab-page')->mouseover('h1')
                ->assertScript('window.sameDocument === true', true)
                ->assertAttribute('@tour-tab-page', 'aria-selected', 'true')->assertMissing('@tour-tab-book')
                // one timer for the new tour: six seconds, then one step
                ->pause(4000)->assertAttribute('@tour-tab-page', 'aria-selected', 'true')
                ->waitFor('[dusk=tour-tab-post][aria-selected=true]', 4)
                ->pause(1000)->assertAttribute('@tour-tab-post', 'aria-selected', 'true')
                ->resize(1920, 1080);
        });
    }

    public function test_a_failed_sign_up_keeps_the_picked_step(): void
    {
        $this->browse(function (Browser $browser) {
            $this->wide($browser, '/register?role=host')
                ->click('@tour-tab-seats')
                ->type('#name', 'Ridgeline')->type('#email', 'ridge@example.com')
                ->type('#password', 'password123')->type('#password_confirmation', 'password124')
                ->click('@register-submit')->waitForText('does not match')->mouseover('h1')
                ->assertAttribute('@tour-tab-seats', 'aria-selected', 'true')
                ->assertVisible('@tour-panel-seats')->assertMissing('@tour-panel-page')
                ->assertInputValue('#name', 'Ridgeline')
                ->pause(7000)->assertAttribute('@tour-tab-seats', 'aria-selected', 'true')
                ->resize(1920, 1080);
        });

        $this->assertSame(0, User::count());
    }

    public function test_the_wide_form_keeps_its_role_cards_and_left_heading(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1440, 900)->visit('/register')->waitFor('@tour-tab-find')->assertSee('Find and reserve trips')
                ->assertScript("['start', 'left'].includes(getComputedStyle(document.querySelector('h1')).textAlign)", true)
                ->assertMissing('@register-now')
                ->resize(1920, 1080);
        });
    }

    /** Picks a step on the phone's first screen, and waits until only its card shows. */
    private function pickCard(Browser $browser, string $key): Browser
    {
        return $browser->click("@intro-tab-{$key}")->waitUntil(self::SHOWN_CARDS." === '{$key}'");
    }

    private const SHOWN_CARDS = "[...document.querySelectorAll('[data-tour=cards] [role=tabpanel]')].filter((card) => card.getClientRects().length).map((card) => card.dataset.tourStep).join()";

    /** Whether the element is wholly on screen with nothing over its middle. */
    private function inSight(Browser $browser, string $dusk): bool
    {
        return $browser->script("const el = document.querySelector('[dusk={$dusk}]'); const box = el.getBoundingClientRect(); return box.height > 0 && box.top >= -1 && box.bottom <= innerHeight + 1 && el.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2))")[0];
    }

    /** Waits until Register Now has brought the form to the top and moved the focus to its heading. */
    private function atTheForm(Browser $browser): Browser
    {
        return $browser->waitUntil("Math.abs(document.getElementById('signup-form').getBoundingClientRect().top) <= 2")
            ->waitUntil("document.activeElement === document.querySelector('#signup-form h1')");
    }

    public function test_every_step_s_first_screen_fits_with_register_now_in_sight(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[390, 844], [375, 667]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width, $height) {
                    foreach (['joiner', 'host'] as $role) {
                        $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');

                        foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                            $this->pickCard($browser, $key);
                            $screen = $browser->script("return document.querySelector('[data-signup-intro]').offsetHeight")[0];
                            $where = "{$role} {$key} at {$width}x{$height}";

                            $this->assertLessThanOrEqual($height + 1, $screen, "{$where}: the first screen is {$screen}px");
                            $this->assertTrue($this->inSight($browser, 'register-now'), "{$where}: Register Now is out of sight");
                            $this->assertTrue($this->inSight($browser, "intro-more-{$key}"), "{$where}: the card's button is out of sight");
                            $this->assertSame([], $browser->script("return [...document.querySelectorAll('[data-signup-intro] [role=tab], [dusk=register-now], [dusk=intro-more-{$key}]')].filter((el) => el.getClientRects().length && el.offsetHeight < 44).map((el) => el.getAttribute('dusk'))")[0], "{$where}: a button under 44px");
                        }
                    }
                });
            }
        });
    }

    public function test_register_now_scrolls_to_the_form(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now');
                $entries = $browser->script('return history.length')[0];
                $browser->click('@register-now');
                $this->atTheForm($browser)->assertScript('history.length', $entries);
            });
        });
    }

    public function test_the_first_screen_s_tabs_and_sides(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@intro-tab-find');
                $this->pickCard($browser, 'day')->keys('@intro-tab-day', '{arrow_right}')->assertFocused('@intro-tab-map')
                    // nothing moves by itself
                    ->pause(7000)->assertScript(self::SHOWN_CARDS, 'map')
                    // the other side starts at its first step, and the form's switch follows
                    ->click('label:has(input[name=intro-role][value=host])')->waitFor('@intro-tab-page')
                    ->waitUntil(self::SHOWN_CARDS." === 'page'")
                    ->assertScript("document.querySelector('input[name=role][value=host]').checked", true)
                    ->keys('input[name=intro-role][value=host]', '{arrow_left}')->waitFor('@intro-tab-find')
                    ->assertScript("document.querySelector('input[name=role][value=joiner]').checked", true);
            });
        });
    }
}
