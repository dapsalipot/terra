<?php

use App\Livewire\Host\MeetupPresets;
use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

function presetHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
    HostProfile::factory()->for($host)->create();

    return $host;
}

it('blocks joiners from the meetup preset page', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    $this->actingAs($joiner)->get('/host/meetup-points')->assertForbidden();
});

it('lets a host save a meetup preset', function () {
    $host = presetHost();
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->set('label', 'Cubao terminal')
        ->set('address', 'EDSA cor. Aurora Blvd')
        ->set('province', 'benguet')
        ->set('municipality_id', (string) $kabayan->id)
        ->set('lat', '14.6220')
        ->set('lng', '121.0530')
        ->set('note', 'Look for the blue van')
        ->call('save')
        ->assertHasNoErrors();

    $preset = $host->meetupPresets()->sole();

    expect($preset->label)->toBe('Cubao terminal')
        ->and($preset->municipality_id)->toBe($kabayan->id)
        ->and((float) $preset->lat)->toBe(14.6220);
});

it('asks for a province and a town, and refuses a town outside the province', function () {
    $host = presetHost();
    $itogon = townIn('benguet', 'Itogon');

    Livewire::actingAs($host)->test(MeetupPresets::class)->set('label', 'Cubao terminal')->call('save')
        ->assertHasErrors(['province' => 'required', 'municipality_id' => 'required'])
        ->set('province', 'palawan')->set('municipality_id', (string) $itogon->id)->call('save')
        ->assertHasErrors(['municipality_id']);

    expect(HostMeetupPreset::count())->toBe(0);
});

it('loads the town when a preset is edited, and clears it on cancel', function () {
    $host = presetHost();
    $kabayan = townIn('benguet', 'Kabayan');
    $preset = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Baguio terminal', 'municipality_id' => $kabayan->id]);

    Livewire::actingAs($host)->test(MeetupPresets::class)->call('edit', $preset->id)
        ->assertSet('province', 'benguet')->assertSet('municipality_id', (string) $kabayan->id)
        ->call('cancel')->assertSet('province', '')->assertSet('municipality_id', '');
});

it('still lists an old preset without a town by its address, and shows the town after the address of one that has', function () {
    $host = presetHost();
    HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Old spot', 'address' => 'By the gate']);
    HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'New spot', 'address' => 'Gate 3', 'municipality_id' => townIn('benguet', 'Kabayan')->id]);

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->assertSee('Old spot')->assertSee('By the gate')->assertSee('Gate 3, Kabayan, Benguet');
});

it('asks for a town when an old preset without one is saved again', function () {
    $host = presetHost();
    $old = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Old spot', 'address' => 'By the gate']);

    Livewire::actingAs($host)->test(MeetupPresets::class)->call('edit', $old->id)
        ->assertSet('province', '')->assertSet('municipality_id', '')
        ->call('save')->assertHasErrors(['province', 'municipality_id']);
});

it('only shows a host their own presets', function () {
    $mine = presetHost();
    $other = User::factory()->create(['role' => 'host', 'handle' => 'sunchaser']);
    HostProfile::factory()->for($other)->create();

    HostMeetupPreset::create(['host_id' => $mine->id, 'label' => 'Mine']);
    HostMeetupPreset::create(['host_id' => $other->id, 'label' => 'Theirs']);

    Livewire::actingAs($mine)->test(MeetupPresets::class)
        ->assertSee('Mine')
        ->assertDontSee('Theirs');
});

it('refuses to delete another hosts preset', function () {
    $mine = presetHost();
    $other = User::factory()->create(['role' => 'host', 'handle' => 'sunchaser']);
    $theirs = HostMeetupPreset::create(['host_id' => $other->id, 'label' => 'Theirs']);

    // findOrFail on the host-scoped relation throws rather than returning a 404 response,
    // because the call happens inside a Livewire component method, not an HTTP route.
    try {
        Livewire::actingAs($mine)->test(MeetupPresets::class)->call('delete', $theirs->id);
        $this->fail('A host was able to delete another host’s preset.');
    } catch (ModelNotFoundException) {
        // expected
    }

    expect(HostMeetupPreset::find($theirs->id))->not->toBeNull();
});

it('rejects coordinates outside the valid range with a friendly message', function () {
    $host = presetHost();

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->set('label', 'Nowhere')
        ->set('lat', '999')
        ->call('save')
        ->assertHasErrors(['lat']);
});

it('keeps the form out of the page until Add a spot is pressed, then opens it empty with the Google Maps button', function () {
    $host = presetHost();

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->assertSet('open', false)
        ->assertDontSee('Open Google Maps')
        ->call('create')
        ->assertSet('open', true)
        ->assertSet('label', '')
        ->assertSee('Add a pickup point')
        ->assertSee('Open Google Maps')
        ->assertSeeHtml('https://www.google.com/maps');
});

it('opens a spot in the dialog to edit, shows its photo, and starts the next Add a spot empty', function () {
    $host = presetHost();
    $kabayan = townIn('benguet', 'Kabayan');
    $preset = HostMeetupPreset::create([
        'host_id' => $host->id, 'label' => 'Baguio terminal', 'municipality_id' => $kabayan->id,
        'image' => 'meetups/terminal.jpg', 'lat' => 16.4, 'lng' => 120.6,
    ]);

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->call('edit', $preset->id)
        ->assertSet('open', true)
        ->assertSet('label', 'Baguio terminal')
        ->assertSee('Edit pickup point')
        ->assertSee('Save changes')
        ->assertSee('This is the photo now.')
        ->call('create')
        ->assertSet('open', true)
        ->assertSet('editingId', null)
        ->assertSet('label', '')
        ->assertSet('lat', '')
        ->assertSee('Add a pickup point');
});

it('shuts the dialog on cancel and clears what was typed and any error', function () {
    $host = presetHost();

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->call('create')
        ->set('label', 'Half typed')
        ->call('save')
        ->assertHasErrors(['province'])
        ->call('cancel')
        ->assertSet('open', false)
        ->assertSet('label', '')
        ->assertHasNoErrors();
});

it('closes the dialog and says so when a spot is saved, and the spot is a card', function () {
    $host = presetHost();
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->call('create')
        ->set('label', 'Cubao terminal')
        ->set('province', 'benguet')
        ->set('municipality_id', (string) $kabayan->id)
        ->set('lat', '14.6220')
        ->set('lng', '121.0530')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('open', false)
        ->assertDispatched('notify', 'Pickup point saved.')
        ->assertSee('Cubao terminal')
        ->assertSee('Kabayan, Benguet')
        ->assertSeeHtml('https://www.google.com/maps/search/?api=1&amp;query=14.622%2C121.053');
});

it('keeps the dialog open with its errors when a spot cannot be saved', function () {
    $host = presetHost();

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->call('create')
        ->call('save')
        ->assertSet('open', true)
        ->assertHasErrors(['label', 'province', 'municipality_id']);
});

it('deletes a spot from its card and says so', function () {
    $host = presetHost();
    $preset = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Gone soon']);

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->assertSee('Gone soon')
        ->call('delete', $preset->id)
        ->assertDispatched('notify', 'Pickup point deleted.')
        ->assertDontSee('Gone soon')
        ->assertSee('No pickup points yet.');

    expect(HostMeetupPreset::count())->toBe(0);
});
