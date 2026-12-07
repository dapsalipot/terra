<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Province;
use App\Models\Region;
use App\Support\PlaceNames;
use App\Support\Provinces;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

/**
 * Brings the database up to date with the Philippine Standard Geographic Code: regions, provinces, cities and
 * municipalities, and barangays. It reads five JSON files (regions, provinces, cities-municipalities,
 * sub-municipalities, barangays) from a folder, or from a web address that serves them under those names, which is how
 * the PSGC API at https://psgc.gitlab.io/api/ does.
 *
 * It only adds and updates, so it is safe to run again and never takes a place away from a trip. A city or municipality it
 * has not seen before also gets a place of its own, the way places:import files every town. One whose province has no key in
 * App\Support\Provinces is left out and reported, along with its barangays, rather than guessed at.
 */
class PsgcSync
{
    public const DEFAULT_SOURCE = 'https://psgc.gitlab.io/api';

    private const FILES = ['regions', 'provinces', 'cities-municipalities', 'sub-municipalities', 'barangays'];

    private const METRO_MANILA_REGION = '130000000';

    /**
     * @return array{regions: int, provinces: int, municipalities: int, new_municipalities: int, new_places: int, barangays: int, orphan_barangays: int, unmapped: list<string>}
     */
    public function run(?string $source = null): array
    {
        $data = $this->load($source ?: self::DEFAULT_SOURCE);

        return DB::transaction(function () use ($data) {
            $stats = ['regions' => 0, 'provinces' => 0, 'municipalities' => 0, 'new_municipalities' => 0, 'new_places' => 0, 'barangays' => 0, 'orphan_barangays' => 0, 'unmapped' => []];

            foreach ($data['regions'] as $r) {
                Region::updateOrCreate(['psgc_code' => $r['code']], ['name' => $r['name'], 'region_name' => $r['regionName'] ?? null, 'island_group' => $r['islandGroupCode'] ?? null]);
            }
            $regions = Region::pluck('id', 'psgc_code');
            $stats['regions'] = count($data['regions']);

            $provinceKeys = [];
            foreach ($data['provinces'] as $p) {
                $provinceKeys[$p['code']] = $key = $this->provinceKey($p['name']);
                Province::updateOrCreate(['psgc_code' => $p['code']], ['name' => $p['name'], 'region_id' => $regions[$p['regionCode']] ?? throw new RuntimeException("{$p['name']}: unknown region {$p['regionCode']}."), 'province_key' => $key]);
            }
            $stats['provinces'] = count($data['provinces']);

            $known = Municipality::pluck('id', 'psgc_code')->all();
            $towns = [];
            foreach ($data['cities-municipalities'] as $t) {
                $key = $this->townProvinceKey($t, $provinceKeys);

                if ($key === null) {
                    $stats['unmapped'][] = "{$t['name']} ({$t['code']})";

                    continue;
                }
                $name = $this->displayName($t['name']);
                $towns[$t['code']] = ['psgc_code' => $t['code'], 'name' => $name, 'name_key' => PlaceNames::key($name), 'province' => $key, 'is_city' => (bool) ($t['isCity'] ?? false)];
            }
            $stats['municipalities'] = count($towns);

            foreach (array_chunk($towns, 500) as $chunk) {
                Municipality::upsert($chunk, ['psgc_code'], ['name', 'name_key', 'province', 'is_city']);
            }
            $ids = Municipality::pluck('id', 'psgc_code')->all();

            foreach ($towns as $code => $town) {
                if (isset($known[$code])) {
                    continue;
                }
                $stats['new_municipalities']++;

                if (! Place::where('source_ref', "psgc:{$code}")->exists()) {
                    Place::create(['name' => $town['name'], 'country' => 'Philippines', 'province' => $town['province'], 'municipality_id' => $ids[$code], 'category' => 'city', 'source' => 'psgc', 'source_ref' => "psgc:{$code}", 'checked_at' => now()]);
                    $stats['new_places']++;
                }
            }

            $districts = array_column($data['sub-municipalities'], 'name', 'code');
            $rows = [];
            foreach ($data['barangays'] as $b) {
                $parent = ($b['cityCode'] ?? false) ?: ($b['municipalityCode'] ?? false);

                if (! $parent || ! isset($ids[$parent])) {
                    $stats['orphan_barangays']++;

                    continue;
                }
                $rows[] = ['psgc_code' => $b['code'], 'municipality_id' => $ids[$parent], 'name' => $b['name'], 'old_name' => ($b['oldName'] ?? '') ?: null, 'sub_municipality' => $districts[$b['subMunicipalityCode'] ?? null] ?? null];
            }
            foreach (array_chunk($rows, 1000) as $chunk) {
                Barangay::upsert($chunk, ['psgc_code'], ['municipality_id', 'name', 'old_name', 'sub_municipality']);
            }
            $stats['barangays'] = count($rows);

            return $stats;
        });
    }

    /** The key App\Support\Provinces draws a PSGC province as: "Davao Del Norte" is davao-del-norte, and both Maguindanaos are one. */
    private function provinceKey(string $name): ?string
    {
        $key = str_contains(mb_strtolower($name), 'maguindanao') ? 'maguindanao' : mb_strtolower(str_replace(' ', '-', $name));

        return isset(Provinces::CATALOG[$key]) ? $key : null;
    }

    /**
     * A town's province key. Metro Manila's towns have a district and no province, and two cities stand outside the province
     * they are counted in: the City of Isabela is Basilan's, Cotabato City is Maguindanao's.
     *
     * @param  array<string, mixed>  $town
     * @param  array<string, string|null>  $provinceKeys
     */
    private function townProvinceKey(array $town, array $provinceKeys): ?string
    {
        if (! empty($town['provinceCode'])) {
            return $provinceKeys[$town['provinceCode']] ?? null;
        }

        return match (true) {
            ($town['regionCode'] ?? null) === self::METRO_MANILA_REGION => 'metro-manila',
            $town['name'] === 'City of Isabela' => 'basilan',
            $town['name'] === 'City of Cotabato' => 'maguindanao',
            default => null,
        };
    }

    /** "City of Baguio" is written "Baguio City"; every other name stays as the PSGC has it. */
    private function displayName(string $name): string
    {
        return preg_replace('/^City of (.+)$/u', '$1 City', $name);
    }

    /**
     * @return array<string, list<array<string, mixed>>> the five files, by name
     */
    private function load(string $source): array
    {
        $data = [];

        foreach (self::FILES as $file) {
            $text = preg_match('#^https?://#i', $source) ? $this->download(rtrim($source, '/')."/{$file}.json") : @file_get_contents(rtrim($source, '/')."/{$file}.json");

            if ($text === false) {
                throw new RuntimeException("Cannot read {$file}.json from {$source}.");
            }

            try {
                $data[$file] = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new RuntimeException("{$file}.json from {$source} is not JSON: {$e->getMessage()}");
            }

            if (! is_array($data[$file]) || ! array_is_list($data[$file])) {
                throw new RuntimeException("{$file}.json from {$source} is not a list of rows.");
            }
        }

        return $data;
    }

    private function download(string $url): string
    {
        $response = Http::withUserAgent('joinr-psgc-sync/1.0')->timeout(180)->get($url);

        if ($response->failed()) {
            $why = $response->header('cf-mitigated') ? ' It sits behind a bot check that a script cannot pass: save the files from a browser into a folder and give that folder as the source.' : '';

            throw new RuntimeException("{$url} answered {$response->status()}.{$why}");
        }

        return $response->body();
    }
}
