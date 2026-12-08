<?php

use App\Livewire\Host\MeetupPresets;
use App\Models\HostMeetupPreset;
use App\Models\User;
use Livewire\Livewire;

/*
 * Meetup points finds a spot by what a host remembers of it (its name, the street, the town or province, the note) and
 * narrows the list to the spots with a map pin or without.
 */

function savedSpot(User $host, string $label, array $attrs = []): HostMeetupPreset
{
    return HostMeetupPreset::create(['host_id' => $host->id, 'label' => $label] + $attrs);
}

it('lists every spot until something is typed or picked', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');
    savedSpot($host, 'Baguio Victory Liner');

    Livewire::actingAs($host)->test(MeetupPresets::class)
        ->assertSee('Cubao terminal')->assertSee('Baguio Victory Liner')
        ->assertSeeHtml('dusk="search"')->assertSeeHtml('dusk="filter-pinned"');
});

it('finds a spot by its name', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');
    savedSpot($host, 'Baguio Victory Liner');

    Livewire::actingAs($host)->test(MeetupPresets::class)->set('search', 'cuba')
        ->assertSee('Cubao terminal')->assertDontSee('Baguio Victory Liner');
});

it('finds a spot by its town and its province', function () {
    $host = newWizardHost();
    savedSpot($host, 'North stop', ['municipality_id' => townIn('benguet', 'Kabayan')->id]);
    savedSpot($host, 'South stop', ['municipality_id' => townIn('albay', 'Legazpi City')->id]);

    $page = Livewire::actingAs($host)->test(MeetupPresets::class);

    $page->set('search', 'kabayan')->assertSee('North stop')->assertDontSee('South stop');
    $page->set('search', 'albay')->assertSee('South stop')->assertDontSee('North stop');
    $page->set('search', 'legazpi albay')->assertSee('South stop')->assertDontSee('North stop');
});

it('finds a spot by its street and its note', function () {
    $host = newWizardHost();
    savedSpot($host, 'Meet one', ['address' => 'EDSA cor. Aurora Blvd', 'note' => 'Look for the blue van']);
    savedSpot($host, 'Meet two', ['address' => 'Magsaysay Ave', 'note' => 'By the bakery']);

    $page = Livewire::actingAs($host)->test(MeetupPresets::class);

    $page->set('search', 'aurora')->assertSee('Meet one')->assertDontSee('Meet two');
    $page->set('search', 'blue van')->assertSee('Meet one')->assertDontSee('Meet two');
    $page->set('search', 'bakery')->assertSee('Meet two')->assertDontSee('Meet one');
});

it('narrows to the spots with a map pin, or without one', function () {
    $host = newWizardHost();
    savedSpot($host, 'Pinned spot', ['lat' => 14.622, 'lng' => 121.053]);
    savedSpot($host, 'Half a pin', ['lat' => 14.622]);
    savedSpot($host, 'Bare spot');

    $page = Livewire::actingAs($host)->test(MeetupPresets::class);

    // the chips say how many are in each, so "No pin 2" can be read without opening it
    $page->assertSeeHtml('dusk="filter-pinned"')->assertSeeInOrder(['All', '3', 'Pinned', '1', 'No pin', '2']);

    $page->set('filter', 'pinned')->assertSee('Pinned spot')->assertDontSee('Bare spot')->assertDontSee('Half a pin');
    $page->set('filter', 'unpinned')->assertSee('Bare spot')->assertSee('Half a pin')->assertDontSee('Pinned spot');
    $page->set('filter', 'all')->assertSee('Pinned spot')->assertSee('Bare spot');
});

it('applies the search and the pick together', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao pinned', ['lat' => 14.622, 'lng' => 121.053]);
    savedSpot($host, 'Cubao bare');
    savedSpot($host, 'Baguio pinned', ['lat' => 16.4, 'lng' => 120.6]);

    Livewire::actingAs($host)->test(MeetupPresets::class)->set('search', 'cubao')->set('filter', 'pinned')
        ->assertSee('Cubao pinned')->assertDontSee('Cubao bare')->assertDontSee('Baguio pinned');
});

it('reads a pick it does not know as all of them', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');

    // an address can say anything
    Livewire::actingAs($host)->test(MeetupPresets::class)->set('filter', 'bogus')
        ->assertSee('Cubao terminal')->assertOk();
});

it('says nothing matched, with a way back to every spot', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');

    Livewire::actingAs($host)->test(MeetupPresets::class)->set('search', 'zzz')
        ->assertSee('No pickup point matches')->assertSee('zzz')->assertDontSee('Cubao terminal')
        ->assertSeeHtml('dusk="clear-search"')
        ->call('clear')->assertSet('search', '')->assertSet('filter', 'all')->assertSee('Cubao terminal');
});

it('says so when no spot has a pin, rather than that nothing matched', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');

    Livewire::actingAs($host)->test(MeetupPresets::class)->set('filter', 'pinned')
        ->assertSee('No pickup point has a map pin yet')->assertDontSee('No pickup point matches');
});

it('draws no search or chips before there is a spot', function () {
    Livewire::actingAs(newWizardHost())->test(MeetupPresets::class)
        ->assertSee('No pickup points yet.')->assertDontSeeHtml('dusk="search"')->assertDontSeeHtml('dusk="filter-pinned"');
});

it('shows a spot just added even when what was typed would have left it out', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(MeetupPresets::class)->set('search', 'cubao')->set('filter', 'pinned')
        ->call('create')
        ->set('label', 'Baguio Victory Liner')
        ->set('province', 'benguet')->set('municipality_id', (string) $kabayan->id)
        ->call('save')->assertHasNoErrors()
        ->assertSet('search', '')->assertSet('filter', 'all')
        ->assertSee('Baguio Victory Liner')->assertSee('Cubao terminal');
});

it('opens a spot for editing even when the search has left it out', function () {
    $host = newWizardHost();
    $spot = savedSpot($host, 'Cubao terminal', ['image' => 'meetups/cubao.jpg']);
    savedSpot($host, 'Baguio Victory Liner');

    // the dialog still shows the spot's own photo, though the list behind it no longer has the spot
    Livewire::actingAs($host)->test(MeetupPresets::class)->call('edit', $spot->id)
        ->set('search', 'baguio')
        ->assertSet('label', 'Cubao terminal')->assertSet('editingId', $spot->id)
        ->assertSee('This is the photo now');
});

it('keeps the search in the address, so a reload finds the same spots', function () {
    $host = newWizardHost();
    savedSpot($host, 'Cubao terminal');
    savedSpot($host, 'Baguio Victory Liner');

    $this->actingAs($host)->get('/host/meetup-points?q=baguio')
        ->assertOk()->assertSee('Baguio Victory Liner')->assertDontSee('Cubao terminal');
});
