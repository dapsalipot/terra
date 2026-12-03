<?php

use Illuminate\Support\Facades\File;

/*
 * Tailwind makes a colour's opacity class (`bg-moss/12`) only for a step it knows: its own scale in fives, plus any the
 * config adds under `opacity`. For any other step it makes nothing and says nothing, so the tint, the hairline or the
 * active-menu highlight the markup names is just not there. This fails on a class whose step does not exist.
 */

/** The steps Tailwind will make a colour class for: its scale in fives, and the ones tailwind.config.js adds. */
function tailwindOpacitySteps(): array
{
    $config = file_get_contents(base_path('tailwind.config.js'));
    preg_match('/opacity:\s*\{([^}]*)\}/', $config, $block);
    preg_match_all('/(\d+)\s*:/', $block[1] ?? '', $added);

    return [...range(0, 100, 5), ...array_map('intval', $added[1])];
}

/** The colour names tailwind.config.js defines, and the two Tailwind always has. */
function tailwindColourNames(): array
{
    $config = file_get_contents(base_path('tailwind.config.js'));
    preg_match('/colors:\s*\{(.*?)\n\s*\},/s', $config, $block);
    preg_match_all("/'?([a-z][a-z-]*)'?\s*:\s*'#/", $block[1] ?? '', $names);

    return [...$names[1], 'white', 'black'];
}

it('reads the palette and the added steps out of the config', function () {
    // a guard that finds no colours would pass on everything
    expect(tailwindColourNames())->toContain('moss', 'ink', 'terra-deep')
        ->and(tailwindOpacitySteps())->toContain(10, 65, 100);
});

it('has no colour opacity class whose step Tailwind would not make', function () {
    $steps = tailwindOpacitySteps();
    $colours = implode('|', array_map(fn ($name) => preg_quote($name, '#'), tailwindColourNames()));
    $utilities = 'bg|text|border|divide|ring|from|to|via|fill|stroke|outline|shadow|placeholder|decoration|accent|caret';
    $class = '#(?<![\w./\[-])((?:[a-z0-9-]+:)*)('.$utilities.')-('.$colours.')/(\d+)(?![\d.\]%])#';

    $dead = [];

    foreach ([...File::allFiles(resource_path('views')), ...File::allFiles(app_path('Livewire'))] as $file) {
        foreach (preg_split('/\R/', $file->getContents()) as $number => $line) {
            preg_match_all($class, $line, $found, PREG_SET_ORDER);

            foreach ($found as $match) {
                if (! in_array((int) $match[4], $steps, true)) {
                    $dead[] = $file->getRelativePathname().':'.($number + 1).' '.$match[0];
                }
            }
        }
    }

    expect($dead)->toBe([]);
});
