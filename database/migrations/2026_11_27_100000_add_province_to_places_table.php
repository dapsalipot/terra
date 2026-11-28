<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $t) {
            $t->string('province')->nullable()->after('region')->index();   // key from App\Support\Provinces, Philippine places only
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $t) {
            $t->dropIndex(['province']);
            $t->dropColumn('province');
        });
    }
};
