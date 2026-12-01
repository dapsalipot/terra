<?php

namespace Tests\Browser;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The home page's two feature sections, in a real browser: the hero links that lead to them, their two layouts and their
 * text over the photo, which the page tests cannot see.
 */
class HomeFeaturesTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_the_hero_s_buttons_and_links_sit_above_the_bottom_bar(): void
    {
        $this->browse(function (Browser $browser) {
            foreach ([[375, 667], [360, 780]] as [$width, $height]) {
                $this->onScreen($browser, $width, $height, true, function () use ($browser, $width) {
                    $browser->visit('/')->waitFor('@hero-joiners')->waitUntil('document.fonts.status === "loaded"');
                    $links = $browser->script(<<<'JS'
                        const bar = document.querySelector('[data-tabbar]').getBoundingClientRect().top;
                        return [...document.querySelectorAll('[dusk=hero-cta] a')].map((a) => ({ words: a.textContent.trim(), under: a.getBoundingClientRect().bottom - bar, height: a.offsetHeight }));
                    JS)[0];

                    $this->assertCount(4, $links);

                    foreach ($links as $link) {
                        $this->assertLessThanOrEqual(0, $link['under'], "at {$width}px: {$link['words']} is behind the bottom bar");
                        $this->assertGreaterThanOrEqual(44, $link['height'], "at {$width}px: {$link['words']} is small");
                    }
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
            });
        });
    }
}
