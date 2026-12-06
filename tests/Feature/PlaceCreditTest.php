<?php

use App\Models\Trip;

it('credits the sources in the footer of every page', function () {
    $trip = Trip::factory()->published()->create();

    foreach (['/', '/trips', '/hosts', "/t/{$trip->slug}"] as $page) {
        $this->get($page)->assertOk()
            ->assertSeeText('Place data from OpenStreetMap contributors (ODbL), the Philippine Statistics Authority and geoBoundaries (CC BY 3.0 IGO)');
    }
});

it('links each source, each as a target of its own a thumb can hit', function () {
    $html = $this->get('/trips')->assertOk()->getContent();

    foreach ([
        'https://www.openstreetmap.org/copyright' => 'OpenStreetMap contributors',
        'https://psa.gov.ph/classification/psgc' => 'Philippine Statistics Authority',
        'https://www.geoboundaries.org' => 'geoBoundaries',
    ] as $url => $name) {
        expect($html)->toMatch('~<a href="'.preg_quote($url, '~').'"[^>]*min-h-\[44px\][^>]*>'.preg_quote($name, '~').'</a>~');
    }
});

it('keeps the credit off the full-screen Discover feed, which has no footer', function () {
    $this->get('/discover')->assertOk()->assertDontSee('OpenStreetMap contributors');
});
