<?php

use App\Mail\MagicLinkMail;
use App\Models\MagicLink;
use App\Models\Reservation;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Services\RegistrationService;
use App\Support\AccountOutcome;
use Illuminate\Support\Facades\Mail;

it('signs a user in through a login link', function () {
    $user = User::factory()->create(['role' => 'joiner', 'password' => null]);
    ['url' => $url] = app(MagicLinkService::class)->issue('login', ['user_id' => $user->id]);

    $this->get($url)->assertRedirect();

    expect(auth()->id())->toBe($user->id);
});

it('refuses a consumed login link the second time', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    ['url' => $url] = app(MagicLinkService::class)->issue('login', ['user_id' => $user->id]);

    $this->get($url);
    auth()->logout();
    $this->get($url)
        ->assertRedirect(route('login'))
        // Names what the log-in page offers: no page has a form to ask for another link.
        ->assertSessionHas('status', 'That link has expired or was already used. Sign in below, or use Forgot your password to set one.');

    expect(auth()->check())->toBeFalse();
});

it('refuses an expired login link', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    ['url' => $url] = app(MagicLinkService::class)->issue('login', ['user_id' => $user->id]);

    $this->travel(31)->minutes();

    $this->get($url)->assertRedirect(route('login'));

    expect(auth()->check())->toBeFalse();
});

it('attaches a booking to its owner through an attach link', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    $reservation = Reservation::factory()->create(['joiner_id' => null]);

    ['url' => $url] = app(MagicLinkService::class)->issue('attach', [
        'user_id' => $user->id,
        'reservation_id' => $reservation->id,
    ]);

    $this->get($url)->assertRedirect(route('reservations.show', ['token' => $reservation->public_token]));

    expect($reservation->fresh()->joiner_id)->toBe($user->id)
        ->and(auth()->id())->toBe($user->id);
});

it('will not hand a booking to a link with no user attached', function () {
    // An invite-style link (Spec 2) carries no user_id and must never authenticate or attach.
    $reservation = Reservation::factory()->create(['joiner_id' => null]);

    ['url' => $url] = app(MagicLinkService::class)->issue('attach', [
        'email' => 'stranger@example.com',
        'reservation_id' => $reservation->id,
    ]);

    $this->get($url);

    expect(auth()->check())->toBeFalse()
        ->and($reservation->fresh()->joiner_id)->toBeNull();
});

/*
 * A signed-in joiner holds one live booking per departure, and registering enforces it. A guest booking reaching an
 * account through a link is the other way in, so it keeps the rule: what would break it stays a guest booking, open by its
 * own link.
 */
function guestBookingOn(TripDeparture $departure, array $attributes = []): Reservation
{
    return Reservation::factory()->for($departure, 'departure')->create($attributes + [
        'joiner_id' => null, 'status' => 'pending', 'party_size' => 1, 'contact_email' => 'maria@example.com',
    ]);
}

function attachLinkFor(User $user, Reservation $reservation): string
{
    return app(MagicLinkService::class)->issue('attach', [
        'user_id' => $user->id, 'email' => 'maria@example.com', 'reservation_id' => $reservation->id,
    ])['url'];
}

function liveSeatsOn(User $user, TripDeparture $departure): int
{
    return Reservation::where('joiner_id', $user->id)->where('trip_departure_id', $departure->id)
        ->whereIn('status', Reservation::HOLDING)->count();
}

it('leaves a second live booking on a departure the account already holds as a guest booking', function () {
    $user = User::factory()->create(['role' => 'joiner', 'email' => 'maria@example.com']);
    $departure = TripDeparture::factory()->create();
    guestBookingOn($departure, ['joiner_id' => $user->id, 'status' => 'confirmed']);
    $duplicate = guestBookingOn($departure);
    $elsewhere = guestBookingOn(TripDeparture::factory()->create());

    // The link is for the duplicate, which is the one that must not attach; the rest still do.
    $this->get(attachLinkFor($user, $duplicate))->assertRedirect(route('reservations.show', ['token' => $duplicate->public_token]));

    expect($duplicate->fresh()->joiner_id)->toBeNull()
        ->and($elsewhere->fresh()->joiner_id)->toBe($user->id)
        ->and(liveSeatsOn($user, $departure))->toBe(1);
});

it('attaches one of two live guest bookings on the same departure, the one the link is for', function () {
    $user = User::factory()->create(['role' => 'joiner', 'email' => 'maria@example.com']);
    $departure = TripDeparture::factory()->create();
    $first = guestBookingOn($departure);
    $second = guestBookingOn($departure);

    $this->get(attachLinkFor($user, $second));

    expect($second->fresh()->joiner_id)->toBe($user->id)
        ->and($first->fresh()->joiner_id)->toBeNull()
        ->and(liveSeatsOn($user, $departure))->toBe(1);
});

it('still attaches a cancelled booking, which holds no seat, on a departure the account holds', function () {
    $user = User::factory()->create(['role' => 'joiner', 'email' => 'maria@example.com']);
    $departure = TripDeparture::factory()->create();
    guestBookingOn($departure, ['joiner_id' => $user->id, 'status' => 'confirmed']);
    $past = guestBookingOn($departure, ['status' => 'cancelled']);

    $this->get(attachLinkFor($user, $past));

    expect($past->fresh()->joiner_id)->toBe($user->id)
        ->and(liveSeatsOn($user, $departure))->toBe(1);
});

it('does not take a booking from another account', function () {
    $user = User::factory()->create(['role' => 'joiner', 'email' => 'maria@example.com']);
    $someoneElse = User::factory()->create(['role' => 'joiner']);
    $theirs = guestBookingOn(TripDeparture::factory()->create(), ['joiner_id' => $someoneElse->id]);

    $this->get(attachLinkFor($user, $theirs));

    expect($theirs->fresh()->joiner_id)->toBe($someoneElse->id);
});

it('emails a sign-in link on request', function () {
    Mail::fake();
    $user = User::factory()->create(['role' => 'joiner']);

    $this->post(route('magic.send'), ['email' => $user->email])->assertRedirect();

    Mail::assertSent(MagicLinkMail::class);
});

it('does not reveal whether an address is registered', function () {
    Mail::fake();

    $this->post(route('magic.send'), ['email' => 'nobody@example.com'])
        ->assertRedirect()
        ->assertSessionHas('status');

    Mail::assertNothingSent();
});

it('still issues sign-in links even though the login page no longer offers a form', function () {
    // The login-page form was removed in favour of social sign-in, but the mechanism is still
    // load-bearing: it backs the post-registration email and booking attachment.
    Mail::fake();
    $user = User::factory()->create(['role' => 'joiner']);

    $this->post(route('magic.send'), ['email' => $user->email])->assertRedirect();

    Mail::assertSent(MagicLinkMail::class);
    expect(MagicLink::where('purpose', 'login')->count())->toBe(1);
});

it('does not lose a booking when the mail transport fails', function () {
    // The send happens inside register()'s transaction, so an uncaught transport error would
    // roll back the reservation and its traveller rows. The booking must survive.
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp is down'));

    $departure = TripDeparture::factory()->create(['capacity' => 5]);

    $result = app(RegistrationService::class)->register($departure, [
        'party_size' => 1,
        'contact' => [
            'first_name' => 'Ada', 'middle_name' => null, 'last_name' => 'Reyes',
            'email' => 'ada@example.com', 'phone' => '09171234567',
        ],
        'booker_is_traveling' => true,
        'participants' => [['first_name' => 'Ada', 'last_name' => 'Reyes', 'birthday' => '1998-04-02']],
        'create_account' => true,
        'actor' => null,
    ]);

    expect($result->reservation->exists)->toBeTrue()
        ->and($result->outcome)->toBe(AccountOutcome::AccountCreated)
        ->and(User::where('email', 'ada@example.com')->exists())->toBeTrue()
        ->and(Reservation::count())->toBe(1);
});
