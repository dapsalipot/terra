<?php

namespace Tests\Browser;

use App\Support\SignupTour;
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
                    // Alpine swaps the panels on the next frame, so wait for this step's to be the only one shown.
                    $seen = $browser->click("@tour-tab-{$step['key']}")
                        ->waitUntil("[...document.querySelectorAll('[role=tabpanel]')].filter((panel) => panel.offsetParent).map((panel) => panel.id).join() === 'tour-step-{$step['key']}'")
                        ->script(self::WORST_CASE)[0];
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
}
