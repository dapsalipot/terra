<?php

use App\Livewire\Host\Profile;
use App\Livewire\Hosts\Show;
use App\Models\HostProfile;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\HostCompleteness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function profileHost(array $profile = []): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'name' => 'Trail Collective']);
    HostProfile::factory()->for($host)->create($profile);

    return $host;
}

it('blocks joiners from the profile settings page', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    $this->actingAs($joiner)->get('/host/profile')->assertForbidden();
});

it('lets a host open their profile settings prefilled', function () {
    $host = profileHost(['tagline' => 'Sunrise treks', 'location' => 'Baguio', 'accent' => 'terra']);

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSet('name', 'Trail Collective')
        ->assertSet('handle', 'trailco')
        ->assertSet('tagline', 'Sunrise treks')
        ->assertSet('location', 'Baguio')
        ->assertSet('accent', 'terra');
});

it('saves identity, look and links', function () {
    $host = profileHost();
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(Profile::class)
        ->set('name', 'Trail Co.')
        ->set('handle', 'trailco2')
        ->set('tagline', 'Small groups. Big mountains.')
        ->set('province', 'benguet')
        ->set('municipality_id', (string) $kabayan->id)
        ->set('bio', 'We run weekend traverses.')
        ->set('accent', 'amber')
        ->set('links.instagram', '@trailco')
        ->call('save')
        ->assertHasNoErrors();

    $host->refresh();

    expect($host->name)->toBe('Trail Co.')
        ->and($host->handle)->toBe('trailco2')
        ->and($host->hostProfile->tagline)->toBe('Small groups. Big mountains.')
        ->and($host->hostProfile->municipality_id)->toBe($kabayan->id)
        ->and($host->hostProfile->accent)->toBe('amber')
        ->and($host->hostProfile->links['instagram'])->toBe('@trailco');
});

it('opens with the saved town picked, its province above it', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $host = profileHost(['municipality_id' => $kabayan->id]);

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSet('province', 'benguet')
        ->assertSet('municipality_id', (string) $kabayan->id)
        ->assertSee('Kabayan');
});

it('saves the base town and drops the old text', function () {
    $host = profileHost(['location' => 'Baguio']);
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSee('Baguio')
        ->assertSee('Typed before the list of towns')
        ->set('province', 'benguet')
        ->set('municipality_id', (string) $kabayan->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDontSee('Typed before the list of towns');

    $profile = $host->hostProfile->fresh();

    expect($profile->municipality_id)->toBe($kabayan->id)
        ->and($profile->location)->toBeNull()
        ->and($profile->baseLabel())->toBe('Kabayan, Benguet');
});

it('keeps the old text until a town is picked, and takes no base at all', function () {
    $old = profileHost(['location' => 'Baguio']);
    $bare = User::factory()->create(['role' => 'host', 'handle' => 'nobase']);
    HostProfile::factory()->for($bare)->create();

    Livewire::actingAs($old)->test(Profile::class)->call('save')->assertHasNoErrors();
    Livewire::actingAs($bare)->test(Profile::class)->call('save')->assertHasNoErrors();

    expect($old->hostProfile->fresh()->location)->toBe('Baguio')
        ->and($old->hostProfile->fresh()->municipality_id)->toBeNull()
        ->and($old->hostProfile->fresh()->baseLabel())->toBe('Baguio')
        ->and($bare->hostProfile->fresh()->municipality_id)->toBeNull()
        ->and($bare->hostProfile->fresh()->baseLabel())->toBeNull();
});

it('refuses a town outside the chosen province', function () {
    $host = profileHost();
    $moalboal = townIn('cebu', 'Moalboal');

    Livewire::actingAs($host)->test(Profile::class)
        ->set('province', 'benguet')
        ->set('municipality_id', (string) $moalboal->id)
        ->call('save')
        ->assertHasErrors(['municipality_id' => 'exists'])
        ->assertSee('That city or municipality is not in the province you picked.');

    expect($host->hostProfile->fresh()->municipality_id)->toBeNull();
});

it('asks for the town once a province is picked, and refuses a town with no province', function () {
    $host = profileHost();
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(Profile::class)
        ->set('province', 'benguet')
        ->call('save')
        ->assertHasErrors(['municipality_id' => 'required_with'])
        ->assertSee('Pick the city or municipality.');

    Livewire::actingAs($host)->test(Profile::class)
        ->set('municipality_id', (string) $kabayan->id)
        ->call('save')
        ->assertHasErrors(['municipality_id']);

    expect($host->hostProfile->fresh()->municipality_id)->toBeNull();
});

it('lets a host take the town back by clearing the province', function () {
    $host = profileHost(['municipality_id' => townIn('benguet', 'Kabayan')->id]);

    Livewire::actingAs($host)->test(Profile::class)
        ->set('province', '')
        ->set('municipality_id', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($host->hostProfile->fresh()->municipality_id)->toBeNull()
        ->and($host->hostProfile->fresh()->baseLabel())->toBeNull();
});

it('does not let the browser write the old text', function () {
    $host = profileHost(['location' => 'Baguio']);

    expect(fn () => Livewire::actingAs($host)->test(Profile::class)->set('location', 'Anywhere I like'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('shows the town on the preview card as it is picked', function () {
    $host = profileHost(['location' => 'Baguio']);
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSee('Baguio')
        ->set('province', 'benguet')
        ->set('municipality_id', (string) $kabayan->id)
        ->assertSee('Kabayan, Benguet');
});

it('shows town and province on the card, the host page and the trip page, and counts it as filled', function () {
    $host = profileHost(['municipality_id' => townIn('benguet', 'Kabayan')->id]);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id]);

    $this->blade('<x-host-card :host="$host" />', ['host' => $host->load('hostProfile.municipality')])->assertSee('Kabayan, Benguet');
    $this->get('/@trailco')->assertOk()->assertSee('Kabayan, Benguet');
    Livewire::test(Show::class, ['user' => $host])->set('tab', 'about')->assertSee('Based in')->assertSee('Kabayan, Benguet');
    $this->get("/t/{$trip->slug}")->assertOk()->assertSee('Kabayan, Benguet');

    expect(HostCompleteness::for($host->fresh())['done'])->toHaveKey('location');
});

it('reads a base as the town, else the old text, else nothing', function () {
    $kabayan = townIn('benguet', 'Kabayan');

    expect(HostProfile::factory()->make(['municipality_id' => $kabayan->id, 'location' => 'Baguio'])->baseLabel())->toBe('Kabayan, Benguet')
        ->and(HostProfile::factory()->make(['location' => 'Baguio'])->baseLabel())->toBe('Baguio')
        ->and(HostProfile::factory()->make(['location' => ''])->baseLabel())->toBeNull()
        ->and(HostProfile::factory()->make()->baseLabel())->toBeNull();
});

it('rejects an accent outside the allow-listed palette', function () {
    $host = profileHost();

    Livewire::actingAs($host)->test(Profile::class)
        ->set('accent', '#ff00ff')
        ->call('save')
        ->assertHasErrors(['accent']);

    expect($host->hostProfile->fresh()->accent)->not->toBe('#ff00ff');
});

it('rejects a handle already taken by another host', function () {
    profileHost();                                    // owns @trailco
    $other = User::factory()->create(['role' => 'host', 'handle' => 'sunchaser']);
    HostProfile::factory()->for($other)->create();

    Livewire::actingAs($other)->test(Profile::class)
        ->set('handle', 'trailco')
        ->call('save')
        ->assertHasErrors(['handle']);
});

it('stores avatar and cover uploads on the public disk', function () {
    Storage::fake('public');
    $host = profileHost();

    Livewire::actingAs($host)->test(Profile::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg'))
        ->set('cover', UploadedFile::fake()->image('ridge.jpg', 1600, 600))
        ->call('save')
        ->assertHasNoErrors();

    $host->refresh();

    expect($host->avatar)->not->toBeNull()
        ->and($host->hostProfile->cover_photo)->not->toBeNull();

    Storage::disk('public')->assertExists($host->avatar);
    Storage::disk('public')->assertExists($host->hostProfile->cover_photo);
});

it('shows the tagline and tabs on the public page', function () {
    $host = profileHost(['tagline' => 'Above the clouds', 'location' => 'Benguet']);

    $this->get('/@trailco')->assertOk()
        ->assertSee('Above the clouds')
        ->assertSee('Benguet')
        ->assertSee('Trips')
        ->assertSee('Wall')
        ->assertSee('About');
});

it('lets the owner post multiple photos to the wall and delete them', function () {
    Storage::fake('public');
    $host = profileHost();

    $component = Livewire::actingAs($host)->test(Show::class, ['user' => $host])
        ->set('postBody', 'Ridge before sunrise.')
        ->set('postImages', [
            UploadedFile::fake()->image('one.jpg'),
            UploadedFile::fake()->image('two.jpg'),
            UploadedFile::fake()->image('three.jpg'),
        ])
        ->call('publishPost')
        ->assertHasNoErrors()
        ->assertSet('tab', 'wall');

    $post = $host->posts()->sole();
    $paths = $post->images->pluck('path');

    expect($paths)->toHaveCount(3)
        // position must be stable so the carousel order matches what the host uploaded
        ->and($post->images->pluck('position')->all())->toBe([0, 1, 2]);

    $paths->each(fn ($path) => Storage::disk('public')->assertExists($path));

    $component->call('deletePost', $post->id);

    expect($host->posts()->count())->toBe(0);
    $paths->each(fn ($path) => Storage::disk('public')->assertMissing($path));
});

it('drops a staged image before publishing', function () {
    $host = profileHost();

    Livewire::actingAs($host)->test(Show::class, ['user' => $host])
        ->set('postImages', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])
        ->call('removeStagedImage', 0)
        ->assertCount('postImages', 1);
});

it('does not let a stranger post to someone elses wall', function () {
    $host = profileHost();
    $stranger = User::factory()->create(['role' => 'joiner']);

    Livewire::actingAs($stranger)->test(Show::class, ['user' => $host])
        ->set('postBody', 'not mine')
        ->call('publishPost')
        ->assertForbidden();
});

it('refuses a handle that would shadow a route or never reach the page', function (string $handle) {
    $host = profileHost();                            // owns @trailco

    Livewire::actingAs($host)->test(Profile::class)
        ->set('handle', $handle)
        ->call('save')
        ->assertHasErrors(['handle']);

    expect($host->fresh()->handle)->toBe('trailco');
})->with([
    'a reserved word' => 'admin',
    'a route' => 'login',
    'too short' => 'ab',
    'a capital' => 'Trail',
    'a symbol' => 'trail.co',
]);

it('pictures each of the next departures with its trip', function () {
    $host = profileHost();
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'cover_photo' => 'covers/ridge-walk.jpg']);
    TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeek()]);

    // the cards further down show the same photo, so only the departures list is read
    preg_match('#<section[^>]*dusk="upcoming".*?</section>#s', Livewire::test(Show::class, ['user' => $host])->html(), $section);

    expect($section[0] ?? '')->toContain('covers/ridge-walk.jpg');
});
