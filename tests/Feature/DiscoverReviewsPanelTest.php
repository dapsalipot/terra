<?php

use App\Livewire\Discover\ReviewsPanel;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Support\Visibility;
use Livewire\Livewire;

it("shows a host's written reviews when told to open, and nothing once closed", function () {
    $trip = discoverTrip();
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $trip->id, 'body' => 'Lovely climb']);

    Livewire::test(ReviewsPanel::class)
        ->assertDontSee('Lovely climb')
        ->dispatch('open-reviews', hostId: $trip->host_id)
        ->assertSet('hostId', $trip->host_id)
        ->assertSee('Lovely climb')
        ->assertSee($trip->host->name)
        ->dispatch('close-reviews')
        ->assertSet('hostId', null)
        ->assertDontSee('Lovely climb');
});

it('keeps a hidden review and the name of a trip the viewer could not find out of the panel', function () {
    $listed = discoverTrip(['title' => 'Listed Trip']);
    $private = discoverTrip(['title' => 'Private Group Trip', 'visibility' => Visibility::LINK], $listed->host);
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $listed->id, 'body' => 'About the listed one']);
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $private->id, 'body' => 'About the private one']);
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $listed->id, 'body' => 'Taken down by moderation', 'hidden_at' => now()]);

    Livewire::test(ReviewsPanel::class)
        ->dispatch('open-reviews', hostId: $listed->host_id)
        ->assertSee('About the listed one')
        ->assertSee('Listed Trip')
        ->assertSee('About the private one')
        ->assertDontSee('Private Group Trip')
        ->assertDontSee('Taken down by moderation');
});

it('refuses a user who is not a host', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    Livewire::test(ReviewsPanel::class)->dispatch('open-reviews', hostId: $joiner->id)->assertStatus(404);
});

it('names the panel after the host', function () {
    $trip = discoverTrip();

    Livewire::test(ReviewsPanel::class)
        ->dispatch('open-reviews', hostId: $trip->host_id)
        ->assertSeeHtml('aria-labelledby="reviews-title"')
        ->assertSeeHtml('id="reviews-title"')
        ->assertDontSeeHtml('aria-label="Reviews"');
});
