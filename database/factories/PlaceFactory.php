<?php

namespace Database\Factories;

use App\Models\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' Mountain',
            // Never Philippines: fake()->country() can say it, and a Philippine stop switches the town lock on.
            'country' => fake()->randomElement(['Japan', 'Indonesia', 'Malaysia', 'Thailand', 'Vietnam']),
            'region' => fake()->state(),
            'elevation_m' => fake()->numberBetween(800, 4000),
            'difficulty' => 'challenging',
            'category' => 'hike',
        ];
    }

    public function inProvince(string $key): static
    {
        return $this->state(['country' => 'Philippines', 'province' => $key]);
    }

    /** In this town, in the town's own province. */
    public function inMunicipality(Municipality $town): static
    {
        return $this->state(['country' => 'Philippines', 'province' => $town->province, 'municipality_id' => $town->id]);
    }
}
