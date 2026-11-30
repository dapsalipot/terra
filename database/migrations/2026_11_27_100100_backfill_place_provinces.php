<?php

use App\Support\Provinces;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Gives a province to the places saved before the column existed. PlaceSeeder cannot: it never updates a row.
 * Only a Philippine place with no province is ever written to.
 */
return new class extends Migration
{
    /** The seeded places, by name: Siargao's saved region, "Surigao", could be either of two provinces. */
    private const SEEDED = [
        'Mount Pulag' => 'benguet',
        'El Nido' => 'palawan',
        'Coron' => 'palawan',
        'Siargao' => 'surigao-del-norte',
    ];

    /** Other names a region may be saved under, in lowercase. A bare "surigao" is left out on purpose. */
    private const ALIASES = [
        'compostela valley' => 'davao-de-oro',
        'ncr' => 'metro-manila',
        'metro manila' => 'metro-manila',
        'western samar' => 'samar',
        'north cotabato' => 'cotabato',
        'maguindanao del norte' => 'maguindanao',
        'maguindanao del sur' => 'maguindanao',
        'cotabato city' => 'maguindanao',
        'city of isabela' => 'basilan',
    ];

    public function up(): void
    {
        $missing = fn () => DB::table('places')->where('country', 'Philippines')->whereNull('province');

        foreach (self::SEEDED as $name => $key) {
            $missing()->where('name', $name)->update(['province' => $key]);
        }

        $keys = array_change_key_case(array_flip(Provinces::CATALOG)) + self::ALIASES;
        $unmatched = [];

        foreach ($missing()->orderBy('id')->get(['id', 'name', 'region']) as $place) {
            // squish(), not trim(): it also closes up doubled and non-breaking spaces, inside the name too.
            $region = preg_replace('/^(province of|prov\.)\s*/', '', mb_strtolower(Str::squish($place->region ?? '')));

            if (isset($keys[$region])) {
                DB::table('places')->where('id', $place->id)->update(['province' => $keys[$region]]);
            } else {
                $unmatched[] = (array) $place;
            }
        }

        if ($unmatched) {
            Log::warning('No province found for these Philippine places. Set places.province by hand.', ['places' => $unmatched]);
        }
    }

    // No down(): rolling back the migration before this one drops the column and these values with it.
};
