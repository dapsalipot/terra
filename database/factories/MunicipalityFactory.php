<?php

namespace Database\Factories;

use App\Support\Provinces;
use Illuminate\Database\Eloquent\Factories\Factory;

class MunicipalityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'psgc_code' => fake()->unique()->numerify('#########'),
            'name' => fake()->city(),
            'province' => fake()->randomElement(Provinces::keys()),
            'is_city' => false,
        ];
    }

    public function inProvince(string $key): static
    {
        return $this->state(['province' => $key]);
    }
}
