<?php

use App\Support\PaymentDetails;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether a host has told joiners where to send the money (see PaymentDetails), kept beside the methods so a listing
     * can ask the database instead of reading every host's JSON. HostProfile keeps it in step on every save.
     *
     * Hosts already on the site are worked out here too, so a host who saved a method before the account name was
     * asked for is held until they add it.
     */
    public function up(): void
    {
        Schema::table('host_profiles', function (Blueprint $t) {
            $t->boolean('payments_ready')->default(false)->index()->after('payment_methods');
        });

        DB::table('host_profiles')->select('id', 'payment_methods')->orderBy('id')->each(function ($row) {
            if (PaymentDetails::complete(json_decode((string) $row->payment_methods, true))) {
                DB::table('host_profiles')->where('id', $row->id)->update(['payments_ready' => true]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('host_profiles', function (Blueprint $t) {
            $t->dropColumn('payments_ready');
        });
    }
};
