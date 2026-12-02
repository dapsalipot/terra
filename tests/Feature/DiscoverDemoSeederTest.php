<?php

use App\Models\Post;
use App\Models\TripPhoto;
use Database\Seeders\DiscoverDemoSeeder;
use Illuminate\Support\Facades\Storage;

it('can be run twice without adding photos or posts again', function () {
    Storage::fake('public');
    foreach (range(1, 4) as $n) {
        discoverTrip();
    }

    $this->seed(DiscoverDemoSeeder::class);
    $photos = TripPhoto::count();
    $posts = Post::where('in_discover', true)->count();

    expect($photos)->toBeGreaterThan(0)->and($posts)->toBeGreaterThan(0);

    $this->seed(DiscoverDemoSeeder::class);

    expect(TripPhoto::count())->toBe($photos)
        ->and(Post::where('in_discover', true)->count())->toBe($posts);
});
