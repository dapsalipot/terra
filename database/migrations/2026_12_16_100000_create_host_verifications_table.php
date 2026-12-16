<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('host_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('pending')->index();   // pending | approved | rejected
            $table->string('id_type', 20);                               // key of HostVerification::ID_TYPES
            $table->string('id_path')->nullable();                       // on the private disk; null once deleted
            $table->string('selfie_path')->nullable();
            $table->timestamp('consented_at');
            $table->string('reason', 200)->nullable();                   // why it was not approved
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('host_verifications');
    }
};
