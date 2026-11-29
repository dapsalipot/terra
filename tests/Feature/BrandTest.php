<?php

use App\Mail\MagicLinkMail;
use App\Models\HostProfile;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Blade;

it('draws the logo as the summit sign mark and the word', function () {
    $html = Blade::render('<x-wordmark />');

    expect($html)
        ->toContain('class="wordmark')
        ->toContain('fill="#BC4B26"')   // the board, which is terracotta on every surface
        ->toContain('font-brand')
        ->toContain('lowercase')        // the name stays lowercase, even inside a label set in capitals
        ->toContain('text-pine')
        ->toContain('joinr<span class="text-terra">.ph</span>')   // the .ph in terracotta, with no space before it
        // what a screen reader, a copy and a search engine get is the name and nothing else
        ->and(trim(strip_tags($html)))->toBe('joinr.ph');
});

it('has a dark tone and a larger size for the pine surfaces', function () {
    expect(Blade::render('<x-wordmark tone="dark" size="lg" />'))
        ->toContain('text-cream')
        ->toContain('text-[28px]')
        ->toContain('joinr<span class="text-terra">.ph</span>')   // the same terracotta on pine
        ->not->toContain('text-pine');
});

it('ships the icon set and links it from every layout', function () {
    expect(public_path('favicon.svg'))->toBeFile()
        ->and(public_path('fonts/fredoka.woff2'))->toBeFile()
        // The ICO and PNG are checked by their magic bytes: the favicon used to be an empty file.
        ->and(file_get_contents(public_path('favicon.ico')))->toStartWith("\x00\x00\x01\x00")
        ->and(file_get_contents(public_path('apple-touch-icon.png')))->toStartWith("\x89PNG");

    $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline']);
    HostProfile::factory()->for($host)->create();

    // The public site, the login layout and the host console each have their own <head>.
    foreach ([$this->get('/'), $this->get('/login'), $this->actingAs($host)->get(route('host.dashboard'))] as $response) {
        $response->assertOk()
            ->assertSee('rel="icon"', false)
            ->assertSee('/favicon.svg', false)
            ->assertSee('/apple-touch-icon.png', false)
            ->assertSee('/fonts/fredoka.woff2', false);
    }
});

/** The word as an email draws it: no space before the ".ph", which is terracotta by an inline style. */
const EMAIL_WORD = '/joinr<span style="[^"]*color:\s*#BC4B26[^"]*">\.ph<\/span>/i';

it('puts the icon and the two-colour word in the header of every email', function () {
    expect(Blade::render('<x-mail.layout>hello</x-mail.layout>'))
        ->toContain(url('/apple-touch-icon.png'))
        ->toMatch(EMAIL_WORD);
});

it('puts the same header on the sign-in link and on the emails the framework writes', function (string $email) {
    expect($email)
        ->toContain(url('/apple-touch-icon.png'))
        ->toMatch(EMAIL_WORD)
        ->not->toContain('laravel.com');
})->with([
    'sign-in link' => [fn () => (new MagicLinkMail(url('/magic/token'), 'Ada'))->render()],
    'password reset' => [fn () => (string) (new ResetPassword('token'))->toMail(User::factory()->make())->render()],
    'address check' => [fn () => (string) (new VerifyEmail)->toMail(User::factory()->create())->render()],
]);
