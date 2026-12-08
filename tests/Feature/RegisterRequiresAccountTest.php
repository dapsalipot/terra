<?php

use App\Livewire\Reservations\Register;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Livewire\Livewire;

/*
 * A registration belongs to an account. A guest is shown a wall in place of the form, with a way to sign up or log in
 * that comes back to the same page, and a booking asked for by hand (past the page) is turned away the same way.
 */

beforeEach(function () {
    $this->trip = Trip::factory()->create(['status' => 'published', 'price' => 3500, 'title' => 'Pulag Sunrise']);
    $this->departure = TripDeparture::factory()->create([
        'trip_id' => $this->trip->id, 'capacity' => 10, 'status' => 'open',
    ]);
});

/** A guest's request to book, made past the page: every box filled in. */
function guestAskingToBook(object $test)
{
    return Livewire::test(Register::class, ['trip' => $test->trip])
        ->set('contact.first_name', 'Ada')
        ->set('contact.last_name', 'Reyes')
        ->set('contact.email', 'ada@example.com')
        ->set('contact.phone', '09171234567')
        ->set('participants.0.birthday', '1998-04-02')
        ->set('participants.0.emergency_contact_name', 'Rosa Reyes')
        ->set('participants.0.emergency_contact_phone', '09171112222');
}

it('shows a guest the way in, not the form', function () {
    Livewire::test(Register::class, ['trip' => $this->trip])
        ->assertSeeHtml('dusk="account-wall"')
        ->assertSeeHtml('dusk="join-signup"')
        ->assertSeeHtml('dusk="join-login"')
        ->assertSee('Pulag Sunrise')
        ->assertDontSeeHtml('dusk="submit-registration"')
        ->assertDontSeeHtml('dusk="contact-first"')
        // nothing to tick: there is no guest booking to opt into any more
        ->assertDontSeeHtml('dusk="create-account"');
});

it('shows a signed-in joiner the form, not the wall', function () {
    Livewire::actingAs(User::factory()->create())->test(Register::class, ['trip' => $this->trip])
        ->assertSeeHtml('dusk="submit-registration"')
        ->assertDontSeeHtml('dusk="account-wall"');
});

it('sends a guest to sign up and brings them back to this page afterwards', function () {
    Livewire::test(Register::class, ['trip' => $this->trip])
        ->call('signUp')
        ->assertRedirect(route('register'));

    expect(session('url.intended'))->toBe(route('trips.join', $this->trip))
        ->and(session('status'))->toContain('Pulag Sunrise');
});

it('sends a guest to log in and brings them back to this page afterwards', function () {
    Livewire::test(Register::class, ['trip' => $this->trip])
        ->call('logIn')
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe(route('trips.join', $this->trip));
});

it('leaves the way back alone until the guest asks to sign in', function () {
    Livewire::test(Register::class, ['trip' => $this->trip])->assertOk();

    expect(session()->has('url.intended'))->toBeFalse();
});

it('books nothing for a guest who asks to review, and sends them to sign up', function () {
    guestAskingToBook($this)
        ->call('review')
        ->assertRedirect(route('register'))
        ->assertSet('showReview', false);

    expect(Reservation::count())->toBe(0);
});

it('books nothing for a guest who asks to confirm, however the request came', function () {
    guestAskingToBook($this)
        ->call('submit')
        ->assertRedirect(route('register'));

    expect(Reservation::count())->toBe(0);
});

it('lets a guest join the waitlist of a full departure, which holds no seat', function () {
    $this->departure->update(['capacity' => 1]);
    Reservation::factory()->create(['trip_departure_id' => $this->departure->id, 'party_size' => 1, 'status' => 'confirmed']);

    Livewire::test(Register::class, ['trip' => $this->trip])
        ->assertSet('soldOut', true)
        ->assertSeeHtml('dusk="waitlist-email"')
        ->assertDontSeeHtml('dusk="account-wall"');
});

it('books for the joiner signed in, as theirs', function () {
    $joiner = User::factory()->create();

    Livewire::actingAs($joiner)->test(Register::class, ['trip' => $this->trip])
        ->set('contact.first_name', 'Ada')
        ->set('contact.last_name', 'Reyes')
        ->set('contact.email', 'ada@example.com')
        ->set('contact.phone', '09171234567')
        ->set('participants.0.birthday', '1998-04-02')
        ->set('participants.0.emergency_contact_name', 'Rosa Reyes')
        ->set('participants.0.emergency_contact_phone', '09171112222')
        ->call('submit')
        ->assertRedirect();

    expect(Reservation::sole()->joiner_id)->toBe($joiner->id);
});
