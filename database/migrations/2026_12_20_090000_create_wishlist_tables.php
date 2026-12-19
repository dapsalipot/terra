<?php

use App\Services\WishlistService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row for each thing a joiner saved: a place or a province, never both.
        Schema::create('wishlist_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('province', 40)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'place_id']);
            $table->unique(['user_id', 'province']);
        });

        // A row says the joiner has been told about this date, however it happened, so it is never emailed again.
        Schema::create('wishlist_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'trip_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('wishlist_emails')->default(true);
        });

        // Nothing already listed for a follow that exists today is ever emailed. On a new database there is none.
        app(WishlistService::class)->baselineFollows();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('wishlist_emails');
        });
        Schema::dropIfExists('wishlist_alerts');
        Schema::dropIfExists('wishlist_places');
    }
};
