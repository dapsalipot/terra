<?php

use App\Support\Provinces;

it('ships boundary data whose keys are exactly the catalogue', function () {
    expect(collect(Provinces::paths())->pluck('key')->sort()->values()->all())
        ->toBe(collect(Provinces::keys())->sort()->values()->all());
});

it('keeps the shipped map small and every path real', function () {
    expect(filesize(resource_path('data/ph-provinces.json')))->toBeLessThan(300 * 1024);
    foreach (Provinces::paths() as $p) {
        expect($p['d'])->toStartWith('M')->and($p['name'])->not->toBe('');
    }
});

it('draws the eighty one provinces and metro manila', function () {
    expect(Provinces::keys())->toHaveCount(82)
        ->toContain('metro-manila', 'davao-de-oro', 'benguet', 'palawan', 'surigao-del-norte')
        ->not->toContain('city-of-isabela', 'cotabato-city', 'compostela-valley');
});

it('names provinces from their key', function () {
    expect(Provinces::label('palawan'))->toBe('Palawan')->and(Provinces::label('nope'))->toBeNull();
});

it('draws closed outlines that fill the viewBox it declares', function () {
    $paths = collect(Provinces::paths())->pluck('d');

    // Rings of three or more x y pairs and nothing else: the string goes into the page's SVG as it is.
    $n = '\d+(?:\.\d)?';
    $paths->each(fn (string $d) => expect($d)->toMatch("/^(?:M{$n} {$n}(?: {$n} {$n}){2,}+Z)++$/"));

    preg_match_all('/([\d.]+) ([\d.]+)/', $paths->implode(' '), $points);
    [$x, $y] = [array_map('floatval', $points[1]), array_map('floatval', $points[2])];
    [, , $width, $height] = array_map('intval', explode(' ', Provinces::VIEWBOX));

    // Nothing outside the box (clipped) and no edge far from it (a box left over from another build).
    expect(min($x))->toBeBetween(0, 20)->and(max($x))->toBeBetween($width - 20, $width)
        ->and(min($y))->toBeBetween(0, 20)->and(max($y))->toBeBetween($height - 20, $height);
});
