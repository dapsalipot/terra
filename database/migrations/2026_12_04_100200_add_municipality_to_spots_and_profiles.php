<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['trip_meetups', 'host_meetup_presets', 'trip_hike_details', 'host_profiles'];

    /**
     * Pickup points, saved presets, trail jump-offs and a host's base each name the city or municipality they are in.
     * Old rows keep the text they have and no town: nothing is guessed from it.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('municipality_id');
            });
        }
    }
};
