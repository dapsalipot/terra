<?php

use App\Livewire\Reservations\Register;
use App\Models\EmergencyContact;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Livewire\Volt\Volt;

// Emergency contacts a joiner saves once on the account page, then picks on a booking. The booking copies the name and
// number, so changing or removing a saved contact never changes a booking already made.

beforeEach(function () {
    $this->joiner = User::factory()->create(['role' => 'joiner', 'first_name' => 'Ada', 'last_name' => 'Reyes', 'phone' => '09171234567', 'birthday' => '1998-04-02', 'gender' => 'female']);
    $this->trip = Trip::factory()->create(['status' => 'published']);
    TripDeparture::factory()->for($this->trip)->create(['starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addDay(), 'capacity' => 10]);
});

it('saves a contact, writing the number the way a booking does', function () {
    $this->actingAs($this->joiner);

    Volt::test('profile.emergency-contacts')
        ->call('add')
        ->set('name', ' Rosa Reyes ')->set('phone', '+63 917 111 2222')->set('relationship', 'Mother')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Rosa Reyes');

    expect(EmergencyContact::where('user_id', $this->joiner->id)->first())
        ->name->toBe('Rosa Reyes')->phone->toBe('09171112222')->relationship->toBe('Mother');
});

it('asks for a name and a Philippine number on the field, in plain words', function () {
    $this->actingAs($this->joiner);

    Volt::test('profile.emergency-contacts')->call('add')
        ->set('phone', '+1 415 555 0132')
        ->call('save')
        ->assertHasErrors(['name' => 'required', 'phone'])
        ->assertSee('Add their name.')
        ->assertSee('Use a Philippine mobile number, like +63 917 123 4567.');
});

it('edits and removes only the signed-in joiner\'s own contacts', function () {
    $this->actingAs($this->joiner);
    $mine = EmergencyContact::create(['user_id' => $this->joiner->id, 'name' => 'Rosa Reyes', 'phone' => '09171112222']);
    $theirs = EmergencyContact::create(['user_id' => User::factory()->create()->id, 'name' => 'Lito Cruz', 'phone' => '09175550000']);

    Volt::test('profile.emergency-contacts')
        ->call('edit', $mine->id)->set('name', 'Rosa R. Reyes')->call('save')->assertHasNoErrors();
    expect($mine->refresh()->name)->toBe('Rosa R. Reyes');

    Volt::test('profile.emergency-contacts')->call('remove', $mine->id);
    expect(EmergencyContact::find($mine->id))->toBeNull();

    expect(fn () => Volt::test('profile.emergency-contacts')->call('remove', $theirs->id))->toThrow(ModelNotFoundException::class);
    expect(EmergencyContact::find($theirs->id))->not->toBeNull();
});

it('keeps a joiner to five saved contacts', function () {
    $this->actingAs($this->joiner);
    foreach (range(1, 5) as $n) {
        EmergencyContact::create(['user_id' => $this->joiner->id, 'name' => "Person $n", 'phone' => '0917000000'.$n]);
    }

    Volt::test('profile.emergency-contacts')->assertDontSee('Add a contact');
});

it('moves the one contact an account used to keep into the saved list', function () {
    $migration = require database_path('migrations/2026_12_08_120000_create_emergency_contacts_table.php');
    $old = User::factory()->create(['emergency_contact_name' => 'Rosa Reyes', 'emergency_contact_phone' => '09171112222']);
    $none = User::factory()->create();

    Schema::drop('emergency_contacts');
    $migration->up();

    expect(EmergencyContact::where('user_id', $old->id)->pluck('name')->all())->toBe(['Rosa Reyes'])
        ->and(EmergencyContact::where('user_id', $none->id)->count())->toBe(0);
});

it('lets a signed-in booker pick "me" instead of typing, and pick a saved contact instead of typing one', function () {
    EmergencyContact::create(['user_id' => $this->joiner->id, 'name' => 'Rosa Reyes', 'phone' => '09171112222']);
    $lito = EmergencyContact::create(['user_id' => $this->joiner->id, 'name' => 'Lito Cruz', 'phone' => '09175550000']);
    $other = EmergencyContact::create(['user_id' => User::factory()->create()->id, 'name' => 'Stranger', 'phone' => '09170000000']);

    $page = Livewire::actingAs($this->joiner)->test(Register::class, ['trip' => $this->trip])
        ->set('contact.first_name', '')->set('contact.phone', '')
        ->call('useMe', -1)
        ->assertSet('contact.first_name', 'Ada')
        ->assertSet('contact.phone', '09171234567')
        ->assertSet('participants.0.birthday', '1998-04-02')
        ->assertSet('participants.0.gender', 'female')
        ->assertSee('Lito Cruz')
        ->call('useEmergencyContact', 0, $lito->id)
        ->assertSet('participants.0.emergency_contact_name', 'Lito Cruz')
        ->assertSet('participants.0.emergency_contact_phone', '09175550000')
        // someone else's saved contact is not theirs to use
        ->call('useEmergencyContact', 0, $other->id)
        ->assertSet('participants.0.emergency_contact_name', 'Lito Cruz')
        ->call('typeEmergencyContact', 0)
        ->assertSet('participants.0.emergency_contact_name', '');
});

it('lets a booker who is not travelling put themselves on a seat', function () {
    Livewire::actingAs($this->joiner)->test(Register::class, ['trip' => $this->trip])
        ->set('bookerIsTraveling', false)
        ->call('useMe', 0)
        ->assertSet('participants.0.first_name', 'Ada')
        ->assertSet('participants.0.email', $this->joiner->email)
        ->assertSet('participants.0.birthday', '1998-04-02');
});

it('offers a guest the sign-up page with what they typed, kept out of the address', function () {
    $page = Livewire::test(Register::class, ['trip' => $this->trip])
        ->set('contact.first_name', 'Ben')->set('contact.last_name', 'Cruz')
        ->set('contact.email', 'ben@example.com')->set('contact.phone', '0917 123 4567')
        ->set('participants.0.birthday', '1995-06-01')->set('participants.0.gender', 'male')
        ->call('goToSignup');

    $page->assertRedirect(route('register'));
    expect(str_contains(session('signup_prefill.email'), 'ben@example.com'))->toBeTrue();

    $this->get(route('register'))->assertOk()
        ->assertSee('Ben Cruz')->assertSee('ben@example.com')->assertSee('1995-06-01');

    // used once: a second visit starts empty
    $this->get(route('register'))->assertDontSee('ben@example.com');
});

it('asks for a mobile number, birthday and gender at sign-up, and no emergency contact', function () {
    $this->get(route('register'))->assertOk()
        ->assertSee('Mobile, birthday and gender')
        ->assertDontSee('Emergency contact and gender');

    Volt::test('pages.auth.register')
        ->set('name', 'Ben Cruz')->set('email', 'ben@example.com')
        ->set('password', 'a-long-enough-pass-1')->set('password_confirmation', 'a-long-enough-pass-1')
        ->set('phone', '12345')->call('register')
        ->assertHasErrors('phone')->assertDispatched('signup-errors');

    Volt::test('pages.auth.register')
        ->set('name', 'Ben Cruz')->set('email', 'ben@example.com')
        ->set('password', 'a-long-enough-pass-1')->set('password_confirmation', 'a-long-enough-pass-1')
        ->set('phone', '+63 917 123 4567')->set('birthday', '1995-06-01')->set('gender', 'male')
        ->call('register')->assertHasNoErrors();

    expect(User::where('email', 'ben@example.com')->first())
        ->phone->toBe('09171234567')->gender->toBe('male')->birthday->format('Y-m-d')->toBe('1995-06-01');
});
