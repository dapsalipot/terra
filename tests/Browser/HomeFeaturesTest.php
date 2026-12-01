<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Trip;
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

    public function test_the_hero_s_buttons_and_links_sit_above_the_bottom_bar(): void
    {
        $this->browse(function (Browser $browser) {
            // 320x568 is the smallest phone
            foreach ([[320, 568], [360, 640], [375, 667], [376, 738], [360, 780]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width, $height) {
                    $browser->visit('/')->waitFor('@hero-joiners')->waitUntil('document.fonts.status === "loaded"');
                    $seen = $browser->script(<<<'JS'
                        const bar = document.querySelector('[data-tabbar]').getBoundingClientRect().top;
                        const under = (el) => el.getBoundingClientRect().bottom - bar;
                        return {
                            links: [...document.querySelectorAll('[dusk=hero-cta] a')].map((a) => ({ words: a.textContent.trim(), under: under(a), height: a.offsetHeight })),
                            note: under(document.querySelector('[dusk=hero-cta] > p')),
                        };
                    JS)[0];

                    $this->assertCount(4, $seen['links']);

                    foreach ($seen['links'] as $link) {
                        $this->assertLessThanOrEqual(0, $link['under'], "at {$width}x{$height}: {$link['words']} is behind the bottom bar");
                        $this->assertGreaterThanOrEqual(44, $link['height'], "at {$width}x{$height}: {$link['words']} is small");
                    }

                    $this->assertLessThanOrEqual(0, $seen['note'], "at {$width}x{$height}: the note is behind the bottom bar");
                });
            }
        });
    }

    // The five kinds of trip once wrapped onto two or three rows and crowded a small phone's first screen.
    public function test_on_phones_the_trip_types_share_one_row(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[320, 568, true], [376, 738, true], [640, 900, false], [1440, 900, false]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $width, $phone) {
                    $browser->visit('/')->waitFor('@hero-joiners')->waitUntil('document.fonts.status === "loaded"');
                    $types = $browser->script(<<<'JS'
                        const links = [...document.querySelectorAll('[dusk=home-hero] nav[aria-label="Trip types"] a')];
                        const at = links.map((a) => a.getBoundingClientRect());
                        return {
                            count: links.length,
                            rows: new Set(at.map((r) => Math.round(r.top))).size,
                            outside: at.filter((r) => r.left < 0 || r.right > document.documentElement.clientWidth).length,
                            small: at.filter((r) => r.width < 44 || r.height < 44).length,
                            clipped: links.filter((a) => a.scrollWidth > a.clientWidth).length,
                            iconOverName: links.filter((a) => getComputedStyle(a).flexDirection === 'column').length,
                        };
                    JS)[0];

                    // below 640px each is an icon over its name, all in view; from there up they stay pills
                    $this->assertEquals(['count' => 5, 'rows' => 1, 'outside' => 0, 'small' => 0, 'clipped' => 0, 'iconOverName' => $phone ? 5 : 0], $types, "at {$width}px");
                });
            }
        });
    }

    // "Where to next?" only where it has room: on a short phone it sat behind the bottom bar.
    public function test_the_scroll_cue_shows_only_where_there_is_room(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[360, 640, false], [376, 738, false], [376, 760, true], [390, 844, true]] as [$width, $height, $shown]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width, $height, $shown) {
                    $browser->visit('/')->waitFor('@hero-joiners')->waitUntil('document.fonts.status === "loaded"');
                    $cue = $browser->script(<<<'JS'
                        const cue = document.querySelector('[dusk=home-hero] a[href="#below-hero"]');
                        if (! cue.getClientRects().length) return null;
                        const [c, note, bar] = [cue, document.querySelector('[dusk=hero-cta] > p'), document.querySelector('[data-tabbar]')].map((el) => el.getBoundingClientRect());
                        return { underNote: c.top - note.bottom, behindBar: c.bottom - bar.top };
                    JS)[0];

                    if (! $shown) {
                        $this->assertNull($cue, "at {$width}x{$height}: the cue shows");

                        return;
                    }

                    $this->assertNotNull($cue, "at {$width}x{$height}: no cue");
                    $this->assertGreaterThanOrEqual(0, $cue['underNote'], "at {$width}x{$height}: the cue covers the note");
                    $this->assertLessThanOrEqual(0, $cue['behindBar'], "at {$width}x{$height}: the cue is behind the bottom bar");
                });
            }
        });
    }

    public function test_each_hero_link_lands_on_its_section(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[1440, 900, false], [390, 844, true]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser) {
                    foreach (['joiners', 'hosts'] as $id) {
                        $browser->visit('/')->waitFor("@hero-{$id}")->click("@hero-{$id}")
                            // just under the 68px top bar
                            ->waitUntil("Math.abs(document.getElementById('{$id}').getBoundingClientRect().top - 80) <= 2");
                    }
                });
            }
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
                foreach ([[1440, 900, false], [390, 844, true]] as [$width, $height, $phone]) {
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
                    $browser->visit('/')->waitFor('@hero-joiners')->assertScript('getComputedStyle(document.documentElement).scrollBehavior', $behaviour);
                }
            } finally {
                $devTools->execute('Emulation.setEmulatedMedia', ['features' => []]);
            }
        });
    }

    public function test_on_the_narrowest_phone_each_link_stays_under_its_button(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 568, true, function () use ($browser) {
                $browser->visit('/')->waitFor('@hero-joiners')->waitUntil('document.fonts.status === "loaded"');
                $pairs = $browser->script(<<<'JS'
                    return ['joiners', 'hosts'].map((id) => {
                        const link = document.querySelector(`[dusk=hero-${id}]`);
                        const [l, b] = [link.getBoundingClientRect(), link.previousElementSibling.getBoundingClientRect()];
                        return { id, under: l.top - b.bottom, off: Math.abs(l.left - b.left) + Math.abs(l.width - b.width), clipped: link.scrollWidth > link.clientWidth + 1 };
                    });
                JS)[0];

                foreach ($pairs as $pair) {
                    $this->assertTrue($pair['under'] >= 0 && $pair['under'] <= 16 && $pair['off'] <= 2 && ! $pair['clipped'], json_encode($pairs));
                }

                $browser->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);

                // the two sign-up buttons stay side by side with their words whole
                $buttons = $browser->script(<<<'JS'
                    const buttons = [...document.querySelectorAll('[dusk=hero-cta] a:not([dusk])')];
                    return {
                        count: buttons.length,
                        rows: new Set(buttons.map((a) => Math.round(a.getBoundingClientRect().top))).size,
                        clipped: buttons.filter((a) => a.scrollWidth > a.clientWidth + 1).length,
                    };
                JS)[0];
                $this->assertEquals(['count' => 2, 'rows' => 1, 'clipped' => 0], $buttons);

                // and the top bar's words keep to one line, side by side, inside the screen
                $top = $browser->script(<<<'JS'
                    const [logo, host, signUp] = ['.wordmark', '[dusk=nav-host]', '.nav-cta'].map((s) => document.querySelector(`.site-nav ${s}`).getBoundingClientRect());
                    return {
                        oneLine: signUp.height <= 44,
                        apart: logo.right <= host.left + 0.5 && host.right <= signUp.left + 0.5,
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
            foreach ([[390, 844], [820, 1180]] as [$width, $height]) {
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

    public function test_on_the_narrowest_phone_the_tabs_fit(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 320, 568, true, function () use ($browser) {
                $browser->visit('/')->waitFor('@home-tab-find')->waitUntil('document.fonts.status === "loaded"')->assertScript('window.innerWidth', 320)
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

    // Following a host re-renders the whole home page; the tabs must not notice.
    public function test_following_a_host_keeps_the_picked_step(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline Club']);
        HostProfile::factory()->for($host)->create();
        Trip::factory()->published()->create(['host_id' => $host->id]);
        $joiner = User::factory()->create(['role' => 'joiner']);

        $this->browse(function (Browser $browser) use ($host, $joiner) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $joiner) {
                $follow = "document.querySelector('[dusk=card-follow-{$host->id}]')";
                $browser->loginAs($joiner)->visit('/')->waitFor('@home-tab-book');
                $this->pickHomeStep($browser, 'joiner', 'book')->script("{$follow}.click()");
                $browser->waitUntil("{$follow}.getAttribute('aria-pressed') === 'true'")->pause(300)
                    ->assertScript($this->shownPanels('joiner'), 'book')
                    ->assertAttribute('@home-tab-book', 'aria-selected', 'true');
                $this->pickHomeStep($browser, 'joiner', 'day')->logout();
            });
        });
    }

    public function test_without_container_units_the_home_cards_still_fit(): void
    {
        $this->browse(function (Browser $browser) {
            $this->onScreen($browser, 360, 780, true, function () use ($browser) {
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
            foreach ([[1440, 900, false], [390, 844, true]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $width, $phone) {
                    $browser->visit('/')->waitFor('#hosts [data-over-photo]')->waitUntil('document.fonts.status === "loaded"');

                    foreach ($phone ? array_column(SignupTour::STEPS['host'], 'key') : [null] as $key) {
                        if ($key) {
                            $this->pickHomeStep($browser, 'host', $key);
                        }

                        $seen = $this->worstCaseOverPhoto($browser, '#hosts [data-over-photo]');
                        $this->assertGreaterThanOrEqual(10, $seen['checked'], "{$key} at {$width}px");
                        $this->assertSame([], $seen['failures'], "{$key} at {$width}px");
                    }
                });
            }
        });
    }
}
