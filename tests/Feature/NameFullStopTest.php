<?php

use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Host\Dashboard as HostDashboard;
use App\Mail\BookingMail;
use App\Models\HostProfile;
use App\Models\User;
use Livewire\Livewire;

/*
 * A sentence that ends on somebody's name does not get a second full stop when the name brings its own: "Habagat Trail Co.", "Cruz Jr.".
 */

it('greets a host whose name ends in a full stop with one full stop', function () {
    $host = User::factory()->create(['role' => 'host', 'handle' => 'habagat', 'name' => 'Habagat Trail Co.']);
    HostProfile::factory()->for($host)->create();

    Livewire::actingAs($host)->test(HostDashboard::class)
        ->assertSee('Welcome back, Habagat Trail Co.')
        ->assertDontSee('Co..');
});

it('ends an email sentence on such a name with one full stop', function (string $kind) {
    $departure = journeyDeparture();
    $departure->trip->host->update(['name' => 'Habagat Trail Co.']);
    $html = (new BookingMail(journeyBooking([], $departure), $kind))->render();

    expect($html)->toContain('Habagat Trail Co.')->not->toContain('Co..');
})->with(['received', 'receipt', 'moved']);

it('ends an admin notice on such a name with one full stop', function () {
    $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Juan Cruz Jr.']);

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(AdminDashboard::class)
        ->call('premiumOn', $joiner->id)
        ->assertDispatched('notify', 'Premium is on for Juan Cruz Jr.')
        ->call('premiumOff', $joiner->id)
        ->assertDispatched('notify', 'Premium is off for Juan Cruz Jr.');
});
