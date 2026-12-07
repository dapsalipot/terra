<?php

use App\Support\PlaceNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the place search needs beyond a name: how well known a place is, the other names people know it by, and
     * a town's name in the same normalised form a place's is, so that "malay" finds what is in Malay.
     */
    public function up(): void
    {
        Schema::table('places', function (Blueprint $t) {
            // 0 = nobody has said; 1 to 3 = a hand-checked destination, 3 the best known. Search lists the higher first.
            $t->unsignedTinyInteger('importance')->default(0)->after('checked_at');
            // Other names for it, as PlaceNames::normalize writes them, each between bars: "|boracay island|isla boracay|".
            $t->text('alias_key')->nullable()->after('name_key');
        });

        Schema::table('municipalities', function (Blueprint $t) {
            $t->string('name_key', 100)->nullable()->after('name');    // PlaceNames::key($name)
        });

        DB::table('municipalities')->select('id', 'name')->orderBy('id')->chunkById(500, function ($towns) {
            foreach ($towns as $town) {
                DB::table('municipalities')->where('id', $town->id)->update(['name_key' => PlaceNames::key($town->name)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('municipalities', function (Blueprint $t) {
            $t->dropColumn('name_key');
        });

        Schema::table('places', function (Blueprint $t) {
            $t->dropColumn(['importance', 'alias_key']);
        });
    }
};
