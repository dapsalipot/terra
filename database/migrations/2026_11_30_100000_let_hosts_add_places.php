<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hosts add places. `added_at` marks one as theirs, so it stays on the staff list even after the account that added
     * it is deleted. A host-added place has no difficulty: nobody has rated it, and the old default called every new
     * place challenging, beaches included.
     */
    public function up(): void
    {
        Schema::table('places', function (Blueprint $t) {
            $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('added_at')->nullable();
        });

        Schema::table('places', function (Blueprint $t) {
            $t->enum('difficulty', ['easy', 'challenging', 'hard'])->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('places')->whereNull('difficulty')->update(['difficulty' => 'challenging']);

        Schema::table('places', function (Blueprint $t) {
            $t->enum('difficulty', ['easy', 'challenging', 'hard'])->default('challenging')->change();
        });

        Schema::table('places', function (Blueprint $t) {
            $t->dropConstrainedForeignId('added_by');
            $t->dropColumn('added_at');
        });
    }
};
