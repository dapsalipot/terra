<?php

/**
 * Builds resources/data/ph-provinces.json, the province outlines behind App\Support\Provinces.
 *
 * Run it by hand when the boundary data changes, then paste the VIEWBOX and CATALOG it prints into
 * that class:
 *
 *     php scripts/build-province-map.php <boundaries.geojson> resources/data/ph-provinces.json
 *
 * Source: geoBoundaries gbOpen PHL ADM2, simplified (NAMRIA, PSA and OCHA Philippines),
 * CC BY 3.0 IGO. It is not committed. It is a download, so it is only ever read as JSON, and only
 * checked names and numbers worked out from it reach the output.
 */
const HEIGHT = 900;
const MARGIN = 8;

// These two are in viewBox units.
const TOLERANCE = 0.4;      // how far a simplified outline may stray (Douglas-Peucker)
const SMALLEST_RING = 1.0;  // an island whose longer side is under this is left out

// Rings wholly west of this longitude are left out on purpose. There is one, an islet in the Kalayaan
// group at 114.3°E. It would be under a unit wide, yet a box that held it would be a quarter wider,
// drawing the whole country about a fifth smaller on a phone. SMALLEST_RING would drop it as things
// stand; leaving it out does not depend on that value.
const WEST_LIMIT = 116.5;

// Shapes in the data that are drawn under another name. Shapes that end up with one name are one entry.
const RENAMED = [
    'NCR, City of Manila, First District' => 'Metro Manila',
    'NCR, Second District' => 'Metro Manila',
    'NCR, Third District' => 'Metro Manila',
    'NCR, Fourth District' => 'Metro Manila',
    'City of Isabela' => 'Basilan',
    'Cotabato City' => 'Maguindanao',
    'Compostela Valley' => 'Davao de Oro', // its name since 2019
];

function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

/** [left, top, right, bottom] of the rings. */
function bounds(array $rings): array
{
    $points = array_merge(...$rings);
    [$x, $y] = [array_column($points, 0), array_column($points, 1)];

    return [min($x), min($y), max($x), max($y)];
}

/** The area inside a ring (shoelace). */
function area(array $ring): float
{
    $sum = 0.0;
    foreach ($ring as $i => [$x, $y]) {
        [$nextX, $nextY] = $ring[($i + 1) % count($ring)];
        $sum += $x * $nextY - $nextX * $y;
    }

    return abs($sum) / 2;
}

/** The distance from point $p to the segment from $a to $b, which may be a single point. */
function distance(array $p, array $a, array $b): float
{
    [$dx, $dy] = [$b[0] - $a[0], $b[1] - $a[1]];
    $length = $dx * $dx + $dy * $dy;
    $along = $length > 0 ? max(0, min(1, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $length)) : 0;

    return hypot($p[0] - $a[0] - $along * $dx, $p[1] - $a[1] - $along * $dy);
}

/** Douglas-Peucker: the ends of the line, and every point needed to stay within $tolerance of it. */
function simplify(array $line, float $tolerance): array
{
    $last = count($line) - 1;
    $keep = [0 => true, $last => true];
    $spans = [[0, $last]];

    while ($spans) {
        [$from, $to] = array_pop($spans);
        [$farthest, $most] = [null, $tolerance];

        for ($i = $from + 1; $i < $to; $i++) {
            $off = distance($line[$i], $line[$from], $line[$to]);
            if ($off > $most) {
                [$farthest, $most] = [$i, $off];
            }
        }

        if ($farthest !== null) {
            $keep[$farthest] = true;
            array_push($spans, [$from, $farthest], [$farthest, $to]);
        }
    }

    ksort($keep);

    return array_values(array_intersect_key($line, $keep));
}

/** A ring as "x y" strings to one decimal, without the repeats rounding makes or the closing point (Z draws it). */
function rounded(array $ring): array
{
    $points = [];
    foreach ($ring as [$x, $y]) {
        $point = round($x, 1).' '.round($y, 1);
        if ($point !== end($points)) {
            $points[] = $point;
        }
    }

    if (count($points) > 1 && end($points) === $points[0]) {
        array_pop($points);
    }

    return $points;
}

if ($argc !== 3) {
    fail('Usage: php scripts/build-province-map.php <boundaries.geojson> <out.json>');
}
[, $source, $target] = $argv;

$data = json_decode(file_get_contents($source), true, 512, JSON_THROW_ON_ERROR);

// Entry name => its outer rings, each a list of [longitude, latitude].
$provinces = [];
$read = ['shapes' => 0, 'rings' => 0, 'points' => 0, 'holes' => 0, 'west' => 0];

foreach ($data['features'] as $feature) {
    $name = $feature['properties']['shapeName'];
    $name = RENAMED[$name] ?? $name;
    // The name goes into a PHP constant and onto the page, so only plain words get through.
    if (! preg_match('/^[A-Za-z]+(?:[ -][A-Za-z]+)*$/D', $name)) {
        fail('Unexpected province name: '.var_export($name, true));
    }

    ['type' => $type, 'coordinates' => $coordinates] = $feature['geometry'];
    $polygons = match ($type) {
        'Polygon' => [$coordinates],
        'MultiPolygon' => $coordinates,
        default => fail("Unexpected geometry for {$name}."),
    };

    $read['shapes']++;
    foreach ($polygons as $polygon) {
        // Only the outer ring is drawn: inner rings (holes) are counted and left out.
        $ring = array_map(fn (array $point) => [(float) $point[0], (float) $point[1]], $polygon[0]);
        $read['rings']++;
        $read['points'] += count($ring);
        $read['holes'] += count($polygon) - 1;

        if (max(array_column($ring, 0)) < WEST_LIMIT) {
            $read['west']++;
        } else {
            $provinces[$name][] = $ring;
        }
    }
}

// Equirectangular: longitude narrowed by the cosine of the middle latitude, and y running south.
[, $south, , $north] = bounds(array_merge(...array_values($provinces)));
$narrowing = cos(deg2rad(($south + $north) / 2));
$provinces = array_map(
    fn (array $rings) => array_map(
        fn (array $ring) => array_map(fn (array $point) => [$point[0] * $narrowing, -$point[1]], $ring),
        $rings,
    ),
    $provinces,
);

// Drop the islands too small to see at the size the country will be drawn, never a province's largest.
[, $top, , $bottom] = bounds(array_merge(...array_values($provinces)));
$scale = (HEIGHT - 2 * MARGIN) / ($bottom - $top);
$tooSmall = 0;

foreach ($provinces as $name => $rings) {
    usort($rings, fn (array $a, array $b) => area($b) <=> area($a)); // the largest first
    $provinces[$name] = array_values(array_filter($rings, function (array $ring, int $i) use ($scale) {
        [$left, $top, $right, $bottom] = bounds([$ring]);

        return $i === 0 || max($right - $left, $bottom - $top) * $scale >= SMALLEST_RING;
    }, ARRAY_FILTER_USE_BOTH));
    $tooSmall += count($rings) - count($provinces[$name]);
}

// Fit the viewBox to what is left: as tall as HEIGHT, as wide as the country needs.
[$left, $top, $right, $bottom] = bounds(array_merge(...array_values($provinces)));
$scale = (HEIGHT - 2 * MARGIN) / ($bottom - $top);
$width = (int) ceil(($right - $left) * $scale) + 2 * MARGIN;
$offset = ($width - ($right - $left) * $scale) / 2;

$entries = [];
$wrote = ['rings' => 0, 'points' => 0, 'unsimplified' => 0];

foreach ($provinces as $name => $rings) {
    $d = '';
    foreach ($rings as $ring) {
        $placed = array_map(
            fn (array $point) => [$offset + ($point[0] - $left) * $scale, MARGIN + ($point[1] - $top) * $scale],
            $ring,
        );
        $points = rounded(simplify($placed, TOLERANCE));
        if (count($points) < 3) {
            $points = rounded($placed); // simplifying left only a line, so this one is drawn point for point
            $wrote['unsimplified']++;
        }

        $d .= 'M'.implode(' ', $points).'Z';
        $wrote['rings']++;
        $wrote['points'] += count($points);
    }

    $entries[] = ['key' => str_replace(' ', '-', strtolower($name)), 'name' => $name, 'd' => $d];
}

usort($entries, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

// One province to a line, so a rebuild reads as a diff.
$lines = array_map(fn (array $entry) => json_encode($entry, JSON_THROW_ON_ERROR), $entries);
$bytes = file_put_contents($target, "[\n".implode(",\n", $lines)."\n]\n");
if ($bytes === false) {
    fail("Could not write {$target}.");
}

printf("read:     %d shapes, %d outer rings, %d points, %d inner rings (not drawn)\n", $read['shapes'], $read['rings'], $read['points'], $read['holes']);
printf("left out: %d ring(s) wholly west of %sE and %d under %s unit\n", $read['west'], WEST_LIMIT, $tooSmall, SMALLEST_RING);
printf("wrote:    %d entries, %d rings (%d unsimplified), %d points, %d bytes, tolerance %s\n\n", count($entries), $wrote['rings'], $wrote['unsimplified'], $wrote['points'], $bytes, TOLERANCE);

echo "    public const VIEWBOX = '0 0 {$width} ".HEIGHT."';\n\n    public const CATALOG = [\n";
foreach ($entries as $entry) {
    echo "        '{$entry['key']}' => '{$entry['name']}',\n";
}
echo "    ];\n";
