<?php

use Illuminate\Support\ViewErrorBag;

// The page's middleware shares $errors with every view; outside a request the picker would find none.
beforeEach(fn () => view()->share('errors', new ViewErrorBag));

it('clears the town in the browser, writing a numbered key the way Alpine reads it', function () {
    $town = townIn('benguet', 'Kabayan');

    $html = (string) $this->blade(
        '<x-location-picker province-path="meetups.0.province" municipality-path="meetups.0.municipality_id" province="benguet" :municipality="$id" :towns="$towns" dusk="spot-0" />',
        ['id' => $town->id, 'towns' => collect([$town])],
    );

    expect($html)->toContain(
        'wire:model.live="meetups.0.province"',
        "x-on:change=\"\$wire.meetups[0].municipality_id = ''\"",
        'wire:model="meetups.0.municipality_id"',
        'dusk="spot-0-province"',
        'dusk="spot-0-municipality"',
    )->and($html)->toContain('<option value="'.$town->id.'" selected>Kabayan</option>');
});

it('clears a plain key as it is', function () {
    $html = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" dusk="x" />');

    expect($html)->toContain("x-on:change=\"\$wire.municipality_id = ''\"");
});

it('keeps the town list shut until a province is picked', function () {
    $closed = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" dusk="x" />');
    $open = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" province="benguet" dusk="x" />');

    expect($closed)->toMatch('/<select[^>]*dusk="x-municipality"[^>]*disabled/')->and($closed)->toContain('Pick a province first')
        ->and($open)->not->toMatch('/<select[^>]*dusk="x-municipality"[^>]*disabled/')->and($open)->toContain('Pick a city or municipality');
});

it('shows each select its own error, under it', function () {
    $this->withViewErrors(['municipality_id' => 'Pick the city or municipality it is in.']);

    $html = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" dusk="x" />');

    expect(substr_count($html, 'role="alert"'))->toBe(1)
        ->and(strpos($html, 'Pick the city or municipality it is in.'))->toBeGreaterThan(strpos($html, 'dusk="x-municipality"'));
});
