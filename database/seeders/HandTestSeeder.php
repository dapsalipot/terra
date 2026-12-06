<?php

namespace Database\Seeders;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Two accounts to hand test with, on a local site only: a host who owns one open trip, and a joiner who has not booked
 * it. Both log in with the demo accounts' password (DemoSeeder). Run again, it adds nothing that is already there.
 *
 *     php artisan db:seed --class=HandTestSeeder
 */
class HandTestSeeder extends Seeder
{
    public function run(): void
    {
        throw_unless(app()->environment('local'), \RuntimeException::class, 'Hand-test accounts are for a local site only.');

        if (! User::where('email', 'testjoiner@terra.test')->exists()) {
            User::factory()->create([
                'name' => 'Test Joiner', 'first_name' => 'Test', 'last_name' => 'Joiner',
                'email' => 'testjoiner@terra.test', 'role' => 'joiner',
                'phone' => '09170000001', 'birthday' => '1995-06-15', 'gender' => 'undisclosed',
            ]);
        }

        if (User::where('email', 'testhost@terra.test')->exists()) {
            return;
        }

        $host = User::factory()->create(['name' => 'Test Host', 'email' => 'testhost@terra.test', 'role' => 'host', 'handle' => 'testhost']);
        HostProfile::factory()->for($host)->create(['payment_methods' => [['label' => 'GCash', 'name' => 'Test Host', 'detail' => '0917 000 0002']]]);

        $place = Place::where('country', 'Philippines')->orderBy('id')->firstOrFail();
        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id, 'place_id' => $place->id, 'title' => $place->name.' test trip',
            'price' => 1500, 'trip_group_id' => (string) Str::uuid(),
        ]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeeks(3), 'capacity' => 10]);
    }
}
