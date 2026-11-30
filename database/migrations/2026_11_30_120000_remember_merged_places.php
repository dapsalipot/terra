<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where each merged place went, so a trip wizard left open while staff merged it can follow. */
    public function up(): void
    {
        Schema::create('place_merges', function (Blueprint $t) {
            // the merged place is deleted, so this is its old id and not a foreign key
            $t->unsignedBigInteger('from_id')->primary();
            $t->foreignId('into_id')->constrained('places')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_merges');
    }
};
