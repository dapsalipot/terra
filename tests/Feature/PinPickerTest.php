<?php

use App\Livewire\Host\MeetupPresets;
use App\Models\HostProfile;
use App\Models\User;
use Livewire\Livewire;

/*
 * The map pin picker lives in the browser (it needs Google's script and a real key), so what is tested here is the markup the server hands
 * it: the picker is there only with a key, and the two coordinate boxes a host can type into are always there.
 */

function pickerHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'pickerco']);
    HostProfile::factory()->for($host)->create();

    return $host;
}

it('draws the pin picker, with the coordinate boxes tucked under it, when there is a Maps key', function () {
    config(['services.google.maps_key' => 'KEY1']);

    Livewire::actingAs(pickerHost())->test(MeetupPresets::class)->call('create')
        ->assertSeeHtml('pinPicker')
        ->assertSee('Enter coordinates yourself')
        ->assertSee('Search for the spot')
        ->assertSeeHtml('dusk="spot-lat"')
        ->assertSeeHtml('dusk="spot-lng"')
        ->assertSee('Open Google Maps');
});

it('is the plain coordinate form when there is no Maps key', function () {
    config(['services.google.maps_key' => null]);

    Livewire::actingAs(pickerHost())->test(MeetupPresets::class)->call('create')
        ->assertDontSeeHtml('pinPicker')
        ->assertDontSee('Enter coordinates yourself')
        ->assertDontSee('Search for the spot')
        ->assertSeeHtml('dusk="spot-lat"')
        ->assertSee('Open Google Maps');
});
