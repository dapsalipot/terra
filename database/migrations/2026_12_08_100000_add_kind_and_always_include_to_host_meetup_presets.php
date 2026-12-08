<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A host's saved points are now two lists, pickups and drop-offs, and any point can be marked to join every new trip.
     * What was saved before had no kind (the wizard let a host use any of it for either), so it stays with the pickups.
     */
    public function up(): void
    {
        Schema::table('host_meetup_presets', function (Blueprint $table) {
            $table->string('kind', 10)->default('pickup')->after('host_id');
            $table->boolean('always_include')->default(false)->after('note');
            $table->index(['host_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('host_meetup_presets', function (Blueprint $table) {
            $table->dropIndex(['host_id', 'kind']);
            $table->dropColumn(['kind', 'always_include']);
        });
    }
};
