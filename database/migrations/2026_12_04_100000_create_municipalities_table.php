<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The cities and municipalities of the Philippine Standard Geographic Code (1,634). Provinces stay in
     * App\Support\Provinces, so a municipality holds the province key and not a foreign key. The rows are loaded by
     * `php artisan places:import`, never by a seeder.
     */
    public function up(): void
    {
        Schema::create('municipalities', function (Blueprint $t) {
            $t->id();
            $t->string('psgc_code', 10)->unique();
            $t->string('name');
            $t->string('province')->index();   // key from App\Support\Provinces
            $t->boolean('is_city')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('municipalities');
    }
};
