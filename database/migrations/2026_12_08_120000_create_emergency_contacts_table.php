<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 32);
            $table->string('relationship', 40)->nullable();
            $table->timestamps();
        });

        // The one contact an account could keep until now becomes the first saved one.
        DB::table('users')
            ->whereNotNull('emergency_contact_name')
            ->whereNotNull('emergency_contact_phone')
            ->orderBy('id')
            ->each(fn ($user) => DB::table('emergency_contacts')->insert([
                'user_id' => $user->id,
                'name' => $user->emergency_contact_name,
                'phone' => $user->emergency_contact_phone,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_contacts');
    }
};
