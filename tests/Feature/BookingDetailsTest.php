<?php

use App\Models\User;
use App\Support\PhoneNumber;
use Livewire\Volt\Volt;

// A joiner's optional gender and emergency contact: asked at sign-up and kept on the account page, so a booking can fill
// them in. The pieces that read them are in RegisterComponentTest (the booking form) and RegistrationServiceTest.

it('writes a mobile number one way, whichever way it was typed', function (string $typed, string $stored) {
    expect(PhoneNumber::normalise($typed))->toBe($stored);
})->with([
    'with spaces' => ['0917 123 4567', '09171234567'],
    'with the country code' => ['+63 917 123 4567', '09171234567'],
    'with 63 and no plus' => ['639171234567', '09171234567'],
    'a landline keeps its digits' => ['(02) 8123-4567', '0281234567'],
]);

it('offers a joiner their booking details on the account page, and no one else', function (string $role, bool $offered) {
    $page = $this->actingAs(User::factory()->create(['role' => $role]))->get('/profile')->assertOk();

    $offered
        ? $page->assertSeeVolt('profile.update-booking-details-form')
        : $page->assertDontSeeVolt('profile.update-booking-details-form');
})->with([
    'a joiner' => ['joiner', true],
    'a host' => ['host', false],
    'an admin' => ['admin', false],
]);

it('shows what is already saved', function () {
    $this->actingAs(User::factory()->create([
        'role' => 'joiner', 'gender' => 'male', 'emergency_contact_name' => 'Rosa Reyes', 'emergency_contact_phone' => '09171112222',
    ]));

    Volt::test('profile.update-booking-details-form')
        ->assertSet('gender', 'male')
        ->assertSet('emergency_contact_name', 'Rosa Reyes')
        ->assertSet('emergency_contact_phone', '09171112222');
});

it('saves the details, and writes the number the way a booking does', function () {
    $this->actingAs($user = User::factory()->create(['role' => 'joiner']));

    Volt::test('profile.update-booking-details-form')
        ->set('gender', 'undisclosed')
        ->set('emergency_contact_name', ' Rosa Reyes ')
        ->set('emergency_contact_phone', '+63 917 111 2222')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())
        ->gender->toBe('undisclosed')
        ->emergency_contact_name->toBe('Rosa Reyes')
        ->emergency_contact_phone->toBe('09171112222');
});

it('lets a joiner take them back out', function () {
    $this->actingAs($user = User::factory()->create([
        'role' => 'joiner', 'gender' => 'male', 'emergency_contact_name' => 'Rosa Reyes', 'emergency_contact_phone' => '09171112222',
    ]));

    Volt::test('profile.update-booking-details-form')
        ->set('gender', '')
        ->set('emergency_contact_name', '')
        ->set('emergency_contact_phone', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())->gender->toBeNull()->emergency_contact_name->toBeNull()->emergency_contact_phone->toBeNull();
});

it('wants a contact\'s name and number together, or neither', function (array $given, string $missing) {
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    $form = Volt::test('profile.update-booking-details-form');
    foreach ($given as $field => $value) {
        $form->set($field, $value);
    }

    $form->call('save')->assertHasErrors($missing);
})->with([
    'a name alone' => [['emergency_contact_name' => 'Rosa Reyes'], 'emergency_contact_phone'],
    'a number alone' => [['emergency_contact_phone' => '09171112222'], 'emergency_contact_name'],
]);

it('keeps to the genders a booking offers', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    Volt::test('profile.update-booking-details-form')->set('gender', 'unicorn')->call('save')->assertHasErrors('gender');
});

it('wants digits for the number, not words', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    Volt::test('profile.update-booking-details-form')
        ->set('emergency_contact_name', 'Rosa Reyes')
        ->set('emergency_contact_phone', 'call Rosa')
        ->call('save')
        ->assertHasErrors('emergency_contact_phone');
});
