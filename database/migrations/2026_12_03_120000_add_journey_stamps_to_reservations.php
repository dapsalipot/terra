<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $t) {
            // Stamped when the evening-before and morning-after emails go out, so a daily command writes
            // to each booking once however often it runs. Set whether or not the send worked: a failure
            // is reported, not retried.
            $t->dateTime('pre_trip_sent_at')->nullable()->after('expiry_reminded_at');
            $t->dateTime('after_trip_sent_at')->nullable()->after('pre_trip_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $t) {
            $t->dropColumn(['pre_trip_sent_at', 'after_trip_sent_at']);
        });
    }
};
