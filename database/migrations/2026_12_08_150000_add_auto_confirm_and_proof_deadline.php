<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A booking is confirmed on the spot by default, and the joiner has a window to send proof of payment or lose the seat.
     * A host can still ask to confirm each booking first (`auto_confirm` off), which is how every trip worked until now.
     *
     * `proof_due_at` is the moment a confirmed booking's seat is released if no proof of payment has come. It is stamped when
     * the seat is granted and cleared the moment a proof arrives, so a null means nothing is waiting on the joiner.
     */
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('auto_confirm')->default(true)->after('deposit_amount');
            $table->unsignedSmallInteger('proof_window_hours')->default(48)->after('auto_confirm');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('proof_due_at')->nullable()->after('full_payment_due_at');
            $table->index('proof_due_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['proof_due_at']);
            $table->dropColumn('proof_due_at');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['auto_confirm', 'proof_window_hours']);
        });
    }
};
