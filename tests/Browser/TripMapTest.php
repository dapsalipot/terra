<?php

use Laravel\Dusk\Browser;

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
        // mid-screen, clear of the tab bar at the foot
        $browser->script("document.querySelector('[dusk=town-{$atok->id}]').scrollIntoView({ block: 'center' })");
        $browser->pause(300)->click("@town-{$atok->id}")->waitFor('@map-popout')
            ->assertSeeIn('@map-popout', 'Atok sunrise')->assertDontSeeIn('@map-popout', 'Kabayan overnight')
            ->click('@map-close')->waitUntilMissing('@map-popout');

        expect($browser->script('return document.documentElement.scrollWidth <= window.innerWidth')[0])->toBeTrue();
    });
});

it('redraws for a category', function () {
    tripMapTrip(tripMapTown('benguet', 'Kabayan'), ['title' => 'Pulag overnight'], category: 'hike');
    tripMapTrip(tripMapTown('la-union', 'San Juan'), ['title' => 'Surf weekend'], category: 'beach');

    $this->browse(function (Browser $browser) {
        $browser->resize(390, 844)->visit('/map')->click('@filter-beach')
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

        // from the list, far below the map, for a province at the bottom of it and one at the top
        $browser->resize(390, 844)->visit('/map')->waitFor('@trip-map');

        foreach (['davao-del-sur', 'benguet'] as $province) {
            $browser->script("document.querySelector('[dusk=list-{$province}]').scrollIntoView({ block: 'center' })");
            $browser->pause(300)->click("@list-{$province}")->waitFor('@map-popout')->pause(900);
            expect($browser->script($clear)[0])->toBeTrue($province);
            $browser->click('@map-close')->waitUntilMissing('@map-popout');
        }
    });
});
