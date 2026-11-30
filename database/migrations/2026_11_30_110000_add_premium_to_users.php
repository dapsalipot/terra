<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Premium is arranged by email and switched on by staff. `premium_since` is set while it is on; an end date, if
     * there is one, ends it after that Philippine day. `premium_asked_at` is the first time the account asked.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('premium_asked_at')->nullable();
            $t->timestamp('premium_since')->nullable();
            $t->date('premium_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['premium_asked_at', 'premium_since', 'premium_until']);
        });
    }
};
