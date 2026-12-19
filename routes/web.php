<?php

use App\Http\Controllers\BookingProofController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\DevMailPreviewController;
use App\Http\Controllers\HostPageQrController;
use App\Http\Controllers\HostVerificationPhotoController;
use App\Http\Controllers\MagicLinkController;
use App\Http\Controllers\ParticipantIdController;
use App\Http\Controllers\PassQrController;
use App\Http\Controllers\ProofController;
use App\Http\Controllers\SendMagicLinkController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\TripQrController;
use App\Http\Controllers\WishlistEmailController;
use App\Livewire\Chat\Room;
use App\Livewire\Discover;
use App\Livewire\Home;
use App\Livewire\Host\MeetupPresets;
use App\Livewire\Host\Payments;
use App\Livewire\Host\Profile;
use App\Livewire\Host\Roster;
use App\Livewire\Host\Scanner;
use App\Livewire\Host\Trips\Create;
use App\Livewire\Joiner\Dashboard;
use App\Livewire\Joiner\Map;
use App\Livewire\Joiner\Passport;
use App\Livewire\Premium\Voucher;
use App\Livewire\Reservations\Pass;
use App\Livewire\Reservations\Register;
use App\Livewire\Trips\Index;
use App\Livewire\Trips\Show;
use App\Models\Reservation;
use App\Support\Handles;
use App\Support\SocialProviders;
use Illuminate\Support\Facades\Route;

// Public marketplace (joinr.ph 01). Home is the way in for someone who is not signed in; a joiner or host who is goes
// to their own dashboard instead (`guest` sends them to the `dashboard` route below, which picks by role).
Route::get('/', Home::class)->middleware('guest')->name('home');
Route::get('/trips', Index::class)->name('trips.index');
Route::get('/map', App\Livewire\Trips\Map::class)->name('trips.map');
Route::get('/t/{trip:slug}', Show::class)->name('trips.show');
// This throttle covers loading the page and nothing else. Booking is a Livewire action, sent to
// Livewire's update route, where it does not run. The limit on seat holds is in Register::submit().
Route::get('/t/{trip:slug}/join', Register::class)
    ->middleware('throttle:30,1')->name('trips.join');
Route::get('/hosts', App\Livewire\Hosts\Index::class)->name('hosts.index');
Route::get('/discover', Discover::class)->name('discover');
// How the site works, for anyone: a guest reads it before signing up, and it opens in the shell of whoever is signed in. Reserved in Handles.
Route::view('/help', 'help')->name('help');
// The small print, public so it can be read before signing up. `privacy` and `terms` are reserved handles.
Route::view('/privacy', 'legal.privacy')->name('privacy');
Route::view('/terms', 'legal.terms')->name('terms');
// A voucher link staff give out: a few months of Premium for one account. Opening it claims nothing; the page asks for a tap. Throttled like the join page.
Route::get('/v/{code}', Voucher::class)->middleware('throttle:30,1')->name('premium.voucher');
Route::get('/@{user:handle}', App\Livewire\Hosts\Show::class)->name('hosts.show');

// After login/registration, route by role instead of the stock Breeze dashboard. Hosts get the
// console; joiners get their own trips, which until now had no home at all — their bookings were
// reachable only through the /r/{token} link they were told to save. Admins get the admin console.
Route::get('dashboard', fn () => redirect()->route(auth()->user()->homeRoute()))
    ->middleware(['auth'])->name('dashboard');

// A joiner's own trips. Their own URL rather than a bare /dashboard, so it can be linked and
// bookmarked like anything else on the site.
Route::get('/my-trips', Dashboard::class)
    ->middleware('auth')->name('my.trips');

// Your Philippines: the provinces a joiner's own trips have filled in. A host is sent to their console.
Route::get('/my-map', Map::class)
    ->middleware('auth')->name('my.map');

// Your passport: a stamp for each place those trips have taken them. A host is sent to their console.
Route::get('/my-passport', Passport::class)
    ->middleware('auth')->name('my.passport');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

/*
 * Social sign-in. Constrained to known providers so an unknown one 404s rather than reaching
 * Socialite, and available while signed in so a user can attach a second provider.
 */
Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
    ->where('provider', SocialProviders::PATTERN)
    ->name('social.redirect');
// The sign-up page's button: the same hand-off, keeping the side chosen there.
Route::get('/auth/{provider}/continue', [SocialAuthController::class, 'continueSignUp'])
    ->where('provider', SocialProviders::PATTERN)
    ->name('social.continue');
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->where('provider', SocialProviders::PATTERN)
    ->name('social.callback');

/*
 * Magic links: passwordless sign-in, and attaching a guest booking to its rightful owner.
 * Issuance is throttled so the endpoint cannot be used to mail-bomb an address.
 */
Route::get('/magic/{token}', MagicLinkController::class)->name('magic.consume');
Route::post('/magic', SendMagicLinkController::class)
    ->middleware('throttle:5,1')->name('magic.send');

/*
 * Booking status and payment.
 *
 * Deliberately outside `auth`: a guest booking has no user to authenticate, so possession of
 * the token is the credential. The page exposes exactly one booking and no account data.
 */
Route::get('/r/{token}', App\Livewire\Reservations\Show::class)->name('reservations.show');
// The receipt the joiner uploaded, served on the strength of the booking token they already hold.
Route::get('/r/{token}/proof', BookingProofController::class)->name('reservations.proof');
// A traveller ID photo. Guarded in the controller, not by a route group: the host reaches it
// while signed in, the joiner reaches it with the booking token, and nobody else at all.
Route::get('/ids/{participant}', ParticipantIdController::class)->name('participants.id');
// The QR square itself, and the pass it sits on. Both guarded the same way as the ID above.
Route::get('/passes/{participant}/qr', PassQrController::class)->name('passes.qr');
Route::get('/r/{token}/pass', Pass::class)->name('reservations.pass');

// Calendar. Subscribed by a calendar server with no session, so the token in the URL is the
// whole credential — rotating it revokes every subscription.
Route::get('/calendar/{token}.ics', [CalendarFeedController::class, 'feed'])
    ->name('calendar.feed');
Route::get('/r/{token}/trip.ics', [CalendarFeedController::class, 'booking'])
    ->name('calendar.booking');

/*
 * Legacy URL kept alive so links already sent out keep working.
 *
 * Ownership-checked, unlike /r/{token} itself. This route takes a guessable integer id, so
 * without the check it would hand the unguessable public_token to anyone who counted upwards —
 * defeating the point of token authorization.
 */
Route::get('/reservations/{reservation}/pay', function (Reservation $reservation) {
    // The null check is load-bearing, not defensive noise: a guest booking has joiner_id null
    // and an unauthenticated auth()->id() is also null, so a bare === would compare null to
    // null and pass. The auth middleware happens to stop that today; this does not depend on it.
    abort_unless($reservation->joiner_id !== null && $reservation->joiner_id === auth()->id(), 403);

    return redirect()->route('reservations.show', ['token' => $reservation->public_token]);
})->middleware('auth')->name('reservations.pay');

// Reservation flow + host roster (Plan 02)
Route::middleware('auth')->group(function () {
    Route::get('/chat/{departure}', Room::class)->name('chat.show');

    Route::post('/logout', function () {
        auth()->guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});

// Host management (Plan 03)
Route::middleware(['auth', 'host'])->prefix('host')->group(function () {
    Route::get('/', App\Livewire\Host\Dashboard::class)->name('host.dashboard');
    Route::get('/profile', Profile::class)->name('host.profile');
    Route::get('/payments', Payments::class)->name('host.payments');
    // Saved pickup points, and saved drop-off points: one page each, the same component. The older address is the pickup list.
    Route::get('/meetup-points', MeetupPresets::class)->defaults('kind', 'pickup')->name('host.meetup-presets');
    Route::get('/dropoff-points', MeetupPresets::class)->defaults('kind', 'dropoff')->name('host.dropoff-points');
    Route::get('/trips', App\Livewire\Host\Trips\Index::class)->name('host.trips.index');
    Route::get('/trips/create', Create::class)->name('host.trips.create');
    // same wizard, editing one existing schedule in place
    Route::get('/trips/{trip:slug}/edit', Create::class)->name('host.trips.edit');
    // same wizard, pre-loaded from a trip the host has already run
    Route::get('/trips/create/from/{from:slug}', Create::class)->name('host.trips.duplicate');
    Route::get('/departures/{departure}/roster', Roster::class)->name('host.roster');
    Route::get('/departures/{departure}/check-in', Scanner::class)->name('host.checkin');
    Route::get('/trips/{trip:slug}/qr', TripQrController::class)->name('host.trips.qr');
    Route::get('/profile/qr', HostPageQrController::class)->name('host.profile.qr');
    Route::get('/proof/{payment}', ProofController::class)->name('host.proof');
});

/*
 * The admin area.
 *
 * Not nested under /host: a moderator is not a seller, and putting the two behind the same
 * prefix invites the mistake of guarding one with the other s middleware.
 */
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', App\Livewire\Admin\Dashboard::class)->name('admin.dashboard');
    Route::get('/host-checks/{verification}/{photo}', HostVerificationPhotoController::class)
        ->whereIn('photo', ['id', 'selfie'])->name('admin.host-check.photo');
});

// The booking emails as they would be delivered, to look at before any delivery is set up. A 404 anywhere but local.
Route::get('/dev/mail', DevMailPreviewController::class)->name('dev.mail');

require __DIR__.'/auth.php';

// The "turn off these emails" link in a wishlist email: the signature is the proof, so nobody has to sign in. Only the POST changes anything.
Route::middleware('signed:relative')->group(function () {
    Route::get('/wishlist/emails/{user}', [WishlistEmailController::class, 'show'])->name('wishlist.emails');
    Route::post('/wishlist/emails/{user}', [WishlistEmailController::class, 'off'])->name('wishlist.emails.off');
});

/*
 * Root-level host pages: /trailco
 *
 * Registered last so every named route above wins, and constrained to a handle shape so
 * it cannot swallow an unmatched URL and turn a 404 into a "host not found".
 * `/@handle` stays as an alias — links already exist in the wild.
 */
Route::get('/{user:handle}', App\Livewire\Hosts\Show::class)
    ->where('user', Handles::PATTERN)
    ->name('hosts.handle');

/*
 * Anything no route above answers. A URL with no match never reaches the web group, so it has no session and its 404 page would see
 * every visitor as signed out; a fallback inside the group gives the 404 the person's own bar.
 */
Route::fallback(fn () => abort(404));
