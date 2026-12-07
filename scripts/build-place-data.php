<?php

/**
 * Builds the two files `php artisan places:import` loads, in resources/data/places/:
 *
 *   municipalities.json  every city and municipality of the Philippine Standard Geographic Code
 *   places.json          the named peaks, volcanoes, beaches, islands, waterfalls, caves, lakes and notable attractions of
 *                        OpenStreetMap, each filed under the town it lies in
 *
 * Run it by hand when the sources change (the README beside the data says where to get them):
 *
 *     php -d memory_limit=1G scripts/build-place-data.php <psgc-cities-municipalities.json> <psgc-provinces.json> \
 *         <adm3-simplified.geojson> <adm2-simplified.geojson> <osm.json or a folder of them> resources/data/places
 *
 * The OpenStreetMap downloads are one per query in scripts/place-data/ (a folder of them is read together, a point two of
 * them hold once).
 *
 * The downloads are not committed. They are downloads, so they are only ever read as JSON, and only checked
 * names and numbers worked out from them reach the output. The script makes no network call.
 *
 * How a point finds its town: the geoBoundaries ADM3 shapes (municipalities, 2020) are matched to the PSGC rows by
 * name, and by province where a name is shared, the province coming from the ADM2 shapes the province map was
 * built from. A point inside a shape takes that shape's town; one outside every shape (a beach, the shapes are
 * simplified and cut the shore) takes the nearest shape within 3 km; anything farther is left out and printed.
 */

use App\Support\PlaceNames;
use App\Support\Provinces;

require __DIR__.'/../vendor/autoload.php';

// ADM2 shapes that are drawn under another name: the same table as scripts/build-province-map.php.
const RENAMED = [
    'NCR, City of Manila, First District' => 'Metro Manila',
    'NCR, Second District' => 'Metro Manila',
    'NCR, Third District' => 'Metro Manila',
    'NCR, Fourth District' => 'Metro Manila',
    'City of Isabela' => 'Basilan',
    'Cotabato City' => 'Maguindanao',
    'Compostela Valley' => 'Davao de Oro', // its name since 2019
];

// A shape that shares no name with any PSGC row, or whose name several rows share and no province settles:
// shape name => the PSGC code of the town it is part of.
const SHAPE_TO_CODE = [
    'Bumbaran' => '153637000',               // Amai Manabilang in the code list, Bumbaran before
    'Ozamis City' => '104210000',            // City of Ozamiz
    'Pinamungahan' => '072237000',           // Pinamungajan
    'Pres. Carlos P. Garcia' => '071235000', // President Carlos P. Garcia
];

const MANILA_ADM2 = 'NCR, City of Manila, First District'; // every shape inside it is a district of Manila
const METRO_MANILA_REGION = '130000000';
const NEAREST_KM = 3.0;
const LONGEST_NAME = 80;
const HIGHEST_M = 3000;

function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

function readJson(string $path): array
{
    $text = @file_get_contents($path);
    if ($text === false) {
        fail("Cannot read {$path}.");
    }

    try {
        return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        fail("{$path} is not JSON: {$e->getMessage()}");
    }
}

/**
 * The elements of an Overpass download, or of every .json file in a folder of them. A point that two files hold (a
 * waterfall that is also an attraction) is read once.
 *
 * @return list<array<string, mixed>>
 */
function readElements(string $path): array
{
    $files = is_dir($path) ? (glob(rtrim($path, '/').'/*.json') ?: []) : [$path];
    sort($files);
    $elements = [];

    foreach ($files as $file) {
        $data = readJson($file);

        if (! isset($data['elements']) || ! is_array($data['elements'])) {
            fail("{$file} has no elements.");
        }

        foreach ($data['elements'] as $element) {
            $elements["{$element['type']}/{$element['id']}"] ??= $element;
        }
    }

    if ($elements === []) {
        fail("No OpenStreetMap elements in {$path}.");
    }

    return array_values($elements);
}

/**
 * The kind of place an OpenStreetMap element is, or null when it is none we keep.
 *
 * Mount Apo, Mayon, Pinatubo and Taal are volcanoes to OpenStreetMap, not peaks. Most of the islets came in from a US
 * government gazetteer and are a name and a rock, so an islet is kept only with a Wikipedia article or a tourism tag. Of the
 * attractions only those with a Wikipedia or Wikidata entry are kept: the rest are shops, plazas and signboards.
 */
function categoryOf(array $tags): ?string
{
    return match (true) {
        in_array($tags['natural'] ?? null, ['peak', 'volcano'], true) => 'hike',
        ($tags['natural'] ?? null) === 'beach' => 'beach',
        ($tags['waterway'] ?? null) === 'waterfall' => 'waterfall',
        ($tags['natural'] ?? null) === 'cave_entrance' => 'cave',
        ($tags['natural'] ?? null) === 'water' && ($tags['water'] ?? null) === 'lake' => 'lake',
        ($tags['place'] ?? null) === 'island' => 'island',
        ($tags['place'] ?? null) === 'islet' => isset($tags['wikipedia']) || isset($tags['tourism']) ? 'island' : null,
        ($tags['tourism'] ?? null) === 'attraction' => isset($tags['wikipedia']) || isset($tags['wikidata']) ? 'landmark' : null,
        default => null,
    };
}

/** A name as the shapes and the PSGC both write it, folded to compare: no "City of", no "City", no brackets. */
function norm(string $name): string
{
    $name = mb_strtolower($name);
    $name = preg_replace('/\(.*?\)/u', '', $name);
    $name = preg_replace('/\b(?:city of|municipality of|province of)\b/u', '', $name);
    $name = preg_replace('/\bcity\b/u', '', $name);
    $name = preg_replace('/\bsta\.?\b/u', 'santa', $name);
    $name = preg_replace('/\bsto\.?\b/u', 'santo', $name);
    $name = str_replace('ñ', 'n', $name);

    return trim(preg_replace('/[^a-z0-9]+/', ' ', $name));
}

/** "City of Baguio" is written "Baguio City"; every other name stays as the PSGC has it. */
function displayName(string $name): string
{
    return preg_replace('/^City of (.+)$/u', '$1 City', $name);
}

/** @return list<list<list<array{0: float, 1: float}>>> polygons, each a list of rings (the outer one first) of [lon, lat] */
function polygonsOf(array $geometry, string $label): array
{
    return match ($geometry['type'] ?? null) {
        'Polygon' => [$geometry['coordinates']],
        'MultiPolygon' => $geometry['coordinates'],
        default => fail("Unexpected geometry for {$label}."),
    };
}

/** [west, south, east, north] of the outer rings. */
function boxOf(array $polygons): array
{
    $points = array_merge(...array_map(fn (array $polygon) => $polygon[0], $polygons));
    [$x, $y] = [array_column($points, 0), array_column($points, 1)];

    return [min($x), min($y), max($x), max($y)];
}

/** Ray casting. */
function inRing(array $point, array $ring): bool
{
    [$x, $y] = $point;
    $inside = false;

    for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
        [$xi, $yi] = $ring[$i];
        [$xj, $yj] = $ring[$j];

        if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi) {
            $inside = ! $inside;
        }
    }

    return $inside;
}

/** Inside an outer ring and in none of its holes. */
function inShape(array $point, array $polygons): bool
{
    foreach ($polygons as $polygon) {
        if (! inRing($point, $polygon[0])) {
            continue;
        }

        foreach (array_slice($polygon, 1) as $hole) {
            if (inRing($point, $hole)) {
                continue 2;
            }
        }

        return true;
    }

    return false;
}

/** Kilometres from a point to the segment $a-$b, flat-earth, which is plenty for 3 km. */
function segmentKm(array $point, array $a, array $b): float
{
    $k = cos(deg2rad($point[1]));
    [$px, $py] = [$point[0] * $k, $point[1]];
    [$ax, $ay, $bx, $by] = [$a[0] * $k, $a[1], $b[0] * $k, $b[1]];
    [$dx, $dy] = [$bx - $ax, $by - $ay];
    $along = $dx == 0 && $dy == 0 ? 0 : max(0, min(1, (($px - $ax) * $dx + ($py - $ay) * $dy) / ($dx * $dx + $dy * $dy)));

    return hypot($px - ($ax + $along * $dx), $py - ($ay + $along * $dy)) * 111.0;
}

function edgeKm(array $point, array $polygons): float
{
    $least = INF;

    foreach ($polygons as $polygon) {
        $ring = $polygon[0];
        for ($i = 0; $i < count($ring) - 1; $i++) {
            $least = min($least, segmentKm($point, $ring[$i], $ring[$i + 1]));
        }
    }

    return $least;
}

/** A point inside a piece: the middle of its widest stretch along its middle latitude. */
function insidePoint(array $polygon): array
{
    $y = (min(array_column($polygon[0], 1)) + max(array_column($polygon[0], 1))) / 2;
    $crossings = [];

    foreach ($polygon as $ring) {
        for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];

            if (($yi > $y) !== ($yj > $y)) {
                $crossings[] = ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi;
            }
        }
    }

    sort($crossings);
    [$x, $widest] = [$polygon[0][0][0], -1.0];

    // Even-odd: the crossings pair up into the stretches that are inside, holes left out.
    for ($k = 0; $k + 1 < count($crossings); $k += 2) {
        if ($widest < $crossings[$k + 1] - $crossings[$k]) {
            [$x, $widest] = [($crossings[$k] + $crossings[$k + 1]) / 2, $crossings[$k + 1] - $crossings[$k]];
        }
    }

    return [$x, $y];
}

/** A point that stands for the shape: the middle of its biggest piece if that lies inside, else a point that does. */
function representative(array $polygons): array
{
    $biggest = $polygons[0];
    foreach ($polygons as $polygon) {
        if (count($polygon[0]) > count($biggest[0])) {
            $biggest = $polygon;
        }
    }

    $ring = $biggest[0];
    $middle = [array_sum(array_column($ring, 0)) / count($ring), array_sum(array_column($ring, 1)) / count($ring)];

    return inShape($middle, $polygons) ? $middle : insidePoint($biggest);
}

if ($argc !== 7) {
    fail('Usage: php -d memory_limit=1G scripts/build-place-data.php <psgc-cities-municipalities.json> <psgc-provinces.json> <adm3.geojson> <adm2.geojson> <osm.json or folder> <out dir>');
}
[, $psgcFile, $provincesFile, $adm3File, $adm2File, $osmFile, $outDir] = $argv;

// 1. The PSGC rows, each with the province key the map and Explore use.
$provinceNames = array_column(readJson($provincesFile), 'name', 'code');
$towns = [];

foreach (readJson($psgcFile) as $row) {
    if (! isset($row['code'], $row['name'], $row['regionCode'])) {
        fail('A PSGC row is missing its code, name or region: '.json_encode($row));
    }

    if (! empty($row['provinceCode'])) {
        $province = $provinceNames[$row['provinceCode']] ?? fail("{$row['name']}: unknown province code {$row['provinceCode']}.");
        $key = str_contains(mb_strtolower($province), 'maguindanao') ? 'maguindanao' : mb_strtolower(str_replace(' ', '-', $province));
    } else {
        $key = match (true) {
            $row['regionCode'] === METRO_MANILA_REGION => 'metro-manila',
            $row['name'] === 'City of Isabela' => 'basilan',
            $row['name'] === 'City of Cotabato' => 'maguindanao',
            default => fail("{$row['name']} has no province."),
        };
    }

    if (! isset(Provinces::CATALOG[$key])) {
        fail("{$row['name']}: \"{$key}\" is not a province key.");
    }

    $towns[$row['code']] = ['code' => $row['code'], 'name' => displayName($row['name']), 'city' => (bool) ($row['isCity'] ?? false), 'province' => $key, 'psgc' => $row['name']];
}
ksort($towns, SORT_STRING);

$byName = [];
foreach ($towns as $town) {
    $byName[norm($town['psgc'])][] = $town;
}

// 2. The ADM2 shapes, to tell towns that share a name apart by province.
$adm2 = [];
foreach (readJson($adm2File)['features'] as $feature) {
    $name = $feature['properties']['shapeName'];
    $key = array_search(RENAMED[$name] ?? $name, Provinces::CATALOG, true);
    if ($key === false) {
        fail("ADM2 shape \"{$name}\" is not a province in the catalog.");
    }

    $polygons = polygonsOf($feature['geometry'], $name);
    $adm2[] = ['name' => $name, 'key' => $key, 'polygons' => $polygons, 'box' => boxOf($polygons)];
}

$adm2Of = function (array $point) use ($adm2): ?array {
    foreach ($adm2 as $shape) {
        [$west, $south, $east, $north] = $shape['box'];
        if ($west <= $point[0] && $point[0] <= $east && $south <= $point[1] && $point[1] <= $north && inShape($point, $shape['polygons'])) {
            return $shape;
        }
    }

    return null;
};

// 3. The ADM3 shapes, each matched to the one PSGC town it is.
$shapes = [];
$unmatched = [];
$disagree = [];

foreach (readJson($adm3File)['features'] as $feature) {
    $name = $feature['properties']['shapeName'];
    $polygons = polygonsOf($feature['geometry'], $name);
    $candidates = $byName[norm($name)] ?? [];
    $in = $adm2Of(representative($polygons));
    $town = null;

    if (isset(SHAPE_TO_CODE[$name])) {
        $town = $towns[SHAPE_TO_CODE[$name]] ?? fail("SHAPE_TO_CODE: no PSGC row {$name} => ".SHAPE_TO_CODE[$name]);
    } elseif ($in !== null && $in['name'] === MANILA_ADM2) {
        // Before the name rules: Sampaloc, a district of Manila, shares its name with one town of Quezon province.
        $town = $byName['manila'][0] ?? fail('No PSGC row for Manila.');
    } elseif (count($candidates) === 1) {
        $town = $candidates[0];
    } elseif ($in !== null && count($hit = array_values(array_filter($candidates, fn (array $c) => $c['province'] === $in['key']))) === 1) {
        $town = $hit[0];
    }

    // A second opinion on every match: the province the shape lies in on the province map should be the town's.
    if ($town !== null && $in !== null && $in['key'] !== $town['province']) {
        $disagree[] = "{$name}: {$town['psgc']} is in {$town['province']}, the map has {$in['key']}";
    }

    if ($town === null) {
        $unmatched[] = sprintf('%s (in %s): %s', $name, $in['name'] ?? 'no province shape', implode(', ', array_map(fn ($c) => "{$c['psgc']} {$c['code']} {$c['province']}", $candidates)) ?: 'no row of that name');
    }

    $shapes[] = ['name' => $name, 'code' => $town['code'] ?? null, 'polygons' => $polygons, 'box' => boxOf($polygons)];
}

// 4. The points: a named peak, beach, island, waterfall, cave, lake or notable attraction, in a town, once per town.
$kept = [];
$skipped = $beyond = $noTown = 0;
$elements = readElements($osmFile);
usort($elements, fn (array $a, array $b) => [$a['type'], $a['id']] <=> [$b['type'], $b['id']]);

foreach ($elements as $element) {
    $tags = $element['tags'] ?? [];
    $name = trim((string) ($tags['name'] ?? ''));
    $category = categoryOf($tags);

    // A volcano entry that is a crater, a field or a seabed is not a mountain to climb.
    $notClimbable = ($tags['natural'] ?? null) === 'volcano'
        && (preg_match('/\b(?:caldera|volcanic field|unnamed)\b/i', $name) || (isset($tags['ele']) && is_numeric(trim($tags['ele'])) && (float) $tags['ele'] <= 0));

    // A name with no word in it ("a1", "p107-9") labels a map and is no place anyone goes to. Peaks and beaches were never asked.
    $unnamed = ! in_array($category, ['hike', 'beach'], true) && preg_match('/\p{L}{3}/u', $name) !== 1;

    // A weir, a dam, a resort or a subdivision tagged as the water beside it is no place to go for the water.
    $notAPlace = in_array($category, ['waterfall', 'cave', 'lake'], true)
        && preg_match('/\b(?:weir|dam|forebay|spillway|diversion|resort|hotel|subdivision|mansions?)\b/iu', $name) === 1;

    if ($category === null || $notClimbable || $unnamed || $notAPlace || mb_strlen($name) < 2 || mb_strlen($name) > LONGEST_NAME || PlaceNames::isTooBroad($name, $category)) {
        $skipped++;

        continue;
    }

    $point = $element['type'] === 'node' ? [$element['lon'], $element['lat']] : [$element['center']['lon'], $element['center']['lat']];
    $shape = null;

    foreach ($shapes as $candidate) {
        [$west, $south, $east, $north] = $candidate['box'];
        if ($west <= $point[0] && $point[0] <= $east && $south <= $point[1] && $point[1] <= $north && inShape($point, $candidate['polygons'])) {
            $shape = $candidate;
            break;
        }
    }

    if ($shape === null) {
        $nearest = null;
        $least = NEAREST_KM;

        foreach ($shapes as $candidate) {
            [$west, $south, $east, $north] = $candidate['box'];
            if ($west - .05 <= $point[0] && $point[0] <= $east + .05 && $south - .05 <= $point[1] && $point[1] <= $north + .05) {
                $km = edgeKm($point, $candidate['polygons']);
                if ($km <= $least) {
                    [$nearest, $least] = [$candidate, $km];
                }
            }
        }

        if ($nearest === null) {
            $beyond++;
            fwrite(STDOUT, "beyond 3 km: {$name} ({$category}) at {$point[1]}, {$point[0]}".PHP_EOL);

            continue;
        }

        $shape = $nearest;
    }

    if ($shape['code'] === null) {
        $noTown++;
        fwrite(STDOUT, "in a shape with no town: {$name} ({$category}) in {$shape['name']}".PHP_EOL);

        continue;
    }

    // `ele` is a peak's height in metres; a whole number a Philippine mountain could have, or nothing.
    $ele = $category === 'hike' && isset($tags['ele']) && is_numeric(trim($tags['ele'])) ? (int) round((float) trim($tags['ele'])) : null;
    $ele = $ele !== null && $ele >= 1 && $ele <= HIGHEST_M ? $ele : null;

    $place = [
        'ref' => "osm:{$element['type']}/{$element['id']}",
        'name' => $name,
        'category' => $category,
        'municipality' => $shape['code'],
        'elevation_m' => $ele,
    ];

    // One spot per town and name: the entry that has a height wins, else the first.
    $same = $shape['code'].'|'.PlaceNames::normalize($name);
    if (! isset($kept[$same]) || ($kept[$same]['elevation_m'] === null && $ele !== null)) {
        $kept[$same] = $place;
    }
}

$places = array_values($kept);
usort($places, fn (array $a, array $b) => [$a['municipality'], PlaceNames::normalize($a['name']), $a['ref']] <=> [$b['municipality'], PlaceNames::normalize($b['name']), $b['ref']]);

// 5. Write.
if (! is_dir($outDir) && ! mkdir($outDir, 0775, true)) {
    fail("Cannot create {$outDir}.");
}

$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
$rows = array_map(fn (array $t) => ['code' => $t['code'], 'name' => $t['name'], 'city' => $t['city'], 'province' => $t['province']], array_values($towns));
file_put_contents("{$outDir}/municipalities.json", json_encode($rows, $flags).PHP_EOL);
file_put_contents("{$outDir}/places.json", json_encode($places, $flags).PHP_EOL);

$count = fn (string $category) => count(array_filter($places, fn (array $p) => $p['category'] === $category));
echo 'municipalities: '.count($rows).PHP_EOL;
echo 'shapes matched: '.(count($shapes) - count($unmatched)).' of '.count($shapes).PHP_EOL;
foreach ($unmatched as $line) {
    echo "  unmatched: {$line}".PHP_EOL;
}
echo 'shapes whose province differs from the province map: '.count($disagree).PHP_EOL;
foreach ($disagree as $line) {
    echo "  differs: {$line}".PHP_EOL;
}
foreach (['hike' => 'peaks', 'beach' => 'beaches', 'island' => 'islands', 'waterfall' => 'waterfalls', 'cave' => 'caves', 'lake' => 'lakes', 'landmark' => 'attractions'] as $category => $label) {
    echo "{$label} kept: ".$count($category).PHP_EOL;
}
echo "dropped (beyond 3 km): {$beyond}".PHP_EOL;
echo "dropped (in a shape with no town): {$noTown}".PHP_EOL;
echo "skipped (broad or unnamed): {$skipped}".PHP_EOL;
