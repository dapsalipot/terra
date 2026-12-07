<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * A payment can fall due a number of days before the trip, and "on trip day" is simply zero of them.
         *
         * One column per deadline replaces the yes/no flag the earlier migration added: the day is worked out for each
         * booking from the date it is on (see PaymentTerms), and a host with several dates gets one rule that fits all of
         * them. The calendar dates a host used to type (downpayment_due_at, full_payment_due_at) are dropped with it: no
         * form writes them any more and nothing reads them.
         */
        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedSmallInteger('downpayment_due_days_before')->nullable()->after('downpayment_due_hours');
            $table->unsignedSmallInteger('full_payment_due_days_before')->nullable()->after('full_payment_due_hours');
        });

        DB::table('trips')->where('downpayment_due_on_trip_day', true)->update(['downpayment_due_days_before' => 0]);
        DB::table('trips')->where('full_payment_due_on_trip_day', true)->update(['full_payment_due_days_before' => 0]);

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn([
                'downpayment_due_on_trip_day', 'full_payment_due_on_trip_day',
                'downpayment_due_at', 'full_payment_due_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dateTime('downpayment_due_at')->nullable()->after('downpayment_due_hours');
            $table->dateTime('full_payment_due_at')->nullable()->after('full_payment_due_hours');
            $table->boolean('downpayment_due_on_trip_day')->default(false)->after('downpayment_due_at');
            $table->boolean('full_payment_due_on_trip_day')->default(false)->after('full_payment_due_at');
        });

        // Only the zero can go back: a trip due 3 days before has no flag to be, and the typed dates are gone for good.
        DB::table('trips')->where('downpayment_due_days_before', 0)->update(['downpayment_due_on_trip_day' => true]);
        DB::table('trips')->where('full_payment_due_days_before', 0)->update(['full_payment_due_on_trip_day' => true]);

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['downpayment_due_days_before', 'full_payment_due_days_before']);
        });
    }
};
