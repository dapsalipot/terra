<?php

namespace Tests\Browser;

use App\Models\User;
use App\Support\SignupTour;
use Closure;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ChecksPhotoPages;
use Tests\DuskTestCase;

/**
 * The tour on the sign-up page, in a real browser: its tabs, its layout and its movement, which the component tests
 * cannot see. The photo column's text is checked here too, because the contrast audit skips words over a picture.
 */
class SignupTourFlowTest extends DuskTestCase
{
    use ChecksPhotoPages;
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
                    $seen = $this->worstCaseOverPhoto($this->pickStep($browser, $step['key']), '[data-photo-panel]');
                    // the canary: it read at least the four tabs, the title and every feature
                    $this->assertGreaterThanOrEqual(count($step['features']) + 5, $seen['checked']);
                    $this->assertSame([], $seen['failures'], "{$role} {$step['key']}");
                }
            }

            $browser->resize(1920, 1080);
        });
    }

    /** Picks a step by its tab. Alpine swaps the panels on the next frame, so this waits until only that one shows. */
    private function pickStep(Browser $browser, string $key): Browser
    {
        return $browser->click("@tour-tab-{$key}")
            ->waitUntil("[...document.querySelectorAll('[role=tabpanel]')].filter((panel) => panel.offsetParent && getComputedStyle(panel).visibility === 'visible').map((panel) => panel.id).join() === 'tour-step-{$key}'");
    }

    /** What is cut off or out of place in the shown wide step; [] when nothing is. */
    private const CUT_OFF = <<<'JS'
    const step = [...document.querySelectorAll('[data-tour=panel] [role=tabpanel]')].find((el) => getComputedStyle(el).visibility === 'visible');
    const [stage, card, note, title] = ['.tour-show-stage', '.tour-show-card', '.tour-show-note', '[data-tour-title]'].map((selector) => step.querySelector(selector));
    const at = (el) => el.getBoundingClientRect();
    const bad = [];
    const [s, c] = [at(stage), at(card)];
    if (c.left < s.left - 1 || c.right > s.right + 1 || c.top < s.top - 1 || c.bottom > s.bottom + 1) bad.push('the card outside its stage');
    if (at(note).top < c.bottom - 1 || at(title).top < at(note).bottom - 1) bad.push('the card, Example and the title overlap');
    for (const el of step.querySelectorAll('*')) {
        if (el instanceof SVGElement || el.closest('.tour-show-art') || !el.getClientRects().length) continue;
        const style = getComputedStyle(el);
        if (style.overflow !== 'visible' && (el.scrollHeight > el.clientHeight + 1 || el.scrollWidth > el.clientWidth + 1)) bad.push(`cut inside ${el.className}`);
        if (el === card || !card.contains(el) || style.position === 'absolute' || style.display === 'inline') continue;
        const [own, box] = [at(el), at(el.parentElement)];
        if (own.bottom > box.bottom + 1 || own.right > box.right + 1) bad.push(`${el.className || el.tagName} past its box`);
    }
    return bad;
    JS;

    /** The step area, the tabs, and the form beside them. */
    private const STEP_AREA = <<<'JS'
    const area = document.querySelector('[data-tour-steps]');
    return {
        tabs: [...document.querySelectorAll('[role=tab]')].every((t) => t.getBoundingClientRect().right <= innerWidth && t.getBoundingClientRect().bottom <= innerHeight),
        below: area.getBoundingClientRect().bottom - innerHeight,
        hidden: area.scrollHeight - area.clientHeight,
        wide: area.scrollWidth - area.clientWidth,
        scrolls: ['auto', 'scroll'].includes(getComputedStyle(area).overflowY),
        form: Math.round(document.querySelector('#signup-form > div').getBoundingClientRect().width),
    };
    JS;

    /** The shown step's card: its letters, the features' size, the Example line, the summary and where the title sits. */
    private const SHOWN_CARD = <<<'JS'
    const step = [...document.querySelectorAll('[data-tour=panel] [role=tabpanel]')].find((el) => getComputedStyle(el).visibility === 'visible');
    const [card, note, title, summary] = ['.tour-show-card', '.tour-show-note', '[data-tour-title]', '.tour-show-summary'].map((selector) => step.querySelector(selector));
    const size = (el) => parseFloat(getComputedStyle(el).fontSize);
    return {
        letters: size(card),
        words: size(step.querySelector('[data-tour-features] li')),
        gap: note.getBoundingClientRect().top - card.getBoundingClientRect().bottom,
        note: size(note),
        summary: summary.getClientRects().length > 0,
        titleTop: Math.round(title.getBoundingClientRect().top),
    };
    JS;

    /** What Safari before 16 also lacks: subgrid. */
    private const NO_SUBGRID = <<<'JS'
    let dropped = 0;
    const drop = (owner) => {
        for (let i = owner.cssRules.length - 1; i >= 0; i--) {
            const rule = owner.cssRules[i];
            if (rule instanceof CSSSupportsRule && rule.conditionText.includes('subgrid')) { owner.deleteRule(i); dropped++; }
            else if (rule.cssRules?.length) drop(rule);
        }
    };
    for (const sheet of document.styleSheets) drop(sheet);
    return dropped;
    JS;

    /** Every wide step of both sides in turn, shown, with the fonts in. $prepare runs once on each page. */
    private function eachStep(Browser $browser, Closure $check, ?Closure $prepare = null): void
    {
        foreach (['joiner', 'host'] as $role) {
            $browser->visit("/register?role={$role}")->waitFor('[data-tour=panel]')->waitUntil('document.fonts.status === "loaded"');
            $prepare?->__invoke();

            foreach (SignupTour::STEPS[$role] as $step) {
                $this->pickStep($browser, $step['key']);
                $check("{$role} {$step['key']}");
            }
        }
    }

    public function test_every_step_fits_with_nothing_cut_off(): void
    {
        $this->browse(function (Browser $browser) {
            // width, height, may the step area scroll
            foreach ([[1920, 1080, false], [1440, 900, false], [1366, 650, false], [1024, 700, false], [1024, 650, true]] as [$width, $height, $mayScroll]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width, $height, $mayScroll) {
                    $titles = [];
                    $this->eachStep($browser, function (string $step) use ($browser, $width, $height, $mayScroll, &$titles) {
                        $fit = $browser->script(self::STEP_AREA)[0];
                        $where = "{$step} at {$width}x{$height}";

                        $this->assertTrue($fit['tabs'], "{$where}: a tab is off the screen");
                        $this->assertLessThanOrEqual(1, $fit['below'], "{$where}: the steps run off the screen");
                        $this->assertLessThanOrEqual(1, $fit['wide'], "{$where}: too wide");
                        $this->assertTrue($fit['hidden'] <= 1 || ($mayScroll && $fit['scrolls']), "{$where}: {$fit['hidden']}px cut off");
                        $this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);
                        $this->assertSame(384, $fit['form'], "{$where}: the form's width");

                        $card = $browser->script(self::SHOWN_CARD)[0];
                        $this->assertLessThanOrEqual(17.1, $card['letters'], "{$where}: the card's letters are too big");
                        $this->assertSame($height >= 760, $card['summary'], "{$where}: the summary line");
                        $titles[explode(' ', $step)[0]][] = $card['titleTop'];
                    });

                    foreach ($titles as $side => $tops) {
                        $this->assertCount(1, array_unique($tops), "{$side} at {$width}x{$height}: the title moved ".json_encode($tops));
                    }
                });
            }
        });
    }

    public function test_a_short_or_zoomed_window_scrolls_the_card(): void
    {
        $this->browse(function (Browser $browser) {
            // a small laptop's window zoomed in
            $this->onScreen($browser, 1280, 560, false, function () use ($browser) {
                $this->eachStep($browser, function (string $where) use ($browser) {
                    $fit = $browser->script(self::STEP_AREA)[0];

                    $this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);
                    $this->assertLessThanOrEqual(1, $fit['wide'], "{$where}: too wide");
                    $this->assertTrue($fit['hidden'] <= 1 || $fit['scrolls'], "{$where}: {$fit['hidden']}px cut off");
                    $this->assertGreaterThanOrEqual(9.5, $browser->script(self::SHOWN_CARD)[0]['letters'], "{$where}: the card is squashed");
                    $this->assertSame(384, $fit['form'], "{$where}: the form's width");
                });
            });
        });
    }

    public function test_a_larger_text_size_grows_the_card_without_cutting_it(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 1366, 650, false, function () use ($browser) {
                $this->eachStep($browser, function (string $where) use ($browser) {
                    $fit = $browser->script(self::STEP_AREA)[0];

                    // the canary: the card's words did grow
                    $this->assertGreaterThanOrEqual(15, $browser->script(self::SHOWN_CARD)[0]['words'], "{$where}: the features ignore the text size");
                    $this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);
                    $this->assertLessThanOrEqual(1, $fit['wide'], "{$where}: too wide");
                    $this->assertTrue($fit['hidden'] <= 1 || $fit['scrolls'], "{$where}: {$fit['hidden']}px cut off");
                }, fn () => $browser->script("document.documentElement.style.fontSize = '20px'"));
            });
        });
    }

    public function test_without_container_units_the_cards_still_fit(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[1440, 900], [1366, 650], [1280, 560]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width) {
                    $this->eachStep($browser, function (string $step) use ($browser, $width) {
                        $where = "{$step} at {$width}px";

                        $this->assertEqualsWithDelta(11, $browser->script(self::SHOWN_CARD)[0]['letters'], 0.5, "{$where}: not the fixed size");
                        $this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);
                    }, fn () => $this->assertGreaterThan(0, $browser->script(self::NO_CONTAINER_UNITS)[0], 'nothing was dropped'));
                });
            }
        });
    }

    public function test_without_subgrid_the_cards_still_show(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[1440, 900], [1366, 650]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width) {
                    $this->eachStep($browser, function (string $step) use ($browser, $width) {
                        $where = "{$step} at {$width}px";

                        $this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);
                        $this->assertGreaterThanOrEqual(11, $browser->script(self::SHOWN_CARD)[0]['letters'], "{$where}: the card shrank away");
                        $this->assertLessThanOrEqual(1, $browser->script(self::STEP_AREA)[0]['wide'], "{$where}: too wide");
                    }, fn () => $this->assertGreaterThan(0, $browser->script(self::NO_SUBGRID)[0], 'nothing was dropped'));
                });
            }
        });
    }

    public function test_the_cards_still_fit_as_safari_15_sees_them(): void
    {
        $this->browse(function (Browser $browser) {
            // it lacks container units and subgrid at once
            foreach ([[1440, 900], [1366, 650], [1280, 560]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width) {
                    $this->eachStep($browser, function (string $step) use ($browser, $width) {
                        $where = "{$step} at {$width}px";

                        $this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);
                        $this->assertEqualsWithDelta(11, $browser->script(self::SHOWN_CARD)[0]['letters'], 0.5, "{$where}: not the fixed size");
                    }, function () use ($browser) {
                        $this->assertGreaterThan(0, $browser->script(self::NO_CONTAINER_UNITS)[0], 'no container units were dropped');
                        $this->assertGreaterThan(0, $browser->script(self::NO_SUBGRID)[0], 'no subgrid was dropped');
                    });
                });
            }
        });
    }

    public function test_example_sits_close_under_its_card(): void
    {
        $this->browse(function (Browser $browser) {
            // a short zoomed window, and a browser without container units, which draws the smallest letters of all
            foreach ([[1280, 560, false], [1366, 650, true]] as [$width, $height, $noUnits]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $noUnits) {
                    $this->eachStep($browser, function (string $where) use ($browser) {
                        $card = $browser->script(self::SHOWN_CARD)[0];

                        $this->assertGreaterThanOrEqual(11, $card['note'], "{$where}: Example is too small to read");
                        $this->assertTrue($card['gap'] >= 0 && $card['gap'] <= 16, "{$where}: Example is {$card['gap']}px from its card");
                    }, $noUnits ? fn () => $browser->script(self::NO_CONTAINER_UNITS) : null);
                });
            }
        });
    }

    public function test_the_tour_stays_clear_of_the_logo(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[1024, 650], [1280, 560], [1920, 1080]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width) {
                    $browser->visit('/register')->waitFor('[data-tour=panel]')->waitUntil('document.fonts.status === "loaded"');
                    $seen = $browser->script(<<<'JS'
                        const logo = document.querySelector('[data-photo-panel] a');
                        const l = logo.getBoundingClientRect();
                        return {
                            gap: document.querySelector('[data-tour=panel] [role=tablist]').getBoundingClientRect().top - l.bottom,
                            onTop: logo.contains(document.elementFromPoint(l.left + l.width / 2, l.top + l.height / 2)),
                            home: new URL(logo.href).pathname,
                        };
                    JS)[0];

                    $this->assertGreaterThanOrEqual(12, $seen['gap'], "at {$width}px: the tabs crowd the logo");
                    $this->assertTrue($seen['onTop'], "at {$width}px: something covers the logo");
                    $this->assertSame('/', $seen['home']);
                });
            }
        });
    }

    public function test_a_window_widened_from_phone_width_sizes_the_card(): void
    {
        $this->browse(function (Browser $browser) {
            // a tablet turned on its side
            $this->onScreen($browser, 810, 1080, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now');
                (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', ['width' => 1280, 'height' => 800, 'deviceScaleFactor' => 1, 'mobile' => false]);
                $browser->waitFor('@tour-tab-find')->pause(500);

                $this->assertSame([], $browser->script(self::CUT_OFF)[0]);
                $this->assertGreaterThanOrEqual(12, $browser->script(self::SHOWN_CARD)[0]['letters']);
            });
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
                // and the other steps still show after the redraw
                ->click('@tour-tab-run')->waitFor('@tour-panel-run')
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

    /** The shown step on the phone's first screen: what is cut off or overlapping, and what of it shows. */
    private const INTRO_LAYOUT = <<<'JS'
    const panel = [...document.querySelectorAll('[data-tour=cards] [role=tabpanel]')].find((el) => el.getClientRects().length);
    const box = (el) => el.getBoundingClientRect();
    const bad = [];
    const [stage, card] = ['.tour-show-stage', '.tour-show-card'].map((s) => box(panel.querySelector(s)));
    if (card.left < stage.left - 1 || card.right > stage.right + 1 || card.top < stage.top - 1 || card.bottom > stage.bottom + 1) bad.push('the card outside its stage');
    // a card whose letters came out at 0px still has a box inside its stage, so its size is checked too
    if (card.width < 150 || card.height < 110) bad.push(`the card is ${Math.round(card.width)}x${Math.round(card.height)}, too small to see`);
    let floor = box(document.querySelector('[data-signup-intro] [role=tablist]')).bottom;
    for (const selector of ['.tour-show-stage', '.tour-show-note', '[data-tour-title]', '[data-tour-summary]', '[data-tour-features]', '[data-tour-premium]', 'button']) {
        const el = panel.querySelector(selector);
        if (!el || !el.getClientRects().length) continue;
        if (box(el).top < floor - 1) bad.push(`${selector} overlaps what is above it`);
        floor = box(el).bottom;
    }
    if (document.documentElement.scrollWidth > document.documentElement.clientWidth) bad.push('scrolls sideways');
    const shows = (s) => !!panel.querySelector(s)?.getClientRects().length;
    return {
        bad,
        underFoot: floor > box(document.querySelector('[data-intro-foot]')).top + 1,
        listed: [...panel.querySelectorAll('[data-tour-features] li')].filter((li) => li.getClientRects().length).length,
        summary: shows('[data-tour-summary]'),
        button: shows('button'),
    };
    JS;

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
            // 375x548 is what an iPhone SE or 8 shows between Safari's bars, 360x560 a small Android phone in Chrome. At
            // 760px tall the features join the card; from 700px, short of that, the summary does.
            foreach ([[390, 844], [376, 900], [375, 760], [375, 700], [375, 667], [375, 548], [360, 560]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width, $height) {
                    foreach (['joiner', 'host'] as $role) {
                        $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');

                        foreach (SignupTour::STEPS[$role] as ['key' => $key, 'features' => $features]) {
                            $this->pickCard($browser, $key);
                            $screen = $browser->script("return document.querySelector('[data-signup-intro]').offsetHeight")[0];
                            $shown = $browser->script(self::INTRO_LAYOUT)[0];
                            $where = "{$role} {$key} at {$width}x{$height}";
                            $count = count($features);
                            // a tall phone shows a short list whole, with nothing more for a button to open
                            $button = ! ($height >= 760 && $count <= 4);

                            $this->assertLessThanOrEqual($height + 1, $screen, "{$where}: the first screen is {$screen}px");
                            $this->assertTrue($this->inSight($browser, 'register-now'), "{$where}: Register Now is out of sight");
                            $this->assertSame([], $shown['bad'], $where);
                            $this->assertFalse($shown['underFoot'], "{$where}: the words run into Register Now");
                            $this->assertSame($height >= 760 ? ($count <= 4 ? $count : 3) : 0, $shown['listed'], "{$where}: the features listed");
                            $this->assertSame($height >= 700 && $height < 760, $shown['summary'], "{$where}: the summary");
                            $this->assertSame($button, $shown['button'], "{$where}: the button");

                            if ($button) {
                                $this->assertTrue($this->inSight($browser, "intro-more-{$key}"), "{$where}: the card's button is out of sight");
                            }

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

    /** Taps the middle of the card's picture, as a thumb would, and waits for the tray to arrive with the focus. */
    private function openTray(Browser $browser, string $key): Browser
    {
        $this->pickCard($browser, $key)->script("const box = document.querySelector('[dusk=intro-card-{$key}] figure').getBoundingClientRect(); document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 3).click()");

        return $browser->waitFor("@tray-{$key}")->waitUntil("document.querySelector('[dusk=tray-{$key}]').contains(document.activeElement)")->pause(400);
    }

    /** Waits for every tray to be gone and the page to scroll again. */
    private function trayGone(Browser $browser): Browser
    {
        return $browser->waitUntil("![...document.querySelectorAll('[data-tour=trays] [role=dialog]')].some((tray) => tray.getClientRects().length) && document.documentElement.style.overflow !== 'hidden'");
    }

    public function test_the_card_opens_a_tray_with_all_the_step_s_features(): void
    {
        $this->browse(function (Browser $browser) {
            // under 760px tall every step has its button
            foreach ([[375, 700], [375, 667]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser) {
                    foreach (['joiner', 'host'] as $role) {
                        $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');

                        foreach (SignupTour::STEPS[$role] as $step) {
                            $key = $step['key'];
                            $this->openTray($browser, $key)
                                ->assertScript("document.querySelectorAll('[dusk=tray-{$key}] [data-tour-features] li').length", count($step['features']))
                                ->assertScript('document.documentElement.style.overflow', 'hidden');
                            $this->assertTrue($this->inSight($browser, "tray-register-now-{$key}"), "{$role} {$key}: the tray's Register Now is out of sight");
                            $this->assertFalse($this->inSight($browser, 'register-now'), 'the page behind is still in reach');
                            $browser->click("@tray-close-{$key}");
                            $this->trayGone($browser);
                        }
                    }
                });
            }
        });
    }

    private const DRAG_DOWN = <<<'JS'
    const top = document.querySelector('[dusk=tray-drag-book]');
    const at = (y) => new Touch({ identifier: 1, target: top, clientX: 180, clientY: y });
    const send = (type, y) => top.dispatchEvent(new TouchEvent(type, { bubbles: true, touches: type === 'touchend' ? [] : [at(y)], changedTouches: [at(y)] }));
    send('touchstart', 300); send('touchmove', 450); send('touchend', 450);
    JS;

    public function test_the_tray_closes_every_way_and_gives_the_focus_back(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now');
                $backOnButton = "document.activeElement.getAttribute('dusk') === 'intro-more-book'";

                $this->openTray($browser, 'book');
                $this->assertGreaterThanOrEqual(44, $browser->script("return document.querySelector('[dusk=tray-close-book]').offsetHeight")[0]);

                // the focus stays in the tray however often Tab is pressed
                foreach (range(1, 5) as $press) {
                    $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
                }

                $browser->assertScript("document.querySelector('[dusk=tray-book]').contains(document.activeElement)", true)->click('@tray-close-book');
                $this->trayGone($browser)->waitUntil($backOnButton);

                // outside the tray
                $this->openTray($browser, 'book')->script('document.elementFromPoint(20, 20).click()');
                $this->trayGone($browser)->waitUntil($backOnButton);

                $this->openTray($browser, 'book')->keys('@tray-close-book', '{escape}');
                $this->trayGone($browser)->waitUntil($backOnButton);

                // a drag down on its top
                $this->openTray($browser, 'book')->script(self::DRAG_DOWN);
                $this->trayGone($browser);
            });
        });
    }

    /** Slows every screen frame, as a busy or slow phone does. Alpine shows an element on the next frame. */
    private const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    public function test_the_focus_moves_into_the_tray_on_a_slow_phone_too(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                // Book keeps its button on any screen: its list is too long to show whole
                $this->pickCard($browser->visit('/register')->waitFor('@register-now'), 'book')->script(self::SLOW_FRAMES);
                $browser->script("document.querySelector('[dusk=intro-more-book]').click()");
                $browser->waitFor('@tray-book')->waitUntil("document.querySelector('[dusk=tray-book]').contains(document.activeElement)", 3)
                    ->assertScript('document.documentElement.style.overflow', 'hidden')
                    ->click('@tray-close-book');
                $this->trayGone($browser)->waitUntil("document.activeElement.getAttribute('dusk') === 'intro-more-book'");
            });
        });
    }

    public function test_the_tray_s_register_now_closes_it_and_goes_to_the_form(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@register-now');
                $this->openTray($browser, 'post')->click('@tray-register-now-post');
                $this->atTheForm($this->trayGone($browser));
            });
        });
    }

    public function test_a_window_widened_with_a_tray_open_closes_it(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 810, 1080, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now');
                $this->openTray($browser, 'book');
                (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', ['width' => 1080, 'height' => 810, 'deviceScaleFactor' => 1, 'mobile' => true]);
                $this->trayGone($browser)->waitFor('@tour-tab-find');
            });
        });
    }

    public function test_leaving_with_a_tray_open_leaves_nothing_locked(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now');
                $this->openTray($browser, 'book')->script("window.Livewire.navigate('/login')");
                $browser->waitForLocation('/login')->pause(500)
                    ->assertScript("getComputedStyle(document.documentElement).overflow !== 'hidden' && getComputedStyle(document.body).overflow !== 'hidden'", true);
            });
        });
    }

    public function test_a_phone_held_sideways_keeps_register_now_in_reach(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 667, 375, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');
                $this->assertTrue($this->inSight($browser, 'register-now'));

                // the screen may scroll, but nothing may overlap
                foreach (SignupTour::STEPS['host'] as ['key' => $key]) {
                    $this->pickCard($browser, $key);
                    $this->assertSame([], $browser->script(self::INTRO_LAYOUT)[0]['bad'], $key);
                }

                $this->pickCard($browser, 'run')->script("document.querySelector('[dusk=intro-more-run]').click()");
                $browser->waitFor('@tray-run')->pause(500);
                $this->assertTrue($this->inSight($browser, 'tray-register-now-run'));
                // the list stays above the button rather than pushing it off
                $browser->assertScript("document.querySelector('[dusk=tray-run] [data-tray-body]').getBoundingClientRect().bottom <= document.querySelector('[dusk=tray-register-now-run]').getBoundingClientRect().top + 1", true);
            });
        });
    }

    /** A finger drawn across the cards from one point to another. */
    private function swipe(Browser $browser, int $fromX, int $toX, int $fromY = 500, int $toY = 505): void
    {
        $browser->script(<<<JS
            const cards = document.querySelector('[data-tour=cards]');
            const at = (x, y) => new Touch({ identifier: 1, target: cards, clientX: x, clientY: y });
            cards.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, touches: [at({$fromX}, {$fromY})], changedTouches: [at({$fromX}, {$fromY})] }));
            cards.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [], changedTouches: [at({$toX}, {$toY})] }));
        JS);
        $browser->pause(300);
    }

    public function test_a_swipe_across_the_card_changes_the_step(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@intro-tab-find');
                $shown = fn () => $browser->script('return '.self::SHOWN_CARDS)[0];

                $this->swipe($browser, 300, 120);
                $this->assertSame('book', $shown());
                $this->swipe($browser, 120, 300);
                $this->assertSame('find', $shown());
                // stops at the ends
                $this->swipe($browser, 120, 300);
                $this->assertSame('find', $shown());

                // from either edge it is the phone's Back gesture, and a mostly upright drag is a scroll. Checked on a middle
                // step, where any of these would move the card if it counted.
                $this->pickCard($browser, 'book');
                $this->swipe($browser, 380, 180);
                $this->assertSame('book', $shown(), 'a swipe from the right edge');
                $this->swipe($browser, 8, 220);
                $this->assertSame('book', $shown(), 'a swipe from the left edge');
                $this->swipe($browser, 300, 220, 600, 300);
                $this->assertSame('book', $shown(), 'a mostly upright drag');

                // a finger on the card, or on the top of a tray, can still pinch to zoom
                foreach (['[data-tour=cards]', '[dusk=tray-drag-book]'] as $swipeable) {
                    $this->assertStringContainsString('pinch-zoom', $browser->script("return getComputedStyle(document.querySelector('{$swipeable}')).touchAction")[0], "{$swipeable} blocks pinch zoom");
                }
            });
        });
    }

    public function test_a_rejected_sign_up_stays_on_the_form_and_the_first_screen_still_works(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@register-now');
                $this->pickCard($browser, 'seats')->click('@register-now');
                $this->atTheForm($browser)->type('#name', 'Ridgeline')->type('#email', 'ridge@example.com')
                    ->type('#password', 'password123')->type('#password_confirmation', 'password124')
                    ->click('@register-submit')->waitForText('does not match')->pause(500);

                $this->assertGreaterThan(400, $browser->script('return scrollY')[0], 'the page jumped back to the first screen');

                $browser->script('window.scrollTo(0, 0)');
                $browser->assertScript(self::SHOWN_CARDS, 'seats');
                $this->openTray($browser, 'run')->click('@tray-close-run');
                $this->trayGone($browser);
            });
        });

        $this->assertSame(0, User::count());
    }

    public function test_a_narrow_phone_never_scrolls_sideways(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 640, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@register-now')->assertScript('window.innerWidth', 320)
                        ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0)
                        ->assertScript("[...document.querySelectorAll('[data-signup-intro] [role=tab]')].filter((tab) => tab.scrollWidth > tab.clientWidth + 1).map((tab) => tab.textContent.trim()).join()", '');

                    foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                        $browser->script("document.querySelector('[dusk=intro-tab-{$key}]').click()");
                        $browser->waitUntil(self::SHOWN_CARDS." === '{$key}'")
                            ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0)
                            ->assertScript("(() => { const card = document.querySelector('[dusk=intro-card-{$key}]').getBoundingClientRect(); return [...document.querySelectorAll('[dusk=intro-card-{$key}] *')].every((part) => part.getBoundingClientRect().right <= card.right + 1) })()", true);
                        $browser->script("document.querySelector('[dusk=intro-more-{$key}]').click()");
                        $browser->waitFor("@tray-{$key}")->pause(500)
                            ->assertScript("[...document.querySelectorAll('[dusk=tray-{$key}] *')].every((part) => part.getBoundingClientRect().right <= innerWidth + 1)", true)
                            ->click("@tray-close-{$key}");
                        $this->trayGone($browser);
                    }
                }
            });
        });
    }

    public function test_tabbing_from_the_choice_to_the_name_skips_the_pictures(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[375, 667, true], [1440, 900, false]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $phone) {
                    $browser->visit('/register')->waitFor('input[name=role][value=host]');

                    if ($phone) {
                        // with the map card shown, whose credit is the one link beside a drawing
                        $this->pickCard($browser, 'map');
                    }

                    // From the first choice on the page, one radio group: Tab leaves it from the checked side.
                    $first = $phone ? 'intro-role' : 'role';
                    $browser->script("document.querySelector('input[name={$first}][value=joiner]').focus()");
                    $stops = [];

                    do {
                        $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
                        $stops[] = $browser->script(<<<'JS'
                            const el = document.activeElement;
                            return { id: el.id, name: el.getAttribute('name') || '', dusk: el.getAttribute('dusk') || '', tag: el.tagName,
                                     panel: !!el.closest('[data-tour=panel]'), tray: !!el.closest('[data-tour=trays]'),
                                     drawing: !!el.closest('[data-tour-drawing]'), card: !!el.closest('[data-tour=cards]'), google: !!el.closest('[dusk^=social-]') };
                        JS)[0];
                    } while (end($stops)['id'] !== 'name' && count($stops) < 20);

                    $this->assertSame('name', end($stops)['id'], json_encode($stops));
                    $before = array_slice($stops, 0, -1);

                    foreach ($before as $stop) {
                        $this->assertFalse($stop['panel'] || $stop['tray'] || $stop['drawing'], json_encode($stops));
                    }

                    if (! $phone) {
                        $this->assertSame([true], array_values(array_unique(array_column($before, 'google'))), json_encode($stops));

                        return;
                    }

                    foreach (['intro-tab-map', 'intro-more-map', 'register-now'] as $dusk) {
                        $this->assertContains($dusk, array_column($before, 'dusk'), json_encode($stops));
                    }

                    $this->assertContains('role', array_column($before, 'name'), 'the form\'s switch');
                    $this->assertTrue(collect($before)->contains(fn (array $stop) => $stop['card'] && $stop['tag'] === 'A'), 'the map credit');
                });
            }
        });
    }

    public function test_going_back_from_log_in_leaves_the_page_where_it_was(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now');
                $this->pickCard($browser, 'map');
                // down at the foot of the form, where its Log in is
                $browser->script('window.sameDocument = true; window.scrollTo(0, document.documentElement.scrollHeight)');
                $left = $browser->script('return Math.round(scrollY)')[0];
                $browser->click('#signup-form a[href$="/login"]')->waitForLocation('/login')->pause(500);
                // Back puts the saved page back without loading it again
                $browser->back()->waitForLocation('/register')->waitFor('@register-submit')->pause(800)
                    ->assertScript('window.sameDocument === true', true);

                $this->assertEqualsWithDelta($left, $browser->script('return Math.round(scrollY)')[0], 20, 'coming back moved the page');

                // and the first screen works again on the page put back
                $browser->script('window.scrollTo(0, 0)');
                $this->openTray($browser, 'book')->click('@tray-close-book');
                $this->trayGone($browser);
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

    public function test_both_phone_switches_show_the_chosen_side_even_without_has(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register?role=host')->waitFor('@register-now');
                $this->assertGreaterThan(0, $browser->script(self::NO_HAS)[0], 'nothing was dropped');
                // each switch fills its chosen half: cream on the first screen's photo, pine on the form
                $fills = ['intro-role' => 'rgb(247, 244, 236)', 'role' => 'rgb(44, 56, 38)'];
                $filled = fn (string $group, string $chosen, string $other) => $browser->script("return ['{$chosen}', '{$other}'].map((side) => { const half = document.querySelector('input[name={$group}][value=' + side + ']').closest('label'); return [half, ...half.querySelectorAll('span')].some((part) => getComputedStyle(part).backgroundColor === '{$fills[$group]}'); })")[0];

                foreach (array_keys($fills) as $group) {
                    $this->assertSame([true, false], $filled($group, 'host', 'joiner'), "{$group}: the chosen half is not shown");
                }

                $browser->click('label:has(input[name=intro-role][value=joiner])')->waitForText('Create your joiner account');

                foreach (array_keys($fills) as $group) {
                    $this->assertSame([true, false], $filled($group, 'joiner', 'host'), "{$group}: switching does not move the fill");
                }
            });
        });
    }

    public function test_the_arrow_keys_move_between_the_two_sides(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/register')->waitFor('@register-now')
                    ->keys('input[name=role][value=joiner]', '{arrow_right}')->waitForText('Create your host account')
                    ->assertScript("document.querySelector('input[name=role][value=host]').checked", true)
                    ->assertScript("document.querySelector('input[name=intro-role][value=host]').checked", true);
            });
        });
    }

    public function test_the_first_screen_reads_clearly_whatever_the_photo_behind_it(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[390, 844], [375, 667]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width) {
                    foreach (['joiner', 'host'] as $role) {
                        $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');

                        foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                            $seen = $this->worstCaseOverPhoto($this->pickCard($browser, $key), '[data-signup-intro]');
                            // the canary: it read at least the line, the switch, the tabs and Register Now
                            $this->assertGreaterThanOrEqual(8, $seen['checked'], "{$role} {$key} at {$width}px");
                            $this->assertSame([], $seen['failures'], "{$role} {$key} at {$width}px");
                        }
                    }
                });
            }
        });
    }

    public function test_without_container_units_the_first_screen_still_fits(): void
    {
        $this->browse(function (Browser $browser) {
            // 375x548 is what an iPhone SE or 8 shows between Safari's bars, and Safari before 16 is what has no units
            foreach ([[375, 667], [375, 548], [360, 560]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width) {
                    foreach (['joiner', 'host'] as $role) {
                        $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');
                        $this->assertGreaterThan(0, $browser->script(self::NO_CONTAINER_UNITS)[0], 'nothing was dropped');

                        foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                            $this->pickCard($browser, $key);
                            $shown = $browser->script(self::INTRO_LAYOUT)[0];
                            $this->assertSame([], $shown['bad'], "{$role} {$key} at {$width}px");
                            $this->assertFalse($shown['underFoot'], "{$role} {$key} at {$width}px: the words run into Register Now");
                        }
                    }
                });
            }
        });
    }

    public function test_a_larger_text_size_never_cuts_the_first_screen(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 375, 667, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"')
                        ->script("document.documentElement.style.fontSize = '20px'");

                    foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                        $this->pickCard($browser, $key);
                        $this->assertSame([], $browser->script(self::INTRO_LAYOUT)[0]['bad'], "{$role} {$key}");
                        $this->assertTrue($this->inSight($browser, 'register-now'), "{$role} {$key}: Register Now is out of reach");
                    }
                }
            });
        });
    }
}
