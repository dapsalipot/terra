<?php

use App\Mail\MagicLinkMail;
use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\Handles;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;

/*
 * The product is joinr.ph. These fail if the name it had before comes back, in the code that ships or on anything
 * a person is shown.
 */

const OLD_PRODUCT_NAME = '/tarana|tara na/i';

it('names the old product nowhere in the code that ships', function () {
    $found = collect(['app', 'resources', 'routes', 'config', 'database/seeders'])
        ->flatMap(fn (string $dir) => File::allFiles(base_path($dir), true))
        ->filter(function (SplFileInfo $file) {
            $text = $file->getContents();

            // The one place it stays: its entry on the reserved list, so nobody can claim it and pose as us.
            if ($file->getPathname() === app_path('Support/Handles.php')) {
                $text = Str::replaceFirst("'tarana'", '', $text);
            }

            return preg_match(OLD_PRODUCT_NAME, $text) === 1;
        })
        ->map(fn (SplFileInfo $file) => Str::after($file->getPathname(), base_path().'/'))
        ->values()
        ->all();

    expect($found)->toBe([]);
});

it('shows the old name on nothing a person opens or is sent', function () {
    $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline']);
    HostProfile::factory()->for($host)->create();
    $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
    $booking = Reservation::factory()->confirmed()
        ->for(TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek()]), 'departure')
        ->create();

    $page = fn (string $url) => $this->get($url)->assertOk()->getContent();

    // A calendar file as a reader sees it: the name it is saved under, then its lines unfolded.
    $calendar = function (string $url) {
        $response = $this->get($url)->assertOk();

        return $response->headers->get('Content-Disposition').str_replace("\r\n ", '', $response->getContent());
    };

    $mail = new MagicLinkMail(url('/magic/token'), 'Ada');
    $body = $mail->render();   // rendering runs build(), which is what sets the subject

    $shown = [
        'home page' => $page(route('home')),
        'Explore' => $page(route('trips.index')),
        'Hosts' => $page(route('hosts.index')),
        'Discover' => $page(route('discover')),
        'login page' => $page(route('login')),
        'trip page' => $page(route('trips.show', $trip)),
        'host page' => $page(route('hosts.handle', $host)),
        'sign-in email' => $mail->subject.$body,
        'calendar download' => $calendar(route('calendar.booking', ['token' => $booking->public_token])),
        'calendar feed' => $calendar(route('calendar.feed', ['token' => $booking->joiner->calendarToken()])),
    ];

    expect(array_keys(array_filter($shown, fn (string $text) => preg_match(OLD_PRODUCT_NAME, $text) === 1)))->toBe([])
        // and each of them really was drawn, with the new name on it
        ->and(array_keys(array_filter($shown, fn (string $text) => ! str_contains($text, 'joinr'))))->toBe([]);
});

it('lets nobody claim a name the product goes or went by', function (string $handle) {
    $validator = Validator::make(['handle' => $handle], ['handle' => Handles::rules()]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->failed()['handle'])->toHaveKey('NotIn');
})->with(['joinr', 'joinrph', 'tarana', 'terra']);
