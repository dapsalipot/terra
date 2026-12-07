<?php

namespace App\Services;

use App\Models\Municipality;
use App\Models\Place;
use App\Support\PlaceNames;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the files in resources/data/places into the database: the cities and municipalities and a place for each of
 * them, and the named peaks, beaches, islands, waterfalls, caves, lakes and landmarks inside them (both written by
 * scripts/build-place-data.php), then the hand-checked list of destinations people ask for (featured.json), which ranks
 * the places it names and adds the ones the map data lacks.
 *
 * It is safe to run again, which is also how a correction in the data reaches the site. A place that was already
 * there is never duplicated and never loses its trips: it is found by the source's own id, or, if it came from a
 * seeder or a host, by its name in the same province, and it is then filed under its town.
 */
class PlaceImporter
{
    /** Seeded places no data row matches by name, filed under the town they belong to: name key => [town, province]. */
    private const ADOPT = [
        'siargao' => ['General Luna', 'surigao-del-norte'],
    ];

    private const LONGEST_NAME = 80;

    /** @var array<string, Place> places by the source's own id */
    private array $byRef = [];

    /** @var array<string, list<Place>> places with no source id and no town, by "province|name key": the ones a data row can adopt */
    private array $loose = [];

    /** @var array<string, Place> places by "municipality id|name key": the ones a data row can fold into */
    private array $inTown = [];

    /** @var array{municipalities: int, created: int, adopted: int, folded: int, skipped: int, retired: int, featured: int} */
    private array $stats;

    /**
     * @return array{municipalities: int, created: int, adopted: int, folded: int, skipped: int, retired: int, featured: int}
     */
    public function run(?string $dir = null): array
    {
        $dir ??= resource_path('data/places');
        $towns = $this->read($dir.'/municipalities.json');
        $rows = $this->read($dir.'/places.json');
        $featured = is_file($dir.'/featured.json') ? $this->read($dir.'/featured.json') : [];

        return DB::transaction(function () use ($towns, $rows, $featured) {
            $this->stats = ['municipalities' => count($towns), 'created' => 0, 'adopted' => 0, 'folded' => 0, 'skipped' => 0, 'retired' => 0, 'featured' => 0];

            foreach (array_chunk($towns, 500) as $chunk) {
                // An upsert saves no model, so the search key a town is found by is written here.
                Municipality::upsert(
                    array_map(fn (array $t) => ['psgc_code' => $t['code'], 'name' => $t['name'], 'name_key' => PlaceNames::key($t['name']), 'province' => $t['province'], 'is_city' => $t['city']], $chunk),
                    ['psgc_code'],
                    ['name', 'name_key', 'province', 'is_city'],
                );
            }

            $ids = Municipality::pluck('id', 'psgc_code');
            $provinces = array_column($towns, 'province', 'code');
            $this->index();

            // Every town is a place of its own, filed first so that a beach named like its town folds into it.
            foreach ($towns as $town) {
                $this->file("psgc:{$town['code']}", $town['name'], 'city', $ids[$town['code']], $town['province'], null, 'psgc');
            }

            foreach ($rows as $row) {
                $name = $row['name'];

                if (! isset($ids[$row['municipality']]) || mb_strlen($name) < 2 || mb_strlen($name) > self::LONGEST_NAME
                    || PlaceNames::isTooBroad($name, $row['category'])) {
                    $this->stats['skipped']++;

                    continue;
                }

                $this->file($row['ref'], $name, $row['category'], $ids[$row['municipality']], $provinces[$row['municipality']], $row['elevation_m'], 'osm');
            }

            $this->adoptByHand();

            // After every row of the data, so that a run from nothing and a run over an old import end the same way.
            $townIds = [];
            foreach ($towns as $town) {
                $townIds[$town['province'].'|'.PlaceNames::key($town['name'])] = $ids[$town['code']];
            }
            $this->feature($featured, $townIds);

            $this->retireNumbered();

            return $this->stats;
        });
    }

    /** One pass over the table, so that a run of thousands of rows asks the database for them once. */
    private function index(): void
    {
        [$this->byRef, $this->loose, $this->inTown] = [[], [], []];

        foreach (Place::orderBy('id')->get() as $place) {
            if ($place->source_ref !== null) {
                $this->byRef[$place->source_ref] = $place;
            } elseif ($place->province !== null && $place->municipality_id === null) {
                // one that has a town is already filed: a host or staff put it there, and the same name in another town is another place
                $this->loose[$place->province.'|'.$place->name_key][] = $place;
            }

            if ($place->municipality_id !== null) {
                $this->inTown[$place->municipality_id.'|'.$place->name_key] ??= $place;
            }
        }
    }

    private function file(string $ref, string $name, string $category, int $townId, string $province, ?int $elevation, string $source): void
    {
        $key = PlaceNames::normalize($name);

        // Already imported: a row the import wrote follows the file. One a host or a seeder wrote keeps what it has.
        if ($place = $this->byRef[$ref] ?? null) {
            if (in_array($place->source, ['osm', 'psgc'], true)) {
                $place->update(['name' => $name, 'category' => $category, 'municipality_id' => $townId, 'province' => $province, 'elevation_m' => $elevation]);
                $this->inTown[$townId.'|'.$key] = $place;
            }

            return;
        }

        // A place with this name is already in the province and has no town yet, from a seeder or typed by a host before the list: it is the one.
        $loose = $province.'|'.$key;

        if (($this->loose[$loose] ?? []) !== []) {
            $place = array_shift($this->loose[$loose]);
            $place->fill(['source_ref' => $ref, 'municipality_id' => $townId, 'province' => $province]);
            $place->elevation_m ??= $elevation;
            $place->checked_at ??= now();
            // The slug is an address and a key for stock photos: filing a place does not rename it.
            Place::withoutEvents(fn () => $place->save());

            $this->byRef[$ref] = $this->inTown[$townId.'|'.$key] = $place;
            $this->stats['adopted']++;

            return;
        }

        // Two entries of one name in one town are one place.
        if ($place = $this->inTown[$townId.'|'.$key] ?? null) {
            $this->stats['folded']++;

            if ($place->elevation_m === null && $elevation !== null) {
                $place->update(['elevation_m' => $elevation]);
            }

            return;
        }

        $this->byRef[$ref] = $this->inTown[$townId.'|'.$key] = Place::create([
            'name' => $name,
            'country' => 'Philippines',
            'region' => null,
            'province' => $province,
            'municipality_id' => $townId,
            'category' => $category,
            'elevation_m' => $elevation,
            'difficulty' => null,
            'source' => $source,
            'source_ref' => $ref,
            'checked_at' => now(),
        ]);
        $this->stats['created']++;
    }

    /**
     * Earlier imports kept names that are only a number ("Mount 387"), which no one means by a place. The rule that
     * skips them now is also what removes them, unless a trip points at one: a place a host typed is never touched.
     */
    private function retireNumbered(): void
    {
        $ids = Place::where('source', 'osm')
            ->whereDoesntHave('trips')
            ->whereNotExists(fn ($query) => $query->from('trip_destinations')->whereColumn('trip_destinations.place_id', 'places.id'))
            ->get(['id', 'name', 'category'])
            ->filter(fn (Place $place) => PlaceNames::isTooBroad($place->name, $place->category))
            ->modelKeys();

        Place::whereKey($ids)->delete();
        $this->stats['retired'] = count($ids);
    }

    /** The seeded places that no data row names, filed under the town a person would say they are in. */
    private function adoptByHand(): void
    {
        foreach (self::ADOPT as $key => [$townName, $province]) {
            $town = Municipality::where('name', $townName)->where('province', $province)->first();
            $place = Place::where('name_key', $key)->where('province', $province)->whereNull('municipality_id')->orderBy('id')->first();

            if ($town === null || $place === null) {
                continue;
            }

            $place->fill(['municipality_id' => $town->id, 'province' => $town->province]);
            $place->checked_at ??= now();
            Place::withoutEvents(fn () => $place->save());
            $this->inTown[$town->id.'|'.$key] ??= $place;
            $this->stats['adopted']++;
        }
    }

    /**
     * The hand-checked destinations: each one is the place the data already holds under that name or another name it
     * goes by, in the same town, or one a seeder or a host typed with no town yet, or else a new place. It is ranked, and
     * the other names are kept for the search to find. A place found keeps its own name and type, so a correction in the
     * data still reaches it; the list never renames anything, which would change a link people already have.
     *
     * @param  list<array{name: string, category: string, province: string, town: string, importance: int, aliases?: list<string>}>  $entries
     * @param  array<string, int>  $townIds  municipality ids by "province|town name key"
     */
    private function feature(array $entries, array $townIds): void
    {
        foreach ($entries as $entry) {
            $townId = $townIds[$entry['province'].'|'.PlaceNames::key($entry['town'])] ?? null;

            // A city entry names a town, which is a place whatever its name (Romblon, in Romblon). Any other must name one spot.
            if ($townId === null || ($entry['category'] !== 'city' && PlaceNames::isTooBroad($entry['name'], $entry['category']))) {
                $this->stats['skipped']++;

                continue;
            }

            $keys = array_values(array_unique(array_map(PlaceNames::normalize(...), [$entry['name'], ...($entry['aliases'] ?? [])])));
            $place = $this->featuredPlace($keys, $townId, $entry['province'], $entry['category']);

            if ($place === null) {
                $place = Place::create([
                    'name' => $entry['name'],
                    'country' => 'Philippines',
                    'region' => null,
                    'province' => $entry['province'],
                    'municipality_id' => $townId,
                    'category' => $entry['category'],
                    'difficulty' => null,
                    'source' => 'seed',
                    'source_ref' => null,
                    'checked_at' => now(),
                ]);
                $this->stats['created']++;
            }

            $place->importance = $entry['importance'];
            $place->alias_key = $this->aliasKey($place->alias_key, array_diff($keys, [$place->name_key]));
            $place->checked_at ??= now();
            Place::withoutEvents(fn () => $place->save());

            $this->inTown[$townId.'|'.$place->name_key] ??= $place;
            $this->stats['featured']++;
        }
    }

    /**
     * The place an entry names, if the table has it. A place named like its town is the town's own, whatever the entry
     * calls it (Lake Sebu, in Lake Sebu). Only the entry's name can say so: "Panglao" as another name for Panglao Island
     * is the town's name, and the town is not the island.
     *
     * @param  list<string>  $keys  the entry's name, then its other names, normalized
     */
    private function featuredPlace(array $keys, int $townId, string $province, string $category): ?Place
    {
        foreach ($keys as $i => $key) {
            $place = $this->inTown[$townId.'|'.$key] ?? null;

            if ($place !== null && ($i === 0 || $place->category !== 'city' || $category === 'city')) {
                return $place;
            }
        }

        // One with no town yet, from a seeder or typed by a host: it is the one, and the town is where it belongs.
        foreach ($keys as $key) {
            if (($this->loose[$province.'|'.$key] ?? []) !== []) {
                $place = array_shift($this->loose[$province.'|'.$key]);
                $place->fill(['municipality_id' => $townId, 'province' => $province]);
                $this->stats['adopted']++;

                return $place;
            }
        }

        return null;
    }

    /**
     * Other names for a place as the table keeps them, each between bars, with the ones it already had.
     *
     * @param  list<string>  $keys
     */
    private function aliasKey(?string $current, array $keys): ?string
    {
        $all = array_values(array_unique([...array_filter(explode('|', (string) $current)), ...$keys]));

        return $all === [] ? null : '|'.implode('|', $all).'|';
    }

    /** @return list<array<string, mixed>> */
    private function read(string $path): array
    {
        $text = @file_get_contents($path);

        if ($text === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    }
}
