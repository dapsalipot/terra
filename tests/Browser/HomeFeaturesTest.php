<?php

namespace Tests\Browser;

use App\Models\User;
use App\Support\SignupTour;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ChecksPhotoPages;
use Tests\DuskTestCase;

/**
 * The home page's two feature sections, in a real browser: the hero links that lead to them, their two layouts and their
 * text over the photo, which the page tests cannot see.
 */
class HomeFeaturesTest extends DuskTestCase
{
    use ChecksPhotoPages;
    use DatabaseTruncation;

    // A phone's page was congested: the rows of trips, the two account blocks and the footer are each held to part of a
    // screen, and the rows the map already answers are left out. The photo keeps the whole first screen.
    public function test_on_a_phone_the_photo_fills_the_screen_and_the_rest_is_short(): void
    {
        foreach (range(1, 5) as $i) {
            tripMapTrip(tripMapTown('benguet', "Town {$i}"), category: 'hike');
        }
        // the row of hosts lists only those with a page of their own
        User::whereHas('trips')->get()->each(fn (User $host) => $host->forceFill(['role' => 'host', 'handle' => "host{$host->id}"])->save());

        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser) {
                $browser->visit('/')->waitFor('@home-hero')->waitUntil('document.fonts.status === "loaded"');
                $tall = $browser->script(<<<'JS'
                    const tall = (s) => Math.round(document.querySelector(s)?.getBoundingClientRect().height ?? -1);
                    return {
                        hero: tall('[data-hero]'), departing: tall('#departing'), hosts: tall('#top-hosts'),
                        joiners: tall('#joiners'), forHosts: tall('#hosts'), footer: tall('footer'),
                        repeats: [...document.querySelectorAll('[data-repeats-map]')].filter((row) => row.getClientRects().length).length,
                        rows: document.querySelectorAll('[data-repeats-map]').length,
                    };
                JS)[0];

                $this->assertSame(844, $tall['hero']);
                foreach (['departing', 'hosts'] as $row) {
                    $this->assertGreaterThan(150, $tall[$row], $row);
                    $this->assertLessThanOrEqual(254, $tall[$row], $row);
                }
                foreach (['joiners', 'forHosts', 'footer'] as $block) {
                    $this->assertLessThanOrEqual(422, $tall[$block], $block);
                }
                $this->assertGreaterThanOrEqual(2, $tall['rows']);
                $this->assertSame(0, $tall['repeats'], 'a row the map already answers is showing');
            });
        });
    }

    // The page has no bottom bar on a phone: the buttons and, from 768px, the links at the foot sit in the first screen.
    public function test_the_hero_buttons_and_links_fit_on_the_first_screen(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[360, 740], [375, 667], [390, 844], [1440, 900]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, $width < 640, function () use ($browser, $width, $height) {
                    $browser->visit('/')->waitFor('@home-hero')->waitUntil('document.fonts.status === "loaded"');
                    $seen = $browser->script(<<<'JS'
                        const reach = (el) => ({ words: el.textContent.trim(), bottom: el.getBoundingClientRect().bottom, height: el.offsetHeight });
                        return {
                            buttons: [...document.querySelectorAll('[dusk=hero-cta] a')].map(reach),
                            jumps: [...document.querySelectorAll('[dusk=hero-jumps] a')].filter((a) => a.getClientRects().length).map(reach),
                            tabbar: document.querySelectorAll('[data-tabbar]').length,
                            sideways: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                        };
                    JS)[0];

                    $this->assertCount(3, $seen['buttons']);
                    $this->assertCount($width < 768 ? 0 : 2, $seen['jumps'], 'with no trips, only the two sections are linked');
                    $this->assertSame(0, $seen['tabbar']);
                    $this->assertSame(0, $seen['sideways']);

                    foreach ([...$seen['buttons'], ...$seen['jumps']] as $link) {
                        $this->assertLessThanOrEqual($height, $link['bottom'], "at {$width}x{$height}: {$link['words']} is below the first screen");
                        $this->assertGreaterThanOrEqual(44, $link['height'], "at {$width}x{$height}: {$link['words']} is small");
                    }
                });
            }
        });
    }

    // A phone's first screen goes without the kinds of trip: the map below has its own dropdown.
    public function test_the_trip_types_share_one_row_and_stay_off_phones(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[390, 844, true, 0], [820, 1180, false, 5], [1440, 900, false, 5]] as [$width, $height, $phone, $count]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $width, $count) {
                    $browser->visit('/')->waitFor('@home-hero')->waitUntil('document.fonts.status === "loaded"');
                    $types = $browser->script(<<<'JS'
                        const at = [...document.querySelectorAll('[dusk=home-hero] nav[aria-label="Trip types"] a')].filter((a) => a.getClientRects().length).map((a) => a.getBoundingClientRect());
                        return { count: at.length, rows: new Set(at.map((r) => Math.round(r.top))).size };
                    JS)[0];

                    $this->assertEquals(['count' => $count, 'rows' => min($count, 1)], $types, "at {$width}px");
                });
            }
        });
    }

    public function test_each_hero_link_lands_on_its_section(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 1440, 900, false, function () use ($browser) {
                foreach (['joiners', 'hosts'] as $id) {
                    $browser->visit('/')->waitFor('@hero-jumps')->click("[dusk=hero-jumps] a[href=\"#{$id}\"]")
                        // just under the 68px top bar
                        ->waitUntil("Math.abs(document.getElementById('{$id}').getBoundingClientRect().top - 80) <= 2");
                }
            });
        });
    }

    // The example map once had no height until it arrived, so a link to the hosts' section could stop short of it.
    public function test_the_example_map_keeps_its_room_while_it_loads(): void
    {
        $this->browse(function (Browser $browser) {
            $devTools = new ChromeDevToolsDriver($browser->driver);
            // the map's picture is held back, as on a slow connection
            $devTools->execute('Network.enable');
            $devTools->execute('Network.setCacheDisabled', ['cacheDisabled' => true]);
            $devTools->execute('Fetch.enable', ['patterns' => [['urlPattern' => '*ph-map-teaser.svg*']]]);

            try {
                foreach ([[1440, 900, false], [820, 1180, true]] as [$width, $height, $phone]) {
                    $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $width) {
                        $browser->visit('/')->waitFor('#joiners figure')->script("document.querySelector('#joiners figure').scrollIntoView()");
                        [$arrived, $room] = $browser->pause(500)->script(<<<'JS'
                            const img = document.querySelector('#joiners figure img');
                            return [img.naturalWidth > 0, img.getBoundingClientRect().height];
                        JS)[0];

                        $this->assertFalse($arrived, 'the picture was not held back');
                        $this->assertEqualsWithDelta(448, $room, 1, "at {$width}px");
                    });
                }
            } finally {
                $devTools->execute('Fetch.disable');
                $devTools->execute('Network.setCacheDisabled', ['cacheDisabled' => false]);
                $devTools->execute('Network.disable');
            }
        });
    }

    public function test_the_page_glides_only_for_visitors_who_have_not_asked_for_less_motion(): void
    {
        $this->browse(function (Browser $browser) {
            $devTools = new ChromeDevToolsDriver($browser->driver);

            try {
                foreach (['no-preference' => 'smooth', 'reduce' => 'auto'] as $asked => $behaviour) {
                    $devTools->execute('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-reduced-motion', 'value' => $asked]]]);
                    $browser->visit('/')->waitFor('@home-hero')->assertScript('getComputedStyle(document.documentElement).scrollBehavior', $behaviour);
                }
            } finally {
                $devTools->execute('Emulation.setEmulatedMedia', ['features' => []]);
            }
        });
    }

    public function test_on_the_narrowest_phone_nothing_overflows(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 568, true, function () use ($browser) {
                $browser->visit('/')->waitFor('@home-hero')->waitUntil('document.fonts.status === "loaded"');

                $browser->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);

                // the three buttons are stacked, each with its words whole
                $buttons = $browser->script(<<<'JS'
                    const buttons = [...document.querySelectorAll('[dusk=hero-cta] a')];
                    return {
                        count: buttons.length,
                        rows: new Set(buttons.map((a) => Math.round(a.getBoundingClientRect().top))).size,
                        clipped: buttons.filter((a) => a.scrollWidth > a.clientWidth + 1).length,
                    };
                JS)[0];
                $this->assertEquals(['count' => 3, 'rows' => 3, 'clipped' => 0], $buttons);

                // the links at the foot are whole, and inside the screen
                $jumps = $browser->script(<<<'JS'
                    const links = [...document.querySelectorAll('[dusk=hero-jumps] a')];
                    return links.filter((a) => a.getBoundingClientRect().right > document.documentElement.clientWidth || a.scrollWidth > a.clientWidth + 1).length;
                JS)[0];
                $this->assertSame(0, $jumps);

                // and the top bar's words keep to one line, side by side, inside the screen
                $top = $browser->script(<<<'JS'
                    const [logo, discover, signUp] = ['.wordmark', '[dusk=nav-discover]', '.nav-cta'].map((s) => document.querySelector(`.site-nav ${s}`).getBoundingClientRect());
                    return {
                        oneLine: signUp.height <= 44,
                        apart: logo.right <= discover.left + 0.5 && discover.right <= signUp.left + 0.5,
                        inside: signUp.right <= document.documentElement.clientWidth - 12,
                    };
                JS)[0];
                $this->assertEquals(['oneLine' => true, 'apart' => true, 'inside' => true], $top);

                // and the search's hint shows whole. It is measured as typed text: Chrome keeps room in a search box for
                // its clear cross, which clips the hint too, so the hint's own width says too little
                $hintFits = $browser->script(<<<'JS'
                    const input = document.querySelector('[dusk=home-search]');
                    input.value = input.placeholder;
                    const fits = input.scrollWidth <= input.clientWidth;
                    input.value = '';
                    return fits;
                JS)[0];
                $this->assertTrue($hintFits, 'the search hint is cut off');
            });
        });
    }

    /** Every card on show in the two sections: inside its stage, and the stage inside its section. Chrome hands an object
     *  back with its keys sorted, so these are compared with assertEquals. */
    private const CARDS_IN_PLACE = <<<'JS'
    const at = (el) => el.getBoundingClientRect();
    const cards = [...document.querySelectorAll('#joiners .tour-show-card, #hosts .tour-show-card')].filter((card) => card.getClientRects().length);
    const bad = [];
    for (const card of cards) {
        const [c, stage, section] = [at(card), at(card.closest('.tour-show-stage')), at(card.closest('section'))];
        if (c.left < stage.left - 1 || c.right > stage.right + 1 || c.top < stage.top - 1 || c.bottom > stage.bottom + 1) bad.push(`${card.className} outside its stage`);
        if (stage.left < section.left - 1 || stage.right > section.right + 1) bad.push(`${card.className}: its stage is wider than the section`);
        // a card whose letters came out at 0px still has a box inside its stage, so its size is checked too
        if (c.width < 150 || c.height < 110) bad.push(`${card.className} is ${Math.round(c.width)}x${Math.round(c.height)}, too small to see`);
    }
    return { shown: cards.length, bad, sideways: document.documentElement.scrollWidth - document.documentElement.clientWidth };
    JS;

    /** The keys of one side's steps showing as tab panels. */
    private function shownPanels(string $role): string
    {
        return "[...document.querySelectorAll('[data-home-steps={$role}] [data-home-panel]')].filter((panel) => panel.getClientRects().length).map((panel) => panel.dataset.homePanel).join()";
    }

    /** Presses a home tab, and waits until only its panel shows. */
    private function pickHomeStep(Browser $browser, string $role, string $key): Browser
    {
        $browser->script("document.querySelector('[dusk=home-tab-{$key}]').click()");

        return $browser->waitUntil($this->shownPanels($role)." === '{$key}'");
    }

    public function test_wide_screens_show_all_four_steps_at_once(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[1440, 900], [1024, 650]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, false, function () use ($browser, $width) {
                    $browser->visit('/')->waitFor('[data-home-steps]')->waitUntil('document.fonts.status === "loaded"');

                    foreach (['joiner', 'host'] as $role) {
                        $seen = $browser->script(<<<JS
                            const side = document.querySelector('[data-home-steps={$role}]');
                            const steps = [...side.querySelectorAll('[data-home-step]')].filter((step) => step.getClientRects().length);
                            return {
                                steps: steps.length,
                                rows: new Set(steps.map((step) => Math.round(step.getBoundingClientRect().top))).size,
                                clipped: steps.filter((step) => step.scrollWidth > step.clientWidth + 1).length,
                                tabs: side.querySelector('[role=tablist]').getClientRects().length,
                            };
                        JS)[0];

                        $this->assertEquals(['steps' => 4, 'rows' => 1, 'clipped' => 0, 'tabs' => 0], $seen, "{$role} at {$width}px");
                    }

                    // the one card here is the hosts' page card beside their words
                    $this->assertEquals(['shown' => 1, 'bad' => [], 'sideways' => 0], $browser->script(self::CARDS_IN_PLACE)[0], "at {$width}px");
                });
            }
        });
    }

    public function test_narrow_screens_show_the_steps_as_tabs(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[768, 1024], [820, 1180]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width) {
                    $browser->visit('/')->waitFor('@home-tab-find')->waitUntil('document.fonts.status === "loaded"')
                        ->assertScript("[...document.querySelectorAll('[data-home-step]')].filter((step) => step.getClientRects().length).length", 0)
                        ->assertScript("[...document.querySelectorAll('[data-home-steps] [role=tab]')].filter((tab) => tab.offsetHeight < 44).length", 0);

                    foreach (SignupTour::STEPS as $role => $steps) {
                        foreach ($steps as ['key' => $key]) {
                            $this->pickHomeStep($browser, $role, $key);
                            // each side's picked step shows its card
                            $this->assertEquals(['shown' => 2, 'bad' => [], 'sideways' => 0], $browser->script(self::CARDS_IN_PLACE)[0], "{$role} {$key} at {$width}px");
                        }
                    }

                    $this->pickHomeStep($browser, 'joiner', 'book')
                        ->keys('@home-tab-book', '{arrow_right}')->assertFocused('@home-tab-day')->waitUntil($this->shownPanels('joiner')." === 'day'")
                        ->keys('@home-tab-day', '{end}')->assertFocused('@home-tab-map')
                        ->keys('@home-tab-map', '{home}')->assertFocused('@home-tab-find')->waitUntil($this->shownPanels('joiner')." === 'find'")
                        // one stop for the Tab key: only the shown step's tab
                        ->assertAttribute('@home-tab-find', 'tabindex', '0')->assertAttribute('@home-tab-book', 'tabindex', '-1');
                });
            }
        });
    }

    public function test_on_the_narrowest_screen_with_tabs_they_fit(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 768, 1024, true, function () use ($browser) {
                $browser->visit('/')->waitFor('@home-tab-find')->waitUntil('document.fonts.status === "loaded"')->assertScript('window.innerWidth', 768)
                    ->assertScript("[...document.querySelectorAll('[data-home-steps] [role=tab]')].filter((tab) => tab.scrollWidth > tab.clientWidth + 1).map((tab) => tab.textContent.trim()).join()", '');

                foreach (SignupTour::STEPS as $role => $steps) {
                    foreach ($steps as ['key' => $key]) {
                        $this->pickHomeStep($browser, $role, $key)
                            ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);
                    }
                }
            });
        });
    }

    public function test_without_container_units_the_home_cards_still_fit(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 768, 1024, true, function () use ($browser) {
                $browser->visit('/')->waitFor('@home-tab-find')->waitUntil('document.fonts.status === "loaded"');
                $this->assertGreaterThan(0, $browser->script(self::NO_CONTAINER_UNITS)[0], 'nothing was dropped');

                foreach (SignupTour::STEPS as $role => $steps) {
                    foreach ($steps as ['key' => $key]) {
                        $this->pickHomeStep($browser, $role, $key);
                        $this->assertEquals(['shown' => 2, 'bad' => [], 'sideways' => 0], $browser->script(self::CARDS_IN_PLACE)[0], "{$role} {$key}");
                    }
                }
            });

            $this->onScreen($browser, 1440, 900, false, function () use ($browser) {
                $browser->visit('/')->waitFor('[data-home-steps]')->waitUntil('document.fonts.status === "loaded"');
                $this->assertGreaterThan(0, $browser->script(self::NO_CONTAINER_UNITS)[0], 'nothing was dropped');
                $this->assertEquals(['shown' => 1, 'bad' => [], 'sideways' => 0], $browser->script(self::CARDS_IN_PLACE)[0], "the hosts' card");
            });
        });
    }

    public function test_the_host_section_reads_clearly_whatever_the_photo_behind_it(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[1440, 900, false], [820, 1180, true], [390, 844, true]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $width, $phone) {
                    $browser->visit('/')->waitFor('#hosts [data-over-photo]')->waitUntil('document.fonts.status === "loaded"');

                    foreach ($width === 820 ? array_column(SignupTour::STEPS['host'], 'key') : [null] as $key) {
                        if ($key) {
                            $this->pickHomeStep($browser, 'host', $key);
                        }

                        $seen = $this->worstCaseOverPhoto($browser, '#hosts [data-over-photo]');
                        $this->assertGreaterThanOrEqual($width < 768 ? 4 : 10, $seen['checked'], "{$key} at {$width}px");
                        $this->assertSame([], $seen['failures'], "{$key} at {$width}px");
                    }
                });
            }
        });
    }
}
