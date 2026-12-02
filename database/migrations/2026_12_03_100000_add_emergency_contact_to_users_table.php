<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A joiner's own emergency contact, optional here: a booking asks for one per seat and fills it in from this.
        // The same sizes as the participants' columns, so a value can travel between the two untouched.
        Schema::table('users', function (Blueprint $table) {
            $table->string('emergency_contact_name', 120)->nullable()->after('gender');
            $table->string('emergency_contact_phone', 32)->nullable()->after('emergency_contact_name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['emergency_contact_name', 'emergency_contact_phone']);
        });
    }
};
