<?php

use App\Mail\WishlistMail;
use App\Models\Place;
use App\Models\Trip;
use App\Models\User;
use App\Models\WishlistPlace;
use App\Services\WishlistService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Carbon::setTestNow('2026-12-20 01:00:00');
    Mail::fake();
    $this->joiner = wishJoiner();
});

afterEach(fn () => Carbon::setTestNow());

function savedFor(User $user, Trip $trip): void
{
    WishlistPlace::create(['user_id' => $user->id, 'place_id' => $trip->place_id]);
}

it('emails what is new once, with why and a link', function () {
    savedFor($this->joiner, $trip = wishTrip(trip: ['title' => 'Pulag Sunrise']));

    $this->artisan('wishlist:alerts')->assertSuccessful();
    Mail::assertSent(WishlistMail::class, function (WishlistMail $mail) use ($trip) {
        $html = $mail->render();

        return $mail->hasTo($this->joiner->email) && str_contains($html, 'Pulag Sunrise')
            && str_contains($html, 'You saved '.e($trip->place->name)) && str_contains($html, route('trips.show', $trip))
            && str_contains($html, route('my.trips').'#wishlist') && str_contains($html, 'Turn off these emails');
    });

    Carbon::setTestNow('2026-12-21 01:00:00');
    $this->artisan('wishlist:alerts');
    Mail::assertSentCount(1);
});

it('says which of the three reasons a date is there for', function () {
    $trip = wishTrip('benguet', ['title' => 'Pulag Sunrise']);
    $why = fn () => app(WishlistService::class)->why($this->joiner, $trip);

    $this->joiner->following()->attach($trip->host_id);
    expect($why())->toBe('You follow '.$trip->host->name);

    WishlistPlace::create(['user_id' => $this->joiner->id, 'province' => 'benguet']);
    expect($why())->toBe('Benguet is on your wishlist');

    $stop = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Ulap']);
    $trip->destinations()->create(['place_id' => $stop->id, 'position' => 1]);
    savedFor($this->joiner, $trip);
    expect($why())->toBe('You saved '.$trip->place->name);

    WishlistPlace::where('place_id', $trip->place_id)->update(['place_id' => $stop->id]);
    expect(app(WishlistService::class)->why($this->joiner, $trip->fresh()))->toBe('You saved Mount Ulap');
});

it('sends at most one email a day', function () {
    savedFor($this->joiner, $first = wishTrip());
    $this->artisan('wishlist:alerts');
    wishTrip(trip: ['place_id' => $first->place_id]);

    $this->artisan('wishlist:alerts');
    Mail::assertSentCount(1);

    Carbon::setTestNow('2026-12-21 01:00:00');
    $this->artisan('wishlist:alerts');
    Mail::assertSentCount(2);
});

it('writes to no one with emails off, suspended, with nothing new, or with the date already seen', function () {
    $trip = wishTrip();
    $off = wishJoiner();
    $off->forceFill(['wishlist_emails' => false])->save();
    savedFor($off, $trip);
    $suspended = wishJoiner();
    $suspended->forceFill(['suspended_at' => now()])->save();
    savedFor($suspended, $trip);
    savedFor($this->joiner, $trip);
    app(WishlistService::class)->tell($this->joiner, [$trip->id], 'seen_at');
    wishJoiner();

    $this->artisan('wishlist:alerts');

    Mail::assertNothingSent();
});

it('records nothing for a failed send and still writes to the others', function () {
    $trip = wishTrip();
    $other = wishJoiner();
    savedFor($this->joiner, $trip);
    savedFor($other, $trip);
    $sent = Mockery::mock();
    $sent->shouldReceive('send')->once();
    Mail::shouldReceive('to')->twice()->andReturnUsing(fn (string $to) => $to === $this->joiner->email
        ? throw new RuntimeException('mail is down')
        : $sent);

    $this->artisan('wishlist:alerts')->assertSuccessful();

    expect(DB::table('wishlist_alerts')->pluck('user_id')->all())->toBe([$other->id]);
});

it('turns emails off from the link, without signing in and only with the button', function () {
    $url = app(WishlistService::class)->offUrl($this->joiner);

    $this->get($url)->assertOk()->assertSee('Turn off these emails');
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeTrue();

    $this->post($url)->assertOk()->assertSee('Emails are off.');
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeFalse();

    $this->get(parse_url($url, PHP_URL_PATH))->assertForbidden();
});

it('runs at 09:00 Manila', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'wishlist:alerts'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 9 * * *')
        ->and($event->timezone)->toBe('Asia/Manila');
});

it('does not call a date news once the joiner has booked it, however that ended', function () {
    savedFor($this->joiner, $trip = wishTrip());
    journeyBooking(['joiner_id' => $this->joiner->id, 'status' => 'cancelled'], $trip->departure);

    $this->artisan('wishlist:alerts');

    Mail::assertNothingSent();
    expect(app(WishlistService::class)->newCount($this->joiner))->toBe(0);
});
