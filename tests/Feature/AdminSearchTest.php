<?php

use App\Livewire\Admin\Dashboard;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The admin lists find a row by what the row shows, not by one column: a trip by its host and its places, a host by its
 * @handle, a review by who wrote it and what it is about, a place by its town and province.
 */

function searchDesk(string $tab): Testable
{
    return Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->set('tab', $tab);
}

function searchHostNamed(string $name, string $handle): User
{
    $host = newWizardHost();
    $host->forceFill(['name' => $name, 'handle' => $handle])->save();

    return $host;
}

function searchReview(User $joiner, Model $about, int $stars, string $body = ''): Review
{
    return Review::create([
        'reviewable_type' => $about::class, 'reviewable_id' => $about->id,
        'joiner_id' => $joiner->id, 'rating' => $stars, 'body' => $body ?: null,
    ]);
}

it('finds a trip by its title, its host, its place or a stop on the way', function () {
    $ridge = searchHostNamed('Ridgeline Outfitters', 'ridgeline');
    $coast = searchHostNamed('Coastwise Club', 'coastwise');
    $pulag = Trip::factory()->published()->create(['host_id' => $ridge->id, 'title' => 'Dawn climb', 'place_id' => Place::factory()->create(['name' => 'Mount Pulag'])]);
    $surf = Trip::factory()->published()->create(['host_id' => $coast->id, 'title' => 'Surf week', 'place_id' => Place::factory()->create(['name' => 'Cloud Nine'])]);
    $surf->syncDestinations([
        ['place_id' => $surf->place_id, 'days' => ['Day one']],
        ['place_id' => Place::factory()->create(['name' => 'Sugba Lagoon'])->id, 'days' => ['Day two']],
    ]);

    $desk = searchDesk('trips');

    $desk->set('search', 'dawn')->assertSeeHtml('dusk="admin-trip-'.$pulag->id.'"')->assertDontSeeHtml('dusk="admin-trip-'.$surf->id.'"');
    $desk->set('search', 'ridgeline')->assertSeeHtml('dusk="admin-trip-'.$pulag->id.'"')->assertDontSeeHtml('dusk="admin-trip-'.$surf->id.'"');
    $desk->set('search', 'mount pulag')->assertSeeHtml('dusk="admin-trip-'.$pulag->id.'"')->assertDontSeeHtml('dusk="admin-trip-'.$surf->id.'"');
    $desk->set('search', 'sugba')->assertSeeHtml('dusk="admin-trip-'.$surf->id.'"')->assertDontSeeHtml('dusk="admin-trip-'.$pulag->id.'"');
});

it('finds a host by name, email or @handle', function () {
    $ridge = searchHostNamed('Ridgeline Outfitters', 'ridgeline');
    $coast = searchHostNamed('Coastwise Club', 'coastwise');

    $desk = searchDesk('hosts');

    $desk->set('search', '@coastwise')->assertSeeHtml('dusk="admin-host-'.$coast->id.'"')->assertDontSeeHtml('dusk="admin-host-'.$ridge->id.'"');
    $desk->set('search', 'coastwise')->assertSeeHtml('dusk="admin-host-'.$coast->id.'"')->assertDontSeeHtml('dusk="admin-host-'.$ridge->id.'"');
    $desk->set('search', 'Outfitters')->assertSeeHtml('dusk="admin-host-'.$ridge->id.'"')->assertDontSeeHtml('dusk="admin-host-'.$coast->id.'"');
    $desk->set('search', $ridge->email)->assertSeeHtml('dusk="admin-host-'.$ridge->id.'"')->assertDontSeeHtml('dusk="admin-host-'.$coast->id.'"');
});

it('finds a review by its words, by who wrote it and by what it is about', function () {
    $ridge = searchHostNamed('Ridgeline Outfitters', 'ridgeline');
    $trip = Trip::factory()->published()->create(['host_id' => $ridge->id, 'title' => 'Dawn climb']);
    $place = Place::factory()->create(['name' => 'Mount Ulap']);
    $ana = User::factory()->create(['role' => 'joiner', 'name' => 'Ana Dela Cruz']);
    $ben = User::factory()->create(['role' => 'joiner', 'name' => 'Ben Santos']);

    $aboutTrip = searchReview($ana, $trip, 5, 'Cold but worth it');
    $aboutHost = searchReview($ben, $ridge, 4, 'Great guide');
    $aboutPlace = searchReview($ben, $place, 3, 'Windy');

    $desk = searchDesk('reviews');
    $row = fn (Review $r) => 'dusk="admin-review-'.$r->id.'"';

    $desk->set('search', 'worth it')->assertSeeHtml($row($aboutTrip))->assertDontSeeHtml($row($aboutHost))->assertDontSeeHtml($row($aboutPlace));
    $desk->set('search', 'dela cruz')->assertSeeHtml($row($aboutTrip))->assertDontSeeHtml($row($aboutHost));
    $desk->set('search', 'dawn climb')->assertSeeHtml($row($aboutTrip))->assertDontSeeHtml($row($aboutHost))->assertDontSeeHtml($row($aboutPlace));
    $desk->set('search', 'ridgeline')->assertSeeHtml($row($aboutHost))->assertDontSeeHtml($row($aboutTrip));
    $desk->set('search', 'ulap')->assertSeeHtml($row($aboutPlace))->assertDontSeeHtml($row($aboutTrip))->assertDontSeeHtml($row($aboutHost));
});

it('narrows reviews to the low-rated ones, with a count', function () {
    $host = searchHostNamed('Ridgeline Outfitters', 'ridgeline');
    // a joiner reviews a host once
    [$one, $two, $three] = User::factory()->count(3)->create(['role' => 'joiner'])->all();
    $low = searchReview($one, $host, 1, 'Late and rude');
    $edge = searchReview($two, $host, 2, 'Not great');
    $high = searchReview($three, $host, 3, 'Fine');

    searchDesk('reviews')
        ->assertSeeHtml('dusk="filter-low"')
        ->set('filter', 'low')
        ->assertSeeHtml('dusk="admin-review-'.$low->id.'"')->assertSeeHtml('dusk="admin-review-'.$edge->id.'"')
        ->assertDontSeeHtml('dusk="admin-review-'.$high->id.'"')
        ->assertViewHas('filterCounts', fn ($counts) => $counts['low'] === 2 && $counts['all'] === 3);
});

it('says no review is rated low when none is', function () {
    $host = searchHostNamed('Ridgeline Outfitters', 'ridgeline');
    searchReview(User::factory()->create(['role' => 'joiner']), $host, 5, 'Perfect');

    searchDesk('reviews')->set('filter', 'low')->assertSee('No review is rated low');
});

it('finds a place by its town and its province as well as its name', function () {
    $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
    $legazpi = Municipality::factory()->inProvince('albay')->create(['name' => 'Legazpi City']);
    $added = fn (string $name, Municipality $town) => Place::factory()->inMunicipality($town)->create(['name' => $name, 'added_by' => newWizardHost()->id, 'added_at' => now()]);
    $ulap = $added('Mt. Ulap', $kabayan);
    $mayon = $added('Mayon Viewpoint', $legazpi);

    $desk = searchDesk('places');
    $row = fn (Place $p) => 'dusk="admin-place-'.$p->id.'"';

    $desk->set('search', 'ulap')->assertSeeHtml($row($ulap))->assertDontSeeHtml($row($mayon));
    $desk->set('search', 'kabayan')->assertSeeHtml($row($ulap))->assertDontSeeHtml($row($mayon));
    $desk->set('search', 'benguet')->assertSeeHtml($row($ulap))->assertDontSeeHtml($row($mayon));
    $desk->set('search', 'albay')->assertSeeHtml($row($mayon))->assertDontSeeHtml($row($ulap));
});
