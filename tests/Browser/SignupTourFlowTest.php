<?php

namespace Tests\Browser;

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

    public function test_a_narrow_phone_never_scrolls_sideways(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 640, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@tour-strip')->assertScript('window.innerWidth', 320)
                        ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);

                    foreach (SignupTour::STEPS[$role] as $step) {
                        $card = "document.querySelector('[dusk=tour-card-{$step['key']}]')";
                        $browser->script("{$card}.scrollIntoView({ inline: 'start', block: 'nearest' })");
                        $browser->assertScript("(() => { const box = {$card}.getBoundingClientRect(); return box.left >= -1 && box.right <= 321 })()", true)
                            ->assertScript('window.scrollX', 0);
                    }
                }
            });
        });
    }

    public function test_the_phone_tour_leaves_the_form_close(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@tour-strip')->waitUntil('document.fonts.status === "loaded"');
                    $this->assertLessThanOrEqual(600, $browser->script("return document.querySelector('[dusk=tour-strip]').offsetHeight")[0], $role);
                }
            });
        });
    }

    public function test_tabbing_from_the_choice_to_the_name_skips_the_pictures(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[390, 844, true], [1440, 900, false]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $phone) {
                    // From the end of the choice: the two role radios share no name, so Tab stops on each of them.
                    $browser->visit('/register')->waitFor('input[value=host]');
                    $browser->script("document.querySelector('input[value=host]').focus()");
                    $stops = [];

                    do {
                        $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
                        $stops[] = $browser->script(<<<'JS'
                            const el = document.activeElement;
                            return { id: el.id, panel: !!el.closest('[data-tour=panel]'), strip: !!el.closest('[data-tour=strip]'),
                                     drawing: !!el.closest('[data-tour-drawing]'), google: !!el.closest('[dusk^=social-]') };
                        JS)[0];
                    } while (end($stops)['id'] !== 'name' && count($stops) < 10);

                    $this->assertSame('name', end($stops)['id']);

                    foreach (array_slice($stops, 0, -1) as $stop) {
                        $this->assertTrue(($stop['strip'] || $stop['google']) && ! $stop['panel'] && ! $stop['drawing'], json_encode($stops));
                    }

                    $this->assertSame($phone, in_array(true, array_column($stops, 'strip'), true));
                });
            }
        });
    }
}
