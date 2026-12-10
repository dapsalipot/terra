<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A voucher is a link staff give away that switches Premium on for a year, for one person. `code` is the secret in the link; it is kept
     * as it is so staff can copy the link again later. `redeemed_by` is empty until someone claims it, and the claim is a single conditional
     * update on that column, so a link cannot be claimed twice.
     */
    public function up(): void
    {
        Schema::create('premium_vouchers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('label', 80)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('redeemed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('redeemed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('premium_vouchers');
    }
};
