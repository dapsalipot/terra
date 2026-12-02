<?php

use App\Livewire\Joiner\Dashboard;
use App\Livewire\Joiner\Map;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\Handles;
use App\Support\Provinces;
use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Livewire\invade;

function mapTraveler(): User
{
    return User::factory()->create(['role' => 'joiner']);
}

/** A confirmed booking of `$traveler`'s for a new trip in `$province`, on a departure that left `$daysAgo` days ago. */
function mapTrip(User $traveler, string $province, string $title = 'Weekend Away', int $daysAgo = 7): Reservation
{
    $trip = Trip::factory()->create(['title' => $title, 'place_id' => Place::factory()->inProvince($province)]);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->subDays($daysAgo)]);

    return Reservation::factory()->confirmed()->create([
        'trip_departure_id' => $departure->id,
        'joiner_id' => $traveler->id,
    ]);
}

function mapDom(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="utf-8">'.$html, LIBXML_NOERROR);

    return new DOMXPath($document);
}

/** The text of the first element that matches, as it reads: runs of space as one. */
function mapText(string $html, string $query): ?string
{
    $node = mapDom($html)->query($query)->item(0);

    return $node ? trim(preg_replace('/\s+/', ' ', $node->textContent)) : null;
}

/** @return array<string, DOMElement> the map's province controls, by key */
function mapControls(string $html): array
{
    $controls = [];
    foreach (mapDom($html)->query('//path[@data-province]') as $path) {
        $controls[$path->getAttribute('data-province')] = $path;
    }

    return $controls;
}

/** @return list<list<array{float, float}>> the rings of an outline */
function mapRings(string $d): array
{
    return array_map(
        fn (string $ring) => array_chunk(array_map('floatval', explode(' ', substr($ring, 1))), 2),
        explode('Z', rtrim($d, 'Z')),
    );
}

/** Whether a ring comes into the box [left, top, right, bottom], or has the whole box inside it. */
function mapRingTouches(array $ring, array $box): bool
{
    [$left, $top, $right, $bottom] = $box;
    [$midX, $midY] = [($left + $right) / 2, ($top + $bottom) / 2];
    $around = false;

    foreach ($ring as $i => [$x1, $y1]) {
        [$x2, $y2] = $ring[($i + 1) % count($ring)];

        // Liang-Barsky: clip the edge to the box and see whether any of it is left.
        [$from, $to] = [0.0, 1.0];
        foreach ([[$x1 - $x2, $x1 - $left], [$x2 - $x1, $right - $x1], [$y1 - $y2, $y1 - $top], [$y2 - $y1, $bottom - $y1]] as [$p, $q]) {
            if ($p == 0) {
                $from = $q < 0 ? 2.0 : $from;
            } elseif ($p < 0) {
                $from = max($from, $q / $p);
            } else {
                $to = min($to, $q / $p);
            }
        }
        if ($from <= $to) {
            return true;
        }

        // Even-odd count of the edges to the right of the middle, for a box that no edge enters.
        if (($y1 > $midY) !== ($y2 > $midY) && $midX < $x1 + ($midY - $y1) / ($y2 - $y1) * ($x2 - $x1)) {
            $around = ! $around;
        }
    }

    return $around;
}

it('shows a traveler their filled provinces and the count', function () {
    $traveler = mapTraveler();
    mapTrip($traveler, 'benguet');
    mapTrip($traveler, 'palawan');

    $this->actingAs($traveler)->get(route('my.map'))->assertOk()
        ->assertSee('<title>joinr.ph · Your Philippines</title>', false)
        ->assertSeeText('2 of '.count(Provinces::keys()).' provinces')
        ->assertSeeTextInOrder(['Not visited', '1 trip', '5 or more trips'])
        ->assertSee('data-province="palawan"', false)->assertSee('is-visited', false)
        ->assertDontSeeText('Book your first trip');
});

it('draws every province and marks only the visited ones', function () {
    $traveler = mapTraveler();
    mapTrip($traveler, 'benguet');
    mapTrip($traveler, 'palawan');

    $html = Livewire::actingAs($traveler)->test(Map::class)->html();
    $controls = mapControls($html);
    $visited = array_filter($controls, fn (DOMElement $path) => str_contains($path->getAttribute('class'), 'is-visited'));

    expect(mapDom($html)->query('//path[@data-province]')->length)->toBe(count(Provinces::keys()))
        ->and(array_keys($controls))->toEqualCanonicalizing(Provinces::keys())
        ->and(array_keys($visited))->toEqualCanonicalizing(['benguet', 'palawan']);
});

it('names each province with its count and deepens its fill with every trip, up to five', function (int $trips, string $class, string $name) {
    $counts = $trips ? ['abra' => $trips] : [];
    $abra = mapControls(Blade::render('<x-province-map :counts="$counts" />', ['counts' => $counts]))['abra'];

    expect($abra->getAttribute('class'))->toBe($class)
        ->and($abra->getAttribute('aria-label'))->toBe($name);
})->with([
    'none' => [0, 'province', 'Abra, not visited'],
    'one' => [1, 'province is-visited level-1', 'Abra, 1 trip'],
    'two' => [2, 'province is-visited level-2', 'Abra, 2 trips'],
    'three' => [3, 'province is-visited level-3', 'Abra, 3 trips'],
    'four' => [4, 'province is-visited level-4', 'Abra, 4 trips'],
    'five' => [5, 'province is-visited level-5', 'Abra, 5 trips'],
    'many' => [11, 'province is-visited level-5', 'Abra, 11 trips'],
]);

it('shades the home map from the same five colours, deeper with every trip', function () {
    $traveler = mapTraveler();
    $traveler->turnPremiumOn(); // so that every trip counts
    foreach (['palawan' => 5, 'benguet' => 3, 'cebu' => 1] as $province => $trips) {
        foreach (range(1, $trips) as $i) {
            mapTrip($traveler, $province, "{$province} {$i}", daysAgo: 10 + $i);
        }
    }

    $home = mapDom($this->actingAs($traveler)->get(route('home'))->getContent());
    $outlines = array_column(Provinces::paths(), 'd', 'key');
    $fills = [];
    foreach ($home->query('//section[@dusk="home-map"]//path') as $path) {
        $fills[array_search($path->getAttribute('d'), $outlines, true)] = $path->getAttribute('style');
    }

    expect($fills['palawan'])->toBe('fill: var(--map-5)')
        ->and($fills['benguet'])->toBe('fill: var(--map-3)')
        ->and($fills['cebu'])->toBe('fill: var(--map-1)')
        ->and($fills['abra'])->toBe('fill: var(--map-empty)');
});

it('makes every province, and nothing else in the map, a button the keyboard reaches', function () {
    $html = Blade::render('<x-province-map :counts="[]" />');

    foreach (mapControls($html) as $key => $path) {
        expect([$path->getAttribute('role'), $path->getAttribute('tabindex'), $path->getAttribute('dusk')])
            ->toBe(['button', '0', "province-{$key}"]);
    }

    expect(mapDom($html)->query('//svg//*[@tabindex]')->length)->toBe(count(Provinces::keys()));
});

it('marks the selected province, and only it, as current', function () {
    $current = fn (string $html) => array_keys(array_filter(
        mapControls($html),
        fn (DOMElement $path) => $path->getAttribute('aria-current') === 'true',
    ));

    expect($current(Blade::render('<x-province-map :counts="[]" selected="palawan" />')))->toBe(['palawan'])
        ->and($current(Blade::render('<x-province-map :counts="[]" />')))->toBe([]);
});

it('opens a panel with the trips for a visited province and an Explore link for an empty one', function () {
    $traveler = mapTraveler();
    // A host's title is shown as typed, never as markup.
    $later = mapTrip($traveler, 'palawan', 'Coron <b>Island</b> Hop', daysAgo: 3);
    $sooner = mapTrip($traveler, 'palawan', 'El Nido Lagoons', daysAgo: 30);
    mapTrip($traveler, 'benguet', 'Pulag Sunrise');
    mapTrip(mapTraveler(), 'palawan', 'Another Traveler Kayaks');

    $panel = fn (Testable $page) => mapText($page->html(), '//*[@dusk="map-panel"]');
    $date = fn (Reservation $reservation) => $reservation->departure->starts_at->format('D j M Y');
    $page = Livewire::actingAs($traveler)->test(Map::class)->assertDontSee('El Nido Lagoons');

    $page->call('select', 'palawan')
        ->assertSee(route('reservations.show', ['token' => $sooner->public_token]), false)
        ->assertSee(route('reservations.show', ['token' => $later->public_token]), false)
        ->assertDontSee('Another Traveler Kayaks')
        ->assertDontSee('<b>Island</b>', false)
        ->assertDontSee(route('trips.index', ['province' => 'palawan']), false);
    expect($panel($page))->toBe("Palawan 2 trips El Nido Lagoons {$date($sooner)} Coron <b>Island</b> Hop {$date($later)}");

    $page->call('select', 'benguet')->assertDontSee('El Nido Lagoons');
    expect($panel($page))->toStartWith('Benguet 1 trip Pulag Sunrise');

    $page->call('select', 'batanes')->assertDontSee('Pulag Sunrise')
        ->assertSee(route('trips.index', ['province' => 'batanes']), false);
    expect($panel($page))->toBe('Batanes Not visited yet See trips in Batanes');
});

it('ignores a province key it does not know', function () {
    $page = Livewire::actingAs(mapTraveler())->test(Map::class)
        ->call('select', 'atlantis')->assertSet('selected', null)
        ->call('select', 'palawan')->call('select', 'atlantis')->assertSet('selected', 'palawan')
        ->call('select', null)->assertSet('selected', null);

    // select() is the only way in: the browser cannot write the property behind its back.
    expect(fn () => $page->set('selected', 'atlantis'))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('sends the outlines once, not again with each province picked', function () {
    $traveler = mapTraveler();
    mapTrip($traveler, 'palawan');
    $starts = array_map(fn (array $province) => substr($province['d'], 0, 40), Provinces::paths());
    $carried = fn (string $body) => count(array_filter($starts, fn (string $start) => str_contains($body, $start)));

    $page = Livewire::actingAs($traveler)->test(Map::class);
    // The first paint carries every one of them, so finding none later means something.
    expect($carried($page->html()))->toBe(count($starts));

    foreach (['palawan', 'batanes', null] as $key) {
        $body = invade($page->call('select', $key))->lastState->getResponse()->getContent();

        expect($carried($body))->toBe(0)
            ->and($body)->toContain('province-list') // and this is the response with the page in it
            ->and(strlen($body))->toBeLessThan(96 * 1024); // the outlines alone are 116 KB; the page itself is about 64 KB
    }
});

it('mirrors the map with a list, visited provinces first', function () {
    $traveler = mapTraveler();
    mapTrip($traveler, 'palawan');
    mapTrip($traveler, 'palawan');
    mapTrip($traveler, 'benguet');

    $html = Livewire::actingAs($traveler)->test(Map::class)->html();
    $items = [];
    foreach (mapDom($html)->query('//*[@id="province-list"]//li') as $item) {
        $items[$item->getAttribute('data-list-province')] = trim(preg_replace('/\s+/', ' ', $item->textContent));
    }

    $rest = array_values(array_diff(Provinces::keys(), ['benguet', 'palawan']));
    expect(array_keys($items))->toBe(['benguet', 'palawan', ...$rest])
        ->and($items['benguet'])->toBe('Benguet 1 trip')
        ->and($items['palawan'])->toBe('Palawan 2 trips')
        ->and($items['batanes'])->toBe('Batanes Not visited')
        // A row's swatch is the step the map and the legend give that count.
        ->and(array_map(
            fn (string $key) => mapDom($html)->query("//li[@data-list-province='{$key}']//span[contains(@class, 'map-swatch')]")->item(0)->getAttribute('class'),
            ['benguet', 'palawan', 'batanes'],
        ))->toBe(['map-swatch level-1', 'map-swatch level-2', 'map-swatch level-0'])
        // Each row opens the panel its province does, which is how one too small to tap is reached.
        ->and(mapDom($html)->query('//li[@data-list-province="batanes"]/button')->item(0)?->getAttribute('x-on:click'))
        ->toBe("open('batanes', \$el)");
});

it('lets a keyboard skip past the map to the list', function () {
    $html = Livewire::actingAs(mapTraveler())->test(Map::class)
        ->assertSeeHtmlInOrder(['href="#province-list"', 'data-province="abra"', 'id="province-list"'])
        ->html();
    $skip = mapDom($html)->query('//a[@href="#province-list"]')->item(0);

    expect(trim($skip->textContent))->toBe('Skip to the list of provinces')
        // Out of sight until the keyboard is on it.
        ->and($skip->getAttribute('class'))->toContain('sr-only', 'focus:not-sr-only')
        // And the list can take the focus it is sent.
        ->and(mapDom($html)->query('//*[@id="province-list"]')->item(0)->getAttribute('tabindex'))->toBe('-1');
});

it('listens for Escape to clear the selection', function () {
    // What the key then does is the browser's to show; select(null) is covered above.
    Livewire::actingAs(mapTraveler())->test(Map::class)
        ->assertSeeHtml('x-on:keydown.escape.window="close()"');
});

it('shows the empty state to a traveler with no finished trips', function () {
    $new = mapTraveler();
    mapTrip($new, 'palawan', daysAgo: -10); // booked but not gone yet, so nothing is filled in

    $page = $this->actingAs($new)->get(route('my.map'))->assertOk()
        ->assertSeeText('Book your first trip to start filling it in')
        ->assertSeeText('0 of '.count(Provinces::keys()).' provinces')
        ->assertSee(route('trips.index'), false)
        ->assertDontSee('is-visited', false);

    $explore = mapDom($page->getContent())->query('//a[@dusk="map-explore"]')->item(0);
    expect($explore?->getAttribute('href'))->toBe(route('trips.index'));
});

it('sends guests to log in and hosts to their dashboard', function () {
    $this->get(route('my.map'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create(['role' => 'host']))
        ->get(route('my.map'))->assertRedirect(route('host.dashboard'));
});

it('credits the boundary data and reserves the route name', function () {
    $page = $this->actingAs(mapTraveler())->get(route('my.map'))
        ->assertSeeText('Boundaries: NAMRIA, PSA and OCHA Philippines via geoBoundaries, simplified for this map. CC BY 3.0 IGO');

    $licence = mapDom($page->getContent())->query('//a[@href="https://creativecommons.org/licenses/by/3.0/igo/"]')->item(0);
    expect(trim($licence?->textContent ?? ''))->toBe('CC BY 3.0 IGO')
        ->and(Handles::RESERVED)->toContain('my-map');
});

it('keeps the Trips tab lit on the map', function () {
    $page = $this->actingAs(mapTraveler())->get(route('my.map'));
    $tab = mapDom($page->getContent())->query('//a[@dusk="tab-trips"]')->item(0);

    expect($tab?->getAttribute('aria-current'))->toBe('page')
        ->and($tab->getAttribute('class'))->toContain('is-active');
});

it('opens from My trips, on a button that counts the provinces', function () {
    $traveler = mapTraveler();
    $dashboard = fn () => Livewire::actingAs($traveler)->test(Dashboard::class)->html();
    $total = count(Provinces::keys());

    expect(mapText($dashboard(), '//a[@dusk="my-map"]'))->toBe("Your Philippines 0 of {$total} provinces");

    mapTrip($traveler, 'palawan');
    $html = $dashboard();

    expect(mapText($html, '//a[@dusk="my-map"]'))->toBe("Your Philippines 1 of {$total} provinces")
        ->and(mapDom($html)->query('//a[@dusk="my-map"]')->item(0)->getAttribute('href'))->toBe(route('my.map'));
});

it('shows Pag-asa as an inset that is part of Palawan', function () {
    $html = Blade::render('<x-province-map :counts="$counts" />', ['counts' => ['palawan' => 2]]);
    $controls = mapControls($html);
    $outlines = array_column(Provinces::paths(), 'd', 'key');

    // Every province is drawn from the data as it stands, but Palawan, which gets one island more.
    foreach ($controls as $key => $path) {
        if ($key !== 'palawan') {
            expect($path->getAttribute('d'))->toBe($outlines[$key]);
        }
    }
    $palawan = $controls['palawan']->getAttribute('d');
    expect($palawan)->toStartWith($outlines['palawan'].'M')
        // So the dot takes Palawan's fill, focus ring and click, and is no tab stop of its own.
        ->and($controls['palawan']->getAttribute('class'))->toBe('province is-visited level-2')
        ->and(mapText($html, '//*[@data-inset-of="palawan"]'))->toBe('Pag-asa, Kalayaan')
        ->and(mapDom($html)->query('//*[@data-inset-of="palawan"]/descendant-or-self::*[@tabindex]')->length)->toBe(0)
        // A screen reader hears the label on the control it belongs to.
        ->and(mapText($html, "//*[@id='{$controls['palawan']->getAttribute('aria-describedby')}']"))->toBe('Pag-asa, Kalayaan');

    // The island added is a small circle, and it is inside the inset's frame.
    expect(substr($palawan, strlen($outlines['palawan'])))->toMatch('/^M[\d.]+ [\d.]+a/');
    preg_match('/^M([\d.]+) ([\d.]+)a([\d.]+)/', substr($palawan, strlen($outlines['palawan'])), $dot);
    $frame = mapDom($html)->query('//*[@data-inset-of="palawan"]//rect')->item(0);

    expect($dot[1] + $dot[3])->toBeBetween((float) $frame->getAttribute('x'), $frame->getAttribute('x') + $frame->getAttribute('width'))
        ->and((float) $dot[2])->toBeBetween((float) $frame->getAttribute('y'), $frame->getAttribute('y') + $frame->getAttribute('height'));
});

it('keeps the Pag-asa inset in open sea west of northern Palawan', function () {
    $frame = mapDom(Blade::render('<x-province-map :counts="[]" />'))->query('//*[@data-inset-of="palawan"]//rect')->item(0);
    [$left, $top] = [(float) $frame->getAttribute('x'), (float) $frame->getAttribute('y')];
    [$right, $bottom] = [$left + $frame->getAttribute('width'), $top + $frame->getAttribute('height')];
    [, , $width, $height] = array_map('intval', explode(' ', Provinces::VIEWBOX));

    expect($left)->toBeGreaterThan(0)->and($right)->toBeLessThan($width)
        ->and($top)->toBeGreaterThan(0)->and($bottom)->toBeLessThan($height);

    $touching = fn (array $box) => collect(Provinces::paths())
        ->filter(fn (array $province) => collect(mapRings($province['d']))->contains(fn (array $ring) => mapRingTouches($ring, $box)))
        ->pluck('key')->values()->all();

    // No outline comes within 2 units of the frame.
    expect($touching([$left - 2, $top - 2, $right + 2, $bottom + 2]))->toBe([])
        // The same check does see land, even a box inside Bukidnon that no edge passes through.
        ->and($touching([430, 710, 432, 712]))->toBe(['bukidnon'])
        // Carried east, the first land the frame meets is Palawan.
        ->and($touching([$right, $top, $right + 40, $bottom]))->toBe(['palawan']);
});
