<?php

use App\Support\PlaceNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A place gets its city or municipality, where it came from, a normalised name to search and compare by, and a
     * "checked" stamp. Every column is nullable: a foreign place has no municipality, and a half-written draft or an
     * old row must still load.
     */
    public function up(): void
    {
        Schema::table('places', function (Blueprint $t) {
            $t->foreignId('municipality_id')->nullable()->after('province')->constrained('municipalities')->nullOnDelete();
            $t->string('name_key', 100)->nullable()->index();    // PlaceNames::normalize($name)
            $t->string('source', 12)->nullable();                // seed | osm | psgc | host
            $t->string('source_ref', 40)->nullable()->unique();  // the source's own id, so an import can run twice
            $t->timestamp('checked_at')->nullable();             // null = no one has vouched for it yet
        });

        // A host-added place stays unchecked until staff look at it; everything else was put there by us.
        DB::table('places')->whereNotNull('added_at')->update(['source' => 'host']);
        DB::table('places')->whereNull('added_at')->update(['source' => 'seed', 'checked_at' => now()]);

        DB::table('places')->select('id', 'name')->chunkById(500, function ($places) {
            foreach ($places as $place) {
                DB::table('places')->where('id', $place->id)->update(['name_key' => PlaceNames::normalize($place->name)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $t) {
            $t->dropConstrainedForeignId('municipality_id');
            $t->dropIndex(['name_key']);
            $t->dropUnique(['source_ref']);
            $t->dropColumn(['name_key', 'source', 'source_ref', 'checked_at']);
        });
    }
};
