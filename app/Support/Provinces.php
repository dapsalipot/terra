<?php

namespace App\Support;

/**
 * The provinces drawn on the Your Philippines map: the 81 provinces and Metro Manila.
 *
 * A province's key is the one name that places, the map and the Explore filter share. The outlines
 * are in resources/data/ph-provinces.json, written by scripts/build-province-map.php. VIEWBOX and
 * CATALOG are pasted from what that script prints, so the three are only ever rebuilt together.
 *
 * @see PlaceCategories for the same catalog shape.
 */
class Provinces
{
    public const VIEWBOX = '0 0 523 900';

    /** key => display name */
    public const CATALOG = [
        'abra' => 'Abra',
        'agusan-del-norte' => 'Agusan del Norte',
        'agusan-del-sur' => 'Agusan del Sur',
        'aklan' => 'Aklan',
        'albay' => 'Albay',
        'antique' => 'Antique',
        'apayao' => 'Apayao',
        'aurora' => 'Aurora',
        'basilan' => 'Basilan',
        'bataan' => 'Bataan',
        'batanes' => 'Batanes',
        'batangas' => 'Batangas',
        'benguet' => 'Benguet',
        'biliran' => 'Biliran',
        'bohol' => 'Bohol',
        'bukidnon' => 'Bukidnon',
        'bulacan' => 'Bulacan',
        'cagayan' => 'Cagayan',
        'camarines-norte' => 'Camarines Norte',
        'camarines-sur' => 'Camarines Sur',
        'camiguin' => 'Camiguin',
        'capiz' => 'Capiz',
        'catanduanes' => 'Catanduanes',
        'cavite' => 'Cavite',
        'cebu' => 'Cebu',
        'cotabato' => 'Cotabato',
        'davao-de-oro' => 'Davao de Oro',
        'davao-del-norte' => 'Davao del Norte',
        'davao-del-sur' => 'Davao del Sur',
        'davao-occidental' => 'Davao Occidental',
        'davao-oriental' => 'Davao Oriental',
        'dinagat-islands' => 'Dinagat Islands',
        'eastern-samar' => 'Eastern Samar',
        'guimaras' => 'Guimaras',
        'ifugao' => 'Ifugao',
        'ilocos-norte' => 'Ilocos Norte',
        'ilocos-sur' => 'Ilocos Sur',
        'iloilo' => 'Iloilo',
        'isabela' => 'Isabela',
        'kalinga' => 'Kalinga',
        'la-union' => 'La Union',
        'laguna' => 'Laguna',
        'lanao-del-norte' => 'Lanao del Norte',
        'lanao-del-sur' => 'Lanao del Sur',
        'leyte' => 'Leyte',
        'maguindanao' => 'Maguindanao',
        'marinduque' => 'Marinduque',
        'masbate' => 'Masbate',
        'metro-manila' => 'Metro Manila',
        'misamis-occidental' => 'Misamis Occidental',
        'misamis-oriental' => 'Misamis Oriental',
        'mountain-province' => 'Mountain Province',
        'negros-occidental' => 'Negros Occidental',
        'negros-oriental' => 'Negros Oriental',
        'northern-samar' => 'Northern Samar',
        'nueva-ecija' => 'Nueva Ecija',
        'nueva-vizcaya' => 'Nueva Vizcaya',
        'occidental-mindoro' => 'Occidental Mindoro',
        'oriental-mindoro' => 'Oriental Mindoro',
        'palawan' => 'Palawan',
        'pampanga' => 'Pampanga',
        'pangasinan' => 'Pangasinan',
        'quezon' => 'Quezon',
        'quirino' => 'Quirino',
        'rizal' => 'Rizal',
        'romblon' => 'Romblon',
        'samar' => 'Samar',
        'sarangani' => 'Sarangani',
        'siquijor' => 'Siquijor',
        'sorsogon' => 'Sorsogon',
        'south-cotabato' => 'South Cotabato',
        'southern-leyte' => 'Southern Leyte',
        'sultan-kudarat' => 'Sultan Kudarat',
        'sulu' => 'Sulu',
        'surigao-del-norte' => 'Surigao del Norte',
        'surigao-del-sur' => 'Surigao del Sur',
        'tarlac' => 'Tarlac',
        'tawi-tawi' => 'Tawi-Tawi',
        'zambales' => 'Zambales',
        'zamboanga-del-norte' => 'Zamboanga del Norte',
        'zamboanga-del-sur' => 'Zamboanga del Sur',
        'zamboanga-sibugay' => 'Zamboanga Sibugay',
    ];

    public static function keys(): array
    {
        return array_keys(self::CATALOG);
    }

    public static function label(string $key): ?string
    {
        return self::CATALOG[$key] ?? null;
    }

    /**
     * The provinces with a word, or a run of words, that starts with what is typed, however its case or accents:
     * "union" and "la union" both find La Union, "la" finds La Union, Laguna and the two Lanaos. Nothing typed finds none.
     *
     * @return list<string> keys
     */
    public static function startingWith(string $typed): array
    {
        $typed = PlaceNames::normalize($typed);

        if ($typed === '') {
            return [];
        }

        return array_keys(array_filter(
            self::CATALOG,
            fn (string $label) => preg_match('/(?:^| )'.preg_quote($typed, '/').'/', PlaceNames::normalize($label)) === 1,
        ));
    }

    /**
     * Where to mark a province: on its largest island, half way down, in the middle of the widest stretch of land
     * across that line. The middle of a box round a bent or many-island province is often sea. The outlines hold
     * only absolute M and Z.
     *
     * @return array{float, float}
     */
    public static function anchor(string $d): array
    {
        $largest = [];
        $area = -1.0;

        foreach (preg_split('/[MZ]/', $d, -1, PREG_SPLIT_NO_EMPTY) as $island) {
            preg_match_all('/-?\d*\.?\d+/', $island, $found);
            $points = array_chunk(array_map('floatval', $found[0]), 2);
            $xs = array_column($points, 0);
            $ys = array_column($points, 1);

            if ($points !== [] && ($box = (max($xs) - min($xs)) * (max($ys) - min($ys))) > $area) {
                [$largest, $area] = [$points, $box];
            }
        }

        $ys = array_column($largest, 1);
        $y = (max($ys) + min($ys)) / 2;
        $crossings = [];

        foreach ($largest as $i => [$x1, $y1]) {
            [$x2, $y2] = $largest[($i + 1) % count($largest)];

            if (($y1 > $y) !== ($y2 > $y)) {
                $crossings[] = $x1 + ($y - $y1) / ($y2 - $y1) * ($x2 - $x1);
            }
        }

        sort($crossings);
        $best = [-1.0, 0.0];

        // In pairs: land from the first crossing to the second, sea to the third, and so on.
        foreach (array_chunk($crossings, 2) as [$from, $to]) {
            if ($to - $from > $best[0]) {
                $best = [$to - $from, ($from + $to) / 2];
            }
        }

        return [round($best[1], 1), round($y, 1)];
    }

    /**
     * Where each province's count badge goes: at its anchor, or nudged off a busier neighbour's so both numbers can be read.
     *
     * @param  array<string, int>  $counts
     * @return array<string, array{float, float}>
     */
    public static function marks(array $counts, float $gap = 30): array
    {
        $paths = array_column(self::paths(), 'd', 'key');
        arsort($counts);
        $marks = [];

        foreach (array_filter($counts) as $key => $count) {
            [$x, $y] = self::anchor($paths[$key]);

            // A push off one badge can land on another, so go round again until it is clear of all of them.
            for ($round = 0; $round < 20; $round++) {
                $clear = true;

                foreach ($marks as [$u, $v]) {
                    $far = hypot($x - $u, $y - $v);

                    if ($far < $gap - 0.5) {
                        [$dx, $dy] = $far > 0.1 ? [($x - $u) / $far, ($y - $v) / $far] : [1, 0];
                        [$x, $y] = [$u + $dx * $gap, $v + $dy * $gap];
                        $clear = false;
                    }
                }

                if ($clear) {
                    break;
                }
            }

            $marks[$key] = [round($x, 1), round($y, 1)];
        }

        return $marks;
    }

    /**
     * Every province's outline: one SVG path in VIEWBOX, with a subpath for each island.
     * The file is read once a request.
     *
     * @return list<array{key: string, name: string, d: string}>
     */
    public static function paths(): array
    {
        static $paths;

        return $paths ??= json_decode(file_get_contents(resource_path('data/ph-provinces.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
