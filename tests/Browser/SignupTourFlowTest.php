<?php

namespace Tests\Browser;

use App\Models\User;
use App\Support\SignupTour;
use Closure;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\WebDriverKeys;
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
            $browser->click('input[value=host]')->waitFor('@tour-tab-page')->mouseover('h1')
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

    /** On a phone, opens the "What hosts get" line that holds the rows. */
    private function openTour(Browser $browser): Browser
    {
        return $browser->click('[dusk=tour-bar] > summary')->waitFor('@tour-rows');
    }

    /** Taps a phone row by its name, and waits for it to open. */
    private function tapRow(Browser $browser, string $key): Browser
    {
        return $browser->click("[dusk=tour-row-{$key}] > summary")->waitFor("[dusk=tour-row-{$key}][open]");
    }

    /** @return list<string> the steps whose rows are open */
    private function openRows(Browser $browser): array
    {
        return $browser->script("return [...document.querySelectorAll('[data-tour=rows] > details[open]')].map((row) => row.dataset.tourStep)")[0];
    }

    public function test_the_closed_tour_keeps_the_whole_form_on_the_first_screen(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@tour-bar')->waitUntil('document.fonts.status === "loaded"')
                        ->assertSeeIn('@tour-bar', "What {$role}s get")->assertMissing('@tour-rows');
                    [$bar, $button] = $browser->script("return [document.querySelector('[dusk=tour-bar]').offsetHeight, document.querySelector('[dusk=register-submit]').getBoundingClientRect().bottom]")[0];

                    $this->assertLessThanOrEqual(52, $bar, "{$role}: the closed line is too tall");
                    $this->assertLessThanOrEqual(844, $button, "{$role}: the form runs below the first screen");
                }
            });
        });
    }

    public function test_the_phone_header_is_small_and_centred_and_the_wide_one_stays(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@tour-bar')->waitUntil('document.fonts.status === "loaded"');
                $seen = $browser->script(self::HEADER)[0];

                foreach ($seen['offCentre'] as $part => $pixels) {
                    $this->assertLessThanOrEqual(2, abs($pixels), "the {$part} is off centre");
                }

                $this->assertLessThanOrEqual(125, $seen['choiceTop'], 'the header is too tall');
                // a slim switch: the cards' descriptions stay off the phone, and either half still picks its side
                $browser->assertDontSee('Find and reserve trips')
                    ->click('label:has(input[value=joiner])')->waitForText('Create your joiner account')
                    ->assertScript("document.querySelector('input[value=joiner]').checked", true);
            });

            $browser->resize(1440, 900)->visit('/register')->waitFor('@tour-tab-find')->assertSee('Find and reserve trips')
                ->assertScript("['start', 'left'].includes(getComputedStyle(document.querySelector('h1')).textAlign)", true)
                ->resize(1920, 1080);
        });
    }

    /** Where the phone header's parts sit across the screen, and how far down the Joiner or Host choice starts. */
    private const HEADER = <<<'JS'
    const off = (node) => { const range = document.createRange(); range.selectNodeContents(node); const box = range.getBoundingClientRect(); return (box.left + box.right) / 2 - innerWidth / 2; };
    const column = document.querySelector('form').closest('.bg-canvas');
    return {
        offCentre: { logo: off(column.querySelector('a .wordmark')), title: off(column.querySelector('h1')), line: off(column.querySelector('h1 + p')), question: off(column.querySelector('legend')) },
        choiceTop: column.querySelector('legend + div').getBoundingClientRect().top + scrollY,
    };
    JS;

    public function test_a_tap_keeps_one_row_open_and_its_name_on_screen(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@tour-bar')->assertMissing('@tour-tab-find')->pause(7000)->assertMissing('@tour-rows');
                $this->assertSame([], $this->openRows($browser), 'nothing opens by itself');

                $this->openTour($browser);
                $this->tapRow($browser, 'book');
                // As in a browser without scroll anchoring, stop this one holding the page still. Then tap the next row with its
                // name at the top of the screen, so the row closing above would carry the name off it. The room added below
                // stops the page pulling its scroll back, which would hide the fault.
                $browser->script("document.documentElement.style.overflowAnchor = 'none'; document.body.style.paddingBottom = '100vh'; document.querySelector('[dusk=tour-row-day]').scrollIntoView({ block: 'start' }); document.querySelector('[dusk=tour-row-day] > summary').click()");
                $browser->waitUntil("(() => { const name = document.querySelector('[dusk=tour-row-day] > summary').getBoundingClientRect(); return name.top >= -1 && name.bottom <= innerHeight + 1 })()");
                $this->assertSame(['day'], $this->openRows($browser));

                $browser->click('[dusk=tour-row-day] > summary')->waitUntilMissing('[dusk=tour-row-day][open]');
                // the keyboard opens a row too
                $browser->keys('[dusk=tour-row-find] > summary', '{enter}')->waitFor('[dusk=tour-row-find][open]');

                // a browser that ignores the rows' shared name still keeps one open
                $browser->script("document.querySelectorAll('[data-tour=rows] > details').forEach((row) => row.removeAttribute('name'))");
                $this->tapRow($browser, 'book')->waitUntil("document.querySelectorAll('[data-tour=rows] > details[open]').length === 1");
                $this->assertSame(['book'], $this->openRows($browser));

                // the other side starts closed, line and rows
                $browser->click('label:has(input[value=host])')->waitForTextIn('@tour-bar', 'What hosts get')->assertMissing('@tour-rows');
                $this->assertSame([], $this->openRows($browser));
            });
        });
    }

    public function test_a_rejected_sign_up_keeps_the_open_row(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@tour-bar');
                $this->openTour($browser);
                $this->tapRow($browser, 'seats')
                    ->type('#name', 'Ridgeline')->type('#email', 'ridge@example.com')
                    ->type('#password', 'password123')->type('#password_confirmation', 'password124')
                    ->click('@register-submit')->waitForText('does not match')->assertInputValue('#email', 'ridge@example.com')
                    ->assertVisible('@tour-rows');
                $this->assertSame(['seats'], $this->openRows($browser));
            });
        });

        $this->assertSame(0, User::count());
    }

    public function test_a_narrow_phone_never_scrolls_sideways(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 640, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@tour-bar')->assertScript('window.innerWidth', 320)
                        ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);
                    $this->openTour($browser);

                    foreach (SignupTour::STEPS[$role] as $step) {
                        // the page stays put sideways, and the card cuts off nothing in the open row
                        $this->tapRow($browser, $step['key'])
                            ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0)
                            ->assertScript("(() => { const card = document.querySelector('[dusk=tour-rows]').getBoundingClientRect(); return [...document.querySelectorAll('[dusk=tour-row-{$step['key']}] *')].every((part) => part.getBoundingClientRect().right <= card.right + 1) })()", true);
                    }
                }
            });
        });
    }

    public function test_tabbing_from_the_choice_to_the_name_skips_the_pictures(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[390, 844, true], [1440, 900, false]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $phone) {
                    $browser->visit('/register')->waitFor('input[value=host]');

                    if ($phone) {
                        // with the map row open, whose credit is the one thing in a screen that Tab may reach
                        $this->openTour($browser);
                        $this->tapRow($browser, 'map');
                    }

                    // From the choice, one radio group: Tab leaves it from the checked side.
                    $browser->script("document.querySelector('input[value=joiner]').focus()");
                    $stops = [];

                    do {
                        $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
                        $stops[] = $browser->script(<<<'JS'
                            const el = document.activeElement;
                            return { id: el.id, tag: el.tagName, panel: !!el.closest('[data-tour=panel]'), rows: !!el.closest('[data-tour-bar]'),
                                     drawing: !!el.closest('[data-tour-drawing]'), google: !!el.closest('[dusk^=social-]') };
                        JS)[0];
                    } while (end($stops)['id'] !== 'name' && count($stops) < 12);

                    $this->assertSame('name', end($stops)['id']);

                    foreach (array_slice($stops, 0, -1) as $stop) {
                        $this->assertTrue(($stop['rows'] || $stop['google']) && ! $stop['panel'] && ! $stop['drawing'], json_encode($stops));
                    }

                    $this->assertSame($phone, in_array(true, array_column($stops, 'rows'), true));
                    $this->assertSame($phone, collect($stops)->contains(fn (array $stop) => $stop['rows'] && $stop['tag'] === 'A'), 'the map credit');
                });
            }
        });
    }

    public function test_going_back_from_log_in_leaves_the_page_where_it_was(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@tour-bar');
                $this->openTour($browser);
                $this->tapRow($browser, 'map');
                // down at the foot of the form, where Log in is, with the open row's name well above the screen
                $browser->script('window.sameDocument = true; window.scrollTo(0, document.documentElement.scrollHeight)');
                $left = $browser->script('return Math.round(scrollY)')[0];
                $browser->click('form a[href$="/login"]')->waitForLocation('/login')->pause(500);
                // Back puts the saved page back, open row and all, without loading it again
                $browser->back()->waitForLocation('/register')->waitFor('[dusk=tour-row-map][open]')->pause(800)
                    ->assertScript('window.sameDocument === true', true);

                $this->assertEqualsWithDelta($left, $browser->script('return Math.round(scrollY)')[0], 20, 'coming back moved the page');
            });
        });
    }

    /** What a browser without :has() sees: iOS Safari before 15.4 and old in-app browsers drop every such rule. */
    private const NO_HAS = <<<'JS'
    let dropped = 0;
    const drop = (owner) => {
        for (let i = owner.cssRules.length - 1; i >= 0; i--) {
            const rule = owner.cssRules[i];
            if (rule.selectorText?.includes(':has(')) { owner.deleteRule(i); dropped++; }
            else if (rule.cssRules?.length) drop(rule);
        }
    };
    for (const sheet of document.styleSheets) drop(sheet);
    // colours at rest, not part-way through the switch's fade
    document.head.insertAdjacentHTML('beforeend', '<style>* { transition: none !important; }</style>');
    return dropped;
    JS;

    public function test_the_phone_switch_shows_the_chosen_side_even_without_has(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@tour-bar');
                $this->assertGreaterThan(0, $browser->script(self::NO_HAS)[0], 'nothing was dropped');
                // whether any part of each half is filled pine
                $filled = fn (string $chosen, string $other) => $browser->script("return ['{$chosen}', '{$other}'].map((side) => { const half = document.querySelector('input[value=' + side + ']').closest('label'); return [half, ...half.querySelectorAll('span')].some((part) => getComputedStyle(part).backgroundColor === 'rgb(44, 56, 38)'); })")[0];

                $this->assertSame([true, false], $filled('host', 'joiner'), 'the chosen half is not shown');
                $browser->click('label:has(input[value=joiner])')->waitForText('Create your joiner account');
                $this->assertSame([true, false], $filled('joiner', 'host'), 'switching does not move the fill');
            });
        });
    }

    public function test_the_arrow_keys_move_between_the_two_sides(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@tour-bar')
                    ->keys('input[value=joiner]', '{arrow_right}')->waitForText('Create your host account')
                    ->assertScript("document.querySelector('input[value=host]').checked", true);
            });
        });
    }
}
