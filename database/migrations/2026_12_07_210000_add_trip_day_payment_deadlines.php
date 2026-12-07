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
         * A payment can fall due on the day the trip starts.
         *
         * The wizard publishes one trip per date from a single form, so a deadline pinned to one calendar date was the same
         * date on every trip it made: right for the first run, nonsense for the second. "On trip day" is worked out per
         * booking, from the date that booking is on (see PaymentTerms), and replaces it.
         */
        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('downpayment_due_on_trip_day')->default(false)->after('downpayment_due_at');
            $table->boolean('full_payment_due_on_trip_day')->default(false)->after('full_payment_due_at');
        });

        // A trip that had a fixed date now falls due on its trip day, so the deadline stays a day and moves with the date. Dates
        // already given to joiners are on their bookings and do not change. The fixed dates themselves are no longer read or
        // written: the two columns stay as they were, so that this can be rolled back.
        DB::table('trips')->whereNotNull('downpayment_due_at')->update(['downpayment_due_on_trip_day' => true]);
        DB::table('trips')->whereNotNull('full_payment_due_at')->update(['full_payment_due_on_trip_day' => true]);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['downpayment_due_on_trip_day', 'full_payment_due_on_trip_day']);
        });
    }
};
