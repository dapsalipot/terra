<?php

namespace Database\Seeders;

use App\Models\Place;
use Illuminate\Database\Seeder;

class PlaceSeeder extends Seeder
{
    public function run(): void
    {
        // [name, country, region, elevation_m|null, difficulty, category, province key|null (Philippines only)]
        $rows = [
            // Mostly hikes — the heart of joinr.ph
            ['Mount Rinjani', 'Indonesia', 'Lombok', 3726, 'hard', 'hike', null],
            ['Mount Batur', 'Indonesia', 'Bali', 1717, 'easy', 'hike', null],
            ['Mount Fuji', 'Japan', 'Shizuoka', 3776, 'challenging', 'hike', null],
            ['Mount Kinabalu', 'Malaysia', 'Sabah', 4095, 'hard', 'hike', null],
            ['Mount Pulag', 'Philippines', 'Benguet', 2926, 'challenging', 'hike', 'benguet'],
            ['Mount Merbabu', 'Indonesia', 'Java', 3145, 'challenging', 'hike', null],
            // ...but joiners is trips of every kind
            ['Ijen Crater', 'Indonesia', 'Java', 2799, 'challenging', 'hike', null],
            ['Nusa Penida', 'Indonesia', 'Bali', null, 'easy', 'island', null],
            ['El Nido', 'Philippines', 'Palawan', null, 'easy', 'island', 'palawan'],
            ['Siargao', 'Philippines', 'Surigao', null, 'challenging', 'surf', 'surigao-del-norte'],
            ['Kyoto', 'Japan', 'Kansai', null, 'easy', 'city', null],
            ['Coron', 'Philippines', 'Palawan', null, 'easy', 'beach', 'palawan'],
        ];

        foreach ($rows as [$name, $country, $region, $elevation, $difficulty, $category, $province]) {
            Place::firstOrCreate(
                ['name' => $name],
                compact('country', 'region', 'province', 'difficulty', 'category') + ['elevation_m' => $elevation, 'source' => 'seed', 'checked_at' => now()],
            );
        }
    }
}
