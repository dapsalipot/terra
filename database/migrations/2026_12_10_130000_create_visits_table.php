<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row for each visitor each Philippine day, counting their page views. `visitor` is a keyed hash of the address and browser
     * made with that day's date, so it cannot be turned back into an address and is a different code tomorrow: nobody is followed from
     * one day to the next, and no IP address or cookie is kept. `user_id` is filled in when the visitor was signed in, which is how
     * signed-in people are counted across days.
     */
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('visitor', 64);
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->unsignedInteger('views')->default(1);
            $t->timestamp('created_at')->nullable();

            $t->unique(['day', 'visitor']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
