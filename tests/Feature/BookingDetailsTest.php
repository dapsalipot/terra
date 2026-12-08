<?php

use App\Models\User;
use App\Support\PhoneNumber;
use Livewire\Volt\Volt;

// A joiner's optional mobile number, birthday and gender: asked at sign-up and kept on the account page, so a booking can fill
// them in. Emergency contacts are saved separately (SavedEmergencyContactsTest). The pieces that read them are in RegisterComponentTest (the booking form) and RegistrationServiceTest.

it('writes a mobile number one way, whichever way it was typed', function (string $typed, string $stored) {
    expect(PhoneNumber::normalise($typed))->toBe($stored);
})->with([
    'with spaces' => ['0917 123 4567', '09171234567'],
    'with the country code' => ['+63 917 123 4567', '09171234567'],
    'with 63 and no plus' => ['639171234567', '09171234567'],
    'a landline keeps its digits' => ['(02) 8123-4567', '0281234567'],
]);

it('offers a joiner their booking details and saved contacts on the account page, and no one else', function (string $role, bool $offered) {
    $page = $this->actingAs(User::factory()->create(['role' => $role]))->get('/profile')->assertOk();

    foreach (['profile.update-booking-details-form', 'profile.emergency-contacts'] as $part) {
        $offered ? $page->assertSeeVolt($part) : $page->assertDontSeeVolt($part);
    }
})->with([
    'a joiner' => ['joiner', true],
    'a host' => ['host', false],
    'an admin' => ['admin', false],
]);

it('shows what is already saved', function () {
    $this->actingAs(User::factory()->create([
        'role' => 'joiner', 'gender' => 'male', 'phone' => '09171234567', 'birthday' => '1998-04-02',
    ]));

    Volt::test('profile.update-booking-details-form')
        ->assertSet('gender', 'male')
        ->assertSet('phone', '09171234567')
        ->assertSet('birthday', '1998-04-02');
});

it('saves the details, and writes the number the way a booking does', function () {
    $this->actingAs($user = User::factory()->create(['role' => 'joiner']));

    Volt::test('profile.update-booking-details-form')
        ->set('gender', 'undisclosed')
        ->set('phone', '+63 917 111 2222')
        ->set('birthday', '1998-04-02')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())
        ->gender->toBe('undisclosed')
        ->phone->toBe('09171112222')
        ->birthday->format('Y-m-d')->toBe('1998-04-02');
});

it('lets a joiner take them back out', function () {
    $this->actingAs($user = User::factory()->create([
        'role' => 'joiner', 'gender' => 'male', 'phone' => '09171112222', 'birthday' => '1998-04-02',
    ]));

    Volt::test('profile.update-booking-details-form')
        ->set('gender', '')->set('phone', '')->set('birthday', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())->gender->toBeNull()->phone->toBeNull()->birthday->toBeNull();
});

it('keeps to the genders a booking offers', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    Volt::test('profile.update-booking-details-form')->set('gender', 'unicorn')->call('save')
        ->assertHasErrors('gender')->assertSee('Pick one of the choices shown.');
});

it('wants a Philippine mobile and a past birthday, in plain words', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    Volt::test('profile.update-booking-details-form')
        ->set('phone', 'call Rosa')->set('birthday', now()->addDay()->toDateString())
        ->call('save')
        ->assertHasErrors(['phone', 'birthday'])
        ->assertSee('Use a Philippine mobile number, like +63 917 123 4567.')
        ->assertSee('A birthday has to be in the past.');
});

it('reads a Philippine mobile back as +63 and leaves anything else alone', function (string $stored, string $shown) {
    expect(PhoneNumber::pretty($stored))->toBe($shown);
})->with([
    'stored' => ['09171234567', '+63 917 123 4567'],
    'typed with the code' => ['+63 917 123 4567', '+63 917 123 4567'],
    'a landline' => ['0281234567', '0281234567'],
    'nothing' => ['', ''],
]);
