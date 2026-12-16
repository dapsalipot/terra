<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class HostVerificationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->host(),
            'status' => 'pending',
            'id_type' => 'passport',
            'id_path' => fn (array $a) => 'host-verifications/'.$a['user_id'].'/'.Str::random(12).'.jpg',
            'selfie_path' => fn (array $a) => 'host-verifications/'.$a['user_id'].'/'.Str::random(12).'.jpg',
            'consented_at' => now(),
        ];
    }
}
