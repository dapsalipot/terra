<?php

use App\Livewire\Host\Trips\Create;
use App\Models\HostProfile;
use App\Models\Place;
use App\Models\User;
use Livewire\Livewire;

/*
 * What the new-trip wizard shows and asks, not what it saves: another stop is a question behind a ghost button, the trail grade is
 * one strip from 1 to 9, the money step reads as a payment schedule with a place to send it, and no placeholder assumes one mountain.
 */

function lookHost(?array $methods = null): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'lookhost', 'name' => 'Look Host']);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP', 'payment_methods' => $methods ?? []]);

    return $host;
}

it('asks about another stop instead of showing the search once there is one', function () {
    $host = lookHost();
    $place = Place::factory()->create(['name' => 'Mount Pulag', 'category' => 'hike']);

    // with nothing chosen yet the search is the whole step, so there is nothing to ask about
    $blank = Livewire::actingAs($host)->test(Create::class);
    $blank->assertDontSeeHtml('dusk="add-stop"')->assertDontSee('Add another stop');

    $blank->call('addDestination', $place->id)
        ->assertSeeHtml('dusk="add-stop"')
        ->assertSee('Add another stop')
        ->assertSee('only if you go somewhere else too');
});

it('offers the trail grade as one strip from 1 to 9 in three bands', function () {
    $host = lookHost();
    $place = Place::factory()->create(['name' => 'Mount Pulag', 'category' => 'hike']);

    $html = Livewire::actingAs($host)->test(Create::class)->call('addDestination', $place->id)->html();

    foreach (range(1, 9) as $n) {
        expect($html)->toContain('dusk="hike-difficulty-'.$n.'-'.$place->id.'"');
    }

    expect($html)->toContain('hike-grade-strip-'.$place->id)
        ->and($html)->toContain('Minor')->toContain('Major')->toContain('Hardcore');
});

it('names no one mountain or city in what it asks the host to type', function () {
    $host = lookHost();
    $place = Place::factory()->create(['name' => 'Mount Pulag', 'category' => 'hike']);

    $test = Livewire::actingAs($host)->test(Create::class)->call('addDestination', $place->id);
    $pages = [$test->html()];

    foreach ([2, 3, 4] as $step) {
        $pages[] = $test->call('goToStep', $step)->html();
    }

    foreach ($pages as $html) {
        expect($html)->not->toContain('Cubao')
            ->not->toContain('EDSA')
            ->not->toContain('Manila round trip')
            ->not->toContain('blue van')
            ->not->toContain('Meet-up, travel');
    }
});

it('reads the money step as a schedule and says where the money goes', function () {
    $host = lookHost([['label' => 'GCash', 'name' => 'Juan Dela Cruz', 'detail' => '0917 000 0000', 'qr' => null]]);
    $place = Place::factory()->create();

    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->call('goToStep', 2)
        ->set('price', '2000')
        ->set('deposit', '500')
        ->assertSeeHtml('dusk="payment-statement"')
        ->assertSee('Down payment')->assertSee('PHP 500')
        ->assertSee('Balance')->assertSee('PHP 1,500')
        ->assertSee('Total per person')->assertSee('PHP 2,000')
        ->assertSee('Joiners pay to')->assertSee('GCash')->assertSee('Juan Dela Cruz')
        ->assertDontSee('Required before this trip shows to anyone.');
});

it('says payment details are required, and links to them, when the host has none', function () {
    $host = lookHost([]);
    $place = Place::factory()->create();

    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->call('goToStep', 2)
        ->set('price', '2000')
        ->assertSee('Required before this trip shows to anyone.')
        ->assertSeeHtml('dusk="statement-add-payment"')
        ->assertSeeHtml('/host/profile#getting-paid');
});
