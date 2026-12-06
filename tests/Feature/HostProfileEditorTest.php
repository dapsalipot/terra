<?php

use App\Livewire\Host\Profile;
use App\Models\HostProfile;
use App\Models\User;
use App\Support\Accents;
use App\Support\Backdrops;
use App\Support\HostCompleteness;
use App\Support\HostHighlights;
use App\Support\ProfileParts;
use App\Support\Vibes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Your page is five parts down the left with one open on the right. The top of the page is edited on a copy of it; the other parts are
 * short editors. A part says which places draw it, and Save is only there while something has changed.
 */

/** A host whose page has none of the optional details yet, so every part has something to add. */
function bareEditorHost(array $profile = []): User
{
    static $n = 0;

    $host = User::factory()->create(['role' => 'host', 'handle' => 'editorhost'.++$n, 'name' => 'Editor Host', 'avatar' => null]);
    HostProfile::factory()->for($host)->create($profile + [
        'tagline' => null, 'bio' => null, 'location' => null, 'municipality_id' => null, 'cover_photo' => null,
        'vibes' => [], 'highlights' => [], 'links' => [],
    ]);

    return $host;
}

/** What a place of the page says, with the markup off and entities decoded. */
function editorText(string $html): string
{
    return preg_replace('/\s+/', ' ', trim(html_entity_decode(strip_tags($html))));
}

it('lists the five parts in the order they are filled in, and every completeness item but the wall belongs to one', function () {
    expect(ProfileParts::keys())->toBe(['top', 'about', 'vibes', 'why', 'links']);

    $claimed = collect(ProfileParts::CATALOG)->pluck('items')->flatten();

    expect($claimed->duplicates())->toBeEmpty();

    foreach (array_keys(HostCompleteness::ITEMS) as $item) {
        // the wall post is made on the wall, not here
        $item === 'wall' ? expect(ProfileParts::partOf($item))->toBeNull() : expect(ProfileParts::partOf($item))->not->toBeNull();
    }

    foreach (ProfileParts::CATALOG as $part) {
        expect(array_diff(array_keys($part['where']), array_keys(ProfileParts::PLACES)))->toBeEmpty();
    }
});

it('opens the part asked for, and the top of the page when none is asked for or the one asked for is not there', function () {
    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class);

    $page->assertSeeHtml('dusk="top-live"')->assertDontSeeHtml('dusk="bio"');
    expect($page->html())->toMatch('/id="rail-top"[^>]*aria-current="true"/')->and(substr_count($page->html(), 'aria-current="true"'))->toBe(1);

    $page->set('open', 'about')->assertSeeHtml('dusk="bio"')->assertDontSeeHtml('dusk="top-live"');
    expect($page->html())->toMatch('/id="rail-about"[^>]*aria-current="true"/');

    $page->set('open', 'why')->assertSeeHtml('dusk="why-write"')
        ->set('open', 'links')->assertSeeHtml('dusk="link-instagram"')
        ->set('open', 'vibes')->assertSeeHtml('dusk="vibe-'.array_key_first(Vibes::CATALOG).'"')
        ->set('open', 'nonsense')->assertSeeHtml('dusk="top-live"');
});

it('shows a phone the list of parts until one is chosen, then that part, and makes each part its own history entry', function () {
    $screens = function ($page) {
        preg_match('/<nav[^>]*aria-label="Parts of your page"[^>]*>/', $page->html(), $list);
        preg_match('/<section[^>]*aria-labelledby="offering-title-[^"]*"[^>]*>/', $page->html(), $open);

        return [$list[0] ?? '', $open[0] ?? ''];
    };

    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class);
    // the address property that is pushed on each change is declared with the first render
    expect($page->html())->toContain('&quot;as&quot;:&quot;part&quot;,&quot;use&quot;:&quot;push&quot;');

    [$list, $open] = $screens($page);
    expect($list)->not->toContain('max-lg:hidden')->and($open)->toContain('max-lg:hidden');

    $page->set('open', 'about');
    [$list, $open] = $screens($page);
    expect($list)->toContain('max-lg:hidden')->and($open)->not->toContain('max-lg:hidden');
});

it('says what finishing each part adds to the completeness bar, and stops saying it once the part is done', function () {
    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class);

    // the top of the page is the photo, cover, tagline and town; the bio, tags and reasons are 15 each; one link is 5
    expect(substr_count($page->html(), 'Adds 40 percent to your page.'))->toBe(1)
        ->and(substr_count($page->html(), 'Adds 15 percent to your page.'))->toBe(3)
        ->and(substr_count($page->html(), 'Adds 5 percent to your page.'))->toBe(1);

    $page->set('vibes', array_slice(array_keys(Vibes::CATALOG), 0, 2));

    expect(substr_count($page->html(), 'Adds 15 percent to your page.'))->toBe(2);
});

it('says where each part shows, and says so for a place that does not draw it', function () {
    foreach (ProfileParts::keys() as $part) {
        $html = Livewire::actingAs(bareEditorHost())->test(Profile::class)->set('open', $part)->html();
        $where = editorText(Str::between($html, 'dusk="where-it-shows"', '</dl>'));

        foreach (ProfileParts::PLACES as $place => $label) {
            expect($where)->toContain($label);

            if ($drawn = ProfileParts::CATALOG[$part]['where'][$place] ?? null) {
                expect($where)->toContain($drawn);
            }
        }

        expect(substr_count($where, 'Not shown here.'))->toBe(count(ProfileParts::PLACES) - count(ProfileParts::shows($part)));
    }
});

it('finds a town by a few letters of its name, or any town of a province named, and nothing for less than two letters', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $sablan = townIn('benguet', 'Sablan');
    $dagupan = townIn('pangasinan', 'Dagupan');

    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class);

    $page->set('baseSearch', 'kab')
        ->assertSeeHtml('dusk="base-pick-'.$kabayan->id.'"')
        ->assertDontSeeHtml('dusk="base-pick-'.$sablan->id.'"')
        ->set('baseSearch', 'benguet')
        ->assertSeeHtml(['dusk="base-pick-'.$kabayan->id.'"', 'dusk="base-pick-'.$sablan->id.'"'])
        ->assertDontSeeHtml('dusk="base-pick-'.$dagupan->id.'"')
        ->set('baseSearch', 'k')->assertDontSeeHtml('dusk="base-pick-')
        ->set('baseSearch', '%%')->assertDontSeeHtml('dusk="base-pick-')
        ->set('baseSearch', 'zzzz')->assertSee('No town matches');
});

it('shows eight towns at most, the ones starting with what was typed first', function () {
    foreach (range(1, 10) as $i) {
        townIn('benguet', 'Town '.$i);
    }
    $first = townIn('benguet', 'Aardvark Bay');
    $later = townIn('benguet', 'Zaraga');
    // "ar" is inside Zaraga and starts Aardvark Bay
    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class)->set('baseSearch', 'aa');

    $page->assertSeeHtml('dusk="base-pick-'.$first->id.'"')->assertDontSeeHtml('dusk="base-pick-'.$later->id.'"');

    $page->set('baseSearch', 'benguet');
    expect(substr_count($page->html(), 'dusk="base-pick-'))->toBe(8);
    $page->assertSee('Keep typing to narrow it down.');
});

it('picks a town with its province in one tap, and clears it again', function () {
    $kabayan = townIn('benguet', 'Kabayan');

    Livewire::actingAs(bareEditorHost())->test(Profile::class)
        ->set('baseSearch', 'kab')
        ->call('pickBase', $kabayan->id)
        ->assertSet('province', 'benguet')
        ->assertSet('municipality_id', (string) $kabayan->id)
        ->assertSet('baseSearch', '')
        ->call('clearBase')
        ->assertSet('province', '')
        ->assertSet('municipality_id', '')
        // a town that is not in the list changes nothing
        ->call('pickBase', 999999)
        ->assertSet('municipality_id', '');
});

it('adds and takes off reasons to join as a whole list, three at most, a line once', function () {
    [$a, $b, $c] = array_slice(HostHighlights::IDEAS, 0, 3);

    Livewire::actingAs(bareEditorHost())->test(Profile::class)
        ->call('toggleHighlight', $a)->assertSet('highlights', [$a, '', ''])
        ->call('toggleHighlight', $b)->call('toggleHighlight', $c)->assertSet('highlights', [$a, $b, $c])
        // a fourth is not added
        ->call('toggleHighlight', HostHighlights::IDEAS[3])->assertSet('highlights', [$a, $b, $c])
        // the same line again, in other letters, takes it off
        ->call('toggleHighlight', Str::upper($b))->assertSet('highlights', [$a, $c, ''])
        // a line longer than a line may be is not added
        ->call('toggleHighlight', str_repeat('x', HostHighlights::LENGTH + 1))->assertSet('highlights', [$a, $c, ''])
        // taking one off packs the rest to the front
        ->call('removeHighlight', 0)->assertSet('highlights', [$c, '', '']);
});

it('adds a reason the host wrote, and refuses an empty one, a long one, or a fourth', function () {
    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class)->set('open', 'why');

    $page->set('ownHighlight', '')->call('addOwnHighlight')->assertHasErrors(['ownHighlight' => 'required'])
        ->set('ownHighlight', str_repeat('x', HostHighlights::LENGTH + 1))->call('addOwnHighlight')->assertHasErrors(['ownHighlight' => 'max'])
        ->set('ownHighlight', 'Hot coffee at the summit')->call('addOwnHighlight')
        ->assertHasNoErrors()->assertSet('highlights', ['Hot coffee at the summit', '', ''])->assertSet('ownHighlight', '');

    $page->call('toggleHighlight', HostHighlights::IDEAS[0])->call('toggleHighlight', HostHighlights::IDEAS[1])
        ->set('ownHighlight', 'One too many')->call('addOwnHighlight')
        ->assertHasErrors('ownHighlight')->assertSee('Three reasons is the most. Take one off first.')
        ->assertSet('highlights', ['Hot coffee at the summit', HostHighlights::IDEAS[0], HostHighlights::IDEAS[1]]);
});

it('offers Save only while something has changed, and Discard puts back what is saved', function () {
    $host = bareEditorHost(['tagline' => 'Easy trails']);

    $page = Livewire::actingAs($host)->test(Profile::class)->assertDontSeeHtml('dusk="save-bar"');

    $page->set('tagline', 'Hard trails')->assertSeeHtml(['dusk="save-bar"', 'dusk="save-profile"', 'dusk="discard-profile"'])
        // changed back by hand is nothing to save
        ->set('tagline', 'Easy trails')->assertDontSeeHtml('dusk="save-bar"')
        ->set('tagline', 'Hard trails')->set('bio', 'Typed and not kept')->call('discard')
        ->assertSet('tagline', 'Easy trails')->assertSet('bio', '')->assertDontSeeHtml('dusk="save-bar"');

    expect($host->hostProfile->fresh()->tagline)->toBe('Easy trails');
});

it('counts a photo waiting to go up as a change, and drops it on Discard', function () {
    Storage::fake('public');

    Livewire::actingAs(bareEditorHost())->test(Profile::class)
        ->set('avatar', UploadedFile::fake()->image('me.png'))
        ->assertSeeHtml('dusk="save-bar"')
        ->call('discard')
        ->assertSet('avatar', null)->assertDontSeeHtml('dusk="save-bar"');
});

it('keeps what was typed after Save and takes the bar away', function () {
    $host = bareEditorHost();

    Livewire::actingAs($host)->test(Profile::class)
        ->set('tagline', 'Sunrise treks')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('notify', 'Profile saved.')
        ->assertSet('tagline', 'Sunrise treks')
        ->assertDontSeeHtml('dusk="save-bar"');

    expect($host->hostProfile->fresh()->tagline)->toBe('Sunrise treks');
});

it('checks the handle as it is typed: reserved and taken ones are refused at once, a free one is said to be free', function () {
    User::factory()->create(['role' => 'host', 'handle' => 'takenone']);

    Livewire::actingAs(bareEditorHost())->test(Profile::class)
        ->set('handle', 'admin')->assertHasErrors(['handle'])->assertSee('That handle is reserved')
        ->set('handle', 'takenone')->assertHasErrors(['handle'])->assertSee('Someone already has that handle.')
        ->set('handle', 'a')->assertHasErrors(['handle'])
        ->set('handle', 'freshtrails')->assertHasNoErrors('handle')->assertSee('Free to use');
});

it('draws the top of the page in the picked colour and pattern as they are picked', function () {
    $pattern = array_keys(Backdrops::CATALOG)[2];

    Livewire::actingAs(bareEditorHost())->test(Profile::class)
        ->assertSeeHtml('--accent: '.Accents::hex('moss'))
        ->set('accent', 'terra')->assertSeeHtml(['--accent: '.Accents::hex('terra'), '--accent-text: '.Accents::text('terra')])
        ->set('backdrop', $pattern)->assertSeeHtml('backdrop backdrop-'.$pattern);
});

it('draws the name, handle, town and tagline on the copy of the page, with a prompt where one is empty', function () {
    $kabayan = townIn('benguet', 'Kabayan');

    $page = Livewire::actingAs(bareEditorHost())->test(Profile::class)
        ->assertSee('Add where you are based')->assertSee('Add a one-line promise')
        ->set('name', 'Trail Collective')->set('tagline', 'Sunrise treks')->call('pickBase', $kabayan->id);

    $top = editorText(Str::between($page->html(), 'dusk="top-live"', 'Your tags are picked in'));

    expect($top)->toContain('Trail Collective')->toContain('Sunrise treks')->toContain('Kabayan, Benguet')
        ->not->toContain('Add where you are based')->not->toContain('Add a one-line promise');
});
