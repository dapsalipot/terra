<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The pickup and the drop-off a joiner chose when booking, from the host's list for the trip. Null for every booking made
     * before this, and for a trip whose host listed none; a point the host later deletes sets it back to null, and the booking
     * then shows every point of that kind as it always did.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('pickup_id')->nullable()->constrained('trip_meetups')->nullOnDelete();
            $table->foreignId('dropoff_id')->nullable()->constrained('trip_meetups')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_id');
            $table->dropConstrainedForeignId('dropoff_id');
        });
    }
};
