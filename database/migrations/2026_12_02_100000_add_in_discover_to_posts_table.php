<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            // A host chooses which photo posts reach Discover. Posts made before this stay out.
            $t->boolean('in_discover')->default(false)->after('body');
            $t->index(['in_discover', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->dropIndex(['in_discover', 'created_at']);
            $t->dropColumn('in_discover');
        });
    }
};
