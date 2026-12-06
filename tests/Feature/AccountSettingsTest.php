<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

/*
 * Account settings: the page opens inside the console its person already works in (not the public site's chrome), says where
 * it sits, and never asks an account that signs in by email link or Google for a password it does not have.
 */

it('opens inside the shell of whoever is signed in', function (string $role, string $mainId) {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get('/profile')
        ->assertOk()
        ->assertSee('Account settings')
        ->assertSeeHtml('id="'.$mainId.'"');
})->with([
    'a host' => ['host', 'host-main'],
    'an admin' => ['admin', 'admin-main'],
    'a joiner' => ['joiner', 'main'],
]);

it('puts a way back above the title in the consoles', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))->get('/profile')->assertSeeHtml('aria-label="Breadcrumb"');
})->with(['host', 'admin']);

it('gives an admin a way to the page from the sidebar and from the phone menu', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();

    // the sidebar's account row, and the More sheet's link
    expect(substr_count($html, 'href="'.route('profile').'"'))->toBeGreaterThanOrEqual(2);
});

it('lists its parts as jump links to ids on the page, and offers booking details to joiners only', function (string $role, array $ids, array $absent) {
    $html = $this->actingAs(User::factory()->create(['role' => $role]))->get('/profile')->getContent();

    foreach ($ids as $id) {
        expect($html)->toContain('href="#'.$id.'"')->toContain('id="'.$id.'"');
    }

    foreach ($absent as $id) {
        expect($html)->not->toContain('id="'.$id.'"');
    }
})->with([
    'a joiner' => ['joiner', ['profile', 'booking', 'password', 'delete'], []],
    'a host' => ['host', ['profile', 'password', 'delete'], ['booking']],
    'an admin' => ['admin', ['profile', 'password', 'delete'], ['booking']],
]);

it('keeps a way to sign out on a phone, where the account page is where people look for it', function () {
    $this->actingAs(User::factory()->create(['role' => 'host']))->get('/profile')->assertSeeHtml('dusk="account-logout"');
});

it('shows the page address to hosts only, since nobody else has a page', function (string $role, bool $shown) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    $form = Volt::test('profile.update-profile-information-form');

    $shown ? $form->assertSeeHtml('dusk="handle"') : $form->assertDontSeeHtml('dusk="handle"');
})->with([
    'a host' => ['host', true],
    'a joiner' => ['joiner', false],
    'an admin' => ['admin', false],
]);

it('says a save worked through the toast', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    $this->actingAs($user);

    Volt::test('profile.update-profile-information-form')
        ->set('name', 'Rosa Reyes')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertDispatched('notify', 'Profile saved.');

    Volt::test('profile.update-booking-details-form')
        ->set('gender', 'female')
        ->call('save')
        ->assertDispatched('notify', 'Booking details saved.');
});

it('asks a passwordless account for a new password only, and says it is setting one', function () {
    $user = User::factory()->create(['password' => null]);
    $this->actingAs($user);

    Volt::test('profile.update-password-form')
        ->assertSee('no password yet')
        ->assertSee('Set password')
        ->assertDontSee('Current password')
        ->set('password', 'a-new-secret-1')
        ->set('password_confirmation', 'a-new-secret-1')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertDispatched('notify', 'Password set.');

    expect(Hash::check('a-new-secret-1', $user->fresh()->password))->toBeTrue();
});

it('still asks an account that has a password for the one it has', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $form = Volt::test('profile.update-password-form')
        ->assertSee('Current password')
        ->set('password', 'another-secret-2')
        ->set('password_confirmation', 'another-secret-2')
        ->call('updatePassword')
        ->assertHasErrors(['current_password']);

    $form->set('current_password', 'password')
        ->set('password', 'another-secret-2')
        ->set('password_confirmation', 'another-secret-2')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertDispatched('notify', 'Password updated.');

    expect(Hash::check('another-secret-2', $user->fresh()->password))->toBeTrue();
});

it('lets a passwordless account confirm deleting itself by typing its email', function () {
    $user = User::factory()->create(['password' => null, 'email' => 'no-password@example.com']);
    $this->actingAs($user);

    Volt::test('profile.delete-user-form')
        ->assertSee('Type your email')
        ->set('confirmation', 'someone@else.com')
        ->call('deleteUser')
        ->assertHasErrors(['confirmation']);

    expect($user->fresh())->not->toBeNull();

    // case and stray spaces are not what makes it a different address
    Volt::test('profile.delete-user-form')
        ->set('confirmation', ' No-Password@Example.com ')
        ->call('deleteUser')
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull();
});

it('keeps asking an account that has a password for the password', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Volt::test('profile.delete-user-form')
        ->assertDontSee('Type your email')
        ->set('password', 'wrong-password')
        ->call('deleteUser')
        ->assertHasErrors(['password']);

    expect($user->fresh())->not->toBeNull();
});
