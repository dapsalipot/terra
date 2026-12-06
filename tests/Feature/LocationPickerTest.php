<?php

use Illuminate\Support\ViewErrorBag;

// The page's middleware shares $errors with every view; outside a request the picker would find none.
beforeEach(fn () => view()->share('errors', new ViewErrorBag));

it('clears the town in the browser with no request of its own, at a numbered path', function () {
    $town = townIn('benguet', 'Kabayan');

    $html = (string) $this->blade(
        '<x-location-picker province-path="meetups.0.province" municipality-path="meetups.0.municipality_id" province="benguet" :municipality="$id" :towns="$towns" dusk="spot-0" />',
        ['id' => $town->id, 'towns' => collect([$town])],
    );

    expect($html)->toContain(
        'wire:model.live="meetups.0.province"',
        "x-on:change=\"\$wire.\$set('meetups.0.municipality_id', '', false)\"",
        'wire:model="meetups.0.municipality_id"',
        'dusk="spot-0-province"',
        'dusk="spot-0-municipality"',
    )->and($html)->toContain('<option value="'.$town->id.'" selected>Kabayan</option>');
});

it('clears a plain key the same way', function () {
    $html = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" dusk="x" />');

    expect($html)->toContain("x-on:change=\"\$wire.\$set('municipality_id', '', false)\"");
});

it('sends the town with the next request, unless the page asks for it as it is picked', function () {
    $held = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" dusk="x" />');
    $live = (string) $this->blade('<x-location-picker province-path="province" municipality-path="municipality_id" :live="true" dusk="x" />');

    expect($held)->toContain('wire:model="municipality_id"')->and($held)->not->toContain('wire:model.live="municipality_id"')
        ->and($live)->toContain('wire:model.live="municipality_id"');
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
