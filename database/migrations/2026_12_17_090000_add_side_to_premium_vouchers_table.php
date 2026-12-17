<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // `host` or `joiner`: the only kind of account that can claim it. Null, as every voucher before this, is either.
        Schema::table('premium_vouchers', function (Blueprint $table) {
            $table->string('side', 10)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('premium_vouchers', function (Blueprint $table) {
            $table->dropColumn('side');
        });
    }
};
