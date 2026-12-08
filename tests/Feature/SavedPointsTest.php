<?php

use App\Livewire\Host\MeetupPresets;
use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

/*
 * A host keeps two lists of saved points, the places people are picked up and the places they are dropped back, a page each. Any point
 * can be marked to start every new trip already chosen.
 */

function pointsHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco'.fake()->unique()->numberBetween(1, 9999)]);
    HostProfile::factory()->for($host)->create();

    return $host;
}

function savedPoint(User $host, string $kind, string $label, array $extra = []): HostMeetupPreset
{
    return HostMeetupPreset::create(['host_id' => $host->id, 'kind' => $kind, 'label' => $label, ...$extra]);
}

it('serves a page for each list, and keeps the older address for the pickups', function () {
    $host = pointsHost();
    savedPoint($host, 'pickup', 'Cubao terminal');
    savedPoint($host, 'dropoff', 'Victory Liner Cubao');

    $this->actingAs($host)->get('/host/meetup-points')->assertOk()->assertSee('Cubao terminal')->assertDontSee('Victory Liner Cubao')
        ->assertSee('Add a pickup point');
    $this->actingAs($host)->get('/host/dropoff-points')->assertOk()->assertSee('Victory Liner Cubao')->assertDontSee('Cubao terminal')
        ->assertSee('Add a drop-off point');
});

it('escapes the ampersand in the page title once, not twice', function () {
    $this->actingAs(pointsHost())->get('/host/dropoff-points')->assertOk()
        ->assertSee('Pickup &amp; drop-off points', false)->assertDontSee('&amp;amp;', false);
});

it('shows the size of each list on its tab, and links the two pages', function () {
    $host = pointsHost();
    savedPoint($host, 'pickup', 'One');
    savedPoint($host, 'pickup', 'Two');
    savedPoint($host, 'dropoff', 'Three');

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->assertSeeInOrder(['Pickup points', '2', 'Drop-off points', '1'])
        ->assertSeeHtml('href="'.route('host.dropoff-points').'"')
        ->assertSeeHtml('href="'.route('host.meetup-presets').'"');
});

it('keeps a point in the list it was saved to', function () {
    $host = pointsHost();
    $town = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(MeetupPresets::class, ['kind' => 'dropoff'])
        ->set('label', 'Victory Liner Cubao')->set('province', 'benguet')->set('municipality_id', (string) $town->id)
        ->call('save')->assertHasNoErrors();

    expect($host->pointsOf('dropoff')->pluck('label')->all())->toBe(['Victory Liner Cubao'])
        ->and($host->pointsOf('pickup')->count())->toBe(0);
});

it('does not open, change or delete a point from the other list', function () {
    $host = pointsHost();
    $pickup = savedPoint($host, 'pickup', 'Cubao terminal');

    foreach (['edit', 'delete', 'toggleAlways'] as $action) {
        expect(fn () => Livewire::actingAs($host)->test(MeetupPresets::class, ['kind' => 'dropoff'])->call($action, $pickup->id))
            ->toThrow(ModelNotFoundException::class);
    }

    expect($pickup->fresh())->not->toBeNull()->and($pickup->fresh()->always_include)->toBeFalse();
});

it('turns "choose on every new trip" on and off from the card', function () {
    $host = pointsHost();
    $point = savedPoint($host, 'pickup', 'Cubao terminal');

    $page = Livewire::actingAs($host)->test(MeetupPresets::class)
        ->assertSeeHtml('dusk="always-'.$point->id.'"')
        ->call('toggleAlways', $point->id);
    expect($point->fresh()->always_include)->toBeTrue();

    $page->call('toggleAlways', $point->id);
    expect($point->fresh()->always_include)->toBeFalse();
});

it('saves the toggle with the point, and loads it when the point is edited', function () {
    $host = pointsHost();
    $town = townIn('benguet', 'Kabayan');

    $page = Livewire::actingAs($host)->test(MeetupPresets::class)
        ->set('label', 'Cubao terminal')->set('province', 'benguet')->set('municipality_id', (string) $town->id)
        ->set('always', true)->call('save')->assertHasNoErrors();

    $point = $host->pointsOf('pickup')->sole();
    expect($point->always_include)->toBeTrue();

    $page->call('edit', $point->id)->assertSet('always', true)->call('cancel')->assertSet('always', false);
});

it('refuses a list that does not exist', function () {
    $host = pointsHost();

    Livewire::actingAs($host)->test(MeetupPresets::class, ['kind' => 'layover'])->assertStatus(404);
});

it('searches and filters inside the list it is on only', function () {
    $host = pointsHost();
    savedPoint($host, 'pickup', 'Cubao terminal');
    savedPoint($host, 'dropoff', 'Cubao return');

    Livewire::actingAs($host)->test(MeetupPresets::class, ['kind' => 'dropoff'])
        ->set('search', 'cubao')->assertSee('Cubao return')->assertDontSee('Cubao terminal');
});

it('leaves what was saved before the lists existed with the pickups, not chosen for new trips', function () {
    $host = pointsHost();
    // a row written the way the old page wrote it: no kind, no toggle
    $id = DB::table('host_meetup_presets')->insertGetId(['host_id' => $host->id, 'label' => 'Old spot', 'created_at' => now(), 'updated_at' => now()]);

    $old = HostMeetupPreset::find($id);
    expect($old->kind)->toBe('pickup')->and($old->always_include)->toBeFalse();
});
