<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Volt\Volt;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response
        ->assertOk()
        ->assertSeeVolt('pages.auth.register');
});

test('new users can register', function () {
    $component = Volt::test('pages.auth.register')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password');

    $component->call('register');

    $component->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

// Optional on purpose: a joiner can add them here or on the account page, and a booking fills them in either way.
function signUp(array $extra = []): Testable
{
    $form = Volt::test('pages.auth.register')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password');

    foreach ($extra as $field => $value) {
        $form->set($field, $value);
    }

    return $form;
}

test('a joiner can add a gender and an emergency contact when signing up', function () {
    signUp([
        'gender' => 'female', 'emergency_contact_name' => ' Rosa Reyes ', 'emergency_contact_phone' => '+63 917 111 2222',
    ])->call('register')->assertHasNoErrors();

    expect(User::sole())
        ->gender->toBe('female')
        ->emergency_contact_name->toBe('Rosa Reyes')
        ->emergency_contact_phone->toBe('09171112222');
});

test('signing up without them leaves them blank', function () {
    signUp()->call('register')->assertHasNoErrors();

    expect(User::sole())->gender->toBeNull()->emergency_contact_name->toBeNull()->emergency_contact_phone->toBeNull();
});

test('a host account does not keep them', function () {
    signUp([
        'role' => 'host', 'gender' => 'female', 'emergency_contact_name' => 'Rosa Reyes', 'emergency_contact_phone' => '09171112222',
    ])->call('register')->assertHasNoErrors();

    expect(User::sole())->gender->toBeNull()->emergency_contact_name->toBeNull()->emergency_contact_phone->toBeNull();
});

test('a contact is a name with a number, or nothing', function (array $given, string $missing) {
    signUp($given)->call('register')->assertHasErrors($missing);

    $this->assertGuest();
})->with([
    'a name alone' => [['emergency_contact_name' => 'Rosa Reyes'], 'emergency_contact_phone'],
    'a number alone' => [['emergency_contact_phone' => '09171112222'], 'emergency_contact_name'],
]);

test('only the genders a booking offers are accepted', function () {
    signUp(['gender' => 'unicorn'])->call('register')->assertHasErrors('gender');
});

test('the sign-up form offers the details to a joiner and not to a host', function () {
    Volt::test('pages.auth.register')->assertSee('dusk="signup-more"', false)->assertSee('Emergency contact');
    Volt::test('pages.auth.register')->set('role', 'host')->assertDontSee('dusk="signup-more"', false);
});
