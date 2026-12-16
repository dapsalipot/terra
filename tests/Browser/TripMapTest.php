<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;

uses(DatabaseTruncation::class);

it('opens a province or a town from the map and the list, by tap and by keyboard', function () {
    $atok = tripMapTown('benguet', 'Atok');
    $kabayan = tripMapTown('benguet', 'Kabayan');
    tripMapTrip($atok, ['title' => 'Atok sunrise']);
    tripMapTrip($kabayan, ['title' => 'Kabayan overnight']);

    $this->browse(function (Browser $browser) use ($atok) {
        $browser->resize(390, 844)->visit('/map')->waitFor('@trip-map');

        // a tap opens the province, and Escape closes it and gives the focus back
        $browser->click('@province-benguet')->waitFor('@map-popout')
            ->assertSee('Atok sunrise')->assertSee('Kabayan overnight')
            ->keys('@map-close', '{escape}')->waitUntilMissing('@map-popout');
        expect($browser->script("return document.activeElement.getAttribute('data-province')")[0])->toBe('benguet');

        // the keyboard opens it too
        $browser->keys('@province-benguet', '{enter}')->waitFor('@map-popout')
            ->click('@map-close')->waitUntilMissing('@map-popout');

        // and the province in hand from the keyboard is ringed, clear of its neighbours
        $browser->keys('@province-benguet', '{shift}', '{tab}')->keys('', '{tab}');
        expect($browser->script("return document.querySelector('[data-ring=focus] path').getAttribute('d')")[0])->not->toBeEmpty();

        // a town shows only its own trips
        // the list is a drawer at the side on a phone
        $browser->click('@map-provinces')->pause(400)->click("@town-{$atok->id}")->waitFor('@map-popout')
            ->assertSeeIn('@map-popout', 'Atok sunrise')->assertDontSeeIn('@map-popout', 'Kabayan overnight')
            ->click('@map-close')->waitUntilMissing('@map-popout');

        expect($browser->script('return document.documentElement.scrollWidth <= window.innerWidth')[0])->toBeTrue();
    });
});

it('redraws for a category', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'), ['title' => 'Pulag overnight'], category: 'hike');
    tripMapTrip(tripMapTown('la-union', 'San Juan'), ['title' => 'Surf weekend'], category: 'beach');

    $this->browse(function (Browser $browser) {
        $browser->resize(390, 844)->visit('/map')->select('@map-filter', 'beach')
            ->waitUntilMissing('@list-benguet')
            ->click('@province-la-union')->waitFor('@map-popout')->assertSeeIn('@map-popout', 'Surf weekend');
    });
});

it('keeps the pin in view above the sheet on a phone, however the province was picked', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'));
    tripMapTrip(tripMapTown('davao-del-sur', 'Digos City'));

    $this->browse(function (Browser $browser) {
        $clear = 'const pin = document.querySelector("[data-pin]").getBoundingClientRect();
            const sheet = document.querySelector("[dusk=map-popout]").getBoundingClientRect();
            return pin.height > 0 && pin.top >= 60 && pin.bottom <= sheet.top;';

        // from the drawer, for a province at the bottom of it and one at the top
        $browser->resize(390, 844)->visit('/map')->waitFor('@trip-map');

        foreach (['davao-del-sur', 'benguet'] as $province) {
            $browser->click('@map-provinces')->pause(400)->click("@list-{$province}")->waitFor('@map-popout')->pause(900);
            expect($browser->script($clear)[0])->toBeTrue($province);
            $browser->click('@map-close')->waitUntilMissing('@map-popout');
        }
    });
});

it('fills a phone screen with nothing to scroll, the list shut away at the side', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'));

    $this->browse(function (Browser $browser) {
        $browser->resize(390, 844)->visit('/map')->waitFor('@trip-map')->assertMissing('@list-benguet');

        expect($browser->script('const map = document.querySelector("[data-full-map]").getBoundingClientRect();
            return getComputedStyle(document.body).overflowY === "hidden" && map.top === 0 && Math.round(map.height) === innerHeight
                && getComputedStyle(document.querySelector(".site-nav")).display === "none";')[0])->toBeTrue();

        $browser->click('@map-provinces')->pause(400)->assertVisible('@list-benguet')
            ->click('@map-drawer-close')->pause(400)->assertMissing('@list-benguet')
            ->resize(1280, 860)->pause(400)->assertVisible('@list-benguet')->assertMissing('@map-provinces');
    });
});

it('is a screenful on the landing page, which still scrolls, and opens a province there', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'), ['title' => 'Pulag overnight']);

    $this->browse(function (Browser $browser) {
        $browser->resize(390, 844)->visit('/')->waitFor('@trip-map');

        expect($browser->script('return getComputedStyle(document.body).overflowY !== "hidden"
            && Math.round(document.querySelector("#trip-map [data-map-panel]").getBoundingClientRect().height) >= innerHeight - 1;')[0])->toBeTrue();

        // tapped with the section only half on screen: the page lines it up, and the pin shows above the sheet
        $browser->script('window.scrollTo(0, document.querySelector("#trip-map").offsetTop - 200)');
        $browser->pause(400)->click('@province-benguet')->waitFor('@map-popout')->pause(900)->assertSeeIn('@map-popout', 'Pulag overnight');
        expect($browser->script('const pin = document.querySelector("[data-pin]").getBoundingClientRect();
            return pin.top >= 68 && pin.bottom <= document.querySelector("[dusk=map-popout]").getBoundingClientRect().top;')[0])->toBeTrue();
    });
});

it('keeps the drawer over the top bar on the landing page, with short rows and a search', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'));
    tripMapTrip($atok = tripMapTown('benguet', 'Atok'));
    tripMapTrip(tripMapTown('davao-del-sur', 'Digos City'));

    $this->browse(function (Browser $browser) use ($atok) {
        $browser->resize(390, 844)->visit('/')->waitFor('@trip-map')
            ->script('window.scrollTo(0, document.querySelector("#trip-map").offsetTop)');
        $browser->pause(400)->click('@map-provinces')->pause(400);

        expect($browser->script('const close = document.querySelector("[dusk=map-drawer-close]");
            const box = close.getBoundingClientRect();
            return close.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));')[0])->toBeTrue('the close button is covered')
            ->and($browser->script("return document.querySelector('[dusk=town-{$atok->id}]').getBoundingClientRect().height")[0])->toBeLessThanOrEqual(36);

        // a town by name brings its province with it; a province by name keeps all its towns
        $browser->type('@map-search', 'ato')->pause(200)
            ->assertVisible("@town-{$atok->id}")->assertVisible('@list-benguet')->assertMissing('@list-davao-del-sur')
            ->assertDontSeeIn('#map-list', 'Kabayan')
            ->type('@map-search', 'benguet')->pause(200)->assertSeeIn('#map-list', 'Kabayan')->assertSeeIn('#map-list', 'Atok')
            ->type('@map-search', 'zzz')->pause(200)->assertSeeIn('#map-list', 'No province or town by that name');
    });
});
