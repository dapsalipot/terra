<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The rest of the Philippine Standard Geographic Code beside the cities and municipalities: regions, provinces and
     * barangays (about 42,000). They are loaded by `php artisan psgc:sync`, never by a seeder. A province keeps the key
     * of App\Support\Provinces it is drawn as, where it has one.
     */
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $t) {
            $t->id();
            $t->string('psgc_code', 10)->unique();
            $t->string('name');
            $t->string('region_name')->nullable();   // "Region I"
            $t->string('island_group', 10)->nullable();
        });

        Schema::create('provinces', function (Blueprint $t) {
            $t->id();
            $t->string('psgc_code', 10)->unique();
            $t->string('name');
            $t->foreignId('region_id')->constrained('regions')->cascadeOnDelete();
            $t->string('province_key')->nullable()->index();   // key from App\Support\Provinces; both Maguindanaos share one
        });

        Schema::create('barangays', function (Blueprint $t) {
            $t->id();
            $t->string('psgc_code', 10)->unique();
            $t->foreignId('municipality_id')->constrained('municipalities')->cascadeOnDelete();
            $t->string('name');
            $t->string('old_name')->nullable();
            $t->string('sub_municipality')->nullable();   // a district of Manila: "Tondo I/ii"
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangays');
        Schema::dropIfExists('provinces');
        Schema::dropIfExists('regions');
    }
};
