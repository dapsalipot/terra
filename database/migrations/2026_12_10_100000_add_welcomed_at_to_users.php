<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `welcomed_at` is when an account answered the card that offers the tour of the site, by taking it or by skipping it. It is empty on an
     * account that has not been asked yet, which is every account made from now on.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('welcomed_at')->nullable();
        });

        // Everyone with an account today already knows their way round, or has had no use for a tour: the card is for the accounts made after this.
        DB::table('users')->update(['welcomed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('welcomed_at');
        });
    }
};
