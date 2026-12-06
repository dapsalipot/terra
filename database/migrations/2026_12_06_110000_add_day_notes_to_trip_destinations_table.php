<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each day of a stop keeps its short line (`days`) and gains a free-text note (`day_notes`), one per day in the same order,
     * so a host can say where to meet, what to bring and what the day holds, and a joiner can read it on the trip page.
     * A parallel list rather than a change to `days`, which the wizard, the trip page, the day count and the place merge all read
     * as a list of strings. Nullable: every stop saved before this has no notes, which reads as a note-less day.
     */
    public function up(): void
    {
        Schema::table('trip_destinations', function (Blueprint $table) {
            $table->json('day_notes')->nullable()->after('days');
        });
    }

    public function down(): void
    {
        Schema::table('trip_destinations', function (Blueprint $table) {
            $table->dropColumn('day_notes');
        });
    }
};
