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
